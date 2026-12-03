<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('medios_pago')) {
            return;
        }

        $existe = DB::table('medios_pago')->where('codigo', 'saldo_a_favor')->exists();
        if (!$existe) {
            DB::table('medios_pago')->insert([
                'codigo'               => 'saldo_a_favor',
                'nombre'               => 'Saldo a Favor',
                'tipo_base'            => 'saldo_favor',
                'recargo_porcentaje'   => 0.00,
                'descuento_porcentaje' => 0.00,
                'requiere_referencia'  => false,
                'permite_vuelto'       => false,
                'icono'                => '💰',
                'color'                => 'emerald',
                'orden'                => 8,
                'activo'               => true,
                'created_at'           => now(),
                'updated_at'           => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('medios_pago')) {
            DB::table('medios_pago')->where('codigo', 'saldo_a_favor')->delete();
        }
    }
};
