<?php

namespace App\Http\Controllers;

use App\Models\Venta;
use App\Models\VentaItem;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\ProductoStock;
use App\Models\ProductoMovimiento;
use App\Models\Credito;
use App\Models\Cuota;
use App\Models\Presentacion;
use App\Models\Sucursal;
use App\Models\SucursalIndice;
use App\Models\Provincia;
use App\Models\CajaSesion;
use App\Models\CajaMovimiento;
use App\Models\PuntoVenta;
use App\Services\ArcaWsfeService;
use App\Services\StockFallbackService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class VentaController extends Controller
{
    /**
     * Normaliza el porcentaje de interés para visualización (ej: 6.0 para 6%).
     * En la BD puede estar guardado como decimal rate (0.06) o porcentaje directo (6.00 / 15.00).
     */
    public static function normalizarPorcentajeInteres(?Presentacion $presentacion): float
    {
        if (!$presentacion) {
            return 0.0;
        }
        $raw = (float) $presentacion->interes_credito;
        if ($raw > 0 && $raw < 1) {
            return round($raw * 100, 2);
        }
        return round($raw, 2);
    }

    /**
     * Normaliza el factor multiplicador de interés (ej: 0.06 para 6%).
     */
    public static function normalizarFactorInteres(?Presentacion $presentacion): float
    {
        if (!$presentacion) {
            return 0.0;
        }
        $raw = (float) $presentacion->interes_credito;
        if ($raw > 0 && $raw < 1) {
            return $raw;
        }
        return round($raw / 100, 4);
    }

    /**
     * Financiación con interés escalonado por cuota.
     * Con "primera cuota sin interés" (default):
     *   1 pago  => 0%
     *   N pagos => tasa * (N - 1)   (ej: 6% -> 2c=6%, 3c=12%, 4c=18%)
     * Sin el beneficio: N pagos => tasa * N
     *   total       = monto * (1 + tasa * tramos)
     *   valor_cuota = total / N
     */
    public static function calcularFinanciacion(float $monto, float $factorInteres, int $cuotas, bool $primeraSinInteres = true): array
    {
        $cuotas = max(1, $cuotas);
        $tramos = $primeraSinInteres ? $cuotas - 1 : $cuotas;
        $factorEfectivo = $factorInteres * $tramos;
        $recargo = round($monto * $factorEfectivo, 2);
        $total = round($monto + $recargo, 2);

        return [
            'factor'      => $factorEfectivo,
            'recargo'     => $recargo,
            'total'       => $total,
            'valor_cuota' => round($total / $cuotas, 2),
        ];
    }

    /**
     * Listado histórico de ventas con click-to-sort, filtros de sucursal, fechas y buscador.
     */
    public function index(Request $request)
    {
        $sucursales = Sucursal::orderBy('nombre')->get();
        $sucursalActiva = config('app.sucursal_activa') ?? Sucursal::first();
        $provinciaActivaId = $sucursalActiva?->id_provincia ?? 2;
        $provinciaActivaNombre = $provinciaActivaId === 2 ? 'Tierra del Fuego' : 'Chubut';

        $query = Venta::with(['sucursal', 'cliente', 'credito', 'usuario', 'items']);

        // 1. Filtro por Sucursal o Jurisdicción Provincial
        $filtroSucursal = $request->get('sucursal');
        if ($filtroSucursal === 'all') {
            // Mostrar todas sin filtrar jurisdicción
        } elseif ($filtroSucursal && str_starts_with($filtroSucursal, 'provincia_')) {
            $provId = (int) str_replace('provincia_', '', $filtroSucursal);
            $query->porProvincia($provId);
        } elseif ($filtroSucursal && is_numeric($filtroSucursal)) {
            $query->porSucursal((int) $filtroSucursal);
        } else {
            // Por defecto: provincia de la sucursal activa
            $query->porProvincia($provinciaActivaId);
        }

        // 2. Buscador por comprobante, cliente o DNI
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('comprobante', 'LIKE', "%{$search}%")
                  ->orWhere('cliente_nombre', 'LIKE', "%{$search}%")
                  ->orWhere('cliente_documento', 'LIKE', "%{$search}%")
                  ->orWhereHas('cliente', function ($qCli) use ($search) {
                      $qCli->where('nombre', 'LIKE', "%{$search}%")
                           ->orWhere('dni', 'LIKE', "%{$search}%");
                  });
            });
        }

        // 3. Filtro por medio de pago
        if ($request->filled('medio_pago') && $request->medio_pago !== 'all') {
            $query->where('medio_pago', $request->medio_pago);
        }

        // 4. Filtro por tipo de comprobante
        if ($request->filled('tipo_comprobante') && $request->tipo_comprobante !== 'all') {
            $query->where('tipo_comprobante', $request->tipo_comprobante);
        }

        // 5. Filtro por estado
        if ($request->filled('estado') && $request->estado !== 'all') {
            $query->where('estado', $request->estado);
        }

        // 5. Filtro por fecha desde / hasta
        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        // 6. Click-to-Sort (conforme a .agents/rules/table_sorting.md)
        $sortableColumns = [
            'fecha'       => 'ventas.fecha',
            'comprobante' => 'ventas.comprobante',
            'cliente'     => 'ventas.cliente_nombre',
            'sucursal'    => 'ventas.id_sucursal',
            'medio_pago'  => 'ventas.medio_pago',
            'total'       => 'ventas.total',
            'estado'      => 'ventas.estado',
        ];

        $sort = $request->get('sort', 'fecha');
        $direction = strtolower($request->get('direction', 'desc'));

        if (!array_key_exists($sort, $sortableColumns)) {
            $sort = 'fecha';
        }
        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        $orderByCol = $sortableColumns[$sort];
        $query->orderBy($orderByCol, $direction);

        // Orden secundario determinista
        if ($orderByCol !== 'ventas.id') {
            $query->orderBy('ventas.id', 'desc');
        }

        // Exportación CSV / Excel (con todos los filtros aplicados)
        if ($request->get('export') === 'csv' || $request->get('export') === 'excel') {
            return $this->exportarCsv(clone $query);
        }

        // 7. KPIs de la consulta y del día
        $hoy = Carbon::today();
        $mesInicio = Carbon::now()->startOfMonth();

        $kpisQuery = clone $query;
        $totalFiltrado = (float) $kpisQuery->sum('total');
        $cantidadFiltrada = $kpisQuery->count();

        // Totales globales de la sucursal activa (excluye anuladas, presupuestos, remitos y notas de crédito)
        $facturadoHoy = (float) Venta::where('id_sucursal', $sucursalActiva?->id)
            ->whereDate('fecha', $hoy)
            ->where('estado', 'completada')
            ->whereNotIn('tipo_comprobante', ['PRESUPUESTO', 'REMITO', 'NOTA_CREDITO', 'NOTA_CREDITO_A', 'NOTA_CREDITO_B', 'NOTA_CREDITO_C'])
            ->sum('total');

        $facturadoMes = (float) Venta::where('id_sucursal', $sucursalActiva?->id)
            ->whereDate('fecha', '>=', $mesInicio)
            ->where('estado', 'completada')
            ->whereNotIn('tipo_comprobante', ['PRESUPUESTO', 'REMITO', 'NOTA_CREDITO', 'NOTA_CREDITO_A', 'NOTA_CREDITO_B', 'NOTA_CREDITO_C'])
            ->sum('total');

        $ventas = $query->paginate(20)->withQueryString();

        return view('ventas.index', compact(
            'ventas',
            'sucursales',
            'sucursalActiva',
            'provinciaActivaId',
            'provinciaActivaNombre',
            'filtroSucursal',
            'sort',
            'direction',
            'totalFiltrado',
            'cantidadFiltrada',
            'facturadoHoy',
            'facturadoMes'
        ));
    }

    /**
     * Punto de Venta (POS) & Facturación rápida.
     */
    public function create(Request $request)
    {
        $sucursalActiva = config('app.sucursal_activa') ?? Sucursal::first();
        $sucursalId = $sucursalActiva?->id ?? 1;

        $esTdf = $sucursalActiva ? $sucursalActiva->isTdf() : true;
        $esChubut = $sucursalActiva ? $sucursalActiva->isChubut() : false;

        // Cliente preseleccionado si viene redirigido desde el módulo de clientes o créditos
        $clienteInicial = null;
        $clienteId = $request->get('id_cliente') ?? $request->get('cliente_id');
        if ($clienteId) {
            $clienteInicial = Cliente::find($clienteId);
        }
        $medioPagoInicial = $request->get('medio_pago', $esTdf ? 'efectivo' : 'credito_personal');

        // Presentación activa para la sucursal y su tasa de interés vigente normalizada (ej: 6.0%)
        $presentacion = Presentacion::activaParaSucursal($sucursalId);
        $tasaInteresCredito = self::normalizarPorcentajeInteres($presentacion);

        // En Chubut / Trelew (o producto genérico para ventas sin stock físico)
        $productoGenerico = Producto::where('id', 9233)
            ->orWhere('codigo', '1')
            ->orWhere('codigo_barra', '1')
            ->first();

        // En caso de que no exista producto genérico por seed anterior, se crea o se toma el primero disponible
        if (!$productoGenerico) {
            $productoGenerico = Producto::firstOrCreate(
                ['codigo' => 'VARIOS'],
                [
                    'codigo_barra' => '1',
                    'descripcion' => 'VARIOS - ARTICULO GENERICO',
                    'precio_costo' => 0,
                    'precio_venta' => 1,
                    'controla_stock' => false,
                    'activo' => true,
                    'categoria_id' => null,
                    'subcategoria_id' => null,
                ]
            );
        }

        $esTdf = $sucursalActiva ? $sucursalActiva->isTdf() : true;
        $esChubut = $sucursalActiva ? $sucursalActiva->isChubut() : false;

        // Estado del Control de Caja para la sucursal activa
        $cajaActiva = CajaSesion::activaParaSucursal($sucursalId);
        $requiereCierreAnterior = $cajaActiva && !$cajaActiva->esDeHoy();
        $totalesCajaActiva = $cajaActiva ? $cajaActiva->calcularTotales() : [];
        // Medios de pago activos para el mostrador
        $mediosPago = \App\Models\MedioPago::activos()->get();

        // Carga opcional de presupuesto existente (completo o selección parcial de artículos) respetando precios congelados
        $presupuestoInicial = null;
        if ($request->filled('presupuesto_id')) {
            $presupuestoModel = Venta::with(['items.producto', 'cliente'])->find($request->presupuesto_id);
            if ($presupuestoModel && $presupuestoModel->isPresupuesto() && $presupuestoModel->estado !== 'anulada') {
                $clienteInicial = $clienteInicial ?: $presupuestoModel->cliente;
                $resumenPresup = $presupuestoModel->resumenFacturacionPresupuesto();
                $selInput = $request->input('sel', []);
                $haySeleccion = is_array($selInput) && count($selInput) > 0;
                $tieneDescGeneral = ((float) $presupuestoModel->descuento > 0 && (float) $presupuestoModel->subtotal > 0);
                $pctDescGeneral = (float) ($resumenPresup['porcentaje_descuento_general'] ?? 0);

                // Stock vigente en la sucursal activa para los productos del presupuesto
                $prodIdsPresup = $presupuestoModel->items->pluck('id_producto')->filter()->unique()->values()->all();
                $stocksSucursal = !empty($prodIdsPresup)
                    ? ProductoStock::where('sucursal_id', $sucursalId)
                        ->whereIn('producto_id', $prodIdsPresup)
                        ->pluck('stock', 'producto_id')
                        ->all()
                    : [];

                $itemsCargados = [];
                foreach ($presupuestoModel->items as $it) {
                    $yaFact = (float) ($resumenPresup['cant_facturada_por_item'][$it->id] ?? 0.0);
                    $cantPendiente = max(0.0, round((float) $it->cantidad - $yaFact, 2));
                    if ($cantPendiente <= 0.001) {
                        continue;
                    }

                    if ($haySeleccion) {
                        if (!array_key_exists((string) $it->id, $selInput) && !array_key_exists((int) $it->id, $selInput)) {
                            continue;
                        }
                        $cantPedida = round((float) ($selInput[$it->id] ?? $selInput[(string) $it->id] ?? 0), 2);
                        if ($cantPedida <= 0) {
                            continue;
                        }
                        $cantACargar = min($cantPendiente, $cantPedida);
                    } else {
                        $cantACargar = $cantPendiente;
                    }

                    $precioNetoPresup = $presupuestoModel->precioNetoPresupuestadoItem($it);
                    if ($tieneDescGeneral) {
                        // Consolidar el precio unitario neto presupuestado (incluye desc. individual + desc. general proporcional)
                        // para que tanto en facturación parcial como completa el precio por unidad sea exacto e inalterable.
                        $precioUnitCargar = $precioNetoPresup;
                        $descPorcCargar = 0.0;
                    } else {
                        // Sin descuento general: mantener precio unitario y % descuento individual del presupuesto exactos.
                        $precioUnitCargar = (float) $it->precio_unitario;
                        $descPorcCargar = (float) ($it->descuento_porcentaje ?? 0);
                    }

                    $stockActual = $it->id_producto ? (float) ($stocksSucursal[$it->id_producto] ?? 0) : 0.0;
                    $controlaStock = (bool) ($it->producto?->controla_stock ?? false);
                    $precioCatalogoActual = $it->producto ? (float) $it->producto->precio_venta : (float) $it->precio_unitario;

                    $itemsCargados[] = [
                        'id_presupuesto_item'      => $it->id,
                        'id_producto'              => $it->id_producto,
                        'codigo'                   => $it->codigo_producto ?? $it->producto?->codigo,
                        'codigo_producto'          => $it->codigo_producto,
                        'codigo_barra'             => $it->producto?->codigo_barra ?? $it->codigo_producto,
                        'descripcion'              => $it->descripcion,
                        'cantidad'                 => $cantACargar,
                        'cantidad_max_presupuesto' => $cantPendiente,
                        'precio_unitario'          => $precioUnitCargar,
                        'descuento_porcentaje'     => $descPorcCargar,
                        'precio_presupuesto_neto'  => $precioNetoPresup,
                        'precio_lista_presupuesto' => (float) $it->precio_unitario,
                        'desc_item_presupuesto'    => (float) ($it->descuento_porcentaje ?? 0),
                        'precio_catalogo_actual'   => $precioCatalogoActual,
                        'controla_stock'           => $controlaStock,
                        'stock'                    => $stockActual,
                        'desde_presupuesto'        => true,
                        'subtotal'                 => round($cantACargar * $precioNetoPresup, 2),
                    ];
                }

                if (!empty($itemsCargados)) {
                    $presupuestoInicial = [
                        'id'                           => $presupuestoModel->id,
                        'comprobante'                  => $presupuestoModel->comprobante,
                        'fecha'                        => $presupuestoModel->fecha ? $presupuestoModel->fecha->format('d/m/Y H:i') : '',
                        'total_original'               => (float) $presupuestoModel->total,
                        'descuento_general'            => (float) $presupuestoModel->descuento,
                        'porcentaje_descuento_general' => $pctDescGeneral,
                        'tiene_descuento_general'      => $tieneDescGeneral,
                        'es_parcial'                   => $haySeleccion,
                        'items'                        => $itemsCargados,
                    ];
                }
            }
        }

        $sucursalRespaldo = StockFallbackService::getSucursalRespaldoPara($sucursalActiva);
        $stockRespaldoNombre = $sucursalRespaldo?->nombre;

        if ($presupuestoInicial && $sucursalRespaldo && !empty($presupuestoInicial['items'])) {
            $pIds = array_values(array_filter(array_column($presupuestoInicial['items'], 'id_producto')));
            $mapaResp = StockFallbackService::obtenerStockRespaldoMapa($sucursalActiva, $pIds);
            foreach ($presupuestoInicial['items'] as &$pItem) {
                $pid = $pItem['id_producto'] ?? null;
                $pItem['stock_respaldo'] = $pid ? (float) ($mapaResp[$pid] ?? 0) : 0.0;
            }
            unset($pItem);
        }

        return view('ventas.create', compact(
            'sucursalActiva',
            'presentacion',
            'tasaInteresCredito',
            'productoGenerico',
            'esTdf',
            'esChubut',
            'cajaActiva',
            'requiereCierreAnterior',
            'totalesCajaActiva',
            'mediosPago',
            'clienteInicial',
            'medioPagoInicial',
            'presupuestoInicial',
            'stockRespaldoNombre'
        ));
    }

    /**
     * API JSON: Búsqueda rápida de productos por código de barra, código o nombre con stock de la sucursal.
     */
    public function buscarProducto(Request $request)
    {
        $term = trim($request->get('q', ''));
        if (strlen($term) < 1) {
            return response()->json([]);
        }

        $sucursalId = (int) ($request->get('sucursal_id') ?? config('app.sucursal_activa.id') ?? 1);
        $sucursalObj = Sucursal::find($sucursalId);
        $sucursalRespaldo = StockFallbackService::getSucursalRespaldoPara($sucursalObj);

        // 1. Coincidencia exacta por código de barra (prioridad máxima para lectores ópticos)
        $exactBarcode = Producto::with(['stocks' => function ($q) use ($sucursalId) {
            $q->where('sucursal_id', $sucursalId);
        }])
        ->where('activo', true)
        ->where(function ($q) use ($term) {
            $q->where('codigo_barra', $term)
              ->orWhere('codigo', $term);
        })
        ->first();

        if ($exactBarcode) {
            $stockVal = (float) ($exactBarcode->stocks->first()?->stock ?? 0);
            $stockRespaldo = 0.0;
            if ($sucursalRespaldo && $exactBarcode->controla_stock) {
                $mapaResp = StockFallbackService::obtenerStockRespaldoMapa($sucursalObj, [$exactBarcode->id]);
                $stockRespaldo = (float) ($mapaResp[$exactBarcode->id] ?? 0.0);
            }
            return response()->json([
                'exact' => true,
                'producto' => [
                    'id'                => $exactBarcode->id,
                    'codigo'            => $exactBarcode->codigo,
                    'codigo_barra'      => $exactBarcode->codigo_barra,
                    'descripcion'       => $exactBarcode->descripcion,
                    'precio_venta'      => (float) $exactBarcode->precio_venta,
                    'controla_stock'    => (bool) $exactBarcode->controla_stock,
                    'stock'             => $stockVal,
                    'stock_respaldo'    => $stockRespaldo,
                    'respaldo_sucursal' => $sucursalRespaldo?->nombre,
                ]
            ]);
        }

        // 2. Búsqueda por similitud (código o descripción)
        $productos = Producto::with(['stocks' => function ($q) use ($sucursalId) {
            $q->where('sucursal_id', $sucursalId);
        }])
        ->where('activo', true)
        ->where(function ($q) use ($term) {
            $q->where('codigo_barra', 'LIKE', "%{$term}%")
              ->orWhere('codigo', 'LIKE', "%{$term}%")
              ->orWhere('descripcion', 'LIKE', "%{$term}%");
        })
        ->orderByRaw("CASE WHEN descripcion LIKE ? THEN 1 WHEN codigo LIKE ? THEN 2 ELSE 3 END", ["{$term}%", "{$term}%"])
        ->limit(20)
        ->get();

        $mapaRespaldo = $sucursalRespaldo
            ? StockFallbackService::obtenerStockRespaldoMapa($sucursalObj, $productos->pluck('id')->all())
            : [];

        $items = $productos->map(function ($p) use ($mapaRespaldo, $sucursalRespaldo) {
            return [
                'id'                => $p->id,
                'codigo'            => $p->codigo,
                'codigo_barra'      => $p->codigo_barra,
                'descripcion'       => $p->descripcion,
                'precio_venta'      => (float) $p->precio_venta,
                'controla_stock'    => (bool) $p->controla_stock,
                'stock'             => (float) ($p->stocks->first()?->stock ?? 0),
                'stock_respaldo'    => ($sucursalRespaldo && $p->controla_stock) ? (float) ($mapaRespaldo[$p->id] ?? 0.0) : 0.0,
                'respaldo_sucursal' => $sucursalRespaldo?->nombre,
            ];
        });

        return response()->json([
            'exact' => false,
            'productos' => $items,
        ]);
    }

    /**
     * API JSON: Corrección rápida de stock por recuento físico en mostrador previo a facturación.
     */
    public function ajusteRecuentoRapido(Request $request)
    {
        $validated = $request->validate([
            'id_producto' => 'required|exists:productos,id',
            'id_sucursal' => 'nullable|exists:sucursales,id',
            'cantidad'    => 'required|numeric|min:0.01',
            'motivo'      => 'nullable|string|max:255',
        ]);

        $sucursalId = (int) ($validated['id_sucursal'] ?? config('app.sucursal_activa.id') ?? auth()->user()->id_sucursal ?? 1);
        $sucursal = Sucursal::findOrFail($sucursalId);
        $producto = Producto::findOrFail($validated['id_producto']);

        if (!$producto->controla_stock) {
            return response()->json([
                'success'     => true,
                'message'     => 'El artículo no controla stock.',
                'nuevo_stock' => 9999,
                'producto'    => [
                    'id'             => $producto->id,
                    'codigo'         => $producto->codigo,
                    'codigo_barra'   => $producto->codigo_barra,
                    'descripcion'    => $producto->descripcion,
                    'precio_venta'   => (float) $producto->precio_venta,
                    'controla_stock' => false,
                    'stock'          => 9999,
                ],
            ]);
        }

        $cantidad = (float) $validated['cantidad'];
        $motivo = $validated['motivo'] ?? 'Recuento físico previo a facturación en mostrador';

        try {
            // Asentar corrección atómica de stock en la sucursal activa con auditoría
            $producto->ajustarStock(
                $sucursalId,
                'correccion',
                $cantidad,
                $motivo,
                auth()->id(),
                'RECUENTO-POS',
                "Recuento físico de mostrador en {$sucursal->nombre} previo a venta."
            );

            // Obtener stock actualizado
            $stockRow = ProductoStock::where('producto_id', $producto->id)
                ->where('sucursal_id', $sucursalId)
                ->first();

            $nuevoStock = (float) ($stockRow?->stock ?? 0);

            return response()->json([
                'success'     => true,
                'message'     => "Se ingresaron {$cantidad} unidades por recuento físico en {$sucursal->nombre}.",
                'nuevo_stock' => $nuevoStock,
                'producto'    => [
                    'id'             => $producto->id,
                    'codigo'         => $producto->codigo,
                    'codigo_barra'   => $producto->codigo_barra,
                    'descripcion'    => $producto->descripcion,
                    'precio_venta'   => (float) $producto->precio_venta,
                    'controla_stock' => true,
                    'stock'          => $nuevoStock,
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'error'   => 'Error al registrar el recuento físico: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * API JSON: Consulta y validación de estado crediticio del cliente + simulación de cuotas (1 a 4).
     */
    public function infoCreditoCliente(Request $request, Cliente $cliente)
    {
        $monto = (float) $request->get('monto', 0);
        $sucursalId = (int) ($request->get('sucursal_id') ?? config('app.sucursal_activa.id') ?? $cliente->id_sucursal ?? 1);

        // Estado crediticio calculado (mora, suspensión, deudas y límites)
        $estado = $cliente->estadoCrediticio($monto);

        // Lote/presentación activa de la sucursal para determinar el interés
        $presentacion = Presentacion::activaParaSucursal($sucursalId);
        $tasaInteres = self::normalizarPorcentajeInteres($presentacion);
        $factorInteres = self::normalizarFactorInteres($presentacion);

        // Cuotas dinámicas (1 hasta max_cuotas del cliente, tope 12) con interés escalonado según la configuración del lote
        $primeraSinInteres = (bool) ($presentacion?->primera_cuota_sin_interes ?? true);
        $maxCuotasCliente = max(1, min(12, (int) ($estado['max_cuotas'] ?? 4)));
        $cuotas = [];
        for ($i = 1; $i <= $maxCuotasCliente; $i++) {
            $calc = self::calcularFinanciacion($monto, $factorInteres, $i, $primeraSinInteres);
            $cuotas[$i] = [
                'cantidad'           => $i,
                'valor_cuota'        => $calc['valor_cuota'],
                'total_financiado'   => $calc['total'],
                'recargo'            => $calc['recargo'],
                'porcentaje_interes' => round($tasaInteres * ($primeraSinInteres ? $i - 1 : $i), 2),
                'habilitada'         => $i <= $maxCuotasCliente,
            ];
        }

        // Resumen financiero unificado de cuotas (Deuda total, atrasado, este mes, total a pagar y próximos 3 meses)
        $resumenCuotas = $cliente->calcularResumenCuotas($sucursalId);

        // Novedades ordenadas con la más reciente encima
        $novedades = $cliente->novedades()
            ->latest()
            ->take(50)
            ->get()
            ->map(function ($n) {
                return [
                    'id'             => $n->id,
                    'fecha'          => $n->created_at ? $n->created_at->format('d/m/Y') : '',
                    'fecha_hora'     => $n->created_at ? $n->created_at->format('d/m/Y H:i') : '',
                    'usuario_nombre' => $n->usuario_nombre ?? 'Operador',
                    'mensaje'        => $n->mensaje,
                ];
            });

        $limiteActual = (float) ($cliente->limite_efectivo ?? $cliente->limite ?? 0);

        return response()->json([
            'cliente' => [
                'id'              => $cliente->id,
                'nombre'          => $cliente->nombre,
                'dni'             => $cliente->dni,
                'cuit'            => $cliente->cuit,
                'nro_cuenta'      => $cliente->nro_cuenta,
                'sucursal'        => $cliente->sucursal?->nombre ?? 'N/A',
                'limite'          => $limiteActual,
                'limite_efectivo' => $limiteActual,
                'saldo'           => (float) ($cliente->saldo ?? 0),
                'deuda_ctacte'    => (float) $cliente->deuda_cuenta_corriente,
                'saldo_a_favor'   => (float) ($cliente->saldo_a_favor ?? 0),
            ],
            'estado_crediticio'    => $estado,
            'resumen_cuotas'       => $resumenCuotas,
            'detalle_compras'      => [
                'deuda_total'            => $resumenCuotas['deuda_total'],
                'total_adeudado'         => $resumenCuotas['deuda_total'],
                'atrasado'               => $resumenCuotas['atrasado'],
                'este_mes'               => $resumenCuotas['este_mes'],
                'total_a_pagar'          => $resumenCuotas['total_a_pagar'],
                'pendiente_cobro'        => $resumenCuotas['total_a_pagar'],
                'total_proximos_3_meses' => $resumenCuotas['total_proximos_3_meses'],
                'mora_vencido'           => $resumenCuotas['atrasado'],
                'limite_disponible'      => (float) $estado['limite_disponible'],
                'limite_total'           => $limiteActual,
            ],
            'proximos_vencimientos'=> array_values($resumenCuotas['proximos_meses']),
            'novedades'            => $novedades,
            'tasa_interes'         => $tasaInteres,
            'presentacion'         => [
                'id'      => $presentacion?->id,
                'numero'  => $presentacion?->numero,
                'abierta' => (bool) ($presentacion && is_null($presentacion->fecha_fin)),
            ],
            'simulacion_cuotas'    => $cuotas,
        ]);
    }

    /**
     * Actualiza el límite de crédito del cliente desde el modal de facturación.
     */
    public function actualizarLimiteCliente(Request $request, Cliente $cliente)
    {
        $validated = $request->validate([
            'limite' => 'required|numeric|min:0',
        ]);

        $nuevoLimite = round((float) $validated['limite'], 2);
        $limiteAnterior = (float) ($cliente->limite_efectivo ?? $cliente->limite ?? 0);

        $cliente->update([
            'limite' => $nuevoLimite,
        ]);

        // Mantener sincronizada cualquier fila auto-referenciada heredada en cliente_autorizados
        DB::table('cliente_autorizados')
            ->where('id_titular', $cliente->id)
            ->where('id_autorizado', $cliente->id)
            ->update(['limite_aut' => $nuevoLimite]);

        $user = auth()->user();
        $userName = $user?->name ?? 'Operador';

        $cliente->novedades()->create([
            'user_id'        => $user?->id,
            'usuario_nombre' => $userName,
            'mensaje'        => "Límite modificado de $" . number_format($limiteAnterior, 2, ',', '.') . " a $" . number_format($nuevoLimite, 2, ',', '.') . " por {$userName} en Facturador.",
            'origen_accion'  => 'pos_limite',
        ]);

        return response()->json([
            'success'      => true,
            'mensaje'      => 'Límite de crédito actualizado correctamente.',
            'nuevo_limite' => $nuevoLimite,
        ]);
    }

    /**
     * Agrega un nuevo comentario/novedad al legajo del cliente desde el modal de facturación.
     */
    public function agregarComentarioCliente(Request $request, Cliente $cliente)
    {
        $validated = $request->validate([
            'mensaje' => 'required|string|max:1000',
        ]);

        $user = auth()->user();
        $userName = $user?->name ?? 'Operador';

        $novedad = $cliente->novedades()->create([
            'user_id'        => $user?->id,
            'usuario_nombre' => $userName,
            'mensaje'        => trim($validated['mensaje']),
            'origen_accion'  => 'pos_comentario',
        ]);

        return response()->json([
            'success' => true,
            'mensaje' => 'Comentario registrado en el legajo.',
            'novedad' => [
                'id'             => $novedad->id,
                'fecha'          => $novedad->created_at ? $novedad->created_at->format('d/m/Y') : date('d/m/Y'),
                'fecha_hora'     => $novedad->created_at ? $novedad->created_at->format('d/m/Y H:i') : date('d/m/Y H:i'),
                'usuario_nombre' => $userName,
                'mensaje'        => $novedad->mensaje,
            ]
        ]);
    }

    /**
     * Procesamiento transaccional de la Venta (facturación, rebaja de stock y generación de crédito si aplica).
     */
    public function store(Request $request)
    {
        // Normalizar tipos en el request para evitar fallos cuando llegan enteros desde JSON (DNI, códigos de barras, etc.)
        $input = $request->all();
        if (isset($input['cliente_documento']) && $input['cliente_documento'] !== null) {
            $input['cliente_documento'] = (string) $input['cliente_documento'];
        }
        if (isset($input['cliente_nombre']) && $input['cliente_nombre'] !== null) {
            $input['cliente_nombre'] = (string) $input['cliente_nombre'];
        }
        if (isset($input['items']) && is_array($input['items'])) {
            foreach ($input['items'] as &$item) {
                if (isset($item['codigo_producto']) && $item['codigo_producto'] !== null) {
                    $item['codigo_producto'] = (string) $item['codigo_producto'];
                }
                if (isset($item['descripcion']) && $item['descripcion'] !== null) {
                    $item['descripcion'] = (string) $item['descripcion'];
                }
            }
            unset($item);
        }
        $request->replace($input);

        try {
            $validated = $request->validate([
                'id_sucursal'             => 'nullable|exists:sucursales,id',
                'id_cliente'              => 'nullable|exists:clientes,id',
                'cliente_nombre'          => 'nullable|string|max:191',
                'cliente_documento'       => 'nullable|string|max:50',
                'tipo_comprobante'        => 'nullable|string|in:FACTURA_B,FACTURA_A,FACTURA_C,REMITO,PRESUPUESTO,NOTA_CREDITO,NOTA_CREDITO_B,NOTA_CREDITO_A,factura_b,factura_a,factura_c,remito,presupuesto,nota_credito,nota_credito_b,nota_credito_a',
                'medio_pago'              => 'nullable|string|max:50',
                'pagos'                   => 'nullable|array',
                'pagos.*.id_medio_pago'   => 'nullable',
                'pagos.*.medio_pago'      => 'nullable|string|max:50',
                'pagos.*.nombre'          => 'nullable|string|max:100',
                'pagos.*.monto'           => 'nullable|numeric|min:0.01',
                'pagos.*.cupon'           => 'nullable|string|max:100',
                'numero_cupon'            => 'nullable|string|max:100',
                'cupon'                   => 'nullable|string|max:100',
                'descuento'               => 'nullable|numeric|min:0',
                'cuotas'                  => 'nullable|integer|min:1|max:12',
                'autorizado_vendedor'     => 'nullable|boolean',
                'auto_ajustar_stock'      => 'nullable|boolean',
                'observaciones'           => 'nullable|string|max:1000',
                'id_presupuesto_origen'   => 'nullable|integer|exists:ventas,id',
                'items'                   => 'required|array|min:1',
                'items.*.descripcion'          => 'required|string|max:255',
                'items.*.cantidad'             => 'required|numeric|min:0.01',
                'items.*.precio_unitario'      => 'required|numeric|min:0',
                'items.*.descuento_porcentaje' => 'nullable|numeric|min:0|max:100',
                'items.*.id_producto'          => 'nullable|exists:productos,id',
                'items.*.codigo_producto'      => 'nullable|string|max:50',
                'items.*.id_presupuesto_item'  => 'nullable|integer',
                'hasar_ticket_numero'          => 'nullable|integer',
                'hasar_pv_numero'              => 'nullable|integer',
                'condicion_iva_receptor'       => 'nullable|integer|in:1,4,5,6,13,15,16',
            ]);
        } catch (ValidationException $ve) {
            $firstError = collect($ve->errors())->flatten()->first() ?? 'Datos de la venta inválidos.';
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'error'   => $firstError,
                    'message' => $firstError,
                    'errors'  => $ve->errors(),
                ], 422);
            }
            throw $ve;
        }

        $sucursalId = $validated['id_sucursal'] ?? config('app.sucursal_activa.id') ?? auth()->user()->id_sucursal ?? 1;
        $sucursal = Sucursal::findOrFail($sucursalId);
        $user = auth()->user();

        $tipoCbtePrev = strtoupper((string) ($validated['tipo_comprobante'] ?? 'FACTURA_B'));
        $esPresupuestoPrev = ($tipoCbtePrev === 'PRESUPUESTO');
        $esNotaCreditoPrev = in_array($tipoCbtePrev, ['NOTA_CREDITO', 'NOTA_CREDITO_B', 'NOTA_CREDITO_A', 'NOTA_CREDITO_C'], true);

        // Verificación estricta de Apertura y Control de Caja (los Presupuestos no mueven caja y pueden emitirse siempre)
        $cajaActiva = CajaSesion::activaParaSucursal($sucursalId);
        if (!$esPresupuestoPrev) {
            if (!$cajaActiva) {
                $msg = 'No hay una caja abierta para esta sucursal. Debe realizar la Apertura de Caja antes de emitir la primera factura.';
                if ($request->wantsJson()) {
                    return response()->json(['error' => $msg, 'requiere_apertura' => true], 422);
                }
                return back()->with('error', $msg);
            }

            if (!$cajaActiva->esDeHoy()) {
                $fechaAperturaStr = $cajaActiva->fecha_apertura->format('d/m/Y');
                $msg = "La caja abierta pertenece a una jornada anterior ({$fechaAperturaStr}). Debe realizar el Cierre Z de la jornada previa e ingresar el dinero antes de continuar facturando.";
                if ($request->wantsJson()) {
                    return response()->json([
                        'error' => $msg,
                        'requiere_cierre_anterior' => true,
                        'caja_anterior_id' => $cajaActiva->id
                    ], 422);
                }
                return back()->with('error', $msg);
            }
        }

        // Cálculo de subtotal a partir de los renglones (neto de descuentos por ítem / promos)
        $subtotal = 0;
        foreach ($validated['items'] as $item) {
            $cant = (float) $item['cantidad'];
            $unitario = (float) $item['precio_unitario'];
            $descPorc = max(0, min(100, (float) ($item['descuento_porcentaje'] ?? 0)));
            $descMonto = round($cant * $unitario * ($descPorc / 100), 2);
            $subtotal += max(0, round(($cant * $unitario) - $descMonto, 2));
        }
        $subtotal = round($subtotal, 2);

        if ($subtotal <= 0) {
            if ($request->wantsJson()) {
                return response()->json(['error' => 'El total de la venta debe ser mayor a cero.'], 422);
            }
            return back()->with('error', 'El total de la venta debe ser mayor a cero.');
        }

        // Procesar lista de medios de pago (soporte unificado multipago y trazabilidad de cupones)
        $pagosInput = $request->input('pagos');
        $pagosLista = [];
        $cuponesArray = [];
        $cuponInput = $request->input('numero_cupon') ?? $request->input('cupon') ?? null;
        if (!empty($cuponInput)) {
            $cuponesArray[] = trim((string) $cuponInput);
        }

        if (!empty($pagosInput) && is_array($pagosInput)) {
            foreach ($pagosInput as $p) {
                $pMonto = (float) ($p['monto'] ?? 0);
                if ($pMonto <= 0) continue;
                $pMedio = $p['medio_pago'] ?? 'efectivo';
                $pModel = \App\Models\MedioPago::where('codigo', $pMedio)->orWhere('id', $p['id_medio_pago'] ?? 0)->first();
                $pCupon = trim((string) ($p['cupon'] ?? ''));
                if ($pCupon !== '') {
                    $cuponesArray[] = $pCupon;
                }
                $pagosLista[] = [
                    'id_medio_pago' => $pModel?->id ?? ($p['id_medio_pago'] ?? null),
                    'medio_pago'    => $pModel?->codigo ?? $pMedio,
                    'nombre'        => $p['nombre'] ?? $pModel?->nombre ?? ucwords(str_replace('_', ' ', $pMedio)),
                    'monto'         => $pMonto,
                    'cupon'         => $pCupon ?: null,
                    'tipo_base'     => $pModel?->tipo_base ?? 'efectivo',
                ];
            }
        }

        $numeroCuponFinal = !empty($cuponesArray) ? implode(', ', array_unique($cuponesArray)) : null;

        if ($esPresupuestoPrev) {
            $medioPago = 'presupuesto';
            $idMedioPago = null;
            $medioPagoModel = null;
            $esCreditoPersonal = false;
            $pagosLista = [];
        } elseif (count($pagosLista) > 1) {
            $medioPago = 'multipago';
            $idMedioPago = null;
            $medioPagoModel = null;
            $esCreditoPersonal = collect($pagosLista)->contains(fn($p) => ($p['medio_pago'] === 'credito_personal' || ($p['tipo_base'] ?? '') === 'credito'));
        } elseif (count($pagosLista) === 1) {
            $medioPago = $pagosLista[0]['medio_pago'];
            $idMedioPago = $pagosLista[0]['id_medio_pago'];
            $medioPagoModel = \App\Models\MedioPago::find($idMedioPago) ?? \App\Models\MedioPago::where('codigo', $medioPago)->first();
            $esCreditoPersonal = ($medioPago === 'credito_personal' || $medioPagoModel?->tipo_base === 'credito');
        } else {
            $medioPago = $validated['medio_pago'] ?? 'efectivo';
            $medioPagoModel = \App\Models\MedioPago::where('codigo', $medioPago)->first();
            $idMedioPago = $medioPagoModel?->id;
            $esCreditoPersonal = ($medioPago === 'credito_personal' || $medioPagoModel?->tipo_base === 'credito');
            $pagosLista = [
                [
                    'id_medio_pago' => $idMedioPago,
                    'medio_pago'    => $medioPago,
                    'nombre'        => $medioPagoModel?->nombre ?? ucwords(str_replace('_', ' ', $medioPago)),
                    'monto'         => 0, // Se actualizará al total final
                    'cupon'         => $numeroCuponFinal,
                    'tipo_base'     => $medioPagoModel?->tipo_base ?? 'efectivo',
                ]
            ];
        }

        $cliente = null;
        $credito = null;
        $recargoFinanciacion = 0;
        $cuotasNum = 1;
        $valorCuotaRef = $subtotal;

        // Detectar uso de Saldo a Favor y Cuenta Corriente en la lista de pagos
        $montoSaldoAFavor = round(collect($pagosLista)->sum(function ($p) {
            return (($p['medio_pago'] ?? '') === 'saldo_a_favor' || ($p['tipo_base'] ?? '') === 'saldo_favor')
                ? (float) ($p['monto'] ?? 0)
                : 0.0;
        }), 2);

        $montoCuentaCorriente = round(collect($pagosLista)->sum(function ($p) {
            return (($p['medio_pago'] ?? '') === 'cuenta_corriente' || ($p['tipo_base'] ?? '') === 'ctacte')
                ? (float) ($p['monto'] ?? 0)
                : 0.0;
        }), 2);
        $esCuentaCorriente = ($montoCuentaCorriente > 0 || $medioPago === 'cuenta_corriente' || $medioPagoModel?->tipo_base === 'ctacte');

        $descuentoManualPrev = max(0, round((float) ($request->input('descuento', 0)), 2));

        // Monto cubierto por otros medios que NO son crédito personal (ej: Saldo a Favor, Efectivo parcial, etc.)
        $montoOtrosNoCredito = round(collect($pagosLista)->sum(function ($p) {
            return (($p['medio_pago'] ?? '') !== 'credito_personal' && ($p['tipo_base'] ?? '') !== 'credito')
                ? (float) ($p['monto'] ?? 0)
                : 0.0;
        }), 2);

        // Validar Saldo a Favor si fue utilizado como medio de pago (total o parcial)
        if ($montoSaldoAFavor > 0 && !$esPresupuestoPrev && !$esNotaCreditoPrev) {
            if (empty($validated['id_cliente'])) {
                $msg = 'Para aplicar Saldo a Favor debe seleccionar un cliente registrado.';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }
            $cliente = Cliente::findOrFail($validated['id_cliente']);
            $disponibleFavor = round((float) ($cliente->saldo_a_favor ?? 0), 2);
            if ($montoSaldoAFavor > ($disponibleFavor + 0.01)) {
                $msg = 'El importe aplicado de Saldo a Favor ($ ' . number_format($montoSaldoAFavor, 2, ',', '.') . ') supera el saldo disponible del cliente ($ ' . number_format($disponibleFavor, 2, ',', '.') . ').';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }
        }

        $montoBaseCredito = max(0, round($subtotal - $descuentoManualPrev - ($esCreditoPersonal && $montoOtrosNoCredito > 0 ? $montoOtrosNoCredito : 0), 2));

        // Validaciones estrictas si el medio de pago es Crédito Personal
        if ($esCreditoPersonal) {
            if (empty($validated['id_cliente'])) {
                $msg = 'Para abonar con Crédito Personal debe seleccionar un cliente registrado (no Consumidor Final).';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }

            $cliente = $cliente ?: Cliente::findOrFail($validated['id_cliente']);
            $cuotasNum = (int) ($validated['cuotas'] ?? 1);

            // 1. Verificación de Lote / Presentación abierta
            $presentacion = Presentacion::activaParaSucursal($sucursal->id);
            if (!$presentacion || $presentacion->fecha_fin !== null) {
                $msg = 'No hay una presentación (lote) abierta para la sucursal actual para asentar créditos.';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }

            // 2. Verificación de salud crediticia (mora, suspensión, límite y cuotas) sobre el saldo efectivamente financiado
            $autorizadoVendedor = filter_var($request->input('autorizado_vendedor', false), FILTER_VALIDATE_BOOLEAN);
            $estadoCred = $cliente->estadoCrediticio($montoBaseCredito);
            if (!$estadoCred['habilitado']) {
                if (!$autorizadoVendedor) {
                    $motivo = implode(' ', $estadoCred['motivos_bloqueo']);
                    $msg = "No se puede otorgar el crédito: {$motivo}";
                    return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
                }
            }

            if (!$autorizadoVendedor && $cuotasNum > $estadoCred['max_cuotas']) {
                $msg = "La cantidad de cuotas ({$cuotasNum}) supera el máximo permitido para el cliente ({$estadoCred['max_cuotas']}).";
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }

            // Interés escalonado según el lote sobre el importe realmente financiado a crédito personal
            $cuotasNum = max(1, $cuotasNum);
            $calc = self::calcularFinanciacion(
                $montoBaseCredito,
                self::normalizarFactorInteres($presentacion),
                $cuotasNum,
                (bool) ($presentacion->primera_cuota_sin_interes ?? true)
            );
            $recargoFinanciacion = $calc['recargo'];
            $valorCuotaRef = $calc['valor_cuota'];
        } else {
            $autorizadoVendedor = false;
            $estadoCred = null;
            if (!$cliente && !empty($validated['id_cliente'])) {
                $cliente = Cliente::find($validated['id_cliente']);
            }
        }

        $descuentoMedio = 0;
        if (!$esCreditoPersonal && $medioPagoModel) {
            if ($medioPagoModel->descuento_porcentaje > 0) {
                $descuentoMedio = round($subtotal * ((float)$medioPagoModel->descuento_porcentaje / 100), 2);
            }
        }

        $descuentoManual = max(0, round((float) ($request->input('descuento', 0)), 2));
        $descuentoTotal = min($subtotal, round($descuentoMedio + $descuentoManual, 2));

        // Regla de negocio: SIEMPRE se factura únicamente el importe de los productos (neto de descuentos).
        // El interés de financiación del crédito personal se cobra aparte (en las cuotas/banco y figura en el Pagaré), NO se factura.
        $totalFinal = max(0, round($subtotal - $descuentoTotal, 2));

        // Si la venta fue 100% Saldo a Favor o Cuenta Corriente con monto <= 0 en pagosLista, ajustar monto antes de la transacción
        if (count($pagosLista) === 1 && $pagosLista[0]['monto'] <= 0) {
            $pagosLista[0]['monto'] = $totalFinal;
            if (($pagosLista[0]['medio_pago'] ?? '') === 'saldo_a_favor' || ($pagosLista[0]['tipo_base'] ?? '') === 'saldo_favor') {
                $montoSaldoAFavor = $totalFinal;
            }
            if (($pagosLista[0]['medio_pago'] ?? '') === 'cuenta_corriente' || ($pagosLista[0]['tipo_base'] ?? '') === 'ctacte') {
                $montoCuentaCorriente = $totalFinal;
            }
        }

        // Validar Cuenta Corriente si se utilizó (requiere cliente registrado y respeta límite consolidado salvo autorización)
        if ($montoCuentaCorriente > 0 && !$esPresupuestoPrev && !$esNotaCreditoPrev) {
            if (!$cliente && !empty($validated['id_cliente'])) {
                $cliente = Cliente::find($validated['id_cliente']);
            }
            if (!$cliente) {
                $msg = 'Para cargar una venta en Cuenta Corriente debe seleccionar un cliente registrado.';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }
            $autorizadoCtaCte = filter_var($request->input('autorizado_vendedor', false), FILTER_VALIDATE_BOOLEAN);
            if (!$autorizadoCtaCte) {
                if ($cliente->suspendido) {
                    $msg = 'El cliente se encuentra SUSPENDIDO para operar en Cuenta Corriente.';
                    return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
                }
                $estCta = $cliente->estadoCrediticio($montoCuentaCorriente);
                if ($estCta['limite_total'] > 0 && ($estCta['deuda_acumulada'] + $montoCuentaCorriente) > ($estCta['limite_total'] + 0.01)) {
                    $msg = 'El importe en Cuenta Corriente ($ ' . number_format($montoCuentaCorriente, 2, ',', '.') . ') supera el límite disponible consolidado del cliente ($ ' . number_format($estCta['limite_disponible'], 2, ',', '.') . ').';
                    return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
                }
            }
        }

        // Revalidar saldo a favor si el total final cambió
        if ($montoSaldoAFavor > 0 && !$esPresupuestoPrev && !$esNotaCreditoPrev) {
            if (!$cliente) {
                $msg = 'Para aplicar Saldo a Favor debe seleccionar un cliente registrado.';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }
            $disponibleFavor = round((float) ($cliente->saldo_a_favor ?? 0), 2);
            if ($montoSaldoAFavor > ($disponibleFavor + 0.01)) {
                $msg = 'El importe aplicado de Saldo a Favor ($ ' . number_format($montoSaldoAFavor, 2, ',', '.') . ') supera el saldo disponible del cliente ($ ' . number_format($disponibleFavor, 2, ',', '.') . ').';
                return $request->wantsJson() ? response()->json(['error' => $msg], 422) : back()->with('error', $msg);
            }
        }

        $acreditarSaldoFavorNc = filter_var($request->input('acreditar_saldo_favor', false), FILTER_VALIDATE_BOOLEAN);
        $autoAjustarStock = filter_var($request->input('auto_ajustar_stock', false), FILTER_VALIDATE_BOOLEAN);

        // 1. Resolver Punto de Venta asignado a este puesto / terminal (disponible tanto en la transacción como en la respuesta)
        $idPuntoVenta = $validated['id_punto_venta'] ?? session('terminal_punto_venta_id');
        $puntoVenta = $idPuntoVenta 
            ? PuntoVenta::where('id_sucursal', $sucursal->id)->find($idPuntoVenta) 
            : PuntoVenta::where('id_sucursal', $sucursal->id)->where('activo', true)->first();

        // Transacción completa y atómica
        try {
            $venta = DB::transaction(function () use (
                $sucursal,
                $user,
                $cliente,
                $validated,
                $medioPago,
                $idMedioPago,
                $pagosLista,
                $numeroCuponFinal,
                $esCreditoPersonal,
                $subtotal,
                $recargoFinanciacion,
                $descuentoTotal,
                $totalFinal,
                $cuotasNum,
                $valorCuotaRef,
                $montoBaseCredito,
                $montoSaldoAFavor,
                $montoCuentaCorriente,
                $acreditarSaldoFavorNc,
                $autoAjustarStock,
                $cajaActiva,
                $autorizadoVendedor,
                $estadoCred,
                $puntoVenta
            ) {
                // 1. Determinar datos del cliente y tipo de comprobante
                $clienteNombre = $cliente?->nombre ?? ($validated['cliente_nombre'] ?? 'CONSUMIDOR FINAL');
                $clienteDoc = $cliente?->dni ?? ($validated['cliente_documento'] ?? null);
                // Comprobantes tipo A: usar el CUIT del legajo (11 dígitos) en lugar del DNI
                $cuitLegajo = preg_replace('/\D/', '', (string) ($cliente?->cuit ?? ''));
                if (str_ends_with(strtoupper((string) ($validated['tipo_comprobante'] ?? '')), '_A') && strlen($cuitLegajo) === 11) {
                    $clienteDoc = $cuitLegajo;
                }

                $tipoComprobante = strtoupper($validated['tipo_comprobante'] ?? $input['tipo_comprobante'] ?? 'FACTURA_B');
                $comprobantesPermitidos = [
                    'FACTURA_B', 'FACTURA_A', 'FACTURA_C', 
                    'REMITO', 'PRESUPUESTO', 
                    'NOTA_CREDITO', 'NOTA_CREDITO_B', 'NOTA_CREDITO_A'
                ];
                if (!in_array($tipoComprobante, $comprobantesPermitidos)) {
                    $tipoComprobante = 'FACTURA_B';
                }

                // Si seleccionó Nota de Crédito genérica, resolver según CUIT
                if ($tipoComprobante === 'NOTA_CREDITO') {
                    $docNumerico = preg_replace('/\D/', '', (string) ($clienteDoc ?? ''));
                    $tipoComprobante = (strlen($docNumerico) === 11) ? 'NOTA_CREDITO_A' : 'NOTA_CREDITO_B';
                }

                $esPresupuesto = ($tipoComprobante === 'PRESUPUESTO');
                $esRemito      = ($tipoComprobante === 'REMITO');
                $esNotaCredito = in_array($tipoComprobante, ['NOTA_CREDITO', 'NOTA_CREDITO_B', 'NOTA_CREDITO_A']);
                $esFactura     = in_array($tipoComprobante, ['FACTURA_B', 'FACTURA_A', 'FACTURA_C']);
                $esFiscal      = ($esFactura || $esNotaCredito) && !$esPresupuesto && !$esRemito;

                // Validación CUIT para comprobantes tipo A
                if ($tipoComprobante === 'FACTURA_A' || $tipoComprobante === 'NOTA_CREDITO_A') {
                    $docNumerico = preg_replace('/\D/', '', (string) ($clienteDoc ?? ''));
                    if (strlen($docNumerico) !== 11) {
                        throw new \Exception("Para emitir comprobantes tipo A (" . ($tipoComprobante === 'FACTURA_A' ? 'Factura A' : 'Nota de Crédito A') . ") es obligatorio registrar un cliente con CUIT válido de 11 dígitos.");
                    }
                }

                // Condición ante IVA del receptor (códigos ARCA): A => 1,6,13,16 (def. 1) | resto => 4,5,15 (def. 5)
                $condIvaPermitidas = ($tipoComprobante === 'FACTURA_A' || $tipoComprobante === 'NOTA_CREDITO_A') ? [1, 6, 13, 16] : [4, 5, 15];
                $condIvaReceptor = (int) ($validated['condicion_iva_receptor'] ?? 0);
                if (!in_array($condIvaReceptor, $condIvaPermitidas, true)) {
                    $condIvaReceptor = $condIvaPermitidas[0] === 1 ? 1 : 5;
                }

                $tipoEmision = $esFiscal ? $puntoVenta?->tipo_emision : null;
                $pvNumero = !empty($validated['hasar_pv_numero'])
                    ? (int) $validated['hasar_pv_numero']
                    : ($puntoVenta ? $puntoVenta->numero : $sucursal->id);

                // Número correlativo de comprobante
                $numeroFactura = !empty($validated['hasar_ticket_numero'])
                    ? (int) $validated['hasar_ticket_numero']
                    : $sucursal->siguienteNumeroComprobante();

                if ($esPresupuesto) {
                    $comprobanteFormateado = sprintf('PRE-%05d-%08d', $pvNumero, $numeroFactura);
                } elseif ($esRemito) {
                    $comprobanteFormateado = sprintf('REM-%05d-%08d', $pvNumero, $numeroFactura);
                } elseif ($esNotaCredito) {
                    $comprobanteFormateado = sprintf('NC-%05d-%08d', $pvNumero, $numeroFactura);
                } else {
                    $comprobanteFormateado = sprintf('%05d-%08d', $pvNumero, $numeroFactura);
                }

                $estadoVenta = match(true) {
                    $esPresupuesto => 'presupuesto',
                    $esRemito      => 'remito',
                    default        => 'completada',
                };

                // 2. Si es Crédito Personal, dar de alta el Crédito y las Cuotas (solo por el importe financiado)
                $idCredito = null;
                if ($esCreditoPersonal && $cliente && !$esPresupuesto && !$esNotaCredito && $montoBaseCredito > 0) {
                    $presentacion = Presentacion::activaParaSucursal($sucursal->id);

                    // Incremento de correlativo en sucursal_indices
                    $indice = SucursalIndice::firstOrCreate(
                        ['id_sucursal' => $sucursal->id, 'tipo_credito' => 'C'],
                        ['ultimo_indice' => 0]
                    );
                    $indice->increment('ultimo_indice');
                    $nuevoNumeroIndice = (string) $indice->ultimo_indice;

                    // Alta cabecera de crédito
                    $credito = Credito::create([
                        'id_cliente'       => $cliente->id,
                        'id_sucursal'      => $sucursal->id,
                        'id_autorizado'    => null,
                        'id_presentacion'  => $presentacion->id,
                        'credito'          => $nuevoNumeroIndice,
                        'tipo_credito'     => 'C',
                        'importe_original' => $montoBaseCredito,
                        'cantidad_cuotas'  => $cuotasNum,
                        'valor_cuota_ref'  => $valorCuotaRef,
                        'fecha_credito'    => now()->toDateString(),
                    ]);

                    // Cascada de cuotas (1 a N)
                    for ($i = 1; $i <= $cuotasNum; $i++) {
                        Cuota::create([
                            'id_credito'         => $credito->id,
                            'num_cuota'          => $i,
                            'valor_base'         => $valorCuotaRef,
                            'intereses'          => 0,
                            'entrego'            => 0,
                            'saldo_actual'       => $valorCuotaRef,
                            'fecha_ultimo_envio' => null,
                            'estado_bancario'    => null,
                        ]);
                    }

                    $idCredito = $credito->id;

                    // Mensaje para la novedad del legajo
                    $totalFinanciadoCred = round($valorCuotaRef * $cuotasNum, 2);
                    $mensajeNovedad = "COMPRA A CRÉDITO: Factura {$comprobanteFormateado} (Financiado: $" . number_format($totalFinanciadoCred, 2, ',', '.') . ") en {$cuotasNum} cuotas de $" . number_format($valorCuotaRef, 2, ',', '.') . " (Lote {$presentacion->numero}).";
                    if ($autorizadoVendedor && $estadoCred && !$estadoCred['habilitado']) {
                        $mensajeNovedad .= " [AUTORIZACIÓN EXCEPCIONAL POR VENDEDOR: {$user?->name}]";
                    }

                    // Novedad en legajo del cliente
                    $cliente->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => $mensajeNovedad,
                        'origen_accion'  => 'pos_venta',
                    ]);
                }

                // 2b. Descontar Saldo a Favor del cliente si lo aplicó en el pago (con bloqueo pesimista)
                if ($montoSaldoAFavor > 0 && $cliente && !$esPresupuesto && !$esNotaCredito) {
                    $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                    $saldoFavorAnt = round((float) ($cliLock->saldo_a_favor ?? 0), 2);
                    if ($montoSaldoAFavor > ($saldoFavorAnt + 0.01)) {
                        throw new \Exception("Saldo a favor insuficiente en la cuenta del cliente. Disponible: $" . number_format($saldoFavorAnt, 2, ',', '.'));
                    }
                    $saldoFavorNuevo = max(0, round($saldoFavorAnt - $montoSaldoAFavor, 2));
                    $cliLock->update(['saldo_a_favor' => $saldoFavorNuevo]);

                    $cliLock->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => "USO DE SALDO A FAVOR: Aplicado $" . number_format($montoSaldoAFavor, 2, ',', '.') . " en comprobante {$comprobanteFormateado}. Saldo a favor restante: $" . number_format($saldoFavorNuevo, 2, ',', '.') . ".",
                        'origen_accion'  => 'saldo_a_favor',
                    ]);
                }

                // 2b-bis. Cargar importe en Cuenta Corriente compensando automáticamente cualquier Saldo a Favor disponible
                if ($montoCuentaCorriente > 0 && $cliente && !$esPresupuesto && !$esNotaCredito) {
                    $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                    $comp = $cliLock->cargarCuentaCorrienteConCompensacion($montoCuentaCorriente);

                    if ($comp['compensado_favor'] > 0) {
                        $dfVenta = $venta->datos_fiscales ?? [];
                        $dfVenta['saldo_a_favor_compensado_ctacte'] = $comp['compensado_favor'];
                        $venta->update(['datos_fiscales' => $dfVenta]);
                    }

                    $msgCtaCte = "COMPRA EN CUENTA CORRIENTE ({$comprobanteFormateado}): $" . number_format($montoCuentaCorriente, 2, ',', '.');
                    if ($comp['compensado_favor'] > 0) {
                        $msgCtaCte .= " — Compensados automáticamente $" . number_format($comp['compensado_favor'], 2, ',', '.') . " de Saldo a Favor (cargado neto a Cta. Cte.: $" . number_format($comp['cargo_neto'], 2, ',', '.') . ", saldo a favor restante: $" . number_format($comp['saldo_favor_nuevo'], 2, ',', '.') . ")";
                    }
                    $msgCtaCte .= ". Saldo deudor Cta. Cte.: $" . number_format($comp['deuda_ctacte_nueva'], 2, ',', '.') . ".";

                    $cliLock->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => $msgCtaCte,
                        'origen_accion'  => 'cuenta_corriente',
                    ]);
                }

                // 2c. Si emitió Nota de Crédito directa desde POS y pidió acreditar al cliente
                //     Consolidado: si tiene deuda en Cuenta Corriente, descuenta primero esa deuda y el excedente va a Saldo a Favor.
                if ($esNotaCredito && $acreditarSaldoFavorNc && $cliente && $totalFinal > 0) {
                    $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                    $saldoAnt = round((float) ($cliLock->saldo ?? 0), 2);
                    $deudaCtaCteAnt = $saldoAnt < 0 ? round(abs($saldoAnt), 2) : 0.0;

                    $aplicadoCtaCte = min($totalFinal, $deudaCtaCteAnt);
                    $excedenteFavor = round(max(0.0, $totalFinal - $aplicadoCtaCte), 2);

                    $saldoNue = round($saldoAnt + $aplicadoCtaCte, 2);
                    if (abs($saldoNue) < 0.01) {
                        $saldoNue = 0.00;
                    }
                    $saldoFavorAnt = round((float) ($cliLock->saldo_a_favor ?? 0), 2);
                    $saldoFavorNuevo = round($saldoFavorAnt + $excedenteFavor, 2);

                    $cliLock->update([
                        'saldo'         => $saldoNue,
                        'saldo_a_favor' => $saldoFavorNuevo,
                    ]);

                    $partes = [];
                    if ($aplicadoCtaCte > 0) {
                        $partes[] = "descontados $" . number_format($aplicadoCtaCte, 2, ',', '.') . " de Cuenta Corriente (deuda Cta. Cte. restante: $" . number_format($saldoNue < 0 ? abs($saldoNue) : 0, 2, ',', '.') . ")";
                    }
                    if ($excedenteFavor > 0) {
                        $partes[] = "+$" . number_format($excedenteFavor, 2, ',', '.') . " acreditados en Saldo a Favor (nuevo saldo a favor: $" . number_format($saldoFavorNuevo, 2, ',', '.') . ")";
                    }

                    $cliLock->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => "ACREDITACIÓN POR NOTA DE CRÉDITO ({$comprobanteFormateado}): " . implode(' y ', $partes) . ".",
                        'origen_accion'  => $aplicadoCtaCte > 0 ? 'cuenta_corriente' : 'saldo_a_favor',
                    ]);
                }

                // 3. Crear cabecera de Venta
                $venta = Venta::create([
                    'id_sucursal'         => $sucursal->id,
                    'id_punto_venta'      => $puntoVenta?->id,
                    'tipo_emision'        => $tipoEmision,
                    'id_usuario'          => $user?->id ?? 1,
                    'id_cliente'          => $cliente?->id,
                    'id_caja_sesion'      => $cajaActiva?->id,
                    'cliente_nombre'      => $clienteNombre,
                    'cliente_documento'   => $clienteDoc,
                    'punto_venta'         => $pvNumero,
                    'numero_factura'      => $numeroFactura,
                    'comprobante'         => $comprobanteFormateado,
                    'tipo_comprobante'    => $tipoComprobante,
                    'fecha'               => now(),
                    'medio_pago'          => $medioPago,
                    'id_medio_pago'       => $idMedioPago,
                    'pagos'               => $pagosLista,
                    'numero_cupon'        => $numeroCuponFinal,
                    'subtotal'            => $subtotal,
                    'recargo'             => $recargoFinanciacion,
                    'descuento'           => $descuentoTotal,
                    'total'               => $totalFinal,
                    'id_credito'          => $idCredito,
                    'cuotas_credito'      => ($esCreditoPersonal && !$esPresupuesto) ? $cuotasNum : null,
                    'valor_cuota_credito' => ($esCreditoPersonal && !$esPresupuesto) ? $valorCuotaRef : null,
                    'estado'              => $estadoVenta,
                    'observaciones'       => $validated['observaciones'] ?? null,
                    'datos_fiscales'      => $esFiscal ? ['condicion_iva_receptor' => $condIvaReceptor] : null,
                ]);

                // 4. Crear renglones de detalle (VentaItem) y movimiento de stock en la sucursal activa
                foreach ($validated['items'] as $itemData) {
                    $cant = (float) $itemData['cantidad'];
                    $unitario = (float) $itemData['precio_unitario'];
                    $descPorc = max(0, min(100, (float) ($itemData['descuento_porcentaje'] ?? 0)));
                    $descMonto = round($cant * $unitario * ($descPorc / 100), 2);
                    $itemSubtotal = max(0, round(($cant * $unitario) - $descMonto, 2));
                    $prodId = $itemData['id_producto'] ?? null;
                    $descuentaStock = false;

                    if ($prodId) {
                        $producto = Producto::find($prodId);
                        if ($producto && $producto->controla_stock) {
                            $stockRow = ProductoStock::firstOrCreate(
                                ['producto_id' => $producto->id, 'sucursal_id' => $sucursal->id],
                                ['stock' => 0, 'precio_venta' => $producto->precio_venta]
                            );

                            $stockAnterior = (float) $stockRow->stock;

                            if ($esPresupuesto) {
                                // Presupuesto: NO afecta stock, no valida disponibilidad física, no genera movimiento
                                $descuentaStock = false;
                            } elseif ($esNotaCredito) {
                                // Nota de Crédito: Reingreso de mercadería al inventario (aumenta stock)
                                $descuentaStock = false;
                                $stockNuevo = round($stockAnterior + $cant, 2);
                                $stockRow->update(['stock' => $stockNuevo]);

                                ProductoMovimiento::create([
                                    'producto_id'      => $producto->id,
                                    'sucursal_id'      => $sucursal->id,
                                    'tipo'             => 'devolucion',
                                    'cantidad'         => $cant,
                                    'stock_anterior'   => $stockAnterior,
                                    'stock_nuevo'      => $stockNuevo,
                                    'precio_costo'     => $producto->precio_costo ?? 0,
                                    'precio_venta'     => $unitario,
                                    'usuario_id'       => $user?->id,
                                    'comprobante'      => $comprobanteFormateado,
                                    'motivo'           => "Nota de Crédito {$comprobanteFormateado}",
                                    'referencia_type'  => Venta::class,
                                    'referencia_id'    => $venta->id,
                                ]);
                            } else {
                                // Facturas y Remitos: SÍ descuentan stock
                                // Regla provisoria Antártida -> San Martín: si Antártida no tiene stock suficiente,
                                // cubrir automáticamente el faltante descontándolo de San Martín (con traslado auditado).
                                if ($stockAnterior < $cant) {
                                    $tomadoRespaldo = StockFallbackService::cubrirFaltanteDesdeRespaldo(
                                        $producto,
                                        $sucursal,
                                        $stockRow,
                                        $cant,
                                        $unitario,
                                        $comprobanteFormateado,
                                        $venta,
                                        $user?->id
                                    );
                                    if ($tomadoRespaldo > 0) {
                                        $stockAnterior = round($stockAnterior + $tomadoRespaldo, 2);
                                    }
                                }

                                if ($stockAnterior < $cant) {
                                    if (!$autoAjustarStock) {
                                        throw new \Exception("Stock insuficiente para el artículo '{$producto->descripcion}' en {$sucursal->nombre}. Stock disponible: {$stockAnterior}, solicitado: {$cant}. Confirme el alta/baja automática antes de facturar.");
                                    }

                                    // Alta automática por recuento al confirmar facturación con faltante
                                    $faltante = round($cant - $stockAnterior, 2);
                                    $stockTrasAlta = round($stockAnterior + $faltante, 2);
                                    $stockRow->update(['stock' => $stockTrasAlta]);

                                    ProductoMovimiento::create([
                                        'producto_id'      => $producto->id,
                                        'sucursal_id'      => $sucursal->id,
                                        'tipo'             => 'correccion',
                                        'cantidad'         => $faltante,
                                        'stock_anterior'   => $stockAnterior,
                                        'stock_nuevo'      => $stockTrasAlta,
                                        'precio_costo'     => $producto->precio_costo ?? 0,
                                        'precio_venta'     => $unitario,
                                        'usuario_id'       => $user?->id,
                                        'comprobante'      => $comprobanteFormateado,
                                        'motivo'           => "Alta automática por faltante al facturar {$comprobanteFormateado}",
                                        'referencia_type'  => Venta::class,
                                        'referencia_id'    => $venta->id,
                                    ]);

                                    $stockAnterior = $stockTrasAlta;
                                }

                                $descuentaStock = true;
                                $stockNuevo = round($stockAnterior - $cant, 2);
                                $stockRow->update(['stock' => $stockNuevo]);

                                $tipoMovimiento = $esRemito ? 'remito' : 'venta';
                                $motivoMovimiento = $esRemito ? "Remito de Entrega {$comprobanteFormateado}" : "Venta Factura {$comprobanteFormateado}";

                                ProductoMovimiento::create([
                                    'producto_id'      => $producto->id,
                                    'sucursal_id'      => $sucursal->id,
                                    'tipo'             => $tipoMovimiento,
                                    'cantidad'         => -$cant,
                                    'stock_anterior'   => $stockAnterior,
                                    'stock_nuevo'      => $stockNuevo,
                                    'precio_costo'     => $producto->precio_costo ?? 0,
                                    'precio_venta'     => $unitario,
                                    'usuario_id'       => $user?->id,
                                    'comprobante'      => $comprobanteFormateado,
                                    'motivo'           => $motivoMovimiento,
                                    'referencia_type'  => Venta::class,
                                    'referencia_id'    => $venta->id,
                                ]);

                                if ($esFactura) {
                                    $producto->fecha_ultima_venta = now();
                                    $producto->total_ventas_unidades = (float) $producto->total_ventas_unidades + $cant;
                                    $producto->total_ventas_operaciones = (int) $producto->total_ventas_operaciones + 1;
                                    $producto->save();
                                }
                            }
                        }
                    }

                    // Guardar ítem del comprobante
                    VentaItem::create([
                        'id_venta'             => $venta->id,
                        'id_producto'          => $prodId,
                        'codigo_producto'      => $itemData['codigo_producto'] ?? null,
                        'descripcion'          => $itemData['descripcion'],
                        'cantidad'             => $cant,
                        'precio_unitario'      => $unitario,
                        'descuento_porcentaje' => $descPorc,
                        'descuento'            => $descMonto,
                        'subtotal'             => $itemSubtotal,
                        'descuenta_stock'      => $descuentaStock,
                    ]);
                }

                // 5. Emisión Fiscal según la Modalidad del Punto de Venta (Solo comprobantes fiscales)
                if ($esFiscal && $puntoVenta && $tipoEmision === 'arca_wsfe') {
                    try {
                        $tipoCbteAfip = match($tipoComprobante) {
                            'FACTURA_A' => 1,
                            'NOTA_CREDITO_A' => 3,
                            'FACTURA_B' => 6,
                            'NOTA_CREDITO_B', 'NOTA_CREDITO' => 8,
                            'FACTURA_C' => 11,
                            'NOTA_CREDITO_C' => 13,
                            default => 6
                        };
                        $arcaService = app(ArcaWsfeService::class);
                        $resArca = $arcaService->emitirFactura($puntoVenta, $venta, $tipoCbteAfip);
                        $venta->update([
                            'numero_factura'  => $resArca['numero_factura'],
                            'comprobante'     => sprintf(($esNotaCredito ? 'NC-' : '') . '%05d-%08d', $pvNumero, $resArca['numero_factura']),
                            'cae'             => $resArca['cae'],
                            'cae_vencimiento' => $resArca['cae_vencimiento'],
                            'afip_qr'         => $resArca['afip_qr'],
                            'datos_fiscales'  => $resArca,
                        ]);
                    } catch (\Throwable $eArca) {
                        Log::error("Fallo emisión ARCA en venta #{$venta->id}: " . $eArca->getMessage());
                        throw new \Exception("Fallo en Factura Digital ARCA: " . $eArca->getMessage());
                    }
                } elseif ($esFiscal && $puntoVenta && $tipoEmision === 'fiscal_hasar') {
                    $letra = match($tipoComprobante) {
                        'FACTURA_A', 'NOTA_CREDITO_A' => 'A',
                        'FACTURA_C', 'NOTA_CREDITO_C' => 'C',
                        default => 'B',
                    };
                    $venta->update([
                        'datos_fiscales' => [
                            'condicion_iva_receptor' => $condIvaReceptor,
                            'modelo'       => $puntoVenta->configuracion['modelo'] ?? 'SMH/PT-250F',
                            'hasar_ip'     => $puntoVenta->configuracion['hasar_ip'] ?? null,
                            'puerto_local' => $puntoVenta->configuracion['puerto_local'] ?? 8585,
                            'letra'        => $letra,
                            'pagos'        => $pagosLista,
                            'cupon'        => $numeroCuponFinal,
                        ],
                    ]);
                } elseif (!$esFiscal) {
                    $venta->update([
                        'tipo_emision' => null,
                    ]);
                }

                // 6. Trazabilidad de Presupuesto de Origen (facturación parcial o completa manteniendo precios)
                $idPresupuestoOrigen = !empty($validated['id_presupuesto_origen']) ? (int) $validated['id_presupuesto_origen'] : null;
                if ($idPresupuestoOrigen && !$esPresupuesto && !$esNotaCredito) {
                    $presupuestoOrigen = Venta::with('items')->lockForUpdate()->find($idPresupuestoOrigen);
                    if ($presupuestoOrigen && $presupuestoOrigen->isPresupuesto()) {
                        $itemsFacturadosPresup = [];
                        foreach ($validated['items'] as $itemData) {
                            $pItemId = !empty($itemData['id_presupuesto_item']) ? (int) $itemData['id_presupuesto_item'] : null;
                            if (!$pItemId && !empty($itemData['id_producto'])) {
                                $matchIt = $presupuestoOrigen->items->firstWhere('id_producto', (int) $itemData['id_producto']);
                                $pItemId = $matchIt?->id;
                            }
                            if (!$pItemId) {
                                continue;
                            }
                            $cFact = (float) $itemData['cantidad'];
                            $uFact = (float) $itemData['precio_unitario'];
                            $dPorc = max(0, min(100, (float) ($itemData['descuento_porcentaje'] ?? 0)));
                            $sFact = max(0, round(($cFact * $uFact) - round($cFact * $uFact * ($dPorc / 100), 2), 2));
                            $itemsFacturadosPresup[] = [
                                'presupuesto_item_id' => $pItemId,
                                'id_producto'         => $itemData['id_producto'] ?? null,
                                'descripcion'         => $itemData['descripcion'],
                                'cantidad'            => $cFact,
                                'precio_unitario'     => $uFact,
                                'subtotal'            => $sFact,
                            ];
                        }

                        // Guardar referencia en el Presupuesto
                        $dfPresup = $presupuestoOrigen->datos_fiscales ?? [];
                        if (!isset($dfPresup['facturas_presupuesto']) || !is_array($dfPresup['facturas_presupuesto'])) {
                            $dfPresup['facturas_presupuesto'] = [];
                        }
                        $dfPresup['facturas_presupuesto'][] = [
                            'venta_id'    => $venta->id,
                            'comprobante' => $venta->comprobante,
                            'tipo'        => $venta->tipo_comprobante,
                            'cae'         => $venta->cae,
                            'fecha'       => now()->format('d/m/Y H:i'),
                            'total'       => (float) $venta->total,
                            'anulada'     => false,
                            'items'       => $itemsFacturadosPresup,
                        ];
                        $presupuestoOrigen->update(['datos_fiscales' => $dfPresup]);

                        // Guardar referencia inversa en la Factura emitida
                        $dfVenta = $venta->datos_fiscales ?? [];
                        $dfVenta['presupuesto_origen'] = [
                            'id'          => $presupuestoOrigen->id,
                            'comprobante' => $presupuestoOrigen->comprobante,
                            'fecha'       => $presupuestoOrigen->fecha ? $presupuestoOrigen->fecha->format('d/m/Y H:i') : null,
                        ];
                        $obsNueva = trim(($venta->observaciones ? $venta->observaciones . ' | ' : '') . "Presupuesto origen: {$presupuestoOrigen->comprobante}");
                        $venta->update([
                            'datos_fiscales' => $dfVenta,
                            'observaciones'  => $obsNueva,
                        ]);
                    }
                }

                return $venta;
            });
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['error' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage())->withInput();
        }

        $pvConfig = $puntoVenta ?? $venta->puntoVenta;

        if ($request->wantsJson()) {
            return response()->json([
                'success'                 => true,
                'venta_id'                => $venta->id,
                'comprobante'             => $venta->comprobante,
                'tipo_comprobante'        => $venta->tipo_comprobante,
                'tipo_comprobante_nombre' => $venta->tipo_comprobante_nombre,
                'estado'                  => $venta->estado,
                'es_presupuesto'          => $venta->isPresupuesto(),
                'es_remito'               => $venta->isRemito(),
                'es_nota_credito'         => $venta->isNotaCredito(),
                'es_exento_iva'           => $venta->esExentoIva(),
                'total'                   => (float) $venta->total,
                'tipo_emision'            => $venta->tipo_emision,
                'formato_impresion'       => $pvConfig ? $pvConfig->formato_impresion : ($venta->tipo_emision === 'arca_wsfe' ? 'a4' : 'ticket'),
                'cae'                     => $venta->cae,
                'cae_vencimiento'         => $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : null,
                'afip_qr'                 => $venta->afip_qr,
                'hasar_config'            => ($venta->tipo_emision === 'fiscal_hasar' && $pvConfig && $venta->isFiscal()) ? [
                    'puerto_local' => $pvConfig->configuracion['puerto_local'] ?? 8585,
                    'hasar_ip'     => $pvConfig->configuracion['hasar_ip'] ?? '',
                    'hasar_puerto' => (int) (($pvConfig->configuracion['hasar_puerto'] ?? 80) == 2000 ? 80 : ($pvConfig->configuracion['hasar_puerto'] ?? 80)),
                    'modelo'       => $pvConfig->configuracion['modelo'] ?? 'SMH/PT-250F',
                    'letra'        => $venta->letra_comprobante,
                    'es_exento_iva'=> $venta->esExentoIva(),
                ] : null,
                'hasar_payload'           => ($venta->tipo_emision === 'fiscal_hasar' && $venta->isFiscal() && (float) $venta->total > 0)
                    ? $this->buildHasarPayload($venta)
                    : null,
                'redirect_url'            => route('ventas.show', $venta->id),
                'ticket_url'      => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'ticket']),
                'a5_url'          => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a5']),
                'a4_url'          => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a4']),
                'enviar_email_url'=> route('ventas.enviar-email', $venta->id),
                'cliente_email'   => $venta->cliente?->email ?: '',
                'id_credito'      => $venta->id_credito,
                'pagare_url'      => $venta->id_credito ? route('creditos.pagare', $venta->id_credito) : null,
            ]);
        }

        return redirect()->route('ventas.show', $venta->id)
            ->with('success', "Venta #{$venta->comprobante} registrada exitosamente.");
    }

    /**
     * Muestra el detalle completo de una venta y sus comprobantes asociados.
     */
    public function show(Venta $venta)
    {
        $venta->load([
            'sucursal.provincia',
            'cajaSesion',
            'usuario',
            'cliente',
            'credito.cuotas',
            'items.producto'
        ]);

        $mediosPago = \App\Models\MedioPago::activos()->get();
        $presentacionActiva = Presentacion::activaParaSucursal($venta->id_sucursal);
        $tasaInteresCredito = self::normalizarPorcentajeInteres($presentacionActiva);
        $primeraSinInteres = (bool) ($presentacionActiva?->primera_cuota_sin_interes ?? true);

        // Puntos de venta ARCA WSFE activos (para reasignar sucursal y facturar comprobantes sin CAE)
        $puntosVentaArca = PuntoVenta::with('sucursal')
            ->where('activo', true)
            ->where('tipo_emision', 'arca_wsfe')
            ->orderBy('id_sucursal')
            ->orderBy('numero')
            ->get();

        return view('ventas.show', compact(
            'venta',
            'mediosPago',
            'tasaInteresCredito',
            'primeraSinInteres',
            'puntosVentaArca'
        ));
    }

    /**
     * Reasigna una venta fiscal que aún NO fue autorizada en ARCA (sin CAE, ej. quedó en Hasar
     * o con una sucursal equivocada) a otra sucursal/Punto de Venta ARCA WSFE y la factura ante ARCA.
     * Todo dentro de una transacción: si ARCA falla, no se modifica stock, caja ni sucursal.
     */
    public function reasignarYFacturarArca(Request $request, Venta $venta)
    {
        if ($venta->estado !== 'completada' || !$venta->isFiscal() || $venta->isNotaCredito()) {
            return back()->with('error', 'Solo se pueden reasignar y facturar en ARCA ventas fiscales completadas.');
        }

        if (!empty($venta->cae)) {
            return back()->with('error', "Esta venta ya posee CAE de ARCA ({$venta->cae}) y no puede volver a facturarse.");
        }

        $validated = $request->validate([
            'id_punto_venta'   => 'required|integer|exists:puntos_venta,id',
            'tipo_comprobante' => 'required|string|in:FACTURA_B,FACTURA_A,FACTURA_C',
            'mover_stock'      => 'nullable|boolean',
            'motivo'           => 'nullable|string|max:255',
        ], [
            'id_punto_venta.required' => 'Debe seleccionar un Punto de Venta ARCA de destino.',
        ]);

        $pvDestino = PuntoVenta::with('sucursal.provincia')->findOrFail($validated['id_punto_venta']);
        if (!$pvDestino->activo || $pvDestino->tipo_emision !== 'arca_wsfe') {
            return back()->with('error', 'El Punto de Venta seleccionado no está activo o no está configurado como ARCA WSFE.');
        }

        $nuevaSucursal = $pvDestino->sucursal;
        if (!$nuevaSucursal) {
            return back()->with('error', 'El Punto de Venta seleccionado no tiene una sucursal asociada.');
        }

        $tipoComprobante = $validated['tipo_comprobante'];
        if ($tipoComprobante === 'FACTURA_A') {
            $docNumerico = preg_replace('/\D/', '', (string) ($venta->cliente_documento ?? ''));
            if (strlen($docNumerico) !== 11) {
                return back()->with('error', 'Para emitir Factura A en ARCA el cliente debe tener un CUIT válido de 11 dígitos.');
            }
        }

        $venta->load(['sucursal', 'puntoVenta', 'items.producto', 'credito.cuotas', 'cajaSesion']);

        $sucursalOrigen = $venta->sucursal;
        $cambiaSucursal = (int) $venta->id_sucursal !== (int) $nuevaSucursal->id;
        $moverStock = $cambiaSucursal && $request->boolean('mover_stock', true);
        $motivoTexto = trim((string) ($validated['motivo'] ?? '')) ?: 'Corrección de sucursal / punto de venta';

        try {
            $resultado = DB::transaction(function () use (
                $venta,
                $pvDestino,
                $nuevaSucursal,
                $sucursalOrigen,
                $cambiaSucursal,
                $moverStock,
                $tipoComprobante,
                $motivoTexto
            ) {
                $user = auth()->user();
                $comprobanteAnterior = $venta->comprobante;
                $sucOrigenNombre = $sucursalOrigen?->nombre ?? "Sucursal #{$venta->id_sucursal}";
                $productosStockNegativo = [];

                // 1. Transferir movimiento de stock de sucursal origen -> sucursal destino (si cambió de sucursal)
                if ($moverStock) {
                    foreach ($venta->items as $item) {
                        if (!$item->descuenta_stock || !$item->id_producto) {
                            continue;
                        }
                        $producto = $item->producto;
                        if (!$producto || !$producto->controla_stock) {
                            continue;
                        }

                        $cant = (float) $item->cantidad;
                        if ($cant <= 0) {
                            continue;
                        }

                        // 1a. Devolver stock a la sucursal original (ej: San Martín)
                        $stockOrigRow = ProductoStock::firstOrCreate(
                            ['producto_id' => $producto->id, 'sucursal_id' => $venta->id_sucursal],
                            ['stock' => 0, 'precio_venta' => $producto->precio_venta]
                        );
                        $origAnt = (float) $stockOrigRow->stock;
                        $origNue = round($origAnt + $cant, 2);
                        $stockOrigRow->update(['stock' => $origNue]);

                        ProductoMovimiento::create([
                            'producto_id'      => $producto->id,
                            'sucursal_id'      => $venta->id_sucursal,
                            'tipo'             => 'ajuste_alta',
                            'cantidad'         => $cant,
                            'stock_anterior'   => $origAnt,
                            'stock_nuevo'      => $origNue,
                            'precio_costo'     => $producto->precio_costo ?? 0,
                            'precio_venta'     => $item->precio_unitario,
                            'usuario_id'       => $user?->id,
                            'comprobante'      => $comprobanteAnterior,
                            'motivo'           => "Reintegro por reasignación de venta #{$comprobanteAnterior} a {$nuevaSucursal->nombre}",
                            'referencia_type'  => Venta::class,
                            'referencia_id'    => $venta->id,
                        ]);

                        // 1b. Descontar stock en la sucursal destino (ej: Antártida)
                        $stockDestRow = ProductoStock::firstOrCreate(
                            ['producto_id' => $producto->id, 'sucursal_id' => $nuevaSucursal->id],
                            ['stock' => 0, 'precio_venta' => $producto->precio_venta]
                        );
                        $destAnt = (float) $stockDestRow->stock;
                        $destNue = round($destAnt - $cant, 2);
                        $stockDestRow->update(['stock' => $destNue]);

                        if ($destNue < 0) {
                            $productosStockNegativo[] = "{$producto->descripcion} (quedó en {$destNue})";
                        }

                        ProductoMovimiento::create([
                            'producto_id'      => $producto->id,
                            'sucursal_id'      => $nuevaSucursal->id,
                            'tipo'             => 'venta',
                            'cantidad'         => -$cant,
                            'stock_anterior'   => $destAnt,
                            'stock_nuevo'      => $destNue,
                            'precio_costo'     => $producto->precio_costo ?? 0,
                            'precio_venta'     => $item->precio_unitario,
                            'usuario_id'       => $user?->id,
                            'comprobante'      => $comprobanteAnterior,
                            'motivo'           => "Venta reasignada desde {$sucOrigenNombre} (#{$comprobanteAnterior})",
                            'referencia_type'  => Venta::class,
                            'referencia_id'    => $venta->id,
                        ]);
                    }
                }

                // 2. Re-vincular Caja Sesión si cambió de sucursal
                $nuevaCajaId = $venta->id_caja_sesion;
                $sinCajaAbiertaDestino = false;
                if ($cambiaSucursal) {
                    $cajaDestino = CajaSesion::activaParaSucursal($nuevaSucursal->id);
                    if ($cajaDestino) {
                        $nuevaCajaId = $cajaDestino->id;
                    } else {
                        $nuevaCajaId = null;
                        $sinCajaAbiertaDestino = true;
                    }
                }

                // 3. Si tiene Crédito Personal asociado y cambió de sucursal, mover el crédito a la nueva sucursal/lote
                if ($cambiaSucursal && $venta->credito) {
                    $credito = $venta->credito;
                    $tieneEnvioBanco = $credito->cuotas()->whereNotNull('estado_bancario')->exists();
                    if (!$tieneEnvioBanco) {
                        $updateCred = ['id_sucursal' => $nuevaSucursal->id];
                        $presDestino = Presentacion::activaParaSucursal($nuevaSucursal->id);
                        if ($presDestino && is_null($presDestino->fecha_fin)) {
                            $updateCred['id_presentacion'] = $presDestino->id;
                        }
                        $credito->update($updateCred);
                    }
                }

                // 4. Actualizar datos base de sucursal y punto de venta antes de invocar a ARCA
                // (ArcaWsfeService usa $venta->sucursal->isTdf() para determinar Exento Ley 19.640 vs IVA 21%)
                $venta->update([
                    'id_sucursal'      => $nuevaSucursal->id,
                    'id_punto_venta'   => $pvDestino->id,
                    'tipo_emision'     => 'arca_wsfe',
                    'punto_venta'      => $pvDestino->numero,
                    'tipo_comprobante' => $tipoComprobante,
                    'id_caja_sesion'   => $nuevaCajaId,
                ]);
                $venta->setRelation('sucursal', $nuevaSucursal);
                $venta->setRelation('puntoVenta', $pvDestino);

                // 5. Emitir factura electrónica ante ARCA WSFE
                $tipoCbteAfip = match ($tipoComprobante) {
                    'FACTURA_A' => 1,
                    'FACTURA_C' => 11,
                    default     => 6,
                };

                $arcaService = app(ArcaWsfeService::class);
                $resArca = $arcaService->emitirFactura($pvDestino, $venta, $tipoCbteAfip);

                $nuevoComprobante = sprintf('%05d-%08d', $pvDestino->numero, $resArca['numero_factura']);

                $trazaObs = "[Reasignada y Facturada en ARCA " . now()->format('d/m/Y H:i')
                    . " por " . ($user?->name ?? 'Operador')
                    . ": {$sucOrigenNombre} (#{$comprobanteAnterior}) → {$nuevaSucursal->nombre} PV {$pvDestino->numero_formateado} (#{$nuevoComprobante}, CAE {$resArca['cae']})"
                    . " | Motivo: {$motivoTexto}]";

                $datosFiscales = array_merge($resArca, [
                    'reasignacion' => [
                        'fecha'                => now()->toDateTimeString(),
                        'usuario'              => $user?->name ?? 'Operador',
                        'sucursal_origen_id'   => $sucursalOrigen?->id,
                        'sucursal_origen'      => $sucOrigenNombre,
                        'comprobante_anterior' => $comprobanteAnterior,
                        'sucursal_destino_id'  => $nuevaSucursal->id,
                        'sucursal_destino'     => $nuevaSucursal->nombre,
                        'motivo'               => $motivoTexto,
                    ],
                ]);

                $venta->update([
                    'numero_factura'  => $resArca['numero_factura'],
                    'comprobante'     => $nuevoComprobante,
                    'cae'             => $resArca['cae'],
                    'cae_vencimiento' => $resArca['cae_vencimiento'],
                    'afip_qr'         => $resArca['afip_qr'],
                    'datos_fiscales'  => $datosFiscales,
                    'observaciones'   => trim(($venta->observaciones ? $venta->observaciones . ' | ' : '') . $trazaObs),
                ]);

                return [
                    'comprobante'           => $nuevoComprobante,
                    'cae'                   => $resArca['cae'],
                    'sinCajaAbiertaDestino' => $sinCajaAbiertaDestino,
                    'productosStockNegativo'=> $productosStockNegativo,
                ];
            });

            $msg = "✅ Comprobante reasignado a {$nuevaSucursal->nombre} (PV {$pvDestino->numero_formateado}) y autorizado en ARCA como #{$resultado['comprobante']} (CAE: {$resultado['cae']}).";
            if ($moverStock) {
                $msg .= " Stock reintegrado en {$sucursalOrigen?->nombre} y descontado en {$nuevaSucursal->nombre}.";
            }
            if (!empty($resultado['sinCajaAbiertaDestino'])) {
                $msg .= " Aviso: {$nuevaSucursal->nombre} no tenía una caja abierta en este momento, por lo que la venta quedó desvinculada de la caja de {$sucursalOrigen?->nombre}.";
            }
            if (!empty($resultado['productosStockNegativo'])) {
                $msg .= " Revisar stock en {$nuevaSucursal->nombre}: " . implode(', ', $resultado['productosStockNegativo']) . ".";
            }

            return redirect()->route('ventas.show', $venta->id)->with('success', $msg);
        } catch (\Throwable $e) {
            Log::error("Error reasignando/facturando en ARCA venta #{$venta->id}: " . $e->getMessage());
            return back()->with('error', 'No se pudo facturar en ARCA (no se modificó stock ni sucursal): ' . $e->getMessage());
        }
    }

    /**
     * Cambia el medio de pago de una venta emitida sin alterar el total facturado en ARCA.
     * - Si era Crédito Personal y pasa a otro medio: verifica que no tenga cuotas cobradas y da de baja el crédito y sus cuotas.
     * - Si pasa a Crédito Personal: valida cliente (o lo asigna), lote abierto, estado crediticio, genera Crédito + Cuotas y ofrece imprimir Pagaré.
     * - Si involucra Saldo a Favor: reintegra el saldo a favor anterior y/o descuenta el nuevo atómicamente.
     */
    public function cambiarMedioPago(Request $request, Venta $venta)
    {
        if ($venta->estado !== 'completada' || $venta->isNotaCredito() || $venta->isPresupuesto()) {
            return back()->with('error', 'Solo se puede cambiar el medio de pago de una factura completada.');
        }

        $validated = $request->validate([
            'medio_pago'          => 'required|string|max:50',
            'id_cliente'          => 'nullable|integer|exists:clientes,id',
            'cuotas'              => 'nullable|integer|min:1|max:12',
            'numero_cupon'        => 'nullable|string|max:100',
            'autorizado_vendedor' => 'nullable|boolean',
            'motivo'              => 'required|string|min:3|max:255',
        ], [
            'motivo.required' => 'Debe indicar el motivo del cambio de medio de pago.',
        ]);

        $venta->load(['credito.cuotas', 'cliente', 'sucursal', 'cajaSesion']);

        $nuevoMedioCodigo = trim($validated['medio_pago']);
        $nuevoMedioModel = \App\Models\MedioPago::where('codigo', $nuevoMedioCodigo)->first();
        if (!$nuevoMedioModel) {
            return back()->with('error', 'El medio de pago seleccionado no existe o está inactivo.');
        }

        $esNuevoCredito = ($nuevoMedioCodigo === 'credito_personal' || $nuevoMedioModel->tipo_base === 'credito');
        $esNuevoSaldoFavor = ($nuevoMedioCodigo === 'saldo_a_favor' || $nuevoMedioModel->tipo_base === 'saldo_favor');
        $esNuevoCtaCte = ($nuevoMedioCodigo === 'cuenta_corriente' || $nuevoMedioModel->tipo_base === 'ctacte');
        $totalVenta = round((float) $venta->total, 2);

        // 1. Si tenía un crédito asociado, verificar que NO tenga cuotas con pagos registrados
        if ($venta->credito) {
            if ($venta->credito->cuotas()->where('entrego', '>', 0)->exists()) {
                return back()->with('error', 'No se puede cambiar el medio de pago: el crédito personal asociado ya tiene cuotas cobradas. Anule los pagos/recibos primero.');
            }
        }

        // 2. Determinar cliente destino (obligatorio si el nuevo medio es Crédito Personal o Saldo a Favor)
        $idClienteDestino = ($validated['id_cliente'] ?? null) ?: $venta->id_cliente;
        $clienteDestino = $idClienteDestino ? Cliente::find($idClienteDestino) : null;

        if (($esNuevoCredito || $esNuevoSaldoFavor || $esNuevoCtaCte) && !$clienteDestino) {
            return back()->with('error', 'Para pasar la venta a ' . $nuevoMedioModel->nombre . ' debe seleccionar un cliente registrado.');
        }

        // Calcular cuánto Cuenta Corriente había cargado la venta originalmente (para no contar doble en límite)
        $ctaCteAnteriorUsado = 0.0;
        if (!empty($venta->pagos) && is_array($venta->pagos)) {
            foreach ($venta->pagos as $p) {
                if (($p['medio_pago'] ?? '') === 'cuenta_corriente' || ($p['tipo_base'] ?? '') === 'ctacte') {
                    $ctaCteAnteriorUsado += (float) ($p['monto'] ?? 0);
                }
            }
        } elseif ($venta->medio_pago === 'cuenta_corriente') {
            $ctaCteAnteriorUsado = $totalVenta;
        }
        $ctaCteAnteriorUsado = round($ctaCteAnteriorUsado, 2);

        // 3. Validaciones previas de Crédito Personal
        $presentacion = null;
        $cuotasNum = 1;
        $valorCuotaRef = $totalVenta;
        $recargoFinanciacion = 0.0;
        $autorizadoVendedor = $request->boolean('autorizado_vendedor');
        $estadoCred = null;

        if ($esNuevoCredito) {
            $presentacion = Presentacion::activaParaSucursal($venta->id_sucursal);
            if (!$presentacion || $presentacion->fecha_fin !== null) {
                return back()->with('error', 'No hay una presentación (lote) abierta para la sucursal de esta venta.');
            }

            $cuotasNum = max(1, min(12, (int) ($validated['cuotas'] ?? 1)));
            $estadoCred = $clienteDestino->estadoCrediticio($totalVenta);

            // Si la venta YA tenía crédito o Cta. Cte. del mismo cliente, restar esa deuda que estamos reemplazando para no contarla doble
            $deudaPropiaAnterior = 0.0;
            if ($venta->credito && (int) $venta->credito->id_cliente === (int) $clienteDestino->id) {
                $deudaPropiaAnterior += (float) $venta->credito->cuotas()->sum('saldo_actual');
            }
            if ($ctaCteAnteriorUsado > 0 && (int) $venta->id_cliente === (int) $clienteDestino->id) {
                $deudaPropiaAnterior += $ctaCteAnteriorUsado;
            }
            $limiteDisponibleAjustado = round((float) $estadoCred['limite_disponible'] + $deudaPropiaAnterior, 2);

            if (!$autorizadoVendedor) {
                if ($estadoCred['suspendido'] || $estadoCred['tiene_mora'] || $totalVenta > ($limiteDisponibleAjustado + 0.01)) {
                    $motivos = $estadoCred['motivos_bloqueo'];
                    if (empty($motivos)) {
                        $motivos[] = 'El importe supera el límite disponible del cliente.';
                    }
                    return back()->with('error', 'El cliente no está habilitado para Crédito Personal: ' . implode(' ', $motivos) . ' (Puede marcar autorización excepcional por vendedor si corresponde).');
                }
                if ($cuotasNum > (int) $estadoCred['max_cuotas']) {
                    return back()->with('error', "La cantidad de cuotas ({$cuotasNum}) supera el máximo habilitado para el cliente ({$estadoCred['max_cuotas']}).");
                }
            }

            $calc = self::calcularFinanciacion(
                $totalVenta,
                self::normalizarFactorInteres($presentacion),
                $cuotasNum,
                (bool) ($presentacion->primera_cuota_sin_interes ?? true)
            );
            $recargoFinanciacion = $calc['recargo'];
            $valorCuotaRef = $calc['valor_cuota'];
        }

        // Calcular cuánto Saldo a Favor había usado la venta originalmente
        $saldoFavorAnteriorUsado = 0.0;
        if (!empty($venta->pagos) && is_array($venta->pagos)) {
            foreach ($venta->pagos as $p) {
                if (($p['medio_pago'] ?? '') === 'saldo_a_favor' || ($p['tipo_base'] ?? '') === 'saldo_favor') {
                    $saldoFavorAnteriorUsado += (float) ($p['monto'] ?? 0);
                }
            }
        } elseif ($venta->medio_pago === 'saldo_a_favor') {
            $saldoFavorAnteriorUsado = $totalVenta;
        }
        $saldoFavorAnteriorUsado = round($saldoFavorAnteriorUsado, 2);

        try {
            $res = DB::transaction(function () use (
                $venta,
                $nuevoMedioModel,
                $nuevoMedioCodigo,
                $esNuevoCredito,
                $esNuevoSaldoFavor,
                $esNuevoCtaCte,
                $totalVenta,
                $clienteDestino,
                $presentacion,
                $cuotasNum,
                $valorCuotaRef,
                $recargoFinanciacion,
                $autorizadoVendedor,
                $estadoCred,
                $saldoFavorAnteriorUsado,
                $ctaCteAnteriorUsado,
                $validated
            ) {
                $user = auth()->user();
                $medioAnteriorLabel = $venta->medio_pago_formateado;
                $motivo = trim($validated['motivo']);
                $cupon = trim((string) ($validated['numero_cupon'] ?? '')) ?: null;

                // A. Si tenía crédito personal previo, darlo de baja (cuotas + crédito) y registrar novedad
                if ($venta->credito) {
                    $credPrev = $venta->credito;
                    $identPrev = $credPrev->full_identificador;
                    $cliPrev = $credPrev->cliente;

                    // Desvincular primero en venta para evitar FK constraint
                    $venta->update([
                        'id_credito'          => null,
                        'cuotas_credito'      => null,
                        'valor_cuota_credito' => null,
                    ]);

                    $credPrev->cuotas()->delete();
                    $credPrev->delete();

                    if ($cliPrev) {
                        $cliPrev->novedades()->create([
                            'user_id'        => $user?->id,
                            'usuario_nombre' => $user?->name ?? 'Operador',
                            'mensaje'        => "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Baja de Crédito {$identPrev} (pasó de {$medioAnteriorLabel} a {$nuevoMedioModel->nombre}). Motivo: {$motivo}",
                            'origen_accion'  => 'cambio_medio_pago',
                        ]);
                    }
                }

                // B. Si la venta anterior había usado Saldo a Favor, reintegrarlo al cliente original
                if ($saldoFavorAnteriorUsado > 0 && $venta->id_cliente) {
                    $cliOrigLock = Cliente::lockForUpdate()->find($venta->id_cliente);
                    if ($cliOrigLock) {
                        $nuevoFavorOrig = round((float) ($cliOrigLock->saldo_a_favor ?? 0) + $saldoFavorAnteriorUsado, 2);
                        $cliOrigLock->update(['saldo_a_favor' => $nuevoFavorOrig]);
                        $cliOrigLock->novedades()->create([
                            'user_id'        => $user?->id,
                            'usuario_nombre' => $user?->name ?? 'Operador',
                            'mensaje'        => "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Reintegro de $" . number_format($saldoFavorAnteriorUsado, 2, ',', '.') . " a Saldo a Favor. Nuevo saldo a favor: $" . number_format($nuevoFavorOrig, 2, ',', '.') . ".",
                            'origen_accion'  => 'saldo_a_favor',
                        ]);
                    }
                }

                // B2. Si la venta anterior había cargado deuda en Cuenta Corriente, revertirla (y reintegrar eventual Saldo a Favor compensado)
                if ($ctaCteAnteriorUsado > 0 && $venta->id_cliente) {
                    $cliOrigCta = Cliente::lockForUpdate()->find($venta->id_cliente);
                    if ($cliOrigCta) {
                        $compFavorPrev = min($ctaCteAnteriorUsado, max(0.0, round((float) ($venta->datos_fiscales['saldo_a_favor_compensado_ctacte'] ?? 0), 2)));
                        $ctaCteNetoRevertir = round(max(0.0, $ctaCteAnteriorUsado - $compFavorPrev), 2);
                        $saldoPrevCta = (float) ($cliOrigCta->saldo ?? 0);
                        $nuevoSaldoCta = round($saldoPrevCta + $ctaCteNetoRevertir, 2);
                        if (abs($nuevoSaldoCta) < 0.01) {
                            $nuevoSaldoCta = 0.00;
                        }
                        $nuevoFavorOrigCta = round((float) ($cliOrigCta->saldo_a_favor ?? 0) + $compFavorPrev, 2);
                        $cliOrigCta->update([
                            'saldo'         => $nuevoSaldoCta,
                            'saldo_a_favor' => $nuevoFavorOrigCta,
                        ]);
                        $deudaPost = max(0, round(-$nuevoSaldoCta, 2));
                        $cliOrigCta->novedades()->create([
                            'user_id'        => $user?->id,
                            'usuario_nombre' => $user?->name ?? 'Operador',
                            'mensaje'        => "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Reversión de $" . number_format($ctaCteNetoRevertir, 2, ',', '.') . " en Cuenta Corriente" . ($compFavorPrev > 0 ? " + reintegro de $" . number_format($compFavorPrev, 2, ',', '.') . " a Saldo a Favor" : '') . " (pasó de {$medioAnteriorLabel} a {$nuevoMedioModel->nombre}). Saldo deudor Cta. Cte.: $" . number_format($deudaPost, 2, ',', '.') . ".",
                            'origen_accion'  => 'cuenta_corriente',
                        ]);
                    }
                }

                // C. Si el nuevo medio es Saldo a Favor, descontarlo con lock pesimista
                if ($esNuevoSaldoFavor && $clienteDestino) {
                    $cliDestLock = Cliente::lockForUpdate()->findOrFail($clienteDestino->id);
                    $dispFavor = round((float) ($cliDestLock->saldo_a_favor ?? 0), 2);
                    if ($totalVenta > ($dispFavor + 0.01)) {
                        throw new \Exception('Saldo a favor insuficiente en el cliente. Disponible: $ ' . number_format($dispFavor, 2, ',', '.') . '.');
                    }
                    $saldoRestante = max(0, round($dispFavor - $totalVenta, 2));
                    $cliDestLock->update(['saldo_a_favor' => $saldoRestante]);
                    $cliDestLock->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Aplicados $" . number_format($totalVenta, 2, ',', '.') . " desde Saldo a Favor. Restante: $" . number_format($saldoRestante, 2, ',', '.') . ". Motivo: {$motivo}",
                        'origen_accion'  => 'saldo_a_favor',
                    ]);
                }

                // C2. Si el nuevo medio es Cuenta Corriente, imputar el total compensando Saldo a Favor disponible
                $compFavorNuevoCtaCte = 0.0;
                if ($esNuevoCtaCte && $clienteDestino) {
                    $cliDestCta = Cliente::lockForUpdate()->findOrFail($clienteDestino->id);
                    $compDest = $cliDestCta->cargarCuentaCorrienteConCompensacion($totalVenta);
                    $compFavorNuevoCtaCte = $compDest['compensado_favor'];
                    $cliDestCta->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Cargo a Cuenta Corriente por $" . number_format($totalVenta, 2, ',', '.') . ($compFavorNuevoCtaCte > 0 ? " (compensados $" . number_format($compFavorNuevoCtaCte, 2, ',', '.') . " de Saldo a Favor, neto Cta. Cte. $" . number_format($compDest['cargo_neto'], 2, ',', '.') . ")" : '') . ". Saldo deudor Cta. Cte.: $" . number_format($compDest['deuda_ctacte_nueva'], 2, ',', '.') . ". Motivo: {$motivo}",
                        'origen_accion'  => 'cuenta_corriente',
                    ]);
                }

                // D. Si el nuevo medio es Crédito Personal, dar de alta Crédito + Cuotas
                $nuevoCredito = null;
                if ($esNuevoCredito && $clienteDestino && $presentacion) {
                    $indice = SucursalIndice::firstOrCreate(
                        ['id_sucursal' => $venta->id_sucursal, 'tipo_credito' => 'C'],
                        ['ultimo_indice' => 0]
                    );
                    $indice->increment('ultimo_indice');

                    $nuevoCredito = Credito::create([
                        'id_cliente'       => $clienteDestino->id,
                        'id_sucursal'      => $venta->id_sucursal,
                        'id_autorizado'    => null,
                        'id_presentacion'  => $presentacion->id,
                        'credito'          => (string) $indice->ultimo_indice,
                        'tipo_credito'     => 'C',
                        'importe_original' => $totalVenta,
                        'cantidad_cuotas'  => $cuotasNum,
                        'valor_cuota_ref'  => $valorCuotaRef,
                        'fecha_credito'    => $venta->fecha ? $venta->fecha->toDateString() : now()->toDateString(),
                    ]);

                    for ($i = 1; $i <= $cuotasNum; $i++) {
                        Cuota::create([
                            'id_credito'         => $nuevoCredito->id,
                            'num_cuota'          => $i,
                            'valor_base'         => $valorCuotaRef,
                            'intereses'          => 0,
                            'entrego'            => 0,
                            'saldo_actual'       => $valorCuotaRef,
                            'fecha_ultimo_envio' => null,
                            'estado_bancario'    => null,
                        ]);
                    }

                    $nuevoCredito->load('sucursal');
                    $totalPagare = round($valorCuotaRef * $cuotasNum, 2);
                    $msgNov = "CAMBIO MEDIO DE PAGO (Factura {$venta->comprobante}): Alta de Crédito {$nuevoCredito->full_identificador} ({$cuotasNum} cuota(s) de $" . number_format($valorCuotaRef, 2, ',', '.') . " = $" . number_format($totalPagare, 2, ',', '.') . ", Lote #{$presentacion->numero}). Anterior: {$medioAnteriorLabel}. Motivo: {$motivo}";
                    if ($autorizadoVendedor && $estadoCred && !$estadoCred['habilitado']) {
                        $msgNov .= " [AUTORIZACIÓN EXCEPCIONAL POR VENDEDOR: {$user?->name}]";
                    }
                    $clienteDestino->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => $msgNov,
                        'origen_accion'  => 'cambio_medio_pago',
                    ]);
                }

                // E. Actualizar cabecera de la venta (el total facturado NO cambia)
                $nuevoPagoItem = [[
                    'id_medio_pago' => $nuevoMedioModel->id,
                    'medio_pago'    => $nuevoMedioModel->codigo,
                    'nombre'        => $nuevoMedioModel->nombre,
                    'monto'         => $totalVenta,
                    'cupon'         => $cupon,
                    'tipo_base'     => $nuevoMedioModel->tipo_base,
                ]];

                $trazaObs = "[Cambio Medio Pago " . now()->format('d/m/Y H:i') . " por " . ($user?->name ?? 'Operador') . ": {$medioAnteriorLabel} → {$nuevoMedioModel->nombre}" . ($nuevoCredito ? " ({$cuotasNum}c - Créd {$nuevoCredito->full_identificador})" : '') . " | Motivo: {$motivo}]";

                $dfCambioMp = $venta->datos_fiscales ?? [];
                if ($compFavorNuevoCtaCte > 0) {
                    $dfCambioMp['saldo_a_favor_compensado_ctacte'] = $compFavorNuevoCtaCte;
                } else {
                    unset($dfCambioMp['saldo_a_favor_compensado_ctacte']);
                }

                $updateData = [
                    'medio_pago'          => $nuevoMedioModel->codigo,
                    'id_medio_pago'       => $nuevoMedioModel->id,
                    'pagos'               => $nuevoPagoItem,
                    'numero_cupon'        => $cupon,
                    'recargo'             => $esNuevoCredito ? $recargoFinanciacion : 0,
                    'id_credito'          => $nuevoCredito?->id,
                    'cuotas_credito'      => $esNuevoCredito ? $cuotasNum : null,
                    'valor_cuota_credito' => $esNuevoCredito ? $valorCuotaRef : null,
                    'observaciones'       => trim(($venta->observaciones ? $venta->observaciones . ' | ' : '') . $trazaObs),
                    'datos_fiscales'      => $dfCambioMp,
                ];

                if ($clienteDestino && (!$venta->id_cliente || $esNuevoCredito || $esNuevoSaldoFavor || $esNuevoCtaCte)) {
                    $updateData['id_cliente'] = $clienteDestino->id;
                    $updateData['cliente_nombre'] = $clienteDestino->nombre;
                    $updateData['cliente_documento'] = $clienteDestino->dni ?: $clienteDestino->cuit;
                }

                $venta->update($updateData);

                return [
                    'nuevoCredito' => $nuevoCredito,
                    'medioAnterior'=> $medioAnteriorLabel,
                    'medioNuevo'   => $nuevoMedioModel->nombre,
                ];
            });

            $msg = "Medio de pago actualizado de {$res['medioAnterior']} a {$res['medioNuevo']} (sin modificar el importe facturado).";
            $redirect = redirect()->route('ventas.show', $venta->id)->with('success', $msg);

            if ($res['nuevoCredito']) {
                $redirect
                    ->with('pagare_nuevo_url', route('creditos.pagare', $res['nuevoCredito']->id))
                    ->with('pagare_nuevo_codigo', $res['nuevoCredito']->full_identificador);
            }

            return $redirect;
        } catch (\Throwable $e) {
            Log::error("Error cambiando medio de pago en venta #{$venta->id}: " . $e->getMessage());
            return back()->with('error', 'No se pudo cambiar el medio de pago: ' . $e->getMessage());
        }
    }

    /**
     * Vista de impresión oficial de Factura / Comprobante (Ticket 80mm o formato A4).
     */
    public function imprimir(Request $request, Venta $venta)
    {
        $venta->load([
            'sucursal.provincia',
            'puntoVenta',
            'usuario',
            'cliente',
            'credito.cuotas',
            'items'
        ]);

        $formatoDefault = $venta->puntoVenta
            ? $venta->puntoVenta->formato_impresion
            : ($venta->tipo_emision === 'arca_wsfe' ? 'a4' : 'ticket');

        $formato = $request->get('formato', $formatoDefault); // 'ticket', 'a5', 'a4' o 'pagare'

        if ($formato === 'pagare') {
            if ($venta->id_credito) {
                return redirect()->route('creditos.pagare', $venta->id_credito);
            }
            return redirect()->route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'ticket']);
        }

        if (!in_array($formato, ['ticket', 'a5', 'a4'], true)) {
            $formato = $formatoDefault;
        }

        return view('ventas.imprimir', compact('venta', 'formato'));
    }

    /**
     * Envía la factura electrónica en PDF por correo electrónico (Gmail SMTP configurado).
     */
    public function enviarEmail(Request $request, Venta $venta)
    {
        $validated = $request->validate([
            'email'              => 'required|email|max:150',
            'guardar_en_cliente' => 'nullable|boolean',
        ], [
            'email.required' => 'Debe ingresar una dirección de email válida.',
            'email.email'    => 'El formato del correo electrónico no es válido.',
        ]);

        $emailDestino = trim($validated['email']);

        $venta->load([
            'sucursal.provincia',
            'puntoVenta',
            'usuario',
            'cliente',
            'credito.cuotas',
            'items',
        ]);

        try {
            \App\Services\MailConfigService::applyRuntimeConfig();

            // Opcional: guardar/actualizar el email en el legajo del cliente si corresponde
            if ($venta->cliente && ($request->boolean('guardar_en_cliente') || empty($venta->cliente->email))) {
                if (strtolower((string) $venta->cliente->email) !== strtolower($emailDestino)) {
                    $venta->cliente->update(['email' => $emailDestino]);
                }
            }

            // Generar PDF adjunto si DomPDF está instalado (si no, igual se envía el comprobante completo HTML con QR y CAE)
            $pdfBinary = null;
            if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
                $qrDataUri = null;
                if (!empty($venta->afip_qr)) {
                    try {
                        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=' . urlencode($venta->afip_qr);
                        $qrResp = \Illuminate\Support\Facades\Http::timeout(4)->get($qrUrl);
                        if ($qrResp->successful() && strlen($qrResp->body()) > 100) {
                            $qrDataUri = 'data:image/png;base64,' . base64_encode($qrResp->body());
                        }
                    } catch (\Throwable $eQr) {
                        // Continuar sin QR incrustado en PDF
                    }
                }

                $pdfBinary = \Barryvdh\DomPDF\Facade\Pdf::loadView('ventas.pdf', [
                    'venta'     => $venta,
                    'qrDataUri' => $qrDataUri,
                ])->setPaper('a5', 'landscape')->output();
            }

            \Illuminate\Support\Facades\Mail::to($emailDestino)->send(
                new \App\Mail\FacturaVentaMail($venta, $pdfBinary)
            );

            $msg = $pdfBinary
                ? "✓ Factura #{$venta->comprobante} enviada en PDF a {$emailDestino}."
                : "✓ Factura #{$venta->comprobante} enviada por email a {$emailDestino}.";
            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $msg]);
            }
            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            Log::error("Error enviando factura #{$venta->id} por email a {$emailDestino}: " . $e->getMessage());
            $errMsg = 'No se pudo enviar la factura por email: ' . $e->getMessage();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'error' => $errMsg], 422);
            }
            return back()->with('error', $errMsg);
        }
    }

    /**
     * Anulación controlada de venta y reincorporación de mercadería.
     */
    public function anular(Request $request, Venta $venta)
    {
        $request->validate([
            'motivo' => 'required|string|min:5|max:255',
        ]);

        if ($venta->estado === 'anulada') {
            return back()->with('error', 'La venta ya se encuentra anulada.');
        }

        // Si fue a crédito personal, verificar que no tenga cuotas pagadas
        if ($venta->credito) {
            if ($venta->credito->cuotas()->where('entrego', '>', 0)->exists()) {
                return back()->with('error', 'No se puede anular la venta: el crédito asociado posee cuotas con pagos registrados. Debe anular los cobros primero.');
            }
        }

        DB::transaction(function () use ($request, $venta) {
            // 1. Revertir stock si fue descontado (si parte vino del respaldo provisorio de San Martín, vuelve a San Martín)
            foreach ($venta->items as $item) {
                if ($item->descuenta_stock && $item->id_producto) {
                    $producto = $item->producto;
                    if ($producto) {
                        $cantTotal = (float) $item->cantidad;
                        $restituidoRespaldo = StockFallbackService::revertirRespaldoEnAnulacion(
                            $venta,
                            $producto,
                            $cantTotal,
                            (float) $item->precio_unitario,
                            (string) $request->motivo,
                            auth()->id()
                        );

                        $cantLocal = round(max(0.0, $cantTotal - $restituidoRespaldo), 2);
                        if ($cantLocal > 0) {
                            $stockRow = ProductoStock::where('producto_id', $producto->id)
                                ->where('sucursal_id', $venta->id_sucursal)
                                ->first();

                            if ($stockRow) {
                                $stockAnt = (float) $stockRow->stock;
                                $stockNue = round($stockAnt + $cantLocal, 2);
                                $stockRow->update(['stock' => $stockNue]);

                                ProductoMovimiento::create([
                                    'producto_id'      => $producto->id,
                                    'sucursal_id'      => $venta->id_sucursal,
                                    'tipo'             => 'ajuste_alta',
                                    'cantidad'         => $cantLocal,
                                    'stock_anterior'   => $stockAnt,
                                    'stock_nuevo'      => $stockNue,
                                    'precio_costo'     => $producto->precio_costo ?? 0,
                                    'precio_venta'     => $item->precio_unitario,
                                    'usuario_id'       => auth()->id(),
                                    'comprobante'      => $venta->comprobante,
                                    'motivo'           => "Anulación de Factura {$venta->comprobante}: {$request->motivo}",
                                    'referencia_type'  => Venta::class,
                                    'referencia_id'    => $venta->id,
                                ]);
                            }
                        }
                    }
                }
            }

            // 2. Anular crédito si existiese
            if ($venta->credito) {
                $credito = $venta->credito;
                $credito->cuotas()->delete();
                $credito->delete();
            }

            // 2b. Reintegrar Saldo a Favor y revertir Cuenta Corriente si la venta anulada los utilizó
            $saldoFavorUsado = 0.0;
            $ctaCteUsado = 0.0;
            if (!empty($venta->pagos) && is_array($venta->pagos)) {
                foreach ($venta->pagos as $p) {
                    if (($p['medio_pago'] ?? '') === 'saldo_a_favor' || ($p['tipo_base'] ?? '') === 'saldo_favor') {
                        $saldoFavorUsado += (float) ($p['monto'] ?? 0);
                    }
                    if (($p['medio_pago'] ?? '') === 'cuenta_corriente' || ($p['tipo_base'] ?? '') === 'ctacte') {
                        $ctaCteUsado += (float) ($p['monto'] ?? 0);
                    }
                }
            } elseif ($venta->medio_pago === 'saldo_a_favor') {
                $saldoFavorUsado = (float) $venta->total;
            } elseif ($venta->medio_pago === 'cuenta_corriente') {
                $ctaCteUsado = (float) $venta->total;
            }

            $compensadoFavorCtaCte = min($ctaCteUsado, max(0.0, round((float) ($venta->datos_fiscales['saldo_a_favor_compensado_ctacte'] ?? 0), 2)));
            $ctaCteNetoRevertir = round(max(0.0, $ctaCteUsado - $compensadoFavorCtaCte), 2);

            if ($ctaCteNetoRevertir > 0 && $venta->id_cliente) {
                $cliLockCta = Cliente::lockForUpdate()->find($venta->id_cliente);
                if ($cliLockCta) {
                    $saldoNuevoCta = round((float) ($cliLockCta->saldo ?? 0) + $ctaCteNetoRevertir, 2);
                    if (abs($saldoNuevoCta) < 0.01) {
                        $saldoNuevoCta = 0.00;
                    }
                    $cliLockCta->update(['saldo' => $saldoNuevoCta]);
                    $cliLockCta->novedades()->create([
                        'user_id'        => auth()->id(),
                        'usuario_nombre' => auth()->user()?->name ?? 'Operador',
                        'mensaje'        => "ANULACIÓN FACTURA {$venta->comprobante}: Se revirtieron $" . number_format($ctaCteNetoRevertir, 2, ',', '.') . " de Cuenta Corriente. Motivo: {$request->motivo}",
                        'origen_accion'  => 'cuenta_corriente',
                    ]);
                }
            }

            $acreditarRestoAFavor = $request->boolean('acreditar_saldo_favor');
            $montoAAcreditar = round($saldoFavorUsado + $compensadoFavorCtaCte, 2);

            if ($acreditarRestoAFavor && !$venta->credito) {
                // Si el operador eligió dejar el importe cobrado como saldo a favor del cliente (evitando duplicar el saldo a favor ya reintegrado)
                $montoExtra = max(0, round((float) $venta->total - $saldoFavorUsado, 2));
                $montoAAcreditar = round($montoAAcreditar + $montoExtra, 2);
            }

            $mensajeSaldoFavor = '';
            if ($montoAAcreditar > 0 && $venta->id_cliente) {
                $cliLock = Cliente::lockForUpdate()->find($venta->id_cliente);
                if ($cliLock) {
                    $saldoNuevo = round((float) ($cliLock->saldo_a_favor ?? 0) + $montoAAcreditar, 2);
                    $cliLock->update(['saldo_a_favor' => $saldoNuevo]);
                    $cliLock->novedades()->create([
                        'user_id'        => auth()->id(),
                        'usuario_nombre' => auth()->user()?->name ?? 'Operador',
                        'mensaje'        => "ANULACIÓN FACTURA {$venta->comprobante}: Se acreditaron $" . number_format($montoAAcreditar, 2, ',', '.') . " en Saldo a Favor del cliente. Nuevo saldo a favor: $" . number_format($saldoNuevo, 2, ',', '.') . ". Motivo: {$request->motivo}",
                        'origen_accion'  => 'saldo_a_favor',
                    ]);
                    $mensajeSaldoFavor = " Se acreditaron $" . number_format($montoAAcreditar, 2, ',', '.') . " en el Saldo a Favor del cliente.";
                }
            }

            // 3. Emisión de Nota de Crédito Fiscal según el canal emisor
            $mensajeFiscal = '';
            if ($venta->tipo_emision === 'arca_wsfe' && !empty($venta->cae) && $venta->puntoVenta) {
                try {
                    $arcaService = app(ArcaWsfeService::class);
                    $resNc = $arcaService->emitirNotaCredito($venta->puntoVenta, $venta, $request->motivo);
                    $datosFiscales = $venta->datos_fiscales ?? [];
                    $datosFiscales['nota_credito'] = $resNc;
                    $venta->datos_fiscales = $datosFiscales;
                    $mensajeFiscal = " Se generó la Nota de Crédito ARCA N° {$resNc['numero_factura']} (CAE: {$resNc['cae']}).";
                } catch (\Throwable $eNc) {
                    Log::error("Fallo emitiendo Nota de Crédito ARCA: " . $eNc->getMessage());
                    throw new \Exception("No se pudo emitir la Nota de Crédito en ARCA: " . $eNc->getMessage());
                }
            } elseif ($venta->tipo_emision === 'fiscal_hasar') {
                $datosFiscales = $venta->datos_fiscales ?? [];
                $datosFiscales['nota_credito'] = [
                    'motivo'                  => $request->motivo,
                    'fecha'                   => now()->toDateTimeString(),
                    'pendiente_emision_hasar' => true,
                ];
                $venta->datos_fiscales = $datosFiscales;
                $mensajeFiscal = " Recuerde emitir el Ticket Nota de Crédito en el Controlador Fiscal Hasar.";
            }

            // 4. Marcar venta como anulada
            $venta->update([
                'estado'        => 'anulada',
                'observaciones' => trim(($venta->observaciones ? $venta->observaciones . " | " : "") . "ANULADA: " . $request->motivo . $mensajeFiscal . $mensajeSaldoFavor),
            ]);

            // 5. Si esta factura provino de un Presupuesto, liberar las cantidades facturadas en el presupuesto origen
            $idPresupOrig = $venta->datos_fiscales['presupuesto_origen']['id'] ?? null;
            if ($idPresupOrig) {
                $presupOrig = Venta::lockForUpdate()->find((int) $idPresupOrig);
                if ($presupOrig && !empty($presupOrig->datos_fiscales['facturas_presupuesto'])) {
                    $dfP = $presupOrig->datos_fiscales;
                    foreach ($dfP['facturas_presupuesto'] as &$fp) {
                        if ((int) ($fp['venta_id'] ?? 0) === (int) $venta->id) {
                            $fp['anulada'] = true;
                            $fp['fecha_anulacion'] = now()->format('d/m/Y H:i');
                        }
                    }
                    unset($fp);
                    $presupOrig->update(['datos_fiscales' => $dfP]);
                }
            }
        });

        return back()->with('success', "Venta #{$venta->comprobante} anulada correctamente.");
    }

    /**
     * Cambio / Devolución (parcial o total) de una factura emitida:
     * - Emite Nota de Crédito electrónica en ARCA (con CbtesAsoc) si corresponde
     * - Reingresa al stock únicamente los ítems y cantidades devueltas
     * - Acredita el importe en el Saldo a Favor del cliente (o registra retiro de caja si es devolución en efectivo)
     */
    public function devolver(Request $request, Venta $venta)
    {
        if ($venta->estado === 'anulada' || $venta->isNotaCredito() || $venta->isPresupuesto()) {
            return back()->with('error', 'No se puede registrar una devolución sobre este comprobante.');
        }

        $validated = $request->validate([
            'motivo'                => 'required|string|min:3|max:255',
            'destino_importe'       => 'required|in:saldo_a_favor,efectivo,sin_movimiento',
            'id_cliente_acreditar'  => 'nullable|integer|exists:clientes,id',
            'items'                 => 'required|array|min:1',
            'items.*.item_id'       => 'required|integer',
            'items.*.cantidad'      => 'required|numeric|min:0',
        ], [
            'motivo.required' => 'Debe indicar el motivo del cambio o devolución.',
            'items.required'  => 'Debe seleccionar al menos un producto a devolver.',
        ]);

        $venta->load(['items.producto', 'sucursal', 'puntoVenta', 'cliente']);

        // Calcular cantidades ya devueltas anteriormente para esta factura
        $devolucionesPrevias = $venta->datos_fiscales['devoluciones'] ?? [];
        $cantDevueltaPrevia = [];
        foreach ($devolucionesPrevias as $dev) {
            foreach ($dev['items'] ?? [] as $di) {
                $iid = (int) ($di['item_id'] ?? 0);
                $cantDevueltaPrevia[$iid] = ($cantDevueltaPrevia[$iid] ?? 0.0) + (float) ($di['cantidad'] ?? 0);
            }
        }

        // Factor de descuento global (si la venta tuvo descuento manual adicional sobre subtotal)
        $ratioNeto = 1.0;
        if ((float) $venta->subtotal > 0 && (float) $venta->total > 0 && (float) $venta->total < (float) $venta->subtotal) {
            $ratioNeto = (float) $venta->total / (float) $venta->subtotal;
        }

        $itemsMap = $venta->items->keyBy('id');
        $itemsADevolver = [];
        $totalDevolucion = 0.0;

        foreach ($validated['items'] as $row) {
            $itemId = (int) $row['item_id'];
            $cant = round((float) $row['cantidad'], 2);
            if ($cant <= 0) {
                continue;
            }

            /** @var VentaItem|null $ventaItem */
            $ventaItem = $itemsMap->get($itemId);
            if (!$ventaItem) {
                return back()->with('error', 'Uno de los ítems seleccionados no pertenece a esta factura.');
            }

            $yaDevuelta = (float) ($cantDevueltaPrevia[$itemId] ?? 0);
            $disponible = round((float) $ventaItem->cantidad - $yaDevuelta, 2);
            if ($cant > ($disponible + 0.001)) {
                return back()->with('error', "La cantidad a devolver de '{$ventaItem->descripcion}' ({$cant}) supera el máximo disponible ({$disponible}).");
            }

            // Precio unitario neto del ítem (respetando descuento del renglón y descuento global proporcional)
            $unitNeto = ((float) $ventaItem->cantidad > 0)
                ? ((float) $ventaItem->subtotal / (float) $ventaItem->cantidad) * $ratioNeto
                : (float) $ventaItem->precio_unitario * $ratioNeto;
            $unitNeto = round($unitNeto, 2);
            $subLinea = round($unitNeto * $cant, 2);

            $itemsADevolver[] = [
                'venta_item'      => $ventaItem,
                'cantidad'        => $cant,
                'precio_unitario' => $unitNeto,
                'subtotal'        => $subLinea,
            ];
            $totalDevolucion += $subLinea;
        }

        $totalDevolucion = round($totalDevolucion, 2);
        if (empty($itemsADevolver) || $totalDevolucion <= 0) {
            return back()->with('error', 'Debe indicar una cantidad mayor a cero en al menos un producto a devolver.');
        }

        // No permitir superar el saldo neto aún no devuelto de la factura
        $totalDevueltoPrevio = array_sum(array_map(fn($d) => (float) ($d['total'] ?? 0), $devolucionesPrevias));
        $maxImporteRestante = max(0, round((float) $venta->total - $totalDevueltoPrevio, 2));
        if ($totalDevolucion > ($maxImporteRestante + 0.05)) {
            $totalDevolucion = $maxImporteRestante;
        }

        $destino = $validated['destino_importe'];
        $idClienteDestino = $validated['id_cliente_acreditar'] ?: $venta->id_cliente;
        if ($destino === 'saldo_a_favor' && !$idClienteDestino) {
            return back()->with('error', 'Para acreditar el importe como Saldo a Favor debe seleccionar un cliente registrado.');
        }

        $cajaActiva = CajaSesion::activaParaSucursal($venta->id_sucursal);
        if ($destino === 'efectivo' && !$cajaActiva) {
            return back()->with('error', 'Para registrar una devolución en efectivo debe haber una caja abierta en la sucursal.');
        }

        $tipoNc = match ($venta->tipo_comprobante) {
            'FACTURA_A' => 'NOTA_CREDITO_A',
            'FACTURA_C' => 'NOTA_CREDITO_C',
            default     => 'NOTA_CREDITO_B',
        };

        try {
            $resultado = DB::transaction(function () use (
                $venta,
                $itemsADevolver,
                $totalDevolucion,
                $destino,
                $idClienteDestino,
                $cajaActiva,
                $tipoNc,
                $validated
            ) {
                $user = auth()->user();
                $sucursal = $venta->sucursal;
                $puntoVenta = $venta->puntoVenta ?: PuntoVenta::where('id_sucursal', $venta->id_sucursal)->where('activo', true)->first();
                $pvNumero = $puntoVenta ? $puntoVenta->numero : ($venta->punto_venta ?: $venta->id_sucursal);
                $numInterno = $sucursal ? $sucursal->siguienteNumeroComprobante() : (int) (Venta::max('numero_factura') + 1);
                $comprobanteNc = sprintf('NC-%05d-%08d', $pvNumero, $numInterno);

                $clienteDestino = $idClienteDestino ? Cliente::lockForUpdate()->find($idClienteDestino) : null;

                // 1. Crear registro de comprobante Nota de Crédito en ventas
                $nc = Venta::create([
                    'id_sucursal'       => $venta->id_sucursal,
                    'id_punto_venta'    => $puntoVenta?->id,
                    'tipo_emision'      => $venta->tipo_emision,
                    'id_usuario'        => $user?->id ?? 1,
                    'id_cliente'        => $clienteDestino?->id ?? $venta->id_cliente,
                    'id_caja_sesion'    => $cajaActiva?->id,
                    'cliente_nombre'    => $clienteDestino?->nombre ?? $venta->cliente_nombre,
                    'cliente_documento' => $clienteDestino?->dni ?? $venta->cliente_documento,
                    'punto_venta'       => $pvNumero,
                    'numero_factura'    => $numInterno,
                    'comprobante'       => $comprobanteNc,
                    'tipo_comprobante'  => $tipoNc,
                    'fecha'             => now(),
                    'medio_pago'        => $destino === 'saldo_a_favor' ? 'saldo_a_favor' : ($destino === 'efectivo' ? 'efectivo' : 'otros'),
                    'pagos'             => [[
                        'medio_pago' => $destino === 'saldo_a_favor' ? 'saldo_a_favor' : ($destino === 'efectivo' ? 'efectivo' : 'otros'),
                        'nombre'     => $destino === 'saldo_a_favor' ? 'Acreditado en Saldo a Favor' : ($destino === 'efectivo' ? 'Devolución en Efectivo' : 'Nota de Crédito'),
                        'monto'      => $totalDevolucion,
                        'tipo_base'  => $destino === 'saldo_a_favor' ? 'saldo_favor' : ($destino === 'efectivo' ? 'efectivo' : 'otro'),
                    ]],
                    'subtotal'          => $totalDevolucion,
                    'recargo'           => 0,
                    'descuento'         => 0,
                    'total'             => $totalDevolucion,
                    'estado'            => 'completada',
                    'observaciones'     => "Devolución/Cambio sobre Factura {$venta->comprobante}. Motivo: {$validated['motivo']}",
                    'datos_fiscales'    => [
                        'venta_origen_id'          => $venta->id,
                        'venta_origen_comprobante' => $venta->comprobante,
                        'destino_importe'          => $destino,
                    ],
                ]);

                // 2. Emitir Nota de Crédito en ARCA si la factura original fue ARCA con CAE
                if ($venta->tipo_emision === 'arca_wsfe' && !empty($venta->cae) && $puntoVenta) {
                    $arcaService = app(ArcaWsfeService::class);
                    $resNc = $arcaService->emitirNotaCredito($puntoVenta, $venta, $validated['motivo'], $totalDevolucion);

                    $dfNc = $nc->datos_fiscales ?? [];
                    $dfNc = array_merge($dfNc, $resNc);

                    $nc->update([
                        'numero_factura'  => $resNc['numero_factura'],
                        'comprobante'     => sprintf('NC-%05d-%08d', $pvNumero, $resNc['numero_factura']),
                        'cae'             => $resNc['cae'],
                        'cae_vencimiento' => $resNc['cae_vencimiento'],
                        'afip_qr'         => $resNc['afip_qr'],
                        'datos_fiscales'  => $dfNc,
                    ]);
                }

                // 3. Guardar ítems de la NC y reingresar al stock los productos devueltos
                $resumenItems = [];
                foreach ($itemsADevolver as $row) {
                    /** @var VentaItem $origItem */
                    $origItem = $row['venta_item'];

                    VentaItem::create([
                        'id_venta'             => $nc->id,
                        'id_producto'          => $origItem->id_producto,
                        'codigo_producto'      => $origItem->codigo_producto,
                        'descripcion'          => $origItem->descripcion,
                        'cantidad'             => $row['cantidad'],
                        'precio_unitario'      => $row['precio_unitario'],
                        'descuento_porcentaje' => 0,
                        'descuento'            => 0,
                        'subtotal'             => $row['subtotal'],
                        'descuenta_stock'      => false,
                    ]);

                    if ($origItem->id_producto) {
                        $producto = $origItem->producto;
                        if ($producto && $producto->controla_stock) {
                            $stockRow = ProductoStock::firstOrCreate(
                                ['producto_id' => $producto->id, 'sucursal_id' => $venta->id_sucursal],
                                ['stock' => 0, 'precio_venta' => $producto->precio_venta]
                            );
                            $stockAnt = (float) $stockRow->stock;
                            $stockNue = round($stockAnt + $row['cantidad'], 2);
                            $stockRow->update(['stock' => $stockNue]);

                            ProductoMovimiento::create([
                                'producto_id'      => $producto->id,
                                'sucursal_id'      => $venta->id_sucursal,
                                'tipo'             => 'devolucion',
                                'cantidad'         => $row['cantidad'],
                                'stock_anterior'   => $stockAnt,
                                'stock_nuevo'      => $stockNue,
                                'precio_costo'     => $producto->precio_costo ?? 0,
                                'precio_venta'     => $row['precio_unitario'],
                                'usuario_id'       => $user?->id,
                                'comprobante'      => $nc->comprobante,
                                'motivo'           => "Cambio/Devolución ({$nc->comprobante} sobre {$venta->comprobante}): {$validated['motivo']}",
                                'referencia_type'  => Venta::class,
                                'referencia_id'    => $nc->id,
                            ]);
                        }
                    }

                    $resumenItems[] = [
                        'item_id'     => $origItem->id,
                        'descripcion' => $origItem->descripcion,
                        'cantidad'    => $row['cantidad'],
                        'subtotal'    => $row['subtotal'],
                    ];
                }

                // 4. Acreditar Saldo a Favor del cliente (compensando primero deuda de Cta. Cte. si existiera) o registrar retiro en efectivo de Caja
                if ($destino === 'saldo_a_favor' && $clienteDestino) {
                    $cliDestLock = Cliente::lockForUpdate()->findOrFail($clienteDestino->id);
                    $resCred = $cliDestLock->acreditarConCompensacionCtaCte($totalDevolucion);

                    $partesDev = [];
                    if ($resCred['aplicado_ctacte'] > 0) {
                        $partesDev[] = "descontados $" . number_format($resCred['aplicado_ctacte'], 2, ',', '.') . " de Cuenta Corriente (deuda Cta. Cte. restante: $" . number_format($resCred['deuda_ctacte_nueva'], 2, ',', '.') . ")";
                    }
                    if ($resCred['excedente_favor'] > 0) {
                        $partesDev[] = "+$" . number_format($resCred['excedente_favor'], 2, ',', '.') . " acreditados como Saldo a Favor (nuevo saldo a favor: $" . number_format($resCred['saldo_favor_nuevo'], 2, ',', '.') . ")";
                    }
                    $cliDestLock->novedades()->create([
                        'user_id'        => $user?->id,
                        'usuario_nombre' => $user?->name ?? 'Operador',
                        'mensaje'        => "DEVOLUCIÓN / CAMBIO ({$nc->comprobante} sobre Factura {$venta->comprobante}): " . implode(' y ', $partesDev) . ". Motivo: {$validated['motivo']}",
                        'origen_accion'  => $resCred['aplicado_ctacte'] > 0 ? 'cuenta_corriente' : 'saldo_a_favor',
                    ]);
                } elseif ($destino === 'efectivo' && $cajaActiva) {
                    CajaMovimiento::create([
                        'id_caja_sesion' => $cajaActiva->id,
                        'id_usuario'     => $user?->id ?? 1,
                        'tipo'           => 'retiro',
                        'monto'          => $totalDevolucion,
                        'motivo'         => "Devolución en efectivo por {$nc->comprobante} (Fact. {$venta->comprobante}): {$validated['motivo']}",
                        'comprobante'    => $nc->comprobante,
                    ]);
                }

                // 5. Registrar traza de devolución en la factura original
                $datosOrig = $venta->datos_fiscales ?? [];
                $datosOrig['devoluciones'] = $datosOrig['devoluciones'] ?? [];
                $datosOrig['devoluciones'][] = [
                    'nc_id'          => $nc->id,
                    'nc_comprobante' => $nc->comprobante,
                    'cae'            => $nc->cae,
                    'fecha'          => now()->toDateTimeString(),
                    'total'          => $totalDevolucion,
                    'destino'        => $destino,
                    'id_cliente'     => $clienteDestino?->id,
                    'motivo'         => $validated['motivo'],
                    'items'          => $resumenItems,
                ];
                $venta->update(['datos_fiscales' => $datosOrig]);

                return [
                    'nc'             => $nc,
                    'clienteDestino' => $clienteDestino,
                ];
            });

            /** @var Venta $nc */
            $nc = $resultado['nc'];
            $cliDest = $resultado['clienteDestino'];

            $msg = "Nota de Crédito {$nc->comprobante} emitida por $ " . number_format($totalDevolucion, 2, ',', '.') . " y stock reingresado.";
            if ($nc->cae) {
                $msg .= " CAE ARCA: {$nc->cae}.";
            }
            if ($destino === 'saldo_a_favor' && $cliDest) {
                $msg .= " Acreditado en el Saldo a Favor de {$cliDest->nombre}.";
            } elseif ($destino === 'efectivo') {
                $msg .= " Registrado como egreso de efectivo en Caja.";
            }

            return redirect()->route('ventas.show', $venta->id)
                ->with('success', $msg)
                ->with('nc_generada_id', $nc->id)
                ->with('nc_generada_comprobante', $nc->comprobante)
                ->with('nc_cliente_id', $cliDest?->id)
                ->with('nc_monto_acreditado', $destino === 'saldo_a_favor' ? $totalDevolucion : 0);
        } catch (\Throwable $e) {
            Log::error("Error en devolución de venta #{$venta->id}: " . $e->getMessage());
            return back()->with('error', 'No se pudo registrar la devolución: ' . $e->getMessage());
        }
    }

    /**
     * Cambio / Devolución directa desde el POS en un solo paso:
     * - Reingresa al stock la mercadería devuelta (sin exigir stock previo)
     * - Descuenta del stock la mercadería nueva que lleva el cliente (si lleva)
     * - Si totalLleva > totalDevuelve: factura en ARCA únicamente la DIFERENCIA (con el medio de pago elegido)
     * - Si totalLleva == totalDevuelve: genera comprobante interno de cambio ($0, sin factura ARCA)
     * - Si totalLleva < totalDevuelve: emite Nota de Crédito por la diferencia y la acredita en Cta. Cte., Saldo a Favor o Efectivo
     */
    public function cambioDirecto(Request $request)
    {
        $input = $request->all();
        if (isset($input['cliente_documento']) && $input['cliente_documento'] !== null) {
            $docNorm = trim((string) $input['cliente_documento']);
            $input['cliente_documento'] = $docNorm === '' ? null : $docNorm;
        }
        if (isset($input['cliente_nombre']) && $input['cliente_nombre'] !== null) {
            $input['cliente_nombre'] = trim((string) $input['cliente_nombre']);
        }
        foreach (['items_devuelve', 'items_lleva'] as $kList) {
            if (isset($input[$kList]) && is_array($input[$kList])) {
                foreach ($input[$kList] as &$row) {
                    if (isset($row['codigo_producto']) && $row['codigo_producto'] !== null) {
                        $row['codigo_producto'] = (string) $row['codigo_producto'];
                    }
                    if (isset($row['descripcion']) && $row['descripcion'] !== null) {
                        $row['descripcion'] = (string) $row['descripcion'];
                    }
                }
                unset($row);
            }
        }
        $request->replace($input);

        try {
            $validated = $request->validate([
                'id_sucursal'                       => 'nullable|exists:sucursales,id',
                'id_punto_venta'                    => 'nullable|exists:puntos_venta,id',
                'id_cliente'                        => 'nullable|exists:clientes,id',
                'cliente_nombre'                    => 'nullable|string|max:191',
                'cliente_documento'                 => 'nullable|string|max:30',
                'tipo_factura'                      => 'nullable|in:FACTURA_B,FACTURA_A,FACTURA_C',
                'medio_pago'                        => 'nullable|string|max:50',
                'cuotas'                            => 'nullable|integer|min:1|max:12',
                'numero_cupon'                      => 'nullable|string|max:100',
                'autorizado_vendedor'               => 'nullable|boolean',
                'reajustar_stock_faltante'          => 'nullable|boolean',
                'destino_favor'                     => 'nullable|in:saldo_a_favor,cuenta_corriente,efectivo,sin_movimiento',
                'observaciones'                     => 'nullable|string|max:500',
                'items_devuelve'                    => 'required|array|min:1',
                'items_devuelve.*.id_producto'      => 'nullable|exists:productos,id',
                'items_devuelve.*.codigo_producto'  => 'nullable|string|max:100',
                'items_devuelve.*.descripcion'      => 'required|string|max:255',
                'items_devuelve.*.cantidad'         => 'required|numeric|min:0.01',
                'items_devuelve.*.precio_unitario'  => 'required|numeric|min:0',
                'items_lleva'                       => 'nullable|array',
                'items_lleva.*.id_producto'         => 'nullable|exists:productos,id',
                'items_lleva.*.codigo_producto'     => 'nullable|string|max:100',
                'items_lleva.*.descripcion'         => 'required|string|max:255',
                'items_lleva.*.cantidad'            => 'required|numeric|min:0.01',
                'items_lleva.*.precio_unitario'     => 'required|numeric|min:0',
                'items_lleva.*.reajustar_recuento'  => 'nullable|boolean',
            ], [
                'items_devuelve.required' => 'Debe cargar al menos un artículo que el cliente devuelve.',
                'items_devuelve.min'      => 'Debe cargar al menos un artículo que el cliente devuelve.',
            ]);
        } catch (ValidationException $e) {
            return response()->json(['error' => collect($e->errors())->flatten()->first() ?: 'Datos inválidos.'], 422);
        }

        $sucursalId = (int) ($validated['id_sucursal'] ?? config('app.sucursal_activa.id') ?? auth()->user()?->id_sucursal ?? 1);
        $sucursal = Sucursal::findOrFail($sucursalId);
        $user = auth()->user();

        $cajaActiva = CajaSesion::activaParaSucursal($sucursal->id);
        if (!$cajaActiva) {
            return response()->json([
                'error'             => "Debe abrir la caja diaria de {$sucursal->nombre} antes de operar.",
                'requiere_apertura' => true,
            ], 422);
        }

        $itemsDevuelve = $validated['items_devuelve'];
        $itemsLleva = $validated['items_lleva'] ?? [];

        $totalDevuelve = 0.0;
        foreach ($itemsDevuelve as &$itD) {
            $sub = round((float) $itD['cantidad'] * (float) $itD['precio_unitario'], 2);
            $itD['subtotal'] = $sub;
            $totalDevuelve += $sub;
        }
        unset($itD);
        $totalDevuelve = round($totalDevuelve, 2);

        $totalLleva = 0.0;
        foreach ($itemsLleva as &$itL) {
            $sub = round((float) $itL['cantidad'] * (float) $itL['precio_unitario'], 2);
            $itL['subtotal'] = $sub;
            $totalLleva += $sub;
        }
        unset($itL);
        $totalLleva = round($totalLleva, 2);

        $diferencia = round($totalLleva - $totalDevuelve, 2);
        $cliente = !empty($validated['id_cliente']) ? Cliente::find($validated['id_cliente']) : null;
        $clienteNombre = $cliente?->nombre ?? (trim((string) ($validated['cliente_nombre'] ?? '')) ?: 'CONSUMIDOR FINAL');
        $clienteDoc = $cliente?->dni ?? ($validated['cliente_documento'] ?? null);
        $cuitLegajoCambio = preg_replace('/\D/', '', (string) ($cliente?->cuit ?? ''));
        if (strtoupper((string) ($validated['tipo_factura'] ?? '')) === 'FACTURA_A' && strlen($cuitLegajoCambio) === 11) {
            $clienteDoc = $cuitLegajoCambio;
        }

        $tipoFacturaBase = $validated['tipo_factura'] ?? 'FACTURA_B';
        if ($tipoFacturaBase === 'FACTURA_A') {
            $docNum = preg_replace('/\D/', '', (string) ($clienteDoc ?? ''));
            if (strlen($docNum) !== 11) {
                return response()->json(['error' => 'Para Factura A / NC A se requiere un CUIT válido de 11 dígitos.'], 422);
            }
        }

        $medioPago = $validated['medio_pago'] ?? 'efectivo';
        $medioPagoModel = \App\Models\MedioPago::where('codigo', $medioPago)->first();
        $esCredito = ($diferencia > 0 && ($medioPago === 'credito_personal' || $medioPagoModel?->tipo_base === 'credito'));
        $esCtaCte = ($diferencia > 0 && ($medioPago === 'cuenta_corriente' || $medioPagoModel?->tipo_base === 'ctacte'));
        $esSaldoFavor = ($diferencia > 0 && ($medioPago === 'saldo_a_favor' || $medioPagoModel?->tipo_base === 'saldo_favor'));
        $autorizadoVendedor = $request->boolean('autorizado_vendedor');
        $reajustarStockFaltante = $request->boolean('reajustar_stock_faltante');
        $destinoFavor = $validated['destino_favor'] ?? ($cliente ? ($cliente->deuda_cuenta_corriente > 0 ? 'cuenta_corriente' : 'saldo_a_favor') : 'efectivo');

        // Validaciones previas según el caso de diferencia
        $presentacion = null;
        $cuotasNum = 1;
        $valorCuotaRef = $diferencia;
        $recargoFinanciacion = 0.0;

        if ($diferencia > 0) {
            if (($esCredito || $esCtaCte || $esSaldoFavor) && !$cliente) {
                return response()->json(['error' => 'Debe seleccionar un cliente registrado para usar este medio de pago.'], 422);
            }
            if ($esSaldoFavor && $diferencia > ((float) ($cliente->saldo_a_favor ?? 0) + 0.01)) {
                return response()->json(['error' => 'Saldo a favor insuficiente en la cuenta del cliente.'], 422);
            }
            if ($esCtaCte && !$autorizadoVendedor) {
                if ($cliente->suspendido) {
                    return response()->json(['error' => 'El cliente está suspendido para operar en Cuenta Corriente.'], 422);
                }
                $estCta = $cliente->estadoCrediticio($diferencia);
                if ($estCta['limite_total'] > 0 && ($estCta['deuda_acumulada'] + $diferencia) > ($estCta['limite_total'] + 0.01)) {
                    return response()->json(['error' => 'La diferencia supera el límite disponible consolidado del cliente ($ ' . number_format($estCta['limite_disponible'], 2, ',', '.') . ').'], 422);
                }
            }
            if ($esCredito) {
                $presentacion = Presentacion::activaParaSucursal($sucursal->id);
                if (!$presentacion || $presentacion->fecha_fin !== null) {
                    return response()->json(['error' => 'No hay una presentación abierta para asentar el crédito personal.'], 422);
                }
                $cuotasNum = max(1, min(12, (int) ($validated['cuotas'] ?? 1)));
                $estadoCred = $cliente->estadoCrediticio($diferencia);
                if (!$estadoCred['habilitado'] && !$autorizadoVendedor) {
                    return response()->json(['error' => 'No se puede otorgar Crédito Personal: ' . implode(' ', $estadoCred['motivos_bloqueo'])], 422);
                }
                $calc = self::calcularFinanciacion(
                    $diferencia,
                    self::normalizarFactorInteres($presentacion),
                    $cuotasNum,
                    (bool) ($presentacion->primera_cuota_sin_interes ?? true)
                );
                $recargoFinanciacion = $calc['recargo'];
                $valorCuotaRef = $calc['valor_cuota'];
            }
        } elseif ($diferencia < 0) {
            if (in_array($destinoFavor, ['saldo_a_favor', 'cuenta_corriente'], true) && !$cliente) {
                return response()->json(['error' => 'Para acreditar la diferencia a favor o descontar de Cuenta Corriente debe seleccionar un cliente registrado.'], 422);
            }
        }

        $idPuntoVenta = $validated['id_punto_venta'] ?? session('terminal_punto_venta_id');
        $puntoVenta = $idPuntoVenta
            ? PuntoVenta::where('id_sucursal', $sucursal->id)->find($idPuntoVenta)
            : PuntoVenta::where('id_sucursal', $sucursal->id)->where('activo', true)->first();

        $productoSinStockError = null;

        try {
            $resultado = DB::transaction(function () use (
                $sucursal,
                $user,
                $cajaActiva,
                $puntoVenta,
                $cliente,
                $clienteNombre,
                $clienteDoc,
                $itemsDevuelve,
                $itemsLleva,
                $totalDevuelve,
                $totalLleva,
                $diferencia,
                $tipoFacturaBase,
                $medioPago,
                $medioPagoModel,
                $esCredito,
                $esCtaCte,
                $esSaldoFavor,
                $presentacion,
                $cuotasNum,
                $valorCuotaRef,
                $recargoFinanciacion,
                $destinoFavor,
                $reajustarStockFaltante,
                $validated,
                &$productoSinStockError
            ) {
                $pvNumero = $puntoVenta ? $puntoVenta->numero : $sucursal->id;
                $obsUsuario = trim((string) ($validated['observaciones'] ?? ''));

                $resumenDev = array_map(fn($d) => "{$d['cantidad']}x {$d['descripcion']} ($" . number_format($d['subtotal'], 2, ',', '.') . ")", $itemsDevuelve);
                $resumenLleva = array_map(fn($l) => "{$l['cantidad']}x {$l['descripcion']} ($" . number_format($l['subtotal'], 2, ',', '.') . ")", $itemsLleva);
                $notaCambio = 'CAMBIO DIRECTO | Devuelve: ' . implode(', ', $resumenDev)
                    . (!empty($resumenLleva) ? ' | Lleva: ' . implode(', ', $resumenLleva) : ' | Sin prendas nuevas')
                    . ($obsUsuario !== '' ? " | {$obsUsuario}" : '');

                $tipoNc = match ($tipoFacturaBase) {
                    'FACTURA_A' => 'NOTA_CREDITO_A',
                    'FACTURA_C' => 'NOTA_CREDITO_C',
                    default     => 'NOTA_CREDITO_B',
                };

                $tieneLlevados = count($itemsLleva) > 0;
                $montoFavor = $diferencia < 0 ? round(abs($diferencia), 2) : 0.00;
                $montoFacturar = $diferencia > 0 ? round($diferencia, 2) : 0.00;

                // -----------------------------------------------------------------
                // A. SIEMPRE registrar lo devuelto como Nota de Crédito ($nc)
                //    - Si diferencia < 0: emite en ARCA SOLO la diferencia ($montoFavor)
                //    - Si diferencia >= 0: NC interna sin ARCA (cubierta/aplicada a la nueva venta, total = $0)
                // -----------------------------------------------------------------
                $numNc = $sucursal->siguienteNumeroComprobante();
                $comprobanteNc = sprintf('NC-%05d-%08d', $pvNumero, $numNc);
                $ncEsFiscal = ($diferencia < 0);
                $ncTotal = $ncEsFiscal ? $montoFavor : 0.00;
                $ncDescuento = $ncEsFiscal ? $totalLleva : $totalDevuelve;

                $nc = Venta::create([
                    'id_sucursal'         => $sucursal->id,
                    'id_punto_venta'      => $puntoVenta?->id,
                    'tipo_emision'        => $ncEsFiscal ? $puntoVenta?->tipo_emision : null,
                    'id_usuario'          => $user?->id ?? 1,
                    'id_cliente'          => $cliente?->id,
                    'id_caja_sesion'      => $cajaActiva->id,
                    'cliente_nombre'      => $clienteNombre,
                    'cliente_documento'   => $clienteDoc,
                    'punto_venta'         => $pvNumero,
                    'numero_factura'      => $numNc,
                    'comprobante'         => $comprobanteNc,
                    'tipo_comprobante'    => $tipoNc,
                    'fecha'               => now(),
                    'medio_pago'          => $ncEsFiscal
                        ? match ($destinoFavor) {
                            'efectivo'         => 'efectivo',
                            'cuenta_corriente' => 'cuenta_corriente',
                            'saldo_a_favor'    => 'saldo_a_favor',
                            default            => 'cambio',
                        }
                        : 'cambio',
                    'pagos'               => [[
                        'medio_pago' => $ncEsFiscal ? $destinoFavor : 'cambio',
                        'nombre'     => $ncEsFiscal
                            ? match ($destinoFavor) {
                                'cuenta_corriente' => 'Descontado de Cuenta Corriente',
                                'saldo_a_favor'    => 'Acreditado en Saldo a Favor',
                                'efectivo'         => 'Devuelto en Efectivo',
                                default            => 'Nota de Crédito',
                            }
                            : 'Aplicado a Venta por Cambio',
                        'monto'      => $ncTotal,
                        'tipo_base'  => ($ncEsFiscal && $destinoFavor === 'efectivo') ? 'efectivo' : 'otro',
                    ]],
                    'subtotal'            => $totalDevuelve,
                    'recargo'             => 0,
                    'descuento'           => $ncDescuento,
                    'total'               => $ncTotal,
                    'estado'              => 'completada',
                    'observaciones'       => $notaCambio,
                    'datos_fiscales'      => [
                        'es_cambio_directo' => true,
                        'rol_cambio'        => 'nota_credito_devolucion',
                        'destino_favor'     => $ncEsFiscal ? $destinoFavor : null,
                        'total_devuelve'    => $totalDevuelve,
                        'total_lleva'       => $totalLleva,
                        'diferencia'        => $diferencia,
                        'items_devuelve'    => $itemsDevuelve,
                        'items_lleva'       => $itemsLleva,
                    ],
                ]);

                // Si sobra a favor del cliente (diferencia < 0), aplicar el saldo/egreso
                if ($ncEsFiscal && $montoFavor > 0) {
                    if ($destinoFavor === 'cuenta_corriente' && $cliente) {
                        $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                        $saldoAnt = round((float) ($cliLock->saldo ?? 0), 2);
                        $deudaAnt = $saldoAnt < 0 ? round(abs($saldoAnt), 2) : 0.0;
                        $descCta = min($montoFavor, $deudaAnt);
                        $excedente = round(max(0, $montoFavor - $descCta), 2);
                        $saldoNue = round($saldoAnt + $descCta, 2);
                        if (abs($saldoNue) < 0.01) {
                            $saldoNue = 0.00;
                        }
                        $cliLock->update([
                            'saldo'         => $saldoNue,
                            'saldo_a_favor' => round((float) ($cliLock->saldo_a_favor ?? 0) + $excedente, 2),
                        ]);
                        $cliLock->novedades()->create([
                            'user_id'        => $user?->id,
                            'usuario_nombre' => $user?->name ?? 'Operador',
                            'mensaje'        => "CAMBIO / DEVOLUCIÓN ({$comprobanteNc}): Descontados $" . number_format($descCta, 2, ',', '.') . " de Cta. Cte." . ($excedente > 0 ? " + $" . number_format($excedente, 2, ',', '.') . " a Saldo a Favor." : '.'),
                            'origen_accion'  => 'cuenta_corriente',
                        ]);
                    } elseif ($destinoFavor === 'saldo_a_favor' && $cliente) {
                        $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                        $resCred = $cliLock->acreditarConCompensacionCtaCte($montoFavor);
                        $partesC = [];
                        if ($resCred['aplicado_ctacte'] > 0) {
                            $partesC[] = "descontados $" . number_format($resCred['aplicado_ctacte'], 2, ',', '.') . " de Cta. Cte.";
                        }
                        if ($resCred['excedente_favor'] > 0) {
                            $partesC[] = "+$" . number_format($resCred['excedente_favor'], 2, ',', '.') . " acreditados en Saldo a Favor (nuevo saldo: $" . number_format($resCred['saldo_favor_nuevo'], 2, ',', '.') . ")";
                        }
                        $cliLock->novedades()->create([
                            'user_id'        => $user?->id,
                            'usuario_nombre' => $user?->name ?? 'Operador',
                            'mensaje'        => "CAMBIO / DEVOLUCIÓN ({$comprobanteNc}): " . implode(' y ', $partesC) . ".",
                            'origen_accion'  => $resCred['aplicado_ctacte'] > 0 ? 'cuenta_corriente' : 'saldo_a_favor',
                        ]);
                    } elseif ($destinoFavor === 'efectivo') {
                        CajaMovimiento::create([
                            'id_caja_sesion' => $cajaActiva->id,
                            'id_usuario'     => $user?->id ?? 1,
                            'tipo'           => 'retiro',
                            'monto'          => $montoFavor,
                            'motivo'         => "Devolución efectivo en Cambio Directo ({$comprobanteNc})",
                            'comprobante'    => $comprobanteNc,
                        ]);
                    }
                }

                // 1. Reingresar stock de artículos devueltos y registrarlos SIEMPRE en venta_items de la NC
                foreach ($itemsDevuelve as $itD) {
                    $cant = (float) $itD['cantidad'];
                    if (!empty($itD['id_producto'])) {
                        $prod = Producto::find($itD['id_producto']);
                        if ($prod && $prod->controla_stock) {
                            $stockRow = ProductoStock::firstOrCreate(
                                ['producto_id' => $prod->id, 'sucursal_id' => $sucursal->id],
                                ['stock' => 0, 'precio_venta' => $prod->precio_venta]
                            );
                            $ant = (float) $stockRow->stock;
                            $nue = round($ant + $cant, 2);
                            $stockRow->update(['stock' => $nue]);
                            ProductoMovimiento::create([
                                'producto_id'     => $prod->id,
                                'sucursal_id'     => $sucursal->id,
                                'tipo'            => 'devolucion',
                                'cantidad'        => $cant,
                                'stock_anterior'  => $ant,
                                'stock_nuevo'     => $nue,
                                'precio_costo'    => $prod->precio_costo ?? 0,
                                'precio_venta'    => (float) $itD['precio_unitario'],
                                'usuario_id'      => $user?->id,
                                'comprobante'     => $nc->comprobante,
                                'motivo'          => "Reingreso por Cambio Directo ({$nc->comprobante})",
                                'referencia_type' => Venta::class,
                                'referencia_id'   => $nc->id,
                            ]);
                        }
                    }

                    VentaItem::create([
                        'id_venta'             => $nc->id,
                        'id_producto'          => $itD['id_producto'] ?? null,
                        'codigo_producto'      => $itD['codigo_producto'] ?? null,
                        'descripcion'          => $itD['descripcion'],
                        'cantidad'             => $cant,
                        'precio_unitario'      => (float) $itD['precio_unitario'],
                        'descuento_porcentaje' => 0,
                        'descuento'            => 0,
                        'subtotal'             => (float) $itD['subtotal'],
                        'descuenta_stock'      => false,
                    ]);
                }

                // -----------------------------------------------------------------
                // B. SIEMPRE que lleve productos, registrar lo vendido como Nueva Venta ($ventaNueva)
                //    - Si diferencia > 0: Factura fiscal (ARCA/Hasar) SOLO por la diferencia ($montoFacturar)
                //    - Si diferencia <= 0: Comprobante de venta por cambio sin facturar en ARCA (total = $0, cubierto por NC)
                // -----------------------------------------------------------------
                $ventaNueva = null;
                if ($tieneLlevados) {
                    $numVenta = $sucursal->siguienteNumeroComprobante();
                    $idCredito = null;
                    $compensadoFavorCambioCtaCte = 0.0;

                    if ($diferencia > 0) {
                        $tipoComprobanteVenta = $tipoFacturaBase;
                        $comprobanteVenta = sprintf('%05d-%08d', $pvNumero, $numVenta);
                        $tipoEmisionVenta = $puntoVenta?->tipo_emision;
                        $medioFinal = $medioPago;
                        $idMedioPagoFinal = $medioPagoModel?->id;
                        $pagosFinal = [[
                            'id_medio_pago' => $medioPagoModel?->id,
                            'medio_pago'    => $medioPago,
                            'nombre'        => $medioPagoModel?->nombre ?? ucwords(str_replace('_', ' ', $medioPago)),
                            'monto'         => $montoFacturar,
                            'cupon'         => $validated['numero_cupon'] ?? null,
                            'tipo_base'     => $medioPagoModel?->tipo_base ?? 'efectivo',
                        ]];
                        $descuentoVenta = $totalDevuelve;
                        $totalVenta = $montoFacturar;

                        if ($esCredito && $cliente && $presentacion) {
                            $indice = SucursalIndice::firstOrCreate(
                                ['id_sucursal' => $sucursal->id, 'tipo_credito' => 'C'],
                                ['ultimo_indice' => 0]
                            );
                            $indice->increment('ultimo_indice');
                            $cred = Credito::create([
                                'id_cliente'       => $cliente->id,
                                'id_sucursal'      => $sucursal->id,
                                'id_autorizado'    => null,
                                'id_presentacion'  => $presentacion->id,
                                'credito'          => (string) $indice->ultimo_indice,
                                'tipo_credito'     => 'C',
                                'importe_original' => $montoFacturar,
                                'cantidad_cuotas'  => $cuotasNum,
                                'valor_cuota_ref'  => $valorCuotaRef,
                                'fecha_credito'    => now()->toDateString(),
                            ]);
                            for ($i = 1; $i <= $cuotasNum; $i++) {
                                Cuota::create([
                                    'id_credito'   => $cred->id,
                                    'num_cuota'    => $i,
                                    'valor_base'   => $valorCuotaRef,
                                    'intereses'    => 0,
                                    'entrego'      => 0,
                                    'saldo_actual' => $valorCuotaRef,
                                ]);
                            }
                            $idCredito = $cred->id;
                        } elseif ($esCtaCte && $cliente) {
                            $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                            $compCambio = $cliLock->cargarCuentaCorrienteConCompensacion($montoFacturar);
                            $compensadoFavorCambioCtaCte = $compCambio['compensado_favor'];
                            $cliLock->novedades()->create([
                                'user_id'        => $user?->id,
                                'usuario_nombre' => $user?->name ?? 'Operador',
                                'mensaje'        => "CAMBIO EN CUENTA CORRIENTE ({$comprobanteVenta}): Diferencia $" . number_format($montoFacturar, 2, ',', '.') . ($compensadoFavorCambioCtaCte > 0 ? " (compensados $" . number_format($compensadoFavorCambioCtaCte, 2, ',', '.') . " de Saldo a Favor, neto Cta. Cte. $" . number_format($compCambio['cargo_neto'], 2, ',', '.') . ")" : " cargada a Cta. Cte.") . ".",
                                'origen_accion'  => 'cuenta_corriente',
                            ]);
                        } elseif ($esSaldoFavor && $cliente) {
                            $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                            $disp = round((float) ($cliLock->saldo_a_favor ?? 0), 2);
                            if ($montoFacturar > ($disp + 0.01)) {
                                throw new \Exception('Saldo a favor insuficiente.');
                            }
                            $cliLock->update(['saldo_a_favor' => max(0, round($disp - $montoFacturar, 2))]);
                            $cliLock->novedades()->create([
                                'user_id'        => $user?->id,
                                'usuario_nombre' => $user?->name ?? 'Operador',
                                'mensaje'        => "CAMBIO CON SALDO A FAVOR ({$comprobanteVenta}): Aplicados $" . number_format($montoFacturar, 2, ',', '.') . " de Saldo a Favor.",
                                'origen_accion'  => 'saldo_a_favor',
                            ]);
                        }
                    } else {
                        // Diferencia == 0 o diferencia < 0: se registra la venta con sus artículos vendidos sin facturar en ARCA
                        $tipoComprobanteVenta = 'REMITO';
                        $comprobanteVenta = sprintf('CAM-%05d-%08d', $pvNumero, $numVenta);
                        $tipoEmisionVenta = null;
                        $medioFinal = 'cambio';
                        $idMedioPagoFinal = null;
                        $pagosFinal = [[
                            'medio_pago' => 'cambio',
                            'nombre'     => "Cubierto por NC {$nc->comprobante}",
                            'monto'      => 0,
                            'tipo_base'  => 'otro',
                        ]];
                        $descuentoVenta = $totalLleva;
                        $totalVenta = 0.00;
                    }

                    $ventaNueva = Venta::create([
                        'id_sucursal'         => $sucursal->id,
                        'id_punto_venta'      => $puntoVenta?->id,
                        'tipo_emision'        => $tipoEmisionVenta,
                        'id_usuario'          => $user?->id ?? 1,
                        'id_cliente'          => $cliente?->id,
                        'id_caja_sesion'      => $cajaActiva->id,
                        'cliente_nombre'      => $clienteNombre,
                        'cliente_documento'   => $clienteDoc,
                        'punto_venta'         => $pvNumero,
                        'numero_factura'      => $numVenta,
                        'comprobante'         => $comprobanteVenta,
                        'tipo_comprobante'    => $tipoComprobanteVenta,
                        'fecha'               => now(),
                        'medio_pago'          => $medioFinal,
                        'id_medio_pago'       => $idMedioPagoFinal,
                        'pagos'               => $pagosFinal,
                        'numero_cupon'        => $diferencia > 0 ? ($validated['numero_cupon'] ?? null) : null,
                        'subtotal'            => $totalLleva,
                        'recargo'             => $diferencia > 0 ? $recargoFinanciacion : 0,
                        'descuento'           => $descuentoVenta,
                        'total'               => $totalVenta,
                        'id_credito'          => $idCredito,
                        'cuotas_credito'      => ($diferencia > 0 && $esCredito) ? $cuotasNum : null,
                        'valor_cuota_credito' => ($diferencia > 0 && $esCredito) ? $valorCuotaRef : null,
                        'estado'              => 'completada',
                        'observaciones'       => $notaCambio,
                        'datos_fiscales'      => array_filter([
                            'es_cambio_directo'               => true,
                            'rol_cambio'                      => 'venta_cambio',
                            'cambio_nc_vinculada_id'          => $nc->id,
                            'cambio_nc_vinculada_comprobante' => $nc->comprobante,
                            'total_devuelve'                  => $totalDevuelve,
                            'total_lleva'                     => $totalLleva,
                            'diferencia'                      => $diferencia,
                            'items_devuelve'                  => $itemsDevuelve,
                            'items_lleva'                     => $itemsLleva,
                            'saldo_a_favor_compensado_ctacte' => $compensadoFavorCambioCtaCte > 0 ? $compensadoFavorCambioCtaCte : null,
                        ], fn ($v) => $v !== null),
                    ]);

                    // Vincular la venta creada dentro de la Nota de Crédito
                    $dfNc = $nc->datos_fiscales ?? [];
                    $dfNc['cambio_venta_vinculada_id'] = $ventaNueva->id;
                    $dfNc['cambio_venta_vinculada_comprobante'] = $ventaNueva->comprobante;
                    $nc->update(['datos_fiscales' => $dfNc]);

                    // 2. Descontar stock de artículos nuevos que lleva y guardarlos SIEMPRE en venta_items de $ventaNueva
                    foreach ($itemsLleva as $itL) {
                        $cant = (float) $itL['cantidad'];
                        $descStock = false;
                        $reajustarItem = $reajustarStockFaltante || !empty($itL['reajustar_recuento']);
                        if (!empty($itL['id_producto'])) {
                            $prod = Producto::find($itL['id_producto']);
                            if ($prod && $prod->controla_stock) {
                                $stockRow = ProductoStock::firstOrCreate(
                                    ['producto_id' => $prod->id, 'sucursal_id' => $sucursal->id],
                                    ['stock' => 0, 'precio_venta' => $prod->precio_venta]
                                );
                                $ant = (float) $stockRow->stock;
                                if ($ant < $cant) {
                                    $tomadoRespaldo = StockFallbackService::cubrirFaltanteDesdeRespaldo(
                                        $prod,
                                        $sucursal,
                                        $stockRow,
                                        $cant,
                                        (float) $itL['precio_unitario'],
                                        $ventaNueva->comprobante,
                                        $ventaNueva,
                                        $user?->id
                                    );
                                    if ($tomadoRespaldo > 0) {
                                        $ant = round($ant + $tomadoRespaldo, 2);
                                    }
                                }
                                if ($ant < $cant) {
                                    if ($reajustarItem) {
                                        $faltante = round($cant - max(0, $ant), 2);
                                        $stockTrasRecuento = round($ant + $faltante, 2);
                                        $stockRow->update(['stock' => $stockTrasRecuento]);
                                        ProductoMovimiento::create([
                                            'producto_id'     => $prod->id,
                                            'sucursal_id'     => $sucursal->id,
                                            'tipo'            => 'correccion',
                                            'cantidad'        => $faltante,
                                            'stock_anterior'  => $ant,
                                            'stock_nuevo'     => $stockTrasRecuento,
                                            'precio_costo'    => $prod->precio_costo ?? 0,
                                            'precio_venta'    => (float) $itL['precio_unitario'],
                                            'usuario_id'      => $user?->id,
                                            'comprobante'     => 'RECUENTO-POS',
                                            'motivo'          => "Recuento físico automático en Cambio Directo ({$ventaNueva->comprobante})",
                                            'observaciones'   => "Ajuste de stock en mostrador ({$sucursal->nombre}) por entrega de cambio sin stock.",
                                            'referencia_type' => Venta::class,
                                            'referencia_id'   => $ventaNueva->id,
                                        ]);
                                        $ant = $stockTrasRecuento;
                                    } else {
                                        $productoSinStockError = [
                                            'id'             => $prod->id,
                                            'codigo'         => $prod->codigo,
                                            'codigo_barra'   => $prod->codigo_barra,
                                            'descripcion'    => $prod->descripcion,
                                            'precio_venta'   => (float) $itL['precio_unitario'],
                                            'controla_stock' => true,
                                            'stock'          => $ant,
                                            'solicitado'     => $cant,
                                            'faltante'       => round($cant - max(0, $ant), 2),
                                        ];
                                        throw new \Exception("Stock insuficiente para '{$prod->descripcion}' en {$sucursal->nombre}. Disponible: {$ant}, solicitado: {$cant}. Realice la corrección por recuento físico antes de continuar.");
                                    }
                                }
                                $nue = round($ant - $cant, 2);
                                $stockRow->update(['stock' => $nue]);
                                $descStock = true;
                                ProductoMovimiento::create([
                                    'producto_id'     => $prod->id,
                                    'sucursal_id'     => $sucursal->id,
                                    'tipo'            => 'venta',
                                    'cantidad'        => -$cant,
                                    'stock_anterior'  => $ant,
                                    'stock_nuevo'     => $nue,
                                    'precio_costo'    => $prod->precio_costo ?? 0,
                                    'precio_venta'    => (float) $itL['precio_unitario'],
                                    'usuario_id'      => $user?->id,
                                    'comprobante'     => $ventaNueva->comprobante,
                                    'motivo'          => "Entrega por Cambio Directo ({$ventaNueva->comprobante})",
                                    'referencia_type' => Venta::class,
                                    'referencia_id'   => $ventaNueva->id,
                                ]);
                                $prod->fecha_ultima_venta = now();
                                $prod->total_ventas_unidades = (float) $prod->total_ventas_unidades + $cant;
                                $prod->total_ventas_operaciones = (int) $prod->total_ventas_operaciones + 1;
                                $prod->save();
                            }
                        }

                        VentaItem::create([
                            'id_venta'             => $ventaNueva->id,
                            'id_producto'          => $itL['id_producto'] ?? null,
                            'codigo_producto'      => $itL['codigo_producto'] ?? null,
                            'descripcion'          => $itL['descripcion'],
                            'cantidad'             => $cant,
                            'precio_unitario'      => (float) $itL['precio_unitario'],
                            'descuento_porcentaje' => 0,
                            'descuento'            => 0,
                            'subtotal'             => (float) $itL['subtotal'],
                            'descuenta_stock'      => $descStock,
                        ]);
                    }
                }

                // 3. Emitir en ARCA ÚNICAMENTE el comprobante que tiene diferencia fiscal (diferencia != 0)
                $principal = ($diferencia >= 0 && $ventaNueva) ? $ventaNueva : $nc;
                if (abs($diferencia) >= 0.01 && $puntoVenta && $puntoVenta->tipo_emision === 'arca_wsfe') {
                    $tipoCbteAfip = match ($principal->tipo_comprobante) {
                        'FACTURA_A'      => 1,
                        'NOTA_CREDITO_A' => 3,
                        'FACTURA_B'      => 6,
                        'NOTA_CREDITO_B' => 8,
                        'FACTURA_C'      => 11,
                        'NOTA_CREDITO_C' => 13,
                        default          => 6,
                    };
                    $arcaService = app(ArcaWsfeService::class);
                    $resArca = $arcaService->emitirFactura($puntoVenta, $principal, $tipoCbteAfip);
                    $pref = $principal->isNotaCredito() ? 'NC-' : '';
                    $nuevoComprobante = sprintf($pref . '%05d-%08d', $pvNumero, $resArca['numero_factura']);
                    $dfMerged = array_merge($principal->datos_fiscales ?? [], $resArca);
                    $principal->update([
                        'numero_factura'  => $resArca['numero_factura'],
                        'comprobante'     => $nuevoComprobante,
                        'cae'             => $resArca['cae'],
                        'cae_vencimiento' => $resArca['cae_vencimiento'],
                        'afip_qr'         => $resArca['afip_qr'],
                        'datos_fiscales'  => $dfMerged,
                    ]);

                    // Sincronizar número oficial de ARCA en el comprobante vinculado
                    if ($principal->id === $nc->id && $ventaNueva) {
                        $dfV = $ventaNueva->datos_fiscales ?? [];
                        $dfV['cambio_nc_vinculada_comprobante'] = $nuevoComprobante;
                        $ventaNueva->update(['datos_fiscales' => $dfV]);
                    } elseif ($ventaNueva && $principal->id === $ventaNueva->id) {
                        $dfN = $nc->datos_fiscales ?? [];
                        $dfN['cambio_venta_vinculada_comprobante'] = $nuevoComprobante;
                        $nc->update(['datos_fiscales' => $dfN]);
                    }
                }

                return [
                    'principal'   => $principal->fresh(),
                    'nc'          => $nc->fresh(),
                    'venta_nueva' => $ventaNueva?->fresh(),
                ];
            });

            /** @var Venta $venta */
            $venta = $resultado['principal'];
            /** @var Venta $nc */
            $nc = $resultado['nc'];
            /** @var Venta|null $ventaNueva */
            $ventaNueva = $resultado['venta_nueva'];

            $pvConfig = $puntoVenta ?? $venta->puntoVenta;

            $vinculado = ($venta->id === $nc->id) ? $ventaNueva : $nc;

            return response()->json([
                'success'                           => true,
                'venta_id'                          => $venta->id,
                'comprobante'                       => $venta->comprobante,
                'tipo_comprobante'                  => $venta->tipo_comprobante,
                'tipo_comprobante_nombre'           => abs($diferencia) < 0.01 ? 'Comprobante de Cambio' : $venta->tipo_comprobante_nombre,
                'estado'                            => $venta->estado,
                'es_cambio_directo'                 => true,
                'diferencia'                        => $diferencia,
                'es_nota_credito'                   => $venta->isNotaCredito(),
                'total'                             => (float) $venta->total,
                'tipo_emision'                      => $venta->tipo_emision,
                'formato_impresion'                 => $pvConfig ? $pvConfig->formato_impresion : 'a5',
                'cae'                               => $venta->cae,
                'cae_vencimiento'                   => $venta->cae_vencimiento ? $venta->cae_vencimiento->format('d/m/Y') : null,
                'afip_qr'                           => $venta->afip_qr,
                'nc_id'                             => $nc->id,
                'nc_comprobante'                    => $nc->comprobante,
                'nc_url'                            => route('ventas.show', $nc->id),
                'nc_imprimir_url'                   => route('ventas.imprimir', ['venta' => $nc->id, 'formato' => 'a5']),
                'venta_cambio_id'                   => $ventaNueva?->id,
                'venta_cambio_comprobante'          => $ventaNueva?->comprobante,
                'venta_cambio_url'                  => $ventaNueva ? route('ventas.show', $ventaNueva->id) : null,
                'venta_cambio_imprimir_url'         => $ventaNueva ? route('ventas.imprimir', ['venta' => $ventaNueva->id, 'formato' => 'a5']) : null,
                'comprobante_vinculado_id'          => $vinculado?->id,
                'comprobante_vinculado_numero'      => $vinculado?->comprobante,
                'comprobante_vinculado_label'       => $vinculado ? ($vinculado->isNotaCredito() ? 'Nota de Crédito (Devolución)' : 'Venta de Cambio (Mercadería)') : null,
                'comprobante_vinculado_url'         => $vinculado ? route('ventas.show', $vinculado->id) : null,
                'comprobante_vinculado_imprimir_url'=> $vinculado ? route('ventas.imprimir', ['venta' => $vinculado->id, 'formato' => 'a5']) : null,
                'hasar_config'                      => ($venta->tipo_emision === 'fiscal_hasar' && $pvConfig && abs($diferencia) >= 0.01) ? [
                    'puerto_local'  => $pvConfig->configuracion['puerto_local'] ?? 8585,
                    'hasar_ip'      => $pvConfig->configuracion['hasar_ip'] ?? '',
                    'hasar_puerto'  => (int) (($pvConfig->configuracion['hasar_puerto'] ?? 80) == 2000 ? 80 : ($pvConfig->configuracion['hasar_puerto'] ?? 80)),
                    'modelo'        => $pvConfig->configuracion['modelo'] ?? 'SMH/PT-250F',
                    'letra'         => $venta->letra_comprobante,
                    'es_exento_iva' => $venta->esExentoIva(),
                ] : null,
                'hasar_payload'                     => ($venta->tipo_emision === 'fiscal_hasar' && $venta->isFiscal() && abs($diferencia) >= 0.01 && (float) $venta->total > 0)
                    ? $this->buildHasarPayload($venta)
                    : null,
                'redirect_url'                      => route('ventas.show', $venta->id),
                'ticket_url'                        => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'ticket']),
                'a5_url'                            => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a5']),
                'a4_url'                            => route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a4']),
                'enviar_email_url'                  => route('ventas.enviar-email', $venta->id),
                'cliente_email'                     => $venta->cliente?->email ?: '',
                'id_credito'                        => $venta->id_credito,
                'pagare_url'                        => $venta->id_credito ? route('creditos.pagare', $venta->id_credito) : null,
            ]);
        } catch (\Throwable $e) {
            Log::error("Error en cambio directo POS: " . $e->getMessage());
            $errPayload = ['error' => $e->getMessage()];
            if ($productoSinStockError) {
                $errPayload['producto_sin_stock'] = $productoSinStockError;
            }
            return response()->json($errPayload, 422);
        }
    }

    /**
     * Factura posteriormente un Remito existente sin volver a descontar stock.
     */
    public function facturarRemito(Request $request, Venta $venta)
    {
        if (!$venta->isRemito() || $venta->estado !== 'remito') {
            return back()->with('error', 'El comprobante seleccionado no es un remito pendiente de facturar.');
        }

        $validated = $request->validate([
            'tipo_comprobante' => 'required|string|in:FACTURA_B,FACTURA_A,FACTURA_C',
        ]);

        $tipoComprobante = $validated['tipo_comprobante'];
        if ($tipoComprobante === 'FACTURA_A') {
            $docNumerico = preg_replace('/\D/', '', (string) ($venta->cliente_documento ?? ''));
            if (strlen($docNumerico) !== 11) {
                return back()->with('error', 'Para facturar como Factura A el cliente debe tener CUIT válido de 11 dígitos.');
            }
        }

        try {
            DB::transaction(function () use ($venta, $tipoComprobante) {
                $puntoVenta = $venta->puntoVenta ?: PuntoVenta::where('id_sucursal', $venta->id_sucursal)->where('activo', true)->first();
                $tipoEmision = $puntoVenta?->tipo_emision;
                $pvNumero = $puntoVenta ? $puntoVenta->numero : $venta->sucursal->id;
                $remitoOriginal = $venta->comprobante;

                $numeroFactura = $venta->sucursal->siguienteNumeroComprobante();
                $nuevoComprobante = sprintf('%05d-%08d', $pvNumero, $numeroFactura);

                $venta->update([
                    'tipo_comprobante' => $tipoComprobante,
                    'estado'           => 'completada',
                    'tipo_emision'     => $tipoEmision,
                    'punto_venta'      => $pvNumero,
                    'numero_factura'   => $numeroFactura,
                    'comprobante'      => $nuevoComprobante,
                    'observaciones'    => trim(($venta->observaciones ?? '') . " [Facturado desde Remito {$remitoOriginal} el " . now()->format('d/m/Y H:i') . "]"),
                ]);

                // Emisión fiscal ARCA si corresponde
                if ($puntoVenta && $tipoEmision === 'arca_wsfe') {
                    $tipoCbteAfip = ($tipoComprobante === 'FACTURA_A') ? 1 : ($tipoComprobante === 'FACTURA_C' ? 11 : 6);
                    $arcaService = app(ArcaWsfeService::class);
                    $resArca = $arcaService->emitirFactura($puntoVenta, $venta, $tipoCbteAfip);
                    $venta->update([
                        'numero_factura'  => $resArca['numero_factura'],
                        'comprobante'     => sprintf('%05d-%08d', $pvNumero, $resArca['numero_factura']),
                        'cae'             => $resArca['cae'],
                        'cae_vencimiento' => $resArca['cae_vencimiento'],
                        'afip_qr'         => $resArca['afip_qr'],
                        'datos_fiscales'  => $resArca,
                    ]);
                }
            });

            return redirect()->route('ventas.show', $venta->id)
                ->with('success', "Remito facturado con éxito como {$venta->tipo_comprobante} #{$venta->comprobante}.");
        } catch (\Throwable $e) {
            return back()->with('error', 'Error al facturar remito: ' . $e->getMessage());
        }
    }

    /**
     * Exportación de ventas a CSV.
     */
    private function exportarCsv($query)
    {
        $filename = "ventas_" . date('Ymd_His') . ".csv";

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // BOM UTF-8

            fputcsv($handle, [
                'Comprobante',
                'Fecha',
                'Sucursal',
                'Cliente',
                'Documento',
                'Medio de Pago',
                'Subtotal',
                'Descuento',
                'Recargo',
                'Total',
                'Crédito Asociado',
                'Cuotas',
                'Estado',
            ], ';');

            $query->chunk(500, function ($chunk) use ($handle) {
                foreach ($chunk as $v) {
                    fputcsv($handle, [
                        $v->comprobante,
                        $v->fecha ? $v->fecha->format('d/m/Y H:i') : '-',
                        $v->sucursal?->nombre ?? '-',
                        $v->cliente_nombre,
                        $v->cliente_documento ?? '-',
                        $v->medio_pago_formateado,
                        number_format((float)$v->subtotal, 2, ',', ''),
                        number_format((float)($v->descuento ?? 0), 2, ',', ''),
                        number_format((float)$v->recargo, 2, ',', ''),
                        number_format((float)$v->total, 2, ',', ''),
                        $v->credito ? $v->credito->full_identificador : '-',
                        $v->cuotas_credito ?? '-',
                        ucfirst($v->estado),
                    ], ';');
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Construye el payload JSON exacto y fiscalmente consistente para Controlador Fiscal Hasar 2G.
     * - Respeta descuentos por ítem (incluyendo bonificaciones 100% / 2x1), descuentos globales y recargos
     *   garantizando que la suma de ítems enviados a la Hasar coincida al centavo con $venta->total.
     * - Envía códigos explícitos de Nota de Crédito (NC_A / NC_B / NC_C) + documento_asociado cuando corresponde.
     */
    protected function buildHasarPayload(Venta $venta): array
    {
        $venta->loadMissing(['items.producto', 'cliente', 'medioPago', 'puntoVenta', 'sucursal']);

        $pv = $venta->puntoVenta;
        $hasarIp = $pv?->configuracion['hasar_ip'] ?? '';
        $hasarPuertoRaw = (int) ($pv?->configuracion['hasar_puerto'] ?? 80);
        $hasarPuerto = ($hasarPuertoRaw === 2000 || $hasarPuertoRaw === 20000 || $hasarPuertoRaw <= 0) ? 80 : $hasarPuertoRaw;

        $tipoUpper = strtoupper((string) $venta->tipo_comprobante);
        $esNc = $venta->isNotaCredito();

        $tipoComprobanteHasar = match ($tipoUpper) {
            'FACTURA_A'                      => 'A',
            'FACTURA_C'                      => 'C',
            'NOTA_CREDITO_A'                 => 'NC_A',
            'NOTA_CREDITO_C'                 => 'NC_C',
            'NOTA_CREDITO_B', 'NOTA_CREDITO' => 'NC_B',
            default                          => $esNc ? 'NC_B' : 'B',
        };
        $letra = match ($tipoUpper) {
            'FACTURA_A', 'NOTA_CREDITO_A' => 'A',
            'FACTURA_C', 'NOTA_CREDITO_C' => 'C',
            default => 'B',
        };
        $accion = $esNc ? 'nota_credito' : 'factura';
        $alicuotaIva = $venta->esExentoIva() ? 0.0 : 21.0;

        $cliente = $venta->cliente;
        $doc = preg_replace('/\D/', '', (string) ($venta->cliente_documento ?? $cliente?->cuit ?? $cliente?->dni ?? ''));

        $tipoDoc = 'DNI';
        if (strlen($doc) === 11) {
            $tipoDoc = 'CUIT';
        }

        $condIvaRec = (int) ($venta->datos_fiscales['condicion_iva_receptor'] ?? 0);
        $resp = match (true) {
            $letra === 'A' && in_array($condIvaRec, [6, 13, 16], true) => 'M', // Monotributista
            $letra === 'A' => 'I',                                             // Resp. Inscripto
            $condIvaRec === 4 => 'E',                                          // IVA Exento
            default => 'C',                                                    // Consumidor Final
        };

        $totalObjetivo = round((float) $venta->total, 2);
        $items = [];

        if (($venta->datos_fiscales['es_cambio_directo'] ?? false) && $totalObjetivo > 0 && (float) $venta->descuento > 0) {
            $items[] = [
                'id'              => 'CAMBIO',
                'codigo'          => 'CAMBIO',
                'descripcion'     => $esNc ? 'Nota de Credito por Cambio' : 'Diferencia por Cambio de Mercaderia',
                'cantidad'        => 1.0,
                'precio_unitario' => $totalObjetivo,
                'alicuota_iva'    => $alicuotaIva,
            ];
        } else {
            // Tomar el subtotal neto de cada renglón (ya contempla 2x1 / 100% / descuentos por ítem).
            // Los ítems bonificados al 100% (neto <= 0) se conservan con precio_unitario = 0.00 para que queden
            // impresos en el ticket fiscal de la Hasar sin sumar al total; los positivos se prorratean exactamente a $venta->total.
            $candidatos = [];
            $bonificadosCero = [];
            $sumaNetos = 0.0;

            foreach ($venta->items as $idx => $it) {
                $cant = max(0.001, (float) $it->cantidad);
                $bruto = round($cant * (float) $it->precio_unitario, 2);
                $descPorc = (float) ($it->descuento_porcentaje ?? 0);
                $descMonto = (float) ($it->descuento_monto ?? 0);
                $neto = ($it->subtotal !== null)
                    ? round((float) $it->subtotal, 2)
                    : max(0.0, round($bruto - $descMonto, 2));

                $descTxt = trim((string) $it->descripcion);
                $codItem = (string) ($it->producto?->codigo_barra ?? $it->producto?->codigo ?? ('VAR' . ($idx + 1)));

                if ($neto <= 0.001) {
                    $sufijoBonif = ' (BONIF 100%)';
                    if (mb_strlen($descTxt) + mb_strlen($sufijoBonif) <= 40) {
                        $descTxt .= $sufijoBonif;
                    }
                    $bonificadosCero[] = [
                        'id'              => (string) ($it->id_producto ?? ($idx + 1)),
                        'codigo'          => $codItem,
                        'descripcion'     => $descTxt,
                        'cantidad'        => $cant,
                        'precio_unitario' => 0.0,
                        'precio_original' => round((float) $it->precio_unitario, 2),
                        'bonificado_100'  => true,
                        'alicuota_iva'    => $alicuotaIva,
                    ];
                    continue;
                }

                if ($descPorc > 0 && $descPorc < 100) {
                    $sufijo = sprintf(' (-%g%%)', round($descPorc, 1));
                    if (mb_strlen($descTxt) + mb_strlen($sufijo) <= 40) {
                        $descTxt .= $sufijo;
                    }
                }

                $candidatos[] = [
                    'id'          => (string) ($it->id_producto ?? ($idx + 1)),
                    'codigo'      => $codItem,
                    'descripcion' => $descTxt,
                    'cantidad'    => $cant,
                    'neto'        => $neto,
                ];
                $sumaNetos += $neto;
            }

            $sumaNetos = round($sumaNetos, 2);

            if (!empty($candidatos) && $totalObjetivo > 0) {
                // Prorrateo exacto de descuentos globales o recargos para que Sum(items) === $venta->total al centavo
                $factor = ($sumaNetos > 0) ? ($totalObjetivo / $sumaNetos) : 1.0;
                $acumulado = 0.0;
                $lastIdx = count($candidatos) - 1;

                foreach ($candidatos as $i => $c) {
                    if ($i === $lastIdx) {
                        $lineTarget = round($totalObjetivo - $acumulado, 2);
                    } else {
                        $lineTarget = round($c['neto'] * $factor, 2);
                        $acumulado = round($acumulado + $lineTarget, 2);
                    }

                    if ($lineTarget <= 0.0) {
                        continue;
                    }

                    $cant = $c['cantidad'];
                    $unitExact = round($lineTarget / $cant, 4);
                    $recalc = round($unitExact * $cant, 2);

                    // Si por división periódica (ej. cant=3) quedara diferencia de 1 centavo, consolidar en cant=1 con el neto exacto
                    if (abs($recalc - $lineTarget) >= 0.01 && abs($cant - 1.0) > 0.0001) {
                        $descLine = rtrim(rtrim(number_format($cant, 2, '.', ''), '0'), '.') . 'x ' . $c['descripcion'];
                        $cant = 1.0;
                        $unitExact = $lineTarget;
                    } else {
                        $descLine = $c['descripcion'];
                    }

                    $items[] = [
                        'id'              => $c['id'],
                        'codigo'          => $c['codigo'],
                        'descripcion'     => $descLine,
                        'cantidad'        => $cant,
                        'precio_unitario' => $unitExact,
                        'alicuota_iva'    => $alicuotaIva,
                    ];
                }

                // Adjuntar los ítems bonificados al 100% en $0.00 para que figuren en el ticket fiscal
                foreach ($bonificadosCero as $bItem) {
                    $items[] = $bItem;
                }
            } elseif ($totalObjetivo > 0) {
                $items[] = [
                    'id'              => 'TOTAL',
                    'codigo'          => 'TOTAL',
                    'descripcion'     => $esNc ? 'Nota de Credito' : 'Venta de Mercaderia',
                    'cantidad'        => 1.0,
                    'precio_unitario' => $totalObjetivo,
                    'alicuota_iva'    => $alicuotaIva,
                ];
            }
        }

        // Pagos ajustados exactamente a $totalObjetivo
        $pagosPayload = [];
        $sumaPagos = 0.0;
        if (!empty($venta->pagos) && is_array($venta->pagos)) {
            foreach ($venta->pagos as $p) {
                $m = round((float) ($p['monto'] ?? 0), 2);
                if ($m <= 0) {
                    continue;
                }
                $pagosPayload[] = [
                    'descripcion'  => $p['nombre'] ?? $p['medio_pago'] ?? 'Efectivo',
                    'monto'        => $m,
                    'codigo_forma' => $p['codigo_forma'] ?? null,
                    'cupon'        => $p['cupon'] ?? $venta->numero_cupon ?? null,
                ];
                $sumaPagos = round($sumaPagos + $m, 2);
            }
        }
        if (empty($pagosPayload)) {
            $pagosPayload[] = [
                'descripcion' => $venta->medio_pago_formateado ?: 'Efectivo',
                'monto'       => $totalObjetivo,
                'cupon'       => $venta->numero_cupon ?? null,
            ];
        } elseif ($totalObjetivo > 0 && abs($sumaPagos - $totalObjetivo) >= 0.01) {
            $diffPago = round($totalObjetivo - $sumaPagos, 2);
            $lastP = count($pagosPayload) - 1;
            $nuevoMonto = round($pagosPayload[$lastP]['monto'] + $diffPago, 2);
            if ($nuevoMonto > 0) {
                $pagosPayload[$lastP]['monto'] = $nuevoMonto;
            }
        }

        // Documento asociado obligatorio para Notas de Crédito en Hasar 2G
        $documentoAsociado = null;
        if ($esNc) {
            $codOrig = match ($letra) {
                'A' => 'TiqueFacturaA',
                'C' => 'TiqueFacturaC',
                default => 'TiqueFacturaB',
            };
            $posOrig = (int) ($venta->punto_venta ?: ($pv?->numero ?? 1));
            $nroOrig = 0;

            $compOrigStr = (string) ($venta->datos_fiscales['venta_origen_comprobante'] ?? '');
            if ($compOrigStr !== '' && preg_match('/(\d{1,5})-(\d{1,8})/', $compOrigStr, $mOrig)) {
                $posOrig = (int) $mOrig[1];
                $nroOrig = (int) $mOrig[2];
            } elseif (!empty($venta->datos_fiscales['venta_origen_id'])) {
                $vOrig = Venta::find($venta->datos_fiscales['venta_origen_id']);
                if ($vOrig) {
                    $posOrig = (int) ($vOrig->punto_venta ?: $posOrig);
                    $nroOrig = (int) ($vOrig->numero_factura ?: 0);
                }
            }

            if ($nroOrig <= 0) {
                $ultimaFact = Venta::where('id_sucursal', $venta->id_sucursal)
                    ->where('punto_venta', $posOrig)
                    ->whereIn('tipo_comprobante', ['FACTURA_A', 'FACTURA_B', 'FACTURA_C'])
                    ->where('id', '<', $venta->id)
                    ->orderByDesc('id')
                    ->first();
                if ($ultimaFact && (int) $ultimaFact->numero_factura > 0) {
                    $nroOrig = (int) $ultimaFact->numero_factura;
                }
            }

            $documentoAsociado = [
                'codigo_comprobante' => $codOrig,
                'numero_pos'         => $posOrig,
                'numero_comprobante' => $nroOrig,
            ];
        }

        $payload = [
            'accion'           => $accion,
            'hasar_ip'         => $hasarIp,
            'hasar_puerto'     => $hasarPuerto,
            'tipo_comprobante' => $tipoComprobanteHasar,
            'cliente'          => [
                'nombre'           => $venta->cliente_nombre ?: 'CONSUMIDOR FINAL',
                'tipo_documento'   => $tipoDoc,
                'numero_documento' => $doc ?: '0',
                'responsabilidad'  => $resp,
                'domicilio'        => $cliente?->domicilio ?: 'San Martin 43',
            ],
            'items'            => $items,
            'pagos'            => $pagosPayload,
        ];

        if ($documentoAsociado !== null) {
            $payload['documento_asociado'] = $documentoAsociado;
        }

        return $payload;
    }

    /**
     * Retorna el payload JSON formateado para la Impresora Fiscal Hasar 2G.
     */
    public function hasarPayload(Venta $venta)
    {
        return response()->json($this->buildHasarPayload($venta));
    }

    /**
     * Registra el número fiscal oficial emitido por la Hasar 2G desde la ficha de una venta
     * (ej. ventas importadas por contingencia pendientes de emitir físicamente en el controlador fiscal).
     */
    public function confirmarEmisionHasar(Request $request, Venta $venta)
    {
        $validated = $request->validate([
            'numero_comprobante' => 'nullable|integer|min:1',
            'punto_venta'        => 'nullable|integer|min:1',
        ]);

        $pvNum = !empty($validated['punto_venta'])
            ? (int) $validated['punto_venta']
            : (int) ($venta->punto_venta ?: ($venta->puntoVenta?->numero ?? 1));
        $nroFiscal = !empty($validated['numero_comprobante'])
            ? (int) $validated['numero_comprobante']
            : (int) $venta->numero_factura;

        $df = is_array($venta->datos_fiscales) ? $venta->datos_fiscales : [];
        if (!empty($df['pendiente_hasar']) && empty($df['comprobante_provisorio'])) {
            $df['comprobante_provisorio'] = $venta->comprobante;
        }
        $df['pendiente_hasar'] = false;
        $df['hasar_emitido_at'] = now()->toDateTimeString();

        $upd = [
            'tipo_emision'   => 'fiscal_hasar',
            'datos_fiscales' => $df,
        ];

        if ($nroFiscal > 0) {
            $prefijo = $venta->isNotaCredito() ? 'NC-' : '';
            $compNuevo = sprintf('%s%05d-%08d', $prefijo, $pvNum, $nroFiscal);
            $upd['punto_venta'] = $pvNum;
            $upd['numero_factura'] = $nroFiscal;
            $upd['comprobante'] = $compNuevo;

            ProductoMovimiento::where('referencia_type', Venta::class)
                ->where('referencia_id', $venta->id)
                ->update(['comprobante' => $compNuevo]);
        }

        $venta->update($upd);

        return response()->json([
            'ok'          => true,
            'comprobante' => $venta->comprobante,
        ]);
    }
}
