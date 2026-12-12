<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CreditoController;
use App\Http\Controllers\UbicacionController;
use App\Http\Controllers\SucursalController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\PresentacionController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\PuntoVentaController;
use App\Http\Controllers\FacturacionController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// 0. Consulta Pública Rápida de Estado de Cuenta por DNI (sin login, protegida con CSRF + throttle + CSP)
Route::get('/consulta', [\App\Http\Controllers\ConsultaPublicaController::class, 'index'])
    ->name('consulta.publica.index');
Route::post('/consulta', [\App\Http\Controllers\ConsultaPublicaController::class, 'buscar'])
    ->middleware('throttle:20,1')
    ->name('consulta.publica.buscar');
Route::post('/consulta/enviar-mail', [\App\Http\Controllers\ConsultaPublicaController::class, 'enviarMail'])
    ->middleware('throttle:6,1')
    ->name('consulta.publica.enviar-mail');

// 1. La Raíz (Dashboard)
Route::get('/', function () {
    return view('dashboard');
})->middleware(['auth'])->name('dashboard');

// ⚠️ Protegido con 'auth': depende de la sesión del usuario (sucursal activa + permiso 'cambiar-sucursal').
Route::post('/cambiar-sucursal', [SucursalController::class, 'updateGlobal'])
    ->name('sucursal.update.global')
    ->middleware('auth');

// Alias de retrocompatibilidad para vistas y componentes heredados
Route::match(['get', 'post'], '/cambiar-sucursal-alias', [SucursalController::class, 'updateGlobal'])
    ->name('cambiar.sucursal')
    ->middleware('auth');

Route::middleware('auth')->group(function () {

    // --- MÓDULO CLIENTES ---
    Route::prefix('clientes')->group(function () {
        Route::get('/', [ClienteController::class, 'index'])->name('clientes.index');
        Route::get('/buscar', [ClienteController::class, 'buscar'])->name('clientes.buscar');
        Route::get('/nuevo', [ClienteController::class, 'create'])->name('clientes.create');
        Route::post('/', [ClienteController::class, 'store'])->name('clientes.store');
        Route::get('/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
        Route::get('/{cliente}/editar', [ClienteController::class, 'edit'])->name('clientes.edit');
        Route::get('/{cliente}/estado-cuenta', [ClienteController::class, 'estadoCuenta'])->name('clientes.estado-cuenta');
        Route::put('/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
        Route::delete('/{cliente}', [ClienteController::class, 'destroy'])->name('clientes.destroy');
        Route::post('/{cliente}/novedades', [ClienteController::class, 'storeNovedad'])->name('clientes.novedades.store');
        Route::post('/{cliente}/ctacte/cobrar', [ClienteController::class, 'cobrarCuentaCorriente'])->name('clientes.ctacte.cobrar');
        Route::post('/{cliente}/consultar-bcra', [ClienteController::class, 'consultarBcra'])->name('clientes.consultar-bcra');
        // ❌ DESHABILITADAS: ClienteController no implementa creditos() ni movimientos() (HTTP 500).
        // Reemplazadas funcionalmente por 'clientes.show' y 'clientes.estado-cuenta'.
        // Route::get('/{cliente}/creditos', [ClienteController::class, 'creditos'])->name('clientes.creditos');
        // Route::get('/{cliente}/movimientos', [ClienteController::class, 'movimientos'])->name('clientes.movimientos');
    });

    // --- MÓDULO CRÉDITOS ---
    Route::prefix('creditos')->group(function () {
        // ⚠️ RUTAS ESTÁTICAS PRIMERO (Evita que "nuevo" sea tomado como ID)
        Route::get('/', [CreditoController::class, 'index'])->name('creditos.index');
        Route::get('/nuevo', [CreditoController::class, 'create'])->name('creditos.create');
        Route::post('/', [CreditoController::class, 'store'])->name('creditos.store');
        Route::post('/refinanciar', [CreditoController::class, 'refinanciar'])->name('creditos.refinanciar');

        // ⚠️ RUTAS CON PARÁMETRO {credito} DESPUÉS
        Route::get('/{credito}', [CreditoController::class, 'show'])->name('creditos.show');
        // ❌ DESHABILITADAS: CreditoController no implementa edit()/update()/destroy() (HTTP 500).
        // Un crédito se edita vía 'creditos.pagar' (pago de cuota) y se anula vía lote/rendición.
        // Route::get('/{credito}/editar', [CreditoController::class, 'edit'])->name('creditos.edit');
        // Route::put('/{credito}', [CreditoController::class, 'update'])->name('creditos.update');
        // Route::delete('/{credito}', [CreditoController::class, 'destroy'])->name('creditos.destroy');
        
        // Corregido: Se quitó el prefijo duplicado "/creditos/" adentro del grupo
        Route::get('/{credito}/pagare', [CreditoController::class, 'imprimirPagare'])->name('creditos.pagare');
        
        // ❌ DESHABILITADAS: no existen cuotas()/showCuota()/editCuota()/updateCuota() en CreditoController (HTTP 500).
        // La cobranza se resuelve con 'creditos.pagar' y el detalle con 'creditos.show'.
        // Route::get('/{credito}/cuotas', [CreditoController::class, 'cuotas'])->name('creditos.cuotas');
        // Route::get('/{credito}/cuotas/{cuota}', [CreditoController::class, 'showCuota'])->name('creditos.cuotas.show');
        // Route::get('/{credito}/cuotas/{cuota}/editar', [CreditoController::class, 'editCuota'])->name('creditos.cuotas.edit');
        // Route::put('/{credito}/cuotas/{cuota}', [CreditoController::class, 'updateCuota'])->name('creditos.cuotas.update');
        Route::post('/{cuota}/pagar', [CreditoController::class, 'pagarCuota'])->name('creditos.pagar');
        Route::post('/cuotas/{cuota}/anular-pago', [CreditoController::class, 'anularPago'])->name('creditos.cuotas.anular-pago');
        Route::post('/{credito}/transferir', [CreditoController::class, 'transferir'])->name('creditos.transferir');
        Route::post('/{credito}/mover-presentacion', [CreditoController::class, 'moverPresentacion'])->name('creditos.mover-presentacion');
        Route::delete('/{credito}/anular', [CreditoController::class, 'anularCredito'])->name('creditos.anular');
    });

    // --- MÓDULO SISTEMA ---
    Route::prefix('sistema')->group(function () {
        Route::get('/', function () {
            $stockFallbackCfg = \App\Services\StockFallbackService::getConfig();
            return view('sistema.index', compact('stockFallbackCfg'));
        })->name('sistema.index');
        Route::post('/stock-fallback/toggle', function (\Illuminate\Http\Request $request) {
            $user = auth()->user();
            if (!$user || !in_array($user->role, ['admin', 'superuser'], true)) {
                return back()->with('error', 'Solo administradores pueden modificar la regla provisoria de stock.');
            }
            $nuevoEstado = !\App\Services\StockFallbackService::isEnabled();
            \App\Services\StockFallbackService::setEnabled($nuevoEstado, $user->name ?? $user->username ?? 'Admin');
            return back()->with('success', $nuevoEstado
                ? '✓ Regla provisoria ACTIVADA: las ventas sin stock en Antártida ahora descuentan automáticamente de San Martín.'
                : '✓ Regla provisoria DESACTIVADA: Antártida vuelve a usar únicamente su propio stock.');
        })->name('sistema.stock-fallback.toggle');
        Route::resource('usuarios', UserController::class);
        Route::resource('permisos', PermisoController::class);
        // ✅ ABM completo de sucursales (SucursalController implementa index/create/store/show/edit/update/destroy).
        Route::resource('sucursales', SucursalController::class)->names('sistema.sucursales');
        // Presentaciones: el controlador solo implementa index() + cambiar().
        // Se reemplaza Route::resource() (que generaba create/store/show/edit/update/destroy → HTTP 500)
        // por una ruta explícita de listado. El cambio de lote es POST y se declara ANTES del listado.
        Route::post('/presentaciones/cambiar', [PresentacionController::class, 'cambiar'])->name('sistema.presentaciones.cambiar');
        Route::get('/presentaciones', [PresentacionController::class, 'index'])->name('sistema.presentaciones.index');
        // ❌ DESHABILITADA: SucursalController no implementa cambiar() (HTTP 500);
        // el cambio de sucursal activa se hace con 'sucursal.update.global' (POST /cambiar-sucursal).
        // Route::get('/sucursales/{sucursal}/cambiar', [SucursalController::class, 'cambiar'])->name('sucursales.cambiar');

        // Auditoría del sistema
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('sistema.auditoria.index');
        Route::post('/auditoria/{audit}/rollback', [AuditoriaController::class, 'rollback'])->name('sistema.auditoria.rollback');

        // Configuración de Impresoras y Monitor Local (por puesto)
        Route::get('/impresion', [\App\Http\Controllers\SistemaImpresionController::class, 'index'])->name('sistema.impresion.index');
        Route::get('/impresion/descargar-monitor', [\App\Http\Controllers\SistemaImpresionController::class, 'descargarMonitor'])->name('sistema.impresion.descargar-monitor');

        // Configuración de Correo (Gmail SMTP) para envío de facturas PDF
        Route::get('/correo', [\App\Http\Controllers\SistemaCorreoController::class, 'index'])->name('sistema.correo.index');
        Route::post('/correo', [\App\Http\Controllers\SistemaCorreoController::class, 'update'])->name('sistema.correo.update');
        Route::post('/correo/probar', [\App\Http\Controllers\SistemaCorreoController::class, 'probar'])->name('sistema.correo.probar');

        // Zonas geográficas (provincias y localidades) — vista consolidada
        Route::get('/ubicaciones', [UbicacionController::class, 'index'])->name('sistema.ubicaciones.index');
        Route::post('/ubicaciones/provincias', [UbicacionController::class, 'storeProvincia'])->name('sistema.ubicaciones.provincias.store');
        Route::put('/ubicaciones/provincias/{provincia}', [UbicacionController::class, 'updateProvincia'])->name('sistema.ubicaciones.provincias.update');
        Route::delete('/ubicaciones/provincias/{provincia}', [UbicacionController::class, 'destroyProvincia'])->name('sistema.ubicaciones.provincias.destroy');
        Route::post('/ubicaciones/localidades', [UbicacionController::class, 'storeLocalidad'])->name('sistema.ubicaciones.localidades.store');
        Route::put('/ubicaciones/localidades/{localidad}', [UbicacionController::class, 'updateLocalidad'])->name('sistema.ubicaciones.localidades.update');
        Route::delete('/ubicaciones/localidades/{localidad}', [UbicacionController::class, 'destroyLocalidad'])->name('sistema.ubicaciones.localidades.destroy');

        // Copias de Seguridad (Backup y Restauración)
        Route::get('/backup', [BackupController::class, 'index'])->name('sistema.backup.index');
        Route::post('/backup/generar', [BackupController::class, 'generate'])->name('sistema.backup.generate');
        Route::get('/backup/{filename}/descargar', [BackupController::class, 'download'])->name('sistema.backup.download');
        Route::post('/backup/restaurar', [BackupController::class, 'restore'])->name('sistema.backup.restore');
        Route::delete('/backup/{filename}', [BackupController::class, 'destroy'])->name('sistema.backup.destroy');

        // Medios de Pago (ABM y gestión consolidada)
        Route::get('/medios-pago', [\App\Http\Controllers\MedioPagoController::class, 'index'])->name('sistema.medios-pago.index');
        Route::get('/medios-pago/crear', [\App\Http\Controllers\MedioPagoController::class, 'create'])->name('sistema.medios-pago.create');
        Route::post('/medios-pago', [\App\Http\Controllers\MedioPagoController::class, 'store'])->name('sistema.medios-pago.store');
        Route::get('/medios-pago/{medioPago}/editar', [\App\Http\Controllers\MedioPagoController::class, 'edit'])->name('sistema.medios-pago.edit');
        Route::put('/medios-pago/{medioPago}', [\App\Http\Controllers\MedioPagoController::class, 'update'])->name('sistema.medios-pago.update');
        Route::match(['post', 'patch'], '/medios-pago/{medioPago}/toggle-activo', [\App\Http\Controllers\MedioPagoController::class, 'toggleActivo'])->name('sistema.medios-pago.toggle-activo');
        Route::delete('/medios-pago/{medioPago}', [\App\Http\Controllers\MedioPagoController::class, 'destroy'])->name('sistema.medios-pago.destroy');

        // Puntos de Venta y Facturación Híbrida (Hasar 2G / ARCA WSFE)
        Route::get('/puntos-venta/activos-sucursal', [PuntoVentaController::class, 'activosPorSucursal'])->name('sistema.puntos-venta.activos-sucursal');
        Route::post('/puntos-venta/seleccionar-terminal', [PuntoVentaController::class, 'seleccionarTerminal'])->name('sistema.puntos-venta.seleccionar-terminal');
        Route::post('/puntos-venta/{puntoVenta}/probar-arca', [PuntoVentaController::class, 'probarHomologacion'])->name('sistema.puntos-venta.probar-arca');
        Route::get('/puntos-venta/{puntoVenta}/descargar-config', [PuntoVentaController::class, 'descargarConfig'])->name('sistema.puntos-venta.descargar-config');
        Route::resource('puntos-venta', PuntoVentaController::class)->parameters(['puntos-venta' => 'puntoVenta'])->names('sistema.puntos-venta');

        // Estados Bancarios (Códigos de retorno / rechazo BTF y Banco del Chubut)
        Route::get('/estados-banco', [\App\Http\Controllers\EstadoBancoController::class, 'index'])->name('sistema.estados-banco.index');
        Route::post('/estados-banco', [\App\Http\Controllers\EstadoBancoController::class, 'store'])->name('sistema.estados-banco.store');
        Route::put('/estados-banco/{estadoBanco}', [\App\Http\Controllers\EstadoBancoController::class, 'update'])->name('sistema.estados-banco.update');
        Route::delete('/estados-banco/{estadoBanco}', [\App\Http\Controllers\EstadoBancoController::class, 'destroy'])->name('sistema.estados-banco.destroy');

        // Condiciones de IVA (AFIP / ARCA)
        Route::get('/condiciones-iva', [\App\Http\Controllers\CondicionIvaController::class, 'index'])->name('sistema.condiciones-iva.index');
        Route::post('/condiciones-iva', [\App\Http\Controllers\CondicionIvaController::class, 'store'])->name('sistema.condiciones-iva.store');
        Route::put('/condiciones-iva/{condicionIva}', [\App\Http\Controllers\CondicionIvaController::class, 'update'])->name('sistema.condiciones-iva.update');
        Route::delete('/condiciones-iva/{condicionIva}', [\App\Http\Controllers\CondicionIvaController::class, 'destroy'])->name('sistema.condiciones-iva.destroy');

        // Comentarios / Novedades de Clientes (ABM centralizado)
        Route::get('/comentarios-clientes', [\App\Http\Controllers\ClienteComentarioController::class, 'index'])->name('sistema.comentarios-clientes.index');
        Route::post('/comentarios-clientes', [\App\Http\Controllers\ClienteComentarioController::class, 'store'])->name('sistema.comentarios-clientes.store');
        Route::put('/comentarios-clientes/{comentario}', [\App\Http\Controllers\ClienteComentarioController::class, 'update'])->name('sistema.comentarios-clientes.update');
        Route::delete('/comentarios-clientes/{comentario}', [\App\Http\Controllers\ClienteComentarioController::class, 'destroy'])->name('sistema.comentarios-clientes.destroy');

        // Listado histórico de Devoluciones Bancarias (TDF / Chubut)
        Route::get('/devoluciones-banco', [\App\Http\Controllers\DevolucionBancoListadoController::class, 'index'])->name('sistema.devoluciones-banco.index');

        // Informe Completo de Clientes para Excel (.xlsx / .csv) con selector Chubut / TDF / Todos
        Route::get('/informe-clientes', [\App\Http\Controllers\InformeClientesController::class, 'index'])->name('sistema.informe-clientes.index');
        Route::get('/informe-clientes/exportar', [\App\Http\Controllers\InformeClientesController::class, 'exportar'])->name('sistema.informe-clientes.exportar');
    });

    // --- PERFIL DE USUARIO ---
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // --- MÓDULO CATÁLOGO Y STOCK DE PRODUCTOS ---
    Route::prefix('productos')->group(function () {
        Route::get('/', [\App\Http\Controllers\ProductoController::class, 'index'])->name('productos.index');
        Route::get('/nuevo', [\App\Http\Controllers\ProductoController::class, 'create'])->name('productos.create');
        Route::post('/', [\App\Http\Controllers\ProductoController::class, 'store'])->name('productos.store');
        Route::get('/traslado', [\App\Http\Controllers\StockMovimientoController::class, 'trasladoForm'])->name('productos.traslado');
        Route::post('/traslado', [\App\Http\Controllers\StockMovimientoController::class, 'trasladoStore'])->name('productos.traslado.store');
        Route::get('/buscar-traslado', [\App\Http\Controllers\StockMovimientoController::class, 'buscarParaTraslado'])->name('productos.buscar.traslado');
        Route::post('/verificar-stock-traslado', [\App\Http\Controllers\StockMovimientoController::class, 'verificarStock'])->name('productos.verificar.stock.traslado');
        Route::get('/buscar-por-proveedor', [\App\Http\Controllers\ProductoController::class, 'buscarPorProveedor'])->name('productos.buscar-por-proveedor');
        Route::get('/verificar-codigo', [\App\Http\Controllers\ProductoController::class, 'verificarCodigo'])->name('productos.verificar-codigo');
        Route::post('/ingreso-mercaderia', [\App\Http\Controllers\ProductoController::class, 'ingresoMercaderiaRapido'])->name('productos.ingreso-mercaderia');
        Route::post('/ingreso-stock-rapido', [\App\Http\Controllers\ProductoController::class, 'ingresoStockRapido'])->name('productos.ingreso-stock-rapido');
        Route::get('/movimientos', [\App\Http\Controllers\StockMovimientoController::class, 'index'])->name('productos.movimientos');
        Route::get('/etiquetas-lote', [\App\Http\Controllers\ProductoController::class, 'imprimirEtiquetasLote'])->name('productos.etiquetas.lote');
        Route::get('/{producto}', [\App\Http\Controllers\ProductoController::class, 'show'])->name('productos.show');
        Route::get('/{producto}/editar', [\App\Http\Controllers\ProductoController::class, 'edit'])->name('productos.edit');
        Route::put('/{producto}', [\App\Http\Controllers\ProductoController::class, 'update'])->name('productos.update');
        Route::delete('/{producto}', [\App\Http\Controllers\ProductoController::class, 'destroy'])->name('productos.destroy');
        Route::post('/{producto}/ajuste', [\App\Http\Controllers\ProductoController::class, 'ajusteStock'])->name('productos.ajuste');
        Route::post('/{producto}/recuento', [\App\Http\Controllers\ProductoController::class, 'recuentoStock'])->name('productos.recuento');
        Route::get('/{producto}/historial-movimientos', [\App\Http\Controllers\ProductoController::class, 'historialMovimientos'])->name('productos.historial-movimientos');
        Route::post('/{producto}/traslado', [\App\Http\Controllers\ProductoController::class, 'trasladarStock'])->name('productos.trasladar');
        Route::get('/{producto}/etiqueta', [\App\Http\Controllers\ProductoController::class, 'imprimirEtiqueta'])->name('productos.etiqueta');
    });

    // --- MÓDULO MOVIMIENTOS DE STOCK ---
    Route::get('/stock/movimientos', [\App\Http\Controllers\StockMovimientoController::class, 'index'])->name('stock.movimientos');

    // --- MÓDULO MÓVIL INDEPENDIENTE: ESCÁNER DE CÁMARA Y TRASLADOS ENTRE SUCURSALES ---
    Route::prefix('movil/traslados')->group(function () {
        Route::get('/', [\App\Http\Controllers\MovilTrasladoController::class, 'index'])->name('movil.traslados.index');
        Route::get('/buscar', [\App\Http\Controllers\MovilTrasladoController::class, 'buscar'])->name('movil.traslados.buscar');
        Route::post('/aprobar', [\App\Http\Controllers\MovilTrasladoController::class, 'aprobar'])->name('movil.traslados.aprobar');
        Route::post('/deshacer', [\App\Http\Controllers\MovilTrasladoController::class, 'deshacer'])->name('movil.traslados.deshacer');
    });

    // --- MÓDULO CATEGORÍAS Y SUBCATEGORÍAS ---
    Route::prefix('categorias')->group(function () {
        Route::get('/', [\App\Http\Controllers\ProductoCategoriaController::class, 'index'])->name('categorias.index');
        Route::post('/', [\App\Http\Controllers\ProductoCategoriaController::class, 'store'])->name('categorias.store');
        Route::put('/{categoria}', [\App\Http\Controllers\ProductoCategoriaController::class, 'update'])->name('categorias.update');
        Route::delete('/{categoria}', [\App\Http\Controllers\ProductoCategoriaController::class, 'destroy'])->name('categorias.destroy');

        // Subcategorías Globales (independientes de categorías)
        Route::post('/subcategorias', [\App\Http\Controllers\ProductoCategoriaController::class, 'storeSubcategoriaGlobal'])->name('subcategorias.store');
        Route::post('/subcategorias/global', [\App\Http\Controllers\ProductoCategoriaController::class, 'storeSubcategoriaGlobal']);
        Route::put('/subcategorias/{subcategoria}', [\App\Http\Controllers\ProductoCategoriaController::class, 'updateSubcategoriaGlobal'])->name('subcategorias.update');
        Route::delete('/subcategorias/{subcategoria}', [\App\Http\Controllers\ProductoCategoriaController::class, 'destroySubcategoria'])->name('subcategorias.destroy');
        Route::get('/subcategorias/json', [\App\Http\Controllers\ProductoCategoriaController::class, 'getAllSubcategoriasJson'])->name('subcategorias.json');

        // Compatibilidad con endpoints previos
        Route::post('/{categoria}/subcategorias', [\App\Http\Controllers\ProductoCategoriaController::class, 'storeSubcategoria'])->name('categorias.subcategorias.store');
        Route::delete('/{categoria}/subcategorias/{subcategoria}', [\App\Http\Controllers\ProductoCategoriaController::class, 'destroySubcategoria'])->name('categorias.subcategorias.destroy');
        Route::get('/{categoria}/subcategorias/json', [\App\Http\Controllers\ProductoCategoriaController::class, 'getSubcategorias'])->name('categorias.subcategorias.json');
    });

    // --- MÓDULO PROVEEDORES (ABM) ---
    Route::resource('proveedores', \App\Http\Controllers\ProveedorController::class)->parameters(['proveedores' => 'proveedor']);

    // --- MÓDULO REMITOS DE PROVEEDORES (RECEPCIÓN DE MERCADERÍA) ---
    Route::get('/remitos', [\App\Http\Controllers\RemitoProveedorController::class, 'index'])->name('remitos.index');
    Route::get('/remitos/nuevo', [\App\Http\Controllers\RemitoProveedorController::class, 'create'])->name('remitos.create');
    Route::post('/remitos', [\App\Http\Controllers\RemitoProveedorController::class, 'store'])->name('remitos.store');
    Route::get('/remitos/buscar-productos', [\App\Http\Controllers\RemitoProveedorController::class, 'buscarProductos'])->name('remitos.buscar-productos');
    Route::post('/remitos/crear-producto-rapido', [\App\Http\Controllers\RemitoProveedorController::class, 'crearProductoRapido'])->name('remitos.crear-producto-rapido');
    Route::get('/remitos/{remito}', [\App\Http\Controllers\RemitoProveedorController::class, 'show'])->name('remitos.show');
    Route::post('/remitos/{remito}/agregar-items', [\App\Http\Controllers\RemitoProveedorController::class, 'agregarItems'])->name('remitos.agregar-items');

    // --- MÓDULO VENTAS / PUNTO DE VENTA (POS) & FACTURACIÓN ---
    Route::get('/ventas', [\App\Http\Controllers\VentaController::class, 'index'])->name('ventas.index');
    Route::get('/ventas/crear', [\App\Http\Controllers\VentaController::class, 'create'])->name('ventas.create');
    Route::post('/ventas', [\App\Http\Controllers\VentaController::class, 'store'])->name('ventas.store');
    Route::post('/ventas/cambio-directo', [\App\Http\Controllers\VentaController::class, 'cambioDirecto'])->name('ventas.cambio-directo');
    Route::get('/ventas/buscar-producto', [\App\Http\Controllers\VentaController::class, 'buscarProducto'])->name('ventas.buscar-producto');
    Route::post('/ventas/ajuste-recuento-rapido', [\App\Http\Controllers\VentaController::class, 'ajusteRecuentoRapido'])->name('ventas.ajuste-recuento-rapido');
    Route::get('/ventas/clientes/{cliente}/info-credito', [\App\Http\Controllers\VentaController::class, 'infoCreditoCliente'])->name('ventas.cliente-info-credito');
    Route::post('/ventas/clientes/{cliente}/actualizar-limite', [\App\Http\Controllers\VentaController::class, 'actualizarLimiteCliente'])->name('ventas.cliente-actualizar-limite');
    Route::post('/ventas/clientes/{cliente}/comentarios', [\App\Http\Controllers\VentaController::class, 'agregarComentarioCliente'])->name('ventas.cliente-agregar-comentario');
    Route::get('/ventas/{venta}', [\App\Http\Controllers\VentaController::class, 'show'])->name('ventas.show');
    Route::get('/ventas/{venta}/imprimir', [\App\Http\Controllers\VentaController::class, 'imprimir'])->name('ventas.imprimir');
    Route::get('/ventas/{venta}/hasar-payload', [\App\Http\Controllers\VentaController::class, 'hasarPayload'])->name('ventas.hasar-payload');
    Route::post('/ventas/{venta}/confirmar-emision-hasar', [\App\Http\Controllers\VentaController::class, 'confirmarEmisionHasar'])->name('ventas.confirmar-emision-hasar');
    Route::post('/ventas/{venta}/anular', [\App\Http\Controllers\VentaController::class, 'anular'])->name('ventas.anular');
    Route::post('/ventas/{venta}/devolver', [\App\Http\Controllers\VentaController::class, 'devolver'])->name('ventas.devolver');
    Route::post('/ventas/{venta}/cambiar-medio-pago', [\App\Http\Controllers\VentaController::class, 'cambiarMedioPago'])->name('ventas.cambiar-medio-pago');
    Route::post('/ventas/{venta}/reasignar-facturar-arca', [\App\Http\Controllers\VentaController::class, 'reasignarYFacturarArca'])->name('ventas.reasignar-facturar-arca');
    Route::post('/ventas/{venta}/enviar-email', [\App\Http\Controllers\VentaController::class, 'enviarEmail'])->name('ventas.enviar-email');
    Route::post('/ventas/{venta}/facturar-remito', [\App\Http\Controllers\VentaController::class, 'facturarRemito'])->name('ventas.facturar-remito');

    // --- FACTURACIÓN ELECTRÓNICA DIGITAL ARCA (WSAA + WSFEv1) ---
    Route::post('/facturacion/emitir-digital', [FacturacionController::class, 'emitirDigital'])->name('facturacion.emitir-digital');
    Route::post('/facturacion/consultar-ultimo', [FacturacionController::class, 'consultarUltimo'])->name('facturacion.consultar-ultimo');

    // --- MÓDULO RECIBOS DE COBRANZA / CUENTA CORRIENTE ---
    Route::get('/recibos', [\App\Http\Controllers\ReciboController::class, 'index'])->name('recibos.index');

    // --- MÓDULO ENVÍOS Y DEVOLUCIONES BANCARIAS (BTF / BANCO DEL CHUBUT) ---
    Route::prefix('bancos/envios')->group(function () {
        Route::get('/', [\App\Http\Controllers\DebitoBancarioController::class, 'index'])->name('bancos.envios.index');
        Route::post('/generar', [\App\Http\Controllers\DebitoBancarioController::class, 'generar'])->name('bancos.envios.generar');
        Route::get('/{envio}', [\App\Http\Controllers\DebitoBancarioController::class, 'show'])->name('bancos.envios.show');
        Route::post('/{envio}/confirmar', [\App\Http\Controllers\DebitoBancarioController::class, 'confirmar'])->name('bancos.envios.confirmar');
        Route::delete('/{envio}', [\App\Http\Controllers\DebitoBancarioController::class, 'destroy'])->name('bancos.envios.destroy');
        Route::get('/{envio}/archivo-bancario', [\App\Http\Controllers\DebitoBancarioController::class, 'exportarBancario'])->name('bancos.envios.archivo-bancario');
        Route::get('/{envio}/nota-presentacion', [\App\Http\Controllers\DebitoBancarioController::class, 'notaPresentacion'])->name('bancos.envios.nota-presentacion');
        Route::get('/{envio}/exportar', [\App\Http\Controllers\DebitoBancarioController::class, 'exportarCsv'])->name('bancos.envios.exportar');
        Route::post('/{envio}/importar-devolucion', [\App\Http\Controllers\DebitoBancarioController::class, 'importarDevolucion'])->name('bancos.envios.importar-devolucion');
        Route::post('/{envio}/items/{item}/resultado', [\App\Http\Controllers\DebitoBancarioController::class, 'imputarItem'])->name('bancos.envios.item.resultado');
        Route::delete('/{envio}/items/{item}', [\App\Http\Controllers\DebitoBancarioController::class, 'destroyItem'])->name('bancos.envios.item.destroy');
    });
    Route::get('/recibos/nuevo', [\App\Http\Controllers\ReciboController::class, 'create'])->name('recibos.create');
    Route::post('/recibos', [\App\Http\Controllers\ReciboController::class, 'store'])->name('recibos.store');
    Route::get('/recibos/{recibo}', [\App\Http\Controllers\ReciboController::class, 'show'])->name('recibos.show');
    Route::get('/recibos/{recibo}/imprimir', [\App\Http\Controllers\ReciboController::class, 'imprimir'])->name('recibos.imprimir');
    Route::post('/recibos/{recibo}/anular', [\App\Http\Controllers\ReciboController::class, 'anular'])->name('recibos.anular');

    // --- MÓDULO CONTROL DE CAJA / TURNOS & CIERRE Z ---
    Route::redirect('/caja', '/cajas');
    Route::prefix('cajas')->group(function () {
        Route::get('/', [\App\Http\Controllers\CajaController::class, 'index'])->name('cajas.index');
        Route::get('/estado-actual', [\App\Http\Controllers\CajaController::class, 'estadoActual'])->name('cajas.estado-actual');
        Route::post('/abrir', [\App\Http\Controllers\CajaController::class, 'abrir'])->name('cajas.abrir');
        Route::post('/cerrar-anterior-y-abrir', [\App\Http\Controllers\CajaController::class, 'cerrarAnteriorYAbrir'])->name('cajas.cerrar-anterior-y-abrir');
        Route::get('/reportes/historico-medios', [\App\Http\Controllers\CajaController::class, 'historicoMedios'])->name('cajas.historico-medios');
        Route::get('/{caja}', [\App\Http\Controllers\CajaController::class, 'show'])->name('cajas.show');
        Route::get('/{caja}/cerrar', [\App\Http\Controllers\CajaController::class, 'cerrarForm'])->name('cajas.cerrar');
        Route::post('/{caja}/cerrar', [\App\Http\Controllers\CajaController::class, 'cerrar'])->name('cajas.cerrar.store');
        Route::post('/{caja}/cierre-z-hasar', [\App\Http\Controllers\CajaController::class, 'registrarCierreZHasar'])->name('cajas.cierre-z-hasar');
        Route::get('/{caja}/comprobante', [\App\Http\Controllers\CajaController::class, 'comprobante'])->name('cajas.comprobante');
        Route::post('/{caja}/movimientos', [\App\Http\Controllers\CajaController::class, 'storeMovimiento'])->name('cajas.movimientos.store');
        Route::get('/{caja}/movimientos', [\App\Http\Controllers\CajaController::class, 'movimientosJson'])->name('cajas.movimientos.json');
    });

    // --- MÓDULO MÉTRICAS BI / TABLERO DE CONTROL (POWERBI STYLE) ---
    Route::get('/metricas', [\App\Http\Controllers\MetricasController::class, 'index'])->name('metricas.index');
    Route::get('/metricas/exportar', [\App\Http\Controllers\MetricasController::class, 'index'])->name('metricas.exportar');
});

require __DIR__.'/auth.php';