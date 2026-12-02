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
        Schema::table('r_dimensionales', function (Blueprint $table) {
            if (! Schema::hasColumn('r_dimensionales', 'parametros_config')) {
                $table->json('parametros_config')->nullable()->after('tolerancias');
            }
        });

        Schema::table('r_dimensional_medidas', function (Blueprint $table) {
            if (! Schema::hasColumn('r_dimensional_medidas', 'b1')) {
                $table->string('b1', 100)->nullable()->after('b');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'b2')) {
                $table->string('b2', 100)->nullable()->after('b1');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'e1')) {
                $table->string('e1', 100)->nullable()->after('e');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'g1')) {
                $table->string('g1', 100)->nullable()->after('f2');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'g2')) {
                $table->string('g2', 100)->nullable()->after('g1');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'w')) {
                $table->string('w', 100)->nullable()->after('g2');
            }
            if (! Schema::hasColumn('r_dimensional_medidas', 'o')) {
                $table->string('o', 100)->nullable()->after('w');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('r_dimensionales', function (Blueprint $table) {
            if (Schema::hasColumn('r_dimensionales', 'parametros_config')) {
                $table->dropColumn('parametros_config');
            }
        });

        Schema::table('r_dimensional_medidas', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['b1', 'b2', 'e1', 'g1', 'g2', 'w', 'o'],
                fn (string $c) => Schema::hasColumn('r_dimensional_medidas', $c)
            ));
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
