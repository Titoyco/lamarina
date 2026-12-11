<x-app-layout>
    <div x-data="refinanciacionModal()">
    <!-- Encabezado y Pestañas -->
    <div class="mb-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-slate-200 pb-2">
        <div class="flex items-center space-x-3">
            <a href="{{  url()->previous()  }}" class="bg-white p-1.5 rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all shadow-sm">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            </a>
            <div>
                <h1 class="text-lg font-bold text-slate-800 tracking-tight flex items-center space-x-2 flex-wrap gap-1">
                    <a href="{{ route('clientes.show', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" 
                       class="uppercase hover:text-blue-700 hover:underline transition-colors" 
                       title="Ver legajo de {{ $cliente->nombre }}">
                        {{ $cliente->nombre }} ↗
                    </a>
                    <span class="bg-blue-100 text-blue-900 text-[10px] font-black px-2 py-0.5 rounded border border-blue-200 uppercase font-mono">DNI: {{ $cliente->dni }}</span>
                    @if($cliente->cuit)
                        <span class="bg-slate-100 text-slate-700 text-[10px] font-bold px-2 py-0.5 rounded border border-slate-200 uppercase font-mono">CUIT: {{ $cliente->cuit }}</span>
                    @endif
                    @if($cliente->nro_cuenta)
                        <span class="bg-blue-50 text-blue-700 text-[10px] font-bold px-2 py-0.5 rounded border border-blue-200 uppercase font-mono">Cta: {{ $cliente->nro_cuenta }}</span>
                    @endif
                    <span class="bg-slate-100 text-slate-600 text-[10px] font-bold px-2 py-0.5 rounded border border-slate-200">
                        {{ $cliente->sucursal?->nombre }} ({{ $cliente->sucursal?->codigo_sucursal }})
                    </span>
                </h1>
            </div>
        </div>

        <div class="flex bg-slate-100 p-0.5 rounded-md border border-slate-200">
            <a href="{{ route('clientes.show', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="px-3 py-1 rounded text-[11px] font-bold text-slate-600 hover:text-slate-900 transition-all">
                📄 Legajo Personal
            </a>
            <a href="{{ route('clientes.estado-cuenta', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="px-3 py-1 rounded text-[11px] font-black bg-white text-blue-900 shadow-sm border border-slate-200 transition-all">
                💳 Estado de Cuenta
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-3 p-2.5 bg-emerald-50 border border-emerald-300 rounded-md flex flex-wrap items-center justify-between gap-2 shadow-sm text-xs font-bold text-emerald-900">
            <span>{{ session('success') }}</span>
            <div class="flex flex-wrap items-center gap-1.5">
                @if(session('recibo_ctacte_url'))
                    <a href="{{ session('recibo_ctacte_url') }}" data-app-modal="Imprimir Recibo {{ session('recibo_ctacte_numero') }}"
                       class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1.5 px-3 rounded uppercase shadow-sm transition">
                        🖨️ Imprimir Recibo {{ session('recibo_ctacte_numero') }}
                    </a>
                @endif
                @if(session('pagare_ctacte_url'))
                    <a href="{{ session('pagare_ctacte_url') }}" data-app-modal="Imprimir Pagaré #{{ session('credito_ctacte_identificador') }}"
                       class="bg-amber-600 hover:bg-amber-700 text-white font-bold text-[10px] py-1.5 px-3 rounded uppercase shadow-sm transition">
                        📋 Imprimir Pagaré #{{ session('credito_ctacte_identificador') }}
                    </a>
                @endif
                @if(session('credito_ctacte_url'))
                    <a href="{{ session('credito_ctacte_url') }}"
                       class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[10px] py-1.5 px-3 rounded uppercase shadow-sm transition">
                        Ver Crédito →
                    </a>
                @endif
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-3 p-2.5 bg-rose-50 border border-rose-300 rounded-md text-xs font-bold text-rose-800 shadow-sm">
            {{ session('error') }}
        </div>
    @endif

    @if(session('pagare_refinanciacion_url'))
        <div class="mb-3 p-2.5 bg-emerald-50 border border-emerald-300 rounded-md flex flex-wrap items-center justify-between gap-2 shadow-sm">
            <div class="text-xs font-bold text-emerald-900">
                ✓ Refinanciación <span class="font-mono">{{ session('credito_refinanciacion_id') }}</span> registrada correctamente.
            </div>
            <a href="{{ session('pagare_refinanciacion_url') }}" data-app-modal="Imprimir Pagaré de Refinanciación"
               class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1.5 px-3 rounded uppercase shadow-sm transition">
                🖨️ Imprimir Pagaré de Refinanciación
            </a>
        </div>
    @endif

    <!-- Layout Principal (Izquierda: Estado de Cuenta | Derecha: Último Estado Banco y Comentarios) -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start">
    <div class="xl:col-span-9 min-w-0">

    <!-- Cinta KPI Financiera: Resumen Unificado de Deuda y Cuotas a Pagar -->
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 mb-4">
        <!-- 1. Deuda Total -->
        <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
            <span class="text-[9px] font-bold text-slate-500 uppercase">Deuda Total Consolidada</span>
            <span class="font-mono font-black text-slate-900 text-base tabular-nums mt-0.5">
                $ {{ number_format($resumenCuotas['deuda_total'] ?? $totalAPagar, 2, ',', '.') }}
            </span>
            <span class="text-[8.5px] text-slate-400">
                Cuotas: ${{ number_format($resumenCuotas['deuda_cuotas'] ?? 0, 0, ',', '.') }}
                @if(($resumenCuotas['deuda_ctacte'] ?? 0) > 0)
                    + Cta.Cte: ${{ number_format($resumenCuotas['deuda_ctacte'], 0, ',', '.') }}
                @endif
                @if(($resumenCuotas['compensable_favor_ctacte'] ?? 0) > 0)
                    − Favor: ${{ number_format($resumenCuotas['compensable_favor_ctacte'], 0, ',', '.') }}
                @endif
            </span>
        </div>

        <!-- 2. Atrasado -->
        <div class="bg-white p-2.5 rounded-xl border {{ ($resumenCuotas['atrasado'] ?? 0) > 0 ? 'border-rose-300 bg-rose-50/30' : 'border-slate-200' }} shadow-sm flex flex-col justify-between">
            <span class="text-[9px] font-bold {{ ($resumenCuotas['atrasado'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-500' }} uppercase">Lo Atrasado</span>
            <span class="font-mono font-black {{ ($resumenCuotas['atrasado'] ?? 0) > 0 ? 'text-rose-600' : 'text-slate-800' }} text-base tabular-nums mt-0.5">
                $ {{ number_format($resumenCuotas['atrasado'] ?? 0, 2, ',', '.') }}
            </span>
            <span class="text-[8.5px] text-slate-400">Meses anteriores impagos</span>
        </div>

        <!-- 3. Este Mes -->
        <div class="bg-white p-2.5 rounded-xl border border-slate-200 shadow-sm flex flex-col justify-between">
            <span class="text-[9px] font-bold text-sky-800 uppercase">Este Mes</span>
            <span class="font-mono font-black text-sky-700 text-base tabular-nums mt-0.5">
                $ {{ number_format($resumenCuotas['este_mes'] ?? 0, 2, ',', '.') }}
            </span>
            <span class="text-[8.5px] text-slate-400">Cuota del mes actual</span>
        </div>

        <!-- 4. Total a Pagar (Atrasado + Actual) -->
        <div class="bg-amber-50 p-2.5 rounded-xl border-2 border-amber-400 shadow-sm flex flex-col justify-between">
            <span class="text-[9px] font-black text-amber-900 uppercase">Total a Pagar</span>
            <span class="font-mono font-black text-amber-700 text-base tabular-nums mt-0.5">
                $ {{ number_format($resumenCuotas['total_a_pagar'] ?? 0, 2, ',', '.') }}
            </span>
            <span class="text-[8.5px] font-bold text-amber-800">
                Atrasado + Este Mes{{ ($resumenCuotas['deuda_ctacte'] ?? 0) > 0 ? ' + Cta. Cte.' : '' }}{{ ($resumenCuotas['compensable_favor_ctacte'] ?? 0) > 0 ? ' (neto − Favor)' : '' }}
            </span>
        </div>

        <!-- 5. Próximos 3 Meses -->
        <div class="bg-slate-900 text-white p-2.5 rounded-xl border border-slate-800 shadow-sm flex flex-col justify-between col-span-2 sm:col-span-1">
            <span class="text-[9px] font-bold text-slate-300 uppercase">Próximos 3 Meses</span>
            <span class="font-mono font-black text-emerald-400 text-base tabular-nums mt-0.5">
                $ {{ number_format($resumenCuotas['total_proximos_3_meses'] ?? 0, 2, ',', '.') }}
            </span>
            <span class="text-[8px] text-slate-400 font-mono">
                1°: ${{ number_format($resumenCuotas['proximos_meses'][1]['total'] ?? 0, 0, ',', '.') }} | 
                2°: ${{ number_format($resumenCuotas['proximos_meses'][2]['total'] ?? 0, 0, ',', '.') }} | 
                3°: ${{ number_format($resumenCuotas['proximos_meses'][3]['total'] ?? 0, 0, ',', '.') }}
            </span>
        </div>
    </div>

    <!-- Panel Consolidado de Cuenta Corriente (Sin Cuotas) + Saldo a Favor -->
    @php
        $deudaCtaCte = (float) ($resumenCuotas['deuda_ctacte'] ?? $cliente->deuda_cuenta_corriente);
        $saldoFavorCli = (float) ($cliente->saldo_a_favor ?? 0);
        $compensableCtaCte = round(min($deudaCtaCte, $saldoFavorCli), 2);
        $deudaCtaCteNeta = round(max(0.0, $deudaCtaCte - $compensableCtaCte), 2);
        $ventasCtaCteLista = $ventasCtaCte ?? collect();
    @endphp
    <div class="mb-4 bg-white rounded-xl border {{ $deudaCtaCte > 0 ? 'border-violet-300 bg-violet-50/20' : 'border-slate-200' }} shadow-sm p-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-4">
                <div>
                    <span class="text-[9px] font-black uppercase text-violet-700 block">📒 Cuenta Corriente Abierta (Facturado — Pendiente de Pago)</span>
                    <span class="font-mono font-black text-lg tabular-nums {{ $deudaCtaCte > 0 ? 'text-violet-900' : 'text-emerald-700' }}">
                        $ {{ number_format($deudaCtaCte, 2, ',', '.') }}
                    </span>
                    <span class="text-[10px] text-slate-500 ml-1">
                        {{ $deudaCtaCte > 0 ? 'Cancelable con 1 o varios medios (Efectivo, Tarjetas, Transferencia, Dinero en Cuenta o Crédito Personal)' : 'Sin saldo pendiente en Cuenta Corriente' }}
                    </span>
                </div>
                <div class="h-8 w-px bg-slate-200 hidden sm:block"></div>
                <div>
                    <span class="text-[9px] font-bold uppercase text-emerald-700 block">💰 Saldo a Favor</span>
                    <span class="font-mono font-black text-base tabular-nums text-emerald-700">
                        $ {{ number_format($saldoFavorCli, 2, ',', '.') }}
                    </span>
                </div>
                @if($compensableCtaCte > 0)
                    <div class="h-8 w-px bg-slate-200 hidden sm:block"></div>
                    <div class="px-2.5 py-1 rounded-lg bg-amber-50 border border-amber-300">
                        <span class="text-[9px] font-black uppercase text-amber-800 block">⚖️ Saldo Neto a Pagar</span>
                        <span class="font-mono font-black text-base tabular-nums text-amber-900">
                            $ {{ number_format($deudaCtaCteNeta, 2, ',', '.') }}
                        </span>
                    </div>
                @endif
                <div class="h-8 w-px bg-slate-200 hidden sm:block"></div>
                <div>
                    <span class="text-[9px] font-bold uppercase text-slate-500 block">Límite Disponible Consolidado</span>
                    <span class="font-mono font-black text-base tabular-nums text-slate-800">
                        $ {{ number_format($resumenCuotas['limite_disponible'] ?? 0, 2, ',', '.') }}
                    </span>
                    <span class="text-[9px] text-slate-400 font-mono">/ ${{ number_format($resumenCuotas['limite_total'] ?? 0, 0, ',', '.') }}</span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($compensableCtaCte > 0)
                    <form action="{{ route('clientes.ctacte.cobrar', $cliente->id) }}" method="POST"
                          onsubmit="return confirm('¿Aplicar automáticamente $ {{ number_format($compensableCtaCte, 2, ',', '.') }} de Saldo a Favor para descontar de la Cuenta Corriente? Quedará un saldo neto de $ {{ number_format($deudaCtaCteNeta, 2, ',', '.') }}.');">
                        @csrf
                        <input type="hidden" name="importe" value="{{ number_format($compensableCtaCte, 2, '.', '') }}">
                        <input type="hidden" name="medio_pago" value="saldo_a_favor">
                        <input type="hidden" name="observaciones" value="Compensación directa de Saldo a Favor contra Cuenta Corriente">
                        <button type="submit"
                                class="bg-emerald-600 hover:bg-emerald-700 text-white font-black text-[11px] py-1.5 px-3 rounded-lg uppercase shadow-sm transition cursor-pointer">
                            ⚖️ Aplicar ${{ number_format($compensableCtaCte, 0, ',', '.') }} a Favor
                        </button>
                    </form>
                @endif
                <button type="button" @click="abrirModalCtaCte({{ $deudaCtaCte }})"
                        class="bg-violet-600 hover:bg-violet-700 text-white font-black text-[11px] py-1.5 px-3.5 rounded-lg uppercase shadow-sm transition cursor-pointer">
                    💵 Cobrar / Entrega Cta. Cte.
                </button>
                <a href="{{ route('ventas.create', ['id_cliente' => $cliente->id, 'medio_pago' => 'cuenta_corriente']) }}" target="_top"
                   class="bg-slate-800 hover:bg-slate-900 text-white font-bold text-[11px] py-1.5 px-3 rounded-lg uppercase shadow-sm transition">
                    🛒 Nueva Venta Cta. Cte.
                </a>
            </div>
        </div>

        @if($ventasCtaCteLista->isNotEmpty())
            <div class="mt-2.5 pt-2 border-t border-slate-200">
                <div class="text-[10px] font-black uppercase text-slate-500 mb-1">Últimas facturas cargadas en Cuenta Corriente ({{ $ventasCtaCteLista->count() }})</div>
                <div class="overflow-x-auto max-h-40">
                    <table class="w-full text-left text-[11px] border-collapse">
                        <thead class="bg-slate-100 text-[9px] uppercase text-slate-600">
                            <tr>
                                <th class="py-1 px-2">Fecha</th>
                                <th class="py-1 px-2">Comprobante</th>
                                <th class="py-1 px-2">Sucursal</th>
                                <th class="py-1 px-2 text-right">Importe</th>
                                <th class="py-1 px-2 text-right">Ver</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($ventasCtaCteLista as $vc)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-1 px-2 font-mono text-slate-600">{{ $vc->fecha ? $vc->fecha->format('d/m/Y H:i') : '-' }}</td>
                                    <td class="py-1 px-2 font-mono font-bold text-slate-800">#{{ $vc->comprobante }}</td>
                                    <td class="py-1 px-2 text-slate-600">{{ $vc->sucursal?->nombre ?? '-' }}</td>
                                    <td class="py-1 px-2 text-right font-mono font-bold text-violet-800">$ {{ number_format((float) $vc->total, 2, ',', '.') }}</td>
                                    <td class="py-1 px-2 text-right">
                                        <a href="{{ route('ventas.show', $vc->id) }}" class="text-indigo-600 hover:underline font-bold">Detalle</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>



    @php
        $enviadosCredMap = $enviadosAlCobro['creditos'] ?? [];
        $enviadosCuotaMap = $enviadosAlCobro['cuotas'] ?? [];
    @endphp
    @if(!empty($enviadosCuotaMap))
        <div class="mb-3 p-2.5 bg-sky-50 border border-sky-300 rounded-lg flex flex-wrap items-center justify-between gap-2 text-xs text-sky-950 shadow-sm">
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-sky-600 text-white font-black text-[10px] uppercase">📤 Enviado al Cobro</span>
                <span>
                    Este cliente tiene <strong>{{ count($enviadosCuotaMap) }} cuota(s)</strong> actualmente enviadas al banco (aguardando devolución).
                    Si el cliente paga hoy en mostrador y luego el banco debita igual, el sistema acreditará ese importe automáticamente como <strong>Dinero en Cuenta</strong>.
                </span>
            </div>
        </div>
    @endif

    <form action="{{ route('recibos.create') }}" method="GET">
        <input type="hidden" name="cliente_id" value="{{ $cliente->id }}">
        
        <!-- Toolbar Tabla -->
        <div class="bg-slate-50 p-2 rounded-t-md border border-slate-300 border-b-0 flex items-center justify-between shadow-sm">
            
            <!-- Izquierda: Título y Contador -->
            <div class="flex items-center space-x-2 pl-1">
                <span class="text-xs font-bold text-slate-800 uppercase">Créditos Activos</span>
                <span class="text-[9px] font-black bg-slate-200 border border-slate-300 text-slate-600 px-1.5 py-0.5 rounded">{{ $creditosAbiertos->count() }}</span>
            </div>
            
            <!-- Derecha: Botones y Acciones -->
            <div class="flex items-center space-x-2">
                <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white border border-emerald-700 px-3 py-1 rounded text-[10px] font-bold uppercase transition-all shadow-sm flex items-center space-x-1">
                    <span>💵 Emitir Recibo de Cobranza</span>
                </button>
                <button type="button" @click="abrirModalRefinanciacion()"
                        @if($creditosAbiertos->isEmpty()) disabled @endif
                        class="bg-amber-100 hover:bg-amber-500 hover:text-white disabled:opacity-40 disabled:cursor-not-allowed text-amber-900 border border-amber-300 px-3 py-1 rounded text-[10px] font-bold uppercase transition-all shadow-sm cursor-pointer">
                    🔄 Refinanciar Sel.
                </button>

                <!-- Separador vertical -->
                <div class="w-px h-5 bg-slate-300 mx-1"></div>

                <!-- Botón Condicional -->
                @if(isset($cliente->suspendido) && $cliente->suspendido)
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 px-3 py-1 rounded shadow-sm flex items-center">
                        <span class="font-black text-[10px] uppercase">⛔ CLIENTE SUSPENDIDO</span>
                    </div>
                    <a href="{{ route('ventas.create', ['id_cliente' => $cliente->id, 'medio_pago' => 'credito_personal']) }}" 
                       target="_top"
                       class="bg-blue-600 hover:bg-blue-700 text-white font-bold text-[10px] py-1 px-3 rounded uppercase transition-all flex items-center justify-center space-x-1 shadow-sm">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path>
                        </svg>
                        <span>NUEVO CRÉDITO (FACTURADOR)</span>
                    </a>
                @endif
            </div>
        </div>

        <div class="bg-white rounded-b-md border border-slate-300 shadow-sm overflow-hidden mb-6">
            <table class="w-full text-left border-collapse font-sans text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                        <th class="py-1.5 px-2 text-center border-r border-slate-200 w-10">
                            <input type="checkbox" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 h-3 w-3"
                                   onclick="document.querySelectorAll('input[name=\'creditos_ids[]\']').forEach(c => c.checked = this.checked);">
                        </th>
                        <th class="py-1.5 px-3 border-r border-slate-200 w-32">Identificador</th>
                        <th class="py-1.5 px-3 border-r border-slate-200 w-24 text-center">Fecha</th>
                        
                        <!-- Columna de Plan -->
                        <th class="py-1.5 px-3 border-r border-slate-200 text-center w-36">Plan (Cuotas)</th>
                        
                        <!-- Nueva Columna: Intereses -->
                        <th class="py-1.5 px-3 border-r border-slate-200 text-right w-24">Intereses</th>
                        
                        <th class="py-1.5 px-3 border-r border-slate-200 text-right w-24">Pagado</th>
                        <th class="py-1.5 px-3 border-r border-slate-200 text-right w-28">Saldo Actual</th>
                        <th class="py-1.5 px-3 text-center w-36">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($creditosAbiertos as $credito)
                    @php
                        $pagadoCredito = $credito->cuotas->sum('entrego');
                        $saldoCredito  = $credito->cuotas->sum('saldo_actual');
                        $interesesCredito = $credito->cuotas->sum('intereses');
                        
                        $cantCuotas = $credito->cantidad_cuotas ?? 1;
                        $valorCuotaDisplay = $credito->valor_cuota_ref ?? $credito->valor_cuota ?? ($cantCuotas > 0 ? $credito->importe_original / $cantCuotas : $credito->importe_original);
                    @endphp
                    <tr class="hover:bg-blue-50/40 transition-colors">
                        <td class="py-1.5 px-2 text-center border-r border-slate-200/60">
                            <input type="checkbox" name="creditos_ids[]" value="{{ $credito->id }}"
                                   data-identificador="{{ $credito->full_identificador }}"
                                   data-saldo="{{ number_format((float) $saldoCredito, 2, '.', '') }}"
                                   class="chk-credito-activo rounded border-slate-300 text-blue-600 focus:ring-blue-500 h-3 w-3">
                        </td>
                        <td class="py-1.5 px-3 border-r border-slate-200/60">
                            <a href="{{ route('creditos.show', $credito) }}" class="font-mono font-bold text-blue-700 hover:text-blue-500 hover:underline transition-colors text-[11px] block">
                                {{ $credito->full_identificador }}
                            </a>
                            @if(isset($enviadosCredMap[$credito->id]))
                                @php $envC = $enviadosCredMap[$credito->id]; @endphp
                                <a href="{{ route('bancos.envios.show', $envC['envio_id']) }}"
                                   class="mt-0.5 inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-sky-100 hover:bg-sky-200 border border-sky-300 text-sky-900 text-[9px] font-black uppercase"
                                   title="Enviado el {{ $envC['fecha_presentacion'] ?? '-' }} en lote #{{ $envC['lote_numero'] ?? '-' }}">
                                    📤 Enviado {{ $envC['banco'] }} {{ $envC['periodo'] }}
                                    @if(!empty($envC['cuotas'])) (C{{ implode(', C', $envC['cuotas']) }}) @endif
                                </a>
                            @endif
                        </td>
                        <td class="py-1.5 px-3 text-center text-[11px] font-mono text-slate-600 border-r border-slate-200/60">
                            {{ $credito->fecha_credito ? \Carbon\Carbon::parse($credito->fecha_credito)->format('d/m/Y') : '-' }}
                        </td>
                        
                        <!-- Plan (Cuotas) -->
                        <td class="py-1 px-3 text-center border-r border-slate-200/60 leading-tight">
                            <span class="text-[10px] text-slate-500"><strong class="text-slate-800">{{ $cantCuotas }}</strong> cuotas de</span><br>
                            <span class="font-mono font-bold text-slate-900 text-[11px] tabular-nums">$ {{ number_format($valorCuotaDisplay, 2, ',', '.') }}</span>
                        </td>

                        <!-- Intereses (Bordó) -->
                        <td class="py-1.5 px-3 text-right font-mono text-red-800 font-bold text-[11px] border-r border-slate-200/60 tabular-nums">
                            $ {{ number_format($interesesCredito, 2, ',', '.') }}
                        </td>
                        
                        <!-- Pagado (Negro) -->
                        <td class="py-1.5 px-3 text-right font-mono text-slate-900 font-bold text-[11px] border-r border-slate-200/60 tabular-nums">
                            $ {{ number_format($pagadoCredito, 2, ',', '.') }}
                        </td>
                        
                        <!-- Saldo Actual (Verde Esmeralda) -->
                        <td class="py-1.5 px-3 text-right font-mono font-black text-emerald-700 text-[11px] border-r border-slate-200/60 tabular-nums">
                            $ {{ number_format($saldoCredito, 2, ',', '.') }}
                        </td>
                        
                        <td class="py-1 px-2 text-center space-x-1">
                            <a href="{{ route('recibos.create', ['cliente_id' => $cliente->id]) }}" 
                               class="inline-flex items-center bg-emerald-50 border border-emerald-200 hover:bg-emerald-600 hover:text-white text-emerald-800 px-2 py-0.5 rounded text-[10px] font-bold transition-all uppercase shadow-sm">
                                💵 Cobrar
                            </a>
                            <a href="{{ route('creditos.show', $credito) }}" class="inline-flex items-center bg-slate-100 border border-slate-200 hover:bg-blue-600 hover:text-white text-slate-700 px-2 py-0.5 rounded text-[10px] font-bold transition-all uppercase shadow-sm">
                                Detalle →
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-8 text-center text-slate-400 font-medium text-xs italic bg-slate-50">
                            El cliente no tiene créditos abiertos pendientes.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    <!-- HISTORIAL DE RECIBOS DE COBRANZA (CUENTA CORRIENTE) -->
    <div class="mb-6">
        <div class="bg-slate-50 p-2 rounded-t-md border border-slate-300 border-b-0 flex items-center justify-between shadow-sm">
            <div class="flex items-center space-x-2 pl-1">
                <span class="text-xs font-bold text-slate-800 uppercase">Historial de Recibos de Cobranza (Ingresos a Cuenta Corriente)</span>
                <span class="text-[9px] font-black bg-blue-100 border border-blue-200 text-blue-800 px-1.5 py-0.5 rounded">
                    {{ $recibos->count() }}
                </span>
            </div>
            <div>
                <a href="{{ route('recibos.create', ['cliente_id' => $cliente->id]) }}" 
                   class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1 px-2.5 rounded uppercase transition-all shadow-sm">
                    + Emitir Nuevo Recibo
                </a>
            </div>
        </div>

        <div class="bg-white rounded-b-md border border-slate-300 shadow-sm overflow-hidden">
            <table class="w-full text-left border-collapse font-sans text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                        <th class="py-1.5 px-3 border-r border-slate-200 w-32">N° Recibo</th>
                        <th class="py-1.5 px-3 border-r border-slate-200 w-28 text-center">Fecha</th>
                        <th class="py-1.5 px-3 border-r border-slate-200">Sucursal</th>
                        <th class="py-1.5 px-3 border-r border-slate-200">Medio de Pago</th>
                        <th class="py-1.5 px-3 border-r border-slate-200">Operador</th>
                        <th class="py-1.5 px-3 border-r border-slate-200 text-right w-28">Importe Cobrado</th>
                        <th class="py-1.5 px-3 border-r border-slate-200 text-center w-24">Estado</th>
                        <th class="py-1.5 px-3 text-center w-28">Comprobante</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($recibos as $recibo)
                        <tr class="hover:bg-blue-50/40 transition-colors {{ $recibo->anulado ? 'opacity-60 bg-rose-50/20' : '' }}">
                            <td class="py-1.5 px-3 font-mono font-bold border-r border-slate-200/60">
                                <a href="{{ route('recibos.show', $recibo->id) }}" class="text-blue-700 hover:underline">
                                    {{ $recibo->numero_formateado }}
                                </a>
                            </td>
                            <td class="py-1.5 px-3 text-center font-mono text-[11px] text-slate-600 border-r border-slate-200/60">
                                {{ \Carbon\Carbon::parse($recibo->fecha)->format('d/m/Y H:i') }}
                            </td>
                            <td class="py-1.5 px-3 text-slate-700 border-r border-slate-200/60">
                                {{ $recibo->sucursal?->nombre }}
                            </td>
                            <td class="py-1.5 px-3 text-slate-700 font-medium border-r border-slate-200/60">
                                {{ $recibo->medio_pago }}
                            </td>
                            <td class="py-1.5 px-3 text-slate-600 text-[11px] border-r border-slate-200/60">
                                {{ $recibo->user?->name ?? 'Operador' }}
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono font-black text-emerald-700 border-r border-slate-200/60 tabular-nums">
                                $ {{ number_format($recibo->importe_total, 2, ',', '.') }}
                            </td>
                            <td class="py-1.5 px-3 text-center border-r border-slate-200/60">
                                @if($recibo->anulado)
                                    <span class="bg-rose-100 text-rose-800 text-[9px] font-black px-1.5 py-0.5 rounded border border-rose-300 uppercase">
                                        Anulado
                                    </span>
                                @else
                                    <span class="bg-emerald-100 text-emerald-800 text-[9px] font-black px-1.5 py-0.5 rounded border border-emerald-300 uppercase">
                                        Activo
                                    </span>
                                @endif
                            </td>
                            <td class="py-1 px-2 text-center space-x-1">
                                <a href="{{ route('recibos.show', $recibo->id) }}" 
                                   class="inline-flex items-center bg-slate-100 hover:bg-slate-200 text-slate-700 px-1.5 py-0.5 rounded text-[10px] font-bold transition shadow-2xs uppercase">
                                    Ver
                                </a>
                                <a href="{{ route('recibos.imprimir', $recibo->id) }}" data-app-modal="Imprimir Recibo {{ $recibo->numero_formateado }}"
                                   class="inline-flex items-center bg-blue-50 hover:bg-blue-600 hover:text-white text-blue-700 border border-blue-200 px-1.5 py-0.5 rounded text-[10px] font-bold transition shadow-2xs uppercase">
                                    🖨️
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-slate-400 font-medium text-xs italic bg-slate-50">
                                No se registran recibos emitidos para este cliente en el sistema.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- HISTÓRICO DE ENVÍOS Y DEVOLUCIONES BANCARIAS (BTF / BANCO CHUBUT — MES A MES) -->
    @php
        $devBancariasLista = $devolucionesBancarias ?? collect();
    @endphp
    <div class="mb-4 bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
        <div class="bg-slate-800 text-white px-3 py-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="text-xs font-black uppercase tracking-wider">🏦 Histórico de Envíos y Devoluciones Bancarias (Mes a Mes)</span>
                <span class="bg-white/15 text-white text-[10px] font-mono font-bold px-1.5 py-0.5 rounded">{{ $devBancariasLista->count() }}</span>
            </div>
            <a href="{{ route('bancos.envios.index') }}" class="text-[10px] font-bold text-teal-300 hover:text-white underline uppercase">
                Gestionar Envíos Bancarios →
            </a>
        </div>

        <div class="overflow-x-auto max-h-80">
            <table class="w-full text-left border-collapse font-sans text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300 sticky top-0">
                        <th class="py-1.5 px-3">Período / Banco</th>
                        <th class="py-1.5 px-3 text-center">Fecha</th>
                        <th class="py-1.5 px-3">Créditos / Detalle Enviado</th>
                        <th class="py-1.5 px-3 text-right">Importe</th>
                        <th class="py-1.5 px-3 text-center">Resultado</th>
                        <th class="py-1.5 px-3">Motivo de Devolución / Observación</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($devBancariasLista as $dbItem)
                        <tr class="hover:bg-slate-50 {{ $dbItem->resultado === 'rechazado' ? 'bg-rose-50/30' : ($dbItem->resultado === 'doble_cobro_favor' ? 'bg-sky-50/40' : '') }}">
                            <td class="py-1.5 px-3 font-mono whitespace-nowrap">
                                <strong class="text-slate-900">{{ $dbItem->envio?->periodo ?? ($dbItem->fecha_resultado?->format('Y-m') ?? '-') }}</strong>
                                <span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-black {{ ($dbItem->envio?->banco ?? 'BTF') === 'BTF' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' }}">
                                    {{ $dbItem->envio?->banco ?? 'BTF' }}
                                </span>
                            </td>
                            <td class="py-1.5 px-3 text-center font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                {{ $dbItem->fecha_resultado ? $dbItem->fecha_resultado->format('d/m/Y') : ($dbItem->envio?->fecha_envio?->format('d/m/Y') ?? '-') }}
                            </td>
                            <td class="py-1.5 px-3 text-[11px]">
                                @if(!empty($dbItem->cuotas_enviadas))
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($dbItem->cuotas_enviadas as $ce)
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 font-mono text-[10px]">
                                                {{ $ce['identificador'] ?? ('#' . ($ce['credito_id'] ?? '')) }} C{{ $ce['num_cuota'] ?? '' }}
                                            </span>
                                        @endforeach
                                    </div>
                                @elseif($dbItem->credito)
                                    <span class="font-mono font-bold text-slate-800">{{ $dbItem->credito->full_identificador }}</span>
                                @else
                                    <span class="text-slate-500">Débito consolidado del mes</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono font-bold tabular-nums whitespace-nowrap">
                                $ {{ number_format((float) $dbItem->importe_enviado, 2, ',', '.') }}
                                @if((float) ($dbItem->mora_condonada ?? 0) > 0)
                                    <span class="block text-[9.5px] text-sky-700 font-black">★ Mora bonif.: $ {{ number_format((float) $dbItem->mora_condonada, 2, ',', '.') }}</span>
                                @endif
                                @if((float) $dbItem->importe_a_favor_generado > 0)
                                    <span class="block text-[9.5px] text-emerald-700 font-black">+$ {{ number_format((float) $dbItem->importe_a_favor_generado, 2, ',', '.') }} a Dinero en Cta</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-3 text-center whitespace-nowrap">
                                @if($dbItem->resultado === 'cobrado')
                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300 text-[9.5px] font-black uppercase">✓ COBRADO</span>
                                @elseif($dbItem->resultado === 'doble_cobro_favor')
                                    <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 border border-sky-300 text-[9.5px] font-black uppercase">💰 DOBLE COBRO → A FAVOR</span>
                                @elseif($dbItem->resultado === 'rechazado')
                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 border border-rose-300 text-[9.5px] font-black uppercase">✕ RECHAZADO</span>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 text-[9.5px] font-black uppercase">PENDIENTE</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-3 text-[11px]">
                                @if($dbItem->codigo_motivo)
                                    <span class="font-mono font-black {{ $dbItem->resultado === 'rechazado' ? 'text-rose-700' : 'text-emerald-700' }}">{{ $dbItem->codigo_motivo }}</span>
                                    <span class="text-slate-600 ml-1">— {{ $dbItem->motivo_legible }}</span>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-400 font-medium text-xs italic bg-slate-50">
                                No se registran envíos ni devoluciones bancarias para este cliente.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- CRÉDITOS CANCELADOS HISTÓRICOS (COLAPSABLE / SECUNDARIO) -->
    @if($creditosCancelados->isNotEmpty())
        <div class="mb-4" x-data="{ abierto: false }">
            <button type="button" @click="abierto = !abierto" 
                    class="w-full bg-slate-100 hover:bg-slate-200 p-2 rounded-md border border-slate-300 flex items-center justify-between text-xs font-bold text-slate-700 uppercase transition">
                <span class="flex items-center space-x-2">
                    <span>📁 Créditos Históricos Cancelados / Saldados</span>
                    <span class="bg-slate-200 text-slate-600 text-[9px] font-black px-1.5 py-0.5 rounded">{{ $creditosCancelados->count() }}</span>
                </span>
                <span x-text="abierto ? '▲ Ocultar' : '▼ Mostrar'"></span>
            </button>

            <div x-show="abierto" x-cloak class="mt-2 bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <table class="w-full text-left border-collapse font-sans text-xs">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                            <th class="py-1.5 px-3 border-r border-slate-200">Identificador</th>
                            <th class="py-1.5 px-3 border-r border-slate-200 text-center">Fecha Otorgamiento</th>
                            <th class="py-1.5 px-3 border-r border-slate-200 text-center">Fecha Cancelación</th>
                            <th class="py-1.5 px-3 border-r border-slate-200 text-right">Importe Base</th>
                            <th class="py-1.5 px-3 border-r border-slate-200 text-right">Total Pagado</th>
                            <th class="py-1.5 px-3 text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach($creditosCancelados as $cred)
                            <tr class="hover:bg-slate-50">
                                <td class="py-1.5 px-3 font-mono font-bold text-slate-700 border-r border-slate-200/60">
                                    {{ $cred->full_identificador }}
                                </td>
                                <td class="py-1.5 px-3 text-center font-mono text-[11px] text-slate-600 border-r border-slate-200/60">
                                    {{ $cred->fecha_credito ? \Carbon\Carbon::parse($cred->fecha_credito)->format('d/m/Y') : '-' }}
                                </td>
                                <td class="py-1.5 px-3 text-center font-mono text-[11px] text-emerald-700 font-bold border-r border-slate-200/60">
                                    {{ $cred->fecha_cancelacion ? \Carbon\Carbon::parse($cred->fecha_cancelacion)->format('d/m/Y') : '-' }}
                                </td>
                                <td class="py-1.5 px-3 text-right font-mono text-slate-700 border-r border-slate-200/60 tabular-nums">
                                    $ {{ number_format($cred->importe_original, 2, ',', '.') }}
                                </td>
                                <td class="py-1.5 px-3 text-right font-mono text-slate-900 font-bold border-r border-slate-200/60 tabular-nums">
                                    $ {{ number_format($cred->cuotas->sum('entrego'), 2, ',', '.') }}
                                </td>
                                <td class="py-1 px-3 text-center">
                                    <a href="{{ route('creditos.show', $cred) }}" class="inline-flex items-center bg-slate-100 hover:bg-slate-200 text-slate-700 px-2 py-0.5 rounded text-[10px] font-bold uppercase transition">
                                        Ver →
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    </div><!-- /col-span-9 Contenido Principal -->

    <!-- PANEL LATERAL DERECHO: ÚLTIMO ESTADO DEL BANCO + COMENTARIOS DEL CLIENTE -->
    <aside class="xl:col-span-3 space-y-3 xl:sticky xl:top-3">

        {{-- 1. Tarjeta: Último Estado Bancario --}}
        @php
            $estCod = $ultimoEstadoBancoInfo['codigo'] ?? null;
            $estDesc = $ultimoEstadoBancoInfo['descripcion'] ?? null;
            $estFecha = $ultimoEstadoBancoInfo['fecha'] ?? null;
            $estRes = $ultimoEstadoBancoInfo['resultado'] ?? null;
            $esOkBanco = in_array($estCod, ['ACE', '099', 'PAGADO', 'COB'], true) || in_array($estRes, ['cobrado', 'doble_cobro_favor'], true);
            $esRechazoBanco = $estCod && !$esOkBanco;
            $fechaUltAce = $ultimoDebitoAceptado
                ? ($ultimoDebitoAceptado->fecha_resultado ?? $ultimoDebitoAceptado->envio?->fecha_devolucion ?? $ultimoDebitoAceptado->envio?->fecha_envio)
                : null;
        @endphp
        <div class="bg-white dark:bg-slate-800/95 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="px-3 py-2 bg-slate-900 text-white flex items-center justify-between gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider">🏦 Último Estado del Banco</span>
                @if(!empty($ultimoEstadoBancoInfo['banco']))
                    <span class="text-[9px] font-mono font-black px-1.5 py-0.5 rounded bg-white/15 text-white">
                        {{ $ultimoEstadoBancoInfo['banco'] }}
                    </span>
                @endif
            </div>
            <div class="p-3 space-y-2.5 text-xs">
                @if($estCod)
                    <div class="p-2.5 rounded-lg border {{ $esOkBanco ? 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-300 dark:border-emerald-800' : 'bg-rose-50 dark:bg-rose-950/50 border-rose-300 dark:border-rose-800' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-mono font-black text-sm {{ $esOkBanco ? 'text-emerald-800 dark:text-emerald-300' : 'text-rose-800 dark:text-rose-300' }}">
                                {{ $esOkBanco ? '✓' : '⚠' }} {{ $estCod }}
                            </span>
                            @if($estFecha)
                                <span class="font-mono text-[10px] font-bold {{ $esOkBanco ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700 dark:text-rose-400' }}">
                                    {{ $estFecha->format('d/m/Y') }}
                                </span>
                            @endif
                        </div>
                        @if($estDesc && strtoupper($estDesc) !== $estCod)
                            <p class="text-[11px] font-semibold mt-1 {{ $esOkBanco ? 'text-emerald-900 dark:text-emerald-200' : 'text-rose-900 dark:text-rose-200' }}">
                                {{ $estDesc }}
                            </p>
                        @endif
                        @if(!empty($ultimoEstadoBancoInfo['monto']))
                            <div class="text-[10px] font-mono mt-1 opacity-80 {{ $esOkBanco ? 'text-emerald-800 dark:text-emerald-300' : 'text-rose-800 dark:text-rose-300' }}">
                                Monto último mov.: $ {{ number_format($ultimoEstadoBancoInfo['monto'], 2, ',', '.') }}
                            </div>
                        @endif
                    </div>
                @else
                    <div class="p-2.5 rounded-lg bg-slate-50 dark:bg-slate-900/60 border border-dashed border-slate-300 dark:border-slate-700 text-[11px] text-slate-500 dark:text-slate-400 italic text-center">
                        Sin estado bancario registrado aún.
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-1.5 text-[11px] pt-1 border-t border-slate-100 dark:border-slate-700/60">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 dark:text-slate-400 font-semibold">Últ. Débito ACE/099:</span>
                        <span class="font-mono font-black {{ $fechaUltAce ? 'text-emerald-700 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $fechaUltAce ? $fechaUltAce->format('d/m/Y') : 'Nunca' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-slate-500 dark:text-slate-400 font-semibold">Cobranza:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200">
                            {{ (int)$cliente->medio_pago_preferido === 1 ? 'Débito en Cuenta' : 'Sucursal / Mostrador' }}
                        </span>
                    </div>
                    @if($cliente->cbu || $cliente->nro_cuenta)
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400 font-semibold">CBU / Cta.:</span>
                            <span class="font-mono text-[10px] font-bold text-slate-700 dark:text-slate-300 truncate max-w-[160px]" title="{{ $cliente->cbu ?: $cliente->nro_cuenta }}">
                                {{ $cliente->cbu ?: $cliente->nro_cuenta }}
                            </span>
                        </div>
                    @endif
                </div>

                <a href="{{ route('sistema.devoluciones-banco.index', ['search' => $cliente->dni ?: $cliente->nombre]) }}"
                   class="block text-center text-[10px] font-black uppercase text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 border border-indigo-200 dark:border-indigo-800 py-1.5 px-2 rounded-lg transition">
                    Ver Devoluciones del Cliente &rarr;
                </a>
            </div>
        </div>

        {{-- 2. Tarjeta: Comentarios / Novedades del Cliente --}}
        <div class="bg-white dark:bg-slate-800/95 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden flex flex-col">
            <div class="px-3 py-2 bg-blue-950 text-white flex items-center justify-between gap-2">
                <span class="text-[11px] font-black uppercase tracking-wider">💬 Comentarios</span>
                <span class="text-[10px] font-mono font-black px-1.5 py-0.5 rounded bg-white/15">
                    {{ isset($comentariosCliente) ? $comentariosCliente->count() : 0 }}
                </span>
            </div>

            {{-- Alta Rápida de Comentario --}}
            <form method="POST" action="{{ route('sistema.comentarios-clientes.store') }}"
                  class="p-2.5 bg-slate-50 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 space-y-2">
                @csrf
                <input type="hidden" name="id_cliente" value="{{ $cliente->id }}">
                <input type="hidden" name="redirect_back" value="1">
                <input type="hidden" name="origen_accion" value="estado_cuenta">
                <textarea name="mensaje" rows="2" required
                          placeholder="Agregar comentario o acuerdo de cobro..."
                          class="w-full text-[11px] py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:ring-blue-500 focus:border-blue-500"></textarea>
                <button type="submit"
                        class="w-full py-1.5 px-3 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-black uppercase shadow-xs transition cursor-pointer">
                    + Guardar Comentario
                </button>
            </form>

            {{-- Lista de Comentarios --}}
            <div class="max-h-[440px] overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700/60">
                @forelse(($comentariosCliente ?? collect()) as $com)
                    <div class="p-2.5 hover:bg-slate-50 dark:hover:bg-slate-700/30 transition" x-data="{ editando: false }">
                        <div class="flex items-center justify-between gap-1 text-[10px] text-slate-500 dark:text-slate-400 mb-1">
                            <span class="font-mono font-bold text-slate-700 dark:text-slate-300">
                                {{ $com->created_at ? $com->created_at->format('d/m/Y') : '-' }}
                            </span>
                            <div class="flex items-center gap-1">
                                <span class="truncate max-w-[95px]" title="{{ $com->usuario_nombre ?: ($com->user?->name ?? 'Sistema') }}">
                                    {{ $com->usuario_nombre ?: ($com->user?->name ?? 'Sistema') }}
                                </span>
                                <button type="button" @click="editando = !editando" title="Editar"
                                        class="text-blue-600 hover:text-blue-800 px-1 cursor-pointer">✏️</button>
                                <form method="POST" action="{{ route('sistema.comentarios-clientes.destroy', $com->id) }}"
                                      onsubmit="return confirm('¿Eliminar este comentario?');" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" title="Eliminar" class="text-rose-500 hover:text-rose-700 px-0.5 cursor-pointer">✕</button>
                                </form>
                            </div>
                        </div>

                        <p x-show="!editando" class="text-[11px] text-slate-800 dark:text-slate-100 leading-snug whitespace-pre-line break-words">
                            {{ $com->mensaje }}
                        </p>

                        <form x-show="editando" x-cloak method="POST" action="{{ route('sistema.comentarios-clientes.update', $com->id) }}" class="space-y-1.5 mt-1">
                            @csrf
                            @method('PUT')
                            <textarea name="mensaje" rows="2" required
                                      class="w-full text-[11px] py-1 px-2 rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">{{ $com->mensaje }}</textarea>
                            <div class="flex justify-end gap-1">
                                <button type="button" @click="editando = false" class="px-2 py-0.5 text-[10px] font-bold text-slate-500 bg-slate-100 rounded cursor-pointer">Cancelar</button>
                                <button type="submit" class="px-2 py-0.5 text-[10px] font-black text-white bg-blue-600 rounded cursor-pointer">Guardar</button>
                            </div>
                        </form>
                    </div>
                @empty
                    <div class="p-4 text-center text-[11px] text-slate-400 italic">
                        No hay comentarios registrados para este cliente.
                    </div>
                @endforelse
            </div>

            <div class="p-2 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700">
                <a href="{{ route('sistema.comentarios-clientes.index', ['id_cliente' => $cliente->id]) }}"
                   class="block text-center text-[10px] font-black uppercase text-blue-700 dark:text-blue-300 hover:underline">
                    Administrar en Listado General &rarr;
                </a>
            </div>
        </div>

    </aside>
    </div><!-- /grid Estado de Cuenta + Panel Lateral -->

    <!-- =================================================================== -->
    <!-- MODAL: REFINANCIACIÓN LIBRE (VALOR Y CUOTAS 1 A 20 SIN REGLAS FIJAS) -->
    <!-- =================================================================== -->
    <div x-show="modalAbierto"
         @keydown.window.escape="cerrarModal()"
         class="fixed inset-0 z-50 overflow-y-auto"
         x-cloak
         style="display: none;">
        <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity" @click="cerrarModal()"></div>

        <div class="flex min-h-full items-center justify-center p-3 sm:p-4">
            <div class="relative bg-white dark:bg-slate-800 rounded-xl max-w-2xl w-full shadow-2xl border border-slate-300 dark:border-slate-700 overflow-hidden">
                <div class="bg-amber-600 text-white px-4 py-3 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider">🔄 Refinanciación Libre de Deuda</h3>
                        <p class="text-[11px] text-amber-100 uppercase font-semibold">{{ $cliente->nombre }} • DNI {{ $cliente->dni }}</p>
                    </div>
                    <button type="button" @click="cerrarModal()" class="text-amber-100 hover:text-white font-bold text-base px-1 cursor-pointer">✕</button>
                </div>

                <form action="{{ route('creditos.refinanciar') }}" method="POST" class="p-4 space-y-3">
                    @csrf
                    <input type="hidden" name="id_cliente" value="{{ $cliente->id }}">
                    @if(request()->boolean('embed'))
                        <input type="hidden" name="embed" value="1">
                    @endif
                    <template x-for="cr in seleccionados" :key="'h-' + cr.id">
                        <input type="hidden" name="creditos_ids[]" :value="cr.id">
                    </template>

                    <!-- Créditos incluidos -->
                    <div class="bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-md p-2.5 space-y-1.5">
                        <div class="flex items-center justify-between text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300">
                            <span>Créditos seleccionados a cancelar y unificar (<span x-text="seleccionados.length"></span>)</span>
                            <span class="font-mono text-slate-900 dark:text-white">Deuda actual: $ <span x-text="formatDinero(deudaSeleccionada)"></span></span>
                        </div>
                        <div class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                            <template x-for="cr in seleccionados" :key="'chip-' + cr.id">
                                <span class="inline-flex items-center gap-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded px-2 py-0.5 text-[10px] font-mono">
                                    <strong class="text-blue-700 dark:text-blue-400" x-text="cr.identificador"></strong>
                                    <span class="text-slate-600 dark:text-slate-300" x-text="'$' + formatDinero(cr.saldo)"></span>
                                </span>
                            </template>
                        </div>
                    </div>

                    <!-- Condiciones Libres: Valor Total a Cobrar + Cantidad de Cuotas (1 a 20) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="ref_valor_a_cobrar" class="block text-[9px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-0.5">
                                Valor Total a Cobrar ($) — Libre *
                            </label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-0 pl-2.5 flex items-center text-xs font-black text-slate-400">$</span>
                                <input id="ref_valor_a_cobrar" type="number" step="0.01" min="1" lang="en-US" required
                                       name="valor_a_cobrar" x-model.number="valorACobrar"
                                       class="w-full text-sm font-mono font-black py-1.5 pl-6 pr-2 rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 shadow-sm tabular-nums">
                            </div>
                            <p class="text-[9px] mt-1 font-semibold"
                               :class="diferenciaDeuda < 0 ? 'text-emerald-700' : (diferenciaDeuda > 0 ? 'text-amber-700' : 'text-slate-400')">
                                <template x-if="diferenciaDeuda < 0">
                                    <span x-text="'Descuento / Quita aplicada: -$ ' + formatDinero(Math.abs(diferenciaDeuda))"></span>
                                </template>
                                <template x-if="diferenciaDeuda > 0">
                                    <span x-text="'Recargo / Ajuste acordado: +$ ' + formatDinero(diferenciaDeuda)"></span>
                                </template>
                                <template x-if="diferenciaDeuda === 0">
                                    <span>Igual a la deuda actual (puede editarlo libremente para aplicar descuentos).</span>
                                </template>
                            </p>
                        </div>

                        <div>
                            <label for="ref_cantidad_cuotas" class="block text-[9px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-0.5">
                                Cantidad de Cuotas (1 a 20) — Libre *
                            </label>
                            <input id="ref_cantidad_cuotas" type="number" step="1" min="1" max="20" required
                                   name="cantidad_cuotas" x-model.number="cantidadCuotas"
                                   class="w-full text-sm font-mono font-black py-1.5 px-2.5 rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 shadow-sm tabular-nums">
                            <div class="flex flex-wrap gap-1 mt-1.5">
                                <template x-for="q in [3, 6, 9, 12, 15, 18, 20]" :key="q">
                                    <button type="button" @click="cantidadCuotas = q"
                                            :class="cantidadCuotas == q ? 'bg-amber-600 text-white border-amber-600' : 'bg-slate-100 text-slate-700 border-slate-300 hover:bg-amber-100'"
                                            class="px-1.5 py-0.5 rounded border text-[9px] font-mono font-bold cursor-pointer"
                                            x-text="q + 'c'"></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Resumen del Plan Resultante -->
                    <div class="bg-blue-950 text-white rounded-md p-3 flex items-center justify-between border border-blue-900">
                        <div>
                            <span class="text-[9px] font-bold uppercase text-blue-300 block">Nuevo Plan de Refinanciación (Tipo R)</span>
                            <span class="text-xs text-blue-100">Sin interés automático adicional • Sin tope de cuotas del legajo</span>
                        </div>
                        <div class="text-right font-mono tabular-nums">
                            <span class="text-[10px] text-amber-300 font-bold block" x-text="(cantidadCuotas || 1) + ' cuota(s) mensual(es) de'"></span>
                            <span class="text-lg font-black text-white" x-text="'$ ' + formatDinero(valorCuotaCalculado)"></span>
                        </div>
                    </div>

                    <!-- Observaciones -->
                    <div>
                        <label for="ref_obs" class="block text-[9px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-0.5">Observaciones / Acuerdo (Opcional)</label>
                        <input id="ref_obs" type="text" name="observaciones" maxlength="500"
                               placeholder="Ej: Acuerdo con quita de intereses por mora y plan especial..."
                               class="w-full text-xs py-1.5 px-2.5 rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 shadow-sm">
                    </div>

                    <!-- Footer -->
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200">
                        <button type="button" @click="cerrarModal()"
                                class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-[11px] py-1.5 px-4 rounded uppercase cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                :disabled="seleccionados.length === 0 || !valorACobrar || valorACobrar <= 0 || !cantidadCuotas || cantidadCuotas < 1 || cantidadCuotas > 20"
                                class="bg-amber-600 hover:bg-amber-700 disabled:opacity-40 text-white font-bold text-[11px] py-1.5 px-5 rounded uppercase shadow-sm transition cursor-pointer">
                            ✓ Confirmar Refinanciación
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Cobro / Cancelación de Cuenta Corriente (Soporta 1 o Múltiples Medios Combinados) -->
    <div x-show="modalCtaCte" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/75 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-2xl w-full p-5 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
             @click.away="modalCtaCte = false">
            <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2.5">
                <h3 class="text-sm font-black text-violet-800 dark:text-violet-300 uppercase">💵 Pagar / Cobrar Cuenta Corriente</h3>
                <button type="button" @click="modalCtaCte = false" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-lg cursor-pointer">✕</button>
            </div>

            <div class="p-2.5 rounded-lg bg-violet-50 dark:bg-violet-950/50 border border-violet-200 dark:border-violet-800 text-xs text-violet-900 dark:text-violet-100 space-y-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span>Cliente: <strong class="uppercase">{{ $cliente->nombre }}</strong></span>
                    <div class="flex flex-wrap items-center gap-3 font-mono">
                        <span>Deuda Cta. Cte.: <strong>$ {{ number_format($deudaCtaCte, 2, ',', '.') }}</strong></span>
                        @if($saldoFavorCli > 0)
                            <span class="text-emerald-700 dark:text-emerald-300">Saldo a Favor: <strong>$ {{ number_format($saldoFavorCli, 2, ',', '.') }}</strong></span>
                        @endif
                    </div>
                </div>
                <div class="text-[11px] text-violet-700 dark:text-violet-300">
                    Podés combinar <strong>varios medios de pago en el mismo recibo</strong> (por ej. Saldo a Favor + Tarjeta, dos Tarjetas distintas, Efectivo + Transferencia o Saldo a Favor + Crédito Personal).
                </div>
            </div>

            <form action="{{ route('clientes.ctacte.cobrar', $cliente->id) }}" method="POST" class="space-y-3">
                @csrf

                <!-- Lista dinámica de medios de pago -->
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-black text-slate-700 dark:text-slate-200 uppercase">Medios de Pago (<span x-text="ctaCtePagos.length"></span>)</span>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button"
                                    x-show="ctaCteSaldoFavor > 0 && ctaCteDeudaActual > 0 && !ctaCteTieneSaldoFavorEnLista"
                                    @click="agregarLineaSaldoFavorCtaCte()"
                                    class="text-[10px] font-black uppercase px-2 py-1 rounded-lg bg-emerald-100 hover:bg-emerald-200 text-emerald-800 border border-emerald-300 cursor-pointer transition">
                                💰 Usar Saldo a Favor ($<span x-text="formatDinero(Math.min(ctaCteSaldoFavor, ctaCteDeudaActual))"></span>)
                            </button>
                            <button type="button" @click="agregarLineaPagoCtaCte()"
                                    class="text-[10px] font-black uppercase px-2.5 py-1 rounded-lg bg-violet-100 hover:bg-violet-200 dark:bg-violet-900/60 dark:hover:bg-violet-800 text-violet-800 dark:text-violet-200 border border-violet-300 dark:border-violet-700 cursor-pointer transition">
                                + Agregar otro medio
                            </button>
                        </div>
                    </div>

                    <template x-for="(pago, idx) in ctaCtePagos" :key="pago.uid">
                        <div class="p-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/60 space-y-2">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end">
                                <div class="sm:col-span-6">
                                    <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-0.5"
                                           x-text="'Medio #' + (idx + 1)"></label>
                                    <select :name="'pagos[' + idx + '][medio_pago]'" x-model="pago.medio_pago" required
                                            class="w-full text-xs font-bold py-2 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:ring-violet-500 focus:border-violet-500">
                                        @forelse(($mediosPagoCobro ?? collect()) as $mpc)
                                            <option value="{{ $mpc->codigo }}">{{ $mpc->icono }} {{ $mpc->nombre }}</option>
                                        @empty
                                            <option value="efectivo">💵 Efectivo</option>
                                            <option value="saldo_a_favor">💰 Dinero en Cuenta (Saldo a Favor)</option>
                                            <option value="transferencia">🏦 Transferencia</option>
                                            <option value="tarjeta_debito">💳 Tarjeta Débito</option>
                                            <option value="tarjeta_credito">💳 Tarjeta Crédito</option>
                                            <option value="credito_personal">📄 Crédito Personal</option>
                                        @endforelse
                                    </select>
                                </div>

                                <div class="sm:col-span-4">
                                    <div class="flex items-center justify-between mb-0.5">
                                        <label class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase">Importe ($)</label>
                                        <button type="button"
                                                x-show="ctaCteRestanteSinLinea(idx) > 0.009"
                                                @click="completarRestoLineaCtaCte(idx)"
                                                class="text-[9px] font-black text-violet-700 dark:text-violet-300 hover:underline cursor-pointer">
                                            = Resto ($<span x-text="formatDinero(ctaCteRestanteSinLinea(idx))"></span>)
                                        </button>
                                    </div>
                                    <input type="number" step="0.01" min="0.01"
                                           :name="'pagos[' + idx + '][monto]'" x-model="pago.monto" required
                                           class="w-full text-sm font-mono font-black py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:ring-violet-500 focus:border-violet-500">
                                </div>

                                <div class="sm:col-span-2 flex justify-end">
                                    <button type="button"
                                            x-show="ctaCtePagos.length > 1"
                                            @click="quitarLineaPagoCtaCte(idx)"
                                            title="Quitar medio de pago"
                                            class="w-full sm:w-auto px-2.5 py-2 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-black cursor-pointer transition">
                                        ✕
                                    </button>
                                </div>
                            </div>

                            <!-- Cupón / Referencia por renglón para tarjetas, transferencias o cheques -->
                            <div x-show="ctaCteMedioUsaCupon(pago.medio_pago)">
                                <input type="text" :name="'pagos[' + idx + '][numero_cupon]'" x-model="pago.numero_cupon"
                                       placeholder="N° de Cupón / Lote / Referencia de transferencia (opcional)"
                                       class="w-full text-[11px] font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:ring-violet-500 focus:border-violet-500">
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Resumen en vivo del pago combinado -->
                <div class="p-2.5 rounded-xl bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400">Total a cobrar:</span>
                        <strong class="font-mono text-sm text-slate-900 dark:text-white ml-1" x-text="'$ ' + formatDinero(ctaCteTotalIngresado)"></strong>
                    </div>
                    <div x-show="ctaCteDeudaActual > 0">
                        <template x-if="ctaCteTotalIngresado < (ctaCteDeudaActual - 0.01)">
                            <span class="font-bold text-amber-700 dark:text-amber-300">
                                Quedará saldo Cta. Cte.: <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteDeudaActual - ctaCteTotalIngresado)"></strong>
                            </span>
                        </template>
                        <template x-if="Math.abs(ctaCteTotalIngresado - ctaCteDeudaActual) <= 0.01">
                            <span class="font-black text-emerald-700 dark:text-emerald-300">✓ Cancela el 100% de la Cuenta Corriente</span>
                        </template>
                        <template x-if="ctaCteTotalIngresado > (ctaCteDeudaActual + 0.01)">
                            <span class="font-bold text-emerald-700 dark:text-emerald-300">
                                Cancela Cta. Cte. + Excedente a Favor: <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteTotalIngresado - ctaCteDeudaActual)"></strong>
                            </span>
                        </template>
                    </div>
                </div>

                <!-- Alerta Saldo a Favor (Dinero en Cuenta) -->
                <div x-show="ctaCteTotalFavorUsado > 0"
                     class="p-2.5 rounded-lg border text-xs"
                     :class="(ctaCteTotalFavorUsado > (ctaCteSaldoFavor + 0.01) || ctaCteTotalFavorUsado > (ctaCteDeudaActual + 0.01)) ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200' : 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-700 text-emerald-900 dark:text-emerald-200'">
                    <div>
                        💰 Dinero en Cuenta aplicado: <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteTotalFavorUsado)"></strong>
                        / Disponible: <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteSaldoFavor)"></strong>
                    </div>
                    <div x-show="ctaCteTotalFavorUsado > (ctaCteSaldoFavor + 0.01)" class="font-bold mt-1">
                        ⚠️ El monto de Dinero en Cuenta supera el saldo disponible.
                    </div>
                    <div x-show="ctaCteTotalFavorUsado > (ctaCteDeudaActual + 0.01)" class="font-bold mt-1">
                        ⚠️ El monto de Dinero en Cuenta no puede superar la deuda actual en Cuenta Corriente.
                    </div>
                </div>

                <!-- Plan de Cuotas cuando alguna línea paga con Crédito Personal -->
                <div x-show="ctaCteEsCredito" class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-1 text-xs">
                        <span class="font-black text-indigo-950 dark:text-indigo-200 uppercase text-[10px]"
                              x-text="'📄 Financiar $' + formatDinero(ctaCteTotalCredito) + ' con Crédito Personal (1 a ' + ctaCteMaxCuotas + (ctaCteMaxCuotas === 1 ? ' pago' : ' cuotas') + '):'"></span>
                        <span class="text-[10px] font-bold text-indigo-700 dark:text-indigo-300"
                              x-text="'Interés lote: ' + ctaCteTasaInteres + '%'"></span>
                    </div>

                    <input type="hidden" name="cuotas" :value="ctaCteCuotas">

                    <div class="grid gap-1.5"
                         :class="ctaCteCuotasLista.length <= 2 ? 'grid-cols-2' : (ctaCteCuotasLista.length === 3 ? 'grid-cols-3' : 'grid-cols-3 sm:grid-cols-4')">
                        <template x-for="n in ctaCteCuotasLista" :key="'ctacte-c-' + n">
                            <button type="button" @click="ctaCteCuotas = n"
                                    :class="ctaCteCuotas === n ? 'bg-indigo-600 text-white font-black shadow-sm' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border border-slate-300 dark:border-slate-600 hover:bg-indigo-100 dark:hover:bg-slate-800'"
                                    class="py-1.5 px-2 rounded-lg text-center transition cursor-pointer">
                                <span class="text-xs font-bold block" x-text="n + (n === 1 ? ' Pago' : ' Cuotas')"></span>
                                <span class="text-[10px] font-mono block opacity-90" x-text="'$' + formatDinero(ctaCteValorCuota(n))"></span>
                            </button>
                        </template>
                    </div>

                    <div class="text-[11px] text-indigo-900 dark:text-indigo-200 border-t border-indigo-200 dark:border-indigo-800 pt-2 space-y-0.5">
                        <div class="flex justify-between">
                            <span>Capital financiado con Crédito Personal:</span>
                            <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteTotalCredito)"></strong>
                        </div>
                        <div class="flex justify-between" x-show="ctaCteInteres(ctaCteCuotas) > 0">
                            <span>Interés financiación (<span x-text="ctaCtePorcentajeInteres(ctaCteCuotas)"></span>%):</span>
                            <strong class="font-mono" x-text="'$ ' + formatDinero(ctaCteInteres(ctaCteCuotas))"></strong>
                        </div>
                        <div class="flex justify-between font-black text-indigo-950 dark:text-white">
                            <span>Total Pagaré (<span x-text="ctaCteCuotas"></span>c):</span>
                            <span class="font-mono" x-text="'$ ' + formatDinero(ctaCteTotalPagare(ctaCteCuotas))"></span>
                        </div>
                        <div class="text-[10px] text-indigo-700 dark:text-indigo-300 pt-1">
                            ✓ No vuelve a facturar. Cancela la Cta. Cte., genera Crédito Personal + Pagaré imprimible por la porción financiada y emite Recibo unificado.
                        </div>
                    </div>

                    <div x-show="ctaCteDeudaActual <= 0"
                         class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200 text-[11px] font-bold">
                        ⚠️ El cliente no tiene deuda pendiente en Cuenta Corriente para financiar con Crédito Personal.
                    </div>
                    <div x-show="ctaCteDeudaActual > 0 && ctaCteTotalCredito > (Math.max(0, ctaCteDeudaActual - ctaCteTotalFavorUsado) + 0.01)"
                         class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200 text-[11px] font-bold">
                        ⚠️ El monto con Crédito Personal no puede superar el saldo financiable ($ <span class="font-mono" x-text="formatDinero(Math.max(0, ctaCteDeudaActual - ctaCteTotalFavorUsado))"></span>).
                    </div>

                    @if(!$presentacionActiva)
                        <div class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200 text-[11px] font-bold">
                            ⚠️ No hay un lote/presentación abierto en la sucursal del cliente para dar de alta el Crédito Personal.
                        </div>
                    @endif

                    @if(!empty($estadoCrediticio) && ($estadoCrediticio['suspendido'] || $estadoCrediticio['tiene_mora']))
                        <div class="p-2 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-[11px] space-y-1.5">
                            <div class="font-bold">⚠️ Atención: {{ implode(' ', $estadoCrediticio['motivos_bloqueo'] ?? []) }}</div>
                            <label class="flex items-center gap-2 cursor-pointer font-bold">
                                <input type="checkbox" name="autorizado_vendedor" value="1" x-model="ctaCteAutorizadoVendedor"
                                       class="rounded border-amber-400 text-amber-600 focus:ring-amber-500">
                                <span>Autorizar excepcionalmente como vendedor</span>
                            </label>
                        </div>
                    @endif
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">Observaciones (opcional):</label>
                    <input type="text" name="observaciones" x-model="ctaCteObs"
                           placeholder="Ej: Pago fin de mes / combinado saldo a favor + tarjeta"
                           class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:ring-violet-500 focus:border-violet-500">
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                    <button type="button" @click="modalCtaCte = false"
                            class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase cursor-pointer">
                        Cancelar
                    </button>
                    <button type="submit"
                            :disabled="!ctaCtePuedeEnviar"
                            :class="!ctaCtePuedeEnviar ? 'bg-slate-300 dark:bg-slate-700 text-slate-500 cursor-not-allowed' : 'bg-violet-600 hover:bg-violet-700 text-white cursor-pointer'"
                            class="font-black text-xs py-2 px-5 rounded-lg shadow uppercase transition">
                        <span x-text="ctaCteEsCredito ? '✓ Registrar Cobro y Generar Crédito + Pagaré' : '✓ Registrar Pago y Emitir Recibo'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    </div>

    <script>
        function refinanciacionModal() {
            const mediosPagoTipos = @json(($mediosPagoCobro ?? collect())->pluck('tipo_base', 'codigo'));
            let pagoUidCounter = 1;
            return {
                modalAbierto: false,
                seleccionados: [],
                valorACobrar: 0,
                cantidadCuotas: 6,
                modalCtaCte: false,
                ctaCtePagos: [],
                ctaCteCuotas: 1,
                ctaCteAutorizadoVendedor: false,
                ctaCteObs: '',
                ctaCteDeudaActual: {{ (float) $deudaCtaCte }},
                ctaCteSaldoFavor: {{ (float) $saldoFavorCli }},
                ctaCteTasaInteres: {{ (float) ($tasaInteresCredito ?? 0) }},
                ctaCtePrimeraSinInteres: {{ ($primeraSinInteres ?? true) ? 'true' : 'false' }},
                ctaCteMaxCuotas: {{ max(1, min(12, (int) ($estadoCrediticio['max_cuotas'] ?? ($cliente->max_cuotas ?? 4)))) }},
                ctaCteRequiereAutorizacion: {{ (!empty($estadoCrediticio) && ($estadoCrediticio['suspendido'] || $estadoCrediticio['tiene_mora'])) ? 'true' : 'false' }},
                ctaCteTienePresentacion: {{ $presentacionActiva ? 'true' : 'false' }},

                ctaCteEsMedioFavor(cod) {
                    return cod === 'saldo_a_favor' || mediosPagoTipos[cod] === 'saldo_favor';
                },
                ctaCteEsMedioCredito(cod) {
                    return cod === 'credito_personal' || mediosPagoTipos[cod] === 'credito';
                },
                ctaCteMedioUsaCupon(cod) {
                    const tb = mediosPagoTipos[cod] || '';
                    return ['tarjeta_debito', 'tarjeta_credito', 'transferencia', 'cheque'].includes(cod)
                        || ['tarjeta', 'debito', 'credito_tarjeta', 'transferencia', 'cheque'].includes(tb);
                },
                get ctaCteTotalIngresado() {
                    return Math.round(this.ctaCtePagos.reduce((acc, p) => acc + (parseFloat(p.monto) || 0), 0) * 100) / 100;
                },
                get ctaCteTotalFavorUsado() {
                    return Math.round(this.ctaCtePagos
                        .filter(p => this.ctaCteEsMedioFavor(p.medio_pago))
                        .reduce((acc, p) => acc + (parseFloat(p.monto) || 0), 0) * 100) / 100;
                },
                get ctaCteTotalCredito() {
                    return Math.round(this.ctaCtePagos
                        .filter(p => this.ctaCteEsMedioCredito(p.medio_pago))
                        .reduce((acc, p) => acc + (parseFloat(p.monto) || 0), 0) * 100) / 100;
                },
                get ctaCteTieneSaldoFavorEnLista() {
                    return this.ctaCtePagos.some(p => this.ctaCteEsMedioFavor(p.medio_pago));
                },
                get ctaCteEsCredito() {
                    return this.ctaCteTotalCredito > 0;
                },
                ctaCteRestanteSinLinea(idx) {
                    const otros = this.ctaCtePagos.reduce((acc, p, i) => i === idx ? acc : acc + (parseFloat(p.monto) || 0), 0);
                    return Math.max(0, Math.round((this.ctaCteDeudaActual - otros) * 100) / 100);
                },
                completarRestoLineaCtaCte(idx) {
                    if (!this.ctaCtePagos[idx]) return;
                    let resto = this.ctaCteRestanteSinLinea(idx);
                    if (this.ctaCteEsMedioFavor(this.ctaCtePagos[idx].medio_pago)) {
                        resto = Math.min(resto, this.ctaCteSaldoFavor);
                    }
                    this.ctaCtePagos[idx].monto = resto > 0 ? resto.toFixed(2) : '';
                },
                agregarLineaPagoCtaCte(medio = 'efectivo', montoSug = null) {
                    const resto = Math.max(0, Math.round((this.ctaCteDeudaActual - this.ctaCteTotalIngresado) * 100) / 100);
                    const val = montoSug !== null ? montoSug : resto;
                    this.ctaCtePagos.push({
                        uid: 'p-' + (pagoUidCounter++),
                        medio_pago: medio,
                        monto: val > 0 ? Number(val).toFixed(2) : '',
                        numero_cupon: '',
                    });
                },
                agregarLineaSaldoFavorCtaCte() {
                    const usar = Math.round(Math.min(this.ctaCteSaldoFavor, this.ctaCteDeudaActual) * 100) / 100;
                    if (usar <= 0) return;
                    // Si la única línea existente tiene el total completo, ajustarla al resto automáticamente
                    if (this.ctaCtePagos.length === 1 && Math.abs((parseFloat(this.ctaCtePagos[0].monto) || 0) - this.ctaCteDeudaActual) <= 0.01) {
                        const resto = Math.max(0, Math.round((this.ctaCteDeudaActual - usar) * 100) / 100);
                        if (resto > 0) {
                            this.ctaCtePagos[0].monto = resto.toFixed(2);
                            this.ctaCtePagos.unshift({
                                uid: 'p-' + (pagoUidCounter++),
                                medio_pago: 'saldo_a_favor',
                                monto: usar.toFixed(2),
                                numero_cupon: '',
                            });
                            return;
                        }
                        this.ctaCtePagos[0].medio_pago = 'saldo_a_favor';
                        this.ctaCtePagos[0].monto = usar.toFixed(2);
                        return;
                    }
                    this.agregarLineaPagoCtaCte('saldo_a_favor', usar);
                },
                quitarLineaPagoCtaCte(idx) {
                    if (this.ctaCtePagos.length <= 1) return;
                    this.ctaCtePagos.splice(idx, 1);
                },
                get ctaCteCuotasLista() {
                    let arr = [];
                    for (let i = 1; i <= this.ctaCteMaxCuotas; i++) arr.push(i);
                    return arr;
                },
                ctaCtePorcentajeInteres(n) {
                    const q = Math.max(1, parseInt(n, 10) || 1);
                    const tramos = this.ctaCtePrimeraSinInteres ? (q - 1) : q;
                    return Math.round(this.ctaCteTasaInteres * tramos * 100) / 100;
                },
                ctaCteTotalPagare(n) {
                    const cap = Math.max(0, this.ctaCteTotalCredito);
                    const pct = this.ctaCtePorcentajeInteres(n);
                    return Math.round(cap * (1 + pct / 100) * 100) / 100;
                },
                ctaCteInteres(n) {
                    const cap = Math.max(0, this.ctaCteTotalCredito);
                    return Math.max(0, Math.round((this.ctaCteTotalPagare(n) - cap) * 100) / 100);
                },
                ctaCteValorCuota(n) {
                    const q = Math.max(1, parseInt(n, 10) || 1);
                    return Math.round((this.ctaCteTotalPagare(q) / q) * 100) / 100;
                },
                get ctaCtePuedeEnviar() {
                    if (!this.ctaCtePagos.length) return false;
                    if (this.ctaCtePagos.some(p => !p.medio_pago || (parseFloat(p.monto) || 0) <= 0)) return false;
                    if (this.ctaCteTotalIngresado <= 0) return false;
                    if (this.ctaCteTotalFavorUsado > (this.ctaCteSaldoFavor + 0.01)) return false;
                    if (this.ctaCteTotalFavorUsado > 0 && this.ctaCteTotalFavorUsado > (this.ctaCteDeudaActual + 0.01)) return false;
                    if (this.ctaCteEsCredito) {
                        if (!this.ctaCteTienePresentacion) return false;
                        const maxFin = Math.max(0, this.ctaCteDeudaActual - this.ctaCteTotalFavorUsado);
                        if (this.ctaCteDeudaActual <= 0 || this.ctaCteTotalCredito > (maxFin + 0.01)) return false;
                        if (this.ctaCteRequiereAutorizacion && !this.ctaCteAutorizadoVendedor) return false;
                    }
                    return true;
                },

                abrirModalCtaCte(deudaSugerida) {
                    const deuda = Math.max(0, Math.round((parseFloat(deudaSugerida) || 0) * 100) / 100);
                    this.ctaCtePagos = [];
                    if (deuda > 0 && this.ctaCteSaldoFavor > 0) {
                        const usarFavor = Math.round(Math.min(deuda, this.ctaCteSaldoFavor) * 100) / 100;
                        const resto = Math.round(Math.max(0, deuda - usarFavor) * 100) / 100;
                        this.ctaCtePagos.push({
                            uid: 'p-' + (pagoUidCounter++),
                            medio_pago: 'saldo_a_favor',
                            monto: usarFavor.toFixed(2),
                            numero_cupon: '',
                        });
                        if (resto > 0) {
                            this.ctaCtePagos.push({
                                uid: 'p-' + (pagoUidCounter++),
                                medio_pago: 'efectivo',
                                monto: resto.toFixed(2),
                                numero_cupon: '',
                            });
                        }
                    } else {
                        this.ctaCtePagos.push({
                            uid: 'p-' + (pagoUidCounter++),
                            medio_pago: 'efectivo',
                            monto: deuda > 0 ? deuda.toFixed(2) : '',
                            numero_cupon: '',
                        });
                    }
                    this.ctaCteCuotas = 1;
                    this.ctaCteAutorizadoVendedor = false;
                    this.ctaCteObs = '';
                    this.modalCtaCte = true;
                },

                get deudaSeleccionada() {
                    return Math.round(this.seleccionados.reduce((acc, c) => acc + (parseFloat(c.saldo) || 0), 0) * 100) / 100;
                },
                get diferenciaDeuda() {
                    return Math.round(((parseFloat(this.valorACobrar) || 0) - this.deudaSeleccionada) * 100) / 100;
                },
                get valorCuotaCalculado() {
                    const n = Math.max(1, Math.min(20, parseInt(this.cantidadCuotas, 10) || 1));
                    const tot = Math.max(0, parseFloat(this.valorACobrar) || 0);
                    return Math.round((tot / n) * 100) / 100;
                },
                abrirModalRefinanciacion() {
                    const checks = Array.from(document.querySelectorAll('.chk-credito-activo'));
                    let marcados = checks.filter(c => c.checked);
                    if (marcados.length === 0) {
                        marcados = checks;
                    }
                    if (marcados.length === 0) {
                        return;
                    }
                    this.seleccionados = marcados.map(c => ({
                        id: c.value,
                        identificador: c.dataset.identificador || ('#' + c.value),
                        saldo: parseFloat(c.dataset.saldo || '0') || 0,
                    }));
                    this.valorACobrar = this.deudaSeleccionada;
                    this.cantidadCuotas = 6;
                    this.modalAbierto = true;
                },
                cerrarModal() {
                    this.modalAbierto = false;
                },
                formatDinero(val) {
                    return Number(val || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
            };
        }
    </script>
</x-app-layout>