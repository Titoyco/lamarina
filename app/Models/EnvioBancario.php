<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnvioBancario extends Model
{
    protected $table = 'envios_bancarios';

    protected $fillable = [
        'banco',
        'id_provincia',
        'id_presentacion',
        'lote_numero',
        'periodo',
        'modalidad',
        'fecha_envio',
        'fecha_presentacion',
        'fecha_vto_1',
        'fecha_vto_2',
        'fecha_vto_3',
        'tope_envio',
        'importe_max_cuota',
        'fecha_devolucion',
        'estado',
        'fecha_confirmacion',
        'nombre_archivo',
        'cantidad_registros',
        'importe_enviado',
        'importe_cobrado',
        'importe_rechazado',
        'id_usuario',
        'observaciones',
        'omitidos_json',
    ];

    protected $casts = [
        'fecha_envio'        => 'date',
        'fecha_presentacion' => 'date',
        'fecha_vto_1'        => 'date',
        'fecha_vto_2'        => 'date',
        'fecha_vto_3'        => 'date',
        'fecha_devolucion'   => 'date',
        'fecha_confirmacion' => 'datetime',
        'tope_envio'         => 'decimal:2',
        'importe_max_cuota'  => 'decimal:2',
        'importe_enviado'    => 'decimal:2',
        'importe_cobrado'    => 'decimal:2',
        'importe_rechazado'  => 'decimal:2',
        'omitidos_json'      => 'array',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(EnvioBancarioItem::class, 'id_envio');
    }

    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class, 'id_presentacion');
    }

    public function provincia(): BelongsTo
    {
        return $this->belongsTo(Provincia::class, 'id_provincia');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function getBancoNombreAttribute(): string
    {
        return match (strtoupper((string) $this->banco)) {
            'BTF' => 'Banco Tierra del Fuego (BTF)',
            'BCH' => 'Banco del Chubut (BCH)',
            default => (string) $this->banco,
        };
    }

    public function esBorrador(): bool
    {
        return in_array((string) $this->estado, ['borrador', 'generado'], true);
    }

    public function estaConfirmado(): bool
    {
        return in_array((string) $this->estado, ['enviado', 'parcial', 'conciliado', 'procesado'], true);
    }

    public function estaConciliado(): bool
    {
        return in_array((string) $this->estado, ['conciliado', 'procesado'], true);
    }

    public function getEstadoEtiquetaAttribute(): string
    {
        return match ((string) $this->estado) {
            'borrador', 'generado' => 'Borrador (Sin confirmar)',
            'enviado'              => 'Enviado al Banco',
            'parcial'              => 'Conciliación Parcial',
            'conciliado', 'procesado' => 'Conciliado',
            'anulado'              => 'Anulado',
            default                => strtoupper((string) $this->estado),
        };
    }

    public function recalcularTotales(): void
    {
        $items = $this->items()->get(['resultado', 'importe_enviado', 'importe_cobrado']);
        $totalEnv = (float) $items->sum('importe_enviado');
        $totalCob = (float) $items->whereIn('resultado', ['cobrado', 'doble_cobro_favor'])->sum('importe_cobrado');
        $totalRech = (float) $items->where('resultado', 'rechazado')->sum('importe_enviado');
        $pendientes = $items->where('resultado', 'pendiente')->count();
        $procesados = $items->count() - $pendientes;

        $nuevoEstado = (string) $this->estado;
        $fechaDevol = $this->fecha_devolucion;

        // Nunca promover automáticamente un borrador a enviado/conciliado
        if (!$this->esBorrador() && $nuevoEstado !== 'anulado') {
            if ($items->isNotEmpty() && $pendientes === 0) {
                $nuevoEstado = 'conciliado';
                if (!$fechaDevol) {
                    $fechaDevol = now()->toDateString();
                }
            } elseif ($procesados > 0 && $pendientes > 0) {
                $nuevoEstado = 'parcial';
            } else {
                $nuevoEstado = 'enviado';
            }
        }

        $this->update([
            'cantidad_registros' => $items->count(),
            'importe_enviado'    => round($totalEnv, 2),
            'importe_cobrado'    => round($totalCob, 2),
            'importe_rechazado'  => round($totalRech, 2),
            'estado'             => $nuevoEstado,
            'fecha_devolucion'   => $fechaDevol,
        ]);
    }
}
