<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        // 1. Agregar medio de pago "Cuenta Corriente (Cta. Cte.)"
        if (Schema::hasTable('medios_pago')) {
            $existe = DB::table('medios_pago')->where('codigo', 'cuenta_corriente')->exists();
            if (!$existe) {
                DB::table('medios_pago')->insert([
                    'codigo'               => 'cuenta_corriente',
                    'nombre'               => 'Cuenta Corriente',
                    'tipo_base'            => 'ctacte',
                    'recargo_porcentaje'   => 0.00,
                    'descuento_porcentaje' => 0.00,
                    'requiere_referencia'  => false,
                    'permite_vuelto'       => false,
                    'icono'                => '📒',
                    'color'                => 'violet',
                    'orden'                => 5,
                    'activo'               => true,
                    'created_at'           => $now,
                    'updated_at'           => $now,
                ]);
            }
        }

        // 2. Eliminar cliente de prueba "IRMA SANCHEZ" (MDB IDPERSONA: 1574) y restaurar "OCHOA ERIKA VANINA" (MDB IDPERSONA: 1288)
        if (Schema::hasTable('clientes') && DB::table('sucursales')->exists() && DB::table('localidades')->exists()) {
            $sucursalSM = (int) (DB::table('sucursales')->where('codigo_sucursal', 'US')->value('id') ?: 1);
            $locUshuaia = (int) (DB::table('localidades')->where('id', 310)->value('id')
                ?: DB::table('localidades')->where('nombre', 'LIKE', '%Ushuaia%')->value('id')
                ?: DB::table('localidades')->value('id')
                ?: 1);

            $ochoaExiste = DB::table('clientes')
                ->where(function ($q) {
                    $q->where('obs', 'LIKE', '%MDB IDPERSONA: 1288%')
                      ->orWhere('nombre', 'LIKE', '%OCHOA ERIKA VANINA%');
                })
                ->first();

            $irmaRows = DB::table('clientes')
                ->where(function ($q) {
                    $q->where('obs', 'LIKE', '%MDB IDPERSONA: 1574%')
                      ->orWhere('nombre', '=', 'IRMA SANCHEZ');
                })
                ->get();

            $datosOchoa = [
                'id_sucursal'   => $sucursalSM,
                'dni'           => '32396023',
                'cuit'          => null,
                'nombre'        => 'OCHOA ERIKA VANINA',
                'direccion'     => 'ARAUCANOS 240',
                'id_localidad'  => $locUshuaia,
                'tel1'          => '',
                'tel2'          => '',
                'email'         => '',
                'limite'        => 4000000.00,
                'saldo'         => -1571150.06,
                'nro_cuenta'    => '',
                'trabajo'       => '',
                'suspendido'    => 0,
                'obs'           => 'MDB IDPERSONA: 1288 | Legajo: 1015',
                'updated_at'    => $now,
            ];

            if (!$ochoaExiste && $irmaRows->isNotEmpty()) {
                // La fila de Irma Sanchez era en realidad la que pisó a Ochoa Erika Vanina por colisión de DNI 32396023:
                // la restauramos directamente con los datos reales de Ochoa Erika Vanina y borramos duplicados si hubiera.
                $primera = $irmaRows->first();
                DB::table('clientes')->where('id', $primera->id)->update($datosOchoa);

                foreach ($irmaRows->slice(1) as $extra) {
                    $tieneMov = DB::table('creditos')->where('id_cliente', $extra->id)->exists()
                        || DB::table('ventas')->where('id_cliente', $extra->id)->exists()
                        || DB::table('recibos')->where('id_cliente', $extra->id)->exists();
                    if (!$tieneMov) {
                        DB::table('clientes')->where('id', $extra->id)->delete();
                    }
                }
            } else {
                // Eliminar Irma Sanchez si no tiene historial
                foreach ($irmaRows as $irma) {
                    $tieneMov = DB::table('creditos')->where('id_cliente', $irma->id)->exists()
                        || DB::table('ventas')->where('id_cliente', $irma->id)->exists()
                        || DB::table('recibos')->where('id_cliente', $irma->id)->exists();
                    if (!$tieneMov) {
                        DB::table('clientes')->where('id', $irma->id)->delete();
                    }
                }

                // Crear Ochoa Erika Vanina si aún no existe
                if (!$ochoaExiste) {
                    $datosOchoa['max_cuotas'] = 4;
                    $datosOchoa['saldo_a_favor'] = 0.00;
                    $datosOchoa['created_at'] = $now;
                    DB::table('clientes')->insert($datosOchoa);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('medios_pago')) {
            DB::table('medios_pago')->where('codigo', 'cuenta_corriente')->delete();
        }
    }
};
