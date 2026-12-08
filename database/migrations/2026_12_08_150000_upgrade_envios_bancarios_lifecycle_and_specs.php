<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('envios_bancarios')) {
            Schema::table('envios_bancarios', function (Blueprint $table) {
                if (!Schema::hasColumn('envios_bancarios', 'fecha_presentacion')) {
                    $table->date('fecha_presentacion')->nullable()->after('fecha_envio');
                }
                if (!Schema::hasColumn('envios_bancarios', 'fecha_vto_1')) {
                    $table->date('fecha_vto_1')->nullable()->after('fecha_presentacion');
                }
                if (!Schema::hasColumn('envios_bancarios', 'fecha_vto_2')) {
                    $table->date('fecha_vto_2')->nullable()->after('fecha_vto_1');
                }
                if (!Schema::hasColumn('envios_bancarios', 'fecha_vto_3')) {
                    $table->date('fecha_vto_3')->nullable()->after('fecha_vto_2');
                }
                if (!Schema::hasColumn('envios_bancarios', 'tope_envio')) {
                    $table->decimal('tope_envio', 14, 2)->nullable()->after('fecha_vto_3');
                }
                if (!Schema::hasColumn('envios_bancarios', 'importe_max_cuota')) {
                    $table->decimal('importe_max_cuota', 12, 2)->nullable()->after('tope_envio');
                }
                if (!Schema::hasColumn('envios_bancarios', 'fecha_confirmacion')) {
                    $table->timestamp('fecha_confirmacion')->nullable()->after('estado');
                }
                if (!Schema::hasColumn('envios_bancarios', 'nombre_archivo')) {
                    $table->string('nombre_archivo', 150)->nullable()->after('fecha_confirmacion');
                }
                if (!Schema::hasColumn('envios_bancarios', 'omitidos_json')) {
                    $table->longText('omitidos_json')->nullable()->after('observaciones');
                }
            });
        }

        if (Schema::hasTable('envios_bancarios_items')) {
            Schema::table('envios_bancarios_items', function (Blueprint $table) {
                if (!Schema::hasColumn('envios_bancarios_items', 'prioridad')) {
                    $table->unsignedTinyInteger('prioridad')->nullable()->after('importe_enviado');
                }
                if (!Schema::hasColumn('envios_bancarios_items', 'regla_aplicada')) {
                    $table->string('regla_aplicada', 150)->nullable()->after('prioridad');
                }
                if (!Schema::hasColumn('envios_bancarios_items', 'mora_condonada')) {
                    $table->decimal('mora_condonada', 12, 2)->default(0)->after('importe_a_favor_generado');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('envios_bancarios_items')) {
            Schema::table('envios_bancarios_items', function (Blueprint $table) {
                foreach (['mora_condonada', 'regla_aplicada', 'prioridad'] as $col) {
                    if (Schema::hasColumn('envios_bancarios_items', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('envios_bancarios')) {
            Schema::table('envios_bancarios', function (Blueprint $table) {
                foreach (['omitidos_json', 'nombre_archivo', 'fecha_confirmacion', 'importe_max_cuota', 'tope_envio', 'fecha_vto_3', 'fecha_vto_2', 'fecha_vto_1', 'fecha_presentacion'] as $col) {
                    if (Schema::hasColumn('envios_bancarios', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
