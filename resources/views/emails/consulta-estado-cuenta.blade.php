<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Estado de Cuenta — Tiendas La Marina</title>
</head>
<body style="margin:0;padding:18px;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #cbd5e1;">
        <tr>
            <td style="background:#1e3a8a;color:#ffffff;padding:18px 22px;">
                <div style="font-size:18px;font-weight:900;letter-spacing:0.5px;text-transform:uppercase;">TIENDAS LA MARINA</div>
                <div style="font-size:12px;color:#bfdbfe;margin-top:3px;">Resumen de Estado de Cuenta • {{ $resultado['consultado_en'] }} hs</div>
            </td>
        </tr>
        <tr>
            <td style="padding:20px 22px;">
                <div style="font-size:11px;font-weight:bold;color:#64748b;text-transform:uppercase;">Titular</div>
                <div style="font-size:17px;font-weight:900;color:#0f172a;text-transform:uppercase;margin-bottom:16px;">{{ $resultado['nombre'] }}</div>

                <!-- 4 Cuadros -->
                <table role="presentation" width="100%" cellspacing="8" cellpadding="0" style="margin:0 -8px 14px -8px;">
                    <tr>
                        <td width="50%" style="background:#1d4ed8;color:#ffffff;padding:14px;border-radius:10px;">
                            <div style="font-size:11px;font-weight:bold;text-transform:uppercase;opacity:0.9;">TOTAL DEUDA</div>
                            <div style="font-size:20px;font-weight:900;font-family:Consolas,monospace;margin-top:4px;">$ {{ number_format($resultado['total_deuda'], 2, ',', '.') }}</div>
                        </td>
                        <td width="50%" style="background:{{ $resultado['atrasado'] > 0 ? '#dc2626' : '#0d9488' }};color:#ffffff;padding:14px;border-radius:10px;">
                            <div style="font-size:11px;font-weight:bold;text-transform:uppercase;opacity:0.9;">ATRASADO</div>
                            <div style="font-size:20px;font-weight:900;font-family:Consolas,monospace;margin-top:4px;">$ {{ number_format($resultado['atrasado'], 2, ',', '.') }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td width="50%" style="background:#d97706;color:#ffffff;padding:14px;border-radius:10px;">
                            <div style="font-size:11px;font-weight:bold;text-transform:uppercase;opacity:0.9;">INTERESES</div>
                            <div style="font-size:20px;font-weight:900;font-family:Consolas,monospace;margin-top:4px;">$ {{ number_format($resultado['intereses'], 2, ',', '.') }}</div>
                        </td>
                        <td width="50%" style="background:#059669;color:#ffffff;padding:14px;border-radius:10px;">
                            <div style="font-size:11px;font-weight:bold;text-transform:uppercase;opacity:0.9;">A PAGAR</div>
                            <div style="font-size:20px;font-weight:900;font-family:Consolas,monospace;margin-top:4px;">$ {{ number_format($resultado['a_pagar'], 2, ',', '.') }}</div>
                        </td>
                    </tr>
                </table>

                <!-- Límite y Disponible -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="12" style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;margin-bottom:16px;">
                    <tr>
                        <td width="50%">
                            <div style="font-size:11px;font-weight:bold;color:#475569;text-transform:uppercase;">Límite Asignado</div>
                            <div style="font-size:16px;font-weight:900;font-family:Consolas,monospace;color:#0f172a;margin-top:2px;">$ {{ number_format($resultado['limite'], 2, ',', '.') }}</div>
                        </td>
                        <td width="50%" align="right">
                            <div style="font-size:11px;font-weight:bold;color:#475569;text-transform:uppercase;">Disponible</div>
                            <div style="font-size:16px;font-weight:900;font-family:Consolas,monospace;color:{{ $resultado['disponible'] > 0 ? '#059669' : '#dc2626' }};margin-top:2px;">$ {{ number_format($resultado['disponible'], 2, ',', '.') }}</div>
                        </td>
                    </tr>
                </table>

                <!-- Próximos 4 Meses -->
                <div style="font-size:11px;font-weight:900;color:#334155;text-transform:uppercase;margin-bottom:8px;">Próximos Descuentos Programados</div>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;margin-bottom:16px;">
                    @foreach($resultado['proximos_meses'] as $mes)
                        <tr style="border-bottom:1px solid #e2e8f0;">
                            <td style="font-size:12px;font-weight:bold;color:#0f172a;">{{ $mes['titulo'] }} <span style="font-weight:normal;color:#64748b;">({{ $mes['nombre'] }})</span></td>
                            <td align="right" style="font-size:14px;font-weight:900;font-family:Consolas,monospace;color:{{ $mes['monto'] > 0 ? '#0f172a' : '#94a3b8' }};">$ {{ number_format($mes['monto'], 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </table>

                <!-- Últimos Informes del Banco -->
                <div style="font-size:11px;font-weight:900;color:#334155;text-transform:uppercase;margin-bottom:8px;">
                    Últimos Informes del Banco
                    @if(!empty($resultado['banco_ultima_fecha']))
                        <span style="font-weight:normal;color:#64748b;">({{ $resultado['banco_ultima_fecha'] }})</span>
                    @endif
                </div>
                @if(!empty($resultado['informes_banco']))
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:collapse;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:14px;">
                        @foreach($resultado['informes_banco'] as $inf)
                            <tr style="border-bottom:1px solid #e2e8f0;">
                                <td style="font-size:12px;color:#0f172a;">
                                    <strong style="color:{{ $inf['es_ok'] ? '#059669' : '#dc2626' }};">{{ $inf['estado_label'] }}</strong>
                                    @if(!empty($inf['codigo']))
                                        <span style="font-family:Consolas,monospace;">({{ $inf['codigo'] }})</span>
                                    @endif
                                    @if(!empty($inf['descripcion']))
                                        <div style="font-size:11px;color:#475569;">{{ $inf['descripcion'] }}</div>
                                    @endif
                                </td>
                                <td align="right" style="font-size:13px;font-weight:900;font-family:Consolas,monospace;white-space:nowrap;color:{{ $inf['es_ok'] ? '#059669' : '#dc2626' }};">
                                    @if($inf['monto'] !== null)
                                        $ {{ number_format($inf['monto'], 2, ',', '.') }}
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </table>
                @else
                    <div style="font-size:12px;color:#64748b;font-style:italic;margin-bottom:14px;">Sin informes bancarios registrados hasta la fecha.</div>
                @endif

                <div style="font-size:11px;color:#94a3b8;text-align:center;border-top:1px solid #e2e8f0;padding-top:12px;">
                    Información generada automáticamente por Tiendas La Marina. Ante cualquier consulta acercate a tu sucursal.
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
