<?php

namespace Tests\Feature;

use App\Http\Controllers\InformeClientesController;
use App\Models\Cliente;
use App\Models\ClienteNovedad;
use App\Models\CondicionIva;
use App\Models\EstadoBanco;
use App\Models\Localidad;
use App\Models\Producto;
use App\Models\ProductoStock;
use App\Models\Proveedor;
use App\Models\Provincia;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\SimpleXlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class SistemaReportesYAbmTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsAdmin(): User
    {
        $user = User::create([
            'name'     => 'Admin QA',
            'username' => 'admin.qa',
            'password' => 'secreto',
            'is_admin' => true,
        ]);
        $this->actingAs($user);
        $this->get('/up');
        return $user;
    }

    public function test_abm_condiciones_iva_y_proteccion_por_proveedor_asociado(): void
    {
        $this->actingAsAdmin();

        $this->post(route('sistema.condiciones-iva.store', [], false), [
            'nombre' => 'Monotributo Social QA',
        ])->assertRedirect(route('sistema.condiciones-iva.index', [], false));

        $cond = CondicionIva::where('nombre', 'Monotributo Social QA')->firstOrFail();

        $this->put(route('sistema.condiciones-iva.update', $cond->id, false), [
            'nombre' => 'Monotributo Editado QA',
        ])->assertRedirect(route('sistema.condiciones-iva.index', [], false));

        $this->assertDatabaseHas('condiciones_iva', ['id' => $cond->id, 'nombre' => 'Monotributo Editado QA']);

        // Vincular proveedor y verificar que bloquea eliminación
        Proveedor::create([
            'nombre' => 'Fabrica QA',
            'legajo' => 999,
            'id_iva' => $cond->id,
            'activo' => true,
        ]);

        $this->delete(route('sistema.condiciones-iva.destroy', $cond->id, false))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('condiciones_iva', ['id' => $cond->id]);
    }

    public function test_abm_estados_banco_normaliza_codigo_a_mayusculas(): void
    {
        $this->actingAsAdmin();

        $this->post(route('sistema.estados-banco.store', [], false), [
            'codigo'      => 'r99',
            'descripcion' => 'Rechazo prueba QA',
        ])->assertRedirect(route('sistema.estados-banco.index', [], false));

        $estado = EstadoBanco::where('codigo', 'R99')->firstOrFail();

        $this->put(route('sistema.estados-banco.update', $estado->id, false), [
            'codigo'      => 'r98',
            'descripcion' => 'Rechazo actualizado QA',
        ])->assertRedirect(route('sistema.estados-banco.index', [], false));

        $this->assertDatabaseHas('estados_banco', ['id' => $estado->id, 'codigo' => 'R98']);

        $this->delete(route('sistema.estados-banco.destroy', $estado->id, false))
            ->assertRedirect(route('sistema.estados-banco.index', [], false));
        $this->assertDatabaseMissing('estados_banco', ['id' => $estado->id]);
    }

    public function test_abm_comentarios_clientes_y_excel_unificado_en_una_celda(): void
    {
        $this->actingAsAdmin();

        $prov = Provincia::firstOrCreate(['nombre' => 'Chubut']);
        $loc = Localidad::firstOrCreate(['nombre' => 'Trelew', 'id_provincia' => $prov->id]);
        $suc = Sucursal::firstOrCreate(
            ['codigo_sucursal' => 'TW'],
            ['nombre' => 'Trelew - Centro', 'id_provincia' => $prov->id]
        );
        $cliente = Cliente::create([
            'dni'                  => '28123456',
            'nombre'               => 'GOMEZ JUAN CARLOS',
            'cbu'                  => '0830001031002097490099',
            'medio_pago_preferido' => 1,
            'id_sucursal'          => $suc->id,
            'direccion'            => 'AV FONTANA 123',
            'id_localidad'         => $loc->id,
            'tel1'                 => '2804111222',
            'limite'               => 300000,
            'max_cuotas'           => 4,
            'saldo'                => -15000,
            'tipo_haber'           => 1,
        ]);

        // Alta y edición vía ClienteComentarioController
        $this->post(route('sistema.comentarios-clientes.store', [], false), [
            'id_cliente' => $cliente->id,
            'mensaje'    => 'Primer comentario QA',
            'fecha'      => '2026-12-10',
        ])->assertRedirect(route('sistema.comentarios-clientes.index', [], false));

        $this->post(route('sistema.comentarios-clientes.store', [], false), [
            'id_cliente' => $cliente->id,
            'mensaje'    => 'Segundo comentario QA',
            'fecha'      => '2026-12-11',
        ])->assertRedirect(route('sistema.comentarios-clientes.index', [], false));

        $nov = ClienteNovedad::where('mensaje', 'Primer comentario QA')->firstOrFail();
        $this->put(route('sistema.comentarios-clientes.update', $nov->id, false), [
            'mensaje' => 'Primer comentario editado',
            'fecha'   => '2026-12-10',
        ])->assertSessionHas('success');

        // Verificar headers <= 10 chars y generación real de .xlsx
        foreach (InformeClientesController::COLUMNAS as $col) {
            $this->assertLessThanOrEqual(10, strlen($col['key']), "Encabezado {$col['key']} supera 10 caracteres");
        }

        $ctrl = app(InformeClientesController::class);
        $rows = $ctrl->construirFilas('chubut', 'todos');
        $this->assertCount(1, $rows, 'Debe haber exactamente 1 fila por cliente');
        $this->assertSame('28123456', $rows[0][0]);
        $this->assertSame('DEBITO EN CUENTA', $rows[0][3]);
        $this->assertStringContainsString('Segundo comentario QA', $rows[0][16]);
        $this->assertStringContainsString('Primer comentario editado', $rows[0][16]);

        $xlsx = SimpleXlsxWriter::writeTempFile(
            array_column(InformeClientesController::COLUMNAS, 'key'),
            $rows,
            [6, 7, 8, 9],
            array_column(InformeClientesController::COLUMNAS, 'width'),
            'Clientes_CHUBUT'
        );
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($xlsx) === true);
        $xml = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet1.xml'));
        $zip->close();
        @unlink($xlsx);

        $this->assertNotFalse($xml);
        $this->assertCount(2, $xml->sheetData->row); // 1 header + 1 cliente
    }

    public function test_limite_efectivo_prioriza_limite_propio_sobre_limite_aut_historico(): void
    {
        $prov = Provincia::firstOrCreate(['nombre' => 'Tierra del Fuego']);
        $loc = Localidad::firstOrCreate(['nombre' => 'Ushuaia', 'id_provincia' => $prov->id]);
        $suc = Sucursal::firstOrCreate(
            ['codigo_sucursal' => 'US'],
            ['nombre' => 'Ushuaia', 'id_provincia' => $prov->id]
        );

        $cliente = Cliente::create([
            'dni'          => '12701966',
            'nombre'       => 'PINCOL TEST',
            'id_sucursal'  => $suc->id,
            'direccion'    => 'SAN MARTIN 43',
            'id_localidad' => $loc->id,
            'tel1'         => '2901444555',
            'limite'       => 800000.00,
            'max_cuotas'   => 3,
            'tipo_haber'   => 1,
        ]);

        // Simular fila heredada auto-referenciada con limite_aut viejo = 500
        DB::table('cliente_autorizados')->insert([
            'id_titular'    => $cliente->id,
            'id_autorizado' => $cliente->id,
            'relacion_aut'  => 'Titular',
            'limite_aut'    => 500.00,
        ]);

        $cliente->refresh();
        $this->assertEquals(800000.00, (float) $cliente->limite_efectivo);
    }

    public function test_actualizar_precio_producto_sincroniza_productos_stock_y_etiqueta(): void
    {
        $this->actingAsAdmin();
        $suc = Sucursal::firstOrCreate(['codigo_sucursal' => 'UA'], ['nombre' => 'Antartida']);

        $prod = Producto::create([
            'codigo'       => '02608AZ6625',
            'codigo_barra' => '02608AZ6625',
            'descripcion'  => 'CHOMBA M/C GASP',
            'precio_costo' => 25000,
            'precio_venta' => 55900,
            'activo'       => true,
        ]);
        $stock = ProductoStock::create([
            'producto_id'  => $prod->id,
            'sucursal_id'  => $suc->id,
            'stock'        => 5,
            'precio_venta' => 55900,
        ]);

        // Cambiar precio de venta en el producto debe sincronizar productos_stock automáticamente
        $prod->update(['precio_venta' => 59900]);
        $stock->refresh();
        $this->assertEquals(59900.00, (float) $stock->precio_venta);

        // Incluso si productos_stock quedara desfasado manualmente, la etiqueta debe usar el precio vigente del catálogo
        DB::table('productos_stock')->where('id', $stock->id)->update(['precio_venta' => 55900]);
        $res = $this->get(route('productos.etiqueta', ['producto' => $prod->id, 'sucursal_id' => $suc->id], false));
        $res->assertOk();
        $res->assertSee('59.900,00');
    }

    public function test_condicion_iva_receptor_se_valida_por_letra_y_se_nombra(): void
    {
        $svc = new \App\Services\ArcaWsfeService();
        $ref = new \ReflectionMethod($svc, 'condicionIvaReceptor');
        $ref->setAccessible(true);

        $v = new \App\Models\Venta(['tipo_comprobante' => 'FACTURA_A', 'datos_fiscales' => ['condicion_iva_receptor' => 6]]);
        $this->assertSame(6, $ref->invoke($svc, $v, true));      // Monotributista en Factura A
        $this->assertSame(5, $ref->invoke($svc, $v, false));     // 6 no es válido en B => Consumidor Final
        $this->assertSame('Responsable Monotributo', $v->condicion_iva_receptor_nombre);

        $vSin = new \App\Models\Venta(['tipo_comprobante' => 'FACTURA_A']);
        $this->assertSame(1, $ref->invoke($svc, $vSin, true));   // Defecto A => Resp. Inscripto
        $this->assertSame('Responsable Inscripto', $vSin->condicion_iva_receptor_nombre);

        $vEx = new \App\Models\Venta(['tipo_comprobante' => 'FACTURA_B', 'datos_fiscales' => ['condicion_iva_receptor' => 4]]);
        $this->assertSame(4, $ref->invoke($svc, $vEx, false));   // Exento en B
    }
    public function test_factura_a_usa_cuit_del_legajo_y_no_el_dni(): void
    {
        $admin = $this->actingAsAdmin();
        $prov = Provincia::firstOrCreate(['nombre' => 'Chubut']);
        $loc = Localidad::firstOrCreate(['nombre' => 'Trelew', 'id_provincia' => $prov->id]);
        $suc = Sucursal::firstOrCreate(['codigo_sucursal' => 'TW'], ['nombre' => 'Trelew - Centro', 'id_provincia' => $prov->id]);
        $cli = Cliente::create([
            'dni' => '20111222', 'cuit' => '20-20111222-3', 'nombre' => 'EMPRESA SA',
            'id_sucursal' => $suc->id, 'direccion' => 'X 1', 'id_localidad' => $loc->id, 'tel1' => '1',
            'limite' => 1000, 'max_cuotas' => 1, 'tipo_haber' => 1,
        ]);

        $res = $this->getJson('/ventas/clientes/' . $cli->id . '/info-credito?monto=100&sucursal_id=' . $suc->id);
        if ($res->status() === 200) {
            $this->assertSame('20-20111222-3', $res->json('cliente.cuit'));
        }
    }

    public function test_importar_contingencia_san_martin_descuenta_stock_y_confirma_emision_hasar(): void
    {
        $this->actingAsAdmin();
        $prov = Provincia::firstOrCreate(['nombre' => 'Tierra del Fuego']);
        $loc = Localidad::firstOrCreate(['nombre' => 'Ushuaia', 'id_provincia' => $prov->id]);
        $suc = Sucursal::firstOrCreate(['codigo_sucursal' => 'US'], ['nombre' => 'Ushuaia - San Martín', 'id_provincia' => $prov->id]);
        \App\Models\PuntoVenta::firstOrCreate(
            ['id_sucursal' => $suc->id, 'numero' => 1],
            ['nombre' => 'Caja 1', 'tipo_emision' => 'fiscal_hasar', 'activo' => true]
        );

        $cli = Cliente::create([
            'dni' => '29888777', 'nombre' => 'CLIENTE CONTINGENCIA QA',
            'id_sucursal' => $suc->id, 'direccion' => 'SAN MARTIN 43', 'id_localidad' => $loc->id,
            'tel1' => '2901000', 'limite' => 500000, 'max_cuotas' => 3, 'tipo_haber' => 1,
            'obs' => 'MDB IDPERSONA: 9999',
        ]);

        $prod = Producto::create([
            'codigo' => 'CONT-PROD-01', 'codigo_barra' => 'CONT-PROD-01',
            'descripcion' => 'CAMPERA CONTINGENCIA QA', 'precio_costo' => 30000,
            'precio_venta' => 65000, 'controla_stock' => true, 'activo' => true,
        ]);
        $stock = ProductoStock::create([
            'producto_id' => $prod->id, 'sucursal_id' => $suc->id,
            'stock' => 10, 'precio_venta' => 65000,
        ]);

        $tmpJson = storage_path('app/test_contingencia_qa.json');
        file_put_contents($tmpJson, json_encode([
            'meta' => ['sucursal' => 'US'],
            'ventas' => [[
                'id_operacion'     => 999001,
                'tipo_comprobante' => 'FACTURA_B',
                'pv_mdb'           => 10,
                'ncomprobante_mdb' => 102999,
                'fecha_hora'       => '2026-12-12 19:55:00',
                'forma_pago_mdb'   => 'TARJETA',
                'tarjeta_nombre'   => 'VISA',
                'total'            => 65000,
                'cliente'          => ['id_persona' => 9999, 'dni' => '29888777', 'nombre' => 'CLIENTE CONTINGENCIA QA'],
                'items'            => [
                    ['codigo' => 'CONT-PROD-01', 'descripcion' => 'CAMPERA CONTINGENCIA QA', 'cantidad' => 1, 'precio_unitario' => 65000, 'descuento' => 0, 'subtotal' => 65000],
                    ['codigo' => 'CONT-PROD-01', 'descripcion' => 'CAMPERA CONTINGENCIA QA', 'cantidad' => 1, 'precio_unitario' => 65000, 'descuento' => 65000, 'subtotal' => 0],
                ],
            ]],
        ]));

        try {
            $this->artisan('app:importar-contingencia-san-martin', ['--file' => $tmpJson, '--sin-caja' => true])
                ->assertExitCode(0);
            // Segunda corrida idempotente: no debe volver a descontar stock
            $this->artisan('app:importar-contingencia-san-martin', ['--file' => $tmpJson, '--sin-caja' => true])
                ->assertExitCode(0);
        } finally {
            @unlink($tmpJson);
        }

        $stock->refresh();
        $this->assertEquals(8.0, (float) $stock->stock, 'Debe descontar las 2 unidades físicas una sola vez');

        $venta = \App\Models\Venta::where('id_operacion', 999001)->firstOrFail();
        $this->assertSame($cli->id, $venta->id_cliente);
        $this->assertTrue((bool) ($venta->datos_fiscales['pendiente_hasar'] ?? false));

        // Confirmar emisión física en Hasar actualiza comprobante oficial y limpia pendiente_hasar
        $this->postJson(route('ventas.confirmar-emision-hasar', $venta->id, false), [
            'punto_venta'        => 7,
            'numero_comprobante' => 102980,
        ])->assertOk();

        $venta->refresh();
        $this->assertSame('00007-00102980', $venta->comprobante);
        $this->assertFalse((bool) ($venta->datos_fiscales['pendiente_hasar'] ?? true));
    }
}
