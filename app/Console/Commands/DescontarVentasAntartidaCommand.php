<?php

namespace App\Console\Commands;

use App\Models\Sucursal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DescontarVentasAntartidaCommand extends Command
{
    protected $signature = 'app:descontar-ventas-antartida
                            {--desde=2026-12-03 : Fecha desde la cual descontar ventas netas de Antártida (YYYY-MM-DD)}
                            {--dry-run : Simula el ajuste y muestra todos los artículos afectados sin modificar la base de datos}
                            {--force : Permite volver a ejecutar aunque ya existan movimientos con el mismo comprobante}
                            {--devolver-duplicado-us : Además devuelve a San Martín (US) la cantidad descontada a UA si SYNC-UA-TO-US descontó stock + ventas del mismo artículo}
                            {--csv= : Ruta opcional para exportar el detalle completo a Excel/CSV}';

    protected $description = 'Descuenta del stock actual de Ushuaia - Antártida (UA) las ventas netas (Vendido - Devuelto por NC) desde la fecha indicada, evitando stock positivo de mercadería ya vendida';

    public function handle(): int
    {
        $desde = trim((string) ($this->option('desde') ?: '2026-12-03'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $this->error("Formato de fecha inválido en --desde ({$desde}). Use YYYY-MM-DD.");
            return 1;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');
        $devolverUs = (bool) $this->option('devolver-duplicado-us');
        $csvPath = $this->option('csv');

        $sucUA = Sucursal::where('codigo_sucursal', 'UA')->first();
        $sucUS = Sucursal::where('codigo_sucursal', 'US')->first();
        if (!$sucUA) {
            $this->error('No se encontró la sucursal Ushuaia - Antártida (codigo_sucursal = UA).');
            return 1;
        }

        $uaId = (int) $sucUA->id;
        $usId = $sucUS ? (int) $sucUS->id : null;
        $desdeDt = "{$desde} 00:00:00";
        $tagDate = str_replace('-', '', $desde);
        $comprobanteUa = "SYNC-VENTAS-UA-{$tagDate}";
        $comprobanteUsFix = "FIX-DUP-UA-US-{$tagDate}";

        $this->info('=========================================================================');
        $this->info('  REGULARIZACIÓN DE STOCK — DESCUENTO DE VENTAS NETAS EN ANTÁRTIDA (UA)');
        $this->info("  Sucursal destino            : #{$uaId} {$sucUA->nombre} ({$sucUA->codigo_sucursal})");
        $this->info("  Ventas consideradas desde   : {$desdeDt}");
        $this->info("  Comprobante auditoría UA    : {$comprobanteUa}");
        $this->info('  Fórmula por artículo        : max(0, Vendido(UA) - Devuelto NC(UA))');
        $this->info('  Devolver duplicado a US     : ' . ($devolverUs ? 'SÍ (--devolver-duplicado-us)' : 'NO (solo descuenta UA)'));
        $this->info('  Modo                        : ' . ($dryRun ? 'SIMULACIÓN (--dry-run, sin cambios)' : 'APLICACIÓN REAL'));
        $this->info('=========================================================================');

        // Protección anti-duplicado
        $yaAplicado = DB::table('productos_movimientos')
            ->where('sucursal_id', $uaId)
            ->where('comprobante', $comprobanteUa)
            ->count();

        if ($yaAplicado > 0 && !$dryRun && !$force) {
            $this->error("Ya existen {$yaAplicado} movimientos registrados en Antártida con el comprobante '{$comprobanteUa}'.");
            $this->warn('Ejecución detenida para evitar descontar dos veces. Use --force solo si está seguro.');
            return 1;
        }

        $tiposNC = ['NOTA_CREDITO', 'NOTA_CREDITO_A', 'NOTA_CREDITO_B', 'NOTA_CREDITO_C'];

        // 1. Vendido en Antártida (UA) desde $desde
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

        // 2. Devuelto por Nota de Crédito en Antártida (UA) desde $desde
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

        $prodIds = array_values(array_unique(array_merge(array_keys($vendidoUaMap), array_keys($devueltoUaMap))));
        if (empty($prodIds)) {
            $this->warn("No se encontraron ventas en Sucursal Antártida desde {$desde}.");
            return 0;
        }

        $productosInfo = DB::table('productos')
            ->whereIn('id', $prodIds)
            ->get(['id', 'codigo', 'descripcion', 'precio_costo', 'precio_venta'])
            ->keyBy('id');

        $stockUaRows = DB::table('productos_stock')
            ->where('sucursal_id', $uaId)
            ->whereIn('producto_id', $prodIds)
            ->get(['id', 'producto_id', 'stock'])
            ->keyBy('producto_id');

        $stockUsRows = $usId
            ? DB::table('productos_stock')
                ->where('sucursal_id', $usId)
                ->whereIn('producto_id', $prodIds)
                ->get(['id', 'producto_id', 'stock'])
                ->keyBy('producto_id')
            : collect();

        // Verificar cuántos movimientos previos de SYNC-UA-TO-US existen en US por producto (diagnóstico)
        $syncUsPrevioMap = $usId
            ? DB::table('productos_movimientos')
                ->where('sucursal_id', $usId)
                ->where('comprobante', "SYNC-UA-TO-US-{$tagDate}")
                ->whereIn('producto_id', $prodIds)
                ->groupBy('producto_id')
                ->selectRaw('producto_id, SUM(ABS(cantidad)) as descontado_us')
                ->pluck('descontado_us', 'producto_id')
                ->toArray()
            : [];

        $ajustes = [];
        $totVend = 0.0;
        $totDev = 0.0;
        $totDescTeorico = 0.0;
        $totDescEfectivo = 0.0;
        $totDevolverUs = 0.0;

        foreach ($prodIds as $pid) {
            $pid = (int) $pid;
            $prod = $productosInfo->get($pid);
            if (!$prod) {
                continue;
            }

            $vend = round((float) ($vendidoUaMap[$pid] ?? 0), 2);
            $dev = round((float) ($devueltoUaMap[$pid] ?? 0), 2);
            $netoVendido = max(0.0, round($vend - $dev, 2));
            if ($netoVendido <= 0.001) {
                continue;
            }

            $uaRow = $stockUaRows->get($pid);
            $stUaAntes = $uaRow ? round((float) $uaRow->stock, 2) : 0.0;
            $stUaDespues = max(0.0, round($stUaAntes - $netoVendido, 2));
            $descEfectivo = round($stUaAntes - $stUaDespues, 2);

            if ($descEfectivo <= 0.001) {
                // Ya está en 0 en Antártida: no hace falta tocar nada
                continue;
            }

            $usRow = $stockUsRows->get($pid);
            $stUsAntes = $usRow ? round((float) $usRow->stock, 2) : 0.0;
            $descPrevioUs = round((float) ($syncUsPrevioMap[$pid] ?? 0), 2);
            // Si SYNC-UA-TO-US ya había descontado de US tanto el stock actual de UA (que incluía esta venta) como la venta,
            // el excedente duplicado en US es como máximo min($descEfectivo, $descPrevioUs)
            $devolverAUs = ($devolverUs && $usId && $descPrevioUs > 0)
                ? min($descEfectivo, $descPrevioUs)
                : 0.0;

            $totVend += $vend;
            $totDev += $dev;
            $totDescTeorico += $netoVendido;
            $totDescEfectivo += $descEfectivo;
            $totDevolverUs += $devolverAUs;

            $ajustes[] = [
                'producto_id'        => $pid,
                'codigo'             => (string) $prod->codigo,
                'descripcion'        => (string) $prod->descripcion,
                'precio_costo'       => (float) ($prod->precio_costo ?? 0),
                'precio_venta'       => (float) ($prod->precio_venta ?? 0),
                'ua_row_id'          => $uaRow?->id,
                'us_row_id'          => $usRow?->id,
                'stock_ua_antes'     => $stUaAntes,
                'vendido_ua'         => $vend,
                'devuelto_ua'        => $dev,
                'neto_vendido'       => $netoVendido,
                'descuento_efectivo' => $descEfectivo,
                'stock_ua_despues'   => $stUaDespues,
                'stock_us_antes'     => $stUsAntes,
                'devolver_us'        => $devolverAUs,
                'stock_us_despues'   => round($stUsAntes + $devolverAUs, 2),
                'sync_us_previo'     => $descPrevioUs,
            ];
        }

        usort($ajustes, fn ($a, $b) => strcmp($a['codigo'], $b['codigo']));

        if (empty($ajustes)) {
            $this->info('✓ Todos los productos vendidos en Antártida ya tienen stock 0 (o fueron compensados por devoluciones). No hay nada que descontar.');
            return 0;
        }

        $preview = array_slice($ajustes, 0, 40);
        $headers = ['Código', 'Descripción', 'UA Antes', 'Vend UA', 'Dev UA', 'Baja UA', 'UA Final'];
        if ($devolverUs) {
            $headers[] = 'US Antes';
            $headers[] = '+Dev. US';
            $headers[] = 'US Final';
        }

        $this->table(
            $headers,
            array_map(function ($r) use ($devolverUs) {
                $row = [
                    $r['codigo'],
                    mb_substr($r['descripcion'], 0, 30),
                    number_format($r['stock_ua_antes'], 2, ',', '.'),
                    number_format($r['vendido_ua'], 2, ',', '.'),
                    number_format($r['devuelto_ua'], 2, ',', '.'),
                    '-' . number_format($r['descuento_efectivo'], 2, ',', '.'),
                    number_format($r['stock_ua_despues'], 2, ',', '.'),
                ];
                if ($devolverUs) {
                    $row[] = number_format($r['stock_us_antes'], 2, ',', '.');
                    $row[] = '+' . number_format($r['devolver_us'], 2, ',', '.');
                    $row[] = number_format($r['stock_us_despues'], 2, ',', '.');
                }
                return $row;
            }, $preview)
        );
        if (count($ajustes) > 40) {
            $this->line('  ... y ' . (count($ajustes) - 40) . ' artículo(s) más (use --csv=storage/app/baja_ventas_ua.csv para ver el listado completo).');
        }

        $this->newLine();
        $this->info('--- RESUMEN CONSOLIDADO ---');
        $this->line('  Artículos con stock positivo a bajar en UA : ' . count($ajustes));
        $this->line('  Total vendido en UA (>= ' . $desde . ')       : ' . number_format($totVend, 2, ',', '.') . ' u.');
        $this->line('  Total devuelto por NC en UA                : ' . number_format($totDev, 2, ',', '.') . ' u.');
        $this->line('  Total neto a descontar de UA               : -' . number_format($totDescEfectivo, 2, ',', '.') . ' u.');
        if ($devolverUs) {
            $this->line('  Total duplicado a restituir a San Martín   : +' . number_format($totDevolverUs, 2, ',', '.') . ' u.');
        } elseif (!empty($syncUsPrevioMap)) {
            $this->warn('  ℹ Nota: se detectaron descuentos previos SYNC-UA-TO-US en San Martín sobre estos artículos. Si el stock inicial de Antártida ya incluía estas ventas sin rebajar, podés pasar --devolver-duplicado-us para restituir ese excedente a San Martín.');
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
        $aplicadosUa = 0;
        $aplicadosUs = 0;

        DB::transaction(function () use (
            $ajustes,
            $uaId,
            $usId,
            $userId,
            $comprobanteUa,
            $comprobanteUsFix,
            $desde,
            $now,
            $devolverUs,
            &$aplicadosUa,
            &$aplicadosUs
        ) {
            foreach ($ajustes as $r) {
                if ($r['ua_row_id']) {
                    DB::table('productos_stock')
                        ->where('id', $r['ua_row_id'])
                        ->update([
                            'stock'      => $r['stock_ua_despues'],
                            'updated_at' => $now,
                        ]);

                    DB::table('productos_movimientos')->insert([
                        'producto_id'         => $r['producto_id'],
                        'sucursal_id'         => $uaId,
                        'tipo'                => 'correccion',
                        'cantidad'            => -$r['descuento_efectivo'],
                        'stock_anterior'      => $r['stock_ua_antes'],
                        'stock_nuevo'         => $r['stock_ua_despues'],
                        'precio_costo'        => $r['precio_costo'],
                        'precio_venta'        => $r['precio_venta'],
                        'usuario_id'          => $userId,
                        'sucursal_origen_id'  => $uaId,
                        'sucursal_destino_id' => null,
                        'comprobante'         => $comprobanteUa,
                        'motivo'              => "Regularización ventas netas Suc. Antártida (desde {$desde})",
                        'observaciones'       => "Vendido UA: {$r['vendido_ua']} - Devuelto NC UA: {$r['devuelto_ua']} = Neto {$r['neto_vendido']} u. (Descontado efectivo: {$r['descuento_efectivo']} u.)",
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);
                    $aplicadosUa++;
                }

                if ($devolverUs && $usId && $r['devolver_us'] > 0.001 && $r['us_row_id']) {
                    DB::table('productos_stock')
                        ->where('id', $r['us_row_id'])
                        ->update([
                            'stock'      => $r['stock_us_despues'],
                            'updated_at' => $now,
                        ]);

                    DB::table('productos_movimientos')->insert([
                        'producto_id'         => $r['producto_id'],
                        'sucursal_id'         => $usId,
                        'tipo'                => 'correccion',
                        'cantidad'            => $r['devolver_us'],
                        'stock_anterior'      => $r['stock_us_antes'],
                        'stock_nuevo'         => $r['stock_us_despues'],
                        'precio_costo'        => $r['precio_costo'],
                        'precio_venta'        => $r['precio_venta'],
                        'usuario_id'          => $userId,
                        'sucursal_origen_id'  => $uaId,
                        'sucursal_destino_id' => $usId,
                        'comprobante'         => $comprobanteUsFix,
                        'motivo'              => "Restitución doble descuento SYNC-UA-TO-US (stock UA ya incluía ventas desde {$desde})",
                        'observaciones'       => "Devueltas +{$r['devolver_us']} u. a San Martín (US) al regularizar ventas ya incluidas en stock UA.",
                        'created_at'          => $now,
                        'updated_at'          => $now,
                    ]);
                    $aplicadosUs++;
                }
            }
        });

        $this->newLine();
        $this->info("✓ Stock de Antártida (UA) regularizado en {$aplicadosUa} artículo(s) (comprobante {$comprobanteUa}).");
        if ($aplicadosUs > 0) {
            $this->info("✓ Excedente restituido a San Martín (US) en {$aplicadosUs} artículo(s) (comprobante {$comprobanteUsFix}).");
        }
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
            'Codigo', 'Descripcion', 'Stock_UA_Antes', 'Vendido_UA', 'Devuelto_NC_UA',
            'Neto_Vendido_UA', 'Baja_Efectiva_UA', 'Stock_UA_Final',
            'Stock_US_Antes', 'Devolver_US', 'Stock_US_Final',
        ], ';');
        foreach ($ajustes as $r) {
            fputcsv($fp, [
                $r['codigo'],
                $r['descripcion'],
                number_format($r['stock_ua_antes'], 2, ',', ''),
                number_format($r['vendido_ua'], 2, ',', ''),
                number_format($r['devuelto_ua'], 2, ',', ''),
                number_format($r['neto_vendido'], 2, ',', ''),
                number_format($r['descuento_efectivo'], 2, ',', ''),
                number_format($r['stock_ua_despues'], 2, ',', ''),
                number_format($r['stock_us_antes'], 2, ',', ''),
                number_format($r['devolver_us'], 2, ',', ''),
                number_format($r['stock_us_despues'], 2, ',', ''),
            ], ';');
        }
        fclose($fp);
        $this->info("✓ Reporte CSV exportado en: {$path}");
    }
}
