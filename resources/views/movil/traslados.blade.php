<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0f172a">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('img/favicon.ico') }}">
    <title>Escáner Móvil de Traslados — La Marina</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="{{ asset('js/html5-qrcode.min.js') }}"></script>
    <style>
        html, body { overscroll-behavior-y: contain; }
        #cameraViewport {
            height: 185px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        #cameraReader {
            width: 100% !important;
            border: none !important;
        }
        #cameraReader video {
            width: 100% !important;
            display: block;
            object-fit: cover;
        }
        #cameraReader__dashboard, #cameraReader__header_message { display: none !important; }
    </style>
</head>
<body class="bg-slate-950 text-slate-100 font-sans antialiased min-h-screen pb-24">

<div class="max-w-lg mx-auto" x-data="movilTrasladoApp()" x-init="init()">

    <!-- Header Fijo Móvil -->
    <header class="sticky top-0 z-40 bg-slate-900/95 backdrop-blur border-b border-slate-800 px-3 py-2.5 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-8 h-8 rounded-xl bg-blue-600 text-white flex items-center justify-center text-base font-black shrink-0 shadow">📱</span>
            <div class="min-w-0">
                <h1 class="text-sm font-black uppercase tracking-tight text-white truncate leading-tight">Escáner Traslados</h1>
                <p class="text-[10px] text-slate-400 truncate">{{ auth()->user()?->name ?? 'Operador' }} • Hoy: <strong class="text-emerald-400" x-text="totalUnidadesHoy() + ' unid.'"></strong></p>
            </div>
        </div>
        <a href="{{ route('productos.traslado') }}"
           class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] font-bold text-slate-200 whitespace-nowrap shrink-0">
            ← Sistema
        </a>
    </header>

    <main class="p-3 space-y-3">

        <!-- Toast Flotante -->
        <div x-show="toast.msg" x-transition x-cloak
             class="fixed top-14 left-1/2 -translate-x-1/2 z-50 w-[92%] max-w-md px-3.5 py-2.5 rounded-xl shadow-2xl border text-xs font-black flex items-center justify-between gap-2"
             :class="toast.error ? 'bg-rose-900/95 border-rose-500 text-white' : 'bg-emerald-900/95 border-emerald-400 text-emerald-50'">
            <span x-text="toast.msg"></span>
            <button type="button" @click="toast.msg = ''" class="text-sm opacity-80 px-1">✕</button>
        </div>

        <!-- Selector de Modo + Sucursales -->
        <section class="bg-slate-900 rounded-2xl border border-slate-800 p-3 space-y-2.5 shadow">
            <div class="grid grid-cols-2 gap-1.5 bg-slate-950 p-1 rounded-xl border border-slate-800">
                <button type="button" @click="modo = 'traslado'"
                        :class="modo === 'traslado' ? 'bg-blue-600 text-white shadow font-black' : 'text-slate-400 font-bold'"
                        class="py-2 px-2 rounded-lg text-[11px] uppercase transition">
                    🔁 Traslado Sucursal
                </button>
                <button type="button" @click="modo = 'solo_ingreso'"
                        :class="modo === 'solo_ingreso' ? 'bg-emerald-600 text-white shadow font-black' : 'text-slate-400 font-bold'"
                        class="py-2 px-2 rounded-lg text-[11px] uppercase transition">
                    ➕ Solo Ingreso
                </button>
            </div>

            <div class="flex items-end gap-1.5">
                <div class="flex-1 min-w-0" x-show="modo === 'traslado'">
                    <label class="block text-[9px] font-black uppercase text-slate-400 mb-1">Sale de (Origen)</label>
                    <select x-model.number="origenId" @change="refrescarSeleccionado()"
                            class="w-full text-xs font-bold rounded-xl border-slate-700 bg-slate-950 text-white py-2 px-2.5">
                        @foreach($sucursales as $s)
                            <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <button type="button" x-show="modo === 'traslado'" @click="invertirSucursales()"
                        class="mb-0.5 w-9 h-9 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 flex items-center justify-center font-black shrink-0"
                        title="Invertir origen y destino">
                    ⇄
                </button>

                <div class="flex-1 min-w-0">
                    <label class="block text-[9px] font-black uppercase text-emerald-400 mb-1" x-text="modo === 'traslado' ? 'Entra en (Destino)' : 'Sucursal de Ingreso'"></label>
                    <select x-model.number="destinoId" @change="refrescarSeleccionado()"
                            class="w-full text-xs font-bold rounded-xl border-emerald-700 bg-slate-950 text-white py-2 px-2.5">
                        @foreach($sucursales as $s)
                            <option value="{{ $s->id }}">{{ $s->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div x-show="modo === 'traslado'" class="flex items-center justify-between pt-0.5">
                <label class="inline-flex items-center gap-2 text-[11px] text-slate-300 cursor-pointer">
                    <input type="checkbox" x-model="permitirOrigenCero" class="rounded bg-slate-950 border-slate-600 text-blue-500">
                    <span>Permitir trasladar aunque origen esté en 0 (tope en 0)</span>
                </label>
            </div>
        </section>

        <!-- Visor de Cámara Trasera -->
        <section class="bg-slate-900 rounded-2xl border border-slate-800 p-3 space-y-2.5 shadow">
            <div class="flex items-center justify-between gap-2">
                <button type="button" @click="toggleCamara()"
                        :class="camaraActiva ? 'bg-rose-600 hover:bg-rose-700' : 'bg-blue-600 hover:bg-blue-700'"
                        class="flex-1 py-3 px-4 rounded-xl text-white font-black text-sm uppercase tracking-wide shadow-lg transition flex items-center justify-center gap-2">
                    <span x-text="camaraActiva ? '⏹ Pausar Cámara' : '📷 Activar Cámara para Escanear'"></span>
                </button>

                <button type="button" x-show="camaraActiva && soportaLinterna" @click="toggleLinterna()" x-cloak
                        :class="linternaActiva ? 'bg-amber-400 text-slate-950' : 'bg-slate-800 text-amber-300 border border-slate-700'"
                        class="py-3 px-3.5 rounded-xl font-black text-sm shrink-0 transition"
                        title="Encender / apagar flash">
                    🔦
                </button>
            </div>

            <div x-show="camaraError" x-cloak class="p-2.5 rounded-xl bg-rose-950/70 border border-rose-700 text-[11px] text-rose-200 font-semibold" x-text="camaraError"></div>

            <!-- Contenedor Compacto de Video de la Cámara (alto acotado centrado en la zona de lectura) -->
            <div x-show="camaraActiva" x-cloak id="cameraViewport" class="relative rounded-xl overflow-hidden bg-black border-2 border-blue-500/70">
                <div id="cameraReader" class="w-full"></div>
                <div class="pointer-events-none absolute inset-x-4 top-1/2 -translate-y-1/2 h-0.5 bg-rose-500/85 shadow-[0_0_8px_#f43f5e] z-20"></div>
                <div class="absolute bottom-1.5 inset-x-0 text-center pointer-events-none z-20">
                    <span class="px-2.5 py-0.5 rounded-full bg-black/75 text-[10px] font-bold text-slate-200">
                        Apuntá al código de barras horizontalmente
                    </span>
                </div>
            </div>

            <!-- Buscador Manual / Escáner Bluetooth -->
            <form @submit.prevent="buscarManual()" class="flex items-center gap-1.5">
                <div class="relative flex-1">
                    <input type="text"
                           x-ref="inputBuscar"
                           x-model="query"
                           @input.debounce.350ms="if(query.trim().length >= 3) buscarManual(false)"
                           placeholder="Código de barras, SKU o nombre..."
                           autocomplete="off"
                           class="w-full text-sm py-2.5 pl-3 pr-8 rounded-xl border-slate-700 bg-slate-950 text-white placeholder-slate-500 focus:ring-2 focus:ring-blue-500">
                    <button type="button" x-show="query.length > 0" @click="query = ''; resultados = [];"
                            class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-white text-sm px-1">✕</button>
                </div>
                <button type="submit" :disabled="buscando"
                        class="py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white font-black text-xs uppercase shrink-0">
                    <span x-text="buscando ? '...' : '🔍 Buscar'"></span>
                </button>
            </form>

            <!-- Último código leído -->
            <div x-show="ultimoCodigo" x-cloak class="text-[11px] font-mono text-slate-400 flex items-center justify-between px-1">
                <span>Último código: <strong class="text-sky-300" x-text="ultimoCodigo"></strong></span>
                <span x-show="buscando" class="text-amber-300 font-bold">Buscando...</span>
            </div>
        </section>

        <!-- TARJETA DEL PRODUCTO ESCANEADO / SELECCIONADO (APROBACIÓN EN 1 TOQUE) -->
        <section x-show="seleccionado" x-transition x-cloak
                 class="bg-slate-900 rounded-2xl border-2 border-emerald-500 p-4 space-y-3 shadow-2xl">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <span class="inline-block px-2 py-0.5 rounded bg-emerald-500/20 border border-emerald-500/50 text-emerald-300 text-[10px] font-black uppercase mb-1">
                        ✓ Producto Encontrado
                    </span>
                    <h2 class="text-base font-black text-white uppercase leading-snug" x-text="seleccionado?.descripcion"></h2>
                    <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[11px] font-mono">
                        <span class="px-1.5 py-0.5 rounded bg-slate-800 text-sky-300 font-bold" x-text="'SKU: ' + (seleccionado?.codigo || '-')"></span>
                        <template x-if="seleccionado?.codigo_barra">
                            <span class="px-1.5 py-0.5 rounded bg-slate-800 text-slate-300" x-text="'EAN: ' + seleccionado.codigo_barra"></span>
                        </template>
                        <template x-if="seleccionado?.talle">
                            <span class="px-1.5 py-0.5 rounded bg-indigo-900/70 text-indigo-200 font-bold" x-text="'T: ' + seleccionado.talle"></span>
                        </template>
                        <template x-if="seleccionado?.color">
                            <span class="px-1.5 py-0.5 rounded bg-purple-900/70 text-purple-200 font-bold" x-text="'C: ' + seleccionado.color"></span>
                        </template>
                    </div>
                </div>
                <button type="button" @click="limpiarSeleccion()" class="w-8 h-8 rounded-lg bg-slate-800 text-slate-400 hover:text-white font-black shrink-0">✕</button>
            </div>

            <!-- Stocks actuales en Origen y Destino -->
            <div class="grid gap-2" :class="modo === 'traslado' ? 'grid-cols-2' : 'grid-cols-1'">
                <div x-show="modo === 'traslado'" class="p-2.5 rounded-xl bg-slate-950 border"
                     :class="(seleccionado?.stock_origen ?? 0) < cantidad ? 'border-amber-500/70' : 'border-slate-800'">
                    <span class="text-[9px] font-black uppercase text-slate-400 block truncate" x-text="'Origen: ' + nombreSucursal(origenId)"></span>
                    <div class="flex items-baseline justify-between mt-0.5">
                        <span class="text-lg font-mono font-black" :class="(seleccionado?.stock_origen ?? 0) > 0 ? 'text-white' : 'text-amber-400'"
                              x-text="seleccionado?.stock_origen ?? 0"></span>
                        <span class="text-[11px] font-mono font-bold text-rose-400"
                              x-text="'→ ' + Math.max(0, (seleccionado?.stock_origen ?? 0) - cantidad)"></span>
                    </div>
                </div>

                <div class="p-2.5 rounded-xl bg-slate-950 border border-emerald-700/60">
                    <span class="text-[9px] font-black uppercase text-emerald-400 block truncate" x-text="'Destino: ' + nombreSucursal(destinoId)"></span>
                    <div class="flex items-baseline justify-between mt-0.5">
                        <span class="text-lg font-mono font-black text-white" x-text="seleccionado?.stock_destino ?? 0"></span>
                        <span class="text-[11px] font-mono font-black text-emerald-400"
                              x-text="'→ ' + ((seleccionado?.stock_destino ?? 0) + cantidad)"></span>
                    </div>
                </div>
            </div>

            <!-- Selector de Cantidad Táctil Grande -->
            <div class="flex items-center justify-between gap-3 bg-slate-950 p-2 rounded-xl border border-slate-800">
                <span class="text-xs font-black uppercase text-slate-300 pl-2">Cantidad</span>
                <div class="flex items-center gap-2">
                    <button type="button" @click="cantidad = Math.max(1, cantidad - 1)"
                            class="w-11 h-11 rounded-xl bg-slate-800 active:bg-slate-700 text-white text-xl font-black flex items-center justify-center">−</button>
                    <input type="number" min="1" step="1" x-model.number="cantidad"
                           class="w-16 h-11 text-center font-mono text-lg font-black rounded-xl bg-slate-900 border-slate-700 text-white">
                    <button type="button" @click="cantidad = cantidad + 1"
                            class="w-11 h-11 rounded-xl bg-slate-800 active:bg-slate-700 text-white text-xl font-black flex items-center justify-center">+</button>
                </div>
            </div>

            <!-- Botones de Acción Principales -->
            <div class="grid grid-cols-12 gap-2 pt-1">
                <button type="button" @click="aprobarAhora()" :disabled="procesando"
                        class="col-span-8 py-3.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 active:bg-emerald-700 disabled:opacity-50 text-white font-black text-sm uppercase tracking-wide shadow-lg transition">
                    <span x-text="procesando ? '⏳ Guardando...' : (modo === 'traslado' ? '✅ Aprobar Traslado' : '✅ Aprobar Ingreso')"></span>
                </button>
                <button type="button" @click="agregarAlLote()" :disabled="procesando"
                        class="col-span-4 py-3.5 px-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-black text-xs uppercase shadow transition">
                    ➕ Al Lote
                </button>
            </div>
        </section>

        <!-- Lista de Coincidencias (cuando una búsqueda manual devuelve varios artículos) -->
        <section x-show="resultados.length > 0 && !seleccionado" x-cloak
                 class="bg-slate-900 rounded-2xl border border-slate-800 overflow-hidden shadow">
            <div class="px-3 py-2 bg-slate-800/80 text-[10px] font-black uppercase text-slate-300 flex items-center justify-between">
                <span x-text="'Resultados (' + resultados.length + ') — Tocá una prenda'"></span>
                <button type="button" @click="resultados = []" class="text-slate-400">Cerrar</button>
            </div>
            <div class="divide-y divide-slate-800 max-h-80 overflow-y-auto">
                <template x-for="p in resultados" :key="p.id">
                    <button type="button" @click="elegirProducto(p)"
                            class="w-full text-left p-3 hover:bg-slate-800/80 active:bg-blue-950/60 transition flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-black text-white uppercase truncate" x-text="p.descripcion"></div>
                            <div class="text-[10px] font-mono text-slate-400 flex flex-wrap gap-1.5 mt-0.5">
                                <span class="text-sky-400" x-text="p.codigo"></span>
                                <template x-if="p.talle"><span x-text="'T:' + p.talle"></span></template>
                                <template x-if="p.color"><span x-text="'C:' + p.color"></span></template>
                            </div>
                        </div>
                        <div class="text-right font-mono text-[10px] shrink-0">
                            <div x-show="modo === 'traslado'" class="text-slate-300" x-text="'Orig: ' + p.stock_origen"></div>
                            <div class="text-emerald-400 font-black" x-text="'Dest: ' + p.stock_destino"></div>
                        </div>
                    </button>
                </template>
            </div>
        </section>

        <!-- Lote Acumulado Pendiente de Aprobación -->
        <section x-show="lote.length > 0" x-cloak
                 class="bg-indigo-950/60 rounded-2xl border-2 border-indigo-500 p-3 space-y-2.5 shadow-xl">
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-black uppercase text-indigo-200">
                    📦 Lote Pendiente (<span x-text="lote.length"></span> art. · <span x-text="totalUnidadesLote()"></span> unid.)
                </h3>
                <button type="button" @click="if(confirm('¿Vaciar lote pendiente?')) lote = [];"
                        class="text-[10px] font-bold text-rose-300 underline">Vaciar</button>
            </div>

            <div class="divide-y divide-indigo-800/60 max-h-56 overflow-y-auto">
                <template x-for="(it, idx) in lote" :key="it.id">
                    <div class="py-2 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-white uppercase truncate" x-text="it.descripcion"></div>
                            <div class="text-[10px] font-mono text-indigo-300" x-text="it.codigo + (it.talle ? ' · T:' + it.talle : '')"></div>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" @click="it.cantidad > 1 ? it.cantidad-- : lote.splice(idx, 1)"
                                    class="w-7 h-7 rounded-lg bg-slate-800 text-white font-black">−</button>
                            <span class="w-6 text-center font-mono font-black text-white text-xs" x-text="it.cantidad"></span>
                            <button type="button" @click="it.cantidad++"
                                    class="w-7 h-7 rounded-lg bg-slate-800 text-white font-black">+</button>
                            <button type="button" @click="lote.splice(idx, 1)" class="text-rose-400 px-1 text-xs">🗑️</button>
                        </div>
                    </div>
                </template>
            </div>

            <button type="button" @click="aprobarLote()" :disabled="procesando"
                    class="w-full py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-black text-sm uppercase shadow-lg">
                <span x-text="procesando ? '⏳ Procesando lote...' : '✅ Aprobar Lote Completo (' + totalUnidadesLote() + ' unid.)'"></span>
            </button>
        </section>

        <!-- Historial de Traslados Aprobados Hoy -->
        <section class="bg-slate-900 rounded-2xl border border-slate-800 overflow-hidden shadow">
            <div class="px-3 py-2.5 bg-slate-800/70 border-b border-slate-800 flex items-center justify-between">
                <h3 class="text-[11px] font-black uppercase text-slate-200">
                    ✅ Aprobados Hoy (<span x-text="historial.filter(h => !h.revertido).length"></span>)
                </h3>
                <span class="text-[10px] font-mono text-emerald-400 font-bold" x-text="totalUnidadesHoy() + ' unidades'"></span>
            </div>

            <div class="divide-y divide-slate-800 max-h-80 overflow-y-auto">
                <template x-if="historial.length === 0">
                    <div class="p-6 text-center text-xs text-slate-500">
                        Todavía no aprobaste traslados hoy. Activá la cámara y escaneá la primera prenda.
                    </div>
                </template>
                <template x-for="h in historial" :key="h.id">
                    <div class="p-3 flex items-center justify-between gap-2" :class="h.revertido ? 'opacity-45 line-through' : ''">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-white uppercase truncate" x-text="h.descripcion"></div>
                            <div class="text-[10px] font-mono text-slate-400 flex flex-wrap gap-1.5 mt-0.5">
                                <span class="text-sky-400" x-text="h.codigo"></span>
                                <span class="text-emerald-400 font-black" x-text="'+' + h.cantidad + ' → ' + (h.destino || 'Destino') + ' (Stock: ' + h.stock_destino + ')'"></span>
                                <span x-text="h.hora"></span>
                            </div>
                        </div>
                        <button type="button" x-show="!h.revertido" @click="deshacer(h)"
                                class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-rose-700 text-rose-300 hover:text-white text-[10px] font-bold shrink-0 transition">
                            ↩ Deshacer
                        </button>
                    </div>
                </template>
            </div>
        </section>

    </main>
</div>

<script>
function movilTrasladoApp() {
    const sucursalesList = @json($sucursales->map(fn($s) => ['id' => $s->id, 'nombre' => $s->nombre])->values());
    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    return {
        modo: 'traslado',
        origenId: {{ $origenDefaultId }},
        destinoId: {{ $destinoDefaultId }},
        permitirOrigenCero: true,

        camaraActiva: false,
        camaraError: '',
        scanner: null,
        soportaLinterna: false,
        linternaActiva: false,
        ultimoScanTs: 0,
        ultimoCodigo: '',

        query: '',
        buscando: false,
        resultados: [],
        seleccionado: null,
        cantidad: 1,
        procesando: false,

        lote: [],
        historial: @json($recientesHoy),
        toast: { msg: '', error: false },
        toastTimer: null,

        init() {},

        nombreSucursal(id) {
            const s = sucursalesList.find(x => Number(x.id) === Number(id));
            return s ? s.nombre : ('Suc #' + id);
        },

        invertirSucursales() {
            const tmp = this.origenId;
            this.origenId = this.destinoId;
            this.destinoId = tmp;
            this.refrescarSeleccionado();
        },

        mostrarToast(msg, error = false) {
            this.toast = { msg, error };
            clearTimeout(this.toastTimer);
            this.toastTimer = setTimeout(() => { this.toast.msg = ''; }, 3500);
        },

        beep(ok = true) {
            try {
                if (navigator.vibrate) navigator.vibrate(ok ? 70 : [80, 50, 80]);
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.type = 'sine';
                osc.frequency.value = ok ? 1200 : 320;
                gain.gain.value = 0.12;
                osc.start();
                osc.stop(ctx.currentTime + (ok ? 0.09 : 0.22));
            } catch (e) {}
        },

        async toggleCamara() {
            if (this.camaraActiva) {
                await this.detenerCamara();
            } else {
                await this.iniciarCamara();
            }
        },

        async iniciarCamara() {
            this.camaraError = '';
            if (!window.isSecureContext && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
                this.camaraError = 'La cámara del celular requiere conexión segura HTTPS. Abrí esta página desde https://app.tiendaslamarina.com.ar/movil/traslados.';
                return;
            }
            if (typeof Html5Qrcode === 'undefined') {
                this.camaraError = 'No se pudo cargar el motor de escaneo de cámara.';
                return;
            }

            this.camaraActiva = true;
            await this.$nextTick();

            try {
                this.scanner = new Html5Qrcode('cameraReader', {
                    useBarCodeDetectorIfSupported: true,
                    formatsToSupport: [
                        Html5QrcodeSupportedFormats.CODE_128,
                        Html5QrcodeSupportedFormats.EAN_13,
                        Html5QrcodeSupportedFormats.EAN_8,
                        Html5QrcodeSupportedFormats.CODE_39,
                        Html5QrcodeSupportedFormats.UPC_A,
                        Html5QrcodeSupportedFormats.UPC_E,
                        Html5QrcodeSupportedFormats.ITF,
                        Html5QrcodeSupportedFormats.QR_CODE,
                    ],
                });

                await this.scanner.start(
                    { facingMode: 'environment' },
                    {
                        fps: 12,
                        qrbox: (w, h) => ({
                            width: Math.min(320, Math.max(200, Math.floor(w * 0.88))),
                            height: Math.min(130, Math.max(95, Math.floor(h * 0.7))),
                        }),
                        aspectRatio: 1.777,
                    },
                    (decodedText) => this.onScanSuccess(decodedText),
                    () => {}
                );

                // Detectar si la cámara soporta linterna/flash
                try {
                    const caps = this.scanner.getRunningTrackCameraCapabilities();
                    this.soportaLinterna = !!(caps && caps.torchFeature && caps.torchFeature().isSupported());
                } catch (e) {
                    this.soportaLinterna = false;
                }
            } catch (err) {
                this.camaraActiva = false;
                this.camaraError = 'No se pudo iniciar la cámara trasera: ' + (err?.message || err) + '. Verificá los permisos de cámara del navegador.';
            }
        },

        async detenerCamara() {
            this.linternaActiva = false;
            this.soportaLinterna = false;
            if (this.scanner) {
                try { await this.scanner.stop(); } catch (e) {}
                try { this.scanner.clear(); } catch (e) {}
                this.scanner = null;
            }
            this.camaraActiva = false;
        },

        async toggleLinterna() {
            if (!this.scanner || !this.soportaLinterna) return;
            try {
                const next = !this.linternaActiva;
                await this.scanner.applyVideoConstraints({ advanced: [{ torch: next }] });
                this.linternaActiva = next;
            } catch (e) {}
        },

        async onScanSuccess(codigo) {
            const now = Date.now();
            const clean = String(codigo || '').trim();
            if (!clean) return;
            // Cooldown anti-rebote (1.6s) o si ya hay una prenda abierta esperando confirmación del mismo código
            if ((now - this.ultimoScanTs) < 1600) return;
            if (this.seleccionado && (this.seleccionado.codigo_barra === clean || this.seleccionado.codigo === clean) && (now - this.ultimoScanTs) < 3500) return;

            this.ultimoScanTs = now;
            this.ultimoCodigo = clean;
            this.query = clean;
            this.beep(true);
            await this.buscarManual(true);
        },

        async buscarManual(desdeEscaner = false) {
            const q = String(this.query || '').trim();
            if (!q) return;
            this.buscando = true;
            try {
                const url = '{{ route('movil.traslados.buscar') }}?q=' + encodeURIComponent(q)
                    + '&origen_id=' + this.origenId
                    + '&destino_id=' + this.destinoId;
                const resp = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await resp.json();
                this.resultados = Array.isArray(data) ? data : [];

                if (this.resultados.length === 1) {
                    this.elegirProducto(this.resultados[0]);
                } else if (desdeEscaner && this.resultados.length > 0 && this.resultados[0].exact_match) {
                    this.elegirProducto(this.resultados[0]);
                } else if (this.resultados.length === 0) {
                    this.seleccionado = null;
                    if (desdeEscaner) {
                        this.beep(false);
                        this.mostrarToast('No se encontró ningún producto con código: ' + q, true);
                    }
                } else {
                    this.seleccionado = null;
                }
            } catch (e) {
                this.mostrarToast('Error buscando producto: ' + e.message, true);
            } finally {
                this.buscando = false;
            }
        },

        async refrescarSeleccionado() {
            if (!this.seleccionado) return;
            this.query = this.seleccionado.codigo_barra || this.seleccionado.codigo;
            await this.buscarManual(true);
        },

        elegirProducto(p) {
            this.seleccionado = { ...p };
            this.cantidad = 1;
            this.resultados = [];
        },

        limpiarSeleccion() {
            this.seleccionado = null;
            this.cantidad = 1;
            this.query = '';
        },

        agregarAlLote() {
            if (!this.seleccionado) return;
            const cant = Math.max(1, Number(this.cantidad) || 1);
            const ex = this.lote.find(x => x.id === this.seleccionado.id);
            if (ex) {
                ex.cantidad += cant;
            } else {
                this.lote.unshift({ ...this.seleccionado, cantidad: cant });
            }
            this.beep(true);
            this.mostrarToast('➕ Sumado al lote: ' + this.seleccionado.descripcion + ' (×' + cant + ')');
            this.limpiarSeleccion();
        },

        async aprobarAhora() {
            if (!this.seleccionado || this.procesando) return;
            const cant = Math.max(1, Number(this.cantidad) || 1);
            await this.enviarAprobacion([{ producto_id: this.seleccionado.id, cantidad: cant }], true);
        },

        async aprobarLote() {
            if (this.lote.length === 0 || this.procesando) return;
            const payload = this.lote.map(x => ({ producto_id: x.id, cantidad: x.cantidad }));
            const ok = await this.enviarAprobacion(payload, false);
            if (ok) this.lote = [];
        },

        async enviarAprobacion(items, limpiarCard) {
            if (this.modo === 'traslado' && Number(this.origenId) === Number(this.destinoId)) {
                this.mostrarToast('Origen y destino deben ser sucursales distintas.', true);
                return false;
            }
            this.procesando = true;
            try {
                const resp = await fetch('{{ route('movil.traslados.aprobar') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        modo: this.modo,
                        sucursal_origen_id: this.modo === 'traslado' ? this.origenId : null,
                        sucursal_destino_id: this.destinoId,
                        permitir_origen_cero: this.permitirOrigenCero,
                        items,
                    }),
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.beep(false);
                    this.mostrarToast(data.message || 'No se pudo aprobar el traslado.', true);
                    return false;
                }

                if (Array.isArray(data.items)) {
                    for (const it of data.items.reverse()) {
                        this.historial.unshift(it);
                    }
                }
                this.beep(true);
                this.mostrarToast(data.message || '✓ Traslado aprobado');
                if (limpiarCard) this.limpiarSeleccion();
                return true;
            } catch (e) {
                this.beep(false);
                this.mostrarToast('Error de red: ' + e.message, true);
                return false;
            } finally {
                this.procesando = false;
            }
        },

        async deshacer(item) {
            if (!confirm('¿Deshacer el movimiento de "' + item.descripcion + '" (×' + item.cantidad + ')?')) return;
            try {
                const resp = await fetch('{{ route('movil.traslados.deshacer') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ movimiento_id: item.id }),
                });
                const data = await resp.json();
                if (!resp.ok || !data.ok) {
                    this.mostrarToast(data.message || 'No se pudo deshacer.', true);
                    return;
                }
                item.revertido = true;
                this.mostrarToast(data.message || '↩ Movimiento revertido');
            } catch (e) {
                this.mostrarToast('Error al deshacer: ' + e.message, true);
            }
        },

        totalUnidadesLote() {
            return this.lote.reduce((acc, x) => acc + (Number(x.cantidad) || 0), 0);
        },

        totalUnidadesHoy() {
            return this.historial.filter(x => !x.revertido).reduce((acc, x) => acc + (Number(x.cantidad) || 0), 0);
        },
    };
}
</script>
</body>
</html>
