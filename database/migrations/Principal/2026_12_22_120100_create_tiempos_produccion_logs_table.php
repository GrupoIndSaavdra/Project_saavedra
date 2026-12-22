<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('tiempos_produccion_logs')) {
            Schema::create('tiempos_produccion_logs', function (Blueprint $table) {
                $table->id();
                $table->string('scope', 30)->default('ot_clase'); // 'ot_clase' | 'plantilla_maestra'
                $table->string('id_ot', 50)->nullable();
                $table->unsignedBigInteger('id_clase')->nullable();
                $table->string('clase_nombre', 120)->nullable();
                $table->string('tamanio', 60)->nullable();
                $table->string('modified_by_matricula', 50);
                $table->string('modified_by_name', 150);
                $table->string('reason_category', 50);
                $table->text('reason_detail')->nullable();
                $table->json('changes_json');
                $table->boolean('fechas_recalculadas')->default(false);
                $table->timestamps();

                $table->index(['scope', 'created_at'], 'tplogs_scope_created_idx');
                $table->index(['id_ot', 'id_clase'], 'tplogs_ot_clase_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tiempos_produccion_logs');
    }
};
