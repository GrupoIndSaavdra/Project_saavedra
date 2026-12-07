<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('catalogo_clases')) {
            Schema::create('catalogo_clases', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('orden')->unique();
                $table->string('nombre', 120)->unique();
                $table->string('prefijo', 20)->nullable();
                $table->string('tipo_base', 60)->nullable();
                $table->boolean('requiere_soldadura')->default(false);
                $table->boolean('activo')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index('activo');
                $table->index('tipo_base');
            });
        }

        if (! Schema::hasTable('catalogo_procesos')) {
            Schema::create('catalogo_procesos', function (Blueprint $table) {
                $table->id();
                $table->string('clave_columna', 80)->unique();
                $table->string('nombre_display', 120)->unique();
                $table->unsignedInteger('orden_secuencia')->default(100);
                $table->boolean('tiene_cotas')->default(false);
                $table->boolean('tiene_subprocesos')->default(false);
                $table->boolean('es_nativo')->default(true);
                $table->boolean('activo')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->index('orden_secuencia');
                $table->index('activo');
            });
        }

        if (! Schema::hasTable('catalogo_clase_proceso')) {
            Schema::create('catalogo_clase_proceso', function (Blueprint $table) {
                $table->id();
                $table->foreignId('catalogo_clase_id')
                    ->constrained('catalogo_clases')
                    ->onDelete('cascade');
                $table->foreignId('catalogo_proceso_id')
                    ->constrained('catalogo_procesos')
                    ->onDelete('cascade');
                $table->unsignedInteger('orden')->default(0);
                $table->timestamps();

                $table->unique(['catalogo_clase_id', 'catalogo_proceso_id'], 'uq_cat_clase_proceso');
            });
        }

        if (! Schema::hasTable('clase_procesos_custom')) {
            Schema::create('clase_procesos_custom', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_clase');
                $table->foreignId('catalogo_proceso_id')
                    ->constrained('catalogo_procesos')
                    ->onDelete('cascade');
                $table->unsignedInteger('maquinas')->default(1);
                $table->timestamps();

                $table->index('id_clase');
                $table->unique(['id_clase', 'catalogo_proceso_id'], 'uq_clase_proceso_custom');
            });
        }

        if (! Schema::hasTable('proceso_generico')) {
            Schema::create('proceso_generico', function (Blueprint $table) {
                $table->id();
                $table->string('id_proceso', 255)->unique();
                $table->string('id_ot', 100);
                $table->unsignedBigInteger('id_clase')->nullable();
                $table->unsignedBigInteger('catalogo_proceso_id')->nullable();
                $table->timestamps();

                $table->index('id_ot');
                $table->index('id_clase');
                $table->index('catalogo_proceso_id');
            });
        }

        if (! Schema::hasTable('proceso_generico_pza')) {
            Schema::create('proceso_generico_pza', function (Blueprint $table) {
                $table->id();
                $table->string('id_pza', 255)->unique();
                $table->unsignedBigInteger('id_proceso');
                $table->unsignedBigInteger('id_meta')->nullable();
                $table->string('n_juego', 50)->nullable();
                $table->string('n_pieza', 50)->nullable();
                $table->tinyInteger('estado')->default(1);
                $table->string('cumple', 20)->nullable();
                $table->string('error', 100)->default('Ninguno');
                $table->text('observaciones')->nullable();
                $table->timestamps();

                $table->index('id_proceso');
                $table->index('id_meta');
                $table->index('estado');
            });
        }

        if (Schema::hasTable('clases') && ! Schema::hasColumn('clases', 'catalogo_clase_id')) {
            Schema::table('clases', function (Blueprint $table) {
                $table->unsignedBigInteger('catalogo_clase_id')->nullable()->after('nombre');
                $table->index('catalogo_clase_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clases') && Schema::hasColumn('clases', 'catalogo_clase_id')) {
            Schema::table('clases', function (Blueprint $table) {
                $table->dropIndex(['catalogo_clase_id']);
                $table->dropColumn('catalogo_clase_id');
            });
        }

        Schema::dropIfExists('proceso_generico_pza');
        Schema::dropIfExists('proceso_generico');
        Schema::dropIfExists('clase_procesos_custom');
        Schema::dropIfExists('catalogo_clase_proceso');
        Schema::dropIfExists('catalogo_procesos');
        Schema::dropIfExists('catalogo_clases');
    }
};
