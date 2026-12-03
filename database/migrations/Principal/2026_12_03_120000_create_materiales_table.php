<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea la tabla catálogo independiente `materiales` (F-ING-TDM).
     * Protegida con Schema::hasTable() para coexistir sin conflicto si ya se creó por SQL.
     */
    public function up(): void
    {
        if (! Schema::hasTable('materiales')) {
            Schema::create('materiales', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 80)->unique('materiales_nombre_unique');
                $table->string('descripcion', 255)->nullable();
                $table->string('uso', 100)->nullable();
                $table->string('compra', 50)->nullable();
                $table->boolean('activo')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index('activo', 'materiales_activo_idx');
                $table->index('deleted_at', 'materiales_deleted_at_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materiales');
    }
};
