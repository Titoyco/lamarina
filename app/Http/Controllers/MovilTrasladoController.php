<?php

namespace App\Http\Controllers;

use App\Models\Producto;
use App\Models\ProductoMovimiento;
use App\Models\ProductoStock;
use App\Models\Sucursal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MovilTrasladoController extends Controller
{
    /**
     * Vista independiente Mobile-First para escaneo con cámara del celular
     * y traslado rápido entre sucursales (predeterminado: San Martín -> Antártida).
     */
    public function index()
    {
        $sucursales = Sucursal::orderBy('id')->get();

        // Predeterminados pensados para la carga de Antártida desde San Martín
        $sucOrigenDef = $sucursales->first(fn($s) => strtoupper((string) $s->codigo_sucursal) === 'US')
            ?? $sucursales->first();
        $sucDestinoDef = $sucursales->first(fn($s) => strtoupper((string) $s->codigo_sucursal) === 'UA')
            ?? $sucursales->first(fn($s) => $s->id !== $sucOrigenDef?->id)
            ?? $sucOrigenDef;

        $origenDefaultId = (int) ($sucOrigenDef?->id ?? 1);
        $destinoDefaultId = (int) ($sucDestinoDef?->id ?? 2);

        // Últimos traslados/cargas móviles registrados hoy para control inmediato
        $recientesHoy = ProductoMovimiento::with(['producto', 'sucursalOrigen', 'sucursalDestino'])
            ->where('comprobante', 'LIKE', 'MOV-%')
            ->whereIn('tipo', ['traslado_entrada', 'ingreso'])
            ->whereDate('created_at', today())
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(function (ProductoMovimiento $m) {
                return [
                    'id'              => $m->id,
                    'comprobante'     => $m->comprobante,
                    'hora'            => $m->created_at?->format('H:i:s'),
                    'tipo'            => $m->tipo,
                    'producto_id'     => $m->producto_id,
                    'codigo'          => $m->producto?->codigo ?? '-',
                    'codigo_barra'    => $m->producto?->codigo_barra,
                    'descripcion'     => $m->producto?->descripcion ?? 'Producto',
                    'talle'           => $m->producto?->talle,
                    'color'           => $m->producto?->color,
                    'cantidad'        => (float) $m->cantidad,
                    'origen'          => $m->sucursalOrigen?->nombre,
                    'destino'         => $m->sucursalDestino?->nombre ?? $m->sucursal?->nombre,
                    'stock_destino'   => (float) $m->stock_nuevo,
                    'origen_id'       => $m->sucursal_origen_id,
                    'destino_id'      => $m->sucursal_destino_id ?? $m->sucursal_id,
                    'revertido'       => str_contains((string) $m->motivo, '[REVERTIDO]'),
                ];
            })
            ->values();

        return view('movil.traslados', compact(
            'sucursales',
            'origenDefaultId',
            'destinoDefaultId',
            'recientesHoy'
        ));
    }

    /**
     * Busca productos por código de barras (escaneado con cámara), SKU, código proveedor o descripción,
     * devolviendo stock actual en sucursal Origen y Destino.
     */
    public function buscar(Request $request)
    {
        $term = trim((string) $request->input('q', ''));
        $origenId = (int) $request->input('origen_id', 1);
        $destinoId = (int) $request->input('destino_id', 2);

        if ($term === '') {
            return response()->json([]);
        }

        // 1. Buscar primero coincidencia exacta (código de barras, código interno o código proveedor)
        $exactos = Producto::where('activo', true)
            ->where('controla_stock', true)
            ->where(function ($q) use ($term) {
                $q->where('codigo_barra', $term)
                  ->orWhere('codigo', $term)
                  ->orWhere('codigo_proveedor', $term);
            })
            ->with(['categoria', 'proveedor', 'stocks' => function ($sq) use ($origenId, $destinoId) {
                $sq->whereIn('sucursal_id', array_unique([$origenId, $destinoId]));
            }])
            ->limit(10)
            ->get();

        $productos = $exactos;

        // 2. Si no hubo coincidencia exacta, búsqueda amplia por texto/subcadena
        if ($productos->isEmpty()) {
            $palabras = array_values(array_filter(explode(' ', $term)));
            $query = Producto::where('activo', true)
                ->where('controla_stock', true);

            foreach ($palabras as $pal) {
                $query->where(function ($sub) use ($pal) {
                    $sub->where('codigo_barra', 'LIKE', "%{$pal}%")
                        ->orWhere('codigo', 'LIKE', "%{$pal}%")
                        ->orWhere('codigo_proveedor', 'LIKE', "%{$pal}%")
                        ->orWhere('descripcion', 'LIKE', "%{$pal}%")
                        ->orWhere('talle', 'LIKE', "%{$pal}%")
                        ->orWhere('color', 'LIKE', "%{$pal}%");
                });
            }

            $productos = $query->with(['categoria', 'proveedor', 'stocks' => function ($sq) use ($origenId, $destinoId) {
                $sq->whereIn('sucursal_id', array_unique([$origenId, $destinoId]));
            }])
            ->orderBy('descripcion')
            ->limit(25)
            ->get();
        }

        $res = $productos->map(function (Producto $p) use ($term, $origenId, $destinoId) {
            $stOrig = (float) ($p->stocks->firstWhere('sucursal_id', $origenId)?->stock ?? 0);
            $stDest = (float) ($p->stocks->firstWhere('sucursal_id', $destinoId)?->stock ?? 0);
            $esExacto = strcasecmp((string) ($p->codigo_barra ?? ''), $term) === 0
                || strcasecmp((string) $p->codigo, $term) === 0
                || strcasecmp((string) ($p->codigo_proveedor ?? ''), $term) === 0;

            return [
                'id'               => $p->id,
                'codigo'           => $p->codigo,
                'codigo_barra'     => $p->codigo_barra,
                'codigo_proveedor' => $p->codigo_proveedor,
                'descripcion'      => $p->descripcion,
                'talle'            => $p->talle,
                'color'            => $p->color,
                'categoria'        => $p->categoria?->nombre ?? 'GENERAL',
                'proveedor'        => $p->proveedor?->nombre ?? '',
                'precio_venta'     => (float) $p->precio_venta,
                'stock_origen'     => $stOrig,
                'stock_destino'    => $stDest,
                'exact_match'      => $esExacto,
            ];
        })->values();

        return response()->json($res);
    }

    /**
     * Aprueba y ejecuta atómicamente el traslado (1 prenda o lote) o ingreso directo desde el celular.
     */
    public function aprobar(Request $request)
    {
        $validated = $request->validate([
            'modo'                => 'required|in:traslado,solo_ingreso',
            'sucursal_origen_id'  => 'required_if:modo,traslado|nullable|integer|exists:sucursales,id',
            'sucursal_destino_id' => 'required|integer|exists:sucursales,id',
            'permitir_origen_cero'=> 'nullable|boolean',
            'motivo'              => 'nullable|string|max:200',
            'items'               => 'required|array|min:1',
            'items.*.producto_id' => 'required|integer|exists:productos,id',
            'items.*.cantidad'    => 'required|numeric|min:0.01',
        ]);

        $modo = $validated['modo'];
        $origenId = (int) ($validated['sucursal_origen_id'] ?? 0);
        $destinoId = (int) $validated['sucursal_destino_id'];
        $permitirCero = $request->boolean('permitir_origen_cero', true);

        if ($modo === 'traslado' && $origenId === $destinoId) {
            return response()->json([
                'ok'      => false,
                'message' => 'La sucursal de origen y destino no pueden ser la misma.',
            ], 422);
        }

        $sucOrigen = $modo === 'traslado' ? Sucursal::findOrFail($origenId) : null;
        $sucDestino = Sucursal::findOrFail($destinoId);
        $usuarioId = Auth::id();
        $comprobante = 'MOV-' . now()->format('Ymd-His');
        $motivoBase = trim((string) ($validated['motivo'] ?? ''))
            ?: ($modo === 'traslado'
                ? "Traslado móvil escaneado: {$sucOrigen->nombre} → {$sucDestino->nombre}"
                : "Carga móvil directa en {$sucDestino->nombre}");

        try {
            $resultados = DB::transaction(function () use (
                $validated,
                $modo,
                $origenId,
                $destinoId,
                $sucOrigen,
                $sucDestino,
                $permitirCero,
                $usuarioId,
                $comprobante,
                $motivoBase
            ) {
                $procesados = [];

                foreach ($validated['items'] as $it) {
                    $prod = Producto::lockForUpdate()->findOrFail((int) $it['producto_id']);
                    $cant = round((float) $it['cantidad'], 2);

                    $stockOrigAnt = null;
                    $stockOrigNuevo = null;

                    if ($modo === 'traslado') {
                        $regOrig = ProductoStock::firstOrCreate(
                            ['producto_id' => $prod->id, 'sucursal_id' => $origenId],
                            ['stock' => 0, 'stock_minimo' => $prod->stock_minimo ?? 0, 'precio_venta' => $prod->precio_venta]
                        );
                        $regOrig = ProductoStock::where('id', $regOrig->id)->lockForUpdate()->first();
                        $stockOrigAnt = (float) $regOrig->stock;

                        if (!$permitirCero && $stockOrigAnt < $cant) {
                            throw new \RuntimeException(
                                "Stock insuficiente en {$sucOrigen->nombre} para {$prod->descripcion} (disponible: {$stockOrigAnt}, pedido: {$cant})."
                            );
                        }

                        $descuentoEfectivo = min($stockOrigAnt, $cant);
                        $stockOrigNuevo = max(0.0, round($stockOrigAnt - $cant, 2));
                        $regOrig->stock = $stockOrigNuevo;
                        $regOrig->save();

                        $notaOrigen = $motivoBase;
                        if ($stockOrigAnt < $cant) {
                            $notaOrigen .= " (Origen en {$stockOrigAnt}, topeado en 0)";
                        }

                        ProductoMovimiento::create([
                            'producto_id'         => $prod->id,
                            'sucursal_id'         => $origenId,
                            'sucursal_origen_id'  => $origenId,
                            'sucursal_destino_id' => $destinoId,
                            'tipo'                => 'traslado_salida',
                            'cantidad'            => -1 * ($descuentoEfectivo > 0 ? $descuentoEfectivo : $cant),
                            'stock_anterior'      => $stockOrigAnt,
                            'stock_nuevo'         => $stockOrigNuevo,
                            'precio_costo'        => $prod->precio_costo ?? 0,
                            'precio_venta'        => $regOrig->precio_venta ?? $prod->precio_venta ?? 0,
                            'comprobante'         => $comprobante,
                            'motivo'              => $notaOrigen,
                            'usuario_id'          => $usuarioId,
                        ]);
                    }

                    $regDest = ProductoStock::firstOrCreate(
                        ['producto_id' => $prod->id, 'sucursal_id' => $destinoId],
                        ['stock' => 0, 'stock_minimo' => $prod->stock_minimo ?? 0, 'precio_venta' => $prod->precio_venta]
                    );
                    $regDest = ProductoStock::where('id', $regDest->id)->lockForUpdate()->first();
                    $stockDestAnt = (float) $regDest->stock;
                    $stockDestNuevo = round($stockDestAnt + $cant, 2);
                    $regDest->stock = $stockDestNuevo;
                    if (empty($regDest->precio_venta) && !empty($prod->precio_venta)) {
                        $regDest->precio_venta = $prod->precio_venta;
                    }
                    $regDest->save();

                    $movDest = ProductoMovimiento::create([
                        'producto_id'         => $prod->id,
                        'sucursal_id'         => $destinoId,
                        'sucursal_origen_id'  => $modo === 'traslado' ? $origenId : null,
                        'sucursal_destino_id' => $destinoId,
                        'tipo'                => $modo === 'traslado' ? 'traslado_entrada' : 'ingreso',
                        'cantidad'            => $cant,
                        'stock_anterior'      => $stockDestAnt,
                        'stock_nuevo'         => $stockDestNuevo,
                        'precio_costo'        => $prod->precio_costo ?? 0,
                        'precio_venta'        => $regDest->precio_venta ?? $prod->precio_venta ?? 0,
                        'comprobante'         => $comprobante,
                        'motivo'              => $motivoBase,
                        'usuario_id'          => $usuarioId,
                    ]);

                    $procesados[] = [
                        'id'            => $movDest->id,
                        'comprobante'   => $comprobante,
                        'hora'          => now()->format('H:i:s'),
                        'tipo'          => $movDest->tipo,
                        'producto_id'   => $prod->id,
                        'codigo'        => $prod->codigo,
                        'codigo_barra'  => $prod->codigo_barra,
                        'descripcion'   => $prod->descripcion,
                        'talle'         => $prod->talle,
                        'color'         => $prod->color,
                        'cantidad'      => $cant,
                        'origen'        => $sucOrigen?->nombre,
                        'destino'       => $sucDestino->nombre,
                        'origen_id'     => $modo === 'traslado' ? $origenId : null,
                        'destino_id'    => $destinoId,
                        'stock_origen'  => $stockOrigNuevo,
                        'stock_destino' => $stockDestNuevo,
                        'revertido'     => false,
                    ];
                }

                return $procesados;
            });

            $totalUnid = array_sum(array_column($resultados, 'cantidad'));
            $msg = $modo === 'traslado'
                ? "✓ Traslado aprobado ({$comprobante}): {$totalUnid} unid. de {$sucOrigen->nombre} → {$sucDestino->nombre}."
                : "✓ Ingreso aprobado ({$comprobante}): +{$totalUnid} unid. en {$sucDestino->nombre}.";

            return response()->json([
                'ok'          => true,
                'message'     => $msg,
                'comprobante' => $comprobante,
                'items'       => $resultados,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Revierte un movimiento móvil puntual (botón "Deshacer" si se escaneó mal una prenda).
     */
    public function deshacer(Request $request)
    {
        $validated = $request->validate([
            'movimiento_id' => 'required|integer|exists:productos_movimientos,id',
        ]);

        try {
            $res = DB::transaction(function () use ($validated) {
                $movDest = ProductoMovimiento::lockForUpdate()->findOrFail((int) $validated['movimiento_id']);
                if (!str_starts_with((string) $movDest->comprobante, 'MOV-')) {
                    throw new \RuntimeException('Solo se pueden deshacer movimientos generados desde el escáner móvil.');
                }
                if (str_contains((string) $movDest->motivo, '[REVERTIDO]')) {
                    throw new \RuntimeException('Este movimiento ya fue revertido anteriormente.');
                }

                $cant = abs((float) $movDest->cantidad);
                $usuarioId = Auth::id();
                $compRev = 'REV-' . $movDest->comprobante;

                // 1. Restar de destino
                $regDest = ProductoStock::where('producto_id', $movDest->producto_id)
                    ->where('sucursal_id', $movDest->sucursal_id)
                    ->lockForUpdate()
                    ->first();
                if ($regDest) {
                    $antDest = (float) $regDest->stock;
                    $nueDest = max(0.0, round($antDest - $cant, 2));
                    $regDest->update(['stock' => $nueDest]);

                    ProductoMovimiento::create([
                        'producto_id'         => $movDest->producto_id,
                        'sucursal_id'         => $movDest->sucursal_id,
                        'sucursal_origen_id'  => $movDest->sucursal_origen_id,
                        'sucursal_destino_id' => $movDest->sucursal_destino_id,
                        'tipo'                => 'correccion',
                        'cantidad'            => -1 * $cant,
                        'stock_anterior'      => $antDest,
                        'stock_nuevo'         => $nueDest,
                        'precio_costo'        => $movDest->precio_costo ?? 0,
                        'precio_venta'        => $movDest->precio_venta ?? 0,
                        'comprobante'         => $compRev,
                        'motivo'              => "Reversión traslado móvil {$movDest->comprobante}",
                        'usuario_id'          => $usuarioId,
                    ]);
                }

                // 2. Si fue traslado, restituir exactamente lo que se había descontado en origen
                if ($movDest->tipo === 'traslado_entrada' && $movDest->sucursal_origen_id) {
                    $movOrig = ProductoMovimiento::where('comprobante', $movDest->comprobante)
                        ->where('producto_id', $movDest->producto_id)
                        ->where('sucursal_id', $movDest->sucursal_origen_id)
                        ->where('tipo', 'traslado_salida')
                        ->first();

                    $restituir = $movOrig
                        ? max(0.0, round((float) $movOrig->stock_anterior - (float) $movOrig->stock_nuevo, 2))
                        : $cant;

                    if ($restituir > 0) {
                        $regOrig = ProductoStock::firstOrCreate(
                            ['producto_id' => $movDest->producto_id, 'sucursal_id' => $movDest->sucursal_origen_id],
                            ['stock' => 0, 'stock_minimo' => 0, 'precio_venta' => $movDest->precio_venta ?? 0]
                        );
                        $regOrig = ProductoStock::where('id', $regOrig->id)->lockForUpdate()->first();
                        $antOrig = (float) $regOrig->stock;
                        $nueOrig = round($antOrig + $restituir, 2);
                        $regOrig->update(['stock' => $nueOrig]);

                        ProductoMovimiento::create([
                            'producto_id'         => $movDest->producto_id,
                            'sucursal_id'         => $movDest->sucursal_origen_id,
                            'sucursal_origen_id'  => $movDest->sucursal_origen_id,
                            'sucursal_destino_id' => $movDest->sucursal_destino_id,
                            'tipo'                => 'correccion',
                            'cantidad'            => $restituir,
                            'stock_anterior'      => $antOrig,
                            'stock_nuevo'         => $nueOrig,
                            'precio_costo'        => $movDest->precio_costo ?? 0,
                            'precio_venta'        => $movDest->precio_venta ?? 0,
                            'comprobante'         => $compRev,
                            'motivo'              => "Reversión traslado móvil {$movDest->comprobante} (restituye origen)",
                            'usuario_id'          => $usuarioId,
                        ]);
                    }
                }

                $movDest->update(['motivo' => trim((string) $movDest->motivo) . ' [REVERTIDO]']);

                return ['id' => $movDest->id, 'comprobante' => $compRev];
            });

            return response()->json([
                'ok'      => true,
                'message' => "↩ Movimiento revertido correctamente ({$res['comprobante']}).",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
