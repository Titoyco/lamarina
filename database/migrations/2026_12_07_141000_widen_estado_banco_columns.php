<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        if (Schema::hasTable('clientes') && Schema::hasColumn('clientes', 'estado_banco')) {
            DB::statement('ALTER TABLE `clientes` MODIFY `estado_banco` VARCHAR(30) NULL');
        }
        if (Schema::hasTable('cuotas') && Schema::hasColumn('cuotas', 'estado_bancario')) {
            DB::statement('ALTER TABLE `cuotas` MODIFY `estado_bancario` VARCHAR(30) NULL');
        }
    }

    public function down(): void
    {
        // No reducir para evitar pérdida de códigos BTF más largos
    }
};
