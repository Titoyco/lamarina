<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Nota de Presentación — {{ $envio->banco }} {{ $envio->periodo }}</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111827; margin: 28px; font-size: 13px; }
        .no-print { margin-bottom: 18px; display: flex; gap: 10px; }
        .btn { padding: 8px 14px; border: 1px solid #1e293b; background: #1e293b; color: #fff; font-weight: bold; cursor: pointer; border-radius: 6px; text-decoration: none; font-size: 12px; }
        .btn-sec { background: #fff; color: #1e293b; }
        h1 { font-size: 18px; margin: 0 0 4px 0; text-transform: uppercase; }
        .meta { color: #475569; margin-bottom: 18px; font-size: 12px; }
        .box { border: 1px solid #cbd5e1; border-radius: 8px; padding: 14px; margin-bottom: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; }
        th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; }
        .right { text-align: right; font-family: Consolas, monospace; }
        .center { text-align: center; font-family: Consolas, monospace; }
        .tot { background: #e2e8f0; font-weight: bold; }
        .firmas { margin-top: 48px; display: flex; justify-content: space-between; gap: 40px; }
        .firma { flex: 1; border-top: 1px solid #334155; padding-top: 6px; text-align: center; font-size: 11px; color: #475569; }
        @media print { .no-print { display: none; } body { margin: 12mm; } }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn" onclick="window.print()">🖨️ Imprimir Nota de Presentación</button>
        <a class="btn btn-sec" href="{{ route('bancos.envios.show', $envio->id) }}" onclick="if(window.parent && window.parent !== window){ event.preventDefault(); window.parent.postMessage('close-app-modal','*'); }">← Cerrar / Volver</a>
    </div>

    <h1>Nota de Presentación — Débito Automático ({{ $envio->banco_nombre }})</h1>
    <div class="meta">
        <strong>Empresa:</strong> LA MARINA S.A.S. • <strong>CUIT:</strong> 30-71699602-2
        @if($envio->banco === 'BTF') • <strong>Ente BTF:</strong> 148 (Banco 268) @else • <strong>Prestación BCH:</strong> CUOTAS (Sector 001) @endif
        • <strong>Estado:</strong> {{ $envio->estado_etiqueta }}
    </div>

    <div class="box">
        <table>
            <tbody>
                <tr>
                    <th style="width:28%">Archivo Presentado</th>
                    <td style="font-family:Consolas,monospace;font-weight:bold;">{{ $envio->nombre_archivo ?: '-' }}</td>
                    <th style="width:22%">Período / Lote</th>
                    <td class="center">{{ $envio->periodo }} (Lote #{{ $envio->lote_numero ?? '-' }})</td>
                </tr>
                <tr>
                    <th>Fecha de Presentación</th>
                    <td class="center">{{ ($envio->fecha_presentacion ?? $envio->fecha_envio)?->format('d/m/Y') ?? '-' }}</td>
                    <th>Modalidad</th>
                    <td>{{ $envio->modalidad === 'agrupado_cliente' ? 'Agrupado por Cliente (132 chars DBE v2.51)' : 'Individual por Crédito/Cuota (250 chars V2)' }}</td>
                </tr>
                @if($envio->banco === 'BCH')
                    <tr>
                        <th>Fechas de Vencimiento</th>
                        <td class="center" colspan="3">
                            1° Vto: <strong>{{ $envio->fecha_vto_1?->format('d/m/Y') ?? '-' }}</strong>
                            @if($envio->fecha_vto_2) &nbsp;|&nbsp; 2° Vto: <strong>{{ $envio->fecha_vto_2->format('d/m/Y') }}</strong> @endif
                            @if($envio->fecha_vto_3) &nbsp;|&nbsp; 3° Vto: <strong>{{ $envio->fecha_vto_3->format('d/m/Y') }}</strong> @endif
                        </td>
                    </tr>
                @endif
                <tr class="tot">
                    <th>Cantidad Total de Registros</th>
                    <td class="center" style="font-size:15px;">{{ number_format($envio->cantidad_registros, 0, ',', '.') }}</td>
                    <th>Importe Total Presentado</th>
                    <td class="right" style="font-size:15px;">$ {{ number_format((float) $envio->importe_enviado, 2, ',', '.') }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    @if($resumenPrioridades->isNotEmpty())
        <div class="box">
            <strong>Resumen de Composición del Lote</strong>
            <table>
                <thead>
                    <tr>
                        <th>Prioridad / Segmento</th>
                        <th class="center">Registros</th>
                        <th class="right">Importe Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($resumenPrioridades as $rp)
                        <tr>
                            <td>{{ $rp->prioridad ? "P{$rp->prioridad} · " : '' }}{{ $rp->regla_aplicada ?: 'Estándar' }}</td>
                            <td class="center">{{ number_format($rp->cant, 0, ',', '.') }}</td>
                            <td class="right">$ {{ number_format((float) $rp->total_env, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    <tr class="tot">
                        <td>TOTAL PRESENTADO</td>
                        <td class="center">{{ number_format($envio->cantidad_registros, 0, ',', '.') }}</td>
                        <td class="right">$ {{ number_format((float) $envio->importe_enviado, 2, ',', '.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if($envio->observaciones)
        <div class="box">
            <strong>Observaciones:</strong> {{ $envio->observaciones }}
        </div>
    @endif

    <div class="firmas">
        <div class="firma">Firma y Aclaración — LA MARINA S.A.S.</div>
        <div class="firma">Recepción / Sello — {{ $envio->banco_nombre }}</div>
    </div>
</body>
</html>
