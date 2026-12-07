<x-app-layout>
    <div class="max-w-7xl mx-auto py-4 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-700 pb-3">
            <div>
                <h1 class="text-xl font-black text-slate-900 dark:text-white uppercase tracking-tight">
                    🏦 Envíos y Devoluciones Bancarias (BTF / Banco del Chubut)
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Histórico mes a mes de débitos enviados y devoluciones. <strong>BTF</strong> agrupa todos los créditos del cliente en 1 envío; <strong>Chubut</strong> envía cada crédito por separado.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('bancos.envios.index', ['banco' => 'all']) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $bancoFiltro === 'all' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-300 text-slate-700' }}">Todos</a>
                <a href="{{ route('bancos.envios.index', ['banco' => 'BTF']) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $bancoFiltro === 'BTF' ? 'bg-indigo-600 text-white' : 'bg-white border border-slate-300 text-slate-700' }}">BTF (Ushuaia)</a>
                <a href="{{ route('bancos.envios.index', ['banco' => 'BCH']) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold {{ $bancoFiltro === 'BCH' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-300 text-slate-700' }}">Banco Chubut</a>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 border-l-4 border-emerald-500 rounded text-xs font-bold text-emerald-900">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="p-3 bg-rose-50 border-l-4 border-rose-500 rounded text-xs font-bold text-rose-800">{{ session('error') }}</div>
        @endif

        <!-- Generar Nuevo Envío Mensual -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm">
            <h2 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200 mb-3">➕ Generar Envío Bancario del Mes</h2>
            <form action="{{ route('bancos.envios.generar') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                @csrf
                <div class="sm:col-span-3">
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Banco / Modalidad</label>
                    <select name="banco" required class="w-full text-xs font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                        <option value="BTF">BTF — Ushuaia (1 envío agrupado por cliente · Lote #{{ $presActivaTdf?->numero ?? '-' }})</option>
                        <option value="BCH">Banco del Chubut (1 envío por cada crédito · Lote #{{ $presActivaChubut?->numero ?? '-' }})</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Período (Año-Mes)</label>
                    <input type="month" name="periodo" value="{{ date('Y-m') }}" required
                           class="w-full text-xs font-mono font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>
                <div class="sm:col-span-4">
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Observaciones (opcional)</label>
                    <input type="text" name="observaciones" placeholder="Ej: Envío débito automático mensual..."
                           class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>
                <div class="sm:col-span-3">
                    <button type="submit"
                            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs py-2 px-4 rounded-lg uppercase shadow-sm cursor-pointer">
                        🚀 Generar Envío
                    </button>
                </div>
            </form>
        </div>

        <!-- Listado Histórico de Envíos -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-[10px] uppercase font-black text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-2.5 px-3">Período / Lote</th>
                            <th class="py-2.5 px-3">Banco / Modalidad</th>
                            <th class="py-2.5 px-3 text-center">Fecha Envío</th>
                            <th class="py-2.5 px-3 text-center">Registros</th>
                            <th class="py-2.5 px-3 text-right">Enviado</th>
                            <th class="py-2.5 px-3 text-right">Cobrado</th>
                            <th class="py-2.5 px-3 text-right">Rechazado</th>
                            <th class="py-2.5 px-3 text-center">Estado</th>
                            <th class="py-2.5 px-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @forelse($envios as $e)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40">
                                <td class="py-2.5 px-3 font-mono font-black text-slate-900 dark:text-white">
                                    {{ $e->periodo }}
                                    @if($e->lote_numero)
                                        <span class="text-[10px] text-indigo-600 font-bold ml-1">Lote #{{ $e->lote_numero }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    <span class="font-bold text-slate-800 dark:text-slate-100">{{ $e->banco }}</span>
                                    <span class="text-[10px] text-slate-500 block">{{ $e->modalidad === 'agrupado_cliente' ? 'Agrupado por cliente' : 'Individual por crédito' }}</span>
                                </td>
                                <td class="py-2.5 px-3 text-center font-mono text-slate-600">{{ $e->fecha_envio?->format('d/m/Y') ?? '-' }}</td>
                                <td class="py-2.5 px-3 text-center font-mono font-bold">{{ $e->cantidad_registros }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold">$ {{ number_format((float) $e->importe_enviado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-700">$ {{ number_format((float) $e->importe_cobrado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-rose-700">$ {{ number_format((float) $e->importe_rechazado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase {{ $e->estado === 'procesado' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $e->estado }}
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap">
                                    <a href="{{ route('bancos.envios.show', $e->id) }}"
                                       class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[10px] uppercase">
                                        👁️ Detalle / Imputar
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-10 text-center text-slate-400">Todavía no hay envíos bancarios registrados.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $envios->links() }}</div>
        </div>
    </div>
</x-app-layout>
