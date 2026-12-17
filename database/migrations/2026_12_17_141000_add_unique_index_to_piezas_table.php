<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('piezas')) {
            return;
        }

        $existingIndex = DB::select("SHOW INDEX FROM `piezas` WHERE Key_name = 'uq_piezas_clase_proceso_npieza'");
        if (! empty($existingIndex)) {
            return;
        }

        // Deduplicar de forma segura cualquier registro histórico repetido conservando el prioritario
        // (prioridad: liberacion != 0 > fecha_liberacion no nula > id menor)
        $duplicates = DB::select('
            SELECT id_clase, proceso, n_pieza
            FROM piezas
            GROUP BY id_clase, proceso, n_pieza
            HAVING COUNT(*) > 1
        ');

        foreach ($duplicates as $dup) {
            $rows = DB::table('piezas')
                ->where('id_clase', '=', $dup->id_clase, 'and')
                ->where('proceso', '=', $dup->proceso, 'and')
                ->where('n_pieza', '=', $dup->n_pieza, 'and')
                ->orderByRaw('CASE WHEN liberacion != 0 THEN 0 ELSE 1 END ASC')
                ->orderByRaw('CASE WHEN fecha_liberacion IS NOT NULL THEN 0 ELSE 1 END ASC')
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->toArray();

            if (count($rows) > 1) {
                $idsToDelete = array_slice($rows, 1);
                DB::table('piezas')->whereIn('id', $idsToDelete, 'and', false)->delete();
            }
        }

        Schema::table('piezas', function (Blueprint $table) {
            $table->unique(['id_clase', 'proceso', 'n_pieza'], 'uq_piezas_clase_proceso_npieza');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('piezas')) {
            return;
        }

        $existingIndex = DB::select("SHOW INDEX FROM `piezas` WHERE Key_name = 'uq_piezas_clase_proceso_npieza'");
        if (! empty($existingIndex)) {
            Schema::table('piezas', function (Blueprint $table) {
                $table->dropUnique('uq_piezas_clase_proceso_npieza');
            });
        }
    }
};
