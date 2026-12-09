<?php

namespace App\Services;

use App\Models\Producto;
use App\Models\ProductoMovimiento;
use App\Models\ProductoStock;
use App\Models\Sucursal;
use App\Models\Venta;

class StockFallbackService
{
    private const SETTINGS_FILE = 'stock_fallback_settings.json';

    private static ?Sucursal $cacheSanMartin = null;
    private static bool $sanMartinLoaded = false;

    public static function settingsPath(): string
    {
        return storage_path('app/' . self::SETTINGS_FILE);
    }

    /**
     * Regla provisoria: si Antártida (UA) vende sin stock suficiente,
     * descuenta el faltante automáticamente desde San Martín (US).
     * Activa por defecto hasta que el administrador la desactive desde /sistema.
     */
    public static function isEnabled(): bool
    {
        $path = self::settingsPath();
        if (!is_file($path)) {
            return true;
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return true;
        }
        return (bool) ($data['antartida_descuenta_san_martin'] ?? true);
    }

    public static function getConfig(): array
    {
        $path = self::settingsPath();
        if (!is_file($path)) {
            return [
                'enabled'    => true,
                'updated_at' => null,
                'updated_by' => 'Configuración provisoria activa por defecto',
            ];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            return [
                'enabled'    => true,
                'updated_at' => null,
                'updated_by' => null,
            ];
        }
        return [
            'enabled'    => (bool) ($data['antartida_descuenta_san_martin'] ?? true),
            'updated_at' => $data['updated_at'] ?? null,
            'updated_by' => $data['updated_by'] ?? null,
        ];
    }

    public static function setEnabled(bool $enabled, ?string $updatedBy = null): array
    {
        $payload = [
            'antartida_descuenta_san_martin' => $enabled,
            'updated_at'                     => now()->format('d/m/Y H:i'),
            'updated_by'                     => $updatedBy,
        ];
        file_put_contents(
            self::settingsPath(),
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
        return self::getConfig();
    }

    /**
     * Devuelve la sucursal de respaldo (San Martín = US) únicamente cuando
     * la regla provisoria está activa y la sucursal operante es Antártida (UA).
     */
    public static function getSucursalRespaldoPara(?Sucursal $sucursal): ?Sucursal
    {
        if (!self::isEnabled() || !$sucursal) {
            return null;
        }
        if (strtoupper(trim((string) $sucursal->codigo_sucursal)) !== 'UA') {
            return null;
        }

        if (!self::$sanMartinLoaded) {
            self::$cacheSanMartin = Sucursal::where('codigo_sucursal', 'US')->first();
            self::$sanMartinLoaded = true;
        }

        if (!self::$cacheSanMartin || self::$cacheSanMartin->id === $sucursal->id) {
            return null;
        }

        return self::$cacheSanMartin;
    }

    /**
     * Devuelve un mapa [producto_id => stock] de la sucursal de respaldo (US) para una lista de productos.
     */
    public static function obtenerStockRespaldoMapa(?Sucursal $sucursal, array $productoIds): array
    {
        $respaldo = self::getSucursalRespaldoPara($sucursal);
        if (!$respaldo || empty($productoIds)) {
            return [];
        }

        return ProductoStock::where('sucursal_id', $respaldo->id)
            ->whereIn('producto_id', $productoIds)
            ->pluck('stock', 'producto_id')
            ->map(fn ($v) => max(0.0, (float) $v))
            ->toArray();
    }

    /**
     * Si la sucursal activa (Antártida) no tiene stock suficiente para $cantidadSolicitada,
     * descuenta el faltante disponible de San Martín (US) mediante un traslado automático auditado
     * vinculado a la venta, dejando listo el stock en Antártida para el descuento normal de la venta.
     *
     * Debe llamarse dentro de DB::transaction().
     * Retorna la cantidad efectivamente tomada de San Martín.
     */
    public static function cubrirFaltanteDesdeRespaldo(
        Producto $producto,
        Sucursal $sucursalVenta,
        ProductoStock $stockVentaRow,
        float $cantidadSolicitada,
        float $precioUnitario,
        string $comprobante,
        Venta $venta,
        ?int $usuarioId
    ): float {
        $sucursalRespaldo = self::getSucursalRespaldoPara($sucursalVenta);
        if (!$sucursalRespaldo) {
            return 0.0;
        }

        $stockVentaAnt = (float) $stockVentaRow->stock;
        $faltante = round($cantidadSolicitada - max(0.0, $stockVentaAnt), 2);
        if ($faltante <= 0) {
            return 0.0;
        }

        $stockRespaldoRow = ProductoStock::where('producto_id', $producto->id)
            ->where('sucursal_id', $sucursalRespaldo->id)
            ->lockForUpdate()
            ->first();

        if (!$stockRespaldoRow) {
            return 0.0;
        }

        $stockRespaldoAnt = (float) $stockRespaldoRow->stock;
        $aTransferir = round(min($faltante, max(0.0, $stockRespaldoAnt)), 2);
        if ($aTransferir <= 0) {
            return 0.0;
        }

        // 1. Descontar de San Martín (US) con trazabilidad completa hacia la venta
        $stockRespaldoNue = round($stockRespaldoAnt - $aTransferir, 2);
        $stockRespaldoRow->update(['stock' => $stockRespaldoNue]);

        ProductoMovimiento::create([
            'producto_id'     => $producto->id,
            'sucursal_id'     => $sucursalRespaldo->id,
            'tipo'            => 'traslado_salida',
            'cantidad'        => -$aTransferir,
            'stock_anterior'  => $stockRespaldoAnt,
            'stock_nuevo'     => $stockRespaldoNue,
            'precio_costo'    => $producto->precio_costo ?? 0,
            'precio_venta'    => $precioUnitario,
            'usuario_id'      => $usuarioId,
            'comprobante'     => $comprobante,
            'motivo'          => "Descuento provisorio por venta sin stock en {$sucursalVenta->nombre} ({$comprobante})",
            'observaciones'   => "Regla provisoria Antártida -> San Martín (stock aún no cargado en {$sucursalVenta->nombre}).",
            'referencia_type' => Venta::class,
            'referencia_id'   => $venta->id,
        ]);

        // 2. Ingresar en Antártida (UA) el equivalente exacto que se va a consumir inmediatamente en la venta
        $stockVentaTrasIngreso = round($stockVentaAnt + $aTransferir, 2);
        $stockVentaRow->update(['stock' => $stockVentaTrasIngreso]);

        ProductoMovimiento::create([
            'producto_id'     => $producto->id,
            'sucursal_id'     => $sucursalVenta->id,
            'tipo'            => 'traslado_entrada',
            'cantidad'        => $aTransferir,
            'stock_anterior'  => $stockVentaAnt,
            'stock_nuevo'     => $stockVentaTrasIngreso,
            'precio_costo'    => $producto->precio_costo ?? 0,
            'precio_venta'    => $precioUnitario,
            'usuario_id'      => $usuarioId,
            'comprobante'     => $comprobante,
            'motivo'          => "Respaldo automático desde {$sucursalRespaldo->nombre} por venta ({$comprobante})",
            'observaciones'   => "Cubierto automáticamente desde {$sucursalRespaldo->nombre} para completar venta {$comprobante}.",
            'referencia_type' => Venta::class,
            'referencia_id'   => $venta->id,
        ]);

        return $aTransferir;
    }

    /**
     * Al anular una factura que tomó stock provisorio desde San Martín,
     * restituye esa porción directamente a San Martín para no generar stock fantasma en Antártida.
     * Retorna la cantidad restituida a la sucursal de respaldo.
     */
    public static function revertirRespaldoEnAnulacion(
        Venta $venta,
        Producto $producto,
        float $cantidadVenta,
        float $precioUnitario,
        string $motivoAnulacion,
        ?int $usuarioId
    ): float {
        $movsRespaldo = ProductoMovimiento::where('referencia_type', Venta::class)
            ->where('referencia_id', $venta->id)
            ->where('producto_id', $producto->id)
            ->where('tipo', 'traslado_salida')
            ->where('sucursal_id', '!=', $venta->id_sucursal)
            ->get();

        if ($movsRespaldo->isEmpty()) {
            return 0.0;
        }

        $restituidoTotal = 0.0;
        $restantePorDevolver = $cantidadVenta;

        foreach ($movsRespaldo as $mov) {
            if ($restantePorDevolver <= 0) {
                break;
            }
            $cantMov = round(min($restantePorDevolver, abs((float) $mov->cantidad)), 2);
            if ($cantMov <= 0) {
                continue;
            }

            $stockRow = ProductoStock::firstOrCreate(
                ['producto_id' => $producto->id, 'sucursal_id' => $mov->sucursal_id],
                ['stock' => 0, 'precio_venta' => $producto->precio_venta]
            );
            $ant = (float) $stockRow->stock;
            $nue = round($ant + $cantMov, 2);
            $stockRow->update(['stock' => $nue]);

            ProductoMovimiento::create([
                'producto_id'     => $producto->id,
                'sucursal_id'     => $mov->sucursal_id,
                'tipo'            => 'ajuste_alta',
                'cantidad'        => $cantMov,
                'stock_anterior'  => $ant,
                'stock_nuevo'     => $nue,
                'precio_costo'    => $producto->precio_costo ?? 0,
                'precio_venta'    => $precioUnitario,
                'usuario_id'      => $usuarioId,
                'comprobante'     => $venta->comprobante,
                'motivo'          => "Anulación de Factura {$venta->comprobante} (restitución respaldo provisorio): {$motivoAnulacion}",
                'referencia_type' => Venta::class,
                'referencia_id'   => $venta->id,
            ]);

            $restituidoTotal = round($restituidoTotal + $cantMov, 2);
            $restantePorDevolver = round($restantePorDevolver - $cantMov, 2);
        }

        return $restituidoTotal;
    }
}
