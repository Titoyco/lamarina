<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('envios_bancarios')) {
            Schema::create('envios_bancarios', function (Blueprint $table) {
                $table->id();
                $table->string('banco', 20)->index(); // 'BTF' | 'BCH'
                $table->unsignedBigInteger('id_provincia')->index(); // 2 = TDF (BTF), 1 = Chubut (BCH)
                $table->unsignedBigInteger('id_presentacion')->nullable()->index();
                $table->integer('lote_numero')->nullable()->index();
                $table->string('periodo', 7)->index(); // YYYY-MM
                $table->string('modalidad', 30)->default('agrupado_cliente'); // 'agrupado_cliente' (BTF) | 'por_credito' (BCH)
                $table->date('fecha_envio')->nullable();
                $table->date('fecha_devolucion')->nullable();
                $table->string('estado', 25)->default('generado'); // 'generado' | 'enviado' | 'procesado'
                $table->integer('cantidad_registros')->default(0);
                $table->decimal('importe_enviado', 14, 2)->default(0);
                $table->decimal('importe_cobrado', 14, 2)->default(0);
                $table->decimal('importe_rechazado', 14, 2)->default(0);
                $table->unsignedBigInteger('id_usuario')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('envios_bancarios_items')) {
            Schema::create('envios_bancarios_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_envio')->index();
                $table->unsignedBigInteger('id_cliente')->index();
                $table->unsignedBigInteger('id_credito')->nullable()->index();
                $table->unsignedBigInteger('id_cuota')->nullable()->index();
                $table->json('cuotas_enviadas')->nullable();
                $table->string('nro_cuenta_banco', 60)->nullable();
                $table->string('cbu', 30)->nullable();
                $table->decimal('importe_enviado', 14, 2)->default(0);
                $table->string('resultado', 30)->default('pendiente')->index(); // 'pendiente' | 'cobrado' | 'rechazado' | 'doble_cobro_favor'
                $table->string('codigo_motivo', 50)->nullable()->index();
                $table->string('motivo_descripcion', 255)->nullable();
                $table->decimal('importe_cobrado', 14, 2)->default(0);
                $table->decimal('importe_a_favor_generado', 14, 2)->default(0);
                $table->date('fecha_resultado')->nullable();
                $table->string('referencia_externa', 80)->nullable()->index();
                $table->timestamps();

                $table->foreign('id_envio')
                    ->references('id')
                    ->on('envios_bancarios')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('envios_bancarios_items');
        Schema::dropIfExists('envios_bancarios');
    }
};
