<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use OwenIt\Auditing\Contracts\Auditable;

class Cliente extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'clientes';

    protected $fillable = [
        'dni', 'cuit', 'nombre', 'medio_pago_preferido', 'cbu', 'id_sucursal', 'nro_cuenta', 'tipo_haber',
        'saldo', 'saldo_a_favor', 'limite', 'max_cuotas', 'suspendido', 'obs', 'estado_banco', 'fecha_estado_banco',
        'direccion', 'id_localidad', 'email', 'tel1', 'tel2',
        'familiar', 'tipo_familiar', 'direccion_familiar', 'id_localidad_familiar', 'email_familiar', 'tel_familiar',
        'trabajo', 'direccion_trabajo', 'id_localidad_trabajo', 'tel_trabajo'
    ];

    protected $casts = [
        'saldo' => 'decimal:2',
        'saldo_a_favor' => 'decimal:2',
        'limite' => 'decimal:2',
        'suspendido' => 'boolean',
    ];

    /**
     * Determina si el cliente tiene historial operativo o deuda que impida su eliminación.
     */
    public function tieneHistorial(): bool
    {
        return $this->creditos()->exists()
            || abs((float) $this->saldo) > 0.009
            || $this->ventas()->exists()
            || $this->recibos()->exists();
    }

    /**
     * Deuda en Cuenta Corriente abierta (sin cuotas), derivada del campo `saldo`.
     * Convención consolidada con db.mdb: `saldo < 0` significa deuda del cliente (ej. -1571150.06 => debe $1.571.150,06).
     */
    public function getDeudaCuentaCorrienteAttribute(): float
    {
        $raw = (float) ($this->saldo ?? 0);
        return $raw < 0 ? round(abs($raw), 2) : 0.0;
    }

    // Relación con la Sucursal de alta
    public function sucursal(): BelongsTo {
        return $this->belongsTo(Sucursal::class, 'id_sucursal');
    }

    // Relación con la Localidad de residencia
    public function localidad(): BelongsTo {
        return $this->belongsTo(Localidad::class, 'id_localidad');
    }

    // Relación con la Localidad del Familiar
    public function localidadFamiliar(): BelongsTo {
        return $this->belongsTo(Localidad::class, 'id_localidad_familiar');
    }

    // Relación con la Localidad del Trabajo
    public function localidadTrabajo(): BelongsTo {
        return $this->belongsTo(Localidad::class, 'id_localidad_trabajo');
    }

    /**
     * Los clientes que este Titular ha autorizado.
     */
    public function autorizados(): BelongsToMany
    {
        return $this->belongsToMany(
            Cliente::class,                // Modelo relacionado (sí mismo)
            'cliente_autorizados',         // Tabla pivot
            'id_titular',                  // Clave foránea local en la pivot
            'id_autorizado'                // Clave foránea externa en la pivot
        )->withPivot(['id', 'relacion_aut', 'fecha_autorizado', 'limite_aut']) // 'id' = PK de cliente_autorizados (usado por creditos.id_autorizado)
        ->withTimestamps();
    }

    /**
     * El o los titulares que han autorizado a este cliente como adicional.
     */
    public function titulares(): BelongsToMany
    {
        return $this->belongsToMany(
            Cliente::class,
            'cliente_autorizados',
            'id_autorizado',
            'id_titular'
        )->withPivot(['relacion_aut', 'fecha_autorizado', 'limite_aut'])
        ->withTimestamps();
    }

    /**
     * Devuelve el límite efectivo del cliente.
     * Prioriza siempre el límite propio de la cuenta (`clientes.limite`).
     * Solo si el cliente no tiene límite propio (> 0) y actúa como autorizado de OTRO titular
     * (`id_titular != id`), hereda `cliente_autorizados.limite_aut` o el límite de ese titular.
     * Esto evita que filas heredadas de auto-referencia (`id_titular == id_autorizado`)
     * con un `limite_aut` viejo (ej. $500) pisen el límite real de `clientes.limite`.
     */
    public function getLimiteEfectivoAttribute(): float
    {
        $limitePropio = round((float) ($this->limite ?? 0), 2);
        if ($limitePropio > 0) {
            return $limitePropio;
        }

        // Si no tiene cuenta/límite propio, revisar si opera como autorizado de otro titular
        $relacion = $this->titulares()
            ->where('cliente_autorizados.id_titular', '!=', $this->id)
            ->first();

        if ($relacion) {
            if ($relacion->pivot->limite_aut !== null && (float) $relacion->pivot->limite_aut > 0) {
                return round((float) $relacion->pivot->limite_aut, 2);
            }
            if ((float) ($relacion->limite ?? 0) > 0) {
                return round((float) $relacion->limite, 2);
            }
        }

        return $limitePropio;
    }

    public function creditos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Credito::class, 'id_cliente');
    } 

    // Relación con las novedades del cliente
    public function novedades()
    {
        return $this->hasMany(ClienteNovedad::class, 'id_cliente')->latest();
    }

    // Relación con los recibos de pago / cobranzas
    public function recibos(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Recibo::class, 'id_cliente')->latest('fecha');
    }

    // Relación con las ventas / facturación
    public function ventas(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Venta::class, 'id_cliente')->latest('fecha');
    }

    // Relación con el histórico de envíos y devoluciones bancarias (BTF / Banco Chubut)
    public function enviosBancariosItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(EnvioBancarioItem::class, 'id_cliente')->orderByDesc('fecha_resultado')->orderByDesc('id');
    }

    /**
     * Evalúa el estado crediticio completo del cliente (mora, suspensión, límite y cuotas).
     */
    public function estadoCrediticio(float $montoSolicitado = 0): array
    {
        $suspendido = (bool) $this->suspendido;
        $limiteEfectivo = (float) ($this->limite_efectivo ?? $this->limite ?? 0);

        // Deuda exigible acumulada consolidada: cuotas impagas de créditos + saldo deudor en Cuenta Corriente
        $cuotasImpagas = Cuota::whereHas('credito', function ($q) {
            $q->where('id_cliente', $this->id)
              ->whereNull('fecha_cancelacion');
        })->with(['credito.presentacion'])->where('saldo_actual', '>', 0)->get();

        $deudaCuotas = round((float) $cuotasImpagas->sum('saldo_actual'), 2);
        $deudaCtaCte = $this->deuda_cuenta_corriente;
        $deudaAcumulada = round($deudaCuotas + $deudaCtaCte, 2);
        $disponible = max(0, round($limiteEfectivo - $deudaAcumulada, 2));

        // Detección precisa de mora por cuota:
        // 1. Cuotas impagas con intereses por mora > 0
        // 2. Cuotas impagas cuyo lote exigible (presentación origen + num_cuota) es
        //    ESTRICTAMENTE ANTERIOR al lote activo de su jurisdicción (atrasadas de meses previos).
        //    Las cuotas de este mes (lote == loteActivo) y futuras (lote > loteActivo) están AL DÍA.
        $cuotasEnMora = $cuotasImpagas->filter(function ($c) {
            if (!empty($c->fecha_cobro)) {
                return false;
            }
            if ((float) $c->intereses > 0) {
                return true;
            }

            $pres = $c->credito?->presentacion;
            if (!$pres) {
                return false;
            }

            $idProvincia = (int) ($pres->id_provincia
                ?? (in_array((int) ($c->credito?->id_sucursal ?? 1), [1, 2], true) ? 2 : 1));
            $loteActivo = Presentacion::getNumeroActivaParaProvincia($idProvincia);
            if ($loteActivo <= 0) {
                return false;
            }

            $loteCuota = (int) $pres->numero + (int) ($c->num_cuota ?? 1);
            return $loteCuota < $loteActivo;
        });

        $tieneMora = $cuotasEnMora->isNotEmpty();
        $totalMora = (float) $cuotasEnMora->sum('saldo_actual');

        $detalleMora = [];
        foreach ($cuotasEnMora->take(5) as $c) {
            $numCredito = $c->credito?->full_identificador ?? ('#' . $c->id_credito);
            $loteCuota = $c->credito?->presentacion
                ? ((int) $c->credito->presentacion->numero + (int) ($c->num_cuota ?? 1))
                : '-';
            $detalleMora[] = "Cuota {$c->num_cuota}/{$c->credito?->cantidad_cuotas} (Crédito {$numCredito}, Lote {$loteCuota}) - Saldo: $" . number_format((float)$c->saldo_actual, 2, ',', '.');
        }
        if ($cuotasEnMora->count() > 5) {
            $detalleMora[] = "... y " . ($cuotasEnMora->count() - 5) . " cuotas más con mora.";
        }

        $motivosBloqueo = [];
        if ($suspendido) {
            $motivosBloqueo[] = "El cliente se encuentra SUSPENDIDO para operar créditos.";
        }
        if ($tieneMora) {
            $motivosBloqueo[] = "El cliente registra MORA en " . $cuotasEnMora->count() . " cuota(s) por un total de $" . number_format($totalMora, 2, ',', '.') . ".";
        }
        if ($montoSolicitado > 0 && ($deudaAcumulada + $montoSolicitado) > $limiteEfectivo) {
            $superaPor = ($deudaAcumulada + $montoSolicitado) - $limiteEfectivo;
            $motivosBloqueo[] = "El importe solicitado ($" . number_format($montoSolicitado, 2, ',', '.') . ") supera el límite disponible ($" . number_format($disponible, 2, ',', '.') . ") por $" . number_format($superaPor, 2, ',', '.') . " [Límite actual: $" . number_format($limiteEfectivo, 2, ',', '.') . " | Deuda: $" . number_format($deudaAcumulada, 2, ',', '.') . "].";
        }

        $habilitado = empty($motivosBloqueo);

        return [
            'habilitado' => $habilitado,
            'suspendido' => $suspendido,
            'tiene_mora' => $tieneMora,
            'total_mora' => $totalMora,
            'cuotas_mora_count' => $cuotasEnMora->count(),
            'detalle_mora' => $detalleMora,
            'limite_total' => $limiteEfectivo,
            'deuda_cuotas' => $deudaCuotas,
            'deuda_ctacte' => $deudaCtaCte,
            'deuda_acumulada' => $deudaAcumulada,
            'limite_disponible' => $disponible,
            'max_cuotas' => (int) ($this->max_cuotas ?? 4),
            'motivos_bloqueo' => $motivosBloqueo,
        ];
    }

    /**
     * Calcula de forma precisa y unificada el estado y resumen de cuotas del cliente:
     * - Deuda total (todo lo que falta pagar)
     * - Lo atrasado (lo que quedó pendiente de meses anteriores)
     * - Lo que tiene que pagar este mes (mes actual / lote activo)
     * - Total a pagar inmediato (atrasado + este mes)
     * - Lo que tiene que pagar en los próximos 3 meses (desglose por mes)
     */
    public function calcularResumenCuotas(?int $sucursalId = null): array
    {
        $sucursalId = $sucursalId ?? $this->id_sucursal ?? 1;
        $presentacionActiva = Presentacion::activaParaSucursal($sucursalId);
        $loteActivo = $presentacionActiva ? (int)$presentacionActiva->numero : 0;

        $cuotasPendientes = Cuota::whereHas('credito', function ($q) {
            $q->where('id_cliente', $this->id)
              ->whereNull('fecha_cancelacion');
        })
        ->where('saldo_actual', '>', 0)
        ->whereNull('fecha_cobro')
        ->with(['credito.presentacion', 'credito.sucursal'])
        ->get();

        $deudaTotal = 0.0;
        $atrasado = 0.0;
        $esteMes = 0.0;
        $cuotasAtrasadas = [];
        $cuotasEsteMes = [];

        $proximosMeses = [
            1 => [
                'numero_mes' => 1,
                'lote'       => $loteActivo > 0 ? $loteActivo + 1 : 1,
                'label'      => '1° Mes Próx.',
                'total'      => 0.0,
                'cuotas'     => [],
            ],
            2 => [
                'numero_mes' => 2,
                'lote'       => $loteActivo > 0 ? $loteActivo + 2 : 2,
                'label'      => '2° Mes Próx.',
                'total'      => 0.0,
                'cuotas'     => [],
            ],
            3 => [
                'numero_mes' => 3,
                'lote'       => $loteActivo > 0 ? $loteActivo + 3 : 3,
                'label'      => '3° Mes Próx.',
                'total'      => 0.0,
                'cuotas'     => [],
            ],
        ];
        $posteriores = 0.0;

        foreach ($cuotasPendientes as $c) {
            $saldo = (float) $c->saldo_actual;
            $deudaTotal += $saldo;

            $nroCuota = (int) ($c->num_cuota ?? 1);
            $loteCuota = (int) ($c->lote_calculado ?? (($c->credito?->presentacion?->numero ?? 0) + $nroCuota));

            $cuotaItem = [
                'id'            => $c->id,
                'id_credito'    => $c->id_credito,
                'identificador' => $c->credito?->full_identificador ?? ('#' . $c->id_credito),
                'num_cuota'     => $nroCuota,
                'lote'          => $loteCuota,
                'saldo'         => $saldo,
                'vencimiento'   => $c->fecha_vencimiento ? $c->fecha_vencimiento->format('d/m/Y') : null,
            ];

            if ($loteActivo > 0) {
                if ($loteCuota < $loteActivo) {
                    $atrasado += $saldo;
                    $cuotasAtrasadas[] = $cuotaItem;
                } elseif ($loteCuota === $loteActivo) {
                    $esteMes += $saldo;
                    $cuotasEsteMes[] = $cuotaItem;
                } elseif ($loteCuota === $loteActivo + 1) {
                    $proximosMeses[1]['total'] += $saldo;
                    $proximosMeses[1]['cuotas'][] = $cuotaItem;
                } elseif ($loteCuota === $loteActivo + 2) {
                    $proximosMeses[2]['total'] += $saldo;
                    $proximosMeses[2]['cuotas'][] = $cuotaItem;
                } elseif ($loteCuota === $loteActivo + 3) {
                    $proximosMeses[3]['total'] += $saldo;
                    $proximosMeses[3]['cuotas'][] = $cuotaItem;
                } else {
                    $posteriores += $saldo;
                }
            } else {
                $venc = $c->fecha_vencimiento;
                $ahora = now();
                if ($venc && $venc->lt($ahora->copy()->startOfMonth())) {
                    $atrasado += $saldo;
                    $cuotasAtrasadas[] = $cuotaItem;
                } elseif ($venc && $venc->between($ahora->copy()->startOfMonth(), $ahora->copy()->endOfMonth())) {
                    $esteMes += $saldo;
                    $cuotasEsteMes[] = $cuotaItem;
                } else {
                    $proximosMeses[1]['total'] += $saldo;
                    $proximosMeses[1]['cuotas'][] = $cuotaItem;
                }
            }
        }

        $deudaCuotas = round($deudaTotal, 2);
        $deudaCtaCte = $this->deuda_cuenta_corriente;
        $saldoAFavor = max(0.0, round((float) ($this->saldo_a_favor ?? 0), 2));
        $compensableFavor = round(min($deudaCtaCte, $saldoAFavor), 2);
        $deudaCtaCteNeta = round(max(0.0, $deudaCtaCte - $compensableFavor), 2);

        $deudaTotalConsolidada = round($deudaCuotas + $deudaCtaCteNeta, 2);

        $totalAPagar = round($atrasado + $esteMes + $deudaCtaCteNeta, 2);
        $totalProx3 = round($proximosMeses[1]['total'] + $proximosMeses[2]['total'] + $proximosMeses[3]['total'], 2);

        $limiteTotal = (float) ($this->limite_efectivo ?? $this->limite ?? 0);
        $limiteDisponible = max(0, round($limiteTotal - $deudaTotalConsolidada, 2));

        return [
            'deuda_cuotas'             => $deudaCuotas,
            'deuda_ctacte'             => $deudaCtaCte,
            'saldo_a_favor'            => $saldoAFavor,
            'compensable_favor_ctacte' => $compensableFavor,
            'deuda_ctacte_neta'        => $deudaCtaCteNeta,
            'deuda_total'              => $deudaTotalConsolidada,
            'atrasado'                 => round($atrasado, 2),
            'cuotas_atrasadas'         => $cuotasAtrasadas,
            'este_mes'                 => round($esteMes, 2),
            'cuotas_este_mes'          => $cuotasEsteMes,
            'total_a_pagar'            => $totalAPagar,
            'proximos_meses'           => $proximosMeses,
            'total_proximos_3_meses'   => $totalProx3,
            'posteriores'              => round($posteriores, 2),
            'limite_total'             => $limiteTotal,
            'limite_disponible'        => $limiteDisponible,
            'lote_activo'              => $loteActivo,
        ];
    }

    /**
     * Carga un importe a Cuenta Corriente compensando automáticamente cualquier Saldo a Favor existente.
     * Debe invocarse dentro de DB::transaction() sobre una instancia obtenida con lockForUpdate().
     */
    public function cargarCuentaCorrienteConCompensacion(float $montoCargo): array
    {
        $montoCargo = round(max(0.0, $montoCargo), 2);
        $saldoAnt = round((float) ($this->saldo ?? 0), 2);
        $saldoFavorAnt = max(0.0, round((float) ($this->saldo_a_favor ?? 0), 2));

        $compensadoFavor = round(min($montoCargo, $saldoFavorAnt), 2);
        $cargoNeto = round(max(0.0, $montoCargo - $compensadoFavor), 2);

        $saldoNuevo = round($saldoAnt - $cargoNeto, 2);
        if (abs($saldoNuevo) < 0.01) {
            $saldoNuevo = 0.00;
        }
        $saldoFavorNuevo = round(max(0.0, $saldoFavorAnt - $compensadoFavor), 2);

        $this->update([
            'saldo'         => $saldoNuevo,
            'saldo_a_favor' => $saldoFavorNuevo,
        ]);

        return [
            'monto_cargo'        => $montoCargo,
            'compensado_favor'   => $compensadoFavor,
            'cargo_neto'         => $cargoNeto,
            'saldo_anterior'     => $saldoAnt,
            'saldo_nuevo'        => $saldoNuevo,
            'deuda_ctacte_nueva' => $saldoNuevo < 0 ? round(abs($saldoNuevo), 2) : 0.0,
            'saldo_favor_ant'    => $saldoFavorAnt,
            'saldo_favor_nuevo'  => $saldoFavorNuevo,
        ];
    }

    /**
     * Acredita un importe a favor del cliente descontando primero cualquier deuda abierta en Cuenta Corriente
     * y acreditando únicamente el remanente en saldo_a_favor.
     * Debe invocarse dentro de DB::transaction() sobre una instancia obtenida con lockForUpdate().
     */
    public function acreditarConCompensacionCtaCte(float $montoAcreditar): array
    {
        $montoAcreditar = round(max(0.0, $montoAcreditar), 2);
        $saldoAnt = round((float) ($this->saldo ?? 0), 2);
        $deudaAnt = $saldoAnt < 0 ? round(abs($saldoAnt), 2) : 0.0;

        $aplicadoCtaCte = round(min($montoAcreditar, $deudaAnt), 2);
        $excedenteFavor = round(max(0.0, $montoAcreditar - $aplicadoCtaCte), 2);

        $saldoNuevo = round($saldoAnt + $aplicadoCtaCte, 2);
        if (abs($saldoNuevo) < 0.01) {
            $saldoNuevo = 0.00;
        }
        $saldoFavorAnt = max(0.0, round((float) ($this->saldo_a_favor ?? 0), 2));
        $saldoFavorNuevo = round($saldoFavorAnt + $excedenteFavor, 2);

        $this->update([
            'saldo'         => $saldoNuevo,
            'saldo_a_favor' => $saldoFavorNuevo,
        ]);

        return [
            'monto_total'        => $montoAcreditar,
            'aplicado_ctacte'    => $aplicadoCtaCte,
            'excedente_favor'    => $excedenteFavor,
            'saldo_nuevo'        => $saldoNuevo,
            'deuda_ctacte_nueva' => $saldoNuevo < 0 ? round(abs($saldoNuevo), 2) : 0.0,
            'saldo_favor_nuevo'  => $saldoFavorNuevo,
        ];
    }
}