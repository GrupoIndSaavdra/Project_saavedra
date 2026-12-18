<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega índices compuestos de rendimiento en las tablas críticas identificadas
     * en view_performance_logs (idempotente y 100% seguro, sin alterar datos).
     */
    public function up(): void
    {
        $indexes = [
            // Calidad y Almacén Fundición (acelera cursorPaginate, filtros de fecha y stats)
            ['table' => 'fundicion_history', 'name' => 'idx_fh_alert_status_id', 'columns' => ['alert_sent_at', 'status', 'id']],
            ['table' => 'fundicion_history', 'name' => 'idx_fh_ot', 'columns' => ['ot']],

            // Clases y Procesos (acelera piecesInProgress, cNominals y checklists)
            ['table' => 'clases', 'name' => 'idx_clases_ot_finalizada', 'columns' => ['id_ot', 'finalizada']],
            ['table' => 'procesos', 'name' => 'idx_procesos_id_clase', 'columns' => ['id_clase']],

            // SystemLog (acelera getPlaneacionChecklist y auditoría por OT/clase/acción)
            ['table' => 'system_logs', 'name' => 'idx_syslog_ot_clase_action', 'columns' => ['id_ot', 'clase', 'action']],

            // Tratamiento Térmico
            ['table' => 'tratamiento_termicos', 'name' => 'idx_ttermico_id_clase', 'columns' => ['id_clase']],

            // Logs de rendimiento (acelera purga y consultas por rango de fecha)
            ['table' => 'view_performance_logs', 'name' => 'idx_vpl_created_at', 'columns' => ['created_at']],
        ];

        $database = DB::getDatabaseName();

        foreach ($indexes as $def) {
            $table = $def['table'];
            $indexName = $def['name'];
            $columns = $def['columns'];

            if (! Schema::hasTable($table)) {
                continue;
            }

            $allColumnsExist = true;
            foreach ($columns as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    $allColumnsExist = false;
                    break;
                }
            }
            if (! $allColumnsExist) {
                continue;
            }

            $exists = DB::table('information_schema.statistics')
                ->where('table_schema', '=', $database, 'and')
                ->where('table_name', '=', $table, 'and')
                ->where('index_name', '=', $indexName, 'and')
                ->exists();

            if (! $exists) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $indexName) {
                    $blueprint->index($columns, $indexName);
                });
            }
        }
    }

    public function down(): void
    {
        $indexes = [
            ['table' => 'fundicion_history', 'name' => 'idx_fh_alert_status_id'],
            ['table' => 'fundicion_history', 'name' => 'idx_fh_ot'],
            ['table' => 'clases', 'name' => 'idx_clases_ot_finalizada'],
            ['table' => 'procesos', 'name' => 'idx_procesos_id_clase'],
            ['table' => 'system_logs', 'name' => 'idx_syslog_ot_clase_action'],
            ['table' => 'tratamiento_termicos', 'name' => 'idx_ttermico_id_clase'],
            ['table' => 'view_performance_logs', 'name' => 'idx_vpl_created_at'],
        ];

        $database = DB::getDatabaseName();

        foreach ($indexes as $def) {
            if (! Schema::hasTable($def['table'])) {
                continue;
            }

            $exists = DB::table('information_schema.statistics')
                ->where('table_schema', '=', $database, 'and')
                ->where('table_name', '=', $def['table'], 'and')
                ->where('index_name', '=', $def['name'], 'and')
                ->exists();

            if ($exists) {
                Schema::table($def['table'], function (Blueprint $blueprint) use ($def) {
                    $blueprint->dropIndex($def['name']);
                });
            }
        }
    }
};

