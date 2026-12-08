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
        'prioridad',
        'regla_aplicada',
        'resultado',
        'codigo_motivo',
        'motivo_descripcion',
        'importe_cobrado',
        'importe_a_favor_generado',
        'mora_condonada',
        'fecha_resultado',
        'referencia_externa',
    ];

    protected $casts = [
        'cuotas_enviadas'          => 'array',
        'importe_enviado'          => 'decimal:2',
        'prioridad'                => 'integer',
        'importe_cobrado'          => 'decimal:2',
        'importe_a_favor_generado' => 'decimal:2',
        'mora_condonada'           => 'decimal:2',
        'fecha_resultado'          => 'date',
    ];

    public const CATALOGO_MOTIVOS = [
        // Aceptación / Cobro
        '099'              => 'Débito aplicado / cobrado (BTF 099)',
        'ACE'              => 'Débito aceptado / cobrado (BCH ACE)',
        'PAGADO'           => 'Débito cobrado / acreditado',
        'COB'              => 'Débito cobrado / acreditado',

        // Códigos Oficiales BTF (DBE v2.51)
        '001'              => 'Sin contrato / adhesión (BTF 001)',
        '002'              => 'No hay cuenta (BTF 002)',
        '003'              => 'Cuenta bloqueada / en mora (BTF 003)',
        '004'              => 'Cuenta cerrada (BTF 004)',
        '005'              => 'Cuenta vencida (BTF 005)',
        '006'              => 'Sin fondos suficientes (BTF 006)',
        '007'              => 'Excede acuerdo (BTF 007)',
        '008'              => 'Cuenta embargada (BTF 008)',
        '009'              => 'Cliente fallecido (BTF 009)',
        '085'              => 'Error en información original (BTF 085)',
        '086'              => 'Registro inconsistente (BTF 086)',

        // Etiquetas históricas TDF / BTF
        'S/FONDOS'         => 'Falta de fondos',
        'S/CONTRATO'       => 'Sin convenio / adhesión',
        'NO HAY CUENTA'    => 'Cuenta inexistente / cerrada',
        'BLOQUEO'          => 'Cuenta bloqueada / inhabilitada',
        'S/CUOTA'          => 'Sin cuota a debitar',
        'CUENTA EMBARGADA' => 'Cuenta embargada',

        // Códigos Oficiales Banco del Chubut (BCH Gestión Débitos Automáticos V2)
        'R02'              => 'Cuenta cerrada o suspendida (R02)',
        'R03'              => 'Cuenta inexistente (R03)',
        'R04'              => 'Número de cuenta / CBU inválido (R04)',
        'R05'              => 'Orden de diferimiento (R05)',
        'R06'              => 'Defectos formales (R06)',
        'R07'              => 'Solicitud de la entidad originante (R07)',
        'R08'              => 'Orden de no pagar / Stop Debit (R08)',
        'R10'              => 'Falta de fondos (R10)',
        'R14'              => 'Identificación del cliente en empresa errónea (R14)',
        'R15'              => 'Baja del servicio / sin convenio (R15)',
        'R17'              => 'Error de formato (R17)',
        'R18'              => 'Fecha de compensación errónea (R18)',
        'R19'              => 'Importe erróneo / excede tope (R19)',
        'R20'              => 'Cuenta no habilitada / moneda distinta (R20)',
        'R22'              => 'Error por solicitud del beneficiario (R22)',
        'R23'              => 'Sucursal no habilitada (R23)',
        'R24'              => 'Transacción duplicada (R24)',
        'R25'              => 'Error en registro adicional (R25)',
        'R26'              => 'Error por campo mandatario (R26)',
        'R27'              => 'Error en contador de registro (R27)',
        'R28'              => 'Rechazo primer vencimiento (R28)',
        'R29'              => 'Reversión ya efectuada por cliente (R29)',
        'R75'              => 'Fecha inválida (R75)',
        'R76'              => 'Error en código de transacción (R76)',
        'R77'              => 'Error en código de entidad (R77)',
        'R78'              => 'Error en código de sucursal (R78)',
        'R79'              => 'Error en cuenta a debitar (R79)',
        'R80'              => 'Error en código de rechazo (R80)',
        'R87'              => 'Moneda inválida (R87)',
        'R88'              => 'Error en importe / límite (R88)',
        'R91'              => 'Código de banco incompatible con moneda (R91)',
        'R93'              => 'Día no laborable (R93)',
        'R95'              => 'Reversión receptora presentada fuera de término (R95)',
        'R98'              => 'Solicitud de la entidad originante (R98)',
        'R99'              => 'Rechazo no especificado (R99)',
        'ANU'              => 'Anulado por la empresa / banco (ANU)',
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
