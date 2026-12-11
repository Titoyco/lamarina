<x-app-layout>
    <div class="max-w-7xl mx-auto py-3 space-y-4">

        {{-- Cabecera --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div>
                <h1 class="text-xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                    <span>🏦 Devoluciones Bancarias (TDF / Chubut)</span>
                    <span class="text-xs font-mono font-bold px-2 py-0.5 rounded-full bg-indigo-100 dark:bg-indigo-950 text-indigo-800 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                        {{ number_format((int)($resumen->total_registros ?? 0), 0, ',', '.') }} registros
                    </span>
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Listado histórico consolidado de débitos y devoluciones de Banco Tierra del Fuego (BTF) y Banco del Chubut (BCH).
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('sistema.devoluciones-banco.index', array_merge(request()->query(), ['export' => 'csv'])) }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-black text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 border border-emerald-300 dark:border-emerald-700 rounded-xl transition">
                    <span>📥 Exportar CSV</span>
                </a>
                <a href="{{ route('bancos.envios.index') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60 hover:bg-indigo-100 border border-indigo-200 dark:border-indigo-800 rounded-xl transition">
                    <span>📤 Ir a Envíos por Lote</span>
                </a>
                <a href="{{ route('sistema.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-xl shadow-2xs transition">
                    &larr; Sistema
                </a>
            </div>
        </div>

        {{-- KPIs Resumen --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 p-3.5 shadow-2xs">
                <div class="text-[10px] font-black uppercase text-slate-500 dark:text-slate-400">Registros Filtrados</div>
                <div class="text-xl font-black font-mono text-slate-900 dark:text-white mt-0.5">
                    {{ number_format((int)($resumen->total_registros ?? 0), 0, ',', '.') }}
                </div>
                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">
                    ✅ {{ number_format((int)($resumen->cant_cobrados ?? 0), 0, ',', '.') }} cobrados • ❌ {{ number_format((int)($resumen->cant_rechazados ?? 0), 0, ',', '.') }} rechazados
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 p-3.5 shadow-2xs">
                <div class="text-[10px] font-black uppercase text-slate-500 dark:text-slate-400">Monto Total Enviado</div>
                <div class="text-xl font-black font-mono text-slate-900 dark:text-white mt-0.5">
                    $ {{ number_format((float)($resumen->total_enviado ?? 0), 2, ',', '.') }}
                </div>
            </div>

            <div class="bg-emerald-50/70 dark:bg-emerald-950/30 rounded-2xl border border-emerald-200 dark:border-emerald-800 p-3.5 shadow-2xs">
                <div class="text-[10px] font-black uppercase text-emerald-700 dark:text-emerald-300">Total Cobrado (ACE / 099)</div>
                <div class="text-xl font-black font-mono text-emerald-700 dark:text-emerald-300 mt-0.5">
                    $ {{ number_format((float)($resumen->total_cobrado ?? 0), 2, ',', '.') }}
                </div>
            </div>

            <div class="bg-rose-50/70 dark:bg-rose-950/30 rounded-2xl border border-rose-200 dark:border-rose-800 p-3.5 shadow-2xs">
                <div class="text-[10px] font-black uppercase text-rose-700 dark:text-rose-300">Total Rechazado</div>
                <div class="text-xl font-black font-mono text-rose-700 dark:text-rose-300 mt-0.5">
                    $ {{ number_format((float)($resumen->total_rechazado ?? 0), 2, ',', '.') }}
                </div>
            </div>
        </div>

        {{-- Filtros --}}
        <form method="GET" action="{{ route('sistema.devoluciones-banco.index') }}"
              class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 p-4 shadow-2xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-3">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Buscar Cliente / DNI / CBU</label>
                    <input type="text" name="search" value="{{ $search }}"
                           placeholder="Nombre, DNI, CBU o motivo..."
                           class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Banco</label>
                    <select name="banco"
                            class="w-full text-xs py-2 px-2.5 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white font-bold">
                        <option value="TODOS" {{ $banco === 'TODOS' ? 'selected' : '' }}>Todos (BTF + BCH)</option>
                        <option value="BTF" {{ $banco === 'BTF' ? 'selected' : '' }}>BTF — Tierra del Fuego</option>
                        <option value="BCH" {{ $banco === 'BCH' ? 'selected' : '' }}>BCH — Banco del Chubut</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Resultado</label>
                    <select name="resultado"
                            class="w-full text-xs py-2 px-2.5 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                        <option value="todos" {{ $resultado === 'todos' ? 'selected' : '' }}>Todos</option>
                        <option value="cobrado" {{ $resultado === 'cobrado' ? 'selected' : '' }}>✅ Cobrado</option>
                        <option value="rechazado" {{ $resultado === 'rechazado' ? 'selected' : '' }}>❌ Rechazado</option>
                        <option value="doble_cobro_favor" {{ $resultado === 'doble_cobro_favor' ? 'selected' : '' }}>💠 Doble cobro (a favor)</option>
                        <option value="pendiente" {{ $resultado === 'pendiente' ? 'selected' : '' }}>⏳ Pendiente</option>
                    </select>
                </div>

                <div class="lg:col-span-1">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Código</label>
                    <select name="codigo"
                            class="w-full text-xs py-2 px-2 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white font-mono">
                        <option value="">Todos</option>
                        @foreach($codigosDisponibles as $cod)
                            <option value="{{ $cod }}" {{ $codigo === $cod ? 'selected' : '' }}>{{ $cod }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-1">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Desde</label>
                    <input type="date" name="desde" value="{{ $desde }}"
                           class="w-full text-xs py-2 px-2 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>

                <div class="lg:col-span-1">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Hasta</label>
                    <input type="date" name="hasta" value="{{ $hasta }}"
                           class="w-full text-xs py-2 px-2 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>

                <div class="lg:col-span-2 flex items-center gap-1.5">
                    <button type="submit"
                            class="flex-1 py-2 px-3 text-xs font-black text-white bg-slate-800 hover:bg-slate-900 dark:bg-blue-600 dark:hover:bg-blue-700 rounded-xl transition cursor-pointer">
                        🔍 Filtrar
                    </button>
                    @if($search !== '' || $banco !== 'TODOS' || $resultado !== 'todos' || $codigo !== '' || $desde !== '' || $hasta !== '')
                        <a href="{{ route('sistema.devoluciones-banco.index') }}"
                           title="Limpiar filtros"
                           class="py-2 px-2.5 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 rounded-xl transition">
                            ✕
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Tabla de Devoluciones --}}
        <div class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-900/80 border-b border-slate-200 dark:border-slate-700 text-[10px] font-black uppercase text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-2.5 px-3 whitespace-nowrap">Fecha</th>
                            <th class="py-2.5 px-3 whitespace-nowrap">Banco / Lote</th>
                            <th class="py-2.5 px-3">Cliente</th>
                            <th class="py-2.5 px-3 whitespace-nowrap">Crédito</th>
                            <th class="py-2.5 px-3">Estado / Código</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Monto</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse($devoluciones as $it)
                            @php
                                $fechaItem = $it->fecha_resultado ?? $it->envio?->fecha_devolucion ?? $it->envio?->fecha_envio;
                                $esCobrado = in_array($it->resultado, ['cobrado', 'doble_cobro_favor'], true);
                                $esRechazado = $it->resultado === 'rechazado';
                                $montoMostrar = $esCobrado && (float)$it->importe_cobrado > 0
                                    ? (float)$it->importe_cobrado
                                    : (float)$it->importe_enviado;
                                $bancoCod = strtoupper((string)($it->envio?->banco ?? ''));
                            @endphp
                            <tr class="hover:bg-slate-50/90 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="py-2.5 px-3 font-mono font-bold text-slate-700 dark:text-slate-200 whitespace-nowrap">
                                    {{ $fechaItem ? $fechaItem->format('d/m/Y') : '-' }}
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-black border {{ $bancoCod === 'BTF' ? 'bg-sky-100 dark:bg-sky-950/70 text-sky-800 dark:text-sky-300 border-sky-200 dark:border-sky-800' : 'bg-indigo-100 dark:bg-indigo-950/70 text-indigo-800 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800' }}">
                                            {{ $bancoCod === 'BTF' ? 'BTF (TDF)' : ($bancoCod === 'BCH' ? 'BCH (Chubut)' : $bancoCod) }}
                                        </span>
                                        @if($it->envio)
                                            <a href="{{ route('bancos.envios.show', $it->envio->id) }}"
                                               class="text-[10px] font-mono text-slate-500 hover:text-blue-600 hover:underline">
                                                {{ $it->envio->periodo ?: ('Envío #' . $it->envio->id) }}
                                            </a>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 min-w-[220px]">
                                    @if($it->cliente)
                                        <a href="{{ route('clientes.estado-cuenta', $it->cliente->id) }}"
                                           class="font-black text-blue-700 dark:text-blue-400 hover:underline uppercase block leading-tight">
                                            {{ $it->cliente->nombre }}
                                        </a>
                                        <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">
                                            DNI: {{ $it->cliente->dni }}
                                            @if($it->cbu || $it->nro_cuenta_banco)
                                                • {{ $it->cbu ?: $it->nro_cuenta_banco }}
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic">Cliente #{{ $it->id_cliente }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 whitespace-nowrap font-mono text-[11px]">
                                    @if($it->credito)
                                        <a href="{{ route('creditos.show', $it->credito->id) }}" class="text-slate-700 dark:text-slate-200 hover:text-blue-600 hover:underline font-bold">
                                            {{ $it->credito->full_identificador }}
                                        </a>
                                    @else
                                        <span class="text-slate-400 text-[10px]">Consolidado</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        @if($it->resultado === 'cobrado')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 dark:bg-emerald-950/70 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                                ✓ COBRADO {{ $it->codigo_motivo ? '(' . $it->codigo_motivo . ')' : '' }}
                                            </span>
                                        @elseif($it->resultado === 'doble_cobro_favor')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 dark:bg-amber-950/70 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                                💠 DOBLE COBRO → A FAVOR {{ $it->codigo_motivo ? '(' . $it->codigo_motivo . ')' : '' }}
                                            </span>
                                        @elseif($esRechazado)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-100 dark:bg-rose-950/70 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-800">
                                                ✕ RECHAZADO {{ $it->codigo_motivo ? '(' . $it->codigo_motivo . ')' : '' }}
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-sky-100 dark:bg-sky-950/70 text-sky-800 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                                ⏳ PENDIENTE
                                            </span>
                                        @endif
                                        <span class="text-[11px] text-slate-600 dark:text-slate-300">
                                            {{ \App\Models\EnvioBancarioItem::describirMotivo($it->codigo_motivo, $it->motivo_descripcion) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-black whitespace-nowrap {{ $esCobrado ? 'text-emerald-700 dark:text-emerald-400' : ($esRechazado ? 'text-rose-700 dark:text-rose-400' : 'text-slate-800 dark:text-white') }}">
                                    $ {{ number_format($montoMostrar, 2, ',', '.') }}
                                    @if((float)$it->mora_condonada > 0)
                                        <div class="text-[9px] font-normal text-emerald-600 dark:text-emerald-400">
                                            Mora bonif.: ${{ number_format((float)$it->mora_condonada, 2, ',', '.') }}
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-10 text-center text-slate-500 dark:text-slate-400 italic">
                                    No se encontraron devoluciones bancarias con los filtros seleccionados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($devoluciones->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/40">
                    {{ $devoluciones->links() }}
                </div>
            @endif
        </div>

    </div>
</x-app-layout>
