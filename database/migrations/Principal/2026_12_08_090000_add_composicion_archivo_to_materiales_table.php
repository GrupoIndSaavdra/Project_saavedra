<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega columnas opcionales (NULL) para el archivo de composición química (PDF o imagen).
     * Protegida con Schema::hasColumn() para coexistir sin conflicto si ya se aplicó vía SQL.
     */
    public function up(): void
    {
        if (! Schema::hasTable('materiales')) {
            return;
        }

        Schema::table('materiales', function (Blueprint $table) {
            if (! Schema::hasColumn('materiales', 'composicion_archivo')) {
                $table->string('composicion_archivo', 255)->nullable()->after('compra');
            }
            if (! Schema::hasColumn('materiales', 'composicion_nombre')) {
                $table->string('composicion_nombre', 255)->nullable()->after('composicion_archivo');
            }
            if (! Schema::hasColumn('materiales', 'composicion_mime')) {
                $table->string('composicion_mime', 100)->nullable()->after('composicion_nombre');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('materiales')) {
            return;
        }

        Schema::table('materiales', function (Blueprint $table) {
            $cols = [];
            foreach (['composicion_archivo', 'composicion_nombre', 'composicion_mime'] as $col) {
                if (Schema::hasColumn('materiales', $col)) {
                    $cols[] = $col;
                }
            }
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
