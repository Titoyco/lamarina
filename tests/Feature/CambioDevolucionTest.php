<?php

namespace Tests\Feature;

use App\Models\CajaMovimiento;
use App\Models\CajaSesion;
use App\Models\Producto;
use App\Models\ProductoMovimiento;
use App\Models\ProductoStock;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use Database\Seeders\UsuariosSucursalesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CambioDevolucionTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Sucursal $sucursal;
    protected CajaSesion $caja;
    protected Producto $productoDevuelto;
    protected Producto $productoSinStock;
    protected Producto $productoConStock;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UsuariosSucursalesSeeder::class);

        $this->user = User::where('is_admin', true)->first() ?? User::factory()->create(['is_admin' => true]);

        $this->sucursal = Sucursal::first() ?: Sucursal::create([
            'nombre' => 'Trelew - Centro',
            'direccion' => 'Rivadavia 249',
            'id_provincia' => 1,
        ]);

        $this->caja = CajaSesion::create([
            'id_sucursal' => $this->sucursal->id,
            'id_usuario_apertura' => $this->user->id,
            'fecha_apertura' => now(),
            'monto_inicial_efectivo' => 10000,
            'estado' => 'abierta',
        ]);

        $this->productoDevuelto = Producto::create([
            'codigo' => 'CAM-DEV-' . uniqid(),
            'codigo_barra' => '7791000000001',
            'descripcion' => 'Remera Blanca Talle M',
            'precio_costo' => 8000,
            'precio_venta' => 15000,
            'controla_stock' => true,
            'activo' => true,
        ]);

        $this->productoConStock = Producto::create([
            'codigo' => 'CAM-STK-' . uniqid(),
            'codigo_barra' => '7791000000002',
            'descripcion' => 'Campera Negra Talle L',
            'precio_costo' => 14000,
            'precio_venta' => 25000,
            'controla_stock' => true,
            'activo' => true,
        ]);

        $this->productoSinStock = Producto::create([
            'codigo' => 'CAM-ZERO-' . uniqid(),
            'codigo_barra' => '7791000000003',
            'descripcion' => 'Jean Azul Talle 40 (Sin Stock)',
            'precio_costo' => 12000,
            'precio_venta' => 22000,
            'controla_stock' => true,
            'activo' => true,
        ]);

        ProductoStock::updateOrCreate(
            ['producto_id' => $this->productoDevuelto->id, 'sucursal_id' => $this->sucursal->id],
            ['stock' => 2, 'precio_venta' => 15000]
        );
        ProductoStock::updateOrCreate(
            ['producto_id' => $this->productoConStock->id, 'sucursal_id' => $this->sucursal->id],
            ['stock' => 3, 'precio_venta' => 25000]
        );
        ProductoStock::updateOrCreate(
            ['producto_id' => $this->productoSinStock->id, 'sucursal_id' => $this->sucursal->id],
            ['stock' => 0, 'precio_venta' => 22000]
        );
    }

    public function test_cambio_directo_sin_cliente_factura_diferencia_como_consumidor_final(): void
    {
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'cliente_nombre' => 'CONSUMIDOR FINAL',
            'cliente_documento' => null,
            'tipo_factura' => 'FACTURA_B',
            'medio_pago' => 'efectivo',
            'observaciones' => 'Cambio de prenda sin cliente',
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'codigo_producto' => $this->productoDevuelto->codigo,
                    'descripcion' => $this->productoDevuelto->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoConStock->id,
                    'codigo_producto' => $this->productoConStock->codigo,
                    'descripcion' => $this->productoConStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 25000,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'es_cambio_directo' => true,
            'tipo_comprobante' => 'FACTURA_B',
            'diferencia' => 10000,
            'total' => 10000,
        ]);

        $venta = Venta::with('items')->findOrFail($response->json('venta_id'));
        $this->assertNull($venta->id_cliente);
        $this->assertTrue($venta->es_consumidor_final);
        $this->assertEquals('CONSUMIDOR FINAL', $venta->cliente_nombre);
        $this->assertEquals('FACTURA_B', $venta->tipo_comprobante);
        $this->assertEquals('efectivo', $venta->medio_pago);
        $this->assertEquals(25000.0, (float) $venta->subtotal);
        $this->assertEquals(15000.0, (float) $venta->descuento);
        $this->assertEquals(10000.0, (float) $venta->total);
        $this->assertCount(1, $venta->items);
        $this->assertEquals($this->productoConStock->descripcion, $venta->items->first()->descripcion);

        // También debe haberse registrado la Nota de Crédito vinculada con lo devuelto (interna, total = $0 para no duplicar facturación)
        $ncId = $response->json('nc_id');
        $this->assertNotNull($ncId);
        $this->assertNotEquals($venta->id, $ncId);
        $nc = Venta::with('items')->findOrFail($ncId);
        $this->assertEquals('NOTA_CREDITO_B', $nc->tipo_comprobante);
        $this->assertNull($nc->tipo_emision);
        $this->assertEquals(15000.0, (float) $nc->subtotal);
        $this->assertEquals(15000.0, (float) $nc->descuento);
        $this->assertEquals(0.0, (float) $nc->total);
        $this->assertCount(1, $nc->items);
        $this->assertEquals($this->productoDevuelto->descripcion, $nc->items->first()->descripcion);
        $this->assertEquals($venta->id, $nc->datos_fiscales['cambio_venta_vinculada_id']);
        $this->assertEquals($nc->id, $venta->datos_fiscales['cambio_nc_vinculada_id']);

        // Stock: devuelto pasa de 2 -> 3, llevado pasa de 3 -> 2
        $this->assertEquals(3.0, (float) ProductoStock::where('producto_id', $this->productoDevuelto->id)->where('sucursal_id', $this->sucursal->id)->value('stock'));
        $this->assertEquals(2.0, (float) ProductoStock::where('producto_id', $this->productoConStock->id)->where('sucursal_id', $this->sucursal->id)->value('stock'));

        // La diferencia en efectivo impacta en los totales de Caja sin duplicar
        $totalesCaja = $this->caja->fresh()->calcularTotales();
        $this->assertEquals(10000.0, (float) $totalesCaja['efectivo']['total']);
    }

    public function test_cambio_directo_con_producto_sin_stock_via_recuento_rapido_deja_stock_en_cero(): void
    {
        // 1. Sin recuento previo, el cambio debe rechazar devolviendo metadata producto_sin_stock para abrir modalRecuento
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'cliente_nombre' => 'CONSUMIDOR FINAL',
            'tipo_factura' => 'FACTURA_B',
            'medio_pago' => 'tarjeta_debito',
            'numero_cupon' => 'CUP-9988',
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'codigo_producto' => $this->productoDevuelto->codigo,
                    'descripcion' => $this->productoDevuelto->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoSinStock->id,
                    'codigo_producto' => $this->productoSinStock->codigo,
                    'descripcion' => $this->productoSinStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 22000,
                ],
            ],
        ];

        $respFalla = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);
        $respFalla->assertStatus(422);
        $respFalla->assertJsonPath('producto_sin_stock.id', $this->productoSinStock->id);
        $respFalla->assertJsonPath('producto_sin_stock.faltante', 1);

        // 2. El operador registra el recuento físico (+1) igual que al vender
        $respRecuento = $this->actingAs($this->user)
            ->postJson(route('ventas.ajuste-recuento-rapido'), [
                'id_producto' => $this->productoSinStock->id,
                'id_sucursal' => $this->sucursal->id,
                'cantidad' => 1,
                'motivo' => 'Recuento físico previo a cambio de mercadería en mostrador',
            ]);
        $respRecuento->assertStatus(200);
        $respRecuento->assertJson(['success' => true, 'nuevo_stock' => 1]);

        // 3. Ahora confirma el cambio como Consumidor Final pagando diferencia ($7.000) con tarjeta débito
        $respOk = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);
        $respOk->assertStatus(200);
        $respOk->assertJson([
            'success' => true,
            'diferencia' => 7000,
            'total' => 7000,
        ]);

        // Stock final del producto llevado: 0 + 1 (recuento) - 1 (cambio) = 0 (nunca negativo)
        $stockFinal = ProductoStock::where('producto_id', $this->productoSinStock->id)
            ->where('sucursal_id', $this->sucursal->id)
            ->value('stock');
        $this->assertEquals(0.0, (float) $stockFinal);

        // Deben existir ambos movimientos: correccion (+1) y venta (-1)
        $this->assertDatabaseHas('productos_movimientos', [
            'producto_id' => $this->productoSinStock->id,
            'sucursal_id' => $this->sucursal->id,
            'tipo' => 'correccion',
            'cantidad' => 1,
        ]);
        $this->assertDatabaseHas('productos_movimientos', [
            'producto_id' => $this->productoSinStock->id,
            'sucursal_id' => $this->sucursal->id,
            'tipo' => 'venta',
            'cantidad' => -1,
        ]);
    }

    public function test_cambio_directo_con_reajuste_stock_faltante_en_el_momento(): void
    {
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'tipo_factura' => 'FACTURA_B',
            'medio_pago' => 'efectivo',
            'reajustar_stock_faltante' => true,
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'codigo_producto' => $this->productoDevuelto->codigo,
                    'descripcion' => $this->productoDevuelto->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoSinStock->id,
                    'codigo_producto' => $this->productoSinStock->codigo,
                    'descripcion' => $this->productoSinStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 22000,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'diferencia' => 7000,
            'total' => 7000,
        ]);

        // Stock final queda en 0, con auditoría completa (correccion +1 y venta -1)
        $stockFinal = ProductoStock::where('producto_id', $this->productoSinStock->id)
            ->where('sucursal_id', $this->sucursal->id)
            ->value('stock');
        $this->assertEquals(0.0, (float) $stockFinal);

        $movs = ProductoMovimiento::where('producto_id', $this->productoSinStock->id)
            ->where('sucursal_id', $this->sucursal->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $movs);
        $this->assertEquals('correccion', $movs[0]->tipo);
        $this->assertEquals(1.0, (float) $movs[0]->cantidad);
        $this->assertEquals('venta', $movs[1]->tipo);
        $this->assertEquals(-1.0, (float) $movs[1]->cantidad);
    }

    public function test_cambio_directo_sin_cliente_con_diferencia_a_favor_emite_nc_y_registra_nueva_venta_con_los_productos_llevados(): void
    {
        // Caso real: devuelve prenda más cara ($25.000) y se venden 2 unidades de botines ($10.000 c/u = $20.000) → sobra $5.000 a favor
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoConStock->id,
                    'codigo_producto' => $this->productoConStock->codigo,
                    'descripcion' => $this->productoConStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 25000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'codigo_producto' => $this->productoDevuelto->codigo,
                    'descripcion' => 'Botín Futsal Talle 38',
                    'cantidad' => 2,
                    'precio_unitario' => 10000,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'tipo_comprobante' => 'NOTA_CREDITO_B',
            'es_nota_credito' => true,
            'diferencia' => -5000,
            'total' => 5000,
        ]);

        // 1. Nota de Crédito registrada con lo devuelto (solo la diferencia $5.000 en total)
        $nc = Venta::with('items')->findOrFail($response->json('nc_id'));
        $this->assertEquals('NOTA_CREDITO_B', $nc->tipo_comprobante);
        $this->assertEquals(25000.0, (float) $nc->subtotal);
        $this->assertEquals(20000.0, (float) $nc->descuento);
        $this->assertEquals(5000.0, (float) $nc->total);
        $this->assertCount(1, $nc->items);
        $this->assertEquals($this->productoConStock->descripcion, $nc->items->first()->descripcion);

        // 2. Nueva Venta registrada con los 2 botines vendidos (sin facturar en ARCA, total = $0, subtotal = $20.000)
        $ventaCambioId = $response->json('venta_cambio_id');
        $this->assertNotNull($ventaCambioId);
        $this->assertNotEquals($nc->id, $ventaCambioId);
        $ventaCambio = Venta::with('items')->findOrFail($ventaCambioId);
        $this->assertEquals('REMITO', $ventaCambio->tipo_comprobante);
        $this->assertNull($ventaCambio->tipo_emision);
        $this->assertStringStartsWith('CAM-', $ventaCambio->comprobante);
        $this->assertEquals(20000.0, (float) $ventaCambio->subtotal);
        $this->assertEquals(20000.0, (float) $ventaCambio->descuento);
        $this->assertEquals(0.0, (float) $ventaCambio->total);
        $this->assertCount(1, $ventaCambio->items);
        $this->assertEquals('Botín Futsal Talle 38', $ventaCambio->items->first()->descripcion);
        $this->assertEquals(2.0, (float) $ventaCambio->items->first()->cantidad);

        // 3. Vinculación cruzada en show y listado de ventas
        $this->assertEquals($ventaCambio->id, $nc->datos_fiscales['cambio_venta_vinculada_id']);
        $this->assertEquals($nc->id, $ventaCambio->datos_fiscales['cambio_nc_vinculada_id']);

        $showNc = $this->actingAs($this->user)->get(route('ventas.show', $nc->id));
        $showNc->assertStatus(200);
        $showNc->assertSee('Ver Nueva Venta');
        $showNc->assertSee($ventaCambio->comprobante);

        $showVenta = $this->actingAs($this->user)->get(route('ventas.show', $ventaCambio->id));
        $showVenta->assertStatus(200);
        $showVenta->assertSee('Ver Nota de Crédito');
        $showVenta->assertSee($nc->comprobante);
        $showVenta->assertSee('Botín Futsal Talle 38');

        $indexResp = $this->actingAs($this->user)->get(route('ventas.index', ['sucursal' => $this->sucursal->id]));
        $indexResp->assertStatus(200);
        $indexResp->assertSee($nc->comprobante);
        $indexResp->assertSee($ventaCambio->comprobante);
        $indexResp->assertSee('🔄 CAMBIO', false);

        $this->assertDatabaseHas((new CajaMovimiento())->getTable(), [
            'id_caja_sesion' => $this->caja->id,
            'tipo' => 'retiro',
            'monto' => 5000,
        ]);
    }

    public function test_solo_devolucion_sin_llevar_nada_crea_solo_nota_credito(): void
    {
        $response = $this->actingAs($this->user)->postJson(route('ventas.cambio-directo'), [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'destino_favor' => 'efectivo',
            'items_devuelve' => [[
                'id_producto' => $this->productoDevuelto->id,
                'codigo_producto' => $this->productoDevuelto->codigo,
                'descripcion' => $this->productoDevuelto->descripcion,
                'cantidad' => 1,
                'precio_unitario' => 15000,
            ]],
            'items_lleva' => [],
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'tipo_comprobante' => 'NOTA_CREDITO_B',
            'total' => 15000,
            'venta_cambio_id' => null,
        ]);
        $nc = Venta::with('items')->findOrFail($response->json('nc_id'));
        $this->assertCount(1, $nc->items);
        $this->assertEquals($this->productoDevuelto->descripcion, $nc->items->first()->descripcion);
    }

    public function test_cambio_directo_sin_cliente_sin_diferencia_genera_comprobante_interno(): void
    {
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'codigo_producto' => $this->productoDevuelto->codigo,
                    'descripcion' => $this->productoDevuelto->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoConStock->id,
                    'codigo_producto' => $this->productoConStock->codigo,
                    'descripcion' => $this->productoConStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'diferencia' => 0,
            'total' => 0,
            'tipo_comprobante_nombre' => 'Comprobante de Cambio',
        ]);
        $this->assertStringStartsWith('CAM-', $response->json('comprobante'));

        // Ambos comprobantes registrados: NC por devuelto + Venta por cambio ($0) sin ARCA
        $nc = Venta::with('items')->findOrFail($response->json('nc_id'));
        $ventaCambio = Venta::with('items')->findOrFail($response->json('venta_cambio_id'));
        $this->assertEquals('NOTA_CREDITO_B', $nc->tipo_comprobante);
        $this->assertNull($nc->tipo_emision);
        $this->assertNull($ventaCambio->tipo_emision);
        $this->assertCount(1, $nc->items);
        $this->assertCount(1, $ventaCambio->items);
        $this->assertEquals($this->productoDevuelto->descripcion, $nc->items->first()->descripcion);
        $this->assertEquals($this->productoConStock->descripcion, $ventaCambio->items->first()->descripcion);
    }

    public function test_imprimir_cambio_directo_consumidor_final_y_show_devolucion_sin_cliente(): void
    {
        $resp = $this->actingAs($this->user)->postJson(route('ventas.cambio-directo'), [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'medio_pago' => 'efectivo',
            'items_devuelve' => [[
                'id_producto' => $this->productoDevuelto->id,
                'codigo_producto' => $this->productoDevuelto->codigo,
                'descripcion' => $this->productoDevuelto->descripcion,
                'cantidad' => 1,
                'precio_unitario' => 15000,
            ]],
            'items_lleva' => [[
                'id_producto' => $this->productoConStock->id,
                'codigo_producto' => $this->productoConStock->codigo,
                'descripcion' => $this->productoConStock->descripcion,
                'cantidad' => 1,
                'precio_unitario' => 25000,
            ]],
        ]);
        $resp->assertStatus(200);
        $ventaId = $resp->json('venta_id');

        $printResp = $this->actingAs($this->user)->get(route('ventas.imprimir', ['venta' => $ventaId, 'formato' => 'a5']));
        $printResp->assertStatus(200);
        $printResp->assertSee('CONSUMIDOR FINAL');
        $printResp->assertSee('Mercadería devuelta (Cambio):');

        $showResp = $this->actingAs($this->user)->get(route('ventas.show', $ventaId));
        $showResp->assertStatus(200);
        $showResp->assertSee("devDestino: 'efectivo'", false);
    }

    public function test_cambio_directo_sin_cliente_rechaza_credito_personal(): void
    {
        $payload = [
            'id_sucursal' => $this->sucursal->id,
            'id_cliente' => null,
            'medio_pago' => 'credito_personal',
            'items_devuelve' => [
                [
                    'id_producto' => $this->productoDevuelto->id,
                    'descripcion' => $this->productoDevuelto->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 15000,
                ],
            ],
            'items_lleva' => [
                [
                    'id_producto' => $this->productoConStock->id,
                    'descripcion' => $this->productoConStock->descripcion,
                    'cantidad' => 1,
                    'precio_unitario' => 25000,
                ],
            ],
        ];

        $response = $this->actingAs($this->user)
            ->postJson(route('ventas.cambio-directo'), $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('cliente registrado', $response->json('error'));
    }

    public function test_pos_muestra_consumidor_final_y_recuento_en_cambio_directo(): void
    {
        $response = $this->actingAs($this->user)->get(route('ventas.create'));
        $response->assertStatus(200);
        $response->assertSee('Factura B — CONSUMIDOR FINAL', false);
        $response->assertSee('mediosPagoCambioDisponibles', false);
        $response->assertSee("abrirModalRecuento(prod, cantFinal, faltante, 'cambio_lleva')", false);
        $response->assertSee('validarItemCambioLleva', false);
    }

    public function test_migracion_recupera_venta_por_cambio_de_nc_00009_00000001_sin_duplicar_stock(): void
    {
        $botin = Producto::create([
            'codigo' => '334000005006',
            'codigo_barra' => '334000005006',
            'descripcion' => 'BOTIN ADULTO 37/45 MICROTAPONES JAGUAR',
            'precio_costo' => 30000,
            'precio_venta' => 65000,
            'controla_stock' => true,
            'activo' => true,
        ]);
        ProductoStock::updateOrCreate(
            ['producto_id' => $botin->id, 'sucursal_id' => $this->sucursal->id],
            ['stock' => 0, 'precio_venta' => 65000]
        );

        // Simular estado exacto en producción de NC-00009-00000001 creada antes del fix
        $nc = Venta::create([
            'id_sucursal' => $this->sucursal->id,
            'id_usuario' => $this->user->id,
            'id_cliente' => null,
            'id_caja_sesion' => $this->caja->id,
            'cliente_nombre' => 'CONSUMIDOR FINAL',
            'punto_venta' => 9,
            'numero_factura' => 1,
            'comprobante' => 'NC-00009-00000001',
            'tipo_comprobante' => 'NOTA_CREDITO_B',
            'fecha' => '2026-12-07 12:15:00',
            'medio_pago' => 'saldo_a_favor',
            'subtotal' => 130500,
            'descuento' => 130000,
            'total' => 500,
            'estado' => 'completada',
            'observaciones' => 'CAMBIO DIRECTO | Devuelve: 3 prendas | Lleva: 2x BOTIN ADULTO 37/45 MICROTAPONES JAGUAR',
            'datos_fiscales' => [
                'es_cambio_directo' => true,
                'total_devuelve' => 130500,
                'total_lleva' => 130000,
                'diferencia' => -500,
                'items_lleva' => [[
                    'id_producto' => $botin->id,
                    'codigo_producto' => '334000005006',
                    'descripcion' => 'BOTIN ADULTO 37/45 MICROTAPONES JAGUAR',
                    'cantidad' => 2,
                    'precio_unitario' => 65000,
                    'subtotal' => 130000,
                ]],
            ],
        ]);

        // Ejecutar migración de recuperación (y verificar idempotencia ejecutándola dos veces)
        $migration = require database_path('migrations/2026_12_07_150000_recover_cambio_directo_ventas.php');
        $migration->up();
        $migration->up();

        $nc->refresh();
        $this->assertEquals('efectivo', $nc->medio_pago);
        $this->assertNotEmpty($nc->datos_fiscales['cambio_venta_vinculada_id']);

        $ventaRec = Venta::with('items')->findOrFail($nc->datos_fiscales['cambio_venta_vinculada_id']);
        $this->assertStringStartsWith('CAM-00009-', $ventaRec->comprobante);
        $this->assertEquals(130000.0, (float) $ventaRec->subtotal);
        $this->assertEquals(130000.0, (float) $ventaRec->descuento);
        $this->assertEquals(0.0, (float) $ventaRec->total);
        $this->assertCount(1, $ventaRec->items);
        $this->assertEquals(2.0, (float) $ventaRec->items->first()->cantidad);
        $this->assertEquals('BOTIN ADULTO 37/45 MICROTAPONES JAGUAR', $ventaRec->items->first()->descripcion);

        // No debe haberse vuelto a descontar stock (sigue en 0)
        $this->assertEquals(0.0, (float) ProductoStock::where('producto_id', $botin->id)->where('sucursal_id', $this->sucursal->id)->value('stock'));

        // Debe haberse registrado el retiro de $500 en efectivo exactamente una vez
        $this->assertEquals(1, CajaMovimiento::where('id_caja_sesion', $this->caja->id)->where('comprobante', 'NC-00009-00000001')->where('tipo', 'retiro')->where('monto', 500)->count());
    }

    public function test_stock_menu_recuento_y_historial_movimientos_de_producto(): void
    {
        // 1. Verificar menú desplegable en listado de stock
        $indexResp = $this->actingAs($this->user)->get(route('productos.index', ['search' => $this->productoSinStock->codigo]));
        $indexResp->assertStatus(200);
        $indexResp->assertSee('Ajustar Stock por Recuento');
        $indexResp->assertSee('Ver Historial de Movimientos');

        // 2. Ajustar stock por recuento (modo fijar: de 0 a 4 unidades)
        $recResp = $this->actingAs($this->user)->postJson(route('productos.recuento', $this->productoSinStock->id), [
            'sucursal_id' => $this->sucursal->id,
            'modo' => 'fijar',
            'cantidad' => 4,
            'motivo' => 'Recuento físico en salón (artículo no estaba cargado)',
        ]);
        $recResp->assertStatus(200);
        $recResp->assertJson([
            'success' => true,
            'stock_anterior' => 0,
            'stock_nuevo' => 4,
            'diferencia' => 4,
        ]);

        // 3. Registrar una venta de 1 unidad para que figure con factura en el historial
        $ventaResp = $this->actingAs($this->user)->postJson(route('ventas.store'), [
            'id_sucursal' => $this->sucursal->id,
            'cliente_nombre' => 'CONSUMIDOR FINAL',
            'medio_pago' => 'efectivo',
            'items' => [[
                'id_producto' => $this->productoSinStock->id,
                'codigo_producto' => $this->productoSinStock->codigo,
                'descripcion' => $this->productoSinStock->descripcion,
                'cantidad' => 1,
                'precio_unitario' => 22000,
            ]],
        ]);
        $ventaResp->assertStatus(200);
        $ventaId = $ventaResp->json('venta_id');
        $comprobanteVenta = $ventaResp->json('comprobante');

        // 4. Consultar historial de movimientos del producto
        $histResp = $this->actingAs($this->user)->getJson(route('productos.historial-movimientos', $this->productoSinStock->id));
        $histResp->assertStatus(200);
        $histResp->assertJson([
            'success' => true,
            'resumen' => [
                'total_vendido' => 1,
                'total_recuentos' => 1,
                'neto_recuentos' => 4,
            ],
        ]);

        $movs = $histResp->json('movimientos');
        $this->assertCount(2, $movs);
        $ventaMov = collect($movs)->firstWhere('categoria', 'venta');
        $recuentoMov = collect($movs)->firstWhere('categoria', 'correccion');

        $this->assertNotNull($ventaMov);
        $this->assertEquals($comprobanteVenta, $ventaMov['comprobante']);
        $this->assertStringContainsString('/ventas/' . $ventaId, $ventaMov['comprobante_url']);
        $this->assertEquals(-1, $ventaMov['cantidad']);
        $this->assertEquals(3, $ventaMov['stock_nuevo']);

        $this->assertNotNull($recuentoMov);
        $this->assertEquals('Recuento / Ajuste', $recuentoMov['label']);
        $this->assertEquals(4, $recuentoMov['cantidad']);
        $this->assertEquals(4, $recuentoMov['stock_nuevo']);
    }
}
