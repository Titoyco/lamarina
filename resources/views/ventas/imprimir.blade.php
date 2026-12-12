<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Comprobante Factura {{ $venta->comprobante }} - La Marina</title>
    @if(file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
        }
        @page {
            @if($formato === 'ticket')
                size: 80mm auto;
                margin: 0;
            @else
                size: A4 portrait;
                margin: 0;
            @endif
        }
        .a4-sheet {
            width: 100%;
            max-width: {{ request('embed') ? '100%' : '210mm' }};
            margin: 0 auto;
        }
        .half-a4-page {
            width: 100%;
        }
        .factura-items tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .factura-footer-block {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        @media print {
            .no-print { display: none !important; }
            html, body {
                width: 100% !important;
                max-width: none !important;
                min-width: 0 !important;
                height: auto !important;
                background: #ffffff !important;
                color: #000000 !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            @if($formato === 'ticket')
            .ticket-sheet {
                width: 76mm !important;
                max-width: 76mm !important;
                margin: 0 auto !important;
                padding: 3mm 2mm !important;
                border: 0 !important;
                box-shadow: none !important;
            }
            @else
            .a4-sheet {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 0 !important;
            }
            .half-a4-page {
                width: 100% !important;
                max-width: none !important;
                max-height: 146mm !important;
                padding: 5mm 7mm 3mm 7mm !important;
                margin: 0 !important;
                border: 0 !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                min-height: 0 !important;
                overflow: hidden !important;
            }
            .half-a4-page.has-next-page {
                page-break-after: always !important;
                break-after: page !important;
            }
            @endif
            .page-break { page-break-after: always; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 font-sans antialiased text-xs {{ request('embed') ? 'p-1' : 'p-3 sm:p-6' }} print:p-0">

    @if(!request('embed'))
    <!-- Barra Superior de Control de Impresión (No visible al imprimir ni en modo embebido) -->
    <div class="no-print max-w-3xl mx-auto mb-4 bg-slate-900 text-white p-3 rounded-xl shadow-lg flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center space-x-2">
            <span class="text-sm font-bold">{{ $venta->tipo_comprobante_nombre }} #{{ $venta->comprobante }}</span>
            <span class="text-xs text-slate-400 font-mono">({{ $venta->fecha ? $venta->fecha->format('d/m/Y H:i') : '' }})</span>
            @if($venta->estado === 'anulada')
                <span class="bg-rose-600 text-white font-black text-[10px] px-2 py-0.5 rounded uppercase">Anulada</span>
            @elseif($venta->estado === 'remito')
                <span class="bg-amber-600 text-white font-black text-[10px] px-2 py-0.5 rounded uppercase">Remito</span>
            @elseif($venta->estado === 'presupuesto')
                <span class="bg-purple-600 text-white font-black text-[10px] px-2 py-0.5 rounded uppercase">Presupuesto</span>
            @endif
        </div>

        <div class="flex items-center space-x-2">
            <!-- Selector de formato -->
            <a href="{{ route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'ticket']) }}" 
               class="text-xs font-bold py-1 px-2.5 rounded-lg {{ $formato === 'ticket' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}">
                🖨️ Ticket 80mm
            </a>
            <a href="{{ route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a5']) }}" 
               class="text-xs font-bold py-1 px-2.5 rounded-lg {{ $formato !== 'ticket' ? 'bg-indigo-600 text-white' : 'bg-slate-800 text-slate-300 hover:bg-slate-700' }}"
               title="Media hoja A4 (210×148 mm) — Solo Original">
                📄 Media A4 (Solo Orig.)
            </a>

            <button onclick="imprimirComprobanteVenta()" class="bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-xs py-1.5 px-4 rounded-lg shadow transition uppercase flex items-center space-x-1 cursor-pointer">
                <span>🖨️ Imprimir</span>
            </button>
            <button onclick="imprimirComprobanteVenta({ forzarMonitor: true })" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase cursor-pointer" title="Enviar directo al Monitor La Marina">
                🟢 Monitor
            </button>
            <button onclick="imprimirComprobanteVenta({ forzarWindows: true })" class="bg-slate-600 hover:bg-slate-500 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase cursor-pointer" title="Imprimir por diálogo clásico de Windows">
                🪟 Win
            </button>
            <button onclick="if(window.parent && window.parent !== window){ window.parent.postMessage('close-app-modal','*'); } else { window.close(); }" class="bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase">
                ✕ Cerrar
            </button>
        </div>
    </div>
    @endif

    @if($formato === 'ticket')
        <!-- ============================================================== -->
        <!-- FORMATO TICKET TÉRMICO (80mm)                                  -->
        <!-- ============================================================== -->
        <div class="ticket-sheet max-w-[340px] mx-auto bg-white p-4 font-mono text-[11px] leading-tight text-slate-900 border border-slate-300 print:border-0 shadow-sm print:shadow-none">
            <!-- Encabezado de Empresa -->
            <div class="text-center space-y-0.5 pb-2">
                <h1 class="text-sm font-black uppercase tracking-wider">{{ $venta->sucursal?->nombre_fantasia ?: 'LA MARINA' }}</h1>
                <p class="text-[10px] uppercase font-bold text-slate-800">{{ $venta->sucursal?->razon_social ?: 'Tiendas la Marina SAS' }}</p>
                <p class="text-[9px] text-slate-600">CUIT: {{ $venta->sucursal?->cuit ?: '30-71699602-2' }} • {{ $venta->sucursal?->condicion_iva ?: 'IVA Resp. Inscripto' }}</p>
                @if($venta->sucursal?->ingresos_brutos)
                    <p class="text-[9px] text-slate-600">IIBB: {{ $venta->sucursal->ingresos_brutos }}</p>
                @endif
                @if($venta->sucursal?->domicilio_fiscal)
                    <p class="text-[9px] text-slate-600">Dom. Fiscal: {{ $venta->sucursal->domicilio_fiscal }}</p>
                @endif
                <p class="text-[9px] font-bold text-slate-800">Sucursal: {{ $venta->sucursal?->nombre }}</p>
                @if($venta->sucursal?->direccion)
                    <p class="text-[9px] text-slate-700 font-semibold">{{ $venta->sucursal->direccion }}</p>
                @endif
                @if($venta->sucursal?->telefono || $venta->sucursal?->email)
                    <p class="text-[8px] text-slate-500">
                        @if($venta->sucursal?->telefono) Tel: {{ $venta->sucursal->telefono }} @endif
                        @if($venta->sucursal?->telefono && $venta->sucursal?->email) • @endif
                        @if($venta->sucursal?->email) {{ $venta->sucursal->email }} @endif
                    </p>
                @endif
                <p class="text-[9px] font-mono text-slate-600">{{ $venta->sucursal?->pagina_web ?: 'www.tiendaslamarina.com.ar' }}</p>
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            <!-- Datos del Comprobante -->
            <div class="space-y-0.5 text-[10px]">
                <div class="flex justify-between font-bold">
                    <span>{{ strtoupper($venta->tipo_comprobante_nombre) }} ({{ $venta->letra_comprobante }})</span>
                    <span>N° {{ $venta->comprobante }}</span>
                </div>
                @if($venta->isPresupuesto())
                    <div class="text-[9px] font-bold text-purple-700 bg-purple-50 p-1 text-center rounded border border-purple-200">
                        PRESUPUESTO / COTIZACIÓN - NO VÁLIDO COMO FACTURA
                    </div>
                @elseif($venta->isRemito())
                    <div class="text-[9px] font-bold text-amber-700 bg-amber-50 p-1 text-center rounded border border-amber-200">
                        REMITO DE SALIDA / ENTREGA - NO VÁLIDO COMO FACTURA
                    </div>
                @elseif($venta->esExentoIva())
                    <div class="text-[9px] font-bold text-slate-700 bg-slate-100 p-0.5 text-center rounded">
                        Operación Exenta de IVA - Ley 19.640 (Área Aduanera Especial)
                    </div>
                @endif
                <div class="flex justify-between text-slate-600">
                    <span>Fecha: {{ $venta->fecha ? $venta->fecha->format('d/m/Y') : '-' }}</span>
                    <span>Hora: {{ $venta->fecha ? $venta->fecha->format('H:i:s') : '-' }}</span>
                </div>
                <div class="text-slate-600">
                    P.V.: {{ str_pad($venta->punto_venta, 4, '0', STR_PAD_LEFT) }} • Cajero: {{ $venta->usuario?->name ?? 'Operador' }}
                </div>
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            <!-- Datos del Cliente -->
            <div class="text-[10px] space-y-0.5">
                <div class="font-bold uppercase">
                    Cliente: {{ $venta->cliente_nombre }}
                </div>
                @if($venta->cliente_documento)
                    <div class="text-slate-600">{{ $venta->isFacturaA() ? 'CUIT' : 'DNI/CUIT' }}: {{ $venta->cliente_documento }}</div>
                @endif
                <div class="text-slate-600">Cond. IVA: {{ $venta->condicion_iva_receptor_nombre }}</div>
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            <!-- Detalle de Artículos -->
            <div class="space-y-1 text-[10px]">
                <div class="flex justify-between font-bold border-b border-slate-300 pb-1">
                    <span>DESCRIPCIÓN</span>
                    <span>IMPORTE</span>
                </div>

                @foreach($venta->items as $it)
                    <div class="py-0.5">
                        <div class="font-bold truncate">{{ $it->descripcion }}</div>
                        <div class="flex justify-between text-[9px] text-slate-600 pl-1">
                            <span>
                                {{ number_format((float)$it->cantidad, 0) }} x ${{ number_format((float)$it->precio_unitario, 2, ',', '.') }}
                                @if((float)$it->descuento > 0 || (float)$it->descuento_porcentaje > 0)
                                    <span class="text-emerald-700 font-bold">
                                        @if((float)$it->descuento_porcentaje >= 100 || (float)$it->subtotal <= 0)
                                            (2x1 100% BONIF.)
                                        @else
                                            (-{{ number_format((float)$it->descuento_porcentaje, 0) }}%)
                                        @endif
                                    </span>
                                @endif
                            </span>
                            <span class="font-bold text-slate-900">${{ number_format((float)$it->subtotal, 2, ',', '.') }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            <!-- Totales -->
            <div class="space-y-0.5 text-[11px]">
                <div class="flex justify-between text-slate-700">
                    <span>Subtotal:</span>
                    <span>${{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                </div>
                @if((float)$venta->descuento > 0)
                    @php
                        $labelDescCambio = 'Descuento:';
                        if ($venta->datos_fiscales['es_cambio_directo'] ?? false) {
                            $labelDescCambio = ($venta->datos_fiscales['rol_cambio'] ?? '') === 'nota_credito_devolucion'
                                ? 'Aplicado a Venta por Cambio:'
                                : 'Mercadería devuelta (Cambio):';
                        }
                    @endphp
                    <div class="flex justify-between text-emerald-800 font-bold">
                        <span>{{ $labelDescCambio }}</span>
                        <span>-${{ number_format((float)$venta->descuento, 2, ',', '.') }}</span>
                    </div>
                @endif
                @if($venta->esExentoIva())
                    <div class="flex justify-between text-[10px] text-teal-800 font-bold">
                        <span>IVA (0% - Ley 19.640):</span>
                        <span>$0,00</span>
                    </div>
                @elseif($venta->isFacturaA())
                    <div class="flex justify-between text-[10px] text-slate-600">
                        <span>Neto Gravado:</span>
                        <span>${{ number_format($venta->netoGravado(), 2, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between text-[10px] text-indigo-700 font-bold">
                        <span>IVA (21%):</span>
                        <span>${{ number_format($venta->ivaLiquidado(), 2, ',', '.') }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-sm font-black border-t border-slate-400 pt-1 mt-1">
                    <span>TOTAL:</span>
                    <span>${{ number_format((float)$venta->total, 2, ',', '.') }}</span>
                </div>
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            <!-- Medio de Pago -->
            <div class="text-[10px] space-y-1">
                <div class="flex justify-between">
                    <span class="font-bold">FORMA DE PAGO:</span>
                    <span class="uppercase font-bold">{{ $venta->medio_pago_formateado }}</span>
                </div>

                @if($venta->credito)
                    <div class="p-1.5 bg-slate-50 border border-slate-300 rounded text-[9px] space-y-0.5">
                        <div class="font-black text-slate-900">CRÉDITO #{{ $venta->credito->full_identificador }}</div>
                        <div>Financiado: {{ $venta->cuotas_credito }} cuota(s) de ${{ number_format((float)$venta->valor_cuota_credito, 2, ',', '.') }}</div>
                        <div>Lote Presentación: #{{ $venta->credito->presentacion?->numero ?? '-' }}</div>
                    </div>

                    <!-- Talón de Firma para Crédito -->
                    <div class="pt-6 pb-2 text-center text-[9px] space-y-1">
                        <div class="border-b border-dotted border-slate-500 w-3/4 mx-auto mb-1"></div>
                        <div class="font-bold uppercase">Firma del Titular</div>
                        <div class="text-[8px] text-slate-500">Acepto y pagaré conforme a las condiciones de crédito.</div>
                    </div>
                @elseif($venta->isRemito())
                    <div class="pt-6 pb-2 text-center text-[9px] space-y-1">
                        <div class="border-b border-dotted border-slate-500 w-3/4 mx-auto mb-1"></div>
                        <div class="font-bold uppercase">Recibí Conforme (Firma y DNI)</div>
                        <div class="text-[8px] text-slate-500">Constancia de recepción de mercadería</div>
                    </div>
                @endif
            </div>

            <div class="border-t border-dashed border-slate-400 my-2"></div>

            @if($venta->cae)
                <div class="border-b border-dashed border-slate-400 pb-2 mb-2 text-center">
                    @if($venta->afip_qr)
                        <img crossorigin="anonymous" src="https://api.qrserver.com/v1/create-qr-code/?size=120x120&data={{ urlencode($venta->afip_qr) }}"
                             alt="QR ARCA" class="w-24 h-24 mx-auto my-1 border border-slate-300 p-1">
                    @endif
                    <div class="font-mono text-[9px] font-bold">CAE: {{ $venta->cae }}</div>
                    <div class="font-mono text-[8px] text-slate-600">Vto. CAE: {{ $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : '' }}</div>
                    <div class="text-[8px] uppercase font-bold text-slate-700 mt-0.5">Comprobante Autorizado por ARCA</div>
                </div>
            @endif

            <div class="text-center text-[8px] text-slate-500 uppercase space-y-0.5 pt-1">
                <p>Comprobante de Control Comercial Interno</p>
                <p>¡Gracias por elegir {{ $venta->sucursal?->nombre_fantasia ?: 'La Marina' }}!</p>
                <p class="font-mono lowercase">{{ $venta->sucursal?->pagina_web ?: 'www.tiendaslamarina.com.ar' }}</p>
            </div>
        </div>

    @else
        <!-- ============================================================== -->
        <!-- FORMATO MEDIA HOJA A4 EN ORIENTACIÓN A4 VERTICAL (210mm ancho) -->
        <!-- Forzado a A4 Portrait para que impresoras A4 (ej. Epson L3110) -->
        <!-- NO roten la hoja a horizontal. Cada página ocupa máx. 146mm    -->
        <!-- (media A4) e imprime SOLO ORIGINAL. Si supera media hoja,      -->
        <!-- corta automáticamente con salto de página a la 2ª media hoja.  -->
        <!-- ============================================================== -->
        @php
            $todosItems = $venta->items->values();
            $pesoItem = function ($it): float {
                $descLen = mb_strlen((string) ($it->descripcion ?? ''));
                $tienePromo = ((float) ($it->descuento ?? 0) > 0 || (float) ($it->descuento_porcentaje ?? 0) > 0);
                $extraChars = $tienePromo ? 18 : 0;
                $lineas = max(1, (int) ceil(($descLen + $extraChars) / 54));
                return $lineas === 1 ? 1.0 : (1.0 + ($lineas - 1) * 0.7);
            };

            $tieneFirmaExtra = (bool) ($venta->credito || $venta->isRemito());
            $maxUnaPagina = $tieneFirmaExtra ? 11.5 : 13.5;
            $maxPrimeraSinPie = 16.5;
            $maxContConPie = $tieneFirmaExtra ? 13.0 : 15.0;
            $maxContSinPie = 19.0;

            $pesoTotal = 0.0;
            foreach ($todosItems as $it) {
                $pesoTotal += $pesoItem($it);
            }

            $paginasItems = [];
            if ($pesoTotal <= $maxUnaPagina || $todosItems->isEmpty()) {
                $paginasItems[] = $todosItems->all();
            } else {
                $cola = $todosItems->all();
                $nroPag = 1;
                while (!empty($cola)) {
                    $pesoRestante = 0.0;
                    foreach ($cola as $it) {
                        $pesoRestante += $pesoItem($it);
                    }
                    $limiteFinal = ($nroPag === 1) ? $maxUnaPagina : $maxContConPie;
                    if ($pesoRestante <= $limiteFinal) {
                        $paginasItems[] = $cola;
                        break;
                    }

                    $limiteIntermedio = ($nroPag === 1) ? $maxPrimeraSinPie : $maxContSinPie;
                    // Evitar que la última página quede sin artículos (reservar al menos 1 ítem para el pie)
                    $bloque = [];
                    $pesoBloque = 0.0;
                    while (count($cola) > 1) {
                        $sig = $cola[0];
                        $pSig = $pesoItem($sig);
                        if (!empty($bloque) && ($pesoBloque + $pSig) > $limiteIntermedio) {
                            break;
                        }
                        $bloque[] = array_shift($cola);
                        $pesoBloque += $pSig;
                    }
                    // Si quedó vacío por un ítem gigante, tomar 1 obligatoriamente
                    if (empty($bloque) && !empty($cola)) {
                        $bloque[] = array_shift($cola);
                    }
                    $paginasItems[] = $bloque;
                    $nroPag++;
                }
            }
            $totalPaginas = count($paginasItems);
            $indiceGlobal = 0;
        @endphp

        <div class="a4-sheet space-y-4 print:space-y-0">
            @foreach($paginasItems as $pagIdx => $itemsDePagina)
                @php
                    $esPrimera = ($pagIdx === 0);
                    $esUltima = ($pagIdx === ($totalPaginas - 1));
                    $numHoja = $pagIdx + 1;
                @endphp
                <div class="half-a4-page {{ !$esUltima ? 'has-next-page' : '' }} bg-white border border-slate-300 rounded-lg p-3 shadow-sm min-h-[140mm]">

                    @if($esPrimera)
                        <!-- Encabezado Completo (Hoja 1) -->
                        <div class="flex justify-between items-start gap-2 border-b-[1.5px] border-slate-800 pb-1.5">
                            <div class="w-[46%] leading-tight space-y-0.5">
                                <div class="flex items-baseline gap-1.5 flex-wrap">
                                    <h1 class="text-base font-black tracking-wide uppercase text-slate-900 leading-none">{{ $venta->sucursal?->nombre_fantasia ?: 'LA MARINA' }}</h1>
                                    <span class="text-[9.5px] font-bold text-slate-700 uppercase">{{ $venta->sucursal?->razon_social ?: 'Tiendas la Marina SAS' }}</span>
                                </div>
                                <p class="text-[9px] text-slate-700">
                                    CUIT: <span class="font-mono font-bold">{{ $venta->sucursal?->cuit ?: '30-71699602-2' }}</span>
                                    • {{ $venta->sucursal?->condicion_iva ?: 'IVA Resp. Inscripto' }}
                                    @if($venta->sucursal?->ingresos_brutos)
                                        • IIBB: {{ $venta->sucursal->ingresos_brutos }}
                                    @endif
                                </p>
                                @if($venta->sucursal?->domicilio_fiscal)
                                    <p class="text-[8.5px] text-slate-500">Dom. Fiscal: {{ $venta->sucursal->domicilio_fiscal }}</p>
                                @endif
                                <p class="text-[8.5px] text-slate-700">
                                    <span class="font-bold">{{ $venta->sucursal?->nombre }}</span>@if($venta->sucursal?->direccion) — {{ $venta->sucursal->direccion }}@endif
                                    @if($venta->sucursal?->telefono) • Tel: {{ $venta->sucursal->telefono }}@endif
                                    • <span class="text-slate-600">{{ $venta->sucursal?->pagina_web ?: 'www.tiendaslamarina.com.ar' }}</span>
                                </p>
                            </div>

                            <!-- Letra Comprobante Centrada -->
                            <div class="w-11 h-11 shrink-0 border-2 border-slate-800 rounded flex flex-col items-center justify-center bg-slate-50">
                                <span class="text-xl font-black text-slate-900 leading-none">{{ $venta->letra_comprobante }}</span>
                                <span class="text-[7px] font-bold text-slate-600 uppercase leading-none mt-0.5">
                                    @if($venta->isFacturaA()) Cód. 01
                                    @elseif($venta->isFacturaB()) Cód. 06
                                    @elseif($venta->isFacturaC()) Cód. 11
                                    @elseif($venta->isRemito()) REM
                                    @elseif($venta->isPresupuesto()) PRE
                                    @elseif($venta->isNotaCredito()) NC
                                    @else DOC
                                    @endif
                                </span>
                            </div>

                            <!-- Número y Ejemplar (Solo Original) -->
                            <div class="w-[44%] text-right leading-tight space-y-0.5">
                                <div class="flex items-center justify-end gap-1.5">
                                    <span class="text-[8px] font-black uppercase text-slate-500 tracking-wide">ORIGINAL (CLIENTE)</span>
                                    <span class="text-sm font-black font-mono text-slate-900 leading-none">{{ strtoupper($venta->tipo_comprobante_nombre) }}</span>
                                </div>
                                <p class="text-xs font-mono font-bold text-indigo-700 leading-none">
                                    N° {{ $venta->comprobante }}
                                    @if($totalPaginas > 1)
                                        <span class="text-[9px] text-slate-500 font-sans ml-1">(Hoja {{ $numHoja }}/{{ $totalPaginas }})</span>
                                    @endif
                                </p>
                                @if($venta->isPresupuesto())
                                    <span class="inline-block text-[8px] font-bold text-purple-800 bg-purple-50 border border-purple-300 px-1.5 py-0 rounded">
                                        Presupuesto / Cotización — No válido como factura
                                    </span>
                                @elseif($venta->isRemito())
                                    <span class="inline-block text-[8px] font-bold text-amber-800 bg-amber-50 border border-amber-300 px-1.5 py-0 rounded">
                                        Remito de Entrega — No válido como factura
                                    </span>
                                @elseif($venta->esExentoIva())
                                    <span class="inline-block text-[8px] font-bold text-teal-800 bg-teal-50 border border-teal-300 px-1.5 py-0 rounded">
                                        Operación Exenta de IVA — Ley 19.640 (AAE)
                                    </span>
                                @endif
                                <p class="text-[9px] text-slate-600">
                                    Fecha: <strong>{{ $venta->fecha ? $venta->fecha->format('d/m/Y H:i') : '-' }} hs</strong>
                                    • P.V.: <span class="font-mono">{{ str_pad((string) $venta->punto_venta, 5, '0', STR_PAD_LEFT) }}</span>
                                </p>
                            </div>
                        </div>

                        <!-- Datos del Cliente (1 sola línea compacta) -->
                        <div class="my-1.5 px-2 py-1 bg-slate-50 rounded border border-slate-200 flex flex-wrap items-center justify-between gap-x-4 gap-y-0.5 text-[10px] leading-tight">
                            <div>
                                <span class="text-[8.5px] text-slate-500 font-bold uppercase mr-1">Cliente:</span>
                                <span class="font-bold uppercase text-slate-900">{{ $venta->cliente_nombre }}</span>
                            </div>
                            <div>
                                <span class="text-[8.5px] text-slate-500 font-bold uppercase mr-1">{{ $venta->isFacturaA() ? 'CUIT:' : 'DNI / CUIT:' }}</span>
                                <span class="font-mono font-bold text-slate-900">{{ $venta->cliente_documento ?: 'Sin Documento' }}</span>
                            </div>
                            <div>
                                <span class="text-[8.5px] text-slate-500 font-bold uppercase mr-1">Cond. IVA:</span>
                                <span class="font-semibold text-slate-800">{{ $venta->condicion_iva_receptor_nombre }}</span>
                            </div>
                        </div>
                    @else
                        <!-- Encabezado Continuación (Hoja 2+) -->
                        <div class="flex justify-between items-center border-b-[1.5px] border-slate-800 pb-1 mb-1.5 text-[9.5px] leading-tight">
                            <div>
                                <span class="font-black uppercase text-slate-900">{{ $venta->sucursal?->nombre_fantasia ?: 'LA MARINA' }}</span>
                                <span class="text-slate-500 ml-1">• {{ $venta->sucursal?->nombre }}</span>
                                <span class="text-slate-600 ml-2">Cliente: <strong class="uppercase text-slate-900">{{ $venta->cliente_nombre }}</strong></span>
                            </div>
                            <div class="text-right font-mono">
                                <strong class="text-slate-900">{{ strtoupper($venta->tipo_comprobante_nombre) }} ({{ $venta->letra_comprobante }}) N° {{ $venta->comprobante }}</strong>
                                <span class="text-indigo-700 font-bold ml-1.5">Hoja {{ $numHoja }} de {{ $totalPaginas }}</span>
                            </div>
                        </div>
                    @endif

                    <!-- Tabla Compacta de Artículos -->
                    <table class="factura-items w-full text-left text-[9.5px] leading-tight my-1 border border-slate-300 border-collapse">
                        <thead class="bg-slate-100 text-[8.5px] uppercase font-bold text-slate-700 border-b border-slate-300">
                            <tr>
                                <th class="py-1 px-1.5 w-7 text-center">#</th>
                                <th class="py-1 px-1.5 w-24">Código</th>
                                <th class="py-1 px-1.5">Descripción</th>
                                <th class="py-1 px-1.5 text-center w-12">Cant.</th>
                                <th class="py-1 px-1.5 text-right w-20">P. Unit.</th>
                                <th class="py-1 px-1.5 text-right w-22">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($itemsDePagina as $item)
                                @php
                                    $indiceGlobal++;
                                    $cantFloat = (float) $item->cantidad;
                                    $cantFmt = (abs($cantFloat - round($cantFloat)) < 0.001)
                                        ? number_format($cantFloat, 0, ',', '.')
                                        : number_format($cantFloat, 2, ',', '.');
                                @endphp
                                <tr>
                                    <td class="py-[2.5px] px-1.5 text-center font-mono text-slate-400 text-[8.5px]">{{ $indiceGlobal }}</td>
                                    <td class="py-[2.5px] px-1.5 font-mono text-slate-600 text-[9px] whitespace-nowrap">{{ $item->codigo_producto ?? '-' }}</td>
                                    <td class="py-[2.5px] px-1.5 font-semibold text-slate-900">
                                        {{ $item->descripcion }}
                                        @if((float)$item->descuento > 0 || (float)$item->descuento_porcentaje > 0)
                                            <span class="text-[8px] font-bold text-emerald-800 bg-emerald-50 border border-emerald-300 px-1 rounded ml-1 whitespace-nowrap">
                                                @if((float)$item->descuento_porcentaje >= 100 || (float)$item->subtotal <= 0)
                                                    2x1 100% BONIF.
                                                @else
                                                    -{{ number_format((float)$item->descuento_porcentaje, 0) }}% (-${{ number_format((float)$item->descuento, 2, ',', '.') }})
                                                @endif
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-[2.5px] px-1.5 text-center font-mono font-bold whitespace-nowrap">{{ $cantFmt }}</td>
                                    <td class="py-[2.5px] px-1.5 text-right font-mono whitespace-nowrap">${{ number_format((float)$item->precio_unitario, 2, ',', '.') }}</td>
                                    <td class="py-[2.5px] px-1.5 text-right font-mono font-bold whitespace-nowrap">
                                        @if((float)$item->subtotal <= 0 && ((float)$item->descuento > 0 || (float)$item->descuento_porcentaje >= 100))
                                            <span class="text-emerald-700">$ 0,00</span>
                                        @else
                                            ${{ number_format((float)$item->subtotal, 2, ',', '.') }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if(!$esUltima)
                        <!-- Aviso de continuación en la siguiente media hoja -->
                        <div class="mt-1.5 pt-1 border-t border-dashed border-slate-400 flex justify-between items-center text-[9px] text-slate-600 font-semibold">
                            <span>Comprobante N° {{ $venta->comprobante }} — ORIGINAL (CLIENTE)</span>
                            <span>Continúa en Hoja {{ $numHoja + 1 }} de {{ $totalPaginas }} →</span>
                        </div>
                    @else
                        <!-- Bloque indivisible de Totales + Pago + CAE/QR (solo en última hoja) -->
                        <div class="factura-footer-block">
                            <!-- Pie y Totales -->
                            <div class="flex justify-between items-start gap-3 pt-1.5 mt-1 border-t border-slate-300 text-[10px] leading-tight">
                                <div class="w-[54%] space-y-1">
                                    @if($venta->isPresupuesto())
                                        <div class="font-bold text-purple-800 uppercase text-[9.5px]">PRESUPUESTO — Documento no válido como factura</div>
                                        @if($venta->observaciones)
                                            <div class="text-[9px] text-slate-600"><strong>Obs.:</strong> {{ $venta->observaciones }}</div>
                                        @endif
                                    @else
                                        <div><strong>Medio de Pago:</strong> {{ $venta->medio_pago_formateado }}</div>
                                    @endif
                                    @if($venta->credito)
                                        <div class="px-2 py-1 bg-indigo-50 border border-indigo-200 rounded text-[9px] flex flex-wrap gap-x-3">
                                            <span><strong>Crédito:</strong> {{ $venta->credito->full_identificador }}</span>
                                            <span><strong>Plan:</strong> {{ $venta->cuotas_credito }} cuota(s) de ${{ number_format((float)$venta->valor_cuota_credito, 2, ',', '.') }}</span>
                                        </div>
                                        <div class="pt-3 flex items-center gap-2 text-[8.5px] text-slate-600">
                                            <span class="font-bold uppercase whitespace-nowrap">Firma Titular:</span>
                                            <span class="border-b border-slate-600 flex-1 max-w-[180px]">&nbsp;</span>
                                        </div>
                                    @elseif($venta->isRemito())
                                        <div class="pt-3 flex items-center gap-4 text-[8.5px] text-slate-600">
                                            <span class="flex-1 border-b border-slate-500 pb-0.5 text-center uppercase font-bold">Entregó</span>
                                            <span class="flex-1 border-b border-slate-500 pb-0.5 text-center uppercase font-bold">Recibí Conforme (Firma y DNI)</span>
                                        </div>
                                    @endif
                                </div>

                                <div class="w-[44%] space-y-0.5 text-right font-mono text-[9.5px]">
                                    @if($venta->isPresupuesto())
                                        <div class="flex justify-between text-slate-600">
                                            <span>Subtotal:</span>
                                            <span>${{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                                        </div>
                                    @elseif($venta->esExentoIva())
                                        @if((float)$venta->descuento > 0)
                                            <div class="flex justify-between text-slate-600">
                                                <span>Subtotal:</span>
                                                <span>${{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                                            </div>
                                        @endif
                                        <div class="flex justify-between text-slate-600">
                                            <span>Op. Exentas (Ley 19.640):</span>
                                            <span>${{ number_format((float)$venta->total, 2, ',', '.') }}</span>
                                        </div>
                                        <div class="flex justify-between text-teal-700 font-bold">
                                            <span>IVA Liquidado (0%):</span>
                                            <span>$0,00</span>
                                        </div>
                                    @elseif($venta->isFacturaA())
                                        <div class="flex justify-between text-slate-600">
                                            <span>Subtotal Neto Gravado:</span>
                                            <span>${{ number_format($venta->netoGravado(), 2, ',', '.') }}</span>
                                        </div>
                                        <div class="flex justify-between text-indigo-700 font-bold">
                                            <span>IVA Liquidado (21%):</span>
                                            <span>${{ number_format($venta->ivaLiquidado(), 2, ',', '.') }}</span>
                                        </div>
                                    @else
                                        <div class="flex justify-between text-slate-600">
                                            <span>Subtotal:</span>
                                            <span>${{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    @if((float)$venta->descuento > 0)
                                        @php
                                            $esCambioImp = (bool) ($venta->datos_fiscales['es_cambio_directo'] ?? false);
                                            $esNcCambioImp = ($venta->datos_fiscales['rol_cambio'] ?? '') === 'nota_credito_devolucion';
                                        @endphp
                                        @if($venta->esExentoIva() && $esCambioImp)
                                            <div class="flex justify-between text-slate-600">
                                                <span>{{ $esNcCambioImp ? 'Subtotal mercadería devuelta:' : 'Subtotal mercadería nueva:' }}</span>
                                                <span>${{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                                            </div>
                                        @endif
                                        <div class="flex justify-between text-emerald-700 font-bold">
                                            <span>{{ $esCambioImp ? ($esNcCambioImp ? 'Aplicado a Venta por Cambio:' : 'Mercadería devuelta (Cambio):') : 'Descuento / Bonificación:' }}</span>
                                            <span>-${{ number_format((float)$venta->descuento, 2, ',', '.') }}</span>
                                        </div>
                                    @endif
                                    <div class="flex justify-between text-sm font-black border-t border-slate-800 pt-0.5 text-slate-900">
                                        <span>TOTAL:</span>
                                        <span>${{ number_format((float)$venta->total, 2, ',', '.') }}</span>
                                    </div>
                                </div>
                            </div>

                            @if($venta->cae)
                                <div class="mt-1.5 pt-1.5 border-t-[1.5px] border-slate-800 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        @if($venta->afip_qr)
                                            <img crossorigin="anonymous" src="https://api.qrserver.com/v1/create-qr-code/?size=110x110&data={{ urlencode($venta->afip_qr) }}"
                                                 alt="QR ARCA" class="w-12 h-12 border border-slate-300 p-0.5 rounded shrink-0">
                                        @endif
                                        <div class="leading-tight space-y-0.5">
                                            <div class="text-[10px] font-black text-slate-900 tracking-wide">ARCA / AFIP - Factura Electrónica</div>
                                            <div class="text-[8.5px] text-slate-600">Comprobante Autorizado con Validez Fiscal Oficial • <span class="font-mono">RG 5003</span></div>
                                        </div>
                                    </div>
                                    <div class="text-right font-mono leading-tight space-y-0.5 shrink-0">
                                        <div class="text-[10px] font-bold text-slate-900">
                                            <span class="text-slate-500 uppercase font-sans text-[8.5px]">CAE N°:</span> {{ $venta->cae }}
                                        </div>
                                        <div class="text-[9.5px] font-semibold text-slate-700">
                                            <span class="text-slate-500 uppercase font-sans text-[8.5px]">Vto. CAE:</span> {{ $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : '' }}
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                </div>
            @endforeach
        </div>
    @endif

    @php
        $ventaTicketPayload = [
            'empresa'         => (string) ($venta->sucursal?->nombre_fantasia ?: 'TIENDAS LA MARINA'),
            'cuit'            => (string) ($venta->sucursal?->cuit ?? ''),
            'domicilio'       => (string) ($venta->sucursal?->direccion ?? ''),
            'titulo'          => (string) $venta->tipo_comprobante_nombre,
            'comprobante'     => (string) $venta->comprobante,
            'fecha'           => $venta->fecha ? $venta->fecha->format('d/m/Y H:i') : '',
            'cliente'         => (string) ($venta->cliente_nombre ?: 'CONSUMIDOR FINAL'),
            'cliente_doc'     => (string) ($venta->cliente_documento ?? ''),
            'items'           => $venta->items->map(function ($it) {
                return [
                    'codigo'          => (string) ($it->codigo_producto ?? ''),
                    'descripcion'     => (string) $it->descripcion,
                    'cantidad'        => (float) $it->cantidad,
                    'precio_unitario' => (float) ($it->cantidad > 0 ? round($it->subtotal / $it->cantidad, 2) : $it->precio_unitario),
                    'alicuota_iva'    => 0,
                ];
            })->values()->all(),
            'subtotal'        => (float) $venta->subtotal,
            'descuento'       => (float) $venta->descuento,
            'total'           => (float) $venta->total,
            'medio_pago'      => (string) $venta->medio_pago_formateado,
            'cae'             => (string) ($venta->cae ?? ''),
            'cae_vencimiento' => $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : '',
            'qr'              => (string) ($venta->afip_qr ?? ''),
            'leyenda_fiscal'  => $venta->esExentoIva() ? 'Operacion Exenta de IVA - Ley 19.640' : '',
            'pie'             => 'Gracias por su compra - www.tiendaslamarina.com.ar',
        ];
    @endphp
    <script src="{{ asset('js/print-monitor-client.js') }}"></script>
    <script>
        const VENTA_FORMATO = @js($formato);
        const VENTA_TICKET_DATA = @json($ventaTicketPayload);

        function imprimirComprobanteVenta(extra) {
            const tipoDoc = VENTA_FORMATO === 'ticket' ? 'facturas_ticket' : 'facturas_a4';
            if (window.LaMarinaPrint) {
                return window.LaMarinaPrint.despacharImpresion(tipoDoc, Object.assign({
                    titulo: @js($venta->tipo_comprobante_nombre . ' #' . $venta->comprobante),
                    formato: VENTA_FORMATO === 'ticket' ? 'ticket' : 'a5',
                    ticketData: VENTA_FORMATO === 'ticket' ? VENTA_TICKET_DATA : null
                }, extra || {}));
            }
            window.print();
            return Promise.resolve({ modo: 'windows', exito: true });
        }
    </script>
</body>
</html>
