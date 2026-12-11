<x-app-layout>
    <div class="max-w-5xl mx-auto py-3 space-y-5" x-data="{ jurisdiccion: 'todos', filtro: 'todos' }">

        {{-- Cabecera --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div>
                <h1 class="text-xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                    <span>📊 Informe de Clientes para Excel</span>
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Genera una planilla consolidada con <strong>una sola fila por cliente</strong>, encabezados cortos (≤ 10 caracteres) y todos los comentarios unificados en una única celda.
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('clientes.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800 rounded-xl transition">
                    👥 Ir a Clientes
                </a>
                <a href="{{ route('sistema.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-xl shadow-2xs transition">
                    &larr; Sistema
                </a>
            </div>
        </div>

        {{-- Formulario de Configuración y Descarga --}}
        <form method="GET" action="{{ route('sistema.informe-clientes.exportar') }}"
              class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 p-5 shadow-sm space-y-5">

            {{-- 1. Selección de Jurisdicción --}}
            <div>
                <label class="block text-xs font-black uppercase tracking-wider text-slate-700 dark:text-slate-200 mb-2.5">
                    1. Seleccione la Jurisdicción / Provincia a Exportar
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <label class="relative flex flex-col p-3.5 rounded-xl border-2 cursor-pointer transition"
                           :class="jurisdiccion === 'todos' ? 'border-blue-600 bg-blue-50/70 dark:bg-blue-950/40' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'">
                        <input type="radio" name="jurisdiccion" value="todos" x-model="jurisdiccion" class="sr-only">
                        <span class="text-xs font-black uppercase text-slate-900 dark:text-white">🌎 Todos</span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Chubut + Tierra del Fuego</span>
                        <span class="mt-2 font-mono text-lg font-black text-blue-700 dark:text-blue-300">
                            {{ number_format((int)($conteos->todos ?? 0), 0, ',', '.') }} clientes
                        </span>
                    </label>

                    <label class="relative flex flex-col p-3.5 rounded-xl border-2 cursor-pointer transition"
                           :class="jurisdiccion === 'chubut' ? 'border-indigo-600 bg-indigo-50/70 dark:bg-indigo-950/40' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'">
                        <input type="radio" name="jurisdiccion" value="chubut" x-model="jurisdiccion" class="sr-only">
                        <span class="text-xs font-black uppercase text-slate-900 dark:text-white">🏔️ Solo Chubut</span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Trelew (TW) + Interior (IN)</span>
                        <span class="mt-2 font-mono text-lg font-black text-indigo-700 dark:text-indigo-300">
                            {{ number_format((int)($conteos->chubut ?? 0), 0, ',', '.') }} clientes
                        </span>
                    </label>

                    <label class="relative flex flex-col p-3.5 rounded-xl border-2 cursor-pointer transition"
                           :class="jurisdiccion === 'tdf' ? 'border-sky-600 bg-sky-50/70 dark:bg-sky-950/40' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'">
                        <input type="radio" name="jurisdiccion" value="tdf" x-model="jurisdiccion" class="sr-only">
                        <span class="text-xs font-black uppercase text-slate-900 dark:text-white">❄️ Solo Tierra del Fuego (TDF)</span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">San Martín (US) + Antártida (UA)</span>
                        <span class="mt-2 font-mono text-lg font-black text-sky-700 dark:text-sky-300">
                            {{ number_format((int)($conteos->tdf ?? 0), 0, ',', '.') }} clientes
                        </span>
                    </label>
                </div>
            </div>

            {{-- 2. Filtro Adicional Opcional --}}
            <div>
                <label class="block text-xs font-black uppercase tracking-wider text-slate-700 dark:text-slate-200 mb-2">
                    2. Filtro de Clientes (Opcional)
                </label>
                <div class="flex flex-wrap gap-2">
                    <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-bold cursor-pointer transition"
                           :class="filtro === 'todos' ? 'bg-slate-900 text-white border-slate-900 dark:bg-blue-600 dark:border-blue-600' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-600'">
                        <input type="radio" name="filtro" value="todos" x-model="filtro" class="sr-only">
                        <span>Todos los clientes de la jurisdicción</span>
                    </label>
                    <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-bold cursor-pointer transition"
                           :class="filtro === 'con_deuda' ? 'bg-slate-900 text-white border-slate-900 dark:bg-blue-600 dark:border-blue-600' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-600'">
                        <input type="radio" name="filtro" value="con_deuda" x-model="filtro" class="sr-only">
                        <span>Solo con Saldo a Pagar (&gt; $0)</span>
                    </label>
                    <label class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border text-xs font-bold cursor-pointer transition"
                           :class="filtro === 'debito' ? 'bg-slate-900 text-white border-slate-900 dark:bg-blue-600 dark:border-blue-600' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-600'">
                        <input type="radio" name="filtro" value="debito" x-model="filtro" class="sr-only">
                        <span>Solo Débito en Cuenta (CBU)</span>
                    </label>
                </div>
            </div>

            {{-- Botones de Descarga --}}
            <div class="flex flex-wrap items-center gap-3 pt-3 border-t border-slate-200 dark:border-slate-700">
                <button type="submit" name="formato" value="xlsx"
                        class="inline-flex items-center gap-2 px-5 py-2.5 text-xs font-black uppercase text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow-md transition cursor-pointer">
                    <span>📥 Descargar Informe Excel (.xlsx)</span>
                </button>
                <button type="submit" name="formato" value="csv"
                        class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold text-slate-700 dark:text-slate-200 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 border border-slate-300 dark:border-slate-600 rounded-xl transition cursor-pointer">
                    <span>📄 Descargar CSV (.csv)</span>
                </button>
                <span class="text-[11px] text-slate-500 dark:text-slate-400">
                    El formato <strong>.xlsx</strong> conserva DNI y CBU de 22 dígitos como texto exacto (sin notación científica) y mantiene los comentarios en 1 sola celda.
                </span>
            </div>
        </form>

        {{-- Detalle de las 17 Columnas del Informe --}}
        <div class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xs overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-900/70 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                <h2 class="text-xs font-black uppercase tracking-wider text-slate-800 dark:text-slate-100">
                    Estructura de Columnas Incluidas (17 campos — Todos ≤ 10 caracteres)
                </h2>
                <span class="text-[10px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-100 dark:bg-emerald-950/60 px-2 py-0.5 rounded-full">
                    1 fila por cliente
                </span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/70 dark:bg-slate-900/40 border-b border-slate-200 dark:border-slate-700 text-[10px] font-black uppercase text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-2 px-3 w-10">#</th>
                            <th class="py-2 px-3">Nombre de Columna (Excel)</th>
                            <th class="py-2 px-3 text-center">Largo</th>
                            <th class="py-2 px-3">Contenido</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @foreach($columnas as $i => $col)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-slate-700/30">
                                <td class="py-1.5 px-3 font-mono text-slate-400">{{ $i + 1 }}</td>
                                <td class="py-1.5 px-3 font-mono font-black text-blue-700 dark:text-blue-300">{{ $col['key'] }}</td>
                                <td class="py-1.5 px-3 text-center font-mono text-[10px] text-emerald-700 dark:text-emerald-400 font-bold">{{ strlen($col['key']) }}</td>
                                <td class="py-1.5 px-3 text-slate-700 dark:text-slate-300">{{ $col['desc'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</x-app-layout>
