<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Contracts\Auditable;

class Venta extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'ventas';

    protected $fillable = [
        'id_operacion',
        'id_sucursal',
        'id_caja_sesion',
        'id_usuario',
        'id_punto_venta',
        'tipo_emision',
        'id_cliente',
        'cliente_nombre',
        'cliente_documento',
        'punto_venta',
        'numero_factura',
        'cae',
        'cae_vencimiento',
        'afip_qr',
        'datos_fiscales',
        'comprobante',
        'tipo_comprobante',
        'fecha',
        'medio_pago',
        'id_medio_pago',
        'pagos',
        'numero_cupon',
        'subtotal',
        'recargo',
        'descuento',
        'total',
        'id_credito',
        'cuotas_credito',
        'valor_cuota_credito',
        'estado',
        'observaciones',
    ];

    protected $casts = [
        'fecha' => 'datetime',
        'subtotal' => 'decimal:2',
        'recargo' => 'decimal:2',
        'descuento' => 'decimal:2',
        'total' => 'decimal:2',
        'valor_cuota_credito' => 'decimal:2',
        'cuotas_credito' => 'integer',
        'punto_venta' => 'integer',
        'numero_factura' => 'integer',
        'cae_vencimiento' => 'date',
        'datos_fiscales' => 'array',
        'pagos' => 'array',
    ];
    public function getRecargoFinanciacionAttribute(): float
    {
        return (float) ($this->recargo ?? 0);
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class, 'id_sucursal');
    }

    public function cajaSesion(): BelongsTo
    {
        return $this->belongsTo(CajaSesion::class, 'id_caja_sesion');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function puntoVenta(): BelongsTo
    {
        return $this->belongsTo(PuntoVenta::class, 'id_punto_venta');
    }

    public function getEsFiscalHasarAttribute(): bool
    {
        return $this->tipo_emision === 'fiscal_hasar';
    }

    public function getEsArcaDigitalAttribute(): bool
    {
        return $this->tipo_emision === 'arca_wsfe';
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class, 'id_credito');
    }

    public function medioPago(): BelongsTo
    {
        return $this->belongsTo(MedioPago::class, 'id_medio_pago');
    }

    public function items(): HasMany
    {
        return $this->hasMany(VentaItem::class, 'id_venta');
    }

    public function scopePorSucursal($query, $sucursalId)
    {
        return $query->where('id_sucursal', $sucursalId);
    }

    public function scopePorProvincia($query, $provinciaId)
    {
        return $query->whereHas('sucursal', function ($q) use ($provinciaId) {
            $q->where('id_provincia', $provinciaId);
        });
    }

    public function getMedioPagoFormateadoAttribute(): string
    {
        if ($this->medio_pago === 'multipago' && !empty($this->pagos) && is_array($this->pagos)) {
            $nombres = array_map(fn($p) => $p['nombre'] ?? $p['medio_pago'] ?? '', $this->pagos);
            return 'Múltiples (' . implode(' + ', array_filter($nombres)) . ')';
        }
        return match ($this->medio_pago) {
            'presupuesto'      => 'Presupuesto (Sin Cobro)',
            'credito_personal' => 'Crédito Personal',
            'cuenta_corriente' => 'Cuenta Corriente',
            'saldo_a_favor'    => 'Saldo a Favor',
            'cambio'           => 'Cambio de Mercadería',
            'tarjeta_debito'   => 'Tarjeta Débito',
            'tarjeta_credito'  => 'Tarjeta Crédito',
            'transferencia'    => 'Transferencia',
            'multipago'        => 'Múltiples Medios',
            default            => 'Efectivo',
        };
    }

    public function getEsCreditoPersonalAttribute(): bool
    {
        return $this->medio_pago === 'credito_personal';
    }

    public function getEsConsumidorFinalAttribute(): bool
    {
        return is_null($this->id_cliente);
    }

    public function isPresupuesto(): bool
    {
        return $this->tipo_comprobante === 'PRESUPUESTO' || $this->estado === 'presupuesto';
    }

    public function isRemito(): bool
    {
        return $this->tipo_comprobante === 'REMITO' || $this->estado === 'remito';
    }

    public function isNotaCredito(): bool
    {
        return in_array(strtoupper((string) $this->tipo_comprobante), ['NOTA_CREDITO', 'NOTA_CREDITO_B', 'NOTA_CREDITO_A', 'NOTA_CREDITO_C', 'N_CREDITO_B', 'N_CREDITO_A']);
    }

    public function isFacturaA(): bool
    {
        return $this->tipo_comprobante === 'FACTURA_A';
    }

    public function isFacturaB(): bool
    {
        return $this->tipo_comprobante === 'FACTURA_B' || empty($this->tipo_comprobante);
    }

    public function isFacturaC(): bool
    {
        return $this->tipo_comprobante === 'FACTURA_C';
    }

    public function isFactura(): bool
    {
        return in_array($this->tipo_comprobante, ['FACTURA_A', 'FACTURA_B', 'FACTURA_C', null, '']) && !$this->isPresupuesto() && !$this->isRemito() && !$this->isNotaCredito();
    }

    public function isFiscal(): bool
    {
        return ($this->isFactura() || $this->isNotaCredito()) && !$this->isPresupuesto() && !$this->isRemito();
    }

    public function getLetraComprobanteAttribute(): string
    {
        $tipo = strtoupper((string) $this->tipo_comprobante);
        if ($this->isFacturaA() || $tipo === 'NOTA_CREDITO_A') return 'A';
        if ($this->isFacturaC() || $tipo === 'NOTA_CREDITO_C') return 'C';
        if ($this->isRemito()) return 'R';
        if ($this->isPresupuesto()) return 'P';
        if ($this->isFacturaB() || $tipo === 'NOTA_CREDITO_B' || $tipo === 'NOTA_CREDITO') return 'B';
        return 'X';
    }

    public function getTipoComprobanteNombreAttribute(): string
    {
        return match (strtoupper((string) $this->tipo_comprobante)) {
            'FACTURA_A' => 'Factura A',
            'FACTURA_B' => 'Factura B',
            'FACTURA_C' => 'Factura C',
            'REMITO'    => 'Remito de Entrega',
            'PRESUPUESTO' => 'Presupuesto',
            'NOTA_CREDITO_A' => 'Nota de Crédito A',
            'NOTA_CREDITO_B' => 'Nota de Crédito B',
            'NOTA_CREDITO'   => 'Nota de Crédito',
            default => 'Factura B',
        };
    }

    public function esExentoIva(): bool
    {
        return $this->sucursal ? $this->sucursal->isTdf() : false;
    }

    public function netoGravado(): float
    {
        if ($this->esExentoIva()) {
            return 0.00;
        }
        return round((float) $this->total / 1.21, 2);
    }

    public function ivaLiquidado(): float
    {
        if ($this->esExentoIva()) {
            return 0.00;
        }
        return round((float) $this->total - $this->netoGravado(), 2);
    }

    /**
     * Factor multiplicador del descuento general del comprobante (1.0 si no hay descuento general).
     */
    public function factorDescuentoGeneral(): float
    {
        $sub = (float) ($this->subtotal ?? 0);
        $desc = (float) ($this->descuento ?? 0);
        if ($sub > 0 && $desc > 0) {
            return max(0.0, (float) $this->total / $sub);
        }
        return 1.0;
    }

    /**
     * Precio unitario neto presupuestado para un ítem, respetando tanto el descuento individual
     * del ítem como la proporción exacta del descuento general del presupuesto.
     */
    public function precioNetoPresupuestadoItem(VentaItem $item): float
    {
        $cant = max(0.0001, (float) $item->cantidad);
        $unitTrasDescItem = ((float) $item->subtotal) / $cant;
        return round($unitTrasDescItem * $this->factorDescuentoGeneral(), 2);
    }

    /**
     * Resumen consolidado de facturación (pendiente / parcial / completo) de un Presupuesto.
     */
    public function resumenFacturacionPresupuesto(): array
    {
        $facturasRaw = $this->datos_fiscales['facturas_presupuesto'] ?? [];
        $facturasActivas = [];
        $cantPorItem = [];

        foreach ($facturasRaw as $f) {
            if (!empty($f['anulada'])) {
                continue;
            }
            $facturasActivas[] = $f;
            foreach ($f['items'] ?? [] as $fi) {
                $iid = (int) ($fi['presupuesto_item_id'] ?? 0);
                if ($iid > 0) {
                    $cantPorItem[$iid] = round(($cantPorItem[$iid] ?? 0.0) + (float) ($fi['cantidad'] ?? 0), 2);
                }
            }
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $totalPresup = 0.0;
        $totalFact = 0.0;
        $totalPend = 0.0;

        foreach ($items as $it) {
            $orig = (float) $it->cantidad;
            $fact = min($orig, (float) ($cantPorItem[$it->id] ?? 0.0));
            $pend = max(0.0, round($orig - $fact, 2));
            $totalPresup += $orig;
            $totalFact += $fact;
            $totalPend += $pend;
        }

        $estadoFact = 'pendiente';
        if ($totalPresup > 0 && $totalPend <= 0.001) {
            $estadoFact = 'completo';
        } elseif ($totalFact > 0.001) {
            $estadoFact = 'parcial';
        }

        $sub = (float) ($this->subtotal ?? 0);
        $desc = (float) ($this->descuento ?? 0);

        return [
            'facturas'                     => $facturasActivas,
            'cant_facturada_por_item'      => $cantPorItem,
            'total_unidades_presupuestadas'=> round($totalPresup, 2),
            'total_unidades_facturadas'    => round($totalFact, 2),
            'total_unidades_pendientes'    => round($totalPend, 2),
            'estado_facturacion'           => $estadoFact,
            'tiene_pendientes'             => $totalPend > 0.001,
            'factor_descuento_general'     => $this->factorDescuentoGeneral(),
            'porcentaje_descuento_general' => ($sub > 0 && $desc > 0) ? round(($desc / $sub) * 100, 2) : 0.0,
        ];
    }

    /**
     * Nombre de la condición ante IVA del receptor elegida en el POS (códigos ARCA).
     */
    public function getCondicionIvaReceptorNombreAttribute(): string
    {
        $cod = (int) ($this->datos_fiscales['condicion_iva_receptor'] ?? 0);
        return match ($cod) {
            1  => 'Responsable Inscripto',
            4  => 'IVA Sujeto Exento',
            5  => 'Consumidor Final',
            6  => 'Responsable Monotributo',
            13 => 'Monotributista Social',
            15 => 'IVA No Alcanzado',
            16 => 'Monotributo Trab. Indep. Promovido',
            default => $this->isFacturaA() ? 'Responsable Inscripto' : 'Consumidor Final',
        };
    }}
