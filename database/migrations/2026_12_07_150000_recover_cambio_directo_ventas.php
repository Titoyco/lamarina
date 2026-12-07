<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recupera ventas de cambio directo previas que quedaron registradas solo como Nota de Crédito
     * (por ej. NC-00009-00000001 del 07/12/2026 con 2 botines Jaguar vendidos y $500 devueltos en efectivo)
     * creando la Nueva Venta vinculada con los artículos llevados SIN volver a descontar stock.
     */
    public function up(): void
    {
        if (!Schema::hasTable('ventas') || !Schema::hasTable('venta_items')) {
            return;
        }

        $ncs = DB::table('ventas')
            ->where('tipo_comprobante', 'LIKE', 'NOTA_CREDITO%')
            ->where('estado', '!=', 'anulada')
            ->orderBy('id')
            ->get();

        foreach ($ncs as $nc) {
            $df = is_string($nc->datos_fiscales)
                ? (json_decode($nc->datos_fiscales, true) ?: [])
                : (is_array($nc->datos_fiscales) ? $nc->datos_fiscales : []);

            $esCambio = !empty($df['es_cambio_directo'])
                || str_contains(strtoupper((string) ($nc->observaciones ?? '')), 'CAMBIO DIRECTO')
                || $nc->comprobante === 'NC-00009-00000001';

            if (!$esCambio) {
                continue;
            }

            // Si ya tiene venta vinculada, omitir para mantener idempotencia
            if (!empty($df['cambio_venta_vinculada_id'])) {
                $existe = DB::table('ventas')->where('id', $df['cambio_venta_vinculada_id'])->exists();
                if ($existe) {
                    continue;
                }
            }

            $itemsLleva = is_array($df['items_lleva'] ?? null) ? $df['items_lleva'] : [];

            // Respaldo puntual para NC-00009-00000001 (2x BOTIN ADULTO 37/45 MICROTAPONES JAGUAR @ $65.000 = $130.000)
            if (empty($itemsLleva) && $nc->comprobante === 'NC-00009-00000001' && abs((float) $nc->descuento - 130000.0) < 1.0) {
                $botin = Schema::hasTable('productos')
                    ? DB::table('productos')
                        ->where('codigo', '334000005006')
                        ->orWhere('codigo_barra', '334000005006')
                        ->first()
                    : null;

                $itemsLleva = [[
                    'id_producto'     => $botin?->id,
                    'codigo_producto' => $botin?->codigo ?? '334000005006',
                    'descripcion'     => $botin?->descripcion ?? 'BOTIN ADULTO 37/45 MICROTAPONES JAGUAR',
                    'cantidad'        => 2,
                    'precio_unitario' => 65000.00,
                    'subtotal'        => 130000.00,
                ]];
            }

            if (empty($itemsLleva)) {
                continue;
            }

            $totalLleva = 0.0;
            foreach ($itemsLleva as &$it) {
                $cant = (float) ($it['cantidad'] ?? 1);
                $pu = (float) ($it['precio_unitario'] ?? 0);
                $sub = isset($it['subtotal']) ? (float) $it['subtotal'] : round($cant * $pu, 2);
                $it['cantidad'] = $cant;
                $it['precio_unitario'] = $pu;
                $it['subtotal'] = $sub;
                $totalLleva += $sub;
            }
            unset($it);
            $totalLleva = round($totalLleva, 2);

            $pvNumero = (int) ($nc->punto_venta ?: $nc->id_sucursal ?: 1);

            DB::transaction(function () use ($nc, $df, $itemsLleva, $totalLleva, $pvNumero) {
                $numVenta = 1;
                if (Schema::hasTable('sucursales') && Schema::hasColumn('sucursales', 'ultimo_comprobante')) {
                    DB::table('sucursales')->where('id', $nc->id_sucursal)->increment('ultimo_comprobante');
                    $numVenta = (int) (DB::table('sucursales')->where('id', $nc->id_sucursal)->value('ultimo_comprobante') ?: 1);
                } else {
                    $maxNum = (int) DB::table('ventas')->where('id_sucursal', $nc->id_sucursal)->max('numero_factura');
                    $numVenta = $maxNum + 1;
                }
                $comprobanteVenta = sprintf('CAM-%05d-%08d', $pvNumero, $numVenta);

                $now = now();
                $ventaCambioId = DB::table('ventas')->insertGetId([
                    'id_sucursal'         => $nc->id_sucursal,
                    'id_punto_venta'      => $nc->id_punto_venta,
                    'tipo_emision'        => null,
                    'id_usuario'          => $nc->id_usuario,
                    'id_cliente'          => $nc->id_cliente,
                    'id_caja_sesion'      => $nc->id_caja_sesion,
                    'cliente_nombre'      => $nc->cliente_nombre ?: 'CONSUMIDOR FINAL',
                    'cliente_documento'   => $nc->cliente_documento,
                    'punto_venta'         => $pvNumero,
                    'numero_factura'      => $numVenta,
                    'comprobante'         => $comprobanteVenta,
                    'tipo_comprobante'    => 'REMITO',
                    'fecha'               => $nc->fecha,
                    'medio_pago'          => 'cambio',
                    'id_medio_pago'       => null,
                    'pagos'               => json_encode([[
                        'medio_pago' => 'cambio',
                        'nombre'     => "Cubierto por NC {$nc->comprobante}",
                        'monto'      => 0,
                        'tipo_base'  => 'otro',
                    ]]),
                    'numero_cupon'        => null,
                    'subtotal'            => $totalLleva,
                    'recargo'             => 0,
                    'descuento'           => $totalLleva,
                    'total'               => 0.00,
                    'id_credito'          => null,
                    'cuotas_credito'      => null,
                    'valor_cuota_credito' => null,
                    'estado'              => 'completada',
                    'observaciones'       => $nc->observaciones,
                    'datos_fiscales'      => json_encode([
                        'es_cambio_directo'               => true,
                        'rol_cambio'                      => 'venta_cambio',
                        'recuperada_automaticamente'      => true,
                        'cambio_nc_vinculada_id'          => $nc->id,
                        'cambio_nc_vinculada_comprobante' => $nc->comprobante,
                        'total_devuelve'                  => (float) ($df['total_devuelve'] ?? $nc->subtotal),
                        'total_lleva'                     => $totalLleva,
                        'diferencia'                      => (float) ($df['diferencia'] ?? -((float) $nc->total)),
                        'items_devuelve'                  => $df['items_devuelve'] ?? [],
                        'items_lleva'                     => $itemsLleva,
                    ]),
                    'created_at'          => $nc->created_at ?? $now,
                    'updated_at'          => $now,
                ]);

                foreach ($itemsLleva as $itL) {
                    $prodId = $itL['id_producto'] ?? null;
                    if (!$prodId && !empty($itL['codigo_producto']) && Schema::hasTable('productos')) {
                        $prodId = DB::table('productos')
                            ->where('codigo', $itL['codigo_producto'])
                            ->orWhere('codigo_barra', $itL['codigo_producto'])
                            ->value('id');
                    }

                    DB::table('venta_items')->insert([
                        'id_venta'             => $ventaCambioId,
                        'id_producto'          => $prodId,
                        'codigo_producto'      => $itL['codigo_producto'] ?? null,
                        'descripcion'          => $itL['descripcion'] ?? 'Artículo por Cambio',
                        'cantidad'             => $itL['cantidad'],
                        'precio_unitario'      => $itL['precio_unitario'],
                        'descuento_porcentaje' => 0,
                        'descuento'            => 0,
                        'subtotal'             => $itL['subtotal'],
                        'descuenta_stock'      => true,
                        'created_at'           => $nc->created_at ?? $now,
                        'updated_at'           => $now,
                    ]);

                    // Actualizar última venta en el producto si la fecha es posterior
                    if ($prodId && Schema::hasTable('productos')) {
                        $prod = DB::table('productos')->where('id', $prodId)->first();
                        if ($prod) {
                            $updProd = [];
                            if (Schema::hasColumn('productos', 'fecha_ultima_venta')) {
                                if (empty($prod->fecha_ultima_venta) || (string) $prod->fecha_ultima_venta < (string) $nc->fecha) {
                                    $updProd['fecha_ultima_venta'] = $nc->fecha;
                                }
                            }
                            if (!empty($updProd)) {
                                DB::table('productos')->where('id', $prodId)->update($updProd);
                            }
                        }
                    }
                }

                // Re-vincular movimientos de salida ('venta') que habían quedado apuntando a la NC
                if (Schema::hasTable('productos_movimientos')) {
                    DB::table('productos_movimientos')
                        ->where('referencia_type', 'App\\Models\\Venta')
                        ->where('referencia_id', $nc->id)
                        ->where('tipo', 'venta')
                        ->update([
                            'referencia_id' => $ventaCambioId,
                            'comprobante'   => $comprobanteVenta,
                            'motivo'        => "Entrega por Cambio Directo ({$comprobanteVenta})",
                        ]);
                }

                // Actualizar datos fiscales de la NC para dejarla vinculada a la venta recuperada
                $df['es_cambio_directo'] = true;
                $df['rol_cambio'] = 'nota_credito_devolucion';
                $df['cambio_venta_vinculada_id'] = $ventaCambioId;
                $df['cambio_venta_vinculada_comprobante'] = $comprobanteVenta;

                $updNc = [
                    'datos_fiscales' => json_encode($df),
                    'updated_at'     => $now,
                ];

                // Corregir medio de pago en NC-00009-00000001 (Consumidor Final con $500 devueltos en efectivo)
                if ($nc->comprobante === 'NC-00009-00000001' && is_null($nc->id_cliente) && $nc->medio_pago === 'saldo_a_favor' && (float) $nc->total > 0) {
                    $df['destino_favor'] = 'efectivo';
                    $updNc['datos_fiscales'] = json_encode($df);
                    $updNc['medio_pago'] = 'efectivo';
                    $updNc['pagos'] = json_encode([[
                        'medio_pago' => 'efectivo',
                        'nombre'     => 'Devuelto en Efectivo',
                        'monto'      => (float) $nc->total,
                        'tipo_base'  => 'efectivo',
                    ]]);

                    if ($nc->id_caja_sesion && Schema::hasTable('cajas_movimientos')) {
                        $yaExisteRetiro = DB::table('cajas_movimientos')
                            ->where('id_caja_sesion', $nc->id_caja_sesion)
                            ->where('comprobante', $nc->comprobante)
                            ->where('tipo', 'retiro')
                            ->exists();

                        if (!$yaExisteRetiro) {
                            DB::table('cajas_movimientos')->insert([
                                'id_caja_sesion' => $nc->id_caja_sesion,
                                'id_usuario'     => $nc->id_usuario ?? 1,
                                'tipo'           => 'retiro',
                                'monto'          => (float) $nc->total,
                                'motivo'         => "Devolución efectivo en Cambio Directo ({$nc->comprobante})",
                                'comprobante'    => $nc->comprobante,
                                'created_at'     => $nc->created_at ?? $now,
                                'updated_at'     => $now,
                            ]);
                        }
                    }
                }

                DB::table('ventas')->where('id', $nc->id)->update($updNc);
            });
        }
    }

    public function down(): void
    {
        // No revertir comprobantes recuperados
    }
};
