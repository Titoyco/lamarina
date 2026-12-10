<x-app-layout>
    <div class="max-w-5xl mx-auto py-2 space-y-4"
         x-data="{
             modalEdit: false,
             editId: null,
             editCodigo: '',
             editDescripcion: '',
             abrirEditar(id, codigo, desc) {
                 this.editId = id;
                 this.editCodigo = codigo;
                 this.editDescripcion = desc;
                 this.modalEdit = true;
             }
         }">

        <!-- Header Compacto -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between py-2 border-b border-slate-200 dark:border-slate-700 gap-3">
            <div class="flex items-center space-x-3">
                <a href="{{ route('sistema.index') }}" class="bg-white dark:bg-slate-800 p-1.5 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition-all shadow-sm" title="Volver a Sistema">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
                <div>
                    <h1 class="text-xl font-bold text-slate-800 dark:text-white tracking-tight flex items-center space-x-2">
                        <span>Estados Bancarios</span>
                        <span class="text-xs font-normal text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">Tabla de Códigos BTF / BCH</span>
                    </h1>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Alta, baja y modificación de códigos de devolución/estado bancario utilizados en rendiciones y legajos.
                    </p>
                </div>
            </div>

            <form method="GET" action="{{ route('sistema.estados-banco.index') }}" class="flex items-center gap-1.5">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar código o descripción..."
                       class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-3 w-56 shadow-sm">
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-3 py-1.5 rounded-lg">Buscar</button>
                @if(request('search'))
                    <a href="{{ route('sistema.estados-banco.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800 dark:text-slate-400 px-2">✕</a>
                @endif
            </form>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-xs font-bold">
                ✓ {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold">
                ⚠️ {{ session('error') }}
            </div>
        @endif

        @if($errors->any())
            <div class="p-3 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Alta Rápida -->
        <div class="bg-white dark:bg-slate-800/90 rounded-lg border border-slate-300 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="bg-blue-950 dark:bg-slate-900 px-3.5 py-2 flex items-center justify-between border-b border-blue-900 dark:border-slate-700">
                <h2 class="font-bold text-[10px] text-blue-200 uppercase tracking-wider">+ Nuevo Código de Estado Bancario</h2>
                <span class="bg-blue-800 text-blue-100 font-bold text-[10px] px-2 py-0.5 rounded font-mono">
                    Total: {{ $estadosBanco->total() }}
                </span>
            </div>

            <form action="{{ route('sistema.estados-banco.store') }}" method="POST" autocomplete="off"
                  class="p-3.5 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end bg-slate-50/50 dark:bg-slate-800/50">
                @csrf
                <div class="sm:col-span-3">
                    <label for="codigo_nuevo" class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">Código *</label>
                    <input id="codigo_nuevo" name="codigo" type="text" maxlength="10" required value="{{ old('codigo') }}"
                           placeholder="Ej: ACE, R01, 099"
                           class="w-full text-xs font-mono font-bold uppercase rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-1.5 px-2.5">
                </div>
                <div class="sm:col-span-7">
                    <label for="desc_nuevo" class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">Descripción *</label>
                    <input id="desc_nuevo" name="descripcion" type="text" maxlength="191" required value="{{ old('descripcion') }}"
                           placeholder="Ej: Aceptado / Débito cobrado correctamente"
                           class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-1.5 px-2.5">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-black text-xs py-2 px-3 rounded-lg uppercase tracking-wider shadow-sm transition cursor-pointer">
                        + Agregar
                    </button>
                </div>
            </form>
        </div>

        <!-- Grilla de Estados -->
        <div class="bg-white dark:bg-slate-800/90 rounded-lg border border-slate-300 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300 dark:border-slate-700">
                            <th class="py-2 px-3 w-28">Código</th>
                            <th class="py-2 px-3">Descripción</th>
                            <th class="py-2 px-3 text-center w-36">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/60">
                        @forelse($estadosBanco as $eb)
                            <tr class="hover:bg-blue-50/40 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="py-2 px-3">
                                    <span class="font-mono font-black text-xs px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-900 border border-slate-300 dark:border-slate-600 text-slate-900 dark:text-white">
                                        {{ $eb->codigo }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 font-medium text-slate-800 dark:text-slate-200">
                                    {{ $eb->descripcion }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button type="button"
                                                @click="abrirEditar({{ $eb->id }}, @js($eb->codigo), @js($eb->descripcion))"
                                                class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1 px-2.5 rounded uppercase transition cursor-pointer">
                                            Editar
                                        </button>
                                        <form action="{{ route('sistema.estados-banco.destroy', $eb->id) }}" method="POST"
                                              onsubmit="return confirm('¿Eliminar el código bancario {{ $eb->codigo }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="bg-rose-600 hover:bg-rose-700 text-white font-bold text-[10px] py-1 px-2.5 rounded uppercase transition cursor-pointer">
                                                Eliminar
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-8 text-center text-slate-400 italic">
                                    No hay códigos de estado bancario registrados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($estadosBanco->hasPages())
                <div class="p-3 border-t border-slate-200 dark:border-slate-700">
                    {{ $estadosBanco->links() }}
                </div>
            @endif
        </div>

        <!-- Modal Editar -->
        <div x-show="modalEdit" style="display: none;"
             class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-md w-full p-5 space-y-4"
                 @click.away="modalEdit = false">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2.5">
                    <h3 class="text-sm font-black uppercase text-slate-900 dark:text-white">Editar Estado Bancario</h3>
                    <button type="button" @click="modalEdit = false" class="text-slate-400 hover:text-slate-600 text-lg font-black">&times;</button>
                </div>

                <form :action="'{{ url('/sistema/estados-banco') }}/' + editId" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">Código *</label>
                        <input type="text" name="codigo" x-model="editCodigo" maxlength="10" required
                               class="w-full text-xs font-mono font-bold uppercase rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2 px-3">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">Descripción *</label>
                        <input type="text" name="descripcion" x-model="editDescripcion" maxlength="191" required
                               class="w-full text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2 px-3">
                    </div>
                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-700">
                        <button type="button" @click="modalEdit = false" class="px-3 py-1.5 text-xs font-bold text-slate-500 hover:text-slate-800 dark:text-slate-300">Cancelar</button>
                        <button type="submit" class="px-4 py-1.5 text-xs font-black uppercase text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg shadow-sm cursor-pointer">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
