<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\Cuota;
use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use App\Models\Presentacion;
use App\Models\Sucursal;
use Illuminate\Support\Facades\DB;

class DebitoBancarioService
{
    /**
     * Genera un lote mensual de envío bancario guardando exactamente qué cuotas/créditos se envían:
     * - BTF (Tierra del Fuego): 1 registro consolidado por CLIENTE (agrupa todos sus créditos/cuotas exigibles).
     * - BCH (Banco del Chubut): 1 registro individual por CRÉDITO/CUOTA.
     */
    public function generarEnvioMensual(string $banco, ?int $presentacionId = null, ?string $periodo = null, ?string $observaciones = null): EnvioBancario
    {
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
        $periodoFinal = $periodo ?: now()->format('Y-m');

        $sucursalesIds = Sucursal::where('id_provincia', $idProvincia)->pluck('id')->toArray();
        if (empty($sucursalesIds)) {
            $sucursalesIds = ($idProvincia === 2) ? [1, 2] : [3, 4];
        }

        // Cuotas impagas exigibles hasta este lote (lote_calculado <= $loteNumero) de clientes no suspendidos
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

        return DB::transaction(function () use ($banco, $idProvincia, $modalidad, $presentacion, $loteNumero, $periodoFinal, $observaciones, $cuotas) {
            $hoy = now()->toDateString();

            $envio = EnvioBancario::create([
                'banco'              => $banco,
                'id_provincia'       => $idProvincia,
                'id_presentacion'    => $presentacion->id,
                'lote_numero'        => $loteNumero,
                'periodo'            => $periodoFinal,
                'modalidad'          => $modalidad,
                'fecha_envio'        => $hoy,
                'estado'             => 'enviado',
                'cantidad_registros' => 0,
                'importe_enviado'    => 0,
                'importe_cobrado'    => 0,
                'importe_rechazado'  => 0,
                'id_usuario'         => auth()->id(),
                'observaciones'      => $observaciones,
            ]);

            $cuotaIdsEnviadas = [];

            if ($modalidad === 'agrupado_cliente') {
                // BTF: 1 solo envío consolidado por cliente con TODOS sus créditos/cuotas exigibles
                $porCliente = $cuotas->groupBy(fn(Cuota $c) => (int) ($c->credito?->id_cliente ?? 0));
                foreach ($porCliente as $clienteId => $grupo) {
                    if ($clienteId <= 0) {
                        continue;
                    }
                    $cliente = $grupo->first()->credito?->cliente;
                    $snapshot = [];
                    $suma = 0.0;
                    foreach ($grupo as $cu) {
                        $imp = round((float) $cu->saldo_actual, 2);
                        $suma += $imp;
                        $cuotaIdsEnviadas[] = $cu->id;
                        $snapshot[] = [
                            'cuota_id'      => $cu->id,
                            'credito_id'    => $cu->id_credito,
                            'identificador' => $cu->credito?->full_identificador ?? ('#' . $cu->id_credito),
                            'num_cuota'     => (int) $cu->num_cuota,
                            'cant_cuotas'   => (int) ($cu->credito?->cantidad_cuotas ?? 1),
                            'importe'       => $imp,
                        ];
                    }

                    EnvioBancarioItem::create([
                        'id_envio'         => $envio->id,
                        'id_cliente'       => $clienteId,
                        'id_credito'       => count($snapshot) === 1 ? $snapshot[0]['credito_id'] : null,
                        'id_cuota'         => count($snapshot) === 1 ? $snapshot[0]['cuota_id'] : null,
                        'cuotas_enviadas'  => $snapshot,
                        'nro_cuenta_banco' => $cliente?->nro_cuenta,
                        'cbu'              => $cliente?->cbu,
                        'importe_enviado'  => round($suma, 2),
                        'resultado'        => 'pendiente',
                    ]);
                }
            } else {
                // Banco del Chubut (BCH): 1 registro separado por cada crédito/cuota
                foreach ($cuotas as $cu) {
                    $cliente = $cu->credito?->cliente;
                    if (!$cliente) {
                        continue;
                    }
                    $imp = round((float) $cu->saldo_actual, 2);
                    $cuotaIdsEnviadas[] = $cu->id;

                    EnvioBancarioItem::create([
                        'id_envio'         => $envio->id,
                        'id_cliente'       => $cliente->id,
                        'id_credito'       => $cu->id_credito,
                        'id_cuota'         => $cu->id,
                        'cuotas_enviadas'  => [[
                            'cuota_id'      => $cu->id,
                            'credito_id'    => $cu->id_credito,
                            'identificador' => $cu->credito?->full_identificador ?? ('#' . $cu->id_credito),
                            'num_cuota'     => (int) $cu->num_cuota,
                            'cant_cuotas'   => (int) ($cu->credito?->cantidad_cuotas ?? 1),
                            'importe'       => $imp,
                        ]],
                        'nro_cuenta_banco' => $cliente->nro_cuenta,
                        'cbu'              => $cliente->cbu,
                        'importe_enviado'  => $imp,
                        'resultado'        => 'pendiente',
                    ]);
                }
            }

            if (!empty($cuotaIdsEnviadas)) {
                foreach (array_chunk($cuotaIdsEnviadas, 500) as $chunk) {
                    DB::table('cuotas')->whereIn('id', $chunk)->update([
                        'banco_envio'        => $banco,
                        'fecha_ultimo_envio' => $hoy,
                        'updated_at'         => now(),
                    ]);
                }
            }

            $envio->recalcularTotales();
            return $envio->fresh(['items']);
        });
    }

    /**
     * Imputa la devolución bancaria de un registro (BTF agrupado o BCH individual):
     * - Si RECHAZADO: imputa el MISMO motivo a TODAS las cuotas/créditos incluidos en ese envío.
     * - Si COBRADO: imputa el cobro a cada cuota enviada; si alguna cuota YA estaba pagada en sucursal,
     *   acredita automáticamente ese importe en `clientes.saldo_a_favor` ("Dinero en Cuenta").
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
        $banco = $envio?->banco ?: 'BTF';
        $periodo = $envio?->periodo ?: date('Y-m', strtotime($fecha));

        return DB::transaction(function () use ($item, $envio, $banco, $periodo, $resultado, $codigoMotivo, $motivoDescripcion, $fecha) {
            $itemLock = EnvioBancarioItem::lockForUpdate()->findOrFail($item->id);
            $cliente = Cliente::lockForUpdate()->findOrFail($itemLock->id_cliente);
            $user = auth()->user();

            // Evitar doble imputación si ya fue procesado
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
                // COBRADO POR EL BANCO: imputar cuotas pendientes; si alguna ya se había cobrado en sucursal => Dinero en Cuenta (saldo_a_favor)
                $cod = strtoupper(trim((string) ($codigoMotivo ?: 'PAGADO')));
                $desc = EnvioBancarioItem::describirMotivo($cod, $motivoDescripcion);

                $aplicadoACuotas = 0.0;
                $excedenteDobleCobro = 0.0;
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

                        $aplicar = min($impEnviadoCuota, $saldoPendiente);
                        $sobrante = round(max(0.0, $impEnviadoCuota - $aplicar), 2);

                        $nuevoSaldo = max(0, round($saldoPendiente - $aplicar, 2));
                        $cuota->update([
                            'entrego'            => round((float) $cuota->entrego + $aplicar, 2),
                            'saldo_actual'       => $nuevoSaldo,
                            'fecha_cobro'        => $nuevoSaldo <= 0 ? $fecha : $cuota->fecha_cobro,
                            'medio_pago'         => $banco,
                            'banco_envio'        => $banco,
                            'fecha_ultimo_envio' => $fecha,
                            'estado_bancario'    => 'COB',
                            'obs_devolucion'     => null,
                        ]);

                        $aplicadoACuotas += $aplicar;
                        $excedenteDobleCobro += $sobrante;

                        if ($cuota->credito) {
                            $creditosVerificarCancelacion[$cuota->credito->id] = $cuota->credito;
                        }
                    }

                    // Verificar si alguno de los créditos quedó 100% cancelado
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

                if ($excedenteDobleCobro > 0) {
                    $saldoFavAnt = round((float) ($cliente->saldo_a_favor ?? 0), 2);
                    $saldoFavNue = round($saldoFavAnt + $excedenteDobleCobro, 2);
                    $cliente->update([
                        'saldo_a_favor'      => $saldoFavNue,
                        'estado_banco'       => 'COB',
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
                        'estado_banco'       => 'COB',
                        'fecha_estado_banco' => $fecha,
                    ]);
                }

                $resFinal = ($excedenteDobleCobro > 0 && $aplicadoACuotas <= 0) ? 'doble_cobro_favor' : 'cobrado';
                $motivoFinal = $excedenteDobleCobro > 0
                    ? "{$desc} (Doble cobro: $" . number_format($excedenteDobleCobro, 2, ',', '.') . " acreditados a Dinero en Cuenta)"
                    : $desc;

                $itemLock->update([
                    'resultado'                => $resFinal,
                    'codigo_motivo'            => $cod,
                    'motivo_descripcion'       => $motivoFinal,
                    'importe_cobrado'          => $importeTotalCobrado,
                    'importe_a_favor_generado' => $excedenteDobleCobro,
                    'fecha_resultado'          => $fecha,
                ]);
            }

            if ($envio) {
                $envio->recalcularTotales();
            }

            return $itemLock->fresh();
        });
    }
}
