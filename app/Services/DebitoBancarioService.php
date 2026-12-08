<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Credito;
use App\Models\Cuota;
use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use App\Models\Presentacion;
use App\Models\Sucursal;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DebitoBancarioService
{
    public const BTF_ENTE = '148';
    public const BTF_BANCO_COD = '268';
    public const BTF_TIPO_CTA_CAJA_AHORRO = '03';
    public const BTF_SUC_DEFAULT = '20';

    public const BCH_CUIT_EMPRESA = '30716996022';
    public const BCH_SECTOR = '001';
    public const BCH_PRESTACION = 'CUOTAS    '; // 10 chars
    public const BCH_DEFAULT_TOPE = 160000000.00;
    public const BCH_DEFAULT_MAX_CUOTA = 500000.00;

    /**
     * Genera un BORRADOR (preview seguro) de envío bancario sin modificar cuotas ni sobrescribir envíos previos:
     * - BTF (Ushuaia): 1 registro consolidado por CLIENTE sumando todas sus cuotas exigibles (con fecha_presentacion y tope opcional).
     * - BCH (Chubut): créditos/cuotas individuales seleccionados con el algoritmo de priorización estratégica (10 niveles),
     *   3 fechas de vencimiento, importe máximo por cuota ($500.000) y tope total de envío.
     *
     * El envío queda en estado 'borrador' hasta que el operador presione "Confirmar Envío al Banco".
     */
    public function generarEnvioMensual(
        string $banco,
        ?int $presentacionId = null,
        ?string $periodo = null,
        ?string $observaciones = null,
        array $opciones = []
    ): EnvioBancario {
        $banco = strtoupper(trim($banco));
        if (!in_array($banco, ['BTF', 'BCH'], true)) {
            throw new \InvalidArgumentException('Banco no soportado. Use BTF o BCH.');
        }

        $idProvincia = ($banco === 'BTF') ? 2 : 1;
        $modalidad = ($banco === 'BTF') ? 'agrupado_cliente' : 'por_credito';

        $presentacion = $presentacionId
            ? Presentacion::where('id_provincia', $idProvincia)->findOrFail($presentacionId)
            : Presentacion::activaParaProvincia($idProvincia);

        if (!$presentacion) {
            throw new \RuntimeException('No existe una presentación activa para esta provincia.');
        }

        $loteNumero = (int) $presentacion->numero;
        $fechaPres = !empty($opciones['fecha_presentacion'])
            ? Carbon::parse($opciones['fecha_presentacion'])->toDateString()
            : now()->toDateString();
        $periodoFinal = $periodo ?: Carbon::parse($fechaPres)->format('Y-m');

        $topeEnvio = isset($opciones['tope_envio']) && $opciones['tope_envio'] !== '' && $opciones['tope_envio'] !== null
            ? round((float) $opciones['tope_envio'], 2)
            : ($banco === 'BCH' ? self::BCH_DEFAULT_TOPE : null);

        $importeMaxCuota = isset($opciones['importe_max_cuota']) && $opciones['importe_max_cuota'] !== '' && $opciones['importe_max_cuota'] !== null
            ? round((float) $opciones['importe_max_cuota'], 2)
            : ($banco === 'BCH' ? self::BCH_DEFAULT_MAX_CUOTA : null);

        $fechaVto1 = null;
        $fechaVto2 = null;
        $fechaVto3 = null;
        if ($banco === 'BCH') {
            $fechaVto1 = !empty($opciones['fecha_vto_1'])
                ? Carbon::parse($opciones['fecha_vto_1'])->toDateString()
                : Carbon::parse($fechaPres)->addDay()->toDateString();
            $fechaVto2 = !empty($opciones['fecha_vto_2'])
                ? Carbon::parse($opciones['fecha_vto_2'])->toDateString()
                : null;
            $fechaVto3 = !empty($opciones['fecha_vto_3'])
                ? Carbon::parse($opciones['fecha_vto_3'])->toDateString()
                : null;
        }

        $sucursalesIds = Sucursal::where('id_provincia', $idProvincia)->pluck('id')->toArray();
        if (empty($sucursalesIds)) {
            $sucursalesIds = ($idProvincia === 2) ? [1, 2] : [3, 4];
        }

        $nombreArchivo = $banco === 'BTF'
            ? self::BTF_ENTE . '-' . Carbon::parse($fechaPres)->format('Ymd') . '.v251.prn'
            : 'Presentacion_' . Carbon::parse($fechaPres)->format('dmY') . '.txt';

        if ($banco === 'BTF') {
            return $this->generarBorradorBtf(
                $idProvincia,
                $presentacion,
                $loteNumero,
                $periodoFinal,
                $fechaPres,
                $topeEnvio,
                $nombreArchivo,
                $observaciones,
                $sucursalesIds
            );
        }

        return $this->generarBorradorBch(
            $idProvincia,
            $presentacion,
            $loteNumero,
            $periodoFinal,
            $fechaPres,
            $fechaVto1,
            $fechaVto2,
            $fechaVto3,
            $topeEnvio,
            $importeMaxCuota,
            $nombreArchivo,
            $observaciones,
            $sucursalesIds
        );
    }

    /**
     * Genera borrador BTF (Ushuaia): suma TODAS las cuotas exigibles del cliente en 1 registro consolidado.
     */
    protected function generarBorradorBtf(
        int $idProvincia,
        Presentacion $presentacion,
        int $loteNumero,
        string $periodoFinal,
        string $fechaPres,
        ?float $topeEnvio,
        string $nombreArchivo,
        ?string $observaciones,
        array $sucursalesIds
    ): EnvioBancario {
        $cuotas = Cuota::with(['credito.presentacion', 'credito.sucursal', 'credito.cliente'])
            ->where('saldo_actual', '>', 0)
            ->whereNull('fecha_cobro')
            ->whereHas('credito', function ($q) use ($sucursalesIds) {
                $q->whereIn('id_sucursal', $sucursalesIds)
                  ->whereNull('fecha_cancelacion');
            })
            ->get()
            ->filter(function (Cuota $cu) use ($loteNumero) {
                $pNro = (int) ($cu->credito?->presentacion?->numero ?? 0);
                if ($pNro <= 0) {
                    return false;
                }
                return ($pNro + (int) $cu->num_cuota) <= $loteNumero;
            })
            ->values();

        // Agrupar por cliente
        $porCliente = $cuotas->groupBy(fn(Cuota $c) => (int) ($c->credito?->id_cliente ?? 0));

        $candidatos = [];
        $omitidos = [];

        foreach ($porCliente as $clienteId => $grupo) {
            if ($clienteId <= 0) {
                continue;
            }
            $cliente = $grupo->first()->credito?->cliente;
            if (!$cliente) {
                continue;
            }

            $ctaLimpia = preg_replace('/\D/', '', (string) ($cliente->nro_cuenta ?? ''));
            $suma = round((float) $grupo->sum('saldo_actual'), 2);
            if ($suma <= 0) {
                continue;
            }

            if ($ctaLimpia === '' || (int) ltrim($ctaLimpia, '0') === 0) {
                $omitidos[] = [
                    'cliente' => $cliente->nombre,
                    'dni'     => $cliente->dni,
                    'importe' => $suma,
                    'cuotas'  => $grupo->count(),
                    'motivo'  => 'Sin N° de cuenta bancaria BTF cargada',
                ];
                continue;
            }

            // Prioridad ligera para cuando haya tope en Ushuaia:
            // 1) Sin mora y último estado COB/PAGADO/099, 2) Sin mora, 3) Con mora y buen historial, 4) Resto
            $tieneMora = $grupo->sum('intereses') > 0;
            $estBanco = strtoupper(trim((string) ($cliente->estado_banco ?? '')));
            $ultimoOk = in_array($estBanco, ['COB', 'PAGADO', '099', 'ACE'], true);
            $prio = match (true) {
                !$tieneMora && $ultimoOk => 4,
                !$tieneMora              => 3,
                $ultimoOk                => 2,
                default                  => 1,
            };

            $candidatos[] = [
                'cliente'   => $cliente,
                'grupo'     => $grupo,
                'suma'      => $suma,
                'ctaLimpia' => $ctaLimpia,
                'prioridad' => $prio,
            ];
        }

        // Si hay tope, priorizar mejores pagadores y menores montos; sin tope ordenar alfabéticamente/DNI
        usort($candidatos, function ($a, $b) use ($topeEnvio) {
            if ($topeEnvio !== null && $topeEnvio > 0) {
                if ($a['prioridad'] !== $b['prioridad']) {
                    return $b['prioridad'] <=> $a['prioridad'];
                }
                return $a['suma'] <=> $b['suma'];
            }
            return strcmp((string) $a['cliente']->dni, (string) $b['cliente']->dni);
        });

        return DB::transaction(function () use (
            $idProvincia,
            $presentacion,
            $loteNumero,
            $periodoFinal,
            $fechaPres,
            $topeEnvio,
            $nombreArchivo,
            $observaciones,
            $candidatos,
            &$omitidos
        ) {
            $envio = EnvioBancario::create([
                'banco'              => 'BTF',
                'id_provincia'       => $idProvincia,
                'id_presentacion'    => $presentacion->id,
                'lote_numero'        => $loteNumero,
                'periodo'            => $periodoFinal,
                'modalidad'          => 'agrupado_cliente',
                'fecha_envio'        => $fechaPres,
                'fecha_presentacion' => $fechaPres,
                'tope_envio'         => $topeEnvio,
                'estado'             => 'borrador',
                'nombre_archivo'     => $nombreArchivo,
                'cantidad_registros' => 0,
                'importe_enviado'    => 0,
                'importe_cobrado'    => 0,
                'importe_rechazado'  => 0,
                'id_usuario'         => auth()->id(),
                'observaciones'      => $observaciones,
            ]);

            $acumulado = 0.0;

            foreach ($candidatos as $cand) {
                $cliente = $cand['cliente'];
                $grupo = $cand['grupo'];
                $suma = $cand['suma'];

                if ($topeEnvio !== null && $topeEnvio > 0 && ($acumulado + $suma) > ($topeEnvio + 0.001)) {
                    $omitidos[] = [
                        'cliente' => $cliente->nombre,
                        'dni'     => $cliente->dni,
                        'importe' => $suma,
                        'cuotas'  => $grupo->count(),
                        'motivo'  => 'Supera tope de envío ($' . number_format($topeEnvio, 2, ',', '.') . ')',
                    ];
                    continue;
                }

                $snapshot = [];
                foreach ($grupo as $cu) {
                    $imp = round((float) $cu->saldo_actual, 2);
                    $snapshot[] = [
                        'cuota_id'            => $cu->id,
                        'credito_id'          => $cu->id_credito,
                        'credito_num'         => (string) ($cu->credito?->credito ?? ''),
                        'identificador'       => $cu->credito?->full_identificador ?? ('#' . $cu->id_credito),
                        'num_cuota'           => (int) $cu->num_cuota,
                        'cant_cuotas'         => (int) ($cu->credito?->cantidad_cuotas ?? 1),
                        'importe'             => $imp,
                        'valor_base'          => round((float) $cu->valor_base, 2),
                        'intereses_al_enviar' => round((float) $cu->intereses, 2),
                        'entrego_al_enviar'   => round((float) $cu->entrego, 2),
                        'saldo_al_enviar'     => $imp,
                        'lote_envio'          => $loteNumero,
                    ];
                }

                EnvioBancarioItem::create([
                    'id_envio'           => $envio->id,
                    'id_cliente'         => $cliente->id,
                    'id_credito'         => count($snapshot) === 1 ? $snapshot[0]['credito_id'] : null,
                    'id_cuota'           => count($snapshot) === 1 ? $snapshot[0]['cuota_id'] : null,
                    'cuotas_enviadas'    => $snapshot,
                    'nro_cuenta_banco'   => $cliente->nro_cuenta,
                    'cbu'                => $cliente->cbu,
                    'importe_enviado'    => $suma,
                    'prioridad'          => $cand['prioridad'],
                    'regla_aplicada'     => 'Consolidado BTF (' . count($snapshot) . ' cuota/s)',
                    'resultado'          => 'pendiente',
                    'referencia_externa' => str_pad(substr(preg_replace('/\D/', '', (string) $cliente->dni), -8), 8, '0', STR_PAD_LEFT),
                ]);

                $acumulado += $suma;
            }

            $envio->update(['omitidos_json' => array_slice($omitidos, 0, 500)]);
            $envio->recalcularTotales();

            return $envio->fresh(['items']);
        });
    }

    /**
     * Genera borrador BCH (Banco del Chubut) replicando la priorización estratégica de 10 niveles:
     * - Envía créditos/cuotas individuales (CBU 083%, medio_pago_preferido = 1).
     * - Respeta tope individual por cuota (default $500.000) y tope total de envío (default $160.000.000).
     * - Guarda 3 fechas de vencimiento y resumen de omitidos.
     */
    protected function generarBorradorBch(
        int $idProvincia,
        Presentacion $presentacion,
        int $loteNumero,
        string $periodoFinal,
        string $fechaPres,
        string $fechaVto1,
        ?string $fechaVto2,
        ?string $fechaVto3,
        ?float $topeEnvio,
        ?float $importeMaxCuota,
        string $nombreArchivo,
        ?string $observaciones,
        array $sucursalesIds
    ): EnvioBancario {
        $loteMin = $loteNumero - 80;
        $maxCuota = ($importeMaxCuota !== null && $importeMaxCuota > 0) ? $importeMaxCuota : self::BCH_DEFAULT_MAX_CUOTA;

        // 1. Obtener todas las cuotas candidatas de Chubut (clientes débito BCH: medio_pago_preferido=1 y CBU 083%)
        $cuotas = Cuota::with(['credito.presentacion', 'credito.sucursal', 'credito.cliente'])
            ->where('saldo_actual', '>', 0)
            ->whereNull('fecha_cobro')
            ->whereHas('credito', function ($q) use ($sucursalesIds) {
                $q->whereIn('id_sucursal', $sucursalesIds)
                  ->whereNull('fecha_cancelacion')
                  ->where('fecha_credito', '>=', '2019-01-01')
                  ->whereHas('cliente', function ($cq) {
                      $cq->where('medio_pago_preferido', 1)
                         ->where('cbu', 'LIKE', '083%');
                  });
            })
            ->get()
            ->filter(function (Cuota $cu) use ($loteNumero, $loteMin) {
                $pNro = (int) ($cu->credito?->presentacion?->numero ?? 0);
                if ($pNro <= 0) {
                    return false;
                }
                $loteCalc = $pNro + (int) $cu->num_cuota;
                return $loteCalc >= $loteMin && $loteCalc <= $loteNumero;
            })
            ->values();

        // 2. Construir perfil histórico bancario por cliente (cuotas históricas + envios_bancarios_items + clientes.estado_banco)
        $clienteIds = $cuotas->map(fn($c) => (int) ($c->credito?->id_cliente ?? 0))->filter()->unique()->values()->all();
        $perfilCliente = $this->construirPerfilBancarioChubut($clienteIds);

        // 3. Calcular ranking_cuota_vieja por crédito (ordenado por saldo_actual ASC, num_cuota ASC)
        $cuotasPorCredito = $cuotas->groupBy('id_credito');
        $rankingMap = [];
        foreach ($cuotasPorCredito as $credId => $lista) {
            $ordenadas = $lista->sort(function (Cuota $a, Cuota $b) {
                $cmp = ((float) $a->saldo_actual) <=> ((float) $b->saldo_actual);
                return $cmp !== 0 ? $cmp : ((int) $a->num_cuota <=> (int) $b->num_cuota);
            })->values();

            foreach ($ordenadas as $idx => $cu) {
                $rankingMap[$cu->id] = $idx + 1;
            }
        }

        // 4. Evaluar cada cuota contra los 10 niveles de prioridad
        $candidatos = [];
        $omitidos = [];
        $fechaLimite90d = Carbon::parse($fechaPres)->subDays(90)->toDateString();

        foreach ($cuotas as $cu) {
            $cred = $cu->credito;
            $cli = $cred?->cliente;
            if (!$cred || !$cli) {
                continue;
            }

            $cbuLimpio = preg_replace('/\D/', '', (string) ($cli->cbu ?? ''));
            $imp = round((float) $cu->saldo_actual, 2);
            $refBch = $this->construirReferenciaBch($cred, (int) $cu->num_cuota);

            if (strlen($cbuLimpio) !== 22 || !str_starts_with($cbuLimpio, '083')) {
                $omitidos[] = [
                    'cliente' => $cli->nombre,
                    'dni'     => $cli->dni,
                    'credito' => $cred->full_identificador . ' C' . $cu->num_cuota,
                    'importe' => $imp,
                    'motivo'  => 'CBU inválido o no perteneciente a Banco Chubut (083)',
                ];
                continue;
            }

            if ($imp > $maxCuota) {
                $omitidos[] = [
                    'cliente' => $cli->nombre,
                    'dni'     => $cli->dni,
                    'credito' => $cred->full_identificador . ' C' . $cu->num_cuota,
                    'importe' => $imp,
                    'motivo'  => 'Supera tope individual por cuota ($' . number_format($maxCuota, 0, ',', '.') . ')',
                ];
                continue;
            }

            $perfil = $perfilCliente[$cli->id] ?? [
                'ultimo_estado'    => strtoupper(trim((string) ($cli->estado_banco ?? ''))),
                'alerta_grave'     => false,
                'fecha_ultimo_ace' => null,
                'ace_historicos'   => 0,
            ];

            $ultimoEstado = $perfil['ultimo_estado'];
            $alertaGrave = (bool) $perfil['alerta_grave'];
            $fechaUltimoAce = $perfil['fecha_ultimo_ace'];
            $aceHistoricos = (int) $perfil['ace_historicos'];
            $aceReciente90d = $fechaUltimoAce !== null && $fechaUltimoAce >= $fechaLimite90d;

            $sinMora = round((float) $cu->intereses, 2) <= 0.001;
            $ranking = $rankingMap[$cu->id] ?? 99;
            $esCuota1 = ((int) $cu->num_cuota === 1);
            $bloqueadoGrave = in_array($ultimoEstado, ['R02', 'R08'], true);

            $prioridad = 0;
            $regla = '';

            if ($esCuota1 && $sinMora && !$alertaGrave) {
                $prioridad = 10;
                $regla = '1. Nueva (Cuota 1 Limpia)';
            } elseif ($esCuota1 && $sinMora && $alertaGrave) {
                $prioridad = 9;
                $regla = '2. Nueva (Cuota 1 c/Alerta)';
            } elseif ($ultimoEstado === 'ACE' && $sinMora && !$bloqueadoGrave) {
                $prioridad = 8;
                $regla = '3. Barrido ACE al día';
            } elseif (!$bloqueadoGrave && $sinMora && $ranking <= 2) {
                $prioridad = 7;
                $regla = '4. En curso sin mora (Top 2)';
            } elseif (!$bloqueadoGrave && $aceReciente90d && $ranking <= 2) {
                $prioridad = 6;
                $regla = '5. ACE <=90d c/mora (Top 2)';
            } elseif ($ranking === 1 && $aceHistoricos > 0) {
                if ($ultimoEstado === 'R10') {
                    $prioridad = 5;
                    $regla = '6. Goteo Testigo (R10)';
                } elseif ($ultimoEstado === 'R02') {
                    $prioridad = 4;
                    $regla = '7. Goteo Testigo (R02)';
                } elseif ($ultimoEstado === 'R08') {
                    $prioridad = 3;
                    $regla = '8. Goteo Testigo (R08)';
                } elseif (in_array($ultimoEstado, ['R19', 'R23', 'R88'], true)) {
                    $prioridad = 2;
                    $regla = '9. Goteo Testigo (' . $ultimoEstado . ')';
                } else {
                    $prioridad = 1;
                    $regla = '10. Goteo Testigo (' . ($ultimoEstado ?: 'Histórico') . ')';
                }
            }

            if ($prioridad === 0) {
                continue; // Fuera de criterio de priorización (moroso sin ACE o cuota ranking > 2)
            }

            $candidatos[] = [
                'cuota'         => $cu,
                'credito'       => $cred,
                'cliente'       => $cli,
                'cbu'           => $cbuLimpio,
                'importe'       => $imp,
                'prioridad'     => $prioridad,
                'regla'         => $regla,
                'ref_bch'       => $refBch,
                'fecha_credito' => (string) ($cred->fecha_credito ?? '2019-01-01'),
            ];
        }

        // 5. Ordenar exactamente como generar_rendi_chubut.php: prioridad DESC, fecha_credito DESC, importe ASC, num_cuota ASC
        usort($candidatos, function ($a, $b) {
            if ($a['prioridad'] !== $b['prioridad']) {
                return $b['prioridad'] <=> $a['prioridad'];
            }
            $fc = strcmp($b['fecha_credito'], $a['fecha_credito']);
            if ($fc !== 0) {
                return $fc;
            }
            $imp = $a['importe'] <=> $b['importe'];
            if ($imp !== 0) {
                return $imp;
            }
            return ((int) $a['cuota']->num_cuota) <=> ((int) $b['cuota']->num_cuota);
        });

        // 6. Persistir borrador respetando el tope total de envío
        return DB::transaction(function () use (
            $idProvincia,
            $presentacion,
            $loteNumero,
            $periodoFinal,
            $fechaPres,
            $fechaVto1,
            $fechaVto2,
            $fechaVto3,
            $topeEnvio,
            $maxCuota,
            $nombreArchivo,
            $observaciones,
            $candidatos,
            &$omitidos
        ) {
            $envio = EnvioBancario::create([
                'banco'              => 'BCH',
                'id_provincia'       => $idProvincia,
                'id_presentacion'    => $presentacion->id,
                'lote_numero'        => $loteNumero,
                'periodo'            => $periodoFinal,
                'modalidad'          => 'por_credito',
                'fecha_envio'        => $fechaPres,
                'fecha_presentacion' => $fechaPres,
                'fecha_vto_1'        => $fechaVto1,
                'fecha_vto_2'        => $fechaVto2,
                'fecha_vto_3'        => $fechaVto3,
                'tope_envio'         => $topeEnvio,
                'importe_max_cuota'  => $maxCuota,
                'estado'             => 'borrador',
                'nombre_archivo'     => $nombreArchivo,
                'cantidad_registros' => 0,
                'importe_enviado'    => 0,
                'importe_cobrado'    => 0,
                'importe_rechazado'  => 0,
                'id_usuario'         => auth()->id(),
                'observaciones'      => $observaciones,
            ]);

            $acumulado = 0.0;
            $batchInsert = [];
            $now = now();

            foreach ($candidatos as $cand) {
                $imp = $cand['importe'];
                $cu = $cand['cuota'];
                $cred = $cand['credito'];
                $cli = $cand['cliente'];

                if ($topeEnvio !== null && $topeEnvio > 0 && ($acumulado + $imp) > ($topeEnvio + 0.001)) {
                    if (count($omitidos) < 500) {
                        $omitidos[] = [
                            'cliente' => $cli->nombre,
                            'dni'     => $cli->dni,
                            'credito' => $cred->full_identificador . ' C' . $cu->num_cuota,
                            'importe' => $imp,
                            'motivo'  => 'Excede tope total de envío ($' . number_format($topeEnvio, 0, ',', '.') . ')',
                        ];
                    }
                    continue;
                }

                $snapshot = [[
                    'cuota_id'            => $cu->id,
                    'credito_id'          => $cu->id_credito,
                    'credito_num'         => (string) ($cred->credito ?? ''),
                    'identificador'       => $cred->full_identificador ?? ('#' . $cu->id_credito),
                    'num_cuota'           => (int) $cu->num_cuota,
                    'cant_cuotas'         => (int) ($cred->cantidad_cuotas ?? 1),
                    'importe'             => $imp,
                    'valor_base'          => round((float) $cu->valor_base, 2),
                    'intereses_al_enviar' => round((float) $cu->intereses, 2),
                    'entrego_al_enviar'   => round((float) $cu->entrego, 2),
                    'saldo_al_enviar'     => $imp,
                    'lote_envio'          => $loteNumero,
                    'ref_bch'             => $cand['ref_bch'],
                ]];

                $batchInsert[] = [
                    'id_envio'                 => $envio->id,
                    'id_cliente'               => $cli->id,
                    'id_credito'               => $cred->id,
                    'id_cuota'                 => $cu->id,
                    'cuotas_enviadas'          => json_encode($snapshot),
                    'nro_cuenta_banco'         => $cli->nro_cuenta,
                    'cbu'                      => $cand['cbu'],
                    'importe_enviado'          => $imp,
                    'prioridad'                => $cand['prioridad'],
                    'regla_aplicada'           => $cand['regla'],
                    'resultado'                => 'pendiente',
                    'importe_cobrado'          => 0,
                    'importe_a_favor_generado' => 0,
                    'mora_condonada'           => 0,
                    'referencia_externa'       => $cand['ref_bch'],
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ];

                $acumulado += $imp;

                if (count($batchInsert) >= 500) {
                    DB::table('envios_bancarios_items')->insert($batchInsert);
                    $batchInsert = [];
                }
            }

            if (!empty($batchInsert)) {
                DB::table('envios_bancarios_items')->insert($batchInsert);
            }

            $envio->update(['omitidos_json' => array_slice($omitidos, 0, 500)]);
            $envio->recalcularTotales();

            return $envio->fresh(['items']);
        });
    }

    /**
     * Construye el perfil de comportamiento bancario de los clientes de Chubut
     * a partir de `clientes`, `cuotas` históricas y `envios_bancarios_items` confirmados.
     */
    protected function construirPerfilBancarioChubut(array $clienteIds): array
    {
        if (empty($clienteIds)) {
            return [];
        }

        $perfil = [];
        $clientesRows = DB::table('clientes')
            ->whereIn('id', $clienteIds)
            ->get(['id', 'estado_banco', 'fecha_estado_banco']);

        foreach ($clientesRows as $c) {
            $est = strtoupper(trim((string) ($c->estado_banco ?? '')));
            if (in_array($est, ['COB', 'PAGADO', '099'], true)) {
                $est = 'ACE';
            }
            $perfil[$c->id] = [
                'ultimo_estado'    => $est,
                'alerta_grave'     => in_array($est, ['R02', 'R08', 'R03', 'R04', 'R15'], true),
                'fecha_ultimo_ace' => ($est === 'ACE' && $c->fecha_estado_banco) ? (string) $c->fecha_estado_banco : null,
                'ace_historicos'   => ($est === 'ACE') ? 1 : 0,
            ];
        }

        // Complementar con cuotas históricas cobradas/enviadas por banco (incluye histórico migrado con medio_pago='DEBITO'/'BCH')
        foreach (array_chunk($clienteIds, 500) as $chunk) {
            $cuotasHist = DB::table('cuotas as q')
                ->join('creditos as cr', 'q.id_credito', '=', 'cr.id')
                ->whereIn('cr.id_cliente', $chunk)
                ->where(function ($wq) {
                    $wq->whereNotNull('q.estado_bancario')
                       ->orWhere(function ($dq) {
                           $dq->whereNotNull('q.fecha_cobro')
                              ->whereIn(DB::raw("UPPER(COALESCE(q.medio_pago, ''))"), ['DEBITO', 'BCH', 'BANCO']);
                       });
                })
                ->selectRaw("
                    cr.id_cliente,
                    SUM(CASE WHEN UPPER(COALESCE(q.estado_bancario, '')) IN ('ACE','COB','PAGADO','099') OR (q.fecha_cobro IS NOT NULL AND UPPER(COALESCE(q.medio_pago, '')) IN ('DEBITO','BCH','BANCO')) THEN 1 ELSE 0 END) as ace_cnt,
                    MAX(CASE WHEN UPPER(COALESCE(q.estado_bancario, '')) IN ('ACE','COB','PAGADO','099') OR (q.fecha_cobro IS NOT NULL AND UPPER(COALESCE(q.medio_pago, '')) IN ('DEBITO','BCH','BANCO')) THEN COALESCE(q.fecha_cobro, q.fecha_ultimo_envio) ELSE NULL END) as ult_ace,
                    SUM(CASE WHEN UPPER(COALESCE(q.estado_bancario, '')) IN ('R02','R08','R03','R04','R15') THEN 1 ELSE 0 END) as graves_cnt
                ")
                ->groupBy('cr.id_cliente')
                ->get();

            foreach ($cuotasHist as $h) {
                if (!isset($perfil[$h->id_cliente])) {
                    continue;
                }
                $perfil[$h->id_cliente]['ace_historicos'] += (int) $h->ace_cnt;
                if ($h->ult_ace && (!$perfil[$h->id_cliente]['fecha_ultimo_ace'] || $h->ult_ace > $perfil[$h->id_cliente]['fecha_ultimo_ace'])) {
                    $perfil[$h->id_cliente]['fecha_ultimo_ace'] = (string) $h->ult_ace;
                }
                if ($perfil[$h->id_cliente]['ultimo_estado'] === '' && (int) $h->ace_cnt > 0) {
                    $perfil[$h->id_cliente]['ultimo_estado'] = 'ACE';
                }
                if ((int) $h->graves_cnt > 0) {
                    $perfil[$h->id_cliente]['alerta_grave'] = true;
                }
            }

            // Complementar con envios_bancarios_items confirmados recientes de BCH
            $itemsHist = DB::table('envios_bancarios_items as i')
                ->join('envios_bancarios as e', 'i.id_envio', '=', 'e.id')
                ->where('e.banco', 'BCH')
                ->whereIn('e.estado', ['enviado', 'parcial', 'conciliado', 'procesado'])
                ->whereIn('i.id_cliente', $chunk)
                ->where('i.resultado', '!=', 'pendiente')
                ->orderByDesc('i.fecha_resultado')
                ->orderByDesc('i.id')
                ->get(['i.id_cliente', 'i.resultado', 'i.codigo_motivo', 'i.fecha_resultado']);

            $vistoUltimo = [];
            foreach ($itemsHist as $it) {
                $cid = (int) $it->id_cliente;
                if (!isset($perfil[$cid])) {
                    continue;
                }
                $cod = strtoupper(trim((string) ($it->codigo_motivo ?? '')));
                $esAce = in_array($it->resultado, ['cobrado', 'doble_cobro_favor'], true) || in_array($cod, ['ACE', 'COB', 'PAGADO'], true);

                if (!isset($vistoUltimo[$cid])) {
                    $vistoUltimo[$cid] = true;
                    $perfil[$cid]['ultimo_estado'] = $esAce ? 'ACE' : $cod;
                }
                if ($esAce) {
                    $perfil[$cid]['ace_historicos']++;
                    if ($it->fecha_resultado && (!$perfil[$cid]['fecha_ultimo_ace'] || $it->fecha_resultado > $perfil[$cid]['fecha_ultimo_ace'])) {
                        $perfil[$cid]['fecha_ultimo_ace'] = (string) $it->fecha_resultado;
                    }
                } elseif (in_array($cod, ['R02', 'R08', 'R03', 'R04', 'R15'], true)) {
                    $perfil[$cid]['alerta_grave'] = true;
                }
            }
        }

        return $perfil;
    }

    /**
     * Construye la referencia exacta de 15 caracteres de Banco del Chubut (pos 88..102 0-indexed):
     *   str_pad($idVenta, 8, '_', LEFT) . str_pad($terminal, 2, ' ', LEFT) . str_pad($numCuota, 2, ' ', LEFT) . '   '
     * Ejemplos reales: '__275387 T 4   ', '____8749 I 1   ', '_____782RE 1   '
     */
    public function construirReferenciaBch(Credito $credito, int $numCuota): string
    {
        $tipo = strtoupper(trim((string) ($credito->tipo_credito ?? 'C')));
        $codSuc = strtoupper(trim((string) ($credito->sucursal?->codigo_sucursal ?? 'TW')));

        if ($tipo === 'R') {
            $terminal = 'RE';
        } elseif ($codSuc === 'IN') {
            $terminal = 'I';
        } elseif ($tipo === 'D') {
            $terminal = 'D';
        } else {
            $terminal = 'T';
        }

        $numCred = preg_replace('/\D/', '', (string) ($credito->credito ?: $credito->id));
        $numCred = substr($numCred, -8);

        return str_pad($numCred, 8, '_', STR_PAD_LEFT)
            . str_pad($terminal, 2, ' ', STR_PAD_LEFT)
            . str_pad((string) $numCuota, 2, ' ', STR_PAD_LEFT)
            . '   ';
    }

    /**
     * CONFIRMAR ENVÍO AL BANCO (Transición segura borrador -> enviado):
     * - Bloquea la confirmación si existe otro envío del MISMO banco en estado 'enviado'/'parcial' con registros pendientes.
     * - Marca oficialmente `cuotas.banco_envio` y `cuotas.fecha_ultimo_envio` recién en este paso.
     * - Desde este momento, las cuotas aparecen como "Enviado al cobro" en el Estado de Cuenta del cliente.
     */
    public function confirmarEnvio(EnvioBancario $envio): EnvioBancario
    {
        return DB::transaction(function () use ($envio) {
            $envioLock = EnvioBancario::lockForUpdate()->findOrFail($envio->id);

            if (!$envioLock->esBorrador()) {
                throw new \RuntimeException('Este envío ya fue confirmado anteriormente (Estado: ' . $envioLock->estado_etiqueta . ').');
            }

            $cantItems = $envioLock->items()->count();
            if ($cantItems === 0) {
                throw new \RuntimeException('No se puede confirmar un envío vacío (0 registros).');
            }

            // Bloqueo a prueba de fallas: no permitir confirmar un 2° envío del mismo banco mientras el anterior tenga pendientes
            $conflicto = EnvioBancario::where('banco', $envioLock->banco)
                ->where('id', '!=', $envioLock->id)
                ->whereIn('estado', ['enviado', 'parcial'])
                ->whereHas('items', fn($q) => $q->where('resultado', 'pendiente'))
                ->first();

            if ($conflicto) {
                $pend = $conflicto->items()->where('resultado', 'pendiente')->count();
                throw new \RuntimeException(
                    "Bloqueo de seguridad: Ya existe un envío confirmado de {$conflicto->banco} pendiente de conciliación "
                    . "(Período {$conflicto->periodo}, Lote #{$conflicto->lote_numero}, Envío #{$conflicto->id} con {$pend} registro/s pendiente/s). "
                    . "Primero cargue la devolución del banco anterior para no pisar el registro de lo enviado."
                );
            }

            $fechaEnvio = ($envioLock->fecha_presentacion ?? $envioLock->fecha_envio ?? now())->toDateString();

            $cuotaIds = [];
            foreach ($envioLock->items()->get(['id_cuota', 'cuotas_enviadas']) as $it) {
                if (is_array($it->cuotas_enviadas)) {
                    foreach ($it->cuotas_enviadas as $row) {
                        if (!empty($row['cuota_id'])) {
                            $cuotaIds[] = (int) $row['cuota_id'];
                        }
                    }
                } elseif ($it->id_cuota) {
                    $cuotaIds[] = (int) $it->id_cuota;
                }
            }
            $cuotaIds = array_values(array_unique($cuotaIds));

            if (!empty($cuotaIds)) {
                foreach (array_chunk($cuotaIds, 500) as $chunk) {
                    DB::table('cuotas')->whereIn('id', $chunk)->update([
                        'banco_envio'        => $envioLock->banco,
                        'fecha_ultimo_envio' => $fechaEnvio,
                        'updated_at'         => now(),
                    ]);
                }
            }

            $envioLock->update([
                'estado'             => 'enviado',
                'fecha_envio'        => $fechaEnvio,
                'fecha_confirmacion' => now(),
            ]);

            $envioLock->recalcularTotales();

            return $envioLock->fresh(['items']);
        });
    }

    /**
     * Elimina un borrador sin efecto alguno sobre las cuotas, o un envío completamente vacío (0 ítems).
     */
    public function eliminarEnvio(EnvioBancario $envio): void
    {
        DB::transaction(function () use ($envio) {
            $envioLock = EnvioBancario::lockForUpdate()->findOrFail($envio->id);
            $cantItems = $envioLock->items()->count();

            if (!$envioLock->esBorrador() && $cantItems > 0) {
                throw new \RuntimeException('Solo se pueden eliminar envíos en estado Borrador o sin registros. Si desea limpiar un registro erróneo puntual, elimínelo desde el detalle del envío.');
            }

            $envioLock->items()->delete();
            $envioLock->delete();
        });
    }

    /**
     * Elimina un registro puntual del envío (útil para quitar filas de un borrador o limpiar registros históricos
     * importados por error cuando en realidad fueron cobrados en el local). No modifica pagos ya cargados en cuotas.
     */
    public function eliminarItem(EnvioBancarioItem $item): void
    {
        DB::transaction(function () use ($item) {
            $itemLock = EnvioBancarioItem::lockForUpdate()->findOrFail($item->id);
            $envio = EnvioBancario::lockForUpdate()->find($itemLock->id_envio);
            $itemLock->delete();
            if ($envio) {
                $envio->recalcularTotales();
            }
        });
    }

    /**
     * Genera el archivo oficial listo para subir al banco:
     * - BTF: 132 caracteres exactos, ANSI Windows-1252, CR+LF + línea en blanco final CR+LF (DBE v2.51).
     * - BCH: 250 caracteres exactos, líneas D + trailer T (V2), CR+LF (Diseño Débitos Automáticos V2).
     */
    public function generarArchivoBancario(EnvioBancario $envio): array
    {
        $envio->load(['items.cliente', 'items.credito.sucursal']);

        if (strtoupper((string) $envio->banco) === 'BTF') {
            return $this->generarArchivoBtf($envio);
        }

        return $this->generarArchivoBch($envio);
    }

    protected function generarArchivoBtf(EnvioBancario $envio): array
    {
        $fechaPres = $envio->fecha_presentacion ?? $envio->fecha_envio ?? now();
        $fechaDMY = $fechaPres->format('dmY');
        $lineas = [];

        foreach ($envio->items as $it) {
            $dniDigits = preg_replace('/\D/', '', (string) ($it->cliente?->dni ?? ''));
            $dni8 = str_pad(substr($dniDigits, -8), 8, '0', STR_PAD_LEFT);

            $tipoCuenta = self::BTF_TIPO_CTA_CAJA_AHORRO; // 03
            $tipoTarj = '00';
            $sucursal = self::BTF_SUC_DEFAULT; // 20 (Cuenta Sueldo)

            $ctaDigits = preg_replace('/\D/', '', (string) ($it->nro_cuenta_banco ?? $it->cliente?->nro_cuenta ?? ''));
            $cta9 = str_pad(substr($ctaDigits, -9), 9, '0', STR_PAD_LEFT);

            $ceros52 = str_repeat('0', 52);
            $modulos = '100';
            $ceros3 = '000';
            $impCents = str_pad((string) ((int) round((float) $it->importe_enviado * 100)), 13, '0', STR_PAD_LEFT);
            $bancoCod = self::BTF_BANCO_COD; // 268
            $ceros6 = '000000';

            // Nombre titular 21 caracteres ASCII limpio (pos 112-132 según DBE v2.51)
            $nombreLimpio = $this->limpiarAscii((string) ($it->cliente?->nombre ?? ''));
            $titular21 = str_pad(substr($nombreLimpio, 0, 21), 21, ' ', STR_PAD_RIGHT);

            $linea = $dni8 . $tipoCuenta . $tipoTarj . $sucursal . $cta9
                . $ceros52 . $modulos . $ceros3 . $impCents . $bancoCod . $ceros6 . $fechaDMY . $titular21;

            // Garantizar longitud exacta 132
            $linea = str_pad(substr($linea, 0, 132), 132, ' ', STR_PAD_RIGHT);
            $lineas[] = $linea;
        }

        // Especificación BTF DBE v2.51: fin de línea CR+LF y una línea en blanco adicional (CR+LF) al final del archivo
        $contenidoUtf8 = implode("\r\n", $lineas) . "\r\n\r\n";
        $contenidoAnsi = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $contenidoUtf8);
        if ($contenidoAnsi === false) {
            $contenidoAnsi = $contenidoUtf8;
        }

        $filename = $envio->nombre_archivo ?: (self::BTF_ENTE . '-' . $fechaPres->format('Ymd') . '.v251.prn');

        return [
            'filename' => $filename,
            'content'  => $contenidoAnsi,
            'mime'     => 'text/plain; charset=windows-1252',
            'lineas'   => count($lineas),
        ];
    }

    protected function generarArchivoBch(EnvioBancario $envio): array
    {
        $fechaPres = $envio->fecha_presentacion ?? $envio->fecha_envio ?? now();
        $fechaPresDMY = $fechaPres->format('dmY');

        $f1 = ($envio->fecha_vto_1 ?? $fechaPres->copy()->addDay())->format('dmY');
        $f2 = $envio->fecha_vto_2 ? $envio->fecha_vto_2->format('dmY') : '00000000';
        $f3 = $envio->fecha_vto_3 ? $envio->fecha_vto_3->format('dmY') : '00000000';

        $lineas = [];
        $secuencia = 1;
        $sumaCentavos = 0;

        foreach ($envio->items as $it) {
            $cbu22 = str_pad(substr(preg_replace('/\D/', '', (string) ($it->cbu ?? $it->cliente?->cbu ?? '')), 0, 22), 22, '0', STR_PAD_LEFT);
            $cbu25 = substr($cbu22, 0, 8) . '000' . substr($cbu22, 8, 14);

            $dni = preg_replace('/\D/', '', (string) ($it->cliente?->dni ?? ''));
            $dni14 = str_pad(substr($dni, 0, 14), 14, ' ', STR_PAD_LEFT);

            $ref15 = $it->referencia_externa;
            if (!$ref15 || strlen($ref15) !== 15) {
                $snap0 = is_array($it->cuotas_enviadas) && !empty($it->cuotas_enviadas) ? $it->cuotas_enviadas[0] : null;
                if ($it->credito) {
                    $ref15 = $this->construirReferenciaBch($it->credito, (int) ($snap0['num_cuota'] ?? 1));
                } else {
                    $ref15 = str_pad(substr((string) ($ref15 ?: $it->id), 0, 15), 15, ' ', STR_PAD_RIGHT);
                }
            }

            $centavos = (int) round((float) $it->importe_enviado * 100);
            $sumaCentavos += $centavos;
            $imp14 = str_pad((string) $centavos, 14, '0', STR_PAD_LEFT);
            $imp2 = ($f2 !== '00000000') ? $imp14 : str_repeat('0', 14);
            $imp3 = ($f3 !== '00000000') ? $imp14 : str_repeat('0', 14);

            $linea = 'D'
                . self::BCH_CUIT_EMPRESA            // 11
                . self::BCH_SECTOR                  // 3
                . self::BCH_PRESTACION              // 10
                . $f1                               // 8
                . $cbu25                            // 25
                . str_pad((string) $secuencia, 8, '_', STR_PAD_LEFT) // 8
                . $dni14                            // 14
                . '00000000'                        // 8
                . $ref15                            // 15
                . $imp14                            // 14
                . '80'                              // 2 (Pesos)
                . $f2                               // 8
                . $imp2                             // 14
                . $f3                               // 8
                . $imp3                             // 14
                . str_repeat('0', 22)               // 22
                . '   '                             // 3 (código rechazo vacío en presentación)
                . str_repeat('0', 20)               // 20 (nro orden + nro movimiento)
                . str_repeat(' ', 42);              // 42

            // Garantizar 250 caracteres exactos
            $linea = str_pad(substr($linea, 0, 250), 250, ' ', STR_PAD_RIGHT);
            $lineas[] = $linea;
            $secuencia++;
        }

        $cant = count($lineas);
        // Trailer T (250 caracteres exactos — Diseño V2 Banco del Chubut)
        $trailer = 'T'
            . str_pad((string) $cant, 10, '0', STR_PAD_LEFT)          // 10
            . str_pad((string) $cant, 7, '0', STR_PAD_LEFT)           // 7
            . '0000000'                                               // 7
            . $fechaPresDMY                                           // 8
            . 'V2'                                                    // 2
            . str_repeat(' ', 68)                                     // 68
            . str_pad((string) $sumaCentavos, 17, '0', STR_PAD_LEFT)  // 17
            . str_repeat(' ', 130);                                   // 130
        $trailer = str_pad(substr($trailer, 0, 250), 250, ' ', STR_PAD_RIGHT);
        $lineas[] = $trailer;

        $filename = $envio->nombre_archivo ?: ('Presentacion_' . $fechaPresDMY . '.txt');

        return [
            'filename' => $filename,
            'content'  => implode("\r\n", $lineas) . "\r\n",
            'mime'     => 'text/plain; charset=windows-1252',
            'lineas'   => $cant,
        ];
    }

    /**
     * Imputa la devolución bancaria de un registro (BTF agrupado o BCH individual):
     * - Bloquea imputaciones sobre envíos en estado 'borrador'.
     * - Si RECHAZADO: imputa el MISMO motivo a TODAS las cuotas/créditos incluidos y MANTIENE la mora intacta.
     * - Si COBRADO:
     *   1. Si la cuota ya fue pagada en sucursal (`saldo_actual <= 0`) → acredita en `clientes.saldo_a_favor` ("Dinero en Cuenta").
     *   2. Si entre el envío y la devolución cerró el lote (día 20) y se sumaron intereses de mora posteriores al envío:
     *      BONIFICA/CONDONA automáticamente esa mora post-envío para que el cliente quede en $0 y sin deuda injusta.
     *   3. Si además hubo pago parcial en sucursal, aplica lo necesario para saldar la cuota y envía el excedente a `saldo_a_favor`.
     */
    public function imputarDevolucionItem(
        EnvioBancarioItem $item,
        string $resultado,
        ?string $codigoMotivo = null,
        ?string $motivoDescripcion = null,
        ?string $fechaResultado = null
    ): EnvioBancarioItem {
        $resultado = strtolower(trim($resultado));
        if (!in_array($resultado, ['cobrado', 'rechazado'], true)) {
            throw new \InvalidArgumentException('Resultado inválido. Use cobrado o rechazado.');
        }

        $fecha = $fechaResultado ?: now()->toDateString();
        $envio = $item->envio;

        if ($envio && $envio->esBorrador()) {
            throw new \RuntimeException('Este envío está en estado BORRADOR. Debe presionar "Confirmar Envío al Banco" antes de cargar devoluciones.');
        }

        $banco = $envio?->banco ?: 'BTF';
        $periodo = $envio?->periodo ?: date('Y-m', strtotime($fecha));
        $idProvincia = (int) ($envio?->id_provincia ?? ($banco === 'BTF' ? 2 : 1));
        $loteActivoActual = (int) (Presentacion::activaParaProvincia($idProvincia)?->numero ?? 0);

        return DB::transaction(function () use ($item, $envio, $banco, $periodo, $loteActivoActual, $resultado, $codigoMotivo, $motivoDescripcion, $fecha) {
            $itemLock = EnvioBancarioItem::lockForUpdate()->findOrFail($item->id);
            $cliente = Cliente::lockForUpdate()->findOrFail($itemLock->id_cliente);
            $user = auth()->user();

            if ($itemLock->resultado !== 'pendiente') {
                return $itemLock;
            }

            $cuotasSnapshot = is_array($itemLock->cuotas_enviadas) ? $itemLock->cuotas_enviadas : [];
            if (empty($cuotasSnapshot) && $itemLock->id_cuota) {
                $cuotasSnapshot[] = [
                    'cuota_id'   => $itemLock->id_cuota,
                    'credito_id' => $itemLock->id_credito,
                    'importe'    => (float) $itemLock->importe_enviado,
                ];
            }

            if ($resultado === 'rechazado') {
                $cod = strtoupper(trim((string) ($codigoMotivo ?: 'RECHAZADO')));
                $desc = EnvioBancarioItem::describirMotivo($cod, $motivoDescripcion);

                $creditosAfectados = [];
                foreach ($cuotasSnapshot as $row) {
                    $cuotaId = (int) ($row['cuota_id'] ?? 0);
                    if ($cuotaId <= 0) {
                        continue;
                    }
                    $cuota = Cuota::lockForUpdate()->find($cuotaId);
                    if ($cuota) {
                        $cuota->update([
                            'banco_envio'        => $banco,
                            'fecha_ultimo_envio' => $fecha,
                            'estado_bancario'    => $cod,
                            'obs_devolucion'     => "[{$periodo}] {$desc}",
                        ]);
                        $creditosAfectados[] = $row['identificador'] ?? ('#' . $cuota->id_credito);
                    }
                }

                $cliente->update([
                    'estado_banco'       => $cod,
                    'fecha_estado_banco' => $fecha,
                ]);

                $itemLock->update([
                    'resultado'          => 'rechazado',
                    'codigo_motivo'      => $cod,
                    'motivo_descripcion' => $desc,
                    'importe_cobrado'    => 0,
                    'mora_condonada'     => 0,
                    'fecha_resultado'    => $fecha,
                ]);

                $listaCreds = !empty($creditosAfectados) ? ' (Créditos: ' . implode(', ', array_unique($creditosAfectados)) . ')' : '';
                $cliente->novedades()->create([
                    'user_id'        => $user?->id,
                    'usuario_nombre' => $user?->name ?? 'Sistema Bancario',
                    'mensaje'        => "DEVOLUCIÓN BANCARIA RECHAZADA ({$banco} {$periodo}): {$cod} - {$desc} sobre $" . number_format((float) $itemLock->importe_enviado, 2, ',', '.') . "{$listaCreds}.",
                    'origen_accion'  => 'devolucion_bancaria',
                ]);
            } else {
                // COBRADO POR EL BANCO
                $cod = strtoupper(trim((string) ($codigoMotivo ?: ($banco === 'BCH' ? 'ACE' : '099'))));
                $desc = EnvioBancarioItem::describirMotivo($cod, $motivoDescripcion);

                $aplicadoACuotas = 0.0;
                $excedenteDobleCobro = 0.0;
                $totalMoraCondonada = 0.0;
                $importeTotalCobrado = round((float) $itemLock->importe_enviado, 2);
                $creditosVerificarCancelacion = [];

                if (!empty($cuotasSnapshot)) {
                    foreach ($cuotasSnapshot as $row) {
                        $cuotaId = (int) ($row['cuota_id'] ?? 0);
                        $impEnviadoCuota = round((float) ($row['importe'] ?? 0), 2);
                        if ($cuotaId <= 0 || $impEnviadoCuota <= 0) {
                            continue;
                        }

                        $cuota = Cuota::with('credito')->lockForUpdate()->find($cuotaId);
                        if (!$cuota) {
                            $excedenteDobleCobro += $impEnviadoCuota;
                            continue;
                        }

                        $saldoPendiente = round((float) $cuota->saldo_actual, 2);
                        if ($saldoPendiente <= 0) {
                            // YA FUE COBRADA EN SUCURSAL → todo el importe vuelve como Dinero en Cuenta (Saldo a Favor)
                            $excedenteDobleCobro += $impEnviadoCuota;
                            continue;
                        }

                        // === CONDONACIÓN AUTOMÁTICA DE MORA POST-CORTE (CIERRE DE LOTE DÍA 20) ===
                        $moraCondonar = 0.0;
                        $interesesActuales = round((float) $cuota->intereses, 2);

                        if (array_key_exists('intereses_al_enviar', $row) && $row['intereses_al_enviar'] !== null) {
                            $interesesAlEnviar = round((float) $row['intereses_al_enviar'], 2);
                            $moraPostEnvio = round(max(0.0, $interesesActuales - $interesesAlEnviar), 2);
                            if ($moraPostEnvio > 0) {
                                // Bonificar la mora devengada luego del envío (sin dejar intereses negativos ni saldo negativo)
                                $moraCondonar = min($moraPostEnvio, $saldoPendiente);
                            }
                        } elseif (
                            $envio
                            && (int) $envio->lote_numero > 0
                            && $loteActivoActual > (int) $envio->lote_numero
                            && $interesesActuales > 0
                            && $saldoPendiente > $impEnviadoCuota
                        ) {
                            // Fallback seguro para envíos históricos previos sin snapshot de intereses_al_enviar
                            $dif = round($saldoPendiente - $impEnviadoCuota, 2);
                            $moraCondonar = min($interesesActuales, $dif);
                        }

                        $nuevosIntereses = $interesesActuales;
                        if ($moraCondonar > 0) {
                            $nuevosIntereses = round(max(0.0, $interesesActuales - $moraCondonar), 2);
                            $saldoPendiente = round(max(0.0, $saldoPendiente - $moraCondonar), 2);
                            $totalMoraCondonada += $moraCondonar;
                        }

                        $aplicar = min($impEnviadoCuota, $saldoPendiente);
                        $sobrante = round(max(0.0, $impEnviadoCuota - $aplicar), 2);
                        $nuevoSaldo = max(0.0, round($saldoPendiente - $aplicar, 2));

                        $cuota->update([
                            'intereses'          => $nuevosIntereses,
                            'entrego'            => round((float) $cuota->entrego + $aplicar, 2),
                            'saldo_actual'       => $nuevoSaldo,
                            'fecha_cobro'        => $nuevoSaldo <= 0 ? $fecha : $cuota->fecha_cobro,
                            'medio_pago'         => $banco,
                            'banco_envio'        => $banco,
                            'fecha_ultimo_envio' => $fecha,
                            'estado_bancario'    => ($banco === 'BCH') ? 'ACE' : 'COB',
                            'obs_devolucion'     => $moraCondonar > 0
                                ? "[{$periodo}] Cobrado por {$banco} (Mora post-corte bonificada: $" . number_format($moraCondonar, 2, ',', '.') . ")"
                                : null,
                        ]);

                        $aplicadoACuotas += $aplicar;
                        $excedenteDobleCobro += $sobrante;

                        if ($cuota->credito) {
                            $creditosVerificarCancelacion[$cuota->credito->id] = $cuota->credito;
                        }
                    }

                    foreach ($creditosVerificarCancelacion as $cred) {
                        if (!$cred->cuotas()->where('saldo_actual', '>', 0)->exists()) {
                            $cred->update(['fecha_cancelacion' => $fecha]);
                        }
                    }
                } else {
                    $aplicadoACuotas = $importeTotalCobrado;
                }

                $excedenteDobleCobro = round($excedenteDobleCobro, 2);
                $aplicadoACuotas = round($aplicadoACuotas, 2);
                $totalMoraCondonada = round($totalMoraCondonada, 2);

                $estadoCliOk = ($banco === 'BCH') ? 'ACE' : 'COB';

                if ($excedenteDobleCobro > 0) {
                    $saldoFavAnt = round((float) ($cliente->saldo_a_favor ?? 0), 2);
                    $saldoFavNue = round($saldoFavAnt + $excedenteDobleCobro, 2);
                    $cliente->update([
                        'saldo_a_favor'      => $saldoFavNue,
                        'estado_banco'       => $estadoCliOk,
                        'fecha_estado_banco' => $fecha,
                    ]);

                    $cliente->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Sistema Bancario',
                        'mensaje'        => "DOBLE COBRO BANCARIO ({$banco} {$periodo}): El banco debitó $" . number_format($excedenteDobleCobro, 2, ',', '.') . " de cuota(s) ya pagadas en sucursal. Acreditado automáticamente en Dinero en Cuenta / Saldo a Favor (Nuevo saldo a favor: $" . number_format($saldoFavNue, 2, ',', '.') . ").",
                        'origen_accion'  => 'saldo_a_favor',
                    ]);
                } else {
                    $cliente->update([
                        'estado_banco'       => $estadoCliOk,
                        'fecha_estado_banco' => $fecha,
                    ]);
                }

                if ($totalMoraCondonada > 0) {
                    $cliente->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Sistema Bancario',
                        'mensaje'        => "BONIFICACIÓN AUTOMÁTICA DE MORA POST-CORTE ({$banco} {$periodo}): Devolución cobrada recibida tras cierre de lote. Se bonificaron $" . number_format($totalMoraCondonada, 2, ',', '.') . " de intereses devengados luego del envío para dejar la cuota saldada en $0.",
                        'origen_accion'  => 'devolucion_bancaria',
                    ]);
                }

                $resFinal = ($excedenteDobleCobro > 0 && $aplicadoACuotas <= 0) ? 'doble_cobro_favor' : 'cobrado';
                $extras = [];
                if ($totalMoraCondonada > 0) {
                    $extras[] = 'Mora post-corte bonificada: $' . number_format($totalMoraCondonada, 2, ',', '.');
                }
                if ($excedenteDobleCobro > 0) {
                    $extras[] = 'Doble cobro a Dinero en Cuenta: $' . number_format($excedenteDobleCobro, 2, ',', '.');
                }
                $motivoFinal = !empty($extras) ? ($desc . ' (' . implode(' | ', $extras) . ')') : $desc;

                $itemLock->update([
                    'resultado'                => $resFinal,
                    'codigo_motivo'            => $cod,
                    'motivo_descripcion'       => $motivoFinal,
                    'importe_cobrado'          => $importeTotalCobrado,
                    'importe_a_favor_generado' => $excedenteDobleCobro,
                    'mora_condonada'           => $totalMoraCondonada,
                    'fecha_resultado'          => $fecha,
                ]);
            }

            if ($envio) {
                $envio->recalcularTotales();
            }

            return $itemLock->fresh();
        });
    }

    /**
     * Importa automáticamente archivos oficiales de devolución bancaria:
     * 1. BCH `.rendi` (250 caracteres, filas `D`, código en pos 185..187: `ACE` o `R02`..`R99`/`ANU`).
     * 2. BTF `OUTDBE-*` (132 caracteres numéricos, código en pos 111..113: `099` o `001`..`086`).
     * 3. CSV estándar (`DNI/Cuenta;MOTIVO[;OBS]`).
     */
    public function importarArchivoDevolucion(EnvioBancario $envio, string $contenido, ?string $fechaResultado = null): array
    {
        if ($envio->esBorrador()) {
            throw new \RuntimeException('Este envío está en estado BORRADOR. Debe presionar "Confirmar Envío al Banco" antes de importar la devolución.');
        }

        $fechaDefault = $fechaResultado ?: now()->toDateString();
        $rawLines = preg_split("/\r\n|\r|\n/", $contenido);
        $lines = array_values(array_filter($rawLines, fn($l) => trim($l) !== ''));

        if (empty($lines)) {
            throw new \RuntimeException('El archivo de devolución está vacío.');
        }

        $formato = $this->detectarFormatoDevolucion($lines, $envio->banco);

        $itemsPendientes = $envio->items()->with(['cliente', 'credito'])->where('resultado', 'pendiente')->get();

        $byRef = [];
        $byCredCuota = [];
        $byDni = [];
        $byCuenta = [];

        foreach ($itemsPendientes as $it) {
            if ($it->referencia_externa) {
                $refKey = trim((string) $it->referencia_externa);
                $byRef[$refKey][] = $it;
            }
            if (is_array($it->cuotas_enviadas)) {
                foreach ($it->cuotas_enviadas as $snap) {
                    $cNum = ltrim(preg_replace('/\D/', '', (string) ($snap['credito_num'] ?? '')), '0');
                    $nCuo = (int) ($snap['num_cuota'] ?? 0);
                    if ($cNum !== '' && $nCuo > 0) {
                        $byCredCuota[$cNum . '#' . $nCuo][] = $it;
                    }
                }
            }
            $dni = ltrim(preg_replace('/\D/', '', (string) ($it->cliente?->dni ?? '')), '0');
            if ($dni !== '') {
                $byDni[$dni][] = $it;
            }
            $cta = ltrim(preg_replace('/\D/', '', (string) ($it->nro_cuenta_banco ?? $it->cliente?->nro_cuenta ?? '')), '0');
            if ($cta !== '') {
                $byCuenta[$cta][] = $it;
            }
        }

        $stats = [
            'formato'              => $formato,
            'cobrados'             => 0,
            'rechazados'           => 0,
            'doble_cobro'          => 0,
            'mora_condonada_count' => 0,
            'mora_condonada_total' => 0.0,
            'no_encontrados'       => 0,
        ];

        $procesadosIds = [];

        foreach ($lines as $idx => $line) {
            $parsed = null;
            if ($formato === 'BCH_RENDI') {
                if (!str_starts_with($line, 'D') || strlen($line) < 188) {
                    continue; // Saltar trailer T o líneas cortas
                }
                $parsed = $this->parsearLineaBchRendi($line, $fechaDefault);
            } elseif ($formato === 'BTF_OUTDBE') {
                if (strlen($line) < 114 || !ctype_digit(substr($line, 0, 8))) {
                    continue;
                }
                $parsed = $this->parsearLineaBtfOutdbe($line, $fechaDefault);
            } else {
                $parsed = $this->parsearLineaCsv($line, $idx, $fechaDefault);
            }

            if (!$parsed) {
                continue;
            }

            $matches = $this->buscarCoincidenciasDevolucion($parsed, $formato, $byRef, $byCredCuota, $byDni, $byCuenta, $procesadosIds);
            if (empty($matches)) {
                $stats['no_encontrados']++;
                continue;
            }

            foreach ($matches as $it) {
                if (isset($procesadosIds[$it->id])) {
                    continue;
                }
                $procesadosIds[$it->id] = true;

                $res = $this->imputarDevolucionItem(
                    $it,
                    $parsed['es_cobrado'] ? 'cobrado' : 'rechazado',
                    $parsed['codigo'],
                    $parsed['obs'] ?? null,
                    $parsed['fecha'] ?? $fechaDefault
                );

                if ($parsed['es_cobrado']) {
                    $stats['cobrados']++;
                    if ((float) $res->importe_a_favor_generado > 0) {
                        $stats['doble_cobro']++;
                    }
                    if ((float) $res->mora_condonada > 0) {
                        $stats['mora_condonada_count']++;
                        $stats['mora_condonada_total'] = round($stats['mora_condonada_total'] + (float) $res->mora_condonada, 2);
                    }
                } else {
                    $stats['rechazados']++;
                }
            }
        }

        return $stats;
    }

    protected function detectarFormatoDevolucion(array $lines, string $banco): string
    {
        foreach (array_slice($lines, 0, 5) as $l) {
            if (str_starts_with($l, 'D') && strlen($l) >= 190 && substr($l, 1, 11) === self::BCH_CUIT_EMPRESA) {
                return 'BCH_RENDI';
            }
            if (str_starts_with($l, 'D') && strlen($l) >= 240) {
                return 'BCH_RENDI';
            }
            if (strlen($l) >= 120 && strlen($l) <= 136 && ctype_digit(substr($l, 0, 20)) && !str_contains($l, ';') && !str_contains($l, ',')) {
                return 'BTF_OUTDBE';
            }
        }

        return 'CSV';
    }

    protected function parsearLineaBchRendi(string $line, string $fechaDefault): ?array
    {
        $dni = ltrim(preg_replace('/\D/', '', substr($line, 66, 14)), '0');
        $ref15 = substr($line, 88, 15);
        $credNum = ltrim(preg_replace('/\D/', '', substr($ref15, 0, 8)), '0');
        $numCuota = (int) trim(substr($ref15, 10, 2));
        $importe = round(((int) ltrim(substr($line, 103, 14), '0')) / 100, 2);
        $codigo = strtoupper(trim(substr($line, 185, 3)));
        if ($codigo === '') {
            return null;
        }

        return [
            'dni'        => $dni,
            'cuenta'     => '',
            'ref'        => trim($ref15),
            'cred_num'   => $credNum,
            'num_cuota'  => $numCuota,
            'importe'    => $importe,
            'codigo'     => $codigo,
            'es_cobrado' => ($codigo === 'ACE'),
            'fecha'      => $fechaDefault,
            'obs'        => null,
        ];
    }

    protected function parsearLineaBtfOutdbe(string $line, string $fechaDefault): ?array
    {
        $dni = ltrim(substr($line, 0, 8), '0');
        $cta9 = ltrim(substr($line, 14, 9), '0');
        $importe = round(((int) ltrim(substr($line, 81, 13), '0')) / 100, 2);
        $codigo = strtoupper(trim(substr($line, 111, 3)));
        $fechaAplicRaw = substr($line, 114, 8);
        $fechaAplic = $this->parsearFechaBancaria8($fechaAplicRaw) ?: $fechaDefault;

        return [
            'dni'        => $dni,
            'cuenta'     => $cta9,
            'ref'        => '',
            'cred_num'   => '',
            'num_cuota'  => 0,
            'importe'    => $importe,
            'codigo'     => $codigo ?: '086',
            'es_cobrado' => ($codigo === '099'),
            'fecha'      => $fechaAplic,
            'obs'        => null,
        ];
    }

    protected function parsearLineaCsv(string $line, int $idx, string $fechaDefault): ?array
    {
        $cols = str_contains($line, ';') ? str_getcsv($line, ';') : str_getcsv($line, ',');
        if (count($cols) < 2) {
            return null;
        }
        $c0 = ltrim(preg_replace('/\D/', '', trim((string) $cols[0])), '0');
        if ($idx === 0 && $c0 === '') {
            return null; // Cabecera
        }
        $estadoRaw = strtoupper(trim((string) ($cols[1] ?? '')));
        $obsRaw = trim((string) ($cols[2] ?? ''));
        $esCobrado = in_array($estadoRaw, ['PAGADO', 'COBRADO', 'ACE', '099', 'OK', '000', 'COB', 'ACEPTADO'], true);

        return [
            'dni'        => $c0,
            'cuenta'     => $c0,
            'ref'        => '',
            'cred_num'   => '',
            'num_cuota'  => 0,
            'importe'    => null,
            'codigo'     => $estadoRaw ?: ($esCobrado ? 'PAGADO' : 'RECHAZADO'),
            'es_cobrado' => $esCobrado,
            'fecha'      => $fechaDefault,
            'obs'        => $obsRaw ?: null,
        ];
    }

    protected function buscarCoincidenciasDevolucion(
        array $parsed,
        string $formato,
        array $byRef,
        array $byCredCuota,
        array $byDni,
        array $byCuenta,
        array $procesadosIds
    ): array {
        $filtrarLibres = fn(array $list) => array_values(array_filter($list, fn($it) => !isset($procesadosIds[$it->id])));

        if ($formato === 'BCH_RENDI') {
            // 1. Coincidencia exacta por referencia BCH (15 chars)
            if (!empty($parsed['ref']) && !empty($byRef[$parsed['ref']])) {
                $libres = $filtrarLibres($byRef[$parsed['ref']]);
                if (!empty($libres)) {
                    return [$libres[0]];
                }
            }
            // 2. Coincidencia exacta por (credito_num + num_cuota)
            $keyCC = ($parsed['cred_num'] ?? '') . '#' . ($parsed['num_cuota'] ?? 0);
            if (!empty($parsed['cred_num']) && !empty($byCredCuota[$keyCC])) {
                $libres = $filtrarLibres($byCredCuota[$keyCC]);
                if (!empty($libres)) {
                    return [$libres[0]];
                }
            }
            // 3. Fallback por DNI + importe exacto
            if (!empty($parsed['dni']) && !empty($byDni[$parsed['dni']])) {
                $libres = $filtrarLibres($byDni[$parsed['dni']]);
                foreach ($libres as $cand) {
                    if ($parsed['importe'] !== null && abs((float) $cand->importe_enviado - (float) $parsed['importe']) <= 0.05) {
                        return [$cand];
                    }
                }
            }
            return [];
        }

        // BTF_OUTDBE o CSV: buscar por DNI y luego por cuenta
        if (!empty($parsed['dni']) && !empty($byDni[$parsed['dni']])) {
            $libres = $filtrarLibres($byDni[$parsed['dni']]);
            if (!empty($libres)) {
                return $libres;
            }
        }
        if (!empty($parsed['cuenta']) && !empty($byCuenta[$parsed['cuenta']])) {
            $libres = $filtrarLibres($byCuenta[$parsed['cuenta']]);
            if (!empty($libres)) {
                return $libres;
            }
        }

        return [];
    }

    protected function parsearFechaBancaria8(string $raw): ?string
    {
        $raw = preg_replace('/\D/', '', $raw);
        if (strlen($raw) !== 8 || $raw === '00000000') {
            return null;
        }
        // Detectar YYYYMMDD (ej: 20260107 en OUTDBE real)
        $y1 = (int) substr($raw, 0, 4);
        $m1 = (int) substr($raw, 4, 2);
        $d1 = (int) substr($raw, 6, 2);
        if ($y1 >= 2000 && $y1 <= 2100 && checkdate($m1, $d1, $y1)) {
            return sprintf('%04d-%02d-%02d', $y1, $m1, $d1);
        }
        // Detectar DDMMYYYY (según especificación DBE v2.51)
        $d2 = (int) substr($raw, 0, 2);
        $m2 = (int) substr($raw, 2, 2);
        $y2 = (int) substr($raw, 4, 4);
        if ($y2 >= 2000 && $y2 <= 2100 && checkdate($m2, $d2, $y2)) {
            return sprintf('%04d-%02d-%02d', $y2, $m2, $d2);
        }
        return null;
    }

    protected function limpiarAscii(string $texto): string
    {
        $map = [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            'á' => 'A', 'é' => 'E', 'í' => 'I', 'ó' => 'O', 'ú' => 'U', 'ü' => 'U', 'ñ' => 'N',
        ];
        $clean = strtr(mb_strtoupper($texto, 'UTF-8'), $map);
        $clean = preg_replace('/[^A-Z0-9 .\-]/', ' ', $clean);
        return trim(preg_replace('/\s+/', ' ', (string) $clean));
    }

    /**
     * Devuelve el mapa de cuotas y créditos de un cliente que se encuentran ACTUALMENTE
     * enviados al cobro bancario (únicamente de envíos CONFIRMADOS en estado 'enviado' o 'parcial'
     * con resultado 'pendiente'; nunca incluye borradores).
     *
     * @return array{cuotas: array<int, array>, creditos: array<int, array>}
     */
    public static function obtenerEnviadosAlCobroCliente(int $clienteId): array
    {
        $items = EnvioBancarioItem::with('envio')
            ->where('id_cliente', $clienteId)
            ->where('resultado', 'pendiente')
            ->whereHas('envio', function ($q) {
                $q->whereIn('estado', ['enviado', 'parcial']);
            })
            ->get();

        $cuotasMap = [];
        $creditosMap = [];

        foreach ($items as $it) {
            $envio = $it->envio;
            if (!$envio) {
                continue;
            }
            $info = [
                'envio_id'           => $envio->id,
                'banco'              => $envio->banco,
                'periodo'            => $envio->periodo,
                'lote_numero'        => $envio->lote_numero,
                'fecha_presentacion' => ($envio->fecha_presentacion ?? $envio->fecha_envio)?->format('d/m/Y'),
                'importe_item'       => (float) $it->importe_enviado,
            ];

            $snapshot = is_array($it->cuotas_enviadas) ? $it->cuotas_enviadas : [];
            if (!empty($snapshot)) {
                foreach ($snapshot as $row) {
                    $cId = (int) ($row['cuota_id'] ?? 0);
                    $crId = (int) ($row['credito_id'] ?? 0);
                    if ($cId > 0) {
                        $cuotasMap[$cId] = array_merge($info, [
                            'num_cuota'     => (int) ($row['num_cuota'] ?? 0),
                            'importe_cuota' => (float) ($row['importe'] ?? 0),
                        ]);
                    }
                    if ($crId > 0) {
                        if (!isset($creditosMap[$crId])) {
                            $creditosMap[$crId] = array_merge($info, ['cuotas' => []]);
                        }
                        if (!empty($row['num_cuota'])) {
                            $creditosMap[$crId]['cuotas'][] = (int) $row['num_cuota'];
                        }
                    }
                }
            } elseif ($it->id_cuota) {
                $cuotasMap[(int) $it->id_cuota] = $info;
                if ($it->id_credito) {
                    $creditosMap[(int) $it->id_credito] = array_merge($info, ['cuotas' => []]);
                }
            }
        }

        return [
            'cuotas'   => $cuotasMap,
            'creditos' => $creditosMap,
        ];
    }
}
