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
        if (! Schema::hasTable('certificados_fundicion_ot')) {
            Schema::create('certificados_fundicion_ot', function (Blueprint $table) {
                $table->id();
                $table->string('id_ot', 50);
                $table->unsignedBigInteger('id_clase');
                $table->string('filename', 255);
                $table->string('path', 255);
                $table->string('descripcion', 255)->nullable();
                $table->string('uploaded_by', 255)->nullable();
                $table->timestamps();

                $table->index('id_ot', 'cert_fund_ot_idx');
                $table->index('id_clase', 'cert_fund_clase_idx');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('certificados_fundicion_ot');
    }
};
