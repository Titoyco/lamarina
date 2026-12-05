<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $venta->tipo_comprobante_nombre }} {{ $venta->comprobante }}</title>
    <style>
        @page { margin: 4mm 6mm; }
        body {
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            font-size: 8.5px;
            color: #0f172a;
            margin: 0;
            padding: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .header-box { padding: 2px 0; }
        .border-b { border-bottom: 1.5px solid #1e293b; padding-bottom: 5px; margin-bottom: 5px; }
        .letter-box {
            border: 1.5px solid #0f172a;
            width: 30px;
            height: 30px;
            text-align: center;
            vertical-align: middle;
            background: #f8fafc;
        }
        .letter-char { font-size: 15px; font-weight: bold; line-height: 1; }
        .letter-cod { font-size: 6.5px; font-weight: bold; color: #475569; }
        .brand { font-size: 12px; font-weight: bold; letter-spacing: 0.3px; margin: 0; }
        .muted { color: #475569; font-size: 7.5px; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .badge-exento {
            display: inline-block;
            background: #ecfdf5;
            border: 1px solid #059669;
            color: #065f46;
            font-size: 7px;
            font-weight: bold;
            padding: 1px 5px;
            margin-top: 2px;
        }
        .client-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            margin-bottom: 5px;
            font-size: 8.5px;
        }
        .items-table thead { display: table-header-group; }
        .items-table tr { page-break-inside: avoid; }
        .items-table th {
            background: #f1f5f9;
            border-top: 1px solid #94a3b8;
            border-bottom: 1px solid #94a3b8;
            padding: 3px 4px;
            font-size: 7.5px;
            text-transform: uppercase;
            text-align: left;
        }
        .items-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 2.5px 4px;
            font-size: 8px;
        }
        .footer-block { page-break-inside: avoid; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .total-row {
            border-top: 1.5px solid #0f172a;
            font-size: 10.5px;
            font-weight: bold;
            padding-top: 3px;
        }
        .cae-box {
            border-top: 1.5px solid #1e293b;
            margin-top: 6px;
            padding-top: 5px;
        }
        .credit-box {
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            padding: 3px 5px;
            font-size: 7.5px;
            margin-top: 3px;
        }
    </style>
</head>
<body>
    <div class="header-box">
        <!-- Encabezado -->
        <table class="border-b">
            <tr>
                <td style="width: 44%; vertical-align: top;">
                    <div class="brand">{{ $venta->sucursal?->nombre_fantasia ?: 'LA MARINA' }}</div>
                    <div style="font-weight: bold; text-transform: uppercase;">{{ $venta->sucursal?->razon_social ?: 'Tiendas la Marina SAS' }}</div>
                    <div class="muted">CUIT: <span class="mono">{{ $venta->sucursal?->cuit ?: '30-71699602-2' }}</span> • {{ $venta->sucursal?->condicion_iva ?: 'IVA Resp. Inscripto' }}</div>
                    @if($venta->sucursal?->ingresos_brutos)
                        <div class="muted">IIBB: {{ $venta->sucursal->ingresos_brutos }}</div>
                    @endif
                    @if($venta->sucursal?->domicilio_fiscal)
                        <div class="muted">Dom. Fiscal: {{ $venta->sucursal->domicilio_fiscal }}</div>
                    @endif
                    <div class="muted" style="margin-top: 2px;">
                        <strong>Sucursal:</strong> {{ $venta->sucursal?->nombre }}
                        @if($venta->sucursal?->direccion) — {{ $venta->sucursal->direccion }} @endif
                    </div>
                </td>
                <td style="width: 12%; text-align: center; vertical-align: top;">
                    <table style="width: 38px; margin: 0 auto;">
                        <tr>
                            <td class="letter-box">
                                <div class="letter-char">{{ $venta->letra_comprobante }}</div>
                                @if($venta->isFiscal())
                                    <div class="letter-cod">COD. {{ $venta->isFacturaA() ? '01' : ($venta->isFacturaC() ? '11' : ($venta->isNotaCredito() ? '08' : '06')) }}</div>
                                @endif
                            </td>
                        </tr>
                    </table>
                </td>
                <td style="width: 44%; text-align: right; vertical-align: top;">
                    <div style="font-size: 8px; font-weight: bold; color: #475569; text-transform: uppercase;">ORIGINAL (CLIENTE)</div>
                    <div style="font-size: 13px; font-weight: bold; text-transform: uppercase;">{{ $venta->tipo_comprobante_nombre }}</div>
                    <div class="mono" style="font-size: 11px; font-weight: bold; color: #1d4ed8;">N° {{ $venta->comprobante }}</div>
                    @if($venta->esExentoIva())
                        <div class="badge-exento">Operación Exenta de IVA - Ley 19.640 (AAE)</div>
                    @endif
                    <div class="muted" style="margin-top: 3px;">
                        Fecha: <strong>{{ $venta->fecha ? $venta->fecha->format('d/m/Y H:i') : '-' }} hs</strong> • P. Venta: {{ str_pad((string) $venta->punto_venta, 5, '0', STR_PAD_LEFT) }}
                    </div>
                </td>
            </tr>
        </table>

        <!-- Cliente -->
        <div class="client-box">
            <table>
                <tr>
                    <td style="width: 48%;">
                        <span class="muted">CLIENTE:</span>
                        <strong style="text-transform: uppercase;">{{ $venta->es_consumidor_final ? 'CONSUMIDOR FINAL' : $venta->cliente_nombre }}</strong>
                    </td>
                    <td style="width: 28%;">
                        <span class="muted">DNI / CUIT:</span>
                        <strong class="mono">{{ $venta->cliente_documento ?: 'Sin Documento' }}</strong>
                    </td>
                    <td style="width: 24%; text-align: right;">
                        <span class="muted">IVA:</span>
                        <strong>{{ $venta->isFacturaA() ? 'Resp. Inscripto' : 'Cons. Final' }}</strong>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Detalle de Ítems -->
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">#</th>
                    <th style="width: 17%;">Código</th>
                    <th style="width: 46%;">Descripción</th>
                    <th style="width: 8%;" class="text-center">Cant.</th>
                    <th style="width: 12%;" class="text-right">P. Unit.</th>
                    <th style="width: 12%;" class="text-right">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach($venta->items as $idx => $item)
                    @php
                        $cVal = (float) $item->cantidad;
                        $cFmt = (abs($cVal - round($cVal)) < 0.001) ? number_format($cVal, 0, ',', '.') : number_format($cVal, 2, ',', '.');
                    @endphp
                    <tr>
                        <td class="mono muted">{{ $idx + 1 }}</td>
                        <td class="mono muted">{{ $item->codigo_producto ?? '-' }}</td>
                        <td style="font-weight: bold;">{{ $item->descripcion }}</td>
                        <td class="mono text-center">{{ $cFmt }}</td>
                        <td class="mono text-right">${{ number_format((float) $item->precio_unitario, 2, ',', '.') }}</td>
                        <td class="mono text-right" style="font-weight: bold;">${{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="footer-block">
        <!-- Medios de Pago & Totales -->
        <table style="margin-top: 6px;">
            <tr>
                <td style="width: 52%; vertical-align: top; padding-right: 10px;">
                    <div><strong>Medio de Pago:</strong> {{ $venta->medio_pago_formateado }}</div>
                    @if($venta->credito)
                        <div class="credit-box">
                            <div><strong>Crédito Asignado:</strong> {{ $venta->credito->full_identificador }}</div>
                            <div><strong>Plan:</strong> {{ $venta->cuotas_credito }} cuota(s) de $ {{ number_format((float) $venta->valor_cuota_credito, 2, ',', '.') }}</div>
                        </div>
                    @endif
                </td>
                <td style="width: 48%; vertical-align: top;">
                    <table class="mono">
                        @if($venta->esExentoIva())
                            <tr>
                                <td class="muted">Op. Exentas (Ley 19.640):</td>
                                <td class="text-right">$ {{ number_format((float) $venta->total, 2, ',', '.') }}</td>
                            </tr>
                            <tr>
                                <td class="muted" style="color: #0f766e;">IVA Liquidado (0%):</td>
                                <td class="text-right" style="color: #0f766e;">$ 0,00</td>
                            </tr>
                        @elseif($venta->isFacturaA())
                            <tr>
                                <td class="muted">Subtotal Neto Gravado:</td>
                                <td class="text-right">$ {{ number_format($venta->netoGravado(), 2, ',', '.') }}</td>
                            </tr>
                            <tr>
                                <td class="muted">IVA Liquidado (21%):</td>
                                <td class="text-right">$ {{ number_format($venta->ivaLiquidado(), 2, ',', '.') }}</td>
                            </tr>
                        @else
                            <tr>
                                <td class="muted">Subtotal:</td>
                                <td class="text-right">$ {{ number_format((float) $venta->subtotal, 2, ',', '.') }}</td>
                            </tr>
                        @endif
                        @if((float) $venta->descuento > 0)
                            <tr>
                                <td style="color: #047857;">Descuento:</td>
                                <td class="text-right" style="color: #047857;">-$ {{ number_format((float) $venta->descuento, 2, ',', '.') }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td class="total-row">TOTAL:</td>
                            <td class="total-row text-right">$ {{ number_format((float) $venta->total, 2, ',', '.') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <!-- Pie Fiscal ARCA -->
        @if($venta->cae)
            <div class="cae-box">
                <table>
                    <tr>
                        <td style="width: 65%; vertical-align: middle;">
                            <table>
                                <tr>
                                    @if(!empty($qrDataUri))
                                        <td style="width: 50px; vertical-align: middle;">
                                            <img src="{{ $qrDataUri }}" alt="QR ARCA" style="width: 46px; height: 46px; border: 1px solid #cbd5e1; padding: 1px;">
                                        </td>
                                    @endif
                                    <td style="vertical-align: middle; padding-left: 4px;">
                                        <div style="font-weight: bold; font-size: 8.5px;">ARCA / AFIP - Factura Electrónica</div>
                                        <div class="muted">Comprobante Autorizado con Validez Fiscal Oficial • <span class="mono">RG 5003</span></div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                        <td style="width: 35%; text-align: right; vertical-align: middle;" class="mono">
                            <div style="font-weight: bold; font-size: 8.5px;">CAE N°: {{ $venta->cae }}</div>
                            <div class="muted">Vto. CAE: <strong>{{ $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : '-' }}</strong></div>
                        </td>
                    </tr>
                </table>
            </div>
        @endif
        </div>
    </div>
</body>
</html>
