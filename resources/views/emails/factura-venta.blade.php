<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $venta->tipo_comprobante_nombre }} {{ $venta->comprobante }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background-color: #f1f5f9; margin: 0; padding: 18px; color: #0f172a;">
    <div style="max-width: 640px; margin: 0 auto; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 10px; overflow: hidden;">
        <!-- Cabecera -->
        <div style="background: #1e40af; color: #ffffff; padding: 16px 20px;">
            <table style="width: 100%; border-collapse: collapse;">
                <tr>
                    <td style="color: #ffffff;">
                        <div style="font-size: 18px; font-weight: bold; letter-spacing: 0.5px;">
                            {{ $venta->sucursal?->nombre_fantasia ?: 'LA MARINA' }}
                        </div>
                        <div style="font-size: 11px; opacity: 0.9; margin-top: 2px;">
                            {{ $venta->sucursal?->razon_social ?: 'Tiendas la Marina SAS' }} • CUIT {{ $venta->sucursal?->cuit ?: '' }}
                        </div>
                        <div style="font-size: 11px; opacity: 0.85;">
                            Sucursal: {{ $venta->sucursal?->nombre ?? '' }}
                        </div>
                    </td>
                    <td style="text-align: right; color: #ffffff; vertical-align: top;">
                        <div style="font-size: 10px; text-transform: uppercase; opacity: 0.85;">ORIGINAL (CLIENTE)</div>
                        <div style="font-size: 15px; font-weight: bold;">{{ $venta->tipo_comprobante_nombre }}</div>
                        <div style="font-family: monospace; font-size: 13px; font-weight: bold; color: #fde68a;">N° {{ $venta->comprobante }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div style="padding: 18px 20px; font-size: 12.5px; line-height: 1.5;">
            <p style="margin-top: 0;">
                Hola <strong>{{ $venta->es_consumidor_final ? 'Cliente' : $venta->cliente_nombre }}</strong>,
            </p>
            <p style="margin-bottom: 12px;">
                Te enviamos tu comprobante electrónico <strong>{{ $venta->tipo_comprobante_nombre }} N° {{ $venta->comprobante }}</strong>
                @if(!empty($adjuntoPdf))
                    (también adjunto en formato <strong>PDF</strong>).
                @else
                    correspondiente a tu compra.
                @endif
            </p>

            <!-- Datos del Comprobante y Cliente -->
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px; background: #f8fafc; border: 1px solid #e2e8f0; font-size: 11.5px;">
                <tr>
                    <td style="padding: 6px 10px; color: #475569; border-bottom: 1px solid #e2e8f0;">Fecha de Emisión:</td>
                    <td style="padding: 6px 10px; font-weight: bold; text-align: right; border-bottom: 1px solid #e2e8f0;">{{ $venta->fecha ? $venta->fecha->format('d/m/Y H:i') : '-' }} hs</td>
                </tr>
                <tr>
                    <td style="padding: 6px 10px; color: #475569; border-bottom: 1px solid #e2e8f0;">Cliente / Doc:</td>
                    <td style="padding: 6px 10px; text-align: right; border-bottom: 1px solid #e2e8f0;">{{ $venta->es_consumidor_final ? 'CONSUMIDOR FINAL' : $venta->cliente_nombre }} {{ $venta->cliente_documento ? '(' . $venta->cliente_documento . ')' : '' }}</td>
                </tr>
                <tr>
                    <td style="padding: 6px 10px; color: #475569;">Medio de Pago:</td>
                    <td style="padding: 6px 10px; font-weight: bold; text-align: right;">{{ $venta->medio_pago_formateado }}</td>
                </tr>
            </table>

            <!-- Detalle de Productos -->
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 11.5px; border: 1px solid #cbd5e1;">
                <thead>
                    <tr style="background: #f1f5f9; color: #334155; text-transform: uppercase; font-size: 10px;">
                        <th style="padding: 6px 8px; text-align: left; border-bottom: 1px solid #cbd5e1;">Descripción</th>
                        <th style="padding: 6px 8px; text-align: center; border-bottom: 1px solid #cbd5e1;">Cant.</th>
                        <th style="padding: 6px 8px; text-align: right; border-bottom: 1px solid #cbd5e1;">P. Unit.</th>
                        <th style="padding: 6px 8px; text-align: right; border-bottom: 1px solid #cbd5e1;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($venta->items as $item)
                        <tr>
                            <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; font-weight: bold;">{{ $item->descripcion }}</td>
                            <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: center; font-family: monospace;">{{ number_format((float) $item->cantidad, 2, ',', '.') }}</td>
                            <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: right; font-family: monospace;">$ {{ number_format((float) $item->precio_unitario, 2, ',', '.') }}</td>
                            <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; text-align: right; font-family: monospace; font-weight: bold;">$ {{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @if((float) $venta->descuento > 0)
                        <tr>
                            <td colspan="3" style="padding: 5px 8px; text-align: right; color: #047857;">Descuento:</td>
                            <td style="padding: 5px 8px; text-align: right; font-family: monospace; color: #047857;">-$ {{ number_format((float) $venta->descuento, 2, ',', '.') }}</td>
                        </tr>
                    @endif
                    <tr style="background: #f8fafc;">
                        <td colspan="3" style="padding: 8px; text-align: right; font-weight: bold; font-size: 13px; border-top: 1.5px solid #334155;">TOTAL FACTURADO:</td>
                        <td style="padding: 8px; text-align: right; font-family: monospace; font-weight: bold; font-size: 14px; color: #047857; border-top: 1.5px solid #334155;">$ {{ number_format((float) $venta->total, 2, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>

            @if($venta->esExentoIva())
                <div style="font-size: 10.5px; color: #065f46; background: #ecfdf5; border: 1px solid #a7f3d0; padding: 6px 10px; border-radius: 6px; margin-bottom: 10px;">
                    Operación Exenta de IVA — Ley 19.640 (Área Aduanera Especial).
                </div>
            @endif

            @if($venta->cae)
                <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #1e293b; padding-top: 10px; margin-top: 10px; font-size: 11px;">
                    <tr>
                        @if($venta->afip_qr)
                            <td style="width: 82px; padding-top: 8px; vertical-align: middle;">
                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=120x120&data={{ urlencode($venta->afip_qr) }}" alt="QR ARCA" style="width: 72px; height: 72px; border: 1px solid #cbd5e1; padding: 2px;">
                            </td>
                        @endif
                        <td style="padding-top: 8px; vertical-align: middle;">
                            <div style="font-weight: bold; color: #0f172a;">ARCA / AFIP — Factura Electrónica Autorizada</div>
                            <div style="font-family: monospace; margin-top: 2px;"><strong>CAE N°:</strong> {{ $venta->cae }}</div>
                            <div style="font-family: monospace; color: #475569;"><strong>Vto. CAE:</strong> {{ $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : '-' }}</div>
                        </td>
                    </tr>
                </table>
            @endif

            <p style="font-size: 11px; color: #64748b; margin-top: 14px; margin-bottom: 0;">
                ¡Gracias por elegir {{ $venta->sucursal?->nombre_fantasia ?: 'La Marina' }}!<br>
                {{ $venta->sucursal?->direccion ?: '' }}
                @if($venta->sucursal?->telefono) • Tel: {{ $venta->sucursal->telefono }} @endif
                @if($venta->sucursal?->pagina_web) • {{ $venta->sucursal->pagina_web }} @endif
            </p>
        </div>
    </div>
</body>
</html>
