<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('catalogo_tiempos_estandar')) {
            Schema::create('catalogo_tiempos_estandar', function (Blueprint $table) {
                $table->id();
                $table->string('tipo_base', 60);
                $table->unsignedBigInteger('catalogo_clase_id')->nullable()->index();
                $table->string('tamanio', 20)->default('Chico');
                $table->string('proceso_clave', 80);
                $table->unsignedInteger('tiempo_minutos');
                $table->boolean('activo')->default(true);
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['tipo_base', 'tamanio', 'proceso_clave'], 'cat_tiempos_unique_combo');
                $table->index(['tipo_base', 'tamanio'], 'cat_tiempos_tipo_tamanio_idx');
            });
        }

        // Índice compuesto defensivo en tiempos_produccion para consultas O(1) por clase y proceso
        if (Schema::hasTable('tiempos_produccion') && Schema::hasColumn('tiempos_produccion', 'id_clase')) {
            try {
                $dbName = DB::getDatabaseName();
                $exists = DB::table('information_schema.statistics')
                    ->where('table_schema', $dbName)
                    ->where('table_name', 'tiempos_produccion')
                    ->where('index_name', 'tiempos_prod_clase_proceso_idx')
                    ->exists();

                if (! $exists) {
                    Schema::table('tiempos_produccion', function (Blueprint $table) {
                        $table->index(['id_clase', 'proceso'], 'tiempos_prod_clase_proceso_idx');
                    });
                }
            } catch (\Throwable $e) {
                // Ignorar si el motor no soporta information_schema o el índice ya existe
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('tiempos_produccion')) {
            try {
                Schema::table('tiempos_produccion', function (Blueprint $table) {
                    $table->dropIndex('tiempos_prod_clase_proceso_idx');
                });
            } catch (\Throwable $e) {
                // Ignorar si no existe el índice
            }
        }

        Schema::dropIfExists('catalogo_tiempos_estandar');
    }
};
