<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnvioBancarioItem extends Model
{
    protected $table = 'envios_bancarios_items';

    protected $fillable = [
        'id_envio',
        'id_cliente',
        'id_credito',
        'id_cuota',
        'cuotas_enviadas',
        'nro_cuenta_banco',
        'cbu',
        'importe_enviado',
        'resultado',
        'codigo_motivo',
        'motivo_descripcion',
        'importe_cobrado',
        'importe_a_favor_generado',
        'fecha_resultado',
        'referencia_externa',
    ];

    protected $casts = [
        'cuotas_enviadas'          => 'array',
        'importe_enviado'          => 'decimal:2',
        'importe_cobrado'          => 'decimal:2',
        'importe_a_favor_generado' => 'decimal:2',
        'fecha_resultado'          => 'date',
    ];

    public const CATALOGO_MOTIVOS = [
        'PAGADO'           => 'Débito cobrado / acreditado',
        'ACE'              => 'Débito aceptado / cobrado',
        'S/FONDOS'         => 'Falta de fondos',
        'S/CONTRATO'       => 'Sin convenio / adhesión',
        'NO HAY CUENTA'    => 'Cuenta inexistente / cerrada',
        'BLOQUEO'          => 'Cuenta bloqueada / inhabilitada',
        'S/CUOTA'          => 'Sin cuota a debitar',
        'CUENTA EMBARGADA' => 'Cuenta embargada',
        'R10'              => 'Falta de fondos (R10)',
        'R02'              => 'Cuenta cerrada (R02)',
        'R03'              => 'Cuenta inexistente (R03)',
        'R04'              => 'Número de cuenta / CBU inválido (R04)',
        'R08'              => 'Orden de no pagar / Stop Debit (R08)',
        'R15'              => 'Baja del servicio / sin convenio (R15)',
        'R20'              => 'Moneda distinta / cuenta bloqueada (R20)',
        'R29'              => 'Reversión por cliente (R29)',
    ];

    public static function describirMotivo(?string $codigo, ?string $custom = null): string
    {
        if ($custom !== null && trim($custom) !== '') {
            return trim($custom);
        }
        $cod = strtoupper(trim((string) $codigo));
        if ($cod === '') {
            return '-';
        }
        return self::CATALOGO_MOTIVOS[$cod] ?? $cod;
    }

    public function envio(): BelongsTo
    {
        return $this->belongsTo(EnvioBancario::class, 'id_envio');
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'id_cliente');
    }

    public function credito(): BelongsTo
    {
        return $this->belongsTo(Credito::class, 'id_credito');
    }

    public function cuota(): BelongsTo
    {
        return $this->belongsTo(Cuota::class, 'id_cuota');
    }

    public function getMotivoLegibleAttribute(): string
    {
        return self::describirMotivo($this->codigo_motivo, $this->motivo_descripcion);
    }
}
