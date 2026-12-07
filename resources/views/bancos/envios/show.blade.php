<x-app-layout>
    <div class="max-w-7xl mx-auto py-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-700 pb-3">
            <div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('bancos.envios.index') }}" class="px-2 py-1 rounded border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-100">← Volver</a>
                    <h1 class="text-lg font-black text-slate-900 dark:text-white uppercase">
                        🏦 {{ $envio->banco_nombre }} — Período {{ $envio->periodo }} @if($envio->lote_numero)(Lote #{{ $envio->lote_numero }})@endif
                    </h1>
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Modalidad: <strong>{{ $envio->modalidad === 'agrupado_cliente' ? 'Agrupado por Cliente (el motivo se imputa a todos sus créditos enviados)' : 'Individual por Crédito' }}</strong> •
                    Si un crédito vuelve cobrado pero ya fue pagado en sucursal, se acredita automáticamente como <strong>Dinero en Cuenta</strong>.
                </p>
            </div>
            <a href="{{ route('bancos.envios.exportar', $envio->id) }}"
               class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs uppercase shadow-sm">
                📥 Exportar CSV
            </a>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 border-l-4 border-emerald-500 rounded text-xs font-bold text-emerald-900">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="p-3 bg-rose-50 border-l-4 border-rose-500 rounded text-xs font-bold text-rose-800">{{ session('error') }}</div>
        @endif

        <!-- KPIs + Resumen por Motivo -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <span class="text-[10px] font-bold uppercase text-slate-500 block">Registros Enviados</span>
                <span class="text-xl font-mono font-black text-slate-900 dark:text-white">{{ $envio->cantidad_registros }}</span>
            </div>
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <span class="text-[10px] font-bold uppercase text-slate-500 block">Total Enviado</span>
                <span class="text-xl font-mono font-black text-slate-900 dark:text-white">$ {{ number_format((float) $envio->importe_enviado, 2, ',', '.') }}</span>
            </div>
            <div class="bg-emerald-50 p-3 rounded-xl border border-emerald-200">
                <span class="text-[10px] font-bold uppercase text-emerald-700 block">Total Cobrado</span>
                <span class="text-xl font-mono font-black text-emerald-800">$ {{ number_format((float) $envio->importe_cobrado, 2, ',', '.') }}</span>
            </div>
            <div class="bg-rose-50 p-3 rounded-xl border border-rose-200">
                <span class="text-[10px] font-bold uppercase text-rose-700 block">Total Rechazado</span>
                <span class="text-xl font-mono font-black text-rose-800">$ {{ number_format((float) $envio->importe_rechazado, 2, ',', '.') }}</span>
            </div>
        </div>

        <!-- Resumen de Motivos + Carga Masiva CSV -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="text-[10px] font-black uppercase text-slate-500 mb-2">Desglose por Motivo de Devolución</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($resumenMotivos as $rm)
                        <a href="{{ route('bancos.envios.show', ['envio' => $envio->id, 'resultado' => $rm->resultado, 'motivo' => $rm->codigo_motivo ?: 'all']) }}"
                           class="px-2 py-1 rounded-lg border text-[11px] font-bold {{ $rm->resultado === 'rechazado' ? 'bg-rose-50 border-rose-200 text-rose-800' : ($rm->resultado === 'pendiente' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800') }}">
                            {{ $rm->codigo_motivo ?: strtoupper($rm->resultado) }}: <strong>{{ $rm->cant }}</strong>
                            <span class="font-mono text-[10px]">(${{ number_format((float) $rm->total_env, 0, ',', '.') }})</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="text-[10px] font-black uppercase text-slate-500 mb-2">Importar Archivo de Devolución Bancaria (CSV: DNI/Cuenta;MOTIVO)</div>
                <form action="{{ route('bancos.envios.importar-devolucion', $envio->id) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="file" name="archivo" required accept=".csv,.txt" class="text-xs flex-1">
                    <input type="date" name="fecha_resultado" value="{{ date('Y-m-d') }}" class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1 px-2">
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs uppercase cursor-pointer">
                        📤 Procesar Devolución
                    </button>
                </form>
            </div>
        </div>

        <!-- Filtros -->
        <form method="GET" class="flex flex-wrap items-center gap-2 bg-white dark:bg-slate-800 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar cliente, DNI o cuenta..."
                   class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1.5 px-3 flex-1 min-w-[200px]">
            <select name="resultado" class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1.5 px-2.5">
                <option value="all">Todos los resultados</option>
                <option value="pendiente" {{ request('resultado') === 'pendiente' ? 'selected' : '' }}>Pendientes</option>
                <option value="cobrado" {{ request('resultado') === 'cobrado' ? 'selected' : '' }}>Cobrados</option>
                <option value="doble_cobro_favor" {{ request('resultado') === 'doble_cobro_favor' ? 'selected' : '' }}>Doble Cobro (A Favor)</option>
                <option value="rechazado" {{ request('resultado') === 'rechazado' ? 'selected' : '' }}>Rechazados</option>
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-bold text-xs uppercase cursor-pointer">Filtrar</button>
            <a href="{{ route('bancos.envios.show', $envio->id) }}" class="text-xs text-slate-500 underline ml-1">Limpiar</a>
        </form>

        <!-- Tabla de Registros -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-[10px] uppercase font-black text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-2 px-3">Cliente / Cuenta</th>
                            <th class="py-2 px-3">Créditos / Cuotas Enviadas</th>
                            <th class="py-2 px-3 text-right">Importe</th>
                            <th class="py-2 px-3 text-center">Resultado / Motivo</th>
                            <th class="py-2 px-3 text-right">Imputar Devolución</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @foreach($items as $it)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40">
                                <td class="py-2 px-3">
                                    @if($it->cliente)
                                        <a href="{{ route('clientes.estado-cuenta', $it->cliente->id) }}" class="font-bold uppercase text-indigo-700 dark:text-indigo-400 hover:underline block">
                                            {{ $it->cliente->nombre }}
                                        </a>
                                        <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">DNI: {{ $it->cliente->dni }} @if($it->nro_cuenta_banco) • Cta: {{ $it->nro_cuenta_banco }} @endif</span>
                                    @else
                                        <span class="text-slate-400">Cliente #{{ $it->id_cliente }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-[11px]">
                                    @if(!empty($it->cuotas_enviadas))
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($it->cuotas_enviadas as $cRow)
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 font-mono text-[10px]">
                                                    {{ $cRow['identificador'] ?? ('#' . ($cRow['credito_id'] ?? '')) }} C{{ $cRow['num_cuota'] ?? '' }} (${{ number_format((float) ($cRow['importe'] ?? 0), 0, ',', '.') }})
                                                </span>
                                            @endforeach
                                        </div>
                                    @elseif($it->credito)
                                        <span class="font-mono font-bold">{{ $it->credito->full_identificador }}</span>
                                    @else
                                        <span class="text-slate-400 italic">Débito consolidado del mes</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold whitespace-nowrap">
                                    $ {{ number_format((float) $it->importe_enviado, 2, ',', '.') }}
                                    @if((float) $it->importe_a_favor_generado > 0)
                                        <span class="block text-[10px] text-emerald-700">+${{ number_format((float) $it->importe_a_favor_generado, 2, ',', '.') }} a favor</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($it->resultado === 'cobrado')
                                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-black text-[10px] uppercase">✓ COBRADO</span>
                                    @elseif($it->resultado === 'doble_cobro_favor')
                                        <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-black text-[10px] uppercase">💰 DOBLE COBRO → A FAVOR</span>
                                    @elseif($it->resultado === 'rechazado')
                                        <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-black text-[10px] uppercase">{{ $it->codigo_motivo }}</span>
                                        <span class="block text-[10px] text-rose-700 mt-0.5">{{ $it->motivo_legible }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-black text-[10px] uppercase">PENDIENTE</span>
                                    @endif
                                    @if($it->fecha_resultado)
                                        <span class="block text-[9px] font-mono text-slate-400">{{ $it->fecha_resultado->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right">
                                    @if($it->resultado === 'pendiente')
                                        <div class="inline-flex items-center gap-1">
                                            <form action="{{ route('bancos.envios.item.resultado', [$envio->id, $it->id]) }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="resultado" value="cobrado">
                                                <input type="hidden" name="codigo_motivo" value="PAGADO">
                                                <button type="submit" class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] uppercase cursor-pointer">
                                                    ✓ Cobrado
                                                </button>
                                            </form>
                                            <form action="{{ route('bancos.envios.item.resultado', [$envio->id, $it->id]) }}" method="POST" class="inline-flex items-center gap-1">
                                                @csrf
                                                <input type="hidden" name="resultado" value="rechazado">
                                                <select name="codigo_motivo" class="text-[10px] font-bold rounded border-rose-300 dark:border-rose-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-0.5 px-1">
                                                    <option value="S/FONDOS">S/FONDOS</option>
                                                    <option value="S/CONTRATO">S/CONTRATO</option>
                                                    <option value="NO HAY CUENTA">NO HAY CUENTA</option>
                                                    <option value="BLOQUEO">BLOQUEO</option>
                                                    <option value="R10">R10 - Sin Fondos</option>
                                                    <option value="R08">R08 - Stop Debit</option>
                                                    <option value="R02">R02 - Cta Cerrada</option>
                                                    <option value="R15">R15 - Sin Convenio</option>
                                                </select>
                                                <button type="submit" class="px-2 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white font-bold text-[10px] uppercase cursor-pointer">
                                                    ✕ Rechazar
                                                </button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="text-[10px] text-slate-400">Imputado</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $items->links() }}</div>
        </div>
    </div>
</x-app-layout>
