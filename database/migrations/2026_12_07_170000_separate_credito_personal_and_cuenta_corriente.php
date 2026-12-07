<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Separar explícitamente el nombre del medio "Crédito Personal" (quitar "/ Cta Cte")
        DB::table('medios_pago')
            ->where('codigo', 'credito_personal')
            ->update([
                'nombre'     => 'Crédito Personal',
                'tipo_base'  => 'credito',
                'updated_at' => now(),
            ]);

        // 2. Asegurar que "Cuenta Corriente" exista como concepto separado (cuenta abierta pendiente de pago)
        $existsCtaCte = DB::table('medios_pago')->where('codigo', 'cuenta_corriente')->exists();
        if ($existsCtaCte) {
            DB::table('medios_pago')
                ->where('codigo', 'cuenta_corriente')
                ->update([
                    'nombre'     => 'Cuenta Corriente',
                    'tipo_base'  => 'ctacte',
                    'icono'      => '📒',
                    'color'      => 'violet',
                    'activo'     => true,
                    'updated_at' => now(),
                ]);
        } else {
            DB::table('medios_pago')->insert([
                'codigo'               => 'cuenta_corriente',
                'nombre'               => 'Cuenta Corriente',
                'tipo_base'            => 'ctacte',
                'icono'                => '📒',
                'color'                => 'violet',
                'descuento_porcentaje' => 0,
                'recargo_porcentaje'   => 0,
                'orden'                => 9,
                'activo'               => true,
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('medios_pago')
            ->where('codigo', 'credito_personal')
            ->update([
                'nombre'     => 'Crédito Personal / Cta Cte',
                'updated_at' => now(),
            ]);
    }
};
