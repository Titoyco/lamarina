<x-app-layout>
    <div class="max-w-7xl mx-auto py-3 space-y-4" x-data="comentariosClientesApp()">

        {{-- Cabecera --}}
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div>
                <h1 class="text-xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                    <span>💬 Comentarios y Novedades de Clientes</span>
                    <span class="text-xs font-mono font-bold px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-800">
                        {{ number_format($comentarios->total(), 0, ',', '.') }}
                    </span>
                </h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Consulta, alta, edición y baja centralizada de comentarios registrados en los legajos y estados de cuenta de clientes.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        @click="abrirModalNuevo()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-black text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition cursor-pointer">
                    <span>+ Nuevo Comentario</span>
                </button>
                <a href="{{ route('sistema.informe-clientes.index') }}"
                   class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-300 dark:border-emerald-700 rounded-xl transition">
                    <span>📊 Informe Excel Clientes</span>
                </a>
                <a href="{{ route('sistema.index') }}"
                   class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 rounded-xl shadow-2xs transition">
                    &larr; Sistema
                </a>
            </div>
        </div>

        {{-- Mensajes Flash --}}
        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-300 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200 text-xs font-bold">
                ✓ {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold">
                ⚠ {{ session('error') }}
            </div>
        @endif
        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($clienteFiltrado)
            <div class="p-3 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800 flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 text-blue-900 dark:text-blue-200 font-bold">
                    <span>Filtrando por cliente:</span>
                    <span class="uppercase font-black">{{ $clienteFiltrado->nombre }}</span>
                    <span class="font-mono text-[11px] bg-white dark:bg-slate-900 px-2 py-0.5 rounded border border-blue-200 dark:border-blue-700">DNI {{ $clienteFiltrado->dni }}</span>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('clientes.estado-cuenta', $clienteFiltrado->id) }}"
                       class="px-2.5 py-1 rounded-lg bg-blue-600 text-white font-bold text-[11px] hover:bg-blue-700 transition">
                        💳 Ir al Estado de Cuenta
                    </a>
                    <a href="{{ route('sistema.comentarios-clientes.index') }}"
                       class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 font-bold text-[11px] hover:bg-slate-50 transition">
                        ✕ Quitar filtro
                    </a>
                </div>
            </div>
        @endif

        {{-- Filtros --}}
        <form method="GET" action="{{ route('sistema.comentarios-clientes.index') }}"
              class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 p-4 shadow-2xs">
            @if($idCliente)
                <input type="hidden" name="id_cliente" value="{{ $idCliente }}">
            @endif
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                <div class="lg:col-span-4">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Buscar (Cliente, DNI, Comentario o Usuario)</label>
                    <input type="text" name="search" value="{{ $search }}"
                           placeholder="Ej: 26848815, Riquelme, promesa de pago..."
                           class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Jurisdicción</label>
                    <select name="jurisdiccion"
                            class="w-full text-xs py-2 px-2.5 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white font-bold">
                        <option value="todos" {{ $jurisdiccion === 'todos' ? 'selected' : '' }}>Todas (TDF + Chubut)</option>
                        <option value="chubut" {{ $jurisdiccion === 'chubut' ? 'selected' : '' }}>Chubut (TW / IN)</option>
                        <option value="tdf" {{ $jurisdiccion === 'tdf' ? 'selected' : '' }}>Tierra del Fuego (US / UA)</option>
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-black uppercase text-slate-500 dark:text-slate-400 mb-1">Sucursal</label>
                    <select name="id_sucursal"
                            class="w-full text-xs py-2 px-2.5 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                        <option value="">Todas</option>
                        @foreach($sucursales as $suc)
                            <option value="{{ $suc->id }}" {{ (int)$idSucursal === (int)$suc->id ? 'selected' : '' }}>
                                {{ $suc->codigo_sucursal }} — {{ $suc->nombre }}
                            </option>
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
                    @if($search !== '' || $jurisdiccion !== 'todos' || $idSucursal || $idCliente || $desde !== '' || $hasta !== '')
                        <a href="{{ route('sistema.comentarios-clientes.index') }}"
                           title="Limpiar filtros"
                           class="py-2 px-2.5 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 rounded-xl transition">
                            ✕
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Tabla de Comentarios --}}
        <div class="bg-white dark:bg-slate-800/90 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-2xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-900/80 border-b border-slate-200 dark:border-slate-700 text-[10px] font-black uppercase text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="py-2.5 px-3 whitespace-nowrap">Fecha</th>
                            <th class="py-2.5 px-3">Cliente</th>
                            <th class="py-2.5 px-3">Comentario / Novedad</th>
                            <th class="py-2.5 px-3 whitespace-nowrap">Usuario</th>
                            <th class="py-2.5 px-3 text-right whitespace-nowrap">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60">
                        @forelse($comentarios as $com)
                            <tr class="hover:bg-slate-50/90 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="py-2.5 px-3 font-mono text-[11px] text-slate-600 dark:text-slate-300 whitespace-nowrap align-top">
                                    <div class="font-bold">{{ $com->created_at ? $com->created_at->format('d/m/Y') : '-' }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $com->created_at ? $com->created_at->format('H:i') . ' hs' : '' }}</div>
                                </td>
                                <td class="py-2.5 px-3 align-top min-w-[210px]">
                                    @if($com->cliente)
                                        <a href="{{ route('clientes.estado-cuenta', $com->cliente->id) }}"
                                           class="font-black text-blue-700 dark:text-blue-400 hover:underline uppercase block leading-tight">
                                            {{ $com->cliente->nombre }}
                                        </a>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[10px] text-slate-500 dark:text-slate-400 font-mono">
                                            <span>DNI: {{ $com->cliente->dni }}</span>
                                            @if($com->cliente->sucursal)
                                                <span class="px-1.5 py-0.2 rounded bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 font-sans font-bold">
                                                    {{ $com->cliente->sucursal->codigo_sucursal }}
                                                </span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic">Cliente #{{ $com->id_cliente }}</span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 align-top text-slate-800 dark:text-slate-100 leading-relaxed max-w-xl">
                                    <div class="whitespace-pre-line break-words">{{ $com->mensaje }}</div>
                                    @if($com->origen_accion)
                                        <span class="inline-block mt-1 text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-300">
                                            {{ $com->origen_accion }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2.5 px-3 align-top whitespace-nowrap text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                    {{ $com->usuario_nombre ?: ($com->user?->name ?? 'Sistema') }}
                                </td>
                                <td class="py-2.5 px-3 align-top text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                                @click="abrirModalEditar({
                                                    id: {{ $com->id }},
                                                    cliente: {{ Js::from($com->cliente?->nombre ?? ('Cliente #' . $com->id_cliente)) }},
                                                    mensaje: {{ Js::from($com->mensaje) }},
                                                    fecha: {{ Js::from($com->created_at ? $com->created_at->format('Y-m-d') : date('Y-m-d')) }},
                                                    updateUrl: {{ Js::from(route('sistema.comentarios-clientes.update', $com->id)) }}
                                                })"
                                                class="px-2 py-1 text-[11px] font-bold text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/60 hover:bg-blue-100 border border-blue-200 dark:border-blue-800 rounded-lg transition cursor-pointer">
                                            ✏️ Editar
                                        </button>
                                        <form method="POST" action="{{ route('sistema.comentarios-clientes.destroy', $com->id) }}"
                                              onsubmit="return confirm('¿Eliminar este comentario del legajo del cliente?');"
                                              class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="px-2 py-1 text-[11px] font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 border border-rose-200 dark:border-rose-800 rounded-lg transition cursor-pointer">
                                                🗑️
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-slate-500 dark:text-slate-400 italic">
                                    No se encontraron comentarios con los filtros aplicados.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($comentarios->hasPages())
                <div class="px-4 py-3 border-t border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-900/40">
                    {{ $comentarios->links() }}
                </div>
            @endif
        </div>

        {{-- MODAL ALTA DE COMENTARIO --}}
        <div x-show="modalNuevo" x-cloak
             class="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4"
             @keydown.window.escape="modalNuevo = false">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden"
                 @click.away="modalNuevo = false">
                <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                    <h3 class="text-sm font-black text-slate-900 dark:text-white uppercase">💬 Nuevo Comentario de Cliente</h3>
                    <button type="button" @click="modalNuevo = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">✕</button>
                </div>

                <form method="POST" action="{{ route('sistema.comentarios-clientes.store') }}" class="p-5 space-y-4">
                    @csrf
                    <input type="hidden" name="id_cliente" :value="nuevoClienteId">

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Cliente <span class="text-rose-500">*</span>
                        </label>
                        <template x-if="nuevoClienteNombre">
                            <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800">
                                <div class="text-xs font-black text-blue-900 dark:text-blue-200">
                                    <span x-text="nuevoClienteNombre"></span>
                                    <span class="font-mono font-bold text-[11px] opacity-80 ml-1" x-text="'(DNI ' + nuevoClienteDni + ')'"></span>
                                </div>
                                <button type="button" @click="limpiarClienteNuevo()" class="text-xs font-bold text-rose-600 hover:underline cursor-pointer">Cambiar</button>
                            </div>
                        </template>
                        <template x-if="!nuevoClienteNombre">
                            <div class="relative">
                                <input type="text"
                                       x-model="busquedaCli"
                                       @input.debounce.250ms="buscarClientes()"
                                       placeholder="Buscar cliente por DNI, apellido o cuenta..."
                                       autocomplete="off"
                                       class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                                <div x-show="resultadosCli.length > 0"
                                     class="mt-1 max-h-48 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-950 shadow-lg divide-y divide-slate-100 dark:divide-slate-800">
                                    <template x-for="cl in resultadosCli" :key="cl.id">
                                        <button type="button"
                                                @click="elegirCliente(cl)"
                                                class="w-full text-left px-3 py-2 text-xs hover:bg-blue-50 dark:hover:bg-blue-950/60 flex items-center justify-between gap-2 cursor-pointer">
                                            <span class="font-bold text-slate-800 dark:text-white uppercase truncate" x-text="cl.nombre"></span>
                                            <span class="font-mono text-[10px] text-slate-500 shrink-0" x-text="'DNI ' + cl.dni + ' • ' + (cl.sucursal || '')"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">Fecha</label>
                        <input type="date" name="fecha" x-model="nuevaFecha"
                               class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white font-mono">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Comentario <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="mensaje" rows="4" required x-model="nuevoMensaje"
                                  placeholder="Escriba la observación, acuerdo de pago o novedad..."
                                  class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <button type="button" @click="modalNuevo = false"
                                class="px-4 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-xl cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="!nuevoClienteId || !nuevoMensaje.trim()"
                                class="px-4 py-2 text-xs font-black text-white bg-blue-600 hover:bg-blue-700 disabled:opacity-50 rounded-xl shadow-sm cursor-pointer">
                            ✓ Guardar Comentario
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- MODAL EDICIÓN DE COMENTARIO --}}
        <div x-show="modalEditar" x-cloak
             class="fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4"
             @keydown.window.escape="modalEditar = false">
            <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden"
                 @click.away="modalEditar = false">
                <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-800 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                    <h3 class="text-sm font-black text-slate-900 dark:text-white uppercase">✏️ Editar Comentario</h3>
                    <button type="button" @click="modalEditar = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">✕</button>
                </div>

                <form method="POST" :action="editForm.updateUrl" class="p-5 space-y-4">
                    @csrf
                    @method('PUT')
                    <div class="text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-slate-800 px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700">
                        Cliente: <span class="font-black text-slate-900 dark:text-white uppercase" x-text="editForm.cliente"></span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">Fecha</label>
                        <input type="date" name="fecha" x-model="editForm.fecha"
                               class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white font-mono">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Comentario <span class="text-rose-500">*</span>
                        </label>
                        <textarea name="mensaje" rows="4" required x-model="editForm.mensaje"
                                  class="w-full text-xs py-2 px-3 rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <button type="button" @click="modalEditar = false"
                                class="px-4 py-2 text-xs font-bold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 rounded-xl cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="px-4 py-2 text-xs font-black text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm cursor-pointer">
                            ✓ Guardar Cambios
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    <script>
        function comentariosClientesApp() {
            const clientePre = @json($clienteFiltrado ? ['id' => $clienteFiltrado->id, 'nombre' => $clienteFiltrado->nombre, 'dni' => $clienteFiltrado->dni] : null);
            return {
                modalNuevo: false,
                nuevoClienteId: clientePre ? String(clientePre.id) : '',
                nuevoClienteNombre: clientePre ? clientePre.nombre : '',
                nuevoClienteDni: clientePre ? clientePre.dni : '',
                nuevaFecha: @json(date('Y-m-d')),
                nuevoMensaje: '',
                busquedaCli: '',
                resultadosCli: [],

                modalEditar: false,
                editForm: { id: null, cliente: '', mensaje: '', fecha: '', updateUrl: '' },

                abrirModalNuevo() {
                    this.nuevoMensaje = '';
                    this.nuevaFecha = @json(date('Y-m-d'));
                    this.resultadosCli = [];
                    this.busquedaCli = '';
                    this.modalNuevo = true;
                },
                limpiarClienteNuevo() {
                    this.nuevoClienteId = '';
                    this.nuevoClienteNombre = '';
                    this.nuevoClienteDni = '';
                    this.busquedaCli = '';
                    this.resultadosCli = [];
                },
                async buscarClientes() {
                    const q = (this.busquedaCli || '').trim();
                    if (q.length < 2) {
                        this.resultadosCli = [];
                        return;
                    }
                    try {
                        const res = await fetch('{{ route('clientes.buscar') }}?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.ok) {
                            this.resultadosCli = await res.json();
                        }
                    } catch (e) {}
                },
                elegirCliente(cl) {
                    this.nuevoClienteId = String(cl.id);
                    this.nuevoClienteNombre = cl.nombre;
                    this.nuevoClienteDni = cl.dni;
                    this.resultadosCli = [];
                    this.busquedaCli = '';
                },
                abrirModalEditar(data) {
                    this.editForm = Object.assign({}, data);
                    this.modalEditar = true;
                }
            };
        }
    </script>
</x-app-layout>
