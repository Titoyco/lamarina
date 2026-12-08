<x-app-layout>
    <div class="max-w-7xl mx-auto py-4 space-y-4"
         x-data="{
            banco: '{{ old('banco', $bancoFiltro === 'BCH' ? 'BCH' : 'BTF') }}',
            fechaPres: '{{ old('fecha_presentacion', date('Y-m-d')) }}',
            topeBtf: '{{ old('tope_envio', '') }}',
            topeBch: '{{ old('tope_envio', '160000000') }}',
            maxCuotaBch: '{{ old('importe_max_cuota', '500000') }}'
         }">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-700 pb-3">
            <div>
                <h1 class="text-xl font-black text-slate-900 dark:text-white uppercase tracking-tight">
                    🏦 Envíos y Devoluciones Bancarias (BTF / Banco del Chubut)
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">
                    Flujo seguro en 3 pasos: <strong>1) Borrador</strong> (no modifica cuotas) → <strong>2) Confirmar Envío</strong> (marca cuotas «Enviado al cobro» y bloquea duplicados) → <strong>3) Importar Devolución</strong> (bonifica mora post-corte automáticamente).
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
        @if($errors->any())
            <div class="p-3 bg-rose-50 border-l-4 border-rose-500 rounded text-xs font-bold text-rose-800">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($pendienteBtf || $pendienteBch)
            <div class="p-3 bg-amber-50 border border-amber-300 rounded-xl text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <strong>⏳ Envíos confirmados pendientes de devolución:</strong>
                    @if($pendienteBtf)
                        <a href="{{ route('bancos.envios.show', $pendienteBtf->id) }}" class="underline font-black text-indigo-800 ml-2">
                            BTF {{ $pendienteBtf->periodo }} (Lote #{{ $pendienteBtf->lote_numero }}) →
                        </a>
                    @endif
                    @if($pendienteBch)
                        <a href="{{ route('bancos.envios.show', $pendienteBch->id) }}" class="underline font-black text-emerald-800 ml-2">
                            BCH {{ $pendienteBch->periodo }} (Lote #{{ $pendienteBch->lote_numero }}) →
                        </a>
                    @endif
                    <span class="block text-[11px] text-amber-800 mt-0.5">
                        Puede generar borradores de prueba sin riesgo, pero el sistema bloqueará confirmar un nuevo envío del mismo banco hasta conciliar el anterior.
                    </span>
                </div>
            </div>
        @endif

        <!-- Generar Nuevo Borrador de Envío Mensual -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h2 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200">
                    📝 Generar Borrador de Presentación Bancaria
                </h2>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-600"
                      x-text="banco === 'BTF' ? 'BTF: Suma todo por cliente (1 registro/cliente · Archivo .prn 132 chars)' : 'BCH: Priorización 10 niveles por crédito/cuota · 3 vencimientos · Archivo .txt 250 chars'">
                </span>
            </div>

            <form action="{{ route('bancos.envios.generar') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    <div class="sm:col-span-4">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Banco / Modalidad *</label>
                        <select name="banco" x-model="banco" required
                                class="w-full text-xs font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                            <option value="BTF">BTF — Ushuaia (Consolidado cliente · Lote #{{ $presActivaTdf?->numero ?? '-' }})</option>
                            <option value="BCH">Banco del Chubut (Priorizado por crédito · Lote #{{ $presActivaChubut?->numero ?? '-' }})</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Período (Año-Mes) *</label>
                        <input type="month" name="periodo" value="{{ old('periodo', date('Y-m')) }}" required
                               class="w-full text-xs font-mono font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Fecha de Presentación *</label>
                        <input type="date" name="fecha_presentacion" x-model="fechaPres" required
                               class="w-full text-xs font-mono font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1"
                               x-text="banco === 'BTF' ? 'Tope Total de Envío $ (opcional)' : 'Tope Total de Envío $ (priorizado)'"></label>
                        <input type="number" step="0.01" min="0" name="tope_envio"
                               :value="banco === 'BTF' ? topeBtf : topeBch"
                               :placeholder="banco === 'BTF' ? 'Sin tope (envía todos)' : '160000000'"
                               class="w-full text-xs font-mono font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                </div>

                <!-- Campos exclusivos de Banco del Chubut (3 fechas de vencimiento + tope por cuota) -->
                <div x-show="banco === 'BCH'" x-cloak
                     class="grid grid-cols-1 sm:grid-cols-12 gap-3 p-3 rounded-lg bg-emerald-50/60 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800">
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-black uppercase text-emerald-800 dark:text-emerald-300 mb-1">1° Vencimiento (Débito) *</label>
                        <input type="date" name="fecha_vto_1" value="{{ old('fecha_vto_1', date('Y-m-d', strtotime('+1 day'))) }}"
                               :required="banco === 'BCH'" :disabled="banco !== 'BCH'"
                               class="w-full text-xs font-mono font-bold rounded-lg border-emerald-300 dark:border-emerald-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-emerald-800 dark:text-emerald-300 mb-1">2° Vencimiento (Opcional)</label>
                        <input type="date" name="fecha_vto_2" value="{{ old('fecha_vto_2', date('Y-m-d', strtotime('+5 days'))) }}"
                               :disabled="banco !== 'BCH'"
                               class="w-full text-xs font-mono font-bold rounded-lg border-emerald-300 dark:border-emerald-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-emerald-800 dark:text-emerald-300 mb-1">3° Vencimiento (Opcional)</label>
                        <input type="date" name="fecha_vto_3" value="{{ old('fecha_vto_3', date('Y-m-d', strtotime('+10 days'))) }}"
                               :disabled="banco !== 'BCH'"
                               class="w-full text-xs font-mono font-bold rounded-lg border-emerald-300 dark:border-emerald-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-bold uppercase text-emerald-800 dark:text-emerald-300 mb-1">Tope Individual por Cuota ($)</label>
                        <input type="number" step="0.01" min="1" name="importe_max_cuota" x-model="maxCuotaBch"
                               :disabled="banco !== 'BCH'"
                               class="w-full text-xs font-mono font-bold rounded-lg border-emerald-300 dark:border-emerald-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    <div class="sm:col-span-9">
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Observaciones (opcional)</label>
                        <input type="text" name="observaciones" value="{{ old('observaciones') }}"
                               placeholder="Ej: Presentación débito automático mensual..."
                               class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                    </div>
                    <div class="sm:col-span-3">
                        <button type="submit"
                                class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs py-2.5 px-4 rounded-lg uppercase shadow-sm cursor-pointer">
                            📝 Generar Borrador
                        </button>
                    </div>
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
                            <th class="py-2.5 px-3 text-center">Presentación</th>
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
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 {{ $e->esBorrador() ? 'bg-amber-50/40 dark:bg-amber-950/10' : '' }}">
                                <td class="py-2.5 px-3 font-mono font-black text-slate-900 dark:text-white">
                                    {{ $e->periodo }}
                                    @if($e->lote_numero)
                                        <span class="text-[10px] text-indigo-600 font-bold ml-1">Lote #{{ $e->lote_numero }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-black {{ $e->banco === 'BTF' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $e->banco }}</span>
                                    <span class="text-[10px] text-slate-500 block mt-0.5">
                                        {{ $e->modalidad === 'agrupado_cliente' ? 'Agrupado por cliente' : 'Priorizado por crédito' }}
                                        @if($e->tope_envio) · Tope ${{ number_format((float) $e->tope_envio, 0, ',', '.') }} @endif
                                    </span>
                                </td>
                                <td class="py-2.5 px-3 text-center font-mono text-slate-600">
                                    {{ ($e->fecha_presentacion ?? $e->fecha_envio)?->format('d/m/Y') ?? '-' }}
                                    @if($e->fecha_vto_1)
                                        <span class="block text-[9px] text-emerald-700">Vtos: {{ $e->fecha_vto_1->format('d/m') }}{{ $e->fecha_vto_2 ? ' · ' . $e->fecha_vto_2->format('d/m') : '' }}{{ $e->fecha_vto_3 ? ' · ' . $e->fecha_vto_3->format('d/m') : '' }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-center font-mono font-bold">
                                    {{ $e->cantidad_registros }}
                                    @if(($e->pendientes_count ?? 0) > 0 && !$e->esBorrador())
                                        <span class="block text-[9px] text-amber-700">{{ $e->pendientes_count }} pend.</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold">$ {{ number_format((float) $e->importe_enviado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-700">$ {{ number_format((float) $e->importe_cobrado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-right font-mono font-bold text-rose-700">$ {{ number_format((float) $e->importe_rechazado, 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 text-center">
                                    @if($e->esBorrador())
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-amber-100 text-amber-900 border border-amber-300">📝 Borrador</span>
                                    @elseif($e->estado === 'enviado')
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-sky-100 text-sky-900 border border-sky-300">📤 Enviado</span>
                                    @elseif($e->estado === 'parcial')
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-violet-100 text-violet-900 border border-violet-300">⏳ Parcial</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-300">✅ Conciliado</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 text-right whitespace-nowrap space-x-1">
                                    <a href="{{ route('bancos.envios.show', $e->id) }}"
                                       class="inline-block px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[10px] uppercase">
                                        {{ $e->esBorrador() ? '🔍 Revisar / Confirmar' : '👁️ Detalle / Imputar' }}
                                    </a>
                                    @if($e->esBorrador() || $e->cantidad_registros === 0)
                                        <form action="{{ route('bancos.envios.destroy', $e->id) }}" method="POST" class="inline"
                                              onsubmit="return confirm('¿Eliminar este borrador/envío vacío? No afecta ninguna cuota.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2 py-1 rounded bg-rose-100 hover:bg-rose-600 hover:text-white text-rose-800 font-bold text-[10px] uppercase cursor-pointer" title="Eliminar borrador">
                                                🗑️
                                            </button>
                                        </form>
                                    @endif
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
