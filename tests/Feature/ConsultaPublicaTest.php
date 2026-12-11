<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\ClienteNovedad;
use App\Models\Credito;
use App\Models\Cuota;
use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use App\Models\Localidad;
use App\Models\Presentacion;
use App\Models\Provincia;
use App\Models\Sucursal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class ConsultaPublicaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('consulta-publica-dni:' . sha1('127.0.0.1'));
        RateLimiter::clear('consulta-publica-mail-ip:' . sha1('127.0.0.1'));
    }

    private function crearEscenarioCliente(): Cliente
    {
        $prov = Provincia::firstOrCreate(['nombre' => 'Chubut']);
        $loc = Localidad::firstOrCreate(['nombre' => 'Trelew', 'id_provincia' => $prov->id]);
        $suc = Sucursal::firstOrCreate(
            ['codigo_sucursal' => 'TW'],
            ['nombre' => 'Trelew - Centro', 'id_provincia' => $prov->id]
        );

        // Lote activo = 106; lote origen del crédito = 105 => cuota 1 es lote 106 (este mes),
        // cuotas 2..5 son lotes 107..110 (MES 1..MES 4).
        $presOrigen = Presentacion::create([
            'numero'          => 105,
            'id_provincia'    => $prov->id,
            'fecha_inicio'    => now()->subMonth(),
            'fecha_fin'       => now()->subDays(5),
            'interes_credito' => 0.10,
            'interes_mora'    => 0.10,
        ]);
        $presActiva = Presentacion::create([
            'numero'          => 106,
            'id_provincia'    => $prov->id,
            'fecha_inicio'    => now()->subDays(4),
            'fecha_fin'       => null,
            'interes_credito' => 0.10,
            'interes_mora'    => 0.10,
        ]);

        $cliente = Cliente::create([
            'dni'            => '30111222',
            'nombre'         => 'PEREZ MARIA LAURA',
            'email'          => 'maria.perez@ejemplo.com',
            'cbu'            => '0830001031002097490010',
            'nro_cuenta'     => '99887766',
            'direccion'      => 'CALLE SECRETA 1234',
            'id_localidad'   => $loc->id,
            'tel1'           => '2804999888',
            'id_sucursal'    => $suc->id,
            'limite'         => 500000.00,
            'max_cuotas'     => 4,
            'saldo'          => 0,
            'saldo_a_favor'  => 0,
            'suspendido'     => false,
            'tipo_haber'     => 1,
        ]);

        ClienteNovedad::create([
            'id_cliente'     => $cliente->id,
            'usuario_nombre' => 'Admin',
            'mensaje'        => 'COMENTARIO INTERNO CONFIDENCIAL',
        ]);

        // Crédito con cuota atrasada (lote 105) + este mes (106) + MES 1..4 (107..110)
        $presVieja = Presentacion::create([
            'numero'          => 104,
            'id_provincia'    => $prov->id,
            'fecha_inicio'    => now()->subMonths(2),
            'fecha_fin'       => now()->subMonth(),
            'interes_credito' => 0.10,
            'interes_mora'    => 0.10,
        ]);

        $cred = Credito::create([
            'credito'          => '1001',
            'tipo_credito'     => 'C',
            'id_cliente'       => $cliente->id,
            'id_sucursal'      => $suc->id,
            'id_presentacion'  => $presVieja->id,
            'fecha_credito'    => now()->subMonths(2),
            'importe_original' => 60000,
            'cantidad_cuotas'  => 6,
            'valor_cuota_ref'  => 10000,
        ]);

        // Cuota 1 (lote 105 < 106 => atrasada con $500 de interés)
        Cuota::create([
            'id_credito'   => $cred->id,
            'num_cuota'    => 1,
            'valor_base'   => 10000,
            'intereses'    => 500,
            'entrego'      => 0,
            'saldo_actual' => 10500,
        ]);
        // Cuota 2 (lote 106 == activo => este mes)
        Cuota::create([
            'id_credito'   => $cred->id,
            'num_cuota'    => 2,
            'valor_base'   => 10000,
            'intereses'    => 0,
            'entrego'      => 0,
            'saldo_actual' => 10000,
        ]);
        // Cuotas 3..6 (lotes 107..110 => MES 1..MES 4)
        for ($i = 3; $i <= 6; $i++) {
            Cuota::create([
                'id_credito'   => $cred->id,
                'num_cuota'    => $i,
                'valor_base'   => 10000,
                'intereses'    => 0,
                'entrego'      => 0,
                'saldo_actual' => 10000,
            ]);
        }

        // Último informe del banco (confirmado)
        $envio = EnvioBancario::create([
            'banco'            => 'BCH',
            'id_provincia'     => $prov->id,
            'id_presentacion'  => $presActiva->id,
            'periodo'          => '2026-12',
            'fecha_envio'      => '2026-12-01',
            'fecha_devolucion' => '2026-12-09',
            'estado'           => 'conciliado',
        ]);
        EnvioBancarioItem::create([
            'id_envio'        => $envio->id,
            'id_cliente'      => $cliente->id,
            'id_credito'      => $cred->id,
            'cbu'             => $cliente->cbu,
            'importe_enviado' => 10000,
            'importe_cobrado' => 0,
            'resultado'       => 'rechazado',
            'codigo_motivo'   => 'R10',
            'fecha_resultado' => '2026-12-09',
        ]);

        return $cliente;
    }

    public function test_pagina_publica_responde_200_sin_login_y_con_cabeceras_de_seguridad(): void
    {
        $res = $this->get('/consulta');
        $res->assertOk();
        $res->assertHeader('X-Frame-Options', 'DENY');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('noindex', (string) $res->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString("default-src 'none'", (string) $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
    }

    public function test_rechaza_inyeccion_sql_xss_comodines_y_honeypot(): void
    {
        $this->crearEscenarioCliente();

        $this->post('/consulta', ['dni' => "' OR '1'='1"])
            ->assertStatus(422)
            ->assertDontSee('PEREZ MARIA LAURA');

        $this->post('/consulta', ['dni' => '<script>alert(1)</script>'])
            ->assertStatus(422)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->post('/consulta', ['dni' => '%%%%%%'])
            ->assertStatus(422);

        $this->post('/consulta', ['dni' => '30111222', 'website' => 'https://bot.spam'])
            ->assertOk()
            ->assertDontSee('PEREZ MARIA LAURA');
    }

    public function test_muestra_resumen_completo_4_meses_informe_banco_y_oculta_datos_sensibles(): void
    {
        $cliente = $this->crearEscenarioCliente();

        $res = $this->post('/consulta', ['dni' => '30.111.222']);
        $res->assertOk();
        $res->assertSee('PEREZ MARIA LAURA');
        $res->assertSee('60.500,00');  // TOTAL DEUDA (10500 + 5*10000)
        $res->assertSee('10.500,00');  // ATRASADO
        $res->assertSee('500,00');     // INTERESES
        $res->assertSee('20.500,00');  // A PAGAR (10500 + 10000)
        $res->assertSee('500.000,00'); // LÍMITE
        $res->assertSee('439.500,00'); // DISPONIBLE
        $res->assertSee('MES 1');
        $res->assertSee('MES 2');
        $res->assertSee('MES 3');
        $res->assertSee('MES 4');
        $res->assertSee('09/12/2026');
        $res->assertSee('R10');
        $res->assertSee('maria.perez@ejemplo.com');

        // Jamás exponer PII sensible ni comentarios internos
        $res->assertDontSee($cliente->cbu);
        $res->assertDontSee($cliente->nro_cuenta);
        $res->assertDontSee($cliente->direccion);
        $res->assertDontSee($cliente->tel1);
        $res->assertDontSee('COMENTARIO INTERNO CONFIDENCIAL');
    }

    public function test_rechaza_envio_mail_con_token_hmac_invalido_o_email_invalido(): void
    {
        $this->crearEscenarioCliente();

        // Firma falsificada
        $this->post('/consulta/enviar-mail', [
            'dni'        => '30111222',
            'email'      => 'otro@ejemplo.com',
            'mail_ts'    => (string) time(),
            'mail_token' => str_repeat('a', 64),
        ])->assertStatus(422);

        // Obtener token legítimo desde POST /consulta
        $res = $this->post('/consulta', ['dni' => '30111222']);
        preg_match('/name="mail_ts" value="(\d+)"/', $res->getContent(), $mTs);
        preg_match('/name="mail_token" value="([a-f0-9]+)"/', $res->getContent(), $mTok);

        $this->post('/consulta/enviar-mail', [
            'dni'        => '30111222',
            'email'      => 'correo-invalido',
            'mail_ts'    => $mTs[1] ?? '',
            'mail_token' => $mTok[1] ?? '',
        ])->assertStatus(422);
    }

    public function test_aplica_rate_limit_contra_fuerza_bruta(): void
    {
        $hit429 = false;
        for ($i = 0; $i < 18; $i++) {
            $res = $this->post('/consulta', ['dni' => '99999999']);
            if ($res->getStatusCode() === 429) {
                $hit429 = true;
                break;
            }
        }
        $this->assertTrue($hit429, 'Debe bloquear con HTTP 429 al superar el límite de consultas por minuto.');
    }
}
