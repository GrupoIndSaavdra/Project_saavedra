<?php

namespace App\Console\Commands;

use App\Services\LocalBackupService;
use App\Services\TelegramBotService;
use Illuminate\Console\Command;

class SaavedraBackupLocal extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'saavedra:backup-local
                            {--path= : Ruta personalizada de almacenamiento del respaldo}
                            {--keep= : Días de retención para eliminar respaldos viejos}
                            {--min-keep= : Cantidad mínima de respaldos a conservar siempre}
                            {--source=manual : Origen del respaldo (cron, telegram, manual)}
                            {--notify : Enviar reporte del resultado por Telegram si está habilitado}
                            {--skip-sync-wait : No esperar a saavedra:sync si está corriendo}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Genera un respaldo completo, verificado y comprimido (.sql.gz) de la base de datos local';

    /**
     * Execute the console command.
     */
    public function handle(LocalBackupService $backupService, TelegramBotService $telegram): int
    {
        $cloudUrl = rtrim((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), '/');
        $appUrl = rtrim((string) config('app.url', ''), '/');
        $cloudHost = strtolower((string) parse_url($cloudUrl, PHP_URL_HOST));
        $appHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));

        // Si se ejecuta dentro de cPanel en producción, omitir el respaldo local salvo --path explícito
        if ($cloudHost !== '' && $appHost !== '' && $cloudHost === $appHost && !$this->option('path')) {
            return self::SUCCESS;
        }

        $source = (string) ($this->option('source') ?: 'manual');

        $this->info('================================================================================');
        $this->info('GENERANDO RESPALDO LOCAL DE BASE DE DATOS (MODO BLINDADO)');
        $this->info('   Base de datos: ' . config('database.connections.mysql.database'));
        $this->info('   Origen:        ' . $source);
        $this->info('================================================================================');

        $result = $backupService->run([
            'path' => $this->option('path') ?: null,
            'keep_days' => $this->option('keep') ? (int) $this->option('keep') : null,
            'min_keep' => $this->option('min-keep') ? (int) $this->option('min-keep') : null,
            'source' => $source,
            'skip_sync_wait' => (bool) $this->option('skip-sync-wait'),
            'on_progress' => fn (string $msg) => $this->line("   -> {$msg}"),
        ]);

        if (!empty($result['success'])) {
            $deltaLabel = '';
            if (isset($result['tables_delta']) && $result['tables_delta'] !== null && $result['tables_delta'] !== 0) {
                $sign = $result['tables_delta'] > 0 ? '+' : '';
                $deltaLabel = " ({$sign}{$result['tables_delta']} vs anterior)";
            }

            $this->info('================================================================================');
            $this->info('RESPALDO GENERADO Y VERIFICADO CON ÉXITO');
            $this->info("   Archivo:      {$result['filename']}");
            $this->info("   Ruta:         {$result['path']}");
            $this->info("   Tamaño final: {$result['gz_size_mb']} MB (crudo: {$result['raw_size_mb']} MB, -{$result['compression_ratio']}%)");
            $this->info("   Tablas:       {$result['tables_count']}{$deltaLabel} | Motor: {$result['engine']}");
            $this->info("   Purgados:     {$result['purged_count']} (retención {$result['retention_days']} días, mín. {$result['min_keep']})");
            if (!empty($result['secondary_configured'])) {
                $secState = !empty($result['secondary_copied'])
                    ? "OK ({$result['secondary_path']})"
                    : "ADVERTENCIA ({$result['secondary_error']})";
                $this->info("   Copia espejo: {$secState}");
            }
            $this->info("   Duración:     {$result['duration_sec']}s");
            $this->info('================================================================================');

            if ($this->option('notify') && $telegram->isEnabled()) {
                $telegram->notifyAdmins($telegram->formatBackupResultMessage($result));
            }

            return self::SUCCESS;
        }

        $errorMsg = (string) ($result['error'] ?? 'Error desconocido');
        $this->error("ERROR AL GENERAR RESPALDO: {$errorMsg}");

        if ($this->option('notify') && $telegram->isEnabled()) {
            $telegram->notifyAdmins($telegram->formatBackupResultMessage($result));
        }

        return self::FAILURE;
    }
}
