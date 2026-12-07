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
        'fecha_devolucion',
        'estado',
        'cantidad_registros',
        'importe_enviado',
        'importe_cobrado',
        'importe_rechazado',
        'id_usuario',
        'observaciones',
    ];

    protected $casts = [
        'fecha_envio'       => 'date',
        'fecha_devolucion'  => 'date',
        'importe_enviado'   => 'decimal:2',
        'importe_cobrado'   => 'decimal:2',
        'importe_rechazado' => 'decimal:2',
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

    public function recalcularTotales(): void
    {
        $items = $this->items()->get(['resultado', 'importe_enviado', 'importe_cobrado']);
        $totalEnv = (float) $items->sum('importe_enviado');
        $totalCob = (float) $items->whereIn('resultado', ['cobrado', 'doble_cobro_favor'])->sum('importe_cobrado');
        $totalRech = (float) $items->where('resultado', 'rechazado')->sum('importe_enviado');
        $pendientes = $items->where('resultado', 'pendiente')->count();

        $this->update([
            'cantidad_registros' => $items->count(),
            'importe_enviado'    => round($totalEnv, 2),
            'importe_cobrado'    => round($totalCob, 2),
            'importe_rechazado'  => round($totalRech, 2),
            'estado'             => ($items->isNotEmpty() && $pendientes === 0) ? 'procesado' : $this->estado,
            'fecha_devolucion'   => ($items->isNotEmpty() && $pendientes === 0 && !$this->fecha_devolucion) ? now()->toDateString() : $this->fecha_devolucion,
        ]);
    }
}
