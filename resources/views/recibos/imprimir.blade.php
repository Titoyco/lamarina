<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recibo {{ $recibo->numero_formateado }} - La Marina</title>
    @if(file_exists(public_path('build/manifest.json')))
        @vite(['resources/css/app.css'])
    @endif
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }
        .a4-sheet {
            width: 210mm;
            max-width: 100%;
            margin: 0 auto;
        }
        @media print {
            .no-print { display: none !important; }
            html, body {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                background: white !important;
                color: black !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .a4-sheet {
                width: 100% !important;
                max-width: none !important;
                margin: 0 !important;
                padding: 7mm 9mm !important;
                box-sizing: border-box !important;
            }
            .recibo-bloque {
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .page-break { page-break-after: always; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 font-sans antialiased text-xs p-4 sm:p-6 print:p-0">

    <!-- Barra Superior de Control (Solo visible en pantalla) -->
    <div class="no-print max-w-4xl mx-auto mb-4 bg-slate-900 text-white p-3 rounded-xl shadow-lg flex items-center justify-between">
        <div class="flex items-center space-x-2">
            <span class="text-sm font-bold">Vista Previa de Impresión: Recibo #{{ $recibo->numero_recibo }}</span>
            @if($recibo->anulado)
                <span class="bg-rose-600 text-white font-black text-[10px] px-2 py-0.5 rounded uppercase">Anulado</span>
            @endif
        </div>
        <div class="flex items-center space-x-2">
            <button onclick="imprimirReciboMonitor()" class="bg-emerald-500 hover:bg-emerald-600 text-white font-bold text-xs py-1.5 px-4 rounded-lg shadow transition uppercase flex items-center space-x-1 cursor-pointer">
                <span>🖨️ Mandar a Imprimir</span>
            </button>
            <button onclick="imprimirReciboMonitor({ forzarMonitor: true })" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase cursor-pointer" title="Enviar directo al Monitor La Marina">
                🟢 Monitor
            </button>
            <button onclick="imprimirReciboMonitor({ forzarWindows: true })" class="bg-slate-600 hover:bg-slate-500 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase cursor-pointer" title="Imprimir por diálogo clásico de Windows">
                🪟 Win
            </button>
            <button onclick="if(window.parent && window.parent !== window){ window.parent.postMessage('close-app-modal','*'); } else { window.close(); }" class="bg-slate-700 hover:bg-slate-600 text-white font-bold text-xs py-1.5 px-3 rounded-lg transition uppercase cursor-pointer">
                ✕ Cerrar
            </button>
        </div>
    </div>

    <!-- Contenedor de Hoja A4 -->
    <div class="a4-sheet space-y-4 print:space-y-3">
        
        {{-- Macro-componente de bloque de recibo (Original y Duplicado) --}}
        @php
            $tiposEjemplar = ['ORIGINAL (Cliente)', 'DUPLICADO (Comercio)'];
        @endphp

        @foreach($tiposEjemplar as $index => $ejemplar)
            <div class="recibo-bloque bg-white border-2 border-slate-300 rounded-lg p-4 shadow-sm print:border-slate-400 print:shadow-none {{ $index > 0 ? 'border-dashed pt-3' : '' }}">
                
                <!-- Encabezado de Empresa y Comprobante -->
                <div class="flex justify-between items-start border-b-2 border-slate-800 pb-3">
                    <div class="space-y-0.5">
                        <h1 class="text-2xl font-black tracking-wider uppercase text-slate-900">{{ $recibo->sucursal?->nombre_fantasia ?: 'LA MARINA' }}</h1>
                        <p class="text-[11px] font-bold text-slate-700 uppercase">{{ $recibo->sucursal?->razon_social ?: 'Tiendas la Marina SAS' }}</p>
                        <p class="text-[10px] text-slate-500">CUIT: {{ $recibo->sucursal?->cuit ?: '30-71699602-2' }} • {{ $recibo->sucursal?->condicion_iva ?: 'IVA Resp. Inscripto' }}</p>
                        <p class="text-[10px] text-slate-600">
                            Sucursal: <strong>{{ $recibo->sucursal?->nombre }}</strong> ({{ $recibo->sucursal?->codigo_sucursal }})
                        </p>
                        <p class="text-[10px] text-slate-500">
                            {{ $recibo->sucursal?->direccion ?? 'Casa Central' }} — {{ $recibo->sucursal?->provincia?->nombre ?? 'Chubut' }}
                        </p>
                        @if($recibo->sucursal?->telefono || $recibo->sucursal?->email)
                            <p class="text-[9px] text-slate-400">
                                @if($recibo->sucursal?->telefono) Tel: {{ $recibo->sucursal->telefono }} @endif
                                @if($recibo->sucursal?->telefono && $recibo->sucursal?->email) • @endif
                                @if($recibo->sucursal?->email) {{ $recibo->sucursal->email }} @endif
                            </p>
                        @endif
                        <p class="text-[9px] font-mono text-slate-400">{{ $recibo->sucursal?->pagina_web ?: 'www.tiendaslamarina.com.ar' }}</p>
                    </div>

                    <!-- Cuadro Central Tipo Comprobante -->
                    <div class="border-2 border-slate-800 rounded px-3 py-1 text-center bg-slate-50">
                        <span class="text-xl font-black">X</span>
                        <span class="block text-[8px] font-bold uppercase tracking-tight text-slate-600">Doc. No Válido<br>como Factura</span>
                    </div>

                    <!-- Datos del Comprobante -->
                    <div class="text-right">
                        <span class="text-[10px] font-bold text-slate-500 uppercase tracking-widest block">{{ $ejemplar }}</span>
                        <h2 class="text-lg font-black font-mono tracking-tight text-slate-900">
                            RECIBO: {{ $recibo->numero_formateado }}
                        </h2>
                        <p class="text-[11px] font-mono font-bold text-slate-700">
                            Fecha: {{ \Carbon\Carbon::parse($recibo->fecha)->format('d/m/Y H:i') }}
                        </p>
                        <p class="text-[10px] text-slate-500">
                            Operador: {{ $recibo->user?->name ?? 'Operador' }}
                        </p>
                    </div>
                </div>

                @if($recibo->anulado)
                    <div class="my-2 bg-rose-50 border border-rose-300 text-rose-800 p-2 rounded text-center font-black tracking-widest uppercase">
                        *** COMPROBANTE ANULADO EL {{ \Carbon\Carbon::parse($recibo->fecha_anulacion)->format('d/m/Y') }} ***
                    </div>
                @endif

                <!-- Datos del Cliente -->
                <div class="my-3 bg-slate-50 border border-slate-200 rounded p-2.5 grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-500 uppercase block">Recibimos de:</span>
                        <strong class="text-slate-900 uppercase text-xs">{{ $recibo->cliente?->nombre }}</strong>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-500 uppercase block">Documento:</span>
                        <span class="font-mono font-bold">DNI {{ $recibo->cliente?->dni }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-500 uppercase block">Cuenta / CUIT:</span>
                        <span class="font-mono">{{ $recibo->cliente?->nro_cuenta ?? $recibo->cliente?->cuit ?? '-' }}</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-500 uppercase block">Domicilio:</span>
                        <span>{{ $recibo->cliente?->direccion ?: 'S/D' }} ({{ $recibo->cliente?->localidad?->nombre ?? 'S/L' }})</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-500 uppercase block">Medio de Pago:</span>
                        <strong class="text-slate-800 uppercase">{{ $recibo->medio_pago }}</strong>
                    </div>
                </div>

                <!-- Detalle de Conceptos e Imputaciones -->
                <table class="w-full text-left border-collapse border border-slate-300 text-[10px] my-2">
                    <thead>
                        <tr class="bg-slate-100 text-slate-800 font-bold uppercase border-b border-slate-300">
                            <th class="py-1 px-2 border-r border-slate-300">Crédito</th>
                            <th class="py-1 px-1.5 text-center border-r border-slate-300">Cuota</th>
                            <th class="py-1 px-2 border-r border-slate-300">Concepto</th>
                            <th class="py-1 px-2 text-right border-r border-slate-300">Saldo Anterior</th>
                            <th class="py-1 px-2 text-right border-r border-slate-300">Importe Abonado</th>
                            <th class="py-1 px-2 text-right">Saldo Actual</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach($recibo->detalles as $det)
                            <tr>
                                <td class="py-1 px-2 font-mono font-bold border-r border-slate-200">
                                    {{ $det->credito?->full_identificador ?? ($det->id_credito ? ('CR-' . $det->id_credito) : 'CTA CTE') }}
                                </td>
                                <td class="py-1 px-1.5 text-center font-mono border-r border-slate-200">
                                    {{ $det->num_cuota ? ('#' . $det->num_cuota) : '—' }}
                                </td>
                                <td class="py-1 px-2 border-r border-slate-200">
                                    {{ $det->concepto }}
                                </td>
                                <td class="py-1 px-2 text-right font-mono border-r border-slate-200 tabular-nums">
                                    $ {{ number_format($det->saldo_anterior, 2, ',', '.') }}
                                </td>
                                <td class="py-1 px-2 text-right font-mono font-bold text-slate-900 border-r border-slate-200 tabular-nums">
                                    $ {{ number_format($det->importe, 2, ',', '.') }}
                                </td>
                                <td class="py-1 px-2 text-right font-mono tabular-nums">
                                    $ {{ number_format($det->saldo_nuevo, 2, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-100 font-bold border-t-2 border-slate-400">
                            <td colspan="4" class="py-1.5 px-2 text-right uppercase text-[10px]">
                                TOTAL COBRADO:
                            </td>
                            <td class="py-1.5 px-2 text-right font-mono text-xs font-black text-slate-900 tabular-nums border-r border-slate-200">
                                $ {{ number_format($recibo->importe_total, 2, ',', '.') }}
                            </td>
                            <td class="text-right px-2 font-mono text-[9px] text-slate-500">
                                @if((float)$recibo->saldo_a_favor_generado > 0)
                                    (A favor: ${{ number_format($recibo->saldo_a_favor_generado, 2, ',', '.') }})
                                @endif
                            </td>
                        </tr>
                    </tfoot>
                </table>

                @if($recibo->observaciones)
                    <p class="text-[9px] text-slate-600 italic mt-1">
                        Obs: {{ $recibo->observaciones }}
                    </p>
                @endif

                <!-- Resumen de Cuenta Corriente y Lo Que Queda Por Pagar (igual al Pagaré) -->
                @if(!empty($resumenCuotas))
                    <div class="mt-2.5 pt-2 border-t border-slate-300 space-y-1.5">
                        <div class="flex items-center justify-between text-[9px]">
                            <span class="font-black uppercase text-slate-800 underline">Resumen de Cuenta Corriente y Saldo Pendiente:</span>
                            <div class="flex items-center gap-3 text-slate-600">
                                @if((float) ($recibo->cliente?->saldo_a_favor ?? 0) > 0)
                                    <span class="font-bold text-emerald-700">Saldo a Favor: <strong class="font-mono">$ {{ number_format((float) $recibo->cliente->saldo_a_favor, 2, ',', '.') }}</strong></span>
                                @endif
                                <span>Límite Disponible: <strong class="font-mono text-slate-900">$ {{ number_format((float) ($resumenCuotas['limite_disponible'] ?? 0), 2, ',', '.') }}</strong></span>
                            </div>
                        </div>

                        <table class="w-full border-collapse border border-slate-300 text-[9px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold uppercase text-center">
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/4">Deuda Total <span class="font-normal normal-case">(falta pagar)</span></th>
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/4">Atrasado <span class="font-normal normal-case">(meses ant.)</span></th>
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/4">Este Mes <span class="font-normal normal-case">(mes actual)</span></th>
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/4 bg-amber-100 text-amber-900">Total a Pagar <span class="font-normal normal-case">(exigible)</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="text-center font-mono font-black text-[10px]">
                                    <td class="py-1 px-1 border border-slate-300 text-slate-900">$ {{ number_format((float) ($resumenCuotas['deuda_total'] ?? 0), 2, ',', '.') }}</td>
                                    <td class="py-1 px-1 border border-slate-300 {{ ($resumenCuotas['atrasado'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-700' }}">$ {{ number_format((float) ($resumenCuotas['atrasado'] ?? 0), 2, ',', '.') }}</td>
                                    <td class="py-1 px-1 border border-slate-300 {{ ($resumenCuotas['este_mes'] ?? 0) > 0 ? 'text-sky-700' : 'text-slate-700' }}">$ {{ number_format((float) ($resumenCuotas['este_mes'] ?? 0), 2, ',', '.') }}</td>
                                    <td class="py-1 px-1 border border-slate-300 bg-amber-50 text-amber-900">$ {{ number_format((float) ($resumenCuotas['total_a_pagar'] ?? 0), 2, ',', '.') }}</td>
                                </tr>
                            </tbody>
                        </table>

                        <table class="w-full border-collapse border border-slate-300 text-[8.5px]">
                            <thead>
                                <tr class="bg-slate-100 text-slate-700 font-bold uppercase text-center">
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/3">1° Mes Próx. (Lote {{ $resumenCuotas['proximos_meses'][1]['lote'] ?? '-' }})</th>
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/3">2° Mes Próx. (Lote {{ $resumenCuotas['proximos_meses'][2]['lote'] ?? '-' }})</th>
                                    <th class="py-0.5 px-1 border border-slate-300 w-1/3">3° Mes Próx. (Lote {{ $resumenCuotas['proximos_meses'][3]['lote'] ?? '-' }})</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    @for($i = 1; $i <= 3; $i++)
                                        @php $cuotasCol = $resumenCuotas['proximos_meses'][$i]['cuotas'] ?? []; @endphp
                                        <td class="p-1 border border-slate-300 align-top">
                                            @if(!empty($cuotasCol) && count($cuotasCol) > 0)
                                                @foreach($cuotasCol as $c)
                                                    <div class="flex justify-between font-mono leading-tight">
                                                        <span>{{ $c['identificador'] ?? '' }} C/{{ $c['num_cuota'] ?? '' }}</span>
                                                        <span>$ {{ number_format((float) ($c['saldo'] ?? 0), 2, ',', '.') }}</span>
                                                    </div>
                                                @endforeach
                                            @else
                                                <div class="text-center text-slate-400">-</div>
                                            @endif
                                        </td>
                                    @endfor
                                </tr>
                                <tr class="bg-slate-100 font-mono font-bold text-center">
                                    @for($i = 1; $i <= 3; $i++)
                                        <td class="py-0.5 px-1 border border-slate-300">
                                            Total: $ {{ number_format((float) ($resumenCuotas['proximos_meses'][$i]['total'] ?? 0), 2, ',', '.') }}
                                        </td>
                                    @endfor
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif

                <!-- Firmas y Pie -->
                <div class="mt-5 pt-2 grid grid-cols-2 gap-8 text-center text-[10px]">
                    <div>
                        <div class="border-t border-slate-400 w-48 mx-auto mb-1"></div>
                        <span class="text-slate-500 uppercase">Firma y Aclaración Titular</span>
                    </div>
                    <div>
                        <div class="border-t border-slate-400 w-48 mx-auto mb-1"></div>
                        <span class="text-slate-500 uppercase">Por La Marina (Cajero / Operador)</span>
                    </div>
                </div>
            </div>

            @if($index === 0)
                <div class="text-center text-[9px] text-slate-400 uppercase tracking-widest no-print">
                    - - - - - - - - - - - - - - - - - - - - - - - - - CORTE AQUÍ - - - - - - - - - - - - - - - - - - - - - - - - -
                </div>
            @endif
        @endforeach

    </div>

    <script src="{{ asset('js/print-monitor-client.js') }}"></script>
    <script>
        function imprimirReciboMonitor(extra) {
            if (window.LaMarinaPrint) {
                window.LaMarinaPrint.despacharImpresion('recibos', Object.assign({
                    titulo: 'Recibo #{{ $recibo->numero_recibo }}',
                    formato: 'a4'
                }, extra || {}));
            } else {
                window.print();
            }
        }
    </script>
</body>
</html>
