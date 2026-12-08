<?php

namespace App\Console\Commands;

use App\Models\Sucursal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DescontarAntartidaDeSanMartinCommand extends Command
{
    protected $signature = 'app:descontar-antartida-de-san-martin
                            {--desde=2026-12-03 : Fecha desde la cual operó Sucursal Antártida (YYYY-MM-DD)}
                            {--dry-run : Simula el cálculo y muestra los artículos afectados sin modificar la base de datos}
                            {--force : Permite ejecutar nuevamente aunque ya existan movimientos con el mismo comprobante}
                            {--permitir-negativo : Permite stock negativo en San Martín si el descuento supera su stock actual (por defecto topea en 0)}
                            {--csv= : Ruta opcional para exportar el detalle completo a Excel/CSV (ej: storage/app/descuento_ua_us.csv)}';

    protected $description = 'Descuenta del stock de Ushuaia - San Martín (US) el stock actual y las ventas netas de Ushuaia - Antártida (UA) desde la fecha indicada, con auditoría en productos_movimientos';

    public function handle(): int
    {
        $desde = trim((string) ($this->option('desde') ?: '2026-12-03'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $this->error("Formato de fecha inválido en --desde ({$desde}). Use YYYY-MM-DD (ej: 2026-12-03).");
            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $permitirNeg = (bool) $this->option('permitir-negativo');
        $csvPath = $this->option('csv');

        $sucUS = Sucursal::where('codigo_sucursal', 'US')->first();
        $sucUA = Sucursal::where('codigo_sucursal', 'UA')->first();

        if (!$sucUS || !$sucUA) {
            $this->error('No se encontraron ambas sucursales (US = San Martín y UA = Antártida) en la base de datos.');
            return 1;
        }

        $usId = (int) $sucUS->id;
        $uaId = (int) $sucUA->id;
        $comprobanteTag = 'SYNC-UA-TO-US-' . str_replace('-', '', $desde);
        $desdeDt = "{$desde} 00:00:00";

        $this->info('=========================================================================');
        $this->info('  DESCUENTO DE STOCK ANTÁRTIDA (UA) DESDE SAN MARTÍN (US)');
        $this->info("  Sucursal origen (descuenta) : #{$usId} {$sucUS->nombre} ({$sucUS->codigo_sucursal})");
        $this->info("  Sucursal destino (consumió) : #{$uaId} {$sucUA->nombre} ({$sucUA->codigo_sucursal})");
        $this->info("  Ventas consideradas desde   : {$desdeDt}");
        $this->info("  Comprobante auditoría       : {$comprobanteTag}");
        $this->info('  Fórmula por artículo        : StockActual(UA) + Vendido(UA) - Devuelto(UA)');
        $this->info('  Modo                        : ' . ($dryRun ? 'SIMULACIÓN (--dry-run, sin cambios)' : 'APLICACIÓN REAL'));
        $this->info('=========================================================================');

        // Protección anti-duplicado
        $yaAplicado = DB::table('productos_movimientos')
            ->where('sucursal_id', $usId)
            ->where('comprobante', $comprobanteTag)
            ->count();

        if ($yaAplicado > 0 && !$dryRun && !$force) {
            $this->error("Ya existen {$yaAplicado} movimientos registrados en San Martín con el comprobante '{$comprobanteTag}'.");
            $this->warn('Para evitar descontar el stock dos veces, la ejecución fue detenida.');
            $this->line('Si re-sincronizaste San Martín desde db.mdb y necesitás volver a descontar, agregá la bandera --force.');
            return 1;
        }
        if ($yaAplicado > 0 && $dryRun) {
            $this->warn("⚠ Aviso: ya existen {$yaAplicado} movimientos previos con '{$comprobanteTag}' en esta base de datos.");
        }

        // 1. Stock actual en Antártida (UA)
        $stockUaMap = DB::table('productos_stock as ps')
            ->join('productos as p', 'p.id', '=', 'ps.producto_id')
            ->where('ps.sucursal_id', $uaId)
            ->where('p.controla_stock', 1)
            ->where('ps.stock', '>', 0)
            ->pluck('ps.stock', 'ps.producto_id')
            ->toArray();

        // 2. Unidades vendidas en Antártida (UA) desde $desde (facturas y remitos completados, excluyendo presupuestos, anuladas y NC)
        $tiposNC = ['NOTA_CREDITO', 'NOTA_CREDITO_A', 'NOTA_CREDITO_B', 'NOTA_CREDITO_C'];

        $vendidoUaMap = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.id_venta')
            ->join('productos as p', 'p.id', '=', 'vi.id_producto')
            ->where('v.id_sucursal', $uaId)
            ->where('v.fecha', '>=', $desdeDt)
            ->whereIn('v.estado', ['completada', 'remito'])
            ->whereNotIn('v.tipo_comprobante', array_merge(['PRESUPUESTO'], $tiposNC))
            ->whereNotNull('vi.id_producto')
            ->where('p.controla_stock', 1)
            ->groupBy('vi.id_producto')
            ->selectRaw('vi.id_producto, SUM(vi.cantidad) as total_vendido')
            ->pluck('total_vendido', 'vi.id_producto')
            ->toArray();

        // 3. Unidades devueltas por Nota de Crédito en Antártida (UA) desde $desde
        //    (al devolverse una prenda ya volvió a sumar a stock_ua, así que restarla evita descontarla doble en US)
        $devueltoUaMap = DB::table('venta_items as vi')
            ->join('ventas as v', 'v.id', '=', 'vi.id_venta')
            ->join('productos as p', 'p.id', '=', 'vi.id_producto')
            ->where('v.id_sucursal', $uaId)
            ->where('v.fecha', '>=', $desdeDt)
            ->where('v.estado', 'completada')
            ->whereIn('v.tipo_comprobante', $tiposNC)
            ->whereNotNull('vi.id_producto')
            ->where('p.controla_stock', 1)
            ->groupBy('vi.id_producto')
            ->selectRaw('vi.id_producto, SUM(vi.cantidad) as total_devuelto')
            ->pluck('total_devuelto', 'vi.id_producto')
            ->toArray();

        $prodIds = array_values(array_unique(array_merge(
            array_keys($stockUaMap),
            array_keys($vendidoUaMap),
            array_keys($devueltoUaMap)
        )));

        if (empty($prodIds)) {
            $this->warn('No se encontraron productos con stock actual ni ventas en Sucursal Antártida desde ' . $desde . '.');
            return 0;
        }

        // Cargar ficha de productos y stock actual de San Martín (US)
        $productosInfo = DB::table('productos')
            ->whereIn('id', $prodIds)
            ->get(['id', 'codigo', 'descripcion', 'precio_costo', 'precio_venta', 'stock_minimo'])
            ->keyBy('id');

        $stockUsMap = DB::table('productos_stock')
            ->where('sucursal_id', $usId)
            ->whereIn('producto_id', $prodIds)
            ->get(['id', 'producto_id', 'stock'])
            ->keyBy('producto_id');

        $ajustes = [];
        $totalStockUa = 0.0;
        $totalVendidoUa = 0.0;
        $totalDevueltoUa = 0.0;
        $totalADescontar = 0.0;
        $totalDescontadoEfectivo = 0.0;
        $totalFaltanteEnUs = 0.0;
        $conStockInsuficiente = 0;

        foreach ($prodIds as $pid) {
            $pid = (int) $pid;
            $prod = $productosInfo->get($pid);
            if (!$prod) {
                continue;
            }

            $stUa = round((float) ($stockUaMap[$pid] ?? 0), 2);
            $veUa = round((float) ($vendidoUaMap[$pid] ?? 0), 2);
            $deUa = round((float) ($devueltoUaMap[$pid] ?? 0), 2);

            $descuento = round($stUa + $veUa - $deUa, 2);
            if ($descuento <= 0.001) {
                continue;
            }

            $usRow = $stockUsMap->get($pid);
            $stUsAntes = $usRow ? round((float) $usRow->stock, 2) : 0.0;

            if ($permitirNeg) {
                $stUsDespues = round($stUsAntes - $descuento, 2);
                $descuentoEfectivo = $descuento;
                $faltante = 0.0;
            } else {
                $stUsDespues = max(0.0, round($stUsAntes - $descuento, 2));
                $descuentoEfectivo = round($stUsAntes - $stUsDespues, 2);
                $faltante = max(0.0, round($descuento - $descuentoEfectivo, 2));
            }

            if ($faltante > 0.001) {
                $conStockInsuficiente++;
            }

            $totalStockUa += $stUa;
            $totalVendidoUa += $veUa;
            $totalDevueltoUa += $deUa;
            $totalADescontar += $descuento;
            $totalDescontadoEfectivo += $descuentoEfectivo;
            $totalFaltanteEnUs += $faltante;

            $ajustes[] = [
                'producto_id'        => $pid,
                'codigo'             => (string) $prod->codigo,
                'descripcion'        => (string) $prod->descripcion,
                'precio_costo'       => (float) ($prod->precio_costo ?? 0),
                'precio_venta'       => (float) ($prod->precio_venta ?? 0),
                'stock_minimo'       => (float) ($prod->stock_minimo ?? 2),
                'stock_us_antes'     => $stUsAntes,
                'stock_ua'           => $stUa,
                'vendido_ua'         => $veUa,
                'devuelto_ua'        => $deUa,
                'descuento_teorico'  => $descuento,
                'descuento_efectivo' => $descuentoEfectivo,
                'stock_us_despues'   => $stUsDespues,
                'faltante_us'        => $faltante,
                'us_stock_row_id'    => $usRow?->id,
            ];
        }

        usort($ajustes, fn ($a, $b) => strcmp($a['codigo'], $b['codigo']));

        if (empty($ajustes)) {
            $this->info('No hay unidades netas para descontar de San Martín.');
            return 0;
        }

        // Mostrar muestra en tabla (hasta 40 filas en pantalla para no inundar terminal)
        $previewRows = array_slice($ajustes, 0, 40);
        $this->table(
            ['Código', 'Descripción', 'US Antes', 'Stock UA', 'Vend UA', 'Dev UA', 'Descontar', 'US Final', 'Dif.'],
            array_map(fn ($r) => [
                $r['codigo'],
                mb_substr($r['descripcion'], 0, 32),
                number_format($r['stock_us_antes'], 2, ',', '.'),
                number_format($r['stock_ua'], 2, ',', '.'),
                number_format($r['vendido_ua'], 2, ',', '.'),
                number_format($r['devuelto_ua'], 2, ',', '.'),
                '-' . number_format($r['descuento_teorico'], 2, ',', '.'),
                number_format($r['stock_us_despues'], 2, ',', '.'),
                $r['faltante_us'] > 0 ? ('⚠ ' . number_format($r['faltante_us'], 2, ',', '.')) : 'OK',
            ], $previewRows)
        );
        if (count($ajustes) > 40) {
            $this->line('  ... y ' . (count($ajustes) - 40) . ' artículo(s) más (use --csv=storage/app/descuento_ua_us.csv para exportar el listado completo).');
        }

        $this->newLine();
        $this->info('--- RESUMEN CONSOLIDADO ---');
        $this->line('  Artículos afectados            : ' . count($ajustes));
        $this->line('  Stock actual en Antártida (UA) : ' . number_format($totalStockUa, 2, ',', '.') . ' u.');
        $this->line('  Vendido en Antártida (>= ' . $desde . ') : ' . number_format($totalVendidoUa, 2, ',', '.') . ' u.');
        $this->line('  Devuelto por NC en Antártida   : ' . number_format($totalDevueltoUa, 2, ',', '.') . ' u.');
        $this->line('  Total teórico a descontar (US) : -' . number_format($totalADescontar, 2, ',', '.') . ' u.');
        $this->line('  Total efectivo descontado (US) : -' . number_format($totalDescontadoEfectivo, 2, ',', '.') . ' u.');
        if ($conStockInsuficiente > 0) {
            $this->warn("  ⚠ {$conStockInsuficiente} artículo(s) tenían menos stock en San Martín que lo consumido por Antártida (diferencia total topeada en 0: " . number_format($totalFaltanteEnUs, 2, ',', '.') . ' u.).');
        }

        if ($csvPath) {
            $this->exportarCsv($csvPath, $ajustes);
        }

        if ($dryRun) {
            $this->newLine();
            $this->info('✓ SIMULACIÓN FINALIZADA (no se modificó la base de datos).');
            return 0;
        }

        $now = now()->toDateTimeString();
        $userId = (int) (DB::table('users')->orderBy('id')->value('id') ?: 1);
        $aplicados = 0;

        DB::transaction(function () use ($ajustes, $usId, $uaId, $userId, $comprobanteTag, $desde, $now, &$aplicados) {
            foreach ($ajustes as $r) {
                if ($r['us_stock_row_id']) {
                    DB::table('productos_stock')
                        ->where('id', $r['us_stock_row_id'])
                        ->update([
                            'stock'      => $r['stock_us_despues'],
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('productos_stock')->insert([
                        'producto_id'  => $r['producto_id'],
                        'sucursal_id'  => $usId,
                        'stock'        => $r['stock_us_despues'],
                        'stock_minimo' => $r['stock_minimo'],
                        'punto_compra' => 5.00,
                        'precio_venta' => $r['precio_venta'],
                        'ubicacion'    => 'Ushuaia - San Martín',
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                }

                $obs = "Stock UA: {$r['stock_ua']} + Vendido UA (>={$desde}): {$r['vendido_ua']} - Devuelto UA: {$r['devuelto_ua']} = {$r['descuento_teorico']} u.";
                if ($r['faltante_us'] > 0) {
                    $obs .= " [Stock US previo ({$r['stock_us_antes']}) menor al descuento teórico; topeado en 0, diferencia no cubierta: {$r['faltante_us']} u.]";
                }

                DB::table('productos_movimientos')->insert([
                    'producto_id'         => $r['producto_id'],
                    'sucursal_id'         => $usId,
                    'tipo'                => 'traslado_salida',
                    'cantidad'            => -$r['descuento_efectivo'],
                    'stock_anterior'      => $r['stock_us_antes'],
                    'stock_nuevo'         => $r['stock_us_despues'],
                    'precio_costo'        => $r['precio_costo'],
                    'precio_venta'        => $r['precio_venta'],
                    'usuario_id'          => $userId,
                    'sucursal_origen_id'  => $usId,
                    'sucursal_destino_id' => $uaId,
                    'comprobante'         => $comprobanteTag,
                    'motivo'              => "Descuento mercadería enviada/vendida en Suc. Antártida (desde {$desde})",
                    'observaciones'       => $obs,
                    'referencia_type'     => null,
                    'referencia_id'       => null,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ]);

                $aplicados++;
            }
        });

        $this->newLine();
        $this->info("✓ Stock de San Martín actualizado y auditado correctamente en {$aplicados} artículo(s) (comprobante {$comprobanteTag}).");
        return 0;
    }

    protected function exportarCsv(string $path, array $ajustes): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $fp = fopen($path, 'w');
        fwrite($fp, "\xEF\xBB\xBF");
        fputcsv($fp, [
            'Codigo', 'Descripcion', 'Stock_US_Antes', 'Stock_UA_Actual',
            'Vendido_UA', 'Devuelto_NC_UA', 'Descuento_Teorico',
            'Descuento_Efectivo', 'Stock_US_Final', 'Diferencia_Tope_0',
        ], ';');
        foreach ($ajustes as $r) {
            fputcsv($fp, [
                $r['codigo'],
                $r['descripcion'],
                number_format($r['stock_us_antes'], 2, ',', ''),
                number_format($r['stock_ua'], 2, ',', ''),
                number_format($r['vendido_ua'], 2, ',', ''),
                number_format($r['devuelto_ua'], 2, ',', ''),
                number_format($r['descuento_teorico'], 2, ',', ''),
                number_format($r['descuento_efectivo'], 2, ',', ''),
                number_format($r['stock_us_despues'], 2, ',', ''),
                number_format($r['faltante_us'], 2, ',', ''),
            ], ';');
        }
        fclose($fp);
        $this->info("✓ Reporte CSV exportado en: {$path}");
    }
}
