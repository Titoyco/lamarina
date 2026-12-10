<x-app-layout>
    <div class="max-w-5xl mx-auto py-2 space-y-4"
         x-data="{
             modalEdit: false,
             editId: null,
             editNombre: '',
             editCodigoAfip: '',
             abrirEditar(id, nombre, codAfip) {
                 this.editId = id;
                 this.editNombre = nombre;
                 this.editCodigoAfip = codAfip || '';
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
                        <span>Condiciones de IVA</span>
                        <span class="text-xs font-normal text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">Tabla Fiscal AFIP / ARCA</span>
                    </h1>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Alta, baja y modificación de categorías impositivas frente al IVA y sus códigos AFIP/ARCA.
                    </p>
                </div>
            </div>

            <form method="GET" action="{{ route('sistema.condiciones-iva.index') }}" class="flex items-center gap-1.5">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar condición o código AFIP..."
                       class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-3 w-56 shadow-sm">
                <button type="submit" class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-3 py-1.5 rounded-lg">Buscar</button>
                @if(request('search'))
                    <a href="{{ route('sistema.condiciones-iva.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800 dark:text-slate-400 px-2">✕</a>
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
                <h2 class="font-bold text-[10px] text-blue-200 uppercase tracking-wider">+ Nueva Condición de IVA</h2>
                <span class="bg-blue-800 text-blue-100 font-bold text-[10px] px-2 py-0.5 rounded font-mono">
                    Total: {{ $condiciones->count() }}
                </span>
            </div>

            <form action="{{ route('sistema.condiciones-iva.store') }}" method="POST" autocomplete="off"
                  class="p-3.5 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end bg-slate-50/50 dark:bg-slate-800/50">
                @csrf
                <div class="sm:col-span-7">
                    <label for="nombre_iva_nuevo" class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">Nombre *</label>
                    <input id="nombre_iva_nuevo" name="nombre" type="text" maxlength="120" required value="{{ old('nombre') }}"
                           placeholder="Ej: Responsable Inscripto, Monotributo, Exento..."
                           class="w-full text-xs font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-1.5 px-2.5">
                </div>
                <div class="sm:col-span-3">
                    <label for="cod_afip_nuevo" class="block text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">Código AFIP</label>
                    <input id="cod_afip_nuevo" name="codigo_afip" type="text" maxlength="20" value="{{ old('codigo_afip') }}"
                           placeholder="Ej: 1, 4, 5, 6"
                           class="w-full text-xs font-mono rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-1.5 px-2.5">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-black text-xs py-2 px-3 rounded-lg uppercase tracking-wider shadow-sm transition cursor-pointer">
                        + Agregar
                    </button>
                </div>
            </form>
        </div>

        <!-- Grilla -->
        <div class="bg-white dark:bg-slate-800/90 rounded-lg border border-slate-300 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900 text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300 dark:border-slate-700">
                            <th class="py-2 px-3 w-16 text-center">ID</th>
                            <th class="py-2 px-3">Condición frente al IVA</th>
                            <th class="py-2 px-3 text-center w-28">Cód. AFIP</th>
                            <th class="py-2 px-3 text-center w-28">Proveedores</th>
                            <th class="py-2 px-3 text-center w-36">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/60">
                        @forelse($condiciones as $c)
                            <tr class="hover:bg-blue-50/40 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="py-2 px-3 text-center font-mono text-slate-500">#{{ $c->id }}</td>
                                <td class="py-2 px-3 font-bold text-slate-900 dark:text-white">{{ $c->nombre }}</td>
                                <td class="py-2 px-3 text-center font-mono font-bold text-slate-700 dark:text-slate-300">
                                    {{ $c->codigo_afip ?? '—' }}
                                </td>
                                <td class="py-2 px-3 text-center font-mono text-slate-600 dark:text-slate-300">
                                    {{ $c->proveedores_count }}
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <button type="button"
                                                @click="abrirEditar({{ $c->id }}, @js($c->nombre), @js($c->codigo_afip))"
                                                class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1 px-2.5 rounded uppercase transition cursor-pointer">
                                            Editar
                                        </button>
                                        <form action="{{ route('sistema.condiciones-iva.destroy', $c->id) }}" method="POST"
                                              onsubmit="return confirm('¿Eliminar la condición de IVA {{ addslashes($c->nombre) }}?')">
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
                                <td colspan="5" class="py-8 text-center text-slate-400 italic">
                                    No hay condiciones de IVA registradas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Modal Editar -->
        <div x-show="modalEdit" style="display: none;"
             class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-2xl max-w-md w-full p-5 space-y-4"
                 @click.away="modalEdit = false">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2.5">
                    <h3 class="text-sm font-black uppercase text-slate-900 dark:text-white">Editar Condición de IVA</h3>
                    <button type="button" @click="modalEdit = false" class="text-slate-400 hover:text-slate-600 text-lg font-black">&times;</button>
                </div>

                <form :action="'{{ url('/sistema/condiciones-iva') }}/' + editId" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">Nombre *</label>
                        <input type="text" name="nombre" x-model="editNombre" maxlength="120" required
                               class="w-full text-xs font-bold rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2 px-3">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">Código AFIP</label>
                        <input type="text" name="codigo_afip" x-model="editCodigoAfip" maxlength="20"
                               class="w-full text-xs font-mono rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white py-2 px-3">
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
