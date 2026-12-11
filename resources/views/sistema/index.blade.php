<x-app-layout>
    <!-- Header Compacto -->
    <div class="flex items-center justify-between py-2 border-b border-slate-200 dark:border-slate-800 mb-4">
        <div>
            <h1 class="text-xl font-bold text-slate-800 dark:text-white tracking-tight flex items-center space-x-2">
                <svg class="w-5 h-5 text-slate-600 dark:text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                <span>Opciones del Sistema</span>
                <span class="text-xs font-normal text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">Administración General</span>
            </h1>
        </div>
    </div>

    @php
        $sfCfg = $stockFallbackCfg ?? \App\Services\StockFallbackService::getConfig();
        $sfEnabled = (bool) ($sfCfg['enabled'] ?? true);
    @endphp
    @if(in_array(auth()->user()->role ?? '', ['admin', 'superuser'], true))
        <div class="mb-5 rounded-lg border p-3.5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $sfEnabled ? 'bg-amber-50 dark:bg-amber-950/35 border-amber-300 dark:border-amber-700' : 'bg-slate-50 dark:bg-slate-800/70 border-slate-300 dark:border-slate-700' }}">
            <div class="space-y-0.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-black uppercase tracking-wide {{ $sfEnabled ? 'text-amber-900 dark:text-amber-200' : 'text-slate-700 dark:text-slate-200' }}">
                        🔄 Regla Provisoria de Stock: Antártida → San Martín
                    </span>
                    <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full border {{ $sfEnabled ? 'bg-emerald-100 dark:bg-emerald-950 text-emerald-800 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700' : 'bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300 border-slate-300 dark:border-slate-600' }}">
                        {{ $sfEnabled ? '🟢 ACTIVA' : '⚪ DESACTIVADA' }}
                    </span>
                </div>
                <p class="text-[11px] {{ $sfEnabled ? 'text-amber-800 dark:text-amber-300' : 'text-slate-500 dark:text-slate-400' }}">
                    Mientras esté activa, si <strong>Antártida</strong> vende o entrega un cambio de un artículo sin stock local suficiente, el faltante se descuenta automáticamente de <strong>San Martín</strong> con traslado auditado (y si se anula la factura, vuelve a San Martín). Desactivala en 1 clic cuando termines de cargar el stock de Antártida.
                    @if(!empty($sfCfg['updated_at']))
                        <span class="opacity-80">· Último cambio: {{ $sfCfg['updated_at'] }} ({{ $sfCfg['updated_by'] ?? 'Admin' }})</span>
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('sistema.stock-fallback.toggle') }}" class="shrink-0">
                @csrf
                <button type="submit"
                        class="px-3.5 py-2 rounded-lg text-xs font-black uppercase shadow-sm transition cursor-pointer {{ $sfEnabled ? 'bg-rose-600 hover:bg-rose-700 text-white' : 'bg-emerald-600 hover:bg-emerald-700 text-white' }}">
                    {{ $sfEnabled ? '⏹ Desactivar Regla Provisoria' : '▶ Activar Regla Provisoria' }}
                </button>
            </form>
        </div>
    @endif

    <!-- ========================================================================= -->
    <!-- SECCIÓN 1: TABLAS DEL SISTEMA (ALTAS, BAJAS Y MODIFICACIONES - ABM)       -->
    <!-- ========================================================================= -->
    <div class="mb-6">
        <div class="flex items-center justify-between mb-2.5">
            <h2 class="text-xs font-black uppercase tracking-wider text-indigo-800 dark:text-indigo-300 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-indigo-100 dark:bg-indigo-950 border border-indigo-200 dark:border-indigo-800">📋 ABM</span>
                <span>Tablas Auxiliares y Catálogos del Sistema (Altas, Bajas y Modificaciones)</span>
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">

            <!-- Categorías y Subcategorías de Stock -->
            <a href="{{ route('categorias.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800 rounded text-blue-600 dark:text-blue-400 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🏷️</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Categorías y Subcategorías</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de categorías de stock (Remera, Pantalón, Calzado...) y subcategorías (Dama, Caballero, Niño...).
                </p>
            </a>

            <!-- Medios de Pago -->
            <a href="{{ route('sistema.medios-pago.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-indigo-500 dark:hover:border-indigo-400 hover:ring-1 hover:ring-indigo-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200 dark:border-indigo-800 rounded text-indigo-600 dark:text-indigo-400 group-hover:bg-indigo-600 group-hover:border-indigo-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">💳</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors">Medios de Pago</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM consolidado de formas de cobro: efectivo, tarjetas, créditos, cuenta corriente, transferencias, recargos y descuentos.
                </p>
            </a>

            <!-- Estados Bancarios -->
            <a href="{{ route('sistema.estados-banco.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-teal-500 dark:hover:border-teal-400 hover:ring-1 hover:ring-teal-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 rounded text-teal-600 dark:text-teal-400 group-hover:bg-teal-600 group-hover:border-teal-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🏛️</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-teal-600 dark:group-hover:text-teal-400 transition-colors">Estados Bancarios</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de códigos de retorno y rechazo bancario (BTF / Banco del Chubut) para rendiciones y legajos.
                </p>
            </a>

            <!-- Condiciones de IVA -->
            <a href="{{ route('sistema.condiciones-iva.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-amber-500 dark:hover:border-amber-400 hover:ring-1 hover:ring-amber-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-amber-50 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800 rounded text-amber-600 dark:text-amber-400 group-hover:bg-amber-600 group-hover:border-amber-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🧾</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-amber-600 dark:group-hover:text-amber-400 transition-colors">Condiciones de IVA</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de condiciones impositivas frente al IVA y códigos AFIP/ARCA (Inscripto, Monotributo, Exento, Consumidor Final).
                </p>
            </a>

            <!-- Localidades y Provincias -->
            <a href="{{ route('sistema.ubicaciones.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Localidades y Provincias</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de zonas geográficas para segmentación y registro de domicilios de clientes.
                </p>
            </a>

            <!-- Sucursales -->
            <a href="{{ route('sistema.sucursales.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Sucursales</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de sucursales, domicilios, códigos internos y datos fiscales emisores.
                </p>
            </a>

            <!-- Puntos de Venta -->
            <a href="{{ route('sistema.puntos-venta.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Puntos de Venta</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de cajas y modalidades: Controlador Fiscal Hasar 2G local vs. Facturación Electrónica ARCA/AFIP.
                </p>
            </a>

            <!-- Proveedores / Fabricantes -->
            <a href="{{ route('proveedores.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🏭</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Proveedores / Fabricantes</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    ABM de proveedores, legajos (prefijo de etiquetas), CUIT, datos de contacto y remitos de compra.
                </p>
            </a>

            <!-- Comentarios de Clientes (ABM) -->
            <a href="{{ route('sistema.comentarios-clientes.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800 rounded text-blue-600 dark:text-blue-400 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">💬</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Comentarios de Clientes</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Listado ABM centralizado de comentarios y novedades de clientes (Chubut y TDF) con búsqueda por cliente, fecha y texto.
                </p>
            </a>

        </div>
    </div>

    <!-- ========================================================================= -->
    <!-- SECCIÓN 2: OPERACIÓN, SEGURIDAD, BANCOS Y CONFIGURACIÓN TÉCNICA           -->
    <!-- ========================================================================= -->
    <div>
        <div class="flex items-center justify-between mb-2.5">
            <h2 class="text-xs font-black uppercase tracking-wider text-slate-700 dark:text-slate-300 flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-200 dark:bg-slate-800 border border-slate-300 dark:border-slate-700">⚙️ CONFIG</span>
                <span>Operación, Seguridad, Impresión y Bancos</span>
            </h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3.5">

            <!-- Presentaciones -->
            <a href="{{ route('sistema.presentaciones.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Presentaciones</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Gestión de ciclos de facturación, apertura/cierre de presentaciones y configuración de tasas de interés.
                </p>
            </a>

            <!-- Envíos y Devoluciones Bancarias (BTF / Chubut) -->
            <a href="{{ route('bancos.envios.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-teal-500 dark:hover:border-teal-400 hover:ring-1 hover:ring-teal-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-teal-50 dark:bg-teal-950/60 border border-teal-200 dark:border-teal-800 rounded text-teal-600 dark:text-teal-400 group-hover:bg-teal-600 group-hover:border-teal-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🏦</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-teal-600 dark:group-hover:text-teal-400 transition-colors">Envíos y Devoluciones Bancarias</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Histórico mensual BTF y Banco del Chubut, motivos de rechazo y acreditación automática de dobles cobros a Dinero en Cuenta.
                </p>
            </a>

            <!-- Listado de Devoluciones del Banco (TDF y Chubut) -->
            <a href="{{ route('sistema.devoluciones-banco.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-sky-500 dark:hover:border-sky-400 hover:ring-1 hover:ring-sky-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-sky-50 dark:bg-sky-950/60 border border-sky-200 dark:border-sky-800 rounded text-sky-600 dark:text-sky-400 group-hover:bg-sky-600 group-hover:border-sky-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">📋</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors">Listado Devoluciones Banco</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Consulta unificada de todas las devoluciones BTF (TDF) y BCH (Chubut) con cliente, fecha, código de resultado y monto.
                </p>
            </a>

            <!-- Informe de Clientes para Excel (Chubut / TDF / Todos) -->
            <a href="{{ route('sistema.informe-clientes.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-emerald-500 dark:hover:border-emerald-400 hover:ring-1 hover:ring-emerald-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 rounded text-emerald-600 dark:text-emerald-400 group-hover:bg-emerald-600 group-hover:border-emerald-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">📊</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">Informe Clientes (Excel)</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Descarga en Excel (.xlsx) por Chubut, TDF o Todos: 1 fila por cliente, deuda, intereses, último estado/débito banco y comentarios unificados.
                </p>
            </a>

            <!-- Impresoras y Monitor Local (Zebra, Láser, Comandera, Hasar) -->
            <a href="{{ route('sistema.impresion.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-violet-500 dark:hover:border-violet-400 hover:ring-1 hover:ring-violet-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-violet-50 dark:bg-violet-950/60 border border-violet-200 dark:border-violet-800 rounded text-violet-600 dark:text-violet-400 group-hover:bg-violet-600 group-hover:border-violet-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">🖨️</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-violet-600 dark:group-hover:text-violet-400 transition-colors">Impresoras y Monitor Local</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Configuración por puesto: Zebra TLP 2844 / GC420t, HP Láser, Epson, Comandera y Hasar 2G (Servicio Propio vs Windows).
                </p>
            </a>

            <!-- Usuarios -->
            <a href="{{ route('usuarios.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Usuarios del Sistema</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Alta y baja de operadores, asignación de roles, claves y control de acceso a los módulos.
                </p>
            </a>

            <!-- Correo Electrónico (Gmail SMTP) -->
            <a href="{{ route('sistema.correo.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-sky-500 dark:hover:border-sky-400 hover:ring-1 hover:ring-sky-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-sky-50 dark:bg-sky-950/60 border border-sky-200 dark:border-sky-800 rounded text-sky-600 dark:text-sky-400 group-hover:bg-sky-600 group-hover:border-sky-600 group-hover:text-white transition-colors">
                        <span class="text-lg leading-none">📧</span>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-sky-600 dark:group-hover:text-sky-400 transition-colors">Correo / Facturas Gmail</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Configuración de cuenta Gmail (SMTP) de la empresa para enviar facturas electrónicas en PDF a clientes.
                </p>
            </a>

            <!-- Auditoría del Sistema -->
            <a href="{{ route('sistema.auditoria.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-blue-500 dark:hover:border-blue-400 hover:ring-1 hover:ring-blue-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-slate-100 dark:bg-slate-700/80 border border-slate-200 dark:border-slate-600 rounded text-slate-600 dark:text-slate-300 group-hover:bg-blue-600 group-hover:border-blue-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-blue-700 dark:group-hover:text-blue-400 transition-colors">Auditoría del Sistema</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Trazabilidad de cambios, historial de operaciones por usuario y reversión de transacciones modificadas.
                </p>
            </a>

            <!-- Copias de Seguridad (Backup) -->
            <a href="{{ route('sistema.backup.index') }}" class="bg-white dark:bg-slate-800/90 rounded-md border border-slate-300 dark:border-slate-700 shadow-sm p-4 hover:border-emerald-500 dark:hover:border-emerald-400 hover:ring-1 hover:ring-emerald-500 transition-all flex flex-col group">
                <div class="flex items-center space-x-3 mb-2">
                    <div class="p-2 bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 rounded text-emerald-600 dark:text-emerald-400 group-hover:bg-emerald-600 group-hover:border-emerald-600 group-hover:text-white transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                        </svg>
                    </div>
                    <h3 class="font-bold text-[11px] text-slate-800 dark:text-slate-100 uppercase tracking-wider group-hover:text-emerald-600 dark:group-hover:text-emerald-400 transition-colors">Copias de Seguridad</h3>
                </div>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                    Descarga de la base de datos completa en archivo ZIP y restauración con resguardo preventivo automático.
                </p>
            </a>

        </div>
    </div>
</x-app-layout>
