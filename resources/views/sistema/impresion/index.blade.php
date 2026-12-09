<x-app-layout>
    <script src="{{ asset('js/print-monitor-client.js') }}"></script>

    <div class="max-w-6xl mx-auto py-3 space-y-4" x-data="configImpresionApp()" x-init="init()">
        <!-- Header -->
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-slate-200 dark:border-slate-800 pb-3">
            <div class="flex items-center gap-3">
                <a href="{{ route('sistema.index') }}"
                   class="bg-white dark:bg-slate-800 p-2 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700 transition shadow-sm">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </a>
                <div>
                    <h1 class="text-xl font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                        <span>🖨️ Impresoras y Monitor Local</span>
                        <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full border"
                              :class="monitorConectado ? 'bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700' : 'bg-rose-100 dark:bg-rose-950 text-rose-800 dark:text-rose-300 border-rose-300 dark:border-rose-700'"
                              x-text="monitorConectado ? '🟢 Monitor Conectado' : '🔴 Monitor Desconectado'"></span>
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Elegí para cada comprobante si esta PC usa el <strong>Servicio de Impresión La Marina</strong> (Zebra, Láser, Comandera, Hasar) o la impresión clásica de <strong>Windows</strong>.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if(!empty($monitorDisponible))
                    <a href="{{ route('sistema.impresion.descargar-monitor') }}"
                       class="bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs py-2 px-3.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5"
                       title="Descarga en un solo ZIP el ejecutable universal Win 7/8/10/11 32/64 bits (.exe), INICIAR_MONITOR.bat, ABRIR_VENTANA_MONITOR.bat, config.json y guía ({{ $monitorSizeMb }} MB · Act. {{ $monitorFecha }})">
                        <span>⬇️ Descargar Monitor PC (.zip)</span>
                    </a>
                @endif
                <button type="button" @click="verificarMonitor(true)"
                        :disabled="cargandoMonitor"
                        class="bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white font-bold text-xs py-2 px-3 rounded-lg shadow-sm transition cursor-pointer">
                    <span x-text="cargandoMonitor ? '🔄 Escaneando...' : '🔄 Detectar Impresoras'"></span>
                </button>
                <a :href="monitorUrl" target="_blank"
                   class="bg-blue-600 hover:bg-blue-700 text-white font-black text-xs py-2 px-3.5 rounded-lg shadow-sm transition">
                    🖥️ Abrir Ventana del Monitor ↗
                </a>
            </div>
        </div>

        <!-- Banner de Descarga Rápida del Monitor cuando está desconectado en esta PC -->
        @if(!empty($monitorDisponible))
            <div x-show="!monitorConectado" x-cloak
                 class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm">
                <div class="text-xs text-amber-950 dark:text-amber-100 space-y-0.5">
                    <div class="font-black uppercase">📦 ¿No tenés el Monitor de Impresoras instalado en esta PC?</div>
                    <p class="text-[11px] text-amber-800 dark:text-amber-300">
                        Descargá el paquete completo en un solo clic (compatible con <strong>Windows 7 / 8 / 10 / 11 de 32 y 64 bits</strong>: <strong>LaMarina-PrintMonitor.exe</strong>, <strong>SumatraPDF.exe</strong>, <strong>INICIAR_MONITOR.bat</strong>, <strong>ABRIR_VENTANA_MONITOR.bat</strong>, <strong>config.json</strong> y guía), descomprimilo en una carpeta fija (ej. <code>C:\LaMarina-PrintMonitor\</code>) y ejecutá <code>INICIAR_MONITOR.bat</code>.
                    </p>
                </div>
                <a href="{{ route('sistema.impresion.descargar-monitor') }}"
                   class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs uppercase shadow-sm transition whitespace-nowrap shrink-0 text-center">
                    ⬇️ Descargar Paquete Completo ({{ $monitorSizeMb }} MB)
                </a>
            </div>
        @endif

        <!-- Toast / Feedback -->
        <div x-show="aviso.texto" x-cloak
             class="p-3 rounded-xl border text-xs font-bold shadow-sm flex items-center justify-between gap-2"
             :class="aviso.error ? 'bg-rose-50 dark:bg-rose-950/60 border-rose-300 dark:border-rose-700 text-rose-800 dark:text-rose-200' : 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-300 dark:border-emerald-700 text-emerald-800 dark:text-emerald-200'">
            <span x-text="aviso.texto"></span>
            <button type="button" @click="aviso.texto = ''" class="text-xs opacity-70 hover:opacity-100 cursor-pointer">✕</button>
        </div>

        <!-- 1. Conexión con el Monitor Local (Configuración por PC) -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-700 pb-2">
                <div>
                    <h2 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200">1. Conexión al Servicio Local de esta PC</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Esta configuración se guarda únicamente en este puesto/navegador para que cada caja o depósito use sus propias impresoras.</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" @click="aplicarTodos('monitor')"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] py-1.5 px-3 rounded-lg cursor-pointer">
                        ⚡ Usar Monitor en Todos
                    </button>
                    <button type="button" @click="aplicarTodos('windows')"
                            class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 font-bold text-[11px] py-1.5 px-3 rounded-lg cursor-pointer">
                        🪟 Usar Windows en Todos
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Host Local</label>
                    <input type="text" x-model="cfg.host" @change="guardarLocal()"
                           class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Puerto HTTP</label>
                    <input type="number" x-model.number="cfg.puerto_http" @change="guardarLocal()"
                           class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Puerto HTTPS</label>
                    <input type="number" x-model.number="cfg.puerto_https" @change="guardarLocal()"
                           class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                </div>
                <div class="pb-1">
                    <label class="flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" x-model="cfg.fallback_windows" @change="guardarLocal()"
                               class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span>Ofrecer Windows si el Monitor está apagado</span>
                    </label>
                </div>
            </div>

            <div x-show="!monitorConectado && !cargandoMonitor" x-cloak
                 class="p-3 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-xs text-amber-900 dark:text-amber-200">
                <strong>⚠️ El servicio <code>LaMarina-PrintMonitor.exe</code> no respondió en esta PC.</strong>
                Iniciá <code>INICIAR_MONITOR.bat</code> (en la carpeta <code>puente-impresion</code>) y presioná <strong>Detectar Impresoras</strong>. Mientras tanto podés seguir imprimiendo con el modo clásico de Windows.
            </div>
        </div>

        <!-- 2. Enrutamiento por Tipo de Comprobante (Servicio Propio vs Windows) -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-900/80 border-b border-slate-200 dark:border-slate-700">
                <h2 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200">2. Modo de Impresión por Tipo de Comprobante</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Definí independientemente qué comprobantes salen directo por el Monitor (sin diálogo) y cuáles usan la ventana de impresión de Windows.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-[10px] font-black uppercase text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-2.5 px-4">Tipo de Comprobante</th>
                            <th class="py-2.5 px-4">Servicio a Utilizar</th>
                            <th class="py-2.5 px-4">Canal y Destino en el Monitor</th>
                            <th class="py-2.5 px-4 text-center">Estado en Vivo</th>
                            <th class="py-2.5 px-4 text-center">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700/70">
                        <template x-for="row in tiposComprobante" :key="row.key">
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40 transition">
                                <td class="py-3 px-4">
                                    <div class="font-black text-slate-900 dark:text-white flex items-center gap-1.5">
                                        <span x-text="row.icono"></span>
                                        <span x-text="row.titulo"></span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400" x-text="row.desc"></div>
                                </td>
                                <td class="py-3 px-4">
                                    <select x-model="cfg.rutas[row.key]" @change="guardarLocal()"
                                            class="text-xs font-bold py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                                        <option value="monitor">🟢 Servicio Propio (Monitor Local)</option>
                                        <option value="windows">🪟 Impresión Windows (Navegador)</option>
                                    </select>
                                </td>
                                <td class="py-3 px-4">
                                    <template x-if="cfg.rutas[row.key] === 'monitor'">
                                        <div>
                                            <span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-950 text-indigo-800 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800"
                                                  x-text="row.canalLabel"></span>
                                            <div class="font-mono text-[11px] text-slate-700 dark:text-slate-300 mt-0.5"
                                                 x-text="monitorConectado ? (canalesMonitor[row.canal]?.destino_texto || 'Sin configurar') : 'Monitor desconectado'"></div>
                                        </div>
                                    </template>
                                    <template x-if="cfg.rutas[row.key] !== 'monitor'">
                                        <span class="text-[11px] text-slate-500 dark:text-slate-400 italic">Abre el diálogo estándar de Chrome / Windows</span>
                                    </template>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <template x-if="cfg.rutas[row.key] === 'monitor'">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-black border"
                                              :class="!monitorConectado ? 'bg-slate-100 dark:bg-slate-700 text-slate-500 border-slate-300' : (canalesMonitor[row.canal]?.disponible ? 'bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700' : 'bg-rose-100 dark:bg-rose-950 text-rose-800 dark:text-rose-300 border-rose-300 dark:border-rose-700')"
                                              x-text="!monitorConectado ? '—' : (canalesMonitor[row.canal]?.disponible ? '🟢 ' + canalesMonitor[row.canal].estado_texto : '🔴 ' + (canalesMonitor[row.canal]?.estado_texto || 'No disponible'))">
                                        </span>
                                    </template>
                                    <template x-if="cfg.rutas[row.key] !== 'monitor'">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300">
                                            🪟 Navegador
                                        </span>
                                    </template>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <button type="button"
                                            x-show="monitorConectado"
                                            @click="probarCanal(row.canal)"
                                            class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] py-1 px-2.5 rounded-lg uppercase cursor-pointer">
                                        🧪 Probar
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 3. Asignación Rápida de Impresoras en el Monitor (si está conectado) -->
        <div x-show="monitorConectado" x-cloak class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-700 pb-2">
                <div>
                    <h2 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200">3. Impresoras Asignadas en el Monitor Local</h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Cambiá rápidamente la impresora Windows o modo IP de cada canal desde acá, o abrí la ventana completa del Monitor para ver la consola en vivo y propiedades avanzadas.</p>
                </div>
                <span class="text-[11px] font-mono font-bold text-slate-500 dark:text-slate-400"
                      x-text="impresorasWin.length + ' impresora(s) detectadas en Windows'"></span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <template x-for="ch in canalesLista" :key="ch.id">
                    <div class="p-3 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/60 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-black text-slate-900 dark:text-white" x-text="ch.icono + ' ' + ch.titulo"></span>
                            <span class="text-[10px] font-black px-2 py-0.5 rounded-full border"
                                  :class="canalesMonitor[ch.id]?.disponible ? 'bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 border-emerald-300' : 'bg-rose-100 dark:bg-rose-950 text-rose-800 dark:text-rose-300 border-rose-300'"
                                  x-text="canalesMonitor[ch.id]?.estado_texto || 'Sin configurar'"></span>
                        </div>

                        <select :value="valorSelectCanal(ch.id)"
                                @change="cambiarImpresoraMonitor(ch.id, $event.target.value)"
                                class="w-full text-xs font-bold py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white">
                            <option value="">🚫 Sin impresora (No disponible en esta terminal)</option>
                            <option value="__IP__" x-text="'🌐 Por IP (' + (canalesMonitor[ch.id]?.ip || 'sin IP') + ':' + (canalesMonitor[ch.id]?.puerto || (ch.id === 'fiscal' ? 80 : 9100)) + ')'"></option>
                            <optgroup label="Impresoras de Windows">
                                <template x-for="imp in impresorasWin" :key="ch.id + '-' + imp.nombre">
                                    <option :value="imp.nombre"
                                            :selected="valorSelectCanal(ch.id) === imp.nombre"
                                            x-text="(imp.disponible ? '🟢 ' : '🔴 ') + imp.nombre + ' — ' + imp.estado_texto"></option>
                                </template>
                            </optgroup>
                        </select>

                        <div class="flex flex-wrap items-center justify-end gap-1.5">
                            <button type="button"
                                    x-show="canalesMonitor[ch.id]?.modo_conexion !== 'ip' && canalesMonitor[ch.id]?.impresora_windows"
                                    @click="abrirPropiedadesWin(canalesMonitor[ch.id].impresora_windows, false)"
                                    class="text-[10px] font-bold py-1 px-2 rounded bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 hover:bg-slate-100 cursor-pointer">
                                🪟 Propiedades Windows
                            </button>
                            <a :href="monitorUrl" target="_blank"
                               class="text-[10px] font-bold py-1 px-2 rounded bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-300 dark:border-indigo-700 text-indigo-800 dark:text-indigo-200 hover:bg-indigo-100">
                                ⚙️ Ficha Avanzada / Consola ↗
                            </a>
                            <button type="button" @click="probarCanal(ch.id)"
                                    class="text-[10px] font-black py-1 px-2.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer">
                                🧪 Probar
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <script>
        function configImpresionApp() {
            return {
                cfg: window.LaMarinaPrint.getConfig(),
                monitorConectado: false,
                cargandoMonitor: false,
                canalesMonitor: {},
                impresorasWin: [],
                aviso: { texto: '', error: false },
                tiposComprobante: [
                    { key: 'etiquetas',       icono: '🏷️', titulo: 'Etiquetas de Stock (Código de Barras)', desc: 'Zebra TLP 2844 / GC420t (EPL2 / ZPL directo)',         canal: 'etiquetas',  canalLabel: 'Canal Etiquetas' },
                    { key: 'pagares',         icono: '📋', titulo: 'Pagarés de Crédito Personal',           desc: 'Hoja A4 / Media A4 para firma del cliente',            canal: 'documentos', canalLabel: 'Canal Documentos' },
                    { key: 'facturas_a4',     icono: '📄', titulo: 'Facturas / Comprobantes (Media A4 / A4)',desc: 'Facturas A/B/C, Remitos, Presupuestos y Notas Crédito', canal: 'documentos', canalLabel: 'Canal Documentos' },
                    { key: 'facturas_ticket', icono: '🧾', titulo: 'Tickets Térmicos (Factura Digital ARCA)',desc: 'Comandera térmica 80mm / 58mm con QR y corte',         canal: 'comandera',  canalLabel: 'Canal Comandera' },
                    { key: 'recibos',         icono: '📑', titulo: 'Recibos Oficiales de Cobranza',         desc: 'Cobros de cuotas y Cuenta Corriente',                  canal: 'documentos', canalLabel: 'Canal Documentos' },
                    { key: 'cierre_z',        icono: '🔒', titulo: 'Cierre Z de Caja (Arqueo)',             desc: 'Comprobante de cierre de turno de caja',               canal: 'documentos', canalLabel: 'Canal Documentos' },
                    { key: 'fiscal_hasar',    icono: '🖨️', titulo: 'Controlador Fiscal Hasar 2G',           desc: 'Emisión fiscal directa por red XML/HTTP',              canal: 'fiscal',     canalLabel: 'Canal Fiscal' },
                ],
                canalesLista: [
                    { id: 'fiscal',     icono: '🖨️', titulo: 'Controlador Fiscal (Hasar 2G)' },
                    { id: 'etiquetas',  icono: '🏷️', titulo: 'Etiquetas (Zebra TLP 2844 / GC420t)' },
                    { id: 'comandera',  icono: '🧾', titulo: 'Comandera Térmica (Tickets)' },
                    { id: 'documentos', icono: '📄', titulo: 'Documentos / Pagarés (HP Láser / Epson)' },
                ],
                get monitorUrl() {
                    return `http://${this.cfg.host || '127.0.0.1'}:${this.cfg.puerto_http || 8585}/`;
                },
                async init() {
                    await this.verificarMonitor(false);
                },
                guardarLocal() {
                    this.cfg = window.LaMarinaPrint.saveConfig(this.cfg);
                    this.mostrarAviso('✓ Preferencias de impresión guardadas para esta PC.', false);
                },
                aplicarTodos(modo) {
                    Object.keys(this.cfg.rutas).forEach(k => { this.cfg.rutas[k] = modo; });
                    this.guardarLocal();
                },
                mostrarAviso(texto, error = false) {
                    this.aviso = { texto, error };
                },
                async verificarMonitor(refresh = false) {
                    this.cargandoMonitor = true;
                    try {
                        const data = await window.LaMarinaPrint.consultarEstado(refresh);
                        this.monitorConectado = true;
                        this.canalesMonitor = data.canales || {};
                        this.impresorasWin = data.impresoras || [];
                        if (refresh) {
                            this.mostrarAviso(`✓ Monitor conectado. ${this.impresorasWin.length} impresora(s) detectadas en Windows.`, false);
                        }
                    } catch (e) {
                        this.monitorConectado = false;
                        this.canalesMonitor = {};
                        this.impresorasWin = [];
                        if (refresh) {
                            this.mostrarAviso(e.message, true);
                        }
                    } finally {
                        this.cargandoMonitor = false;
                    }
                },
                valorSelectCanal(canalId) {
                    const c = this.canalesMonitor[canalId];
                    if (!c || !c.habilitado || c.modo_conexion === 'ninguna') return '';
                    return c.modo_conexion === 'ip' ? '__IP__' : (c.impresora_windows || '');
                },
                async cambiarImpresoraMonitor(canalId, valor) {
                    const prev = JSON.parse(JSON.stringify(this.canalesMonitor[canalId] || { id: canalId, propiedades: {} }));
                    if (valor === '') {
                        prev.modo_conexion = 'ninguna';
                        prev.impresora_windows = '';
                        prev.habilitado = false;
                    } else if (valor === '__IP__') {
                        prev.modo_conexion = 'ip';
                        prev.habilitado = true;
                    } else {
                        prev.modo_conexion = 'windows';
                        prev.impresora_windows = valor;
                        prev.habilitado = true;
                    }
                    try {
                        await window.LaMarinaPrint.guardarCanalMonitor(canalId, prev);
                        this.mostrarAviso('✓ Impresora actualizada en el Monitor local.', false);
                        await this.verificarMonitor(true);
                    } catch (e) {
                        this.mostrarAviso('Error: ' + e.message, true);
                    }
                },
                async abrirPropiedadesWin(nombre, pref) {
                    try {
                        const res = await window.LaMarinaPrint.abrirPropiedadesWindows(nombre, pref);
                        this.mostrarAviso('✓ ' + res.mensaje, false);
                    } catch (e) {
                        this.mostrarAviso('Error: ' + e.message, true);
                    }
                },
                async probarCanal(canalId) {
                    try {
                        this.mostrarAviso('⏳ Enviando prueba de impresión al canal ' + canalId + '...', false);
                        const res = await window.LaMarinaPrint.probarCanal(canalId);
                        this.mostrarAviso('✅ ' + (res.mensaje || 'Prueba enviada correctamente.'), false);
                    } catch (e) {
                        this.mostrarAviso('❌ ' + e.message, true);
                    }
                }
            };
        }
    </script>
</x-app-layout>
