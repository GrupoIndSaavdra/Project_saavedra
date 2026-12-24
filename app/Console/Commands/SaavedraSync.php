<?php

namespace App\Console\Commands;

use App\Services\SyncDeletionTracker;
use App\Services\SystemMonitoringService;
use GuzzleHttp\Handler\CurlFactory;
use GuzzleHttp\Handler\CurlHandler;
use GuzzleHttp\HandlerStack;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SaavedraSync extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'saavedra:sync 
                            {--direction=both : Dirección de sincronización (push, pull, both)}
                            {--table= : Sincronizar únicamente esta tabla específica}
                            {--force : Ignorar fecha del checkpoint y sincronizar desde el inicio}
                            {--reconcile : Forzar reconciliación autoritativa de IDs contra cPanel (captura bajas directas en SQL)}
                            {--no-files : Omitir sincronización de archivos físicos}
                            {--only-files : Sincronizar únicamente archivos físicos (sin BD)}
                            {--dry-run : Ejecutar en modo simulación sin guardar cambios}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sincroniza datos bidireccionalmente entre el servidor local (planta) y la nube';

    /**
     * Handler Guzzle compartido para reutilizar conexiones TCP/TLS Keep-Alive entre lotes.
     */
    protected ?HandlerStack $sharedHandler = null;

    /**
     * Esquema local precargado en memoria (evita cientos de queries SHOW KEYS / information_schema).
     *
     * @var array<string, array{columns: array<string, int>, primary_key: string, has_updated_at: bool, has_created_at: bool}>
     */
    protected array $localSchema = [];

    /**
     * Caché en memoria de sync_checkpoints indexado por "canal:tabla".
     *
     * @var array<string, object>
     */
    protected array $checkpointsCache = [];

    protected bool $hasCheckpointsTable = false;

    /**
     * Huellas MD5 locales para tablas catálogo sin timestamps (evita re-subir y re-bajar snapshots idénticos).
     *
     * @var array{pull: array<string, string>, push: array<string, string>}
     */
    protected array $snapshotHashes = ['pull' => [], 'push' => []];

    protected bool $snapshotHashesDirty = false;

    /**
     * Huellas en memoria de registros recién descargados por PULL en el ciclo actual:
     * [tabla => [pk_str => timestamp_str]]. Evita eco inmediato en PUSH sin perder cambios locales concurrentes.
     *
     * @var array<string, array<string, string>>
     */
    protected array $justPulledRows = [];

    protected bool $interactiveUi = false;

    protected int $currentTableIndex = 0;

    protected int $totalTablesCount = 0;

    protected int $spinnerTick = 0;

    protected int $terminalWidth = 100;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $startTime = microtime(true);
        $this->initInteractiveTerminal();

        $cloudUrl = rtrim((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), '/');
        $appUrl = rtrim((string) config('app.url', ''), '/');

        // Si este comando se ejecuta dentro del servidor de la nube (cPanel), no debe sincronizarse consigo mismo
        if (!empty($appUrl) && $cloudUrl === $appUrl) {
            return self::SUCCESS;
        }

        $devToken = (string) config('sync.dev_token', '');
        $prodToken = (string) config('sync.token', '');
        $isDevMode = (bool) config('sync.is_dev', false);

        $token = $isDevMode ? (!empty($devToken) ? $devToken : $prodToken) : $prodToken;

        $rawDirection = $this->option('direction');
        $devForcedPullWarning = false;
        if ($isDevMode) {
            $direction = strtolower((string) ($rawDirection ?: 'pull'));
            if (in_array($direction, ['push', 'both'], true)) {
                $devForcedPullWarning = true;
                $direction = 'pull';
            }
        } else {
            $direction = strtolower((string) ($rawDirection ?: 'both'));
        }

        $singleTable = $this->option('table');
        $force = (bool) $this->option('force');
        $forceReconcile = (bool) $this->option('reconcile');
        $dryRun = (bool) $this->option('dry-run');
        $noFiles = (bool) $this->option('no-files');
        $onlyFiles = (bool) $this->option('only-files');

        $dirCode = strtoupper($direction);
        $authProfile = $isDevMode ? 'DEV_TOKEN (READ_ONLY)' : 'PROD_TOKEN (READ_WRITE)';
        $strategyCode = $force ? 'FULL_SNAPSHOT (--force)' : 'INCREMENTAL_DELTA';
        $pullBatchCfg = (int) config('sync.pull_batch_size', 500);
        $pushBatchCfg = (int) config('sync.batch_size', 40);
        $pid = function_exists('getmypid') ? (int) getmypid() : 0;

        $flags = [];
        if ($dryRun) {
            $flags[] = 'DRY_RUN';
        }
        if ($singleTable) {
            $flags[] = "TARGET_TABLE={$singleTable}";
        }
        if ($noFiles) {
            $flags[] = 'SKIP_FS';
        }
        if ($onlyFiles) {
            $flags[] = 'FS_ONLY';
        }
        $flagsStr = !empty($flags) ? ('  flags=' . implode(',', $flags)) : '';

        $this->newLine();
        $this->line('<fg=cyan>--------------------------------------------------------------------------------</>');
        $this->line('<fg=white;options=bold>SAAVEDRA DB/FS REPLICATION ENGINE v2.1</>  <fg=gray>|  pid=' . $pid . '  |  ' . now()->format('Y-m-d H:i:s') . '</>');
        $this->line('<fg=cyan>--------------------------------------------------------------------------------</>');
        $this->line("<fg=gray>[CONF]</> endpoint=<fg=cyan>{$cloudUrl}</>  dir=<fg=yellow>{$dirCode}</>  auth={$authProfile}");
        $this->line("<fg=gray>[CONF]</> strategy={$strategyCode}  batch_pull={$pullBatchCfg}  batch_push={$pushBatchCfg} (max_post=15KB){$flagsStr}");

        if ($devForcedPullWarning) {
            $this->line('<fg=yellow>[WARN]</> SYNC_IS_DEV=true active: write operations (PUSH) suppressed.');
        }

        $this->logSync(
            "[INIT] endpoint={$cloudUrl} dir={$dirCode} auth={$authProfile} strategy={$strategyCode}{$flagsStr}"
        );

        // ── 1. COMPROBAR CONECTIVIDAD (PING / HEARTBEAT) ─────────────────────
        $pingStart = microtime(true);
        $this->renderLiveLine('[NET ] Probing TLS/HTTP endpoint ' . $cloudUrl . '/api/sync/ping ...');
        $connected = $this->checkConnectivity($cloudUrl, $token);
        $pingMs = (int) round((microtime(true) - $pingStart) * 1000);
        $this->clearLiveLine();

        if (!$connected) {
            if (!$dryRun && !$isDevMode) {
                SyncDeletionTracker::markOffline();
            }
            if (!$dryRun) {
                $this->saveLastSyncStatus([
                    'status' => 'OFFLINE',
                    'direction' => $direction,
                    'endpoint' => $cloudUrl,
                    'ping_ms' => $pingMs,
                    'offline_window' => SyncDeletionTracker::isOfflineWindowActive(),
                    'error' => "Sin conexión con {$cloudUrl}",
                    'finished_at' => now()->toIso8601String(),
                    'finished_at_human' => now()->format('d/m/Y H:i:s'),
                ]);
            }
            $this->line("<fg=yellow>[WARN]</> endpoint_unreachable  rtt={$pingMs}ms  fallback=LOCAL_DB_STANDALONE (offline_window=ACTIVE)");
            $this->logSync("[NET-ERR] Handshake failed against {$cloudUrl} after {$pingMs}ms. Standalone offline window active.", 'warning');
            return self::SUCCESS;
        }

        $wasOffline = SyncDeletionTracker::isOfflineWindowActive();
        $this->line(
            "<fg=green>[NET ]</> status=CONNECTED  rtt=<fg=green>{$pingMs}ms</>  transport=HTTP/1.1 Keep-Alive  encoding=gzip"
            . ($wasOffline ? '  <fg=yellow>recovering_from=OFFLINE_WINDOW</>' : '')
        );

        $totalPushed = 0;
        $totalPulled = 0;
        $totalDeletedLocal = 0;
        $totalDeletedCloudOffline = 0;
        $tablesPulledCount = 0;
        $tablesPushedCount = 0;
        $tablesCleanCount = 0;
        $excludedCount = 0;

        // ── 2. PRECARGAR METADATOS LOCALES Y EJECUTAR SINCRONIZACIÓN DE BD ────
        if (!$onlyFiles) {
            $syncDbLock = !$dryRun ? $this->acquireSyncDbLock() : null;
            try {
            $this->renderLiveLine('[META] Loading information_schema.COLUMNS and sync_checkpoints into memory...');
            $this->preloadLocalMetadata();
            $this->loadSnapshotHashes();
            $this->clearLiveLine();

            $totalSchemaTables = count($this->localSchema);
            $tables = $singleTable ? [(string) $singleTable] : $this->getSyncableTables();
            $excludedCount = $singleTable ? 0 : max(0, $totalSchemaTables - count($tables));

            // Filtrar solo tablas que existen localmente usando el mapa en memoria
            $validTables = [];
            foreach ($tables as $table) {
                if (!isset($this->localSchema[$table])) {
                    $this->line("<fg=yellow>[WARN]</> table_missing_locally='{$table}' action=SKIP");
                    continue;
                }
                $validTables[] = $table;
            }

            $this->totalTablesCount = count($validTables);
            $loadedCpCount = count($this->checkpointsCache);
            $this->line(
                "<fg=green>[META]</> db_tables={$totalSchemaTables}  syncable=<fg=cyan>{$this->totalTablesCount}</>"
                . "  excluded={$excludedCount} (ignore_tables)  checkpoints={$loadedCpCount}"
            );

            // ── FASE 0: PUSH DE BAJAS LOCALES OCURRIDAS DURANTE VENTANA OFFLINE ─
            if (!$isDevMode && in_array($direction, ['push', 'both'], true)) {
                $totalDeletedCloudOffline = $this->pushOfflineDeletions($cloudUrl, $token, $dryRun);
            }

            // ── FASE 1: PULL DE TOMBSTONES (ELIMINACIONES DE CPANEL -> LOCAL) ───
            if (in_array($direction, ['pull', 'both'], true)) {
                $totalDeletedLocal += $this->pullCloudDeletions($cloudUrl, $token, $dryRun, $singleTable ? (string) $singleTable : null);
            }

            // ── FASE 2: RECONCILIACIÓN AUTORITATIVA DE IDs (BAJAS EN SQL/PHPMYADMIN) ─
            if (in_array($direction, ['pull', 'both'], true) && $this->shouldRunReconcile($forceReconcile)) {
                $reconciledDeletes = $this->reconcileLocalTablesAgainstCloud($validTables, $cloudUrl, $token, $dryRun);
                $totalDeletedLocal += $reconciledDeletes;
                if (!$dryRun) {
                    SyncDeletionTracker::markReconciled();
                }
            }

            // PREFLIGHT REMOTO EN BLOQUE PARA PULL:
            $remoteChangedMap = null;
            if (in_array($direction, ['pull', 'both'], true) && !$force && count($validTables) > 1) {
                $remoteChangedMap = $this->detectRemoteChangedTables($validTables, $cloudUrl, $token);
            }

            $this->newLine();
            $scanStartedAt = microtime(true);

            foreach ($validTables as $idx => $table) {
                $this->currentTableIndex = $idx + 1;
                $pulled = 0;
                $pushed = 0;

                // PULL: Nube -> Local (solo si hubo cambios detectados o barrido directo Keep-Alive)
                if (in_array($direction, ['pull', 'both'], true)) {
                    if ($remoteChangedMap === null || isset($remoteChangedMap[$table])) {
                        $pulled = $this->syncPull($table, $cloudUrl, $token, $force, $dryRun, $scanStartedAt);
                        $totalPulled += $pulled;
                        if ($pulled > 0) {
                            $tablesPulledCount++;
                        }
                    }
                }

                // PUSH: Local -> Nube
                if (in_array($direction, ['push', 'both'], true)) {
                    $pushed = $this->syncPush($table, $cloudUrl, $token, $force, $dryRun, $scanStartedAt, $direction === 'both');
                    $totalPushed += $pushed;
                    if ($pushed > 0) {
                        $tablesPushedCount++;
                    }
                }

                if ($pulled === 0 && $pushed === 0) {
                    $tablesCleanCount++;
                }
            }

            $this->clearLiveLine();

            if ($totalPulled === 0 && $totalPushed === 0) {
                $this->line("<fg=green>[SYNC]</> delta_check=CLEAN  inspected={$this->totalTablesCount}/{$this->totalTablesCount}  pending_rows=0");
            }

            if (!$dryRun) {
                $this->saveSnapshotHashes();
            }
            } finally {
                $this->releaseSyncDbLock($syncDbLock);
            }
        }
        $dbElapsed = microtime(true) - $startTime;

        // ── 4. EJECUTAR SINCRONIZACIÓN DE ARCHIVOS FÍSICOS (DOCUMENTACION_GIS) ─
        $filesPushed = 0;
        $filesPulled = 0;
        $bytesTransferred = 0;
        $fsStart = microtime(true);

        if (!$noFiles && config('sync.sync_files_enabled', true)) {
            $fileDirection = $isDevMode ? 'pull' : $direction;
            $fileResults = $this->syncPhysicalFiles($cloudUrl, $token, $fileDirection, $dryRun);
            $filesPulled = $fileResults['pulled'];
            $filesPushed = $fileResults['pushed'];
            $bytesTransferred = $fileResults['bytes'] ?? 0;
        }
        $fsElapsed = microtime(true) - $fsStart;

        if (!$dryRun && !$isDevMode) {
            SyncDeletionTracker::markOnline(true);
            $this->pushNodeTelemetry($cloudUrl, $token);
        }

        $elapsed = microtime(true) - $startTime;
        $elapsedFormatted = $this->formatDuration($elapsed);
        $dbElapsedFormatted = $this->formatDuration($dbElapsed);
        $totalRecordsMoved = $totalPushed + $totalPulled;
        $dbRate = ($dbElapsed > 0 && $totalRecordsMoved > 0)
            ? number_format((int) round($totalRecordsMoved / $dbElapsed)) . ' rows/s'
            : '0 rows/s';

        $this->newLine();
        $this->line('<fg=cyan>--------------------------------------------------------------------------------</>');
        $this->line('<fg=white;options=bold>[SUMMARY]</> status=<fg=green;options=bold>EXIT_SUCCESS (0)</>  total_elapsed=<fg=green>' . $elapsedFormatted . '</>  db_elapsed=' . $dbElapsedFormatted . '  db_rate=' . $dbRate);
        if (!$onlyFiles) {
            $this->line(
                "<fg=gray>[DB_STAT]</> inspected={$this->totalTablesCount}  pulled_tbl=<fg=cyan>{$tablesPulledCount}</>"
                . "  pushed_tbl=<fg=cyan>{$tablesPushedCount}</>  unchanged={$tablesCleanCount}  excluded={$excludedCount}"
            );
            $this->line(
                '<fg=gray>[DB_ROWS]</> pull_upserted=<fg=green;options=bold>' . number_format($totalPulled) . '</>'
                . '  push_committed=<fg=green;options=bold>' . number_format($totalPushed) . '</>'
                . '  del_obeyed=<fg=yellow>' . number_format($totalDeletedLocal) . '</>'
                . ($totalDeletedCloudOffline > 0 ? ('  del_offline_pushed=<fg=cyan>' . number_format($totalDeletedCloudOffline) . '</>') : '')
            );
        }
        if (!$noFiles && config('sync.sync_files_enabled', true)) {
            $fsRateStr = ($fsElapsed > 0.2 && $bytesTransferred > 0)
                ? '  fs_rate=' . $this->formatBytes((int) round($bytesTransferred / $fsElapsed)) . '/s'
                : '';
            $this->line(
                '<fg=gray>[FS_SYNC]</> pull_files=<fg=cyan>' . number_format($filesPulled) . '</>'
                . '  push_files=<fg=cyan>' . number_format($filesPushed) . '</>'
                . '  payload=' . $this->formatBytes($bytesTransferred) . $fsRateStr
            );
        }
        $this->line('<fg=cyan>--------------------------------------------------------------------------------</>');

        $this->logSync(
            "[SUMMARY] status=OK elapsed={$elapsedFormatted} "
            . "pull_rows={$totalPulled} (tbl={$tablesPulledCount}) "
            . "push_rows={$totalPushed} (tbl={$tablesPushedCount}) "
            . "unchanged_tbl={$tablesCleanCount} excluded_tbl={$excludedCount} "
            . "fs_pull={$filesPulled} fs_push={$filesPushed} fs_bytes={$bytesTransferred}"
        );

        if (!$dryRun) {
            $this->saveLastSyncStatus([
                'status' => 'OK',
                'direction' => $direction,
                'endpoint' => $cloudUrl,
                'ping_ms' => $pingMs,
                'offline_window' => SyncDeletionTracker::isOfflineWindowActive(),
                'tables_inspected' => $this->totalTablesCount,
                'tables_pulled' => $tablesPulledCount,
                'tables_pushed' => $tablesPushedCount,
                'pull_rows' => $totalPulled,
                'push_rows' => $totalPushed,
                'del_obeyed' => $totalDeletedLocal,
                'del_offline_pushed' => $totalDeletedCloudOffline,
                'fs_pull' => $filesPulled,
                'fs_push' => $filesPushed,
                'fs_bytes' => $bytesTransferred,
                'elapsed_sec' => round($elapsed, 2),
                'elapsed_human' => $elapsedFormatted,
                'finished_at' => now()->toIso8601String(),
                'finished_at_human' => now()->format('d/m/Y H:i:s'),
            ]);
        }

        return self::SUCCESS;
    }

    /**
     * Retorna el HandlerStack persistente con CurlHandler para reutilizar UN MISMO socket TCP/TLS Keep-Alive
     * durante toda la sincronización y evitar bloqueos PORTFLOOD / Imunify360 en cPanel/Neubox.
     */
    protected function getSharedHandler(): HandlerStack
    {
        if ($this->sharedHandler === null) {
            $this->sharedHandler = HandlerStack::create(new CurlHandler([
                'handle_factory' => new CurlFactory(5),
            ]));
        }

        return $this->sharedHandler;
    }

    /**
     * Reinicia el pool de sockets cURL tras una caída o corte de firewall remoto.
     */
    protected function resetSharedHandler(): void
    {
        $this->sharedHandler = null;
    }

    /**
     * Cliente HTTP preconfigurado con Keep-Alive persistente, connectTimeout amplio (25s) y compresión GZIP.
     */
    protected function httpClient(int $timeout = 90, int $connectTimeout = 25): PendingRequest
    {
        $options = [
            'handler' => $this->getSharedHandler(),
            'decode_content' => true,
            'headers' => [
                'Connection' => 'keep-alive',
                'Keep-Alive' => 'timeout=60, max=1000',
                'Accept-Encoding' => 'gzip, deflate',
            ],
            'curl' => [
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_TCP_KEEPALIVE => 1,
                CURLOPT_TCP_KEEPIDLE => 30,
                CURLOPT_TCP_KEEPINTVL => 15,
                CURLOPT_FORBID_REUSE => false,
                CURLOPT_FRESH_CONNECT => false,
            ],
        ];

        $client = Http::connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->withOptions($options);

        if (!config('sync.ssl_verify', false)) {
            $client = $client->withoutVerifying();
        }

        return $client;
    }

    /**
     * Ejecuta una petición HTTP con auto-recuperación y enfriamiento progresivo (3s, 6s, 12s, 20s)
     * ante bloqueos temporales del firewall de Neubox (cURL 28 / cURL 7 / 429 / 502 / 503 / 504).
     *
     * @param  callable(): \Illuminate\Http\Client\Response  $requestCallback
     */
    protected function sendWithResilience(callable $requestCallback, string $contextLabel): \Illuminate\Http\Client\Response
    {
        $backoffSeconds = [3, 6, 12, 20];
        $maxAttempts = count($backoffSeconds) + 1;
        $lastException = null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = $requestCallback();

                if (!in_array($response->status(), [429, 500, 502, 503, 504], true) || $attempt === $maxAttempts) {
                    return $response;
                }

                $wait = $backoffSeconds[$attempt - 1];
                $this->resetSharedHandler();
                $this->waitWithCooldownNotice($contextLabel, $attempt, $maxAttempts - 1, $wait, 'HTTP ' . $response->status());
            } catch (\Throwable $e) {
                $lastException = $e;
                if ($attempt === $maxAttempts) {
                    throw $e;
                }

                $wait = $backoffSeconds[$attempt - 1];
                $this->resetSharedHandler();
                $shortReason = str_contains($e->getMessage(), 'cURL error 28')
                    ? 'Timeout de conexión'
                    : (str_contains($e->getMessage(), 'cURL error 7') ? 'Enfriando puerto 443' : 'Corte temporal de red');

                $this->waitWithCooldownNotice($contextLabel, $attempt, $maxAttempts - 1, $wait, $shortReason);
            }
        }

        throw $lastException ?? new \RuntimeException("Fallo de red tras {$maxAttempts} intentos en {$contextLabel}");
    }

    /**
     * Muestra cuenta regresiva en vivo durante pausas de reconexión sin ensuciar la consola.
     */
    protected function waitWithCooldownNotice(string $contextLabel, int $retryNum, int $maxRetries, int $seconds, string $reason): void
    {
        $this->logSync("[NET-BACKOFF] {$contextLabel}: reason='{$reason}' attempt={$retryNum}/{$maxRetries} backoff={$seconds}s", 'warning');

        for ($remaining = $seconds; $remaining > 0; $remaining--) {
            $this->renderLiveLine(
                "\033[33m[BACKOFF {$retryNum}/{$maxRetries}]\033[0m {$contextLabel} | reason={$reason} | retry_in=\033[1;33m{$remaining}s\033[0m"
            );
            sleep(1);
        }
    }

    /**
     * Precarga en 2 únicas consultas SQL todo el esquema local y todos los checkpoints.
     */
    protected function preloadLocalMetadata(): void
    {
        $this->localSchema = [];
        $this->checkpointsCache = [];

        try {
            $rows = DB::select(
                'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_KEY
                 FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                 ORDER BY TABLE_NAME, ORDINAL_POSITION'
            );

            foreach ($rows as $row) {
                $t = (string) $row->TABLE_NAME;
                $col = (string) $row->COLUMN_NAME;
                $key = (string) ($row->COLUMN_KEY ?? '');

                if (!isset($this->localSchema[$t])) {
                    $this->localSchema[$t] = [
                        'columns' => [],
                        'primary_key' => 'id',
                        'has_updated_at' => false,
                        'has_created_at' => false,
                    ];
                }

                $this->localSchema[$t]['columns'][$col] = 1;

                if ($key === 'PRI' && $this->localSchema[$t]['primary_key'] === 'id') {
                    $this->localSchema[$t]['primary_key'] = $col;
                }
                if ($col === 'updated_at') {
                    $this->localSchema[$t]['has_updated_at'] = true;
                } elseif ($col === 'created_at') {
                    $this->localSchema[$t]['has_created_at'] = true;
                }
            }
        } catch (\Throwable $e) {
            // Fallback por si information_schema estuviera restringido
            foreach ($this->getSyncableTablesFallback() as $t) {
                if (Schema::hasTable($t)) {
                    $cols = array_flip(Schema::getColumnListing($t));
                    $this->localSchema[$t] = [
                        'columns' => $cols,
                        'primary_key' => $this->queryPrimaryKey($t),
                        'has_updated_at' => isset($cols['updated_at']),
                        'has_created_at' => isset($cols['created_at']),
                    ];
                }
            }
        }

        $this->hasCheckpointsTable = isset($this->localSchema['sync_checkpoints']);

        if ($this->hasCheckpointsTable) {
            try {
                $allCheckpoints = DB::table('sync_checkpoints')->get();
                foreach ($allCheckpoints as $cp) {
                    $this->checkpointsCache["{$cp->channel}:{$cp->table_name}"] = $cp;
                }
            } catch (\Throwable $e) {
                $this->checkpointsCache = [];
            }
        }
    }

    /**
     * Carga huellas MD5 locales para tablas sin timestamps desde storage/app/sync_snapshot_hashes.json.
     */
    protected function loadSnapshotHashes(): void
    {
        $path = storage_path('app/sync_snapshot_hashes.json');
        if (is_file($path)) {
            $decoded = json_decode((string) @file_get_contents($path), true);
            if (is_array($decoded)) {
                $this->snapshotHashes = [
                    'pull' => is_array($decoded['pull'] ?? null) ? $decoded['pull'] : [],
                    'push' => is_array($decoded['push'] ?? null) ? $decoded['push'] : [],
                ];
            }
        }
        $this->snapshotHashesDirty = false;
    }

    /**
     * Persiste las huellas MD5 actualizadas de tablas sin timestamps.
     */
    protected function saveSnapshotHashes(): void
    {
        if (!$this->snapshotHashesDirty) {
            return;
        }

        $path = storage_path('app/sync_snapshot_hashes.json');
        @file_put_contents($path, json_encode($this->snapshotHashes, JSON_PRETTY_PRINT));
        $this->snapshotHashesDirty = false;
    }

    /**
     * Consulta en lote a la nube qué tablas tienen novedades respecto a nuestros checkpoints.
     * Si el servidor aún no tiene /api/sync/changes (404/405), hace preflight paralelo con Http::pool().
     *
     * @param  array<int, string>  $tables
     * @return array<string, bool>|null  Mapa [tabla => true] de tablas con cambios, o null para revisar todas.
     */
    protected function detectRemoteChangedTables(array $tables, string $cloudUrl, string $token): ?array
    {
        $timeout = (int) config('sync.timeout', 90);
        $changedMap = [];

        // Construir mapa de estados locales para enviar en bloques < 12 KB (límite Nginx Neubox 15 KB)
        $allStates = [];
        foreach ($tables as $table) {
            $cp = $this->getCheckpoint('pull', $table);
            $meta = $this->localSchema[$table] ?? null;
            $isNoTimestamp = $meta && !$meta['has_updated_at'] && !$meta['has_created_at'];

            $state = [
                's' => $cp ? $cp->last_synced_at : null,
                'i' => $cp ? $cp->last_synced_id : null,
            ];
            if ($isNoTimestamp && !empty($this->snapshotHashes['pull'][$table])) {
                $state['h'] = $this->snapshotHashes['pull'][$table];
            }
            $allStates[$table] = $state;
        }

        // Dividir en lotes de 55 tablas (~5-7 KB por petición)
        $chunks = array_chunk($allStates, 55, true);
        $checkedSoFar = 0;
        $totalToCheck = count($tables);
        $preflightStart = microtime(true);

        foreach ($chunks as $stateChunk) {
            $this->renderProgressLine(
                'PREFLIGHT',
                'POST /api/sync/changes',
                'Evaluating remote delta checkpoints',
                $checkedSoFar,
                $totalToCheck,
                $preflightStart
            );

            try {
                $result = $this->postChangesChunk($stateChunk, $cloudUrl, $token, $timeout);

                if ($result['unsupported']) {
                    $this->clearLiveLine();
                    // Si el servidor remoto aún no expone /api/sync/changes (HTTP 404), es mucho más rápido
                    // escanear directamente sobre el socket Keep-Alive con limit=500 (evita doble round-trip TLS).
                    $this->line('<fg=yellow>[PRE ]</> endpoint=/api/sync/changes status=404_NOT_DEPLOYED fallback=DIRECT_KEEPALIVE_CURSOR');
                    return null;
                }

                if (!$result['success']) {
                    $this->clearLiveLine();
                    return null;
                }

                foreach ($result['changed_tables'] as $changedTable) {
                    $changedMap[(string) $changedTable] = true;
                }
                $checkedSoFar += count($stateChunk);
            } catch (\Throwable $e) {
                $this->clearLiveLine();
                return null;
            }
        }

        $this->clearLiveLine();
        $preMs = (int) round((microtime(true) - $preflightStart) * 1000);
        $changedCount = count($changedMap);
        $cleanCount = max(0, $totalToCheck - $changedCount);
        $this->line(
            "<fg=green>[PRE ]</> endpoint=/api/sync/changes  status=200_OK  time={$preMs}ms"
            . "  dirty_tables=<fg=yellow>{$changedCount}</>  clean_skipped=<fg=gray>{$cleanCount}</>"
        );

        return $changedMap;
    }

    /**
     * Envía un bloque de estados a /api/sync/changes garantizando tamaño < 14 KB.
     */
    protected function postChangesChunk(array $stateChunk, string $cloudUrl, string $token, int $timeout): array
    {
        $payload = ['states' => $stateChunk];
        $json = json_encode($payload);

        if (strlen((string) $json) > 14000 && count($stateChunk) > 1) {
            $mid = (int) ceil(count($stateChunk) / 2);
            $part1 = array_slice($stateChunk, 0, $mid, true);
            $part2 = array_slice($stateChunk, $mid, null, true);

            $res1 = $this->postChangesChunk($part1, $cloudUrl, $token, $timeout);
            if ($res1['unsupported'] || !$res1['success']) {
                return $res1;
            }
            $res2 = $this->postChangesChunk($part2, $cloudUrl, $token, $timeout);
            if ($res2['unsupported'] || !$res2['success']) {
                return $res2;
            }

            return [
                'success' => true,
                'unsupported' => false,
                'changed_tables' => array_merge($res1['changed_tables'], $res2['changed_tables']),
            ];
        }

        $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $payload) {
            return $this->httpClient($timeout)
                ->withHeaders([
                    'X-Sync-Token' => $token,
                    'Accept' => 'application/json',
                ])
                ->post("{$cloudUrl}/api/sync/changes", $payload);
        }, 'PREFLIGHT /api/sync/changes');

        if (in_array($response->status(), [404, 405], true)) {
            return ['success' => false, 'unsupported' => true, 'changed_tables' => []];
        }

        if ($response->successful() && $response->json('success') === true) {
            return [
                'success' => true,
                'unsupported' => false,
                'changed_tables' => $response->json('changed_tables', []),
            ];
        }

        return ['success' => false, 'unsupported' => false, 'changed_tables' => []];
    }

    /**
     * FASE 0: Envía a cPanel las bajas locales pendientes (offline y, si está habilitado, también online).
     */
    protected function pushOfflineDeletions(string $cloudUrl, string $token, bool $dryRun): int
    {
        if (!isset($this->localSchema['sync_deletions']) && !Schema::hasTable('sync_deletions')) {
            return 0;
        }

        $pushOnline = (bool) config('sync.push_online_deletions', true);

        $query = DB::table('sync_deletions')
            ->where('source_node', '=', 'local', 'and')
            ->whereNull('synced_to_cloud_at');

        if (!$pushOnline) {
            $query->where('during_offline', '=', 1, 'and');
        }

        $pending = $query
            ->orderBy('id', 'asc')
            ->limit(500)
            ->get(['id', 'table_name', 'record_id', 'during_offline', 'deleted_at']);

        if ($pending->isEmpty()) {
            return 0;
        }

        $total = $pending->count();
        if ($dryRun) {
            $scopeLabel = $pushOnline ? 'LOCAL_DELETIONS' : 'OFFLINE_RECOVERY';
            $this->line("<fg=yellow>[SIM ]</> op=PUSH_DEL_LOCAL pending={$total} (scope={$scopeLabel})");
            return $total;
        }

        $timeout = (int) config('sync.timeout', 90);
        $appliedTotal = 0;

        foreach ($pending->chunk(40) as $chunk) {
            $payloadItems = [];
            $localRowIds = [];
            foreach ($chunk as $row) {
                $localRowIds[] = (int) $row->id;
                $payloadItems[] = [
                    'table_name' => (string) $row->table_name,
                    'record_id' => (string) $row->record_id,
                    'during_offline' => (int) ($row->during_offline ?? 0),
                    'deleted_at' => (string) ($row->deleted_at ?? now()->toDateTimeString()),
                ];
            }

            try {
                $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $payloadItems) {
                    return $this->httpClient($timeout)
                        ->withHeaders([
                            'X-Sync-Token' => $token,
                            'Accept' => 'application/json',
                        ])
                        ->post("{$cloudUrl}/api/sync/push-deletions", ['deletions' => $payloadItems]);
                }, 'PUSH_DEL_LOCAL');

                if (in_array($response->status(), [404, 405], true)) {
                    $this->line('<fg=yellow>[DEL ]</> endpoint=/api/sync/push-deletions status=404_NOT_DEPLOYED action=SKIP');
                    return 0;
                }

                if ($response->successful() && $response->json('success') === true) {
                    $appliedTotal += (int) $response->json('applied', count($payloadItems));
                    DB::table('sync_deletions')
                        ->whereIn('id', $localRowIds)
                        ->update(['synced_to_cloud_at' => now()]);
                }
            } catch (\Throwable $e) {
                $this->logSync('[PUSH-DEL-ERR] ' . $e->getMessage(), 'warning');
                break;
            }
        }

        if ($appliedTotal > 0) {
            $this->line("<fg=cyan>[DEL ]</> op=PUSH_DEL_LOCAL applied={$appliedTotal}");
            $this->logSync("[PUSH-DEL-OK] applied={$appliedTotal}");
        }

        return $appliedTotal;
    }

    /**
     * FASE 1: Descarga eliminaciones (tombstones) de cPanel y las ejecuta en la BD local.
     */
    protected function pullCloudDeletions(string $cloudUrl, string $token, bool $dryRun, ?string $onlyTable = null): int
    {
        $cp = $this->getCheckpoint('deletions', '_global_');
        $sinceId = $cp ? (int) ($cp->last_synced_id ?? 0) : 0;
        $timeout = (int) config('sync.timeout', 90);
        $totalDeleted = 0;
        $hasMore = false;

        do {
            try {
                $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $sinceId) {
                    return $this->httpClient($timeout)
                        ->withHeaders([
                            'X-Sync-Token' => $token,
                            'Accept' => 'application/json',
                        ])
                        ->get("{$cloudUrl}/api/sync/deletions", [
                            'since_id' => $sinceId,
                            'limit' => 500,
                        ]);
                }, 'PULL_DELETIONS');

                if (in_array($response->status(), [404, 405], true)) {
                    // cPanel aún no tiene desplegado /api/sync/deletions: degradar limpiamente
                    break;
                }

                if (!$response->successful() || $response->json('success') !== true) {
                    break;
                }

                $deletions = (array) $response->json('deletions', []);
                $hasMore = (bool) $response->json('has_more', false);
                $nextId = (int) $response->json('next_id', $sinceId);

                if (empty($deletions)) {
                    break;
                }

                if ($dryRun) {
                    $totalDeleted += count($deletions);
                    $sinceId = $nextId;
                    continue;
                }

                $grouped = [];
                foreach ($deletions as $del) {
                    $t = (string) ($del['table_name'] ?? '');
                    $rid = (string) ($del['record_id'] ?? '');
                    if ($t === '' || $rid === '') {
                        continue;
                    }
                    if ($onlyTable !== null && $t !== $onlyTable) {
                        continue;
                    }
                    if (!isset($this->localSchema[$t])) {
                        continue;
                    }
                    $grouped[$t][] = $rid;
                }

                if (!empty($grouped)) {
                    DB::beginTransaction();
                    try {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                        SyncDeletionTracker::withoutTracking(function () use ($grouped, &$totalDeleted): void {
                            foreach ($grouped as $tbl => $ids) {
                                $pk = $this->localSchema[$tbl]['primary_key'] ?? 'id';
                                foreach (array_chunk(array_values(array_unique($ids)), 200) as $idChunk) {
                                    $affected = DB::table($tbl)->whereIn($pk, $idChunk)->delete();
                                    $totalDeleted += $affected;
                                }
                            }
                        });
                        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                        DB::commit();
                    } catch (\Throwable $dbEx) {
                        try {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                        } catch (\Throwable $fkEx) {}
                        try {
                            DB::rollBack();
                        } catch (\Throwable $rbEx) {}
                        $this->logSync('[PULL-DEL-DB-ERR] ' . $dbEx->getMessage(), 'error');
                        break;
                    }
                }

                $sinceId = $nextId;
                if ($onlyTable === null) {
                    $this->updateCheckpoint('deletions', '_global_', now()->toDateTimeString(), $sinceId, count($deletions), 'success');
                }
            } catch (\Throwable $e) {
                $this->logSync('[PULL-DEL-EXCP] ' . $e->getMessage(), 'warning');
                break;
            }
        } while ($hasMore);

        if ($totalDeleted > 0) {
            $tag = $dryRun ? '<fg=yellow>[SIM ]</>' : '<fg=green>[DEL ]</>';
            $this->line("{$tag} op=PULL_DELETIONS obeyed_from_cloud={$totalDeleted} next_id={$sinceId}");
            $this->logSync("[PULL-DEL-OK] obeyed={$totalDeleted} next_id={$sinceId}");
        }

        return $totalDeleted;
    }

    /**
     * Determina si toca correr la reconciliación autoritativa de IDs contra cPanel.
     */
    protected function shouldRunReconcile(bool $forceReconcile): bool
    {
        if ($forceReconcile) {
            return true;
        }

        $intervalMins = (int) config('sync.reconcile_interval_minutes', 30);
        if ($intervalMins <= 0) {
            return false;
        }

        $state = SyncDeletionTracker::getState();
        if (empty($state['last_reconcile_at'])) {
            return true;
        }

        $lastTs = strtotime((string) $state['last_reconcile_at']);
        return $lastTs === false || (time() - $lastTs) >= ($intervalMins * 60);
    }

    /**
     * FASE 2: Reconciliación autoritativa de IDs (captura eliminaciones hechas directo en SQL/phpMyAdmin en cPanel).
     * Solo verifica IDs locales que ya existían antes del último checkpoint de PULL para no tocar registros nuevos locales.
     *
     * @param  array<int, string>  $tables
     */
    protected function reconcileLocalTablesAgainstCloud(array $tables, string $cloudUrl, string $token, bool $dryRun): int
    {
        $maxRows = (int) config('sync.reconcile_max_rows', 50000);
        $timeout = (int) config('sync.timeout', 90);
        $totalPurged = 0;
        $recStart = microtime(true);

        // Filtrar tablas candidatas (con timestamps y con checkpoint de PULL previo)
        $candidateTables = [];
        $localCounts = [];
        foreach ($tables as $table) {
            $meta = $this->localSchema[$table] ?? null;
            if (!$meta || (!$meta['has_updated_at'] && !$meta['has_created_at'])) {
                continue;
            }
            $pullCp = $this->getCheckpoint('pull', $table);
            if ($pullCp === null || empty($pullCp->last_synced_at)) {
                continue;
            }
            try {
                $cnt = (int) DB::table($table)->count();
                if ($cnt > 0 && $cnt <= $maxRows) {
                    $candidateTables[] = $table;
                    $localCounts[$table] = $cnt;
                }
            } catch (\Throwable $e) {
            }
        }

        if (empty($candidateTables)) {
            return 0;
        }

        // Preflight ultrarrápido de COUNT(*) en bloque (60 tablas por petición -> ~2-3 requests totales)
        // Solo inspeccionamos IDs en tablas donde localCount > cloudCount (posibles huérfanos borrados en cPanel)
        $cloudCounts = null;
        $fetchedCounts = [];
        $countsSupported = true;
        foreach (array_chunk($candidateTables, 60) as $tblChunk) {
            $this->renderLiveLine('[REC ] Preflight row counts against cPanel (' . count($fetchedCounts) . '/' . count($candidateTables) . ' tables)...');
            try {
                $cRes = $this->httpClient($timeout)
                    ->withHeaders([
                        'X-Sync-Token' => $token,
                        'Accept' => 'application/json',
                    ])
                    ->post("{$cloudUrl}/api/sync/table-counts", ['tables' => $tblChunk]);

                if (in_array($cRes->status(), [404, 405], true)) {
                    $countsSupported = false;
                    break;
                }
                if ($cRes->successful() && $cRes->json('success') === true) {
                    foreach ((array) $cRes->json('counts', []) as $tName => $cVal) {
                        $fetchedCounts[(string) $tName] = (int) $cVal;
                    }
                } else {
                    $countsSupported = false;
                    break;
                }
            } catch (\Throwable $e) {
                $countsSupported = false;
                break;
            }
        }
        $this->clearLiveLine();

        if ($countsSupported) {
            $cloudCounts = $fetchedCounts;
        }

        $tablesToInspect = [];
        foreach ($candidateTables as $table) {
            if ($cloudCounts !== null && isset($cloudCounts[$table])) {
                // Si local NO tiene más filas que cPanel, no hay huérfanos que purgar -> saltar en 0ms
                if ($localCounts[$table] <= $cloudCounts[$table]) {
                    continue;
                }
            }
            $tablesToInspect[] = $table;
        }

        $skippedFast = count($candidateTables) - count($tablesToInspect);
        if (empty($tablesToInspect)) {
            $recMs = (int) round((microtime(true) - $recStart) * 1000);
            $this->line("<fg=green>[REC ]</> preflight_counts=CLEAN  checked=" . count($candidateTables) . "  skipped_fast={$skippedFast}  time={$recMs}ms");
            return 0;
        }

        $totalInspect = count($tablesToInspect);
        foreach ($tablesToInspect as $idx => $table) {
            $meta = $this->localSchema[$table];
            $pullCp = $this->getCheckpoint('pull', $table);
            $pk = $meta['primary_key'];
            $timeCol = $meta['has_updated_at'] ? 'updated_at' : 'created_at';
            $cutoff = (string) $pullCp->last_synced_at;

            $this->renderProgressLine(
                'REC',
                $table,
                'Verifying orphan IDs',
                $idx,
                $totalInspect,
                $recStart,
                $idx + 1
            );

            try {
                // Solo verificar IDs con timestamp <= último PULL (registros ya sincronizados con la nube)
                $candidateIds = DB::table($table)
                    ->where($timeCol, '<=', $cutoff, 'and')
                    ->orderBy($pk, 'asc')
                    ->pluck($pk)
                    ->all();

                if (empty($candidateIds)) {
                    continue;
                }

                // Lotes de 400 IDs (~3-4 KB por petición, muy debajo del límite de 15 KB de Nginx)
                foreach (array_chunk($candidateIds, 400) as $idChunk) {
                    $res = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $table, $idChunk) {
                        return $this->httpClient($timeout)
                            ->withHeaders([
                                'X-Sync-Token' => $token,
                                'Accept' => 'application/json',
                            ])
                            ->post("{$cloudUrl}/api/sync/verify-ids", [
                                'table' => $table,
                                'ids' => $idChunk,
                            ]);
                    }, "RECONCILE {$table}");

                    if (in_array($res->status(), [404, 405], true)) {
                        $this->clearLiveLine();
                        return $totalPurged;
                    }

                    if (!$res->successful() || $res->json('success') !== true) {
                        break;
                    }

                    $missingIds = (array) $res->json('missing_ids', []);
                    if (empty($missingIds)) {
                        continue;
                    }

                    if ($dryRun) {
                        $totalPurged += count($missingIds);
                        continue;
                    }

                    DB::beginTransaction();
                    try {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                        SyncDeletionTracker::withoutTracking(function () use ($table, $pk, $missingIds, &$totalPurged): void {
                            $deleted = DB::table($table)->whereIn($pk, $missingIds)->delete();
                            $totalPurged += $deleted;
                        });
                        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                        DB::commit();
                    } catch (\Throwable $dbEx) {
                        try {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                        } catch (\Throwable $fkEx) {}
                        try {
                            DB::rollBack();
                        } catch (\Throwable $rbEx) {}
                    }
                }
            } catch (\Throwable $e) {
                $this->logSync("[RECONCILE-WARN] table={$table} err=" . $e->getMessage(), 'warning');
            }
        }

        $this->clearLiveLine();
        $recElapsed = $this->formatDuration(microtime(true) - $recStart);
        $tag = $dryRun ? '<fg=yellow>[SIM ]</>' : '<fg=green>[REC ]</>';
        $this->line("{$tag} op=RECONCILE_IDS inspected={$totalInspect} skipped_fast={$skippedFast} purged_orphan_local_rows={$totalPurged} elapsed={$recElapsed}");
        if ($totalPurged > 0) {
            $this->logSync("[RECONCILE-OK] inspected={$totalInspect} skipped={$skippedFast} purged={$totalPurged}");
        }

        return $totalPurged;
    }

    /**
     * Comprueba si la nube está disponible con tolerancia a picos de latencia y reintento breve.
     */
    protected function checkConnectivity(string $cloudUrl, string $token): bool
    {
        $pingTimeout = max(4, (int) config('sync.ping_timeout', 12));
        $maxRetries = max(0, (int) config('sync.ping_retries', 1));
        $connectTimeout = min($pingTimeout, 10);

        for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
            try {
                $response = $this->httpClient($pingTimeout, $connectTimeout)
                    ->withHeaders(['X-Sync-Token' => $token])
                    ->get("{$cloudUrl}/api/sync/ping");

                if ($response->successful() && ($response->json('success') === true)) {
                    return true;
                }
            } catch (\Throwable $e) {
                // Reintentar si quedan intentos disponibles
            }

            if ($attempt < $maxRetries) {
                $this->resetSharedHandler();
                sleep(2);
            }
        }

        return false;
    }

    /**
     * Envía un lote de registros asegurando que el tamaño del payload HTTP
     * nunca supere 15 KB (15,000 bytes) para evitar bloqueos del proxy Nginx en Neubox.
     */
    protected function postPushBatch(
        string $table,
        array $records,
        string $cloudUrl,
        string $token,
        int $timeout,
        bool $returnSnapshotHash = false
    ): array {
        $payload = [
            'table' => $table,
            'records' => $records,
        ];
        if ($returnSnapshotHash) {
            $payload['return_snapshot_hash'] = true;
        }
        $json = json_encode($payload);

        // Si el payload excede 15 KB y hay más de 1 registro, dividir recursivamente a la mitad
        if (strlen((string) $json) > 15000 && count($records) > 1) {
            $mid = (int) ceil(count($records) / 2);
            $part1 = array_slice($records, 0, $mid);
            $part2 = array_slice($records, $mid);

            $res1 = $this->postPushBatch($table, $part1, $cloudUrl, $token, $timeout, false);
            if (!$res1['success']) {
                return $res1;
            }
            $res2 = $this->postPushBatch($table, $part2, $cloudUrl, $token, $timeout, $returnSnapshotHash);
            return [
                'success' => $res2['success'],
                'processed' => $res1['processed'] + $res2['processed'],
                'rejected_deleted_ids' => array_merge($res1['rejected_deleted_ids'] ?? [], $res2['rejected_deleted_ids'] ?? []),
                'skipped_stale_ids' => array_merge($res1['skipped_stale_ids'] ?? [], $res2['skipped_stale_ids'] ?? []),
                'failed_count' => (int) ($res1['failed_count'] ?? 0) + (int) ($res2['failed_count'] ?? 0),
                'failed_ids' => array_merge($res1['failed_ids'] ?? [], $res2['failed_ids'] ?? []),
                'snapshot_hash' => $res2['snapshot_hash'] ?? null,
                'error' => $res2['error'] ?? null,
            ];
        }

        $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $payload) {
            return $this->httpClient($timeout)
                ->withHeaders([
                    'X-Sync-Token' => $token,
                    'Accept' => 'application/json',
                ])
                ->post("{$cloudUrl}/api/sync/push", $payload);
        }, "PUSH {$table}");

        if ($response->successful() && $response->json('success') === true) {
            $failedIds = (array) $response->json('failed_ids', []);
            return [
                'success' => true,
                'processed' => (int) ($response->json('processed') ?? count($records)),
                'rejected_deleted_ids' => (array) $response->json('rejected_deleted_ids', []),
                'skipped_stale_ids' => (array) $response->json('skipped_stale_ids', []),
                'failed_count' => (int) ($response->json('failed_count') ?? count($failedIds)),
                'failed_ids' => $failedIds,
                'snapshot_hash' => $response->json('snapshot_hash'),
            ];
        }

        $errorMsg = $response->json('message') ?? ('Error HTTP ' . $response->status());
        return [
            'success' => false,
            'processed' => 0,
            'rejected_deleted_ids' => [],
            'skipped_stale_ids' => [],
            'failed_count' => 0,
            'failed_ids' => [],
            'snapshot_hash' => null,
            'error' => $errorMsg,
        ];
    }

    /**
     * Sube registros modificados localmente hacia la nube (PUSH).
     */
    protected function syncPush(
        string $table,
        string $cloudUrl,
        string $token,
        bool $force,
        bool $dryRun,
        ?float $scanStartedAt = null,
        bool $alignPullCheckpoint = false
    ): int {
        $checkpoint = $this->getCheckpoint('push', $table);
        $lastSyncedAt = (!$force && $checkpoint) ? $checkpoint->last_synced_at : null;
        $lastSyncedId = (!$force && $checkpoint) ? $checkpoint->last_synced_id : null;
        $batchSize = (int) config('sync.batch_size', 40);

        $meta = $this->localSchema[$table] ?? null;
        $primaryKey = $meta ? $meta['primary_key'] : $this->getPrimaryKey($table);
        $hasUpdatedAt = $meta ? $meta['has_updated_at'] : Schema::hasColumn($table, 'updated_at');
        $hasCreatedAt = $meta ? $meta['has_created_at'] : Schema::hasColumn($table, 'created_at');
        $timeout = (int) config('sync.timeout', 90);
        $totalPushed = 0;
        $count = -1;
        $page = 0;
        $tableStart = microtime(true);
        $tableDesc = $this->describeTable($table);
        $totalToPush = null;
        $hadBatchFailure = false;
        $lastRemoteSnapshotHash = null;
        $justPulledForTable = $this->justPulledRows[$table] ?? [];

        // Optimización para tablas catálogo sin timestamps (ej. clases, procesos, maquinas):
        // Si tienen <= 3000 filas y su huella MD5 no cambió desde el último ciclo, omitir re-subida completa
        $currentLocalSnapshotHash = null;
        if (!$hasUpdatedAt && !$hasCreatedAt && !$force) {
            try {
                $totalLocal = DB::table($table)->count();
                if ($totalLocal === 0) {
                    return 0;
                }
                if ($totalLocal <= 3000) {
                    $allLocalRows = DB::table($table)->orderBy($primaryKey, 'asc')->get();
                    $currentLocalSnapshotHash = md5(json_encode($allLocalRows));
                    if (($this->snapshotHashes['push'][$table] ?? null) === $currentLocalSnapshotHash) {
                        return 0;
                    }
                    // Si sí cambió el catálogo, reiniciar recorrido desde 0 para sincronizar cualquier fila editada
                    $lastSyncedId = null;
                }
            } catch (\Throwable $e) {
            }
        }

        do {
            $page++;
            $query = DB::table($table);

            // Blindaje sync: en tablas *_pza con columna `estado`, solo subir piezas terminadas (estado = 2)
            // para evitar replicar borradores en captura (estado = 1) con medidas NULL hacia el servidor.
            $hasEstadoCol = $meta ? isset($meta['columns']['estado']) : Schema::hasColumn($table, 'estado');
            if (str_ends_with($table, '_pza') && $hasEstadoCol) {
                $query->where('estado', '=', 2, 'and');
            }

            if ($hasUpdatedAt) {
                if (!empty($lastSyncedAt)) {
                    $query->where(function ($q) use ($lastSyncedAt, $lastSyncedId, $primaryKey) {
                        $q->where('updated_at', '>', $lastSyncedAt);
                        if (!empty($lastSyncedId)) {
                            $q->orWhere(function ($q2) use ($lastSyncedAt, $lastSyncedId, $primaryKey) {
                                $q2->where('updated_at', '=', $lastSyncedAt)
                                   ->where($primaryKey, '>', $lastSyncedId);
                            });
                        }
                    });
                }
                $query->orderBy('updated_at', 'asc')
                      ->orderBy($primaryKey, 'asc');
            } elseif ($hasCreatedAt) {
                if (!empty($lastSyncedAt)) {
                    $query->where(function ($q) use ($lastSyncedAt, $lastSyncedId, $primaryKey) {
                        $q->where('created_at', '>', $lastSyncedAt);
                        if (!empty($lastSyncedId)) {
                            $q->orWhere(function ($q2) use ($lastSyncedAt, $lastSyncedId, $primaryKey) {
                                $q2->where('created_at', '=', $lastSyncedAt)
                                   ->where($primaryKey, '>', $lastSyncedId);
                            });
                        }
                    });
                }
                $query->orderBy('created_at', 'asc')
                      ->orderBy($primaryKey, 'asc');
            } else {
                // Para tablas sin timestamps (ej. clases, procesos, maquinas)
                if (!empty($lastSyncedId)) {
                    $query->where($primaryKey, '>', $lastSyncedId);
                }
                $query->orderBy($primaryKey, 'asc');
            }

            if ($page === 1) {
                $this->renderScanningLine('PUSH', $table, $tableDesc, $scanStartedAt);
            }

            $records = (clone $query)->limit($batchSize)->get();
            $count = $records->count();

            if ($count === 0) {
                if (!$hasUpdatedAt && !$hasCreatedAt) {
                    if ($currentLocalSnapshotHash !== null) {
                        $this->snapshotHashes['push'][$table] = $currentLocalSnapshotHash;
                        $this->snapshotHashesDirty = true;
                        if (!empty($lastSyncedId)) {
                            $this->updateCheckpoint('push', $table, null, null, 0, 'success');
                        }
                    }
                }
                break;
            }

            if ($page === 1) {
                if ($count >= $batchSize) {
                    try {
                        $totalToPush = (clone $query)->count();
                    } catch (\Throwable $e) {
                        $totalToPush = null;
                    }
                } else {
                    $totalToPush = $count;
                }
            }

            $this->renderProgressLine('PUSH', $table, $tableDesc, $totalPushed, $totalToPush, $tableStart, $page);

            if ($dryRun) {
                $totalPushed += $count;
                $this->renderProgressLine('PUSH', $table, $tableDesc . ' [DRY_RUN]', $totalPushed, $totalToPush, $tableStart, $page);
                if ($count < $batchSize) {
                    $this->renderCompletedTableLine('PUSH', $table, $tableDesc, $totalPushed, microtime(true) - $tableStart, true, $page);
                    break;
                }
                $lastRecord = $records->last();
                if ($hasUpdatedAt && isset($lastRecord->updated_at)) {
                    $lastSyncedAt = $lastRecord->updated_at;
                } elseif ($hasCreatedAt && isset($lastRecord->created_at)) {
                    $lastSyncedAt = $lastRecord->created_at;
                }
                if (isset($lastRecord->{$primaryKey})) {
                    $lastSyncedId = $lastRecord->{$primaryKey};
                }
                continue;
            }

            try {
                // Anti-Eco (PULL -> PUSH): omitir del envío HTTP filas recién descargadas de cPanel en este ciclo
                $recordsToSend = [];
                $timeCol = $hasUpdatedAt ? 'updated_at' : ($hasCreatedAt ? 'created_at' : null);
                foreach ($records as $recObj) {
                    $recArr = (array) $recObj;
                    if ($timeCol !== null && !empty($justPulledForTable) && isset($recArr[$primaryKey])) {
                        $pkStr = (string) $recArr[$primaryKey];
                        $rowTs = isset($recArr[$timeCol]) ? (string) $recArr[$timeCol] : '';
                        if (isset($justPulledForTable[$pkStr]) && $justPulledForTable[$pkStr] === $rowTs) {
                            continue;
                        }
                    }
                    $recordsToSend[] = $recObj;
                }

                // Si todo el lote eran filas recién bajadas por PULL, adelantar cursor push sin enviar eco a cPanel
                if (empty($recordsToSend)) {
                    $lastRecord = $records->last();
                    if ($hasUpdatedAt && isset($lastRecord->updated_at)) {
                        $lastSyncedAt = $lastRecord->updated_at;
                    } elseif ($hasCreatedAt && isset($lastRecord->created_at)) {
                        $lastSyncedAt = $lastRecord->created_at;
                    }
                    if (isset($lastRecord->{$primaryKey})) {
                        $lastSyncedId = $lastRecord->{$primaryKey};
                    }
                    $this->updateCheckpoint('push', $table, $lastSyncedAt, $lastSyncedId, 0, 'success');
                    if ($count < $batchSize) {
                        break;
                    }
                    continue;
                }

                $isFinalSnapshotBatch = (!$hasUpdatedAt && !$hasCreatedAt && $currentLocalSnapshotHash !== null && $count < $batchSize);
                $batchResult = $this->postPushBatch($table, $recordsToSend, $cloudUrl, $token, $timeout, $isFinalSnapshotBatch);

                if ($batchResult['success']) {
                    // Si cPanel rechazó IDs por haber sido eliminados allá, obedecer y eliminarlos en local de inmediato
                    $rejectedDeletedIds = $batchResult['rejected_deleted_ids'] ?? [];
                    if (!empty($rejectedDeletedIds)) {
                        try {
                            SyncDeletionTracker::withoutTracking(function () use ($table, $primaryKey, $rejectedDeletedIds): void {
                                DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                                DB::table($table)->whereIn($primaryKey, $rejectedDeletedIds)->delete();
                                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                            });
                            $this->logSync(
                                "[PUSH-OBEY-DEL] table={$table} purged_local_ids=" . count($rejectedDeletedIds) . ' (rejected by cloud tombstones)'
                            );
                        } catch (\Throwable $delEx) {
                            try {
                                DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                            } catch (\Throwable $fkEx) {}
                        }
                    }

                    // Blindaje contra omisión silenciosa ([PUSH-SKIP] en cPanel): no adelantar checkpoint sobre filas fallidas
                    $failedIds = $batchResult['failed_ids'] ?? [];
                    $failedCount = (int) ($batchResult['failed_count'] ?? count($failedIds));
                    if ($failedCount > 0) {
                        $hadBatchFailure = true;
                        $failedSet = array_flip(array_map('strval', $failedIds));
                        $safePrevRecord = null;
                        $succeededBeforeFail = 0;

                        foreach ($records as $recObj) {
                            $recPk = isset($recObj->{$primaryKey}) ? (string) $recObj->{$primaryKey} : '';
                            if ($recPk !== '' && isset($failedSet[$recPk])) {
                                break;
                            }
                            $safePrevRecord = $recObj;
                            $succeededBeforeFail++;
                        }

                        if ($safePrevRecord !== null) {
                            if ($hasUpdatedAt && isset($safePrevRecord->updated_at)) {
                                $lastSyncedAt = $safePrevRecord->updated_at;
                            } elseif ($hasCreatedAt && isset($safePrevRecord->created_at)) {
                                $lastSyncedAt = $safePrevRecord->created_at;
                            }
                            if (isset($safePrevRecord->{$primaryKey})) {
                                $lastSyncedId = $safePrevRecord->{$primaryKey};
                            }
                        }

                        $idsPreview = implode(',', array_slice(array_map('strval', $failedIds), 0, 10));
                        $errMsg = "cPanel omitió {$failedCount} registro(s) en PUSH (IDs: {$idsPreview})";
                        $this->clearLiveLine();
                        $this->line("<fg=yellow>[WARN]</> {$this->formatTableCounter()} op=PUSH table={$table} batch={$page} {$errMsg}");
                        $this->logSync("[PUSH-WARN] table={$table} batch={$page} {$errMsg}", 'warning');
                        $this->updateCheckpoint('push', $table, $lastSyncedAt, $lastSyncedId, $succeededBeforeFail, 'error', $errMsg);
                        break;
                    }

                    if (!empty($batchResult['snapshot_hash'])) {
                        $lastRemoteSnapshotHash = (string) $batchResult['snapshot_hash'];
                    }

                    $lastRecord = $records->last();

                    if ($hasUpdatedAt && isset($lastRecord->updated_at)) {
                        $lastSyncedAt = $lastRecord->updated_at;
                    } elseif ($hasCreatedAt && isset($lastRecord->created_at)) {
                        $lastSyncedAt = $lastRecord->created_at;
                    }
                    if (isset($lastRecord->{$primaryKey})) {
                        $lastSyncedId = $lastRecord->{$primaryKey};
                    }

                    $sentCount = count($recordsToSend);
                    $totalPushed += $sentCount;
                    $this->updateCheckpoint('push', $table, $lastSyncedAt, $lastSyncedId, $sentCount, 'success');
                    $this->renderProgressLine('PUSH', $table, $tableDesc, $totalPushed, $totalToPush, $tableStart, $page);

                    if ($count < $batchSize) {
                        $tableElapsed = microtime(true) - $tableStart;
                        $this->renderCompletedTableLine('PUSH', $table, $tableDesc, $totalPushed, $tableElapsed, false, $page);
                        $this->logSync(
                            "[PUSH-OK] {$this->formatTableCounter()} table={$table} module='{$tableDesc}' rows={$totalPushed} batches={$page} elapsed=" . $this->formatDuration($tableElapsed)
                        );
                        if (!$hasUpdatedAt && !$hasCreatedAt && $currentLocalSnapshotHash !== null) {
                            $this->snapshotHashes['push'][$table] = $currentLocalSnapshotHash;
                            $this->snapshotHashes['pull'][$table] = $lastRemoteSnapshotHash ?: $currentLocalSnapshotHash;
                            $this->snapshotHashesDirty = true;
                            $this->updateCheckpoint('push', $table, null, null, 0, 'success');
                        }
                        break;
                    }
                } else {
                    $hadBatchFailure = true;
                    $this->clearLiveLine();
                    $errorMsg = $batchResult['error'] ?? 'Unknown HTTP error';
                    $this->line("<fg=red>[ERR ]</> {$this->formatTableCounter()} op=PUSH table={$table} batch={$page} error=\"{$errorMsg}\"");
                    $this->logSync("[PUSH-ERR] table={$table} batch={$page} error={$errorMsg}", 'error');
                    $this->updateCheckpoint('push', $table, $lastSyncedAt, $lastSyncedId, 0, 'error', $errorMsg);
                    break;
                }
            } catch (\Throwable $e) {
                $hadBatchFailure = true;
                $this->clearLiveLine();
                $this->line("<fg=red>[EXCP]</> {$this->formatTableCounter()} op=PUSH table={$table} batch={$page} exception=\"" . $e->getMessage() . '"');
                $this->logSync("[PUSH-EXCP] table={$table} batch={$page} exception=" . $e->getMessage(), 'error');
                $this->updateCheckpoint('push', $table, $lastSyncedAt, $lastSyncedId, 0, 'error', $e->getMessage());
                break;
            }
        } while ($count >= $batchSize);

        // Anti-Eco (PUSH -> PULL): si subimos cambios limpios a cPanel en modo bidireccional,
        // adelantar el checkpoint de PULL para que /api/sync/changes no vuelva a descargar lo recién subido
        if (!$dryRun && !$hadBatchFailure && $totalPushed > 0 && $alignPullCheckpoint && ($hasUpdatedAt || $hasCreatedAt) && !empty($lastSyncedAt)) {
            $pullCp = $this->getCheckpoint('pull', $table);
            $curPullAt = $pullCp ? $pullCp->last_synced_at : null;
            $curPullId = $pullCp ? (isset($pullCp->last_synced_id) ? (int) $pullCp->last_synced_id : null) : null;
            $newPushId = is_numeric($lastSyncedId) ? (int) $lastSyncedId : null;

            if ($this->isCursorAhead((string) $lastSyncedAt, $newPushId, $curPullAt, $curPullId)) {
                $this->updateCheckpoint('pull', $table, (string) $lastSyncedAt, $newPushId, 0, 'success');
            }
        }

        // Si terminó el ciclo de una tabla sin timestamps por count === 0 tras páginas llenas, alinear ambos hashes
        if (!$dryRun && !$hadBatchFailure && $totalPushed > 0 && $count === 0 && !$hasUpdatedAt && !$hasCreatedAt && $currentLocalSnapshotHash !== null) {
            $this->snapshotHashes['push'][$table] = $currentLocalSnapshotHash;
            $this->snapshotHashes['pull'][$table] = $lastRemoteSnapshotHash ?: $currentLocalSnapshotHash;
            $this->snapshotHashesDirty = true;
        }

        if ($totalPushed > 0 && $count === 0) {
            $tableElapsed = microtime(true) - $tableStart;
            $this->renderCompletedTableLine('PUSH', $table, $tableDesc, $totalPushed, $tableElapsed, $dryRun, $page);
            $this->logSync(
                "[PUSH-OK] {$this->formatTableCounter()} table={$table} module='{$tableDesc}' rows={$totalPushed} batches={$page} elapsed=" . $this->formatDuration($tableElapsed)
            );
        }

        unset($this->justPulledRows[$table]);

        return $totalPushed;
    }

    /**
     * Descarga registros nuevos o modificados desde la nube (PULL).
     */
    protected function syncPull(string $table, string $cloudUrl, string $token, bool $force, bool $dryRun, ?float $scanStartedAt = null): int
    {
        $checkpoint = $this->getCheckpoint('pull', $table);
        $since = (!$force && $checkpoint) ? $checkpoint->last_synced_at : null;
        $lastId = (!$force && $checkpoint) ? $checkpoint->last_synced_id : null;
        $clientSnapshotHash = (!$force) ? ($this->snapshotHashes['pull'][$table] ?? null) : null;
        $batchSize = (int) config('sync.pull_batch_size', 500);
        $timeout = (int) config('sync.timeout', 90);
        $totalApplied = 0;
        $hasMore = false;
        $count = -1;
        $page = 0;
        $tableStart = microtime(true);
        $tableDesc = $this->describeTable($table);
        $totalRemotePending = null;

        $meta = $this->localSchema[$table] ?? null;
        $validColumns = $meta ? $meta['columns'] : array_flip(Schema::getColumnListing($table));

        do {
            $page++;
            $count = -1;
            if ($page === 1) {
                $this->renderScanningLine('PULL', $table, $tableDesc, $scanStartedAt);
            } else {
                $this->renderProgressLine('PULL', $table, $tableDesc, $totalApplied, $totalRemotePending, $tableStart, $page);
            }

            // Micro-respiro suave en descargas masivas (> 5 lotes) para no disparar anti-DDoS / Imunify360 en Neubox
            if ($page > 5) {
                usleep(60000);
            }

            try {
                $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $table, $since, $lastId, $clientSnapshotHash, $page, $batchSize) {
                    return $this->httpClient($timeout)
                        ->withHeaders([
                            'X-Sync-Token' => $token,
                            'Accept' => 'application/json',
                        ])
                        ->get("{$cloudUrl}/api/sync/pull", [
                            'table' => $table,
                            'since' => $since,
                            'last_id' => $lastId,
                            'snapshot_hash' => $clientSnapshotHash,
                            'with_total' => ($page === 1) ? 1 : 0,
                            'limit' => $batchSize,
                        ]);
                }, "PULL {$table} (batch #{$page})");

                if (!$response->successful() || $response->json('success') !== true) {
                    $errorMsg = (string) ($response->json('message') ?? ('HTTP ' . $response->status()));
                    if ($response->status() === 400 && str_contains($errorMsg, 'no está permitida o no existe')) {
                        // Tabla local temporal que no existe en la nube: omitir sin error ruidoso
                        break;
                    }
                    $this->clearLiveLine();
                    $this->line("<fg=red>[ERR ]</> {$this->formatTableCounter()} op=PULL table={$table} batch={$page} error=\"{$errorMsg}\"");
                    $this->logSync("[PULL-ERR] table={$table} batch={$page} error={$errorMsg}", 'error');
                    break;
                }

                $records = $response->json('records', []);
                $count = count($records);
                $isSnapshot = (bool) $response->json('is_snapshot', false);
                $remoteSnapshotHash = $response->json('snapshot_hash');

                if ($page === 1) {
                    $rawTotal = $response->json('total_pending');
                    if (is_numeric($rawTotal) && (int) $rawTotal > 0) {
                        $totalRemotePending = (int) $rawTotal;
                    }
                }

                if ($count === 0) {
                    if ($isSnapshot && !empty($remoteSnapshotHash) && $clientSnapshotHash !== $remoteSnapshotHash) {
                        $this->snapshotHashes['pull'][$table] = (string) $remoteSnapshotHash;
                        $this->snapshotHashesDirty = true;
                    }
                    break;
                }

                // Si el servidor remoto (versión previa) devolvió snapshot completo idéntico a nuestra huella local, omitir re-escritura en BD
                if ($isSnapshot && !$force) {
                    $computedRemoteHash = !empty($remoteSnapshotHash) ? (string) $remoteSnapshotHash : md5(json_encode($records));
                    if ($clientSnapshotHash !== null && hash_equals($clientSnapshotHash, $computedRemoteHash)) {
                        break;
                    }
                    $remoteSnapshotHash = $computedRemoteHash;
                }

                $hasMore = (bool) $response->json('has_more', false);
                if ($page === 1 && !$hasMore && $totalRemotePending === null) {
                    $totalRemotePending = $count;
                }

                $this->renderProgressLine('PULL', $table, $tableDesc, $totalApplied, $totalRemotePending, $tableStart, $page);

                if ($dryRun) {
                    $totalApplied += $count;
                    $since = $response->json('next_since');
                    $lastId = $response->json('next_id');
                    $this->renderProgressLine('PULL', $table, $tableDesc . ' [DRY_RUN]', $totalApplied, $totalRemotePending, $tableStart, $page);
                    if (!$hasMore) {
                        $this->renderCompletedTableLine('PULL', $table, $tableDesc, $totalApplied, microtime(true) - $tableStart, true, $page);
                    }
                    continue;
                }

                $primaryKey = $response->json('primary_key', $meta['primary_key'] ?? 'id');

                DB::beginTransaction();
                try {
                    DB::statement('SET FOREIGN_KEY_CHECKS=0;');
                    try {
                        DB::statement("SET SESSION sql_mode='NO_ENGINE_SUBSTITUTION';");
                    } catch (\Throwable $e) {}

                    $cleanRecords = [];
                    $pullTimeCol = ($meta && $meta['has_updated_at']) ? 'updated_at' : (($meta && $meta['has_created_at']) ? 'created_at' : null);
                    foreach ($records as $row) {
                        $row = (array) $row;
                        $cleanRow = array_intersect_key($row, $validColumns);
                        if (!empty($cleanRow)) {
                            $cleanRecords[] = $cleanRow;
                            if (!$isSnapshot && $pullTimeCol !== null && isset($cleanRow[$primaryKey])) {
                                $this->justPulledRows[$table][(string) $cleanRow[$primaryKey]] = isset($cleanRow[$pullTimeCol])
                                    ? (string) $cleanRow[$pullTimeCol]
                                    : '';
                            }
                        }
                    }

                    // Aplicar en micro-lotes de 100 con upsert de alta velocidad
                    foreach (array_chunk($cleanRecords, 100) as $chunk) {
                        $chunkHandled = false;
                        try {
                            $firstKeys = array_keys($chunk[0]);
                            $sameKeys = true;
                            foreach ($chunk as $item) {
                                if (array_keys($item) !== $firstKeys) {
                                    $sameKeys = false;
                                    break;
                                }
                            }

                            if ($sameKeys && in_array($primaryKey, $firstKeys, true)) {
                                DB::table($table)->upsert($chunk, [$primaryKey]);
                                $chunkHandled = true;
                            }
                        } catch (\Throwable $e) {
                            $chunkHandled = false;
                        }

                        if (!$chunkHandled) {
                            foreach ($chunk as $cleanRow) {
                                try {
                                    if (isset($cleanRow[$primaryKey]) && !empty($cleanRow[$primaryKey])) {
                                        $keyValue = $cleanRow[$primaryKey];
                                        DB::table($table)->updateOrInsert([$primaryKey => $keyValue], $cleanRow);
                                    } else {
                                        DB::table($table)->insert($cleanRow);
                                    }
                                } catch (\Throwable $rowEx) {
                                    // Auto-sanación ante colisión de índice único secundario (Error 1062)
                                    if (str_contains($rowEx->getMessage(), '1062 Duplicate entry')) {
                                        try {
                                            if (preg_match("/Duplicate entry '([^']+)' for key/i", $rowEx->getMessage(), $matches)) {
                                                $dupVal = $matches[1];
                                                foreach ($cleanRow as $col => $val) {
                                                    if (is_string($val) && (str_starts_with($val, $dupVal) || str_starts_with($dupVal, substr($val, 0, 50)))) {
                                                        DB::table($table)->where($col, '=', $val)->where($primaryKey, '!=', $cleanRow[$primaryKey] ?? 0)->delete();
                                                        break;
                                                    }
                                                }
                                            }
                                            if (isset($cleanRow[$primaryKey])) {
                                                DB::table($table)->updateOrInsert([$primaryKey => $cleanRow[$primaryKey]], $cleanRow);
                                            } else {
                                                DB::table($table)->insert($cleanRow);
                                            }
                                        } catch (\Throwable $retryEx) {
                                            $this->logSync("[PULL-SKIP] Registro omitido en '{$table}': " . $retryEx->getMessage(), 'warning');
                                        }
                                    } else {
                                        $this->logSync("[PULL-SKIP] Registro omitido en '{$table}': " . $rowEx->getMessage(), 'warning');
                                    }
                                }
                            }
                        }
                    }

                    // En tablas catálogo (snapshot completo de cPanel), purgar IDs locales que ya no existen en cPanel
                    if ($isSnapshot) {
                        $remoteIds = [];
                        foreach ($cleanRecords as $cr) {
                            if (isset($cr[$primaryKey])) {
                                $remoteIds[] = $cr[$primaryKey];
                            }
                        }

                        SyncDeletionTracker::withoutTracking(function () use ($table, $primaryKey, $remoteIds): void {
                            if (!empty($remoteIds)) {
                                DB::table($table)->whereNotIn($primaryKey, $remoteIds)->delete();
                            } else {
                                DB::table($table)->delete();
                            }
                        });
                    }

                    DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                    DB::commit();

                    $totalApplied += $count;
                    $since = $response->json('next_since');
                    $lastId = $response->json('next_id');

                    $this->updateCheckpoint('pull', $table, $since, $lastId, $count, 'success');

                    // Anti-Eco: si la tabla tiene timestamps y el checkpoint de push estaba vacío o detrás del punto recién bajado,
                    // y NO hay una ventana offline activa, alinear el cursor de push para no re-subir lo que acaba de bajar de cPanel
                    if (!$hasMore && !$isSnapshot && !empty($since) && !SyncDeletionTracker::isOfflineWindowActive()) {
                        $pushCp = $this->getCheckpoint('push', $table);
                        if ($pushCp === null || empty($pushCp->last_synced_at)) {
                            $this->updateCheckpoint('push', $table, $since, $lastId, 0, 'success');
                        }
                    }

                    if ($isSnapshot && !empty($remoteSnapshotHash)) {
                        $this->snapshotHashes['pull'][$table] = (string) $remoteSnapshotHash;
                        // Sincronizar huella local post-pull para evitar eco innecesario en el siguiente PUSH
                        try {
                            $localRowsAfterPull = DB::table($table)->orderBy($primaryKey, 'asc')->get();
                            $this->snapshotHashes['push'][$table] = md5(json_encode($localRowsAfterPull));
                        } catch (\Throwable $e) {
                        }
                        $this->snapshotHashesDirty = true;
                    }

                    if ($hasMore) {
                        $this->renderProgressLine('PULL', $table, $tableDesc, $totalApplied, $totalRemotePending, $tableStart, $page);
                    } else {
                        $tableElapsed = microtime(true) - $tableStart;
                        $this->renderCompletedTableLine('PULL', $table, $tableDesc, $totalApplied, $tableElapsed, false, $page);
                        $this->logSync(
                            "[PULL-OK] {$this->formatTableCounter()} table={$table} module='{$tableDesc}' rows={$totalApplied} batches={$page} elapsed=" . $this->formatDuration($tableElapsed)
                        );
                    }
                } catch (\Throwable $e) {
                    DB::statement('SET FOREIGN_KEY_CHECKS=1;');
                    DB::rollBack();
                    $this->clearLiveLine();
                    $this->line("<fg=red>[ERR ]</> {$this->formatTableCounter()} op=PULL_UPSERT table={$table} batch={$page} error=\"" . $e->getMessage() . '"');
                    $this->logSync("[PULL-DB-ERR] table={$table} batch={$page} error=" . $e->getMessage(), 'error');
                    $this->updateCheckpoint('pull', $table, $since, $lastId, 0, 'error', $e->getMessage());
                    break;
                }
            } catch (\Throwable $e) {
                $this->clearLiveLine();
                $this->line("<fg=red>[EXCP]</> {$this->formatTableCounter()} op=PULL_NET table={$table} batch={$page} exception=\"" . $e->getMessage() . '"');
                $this->logSync("[PULL-EXCP] table={$table} batch={$page} exception=" . $e->getMessage(), 'error');
                break;
            }
        } while ($hasMore);

        if ($totalApplied > 0 && $count === 0) {
            $tableElapsed = microtime(true) - $tableStart;
            $this->renderCompletedTableLine('PULL', $table, $tableDesc, $totalApplied, $tableElapsed, $dryRun, $page);
            $this->logSync(
                "[PULL-OK] {$this->formatTableCounter()} table={$table} module='{$tableDesc}' rows={$totalApplied} batches={$page} elapsed=" . $this->formatDuration($tableElapsed)
            );
        }

        return $totalApplied;
    }

    /**
     * Compara dos cursores (timestamp, id) y retorna true si el nuevo cursor está estrictamente adelantado.
     */
    protected function isCursorAhead(?string $newAt, ?int $newId, ?string $oldAt, ?int $oldId): bool
    {
        if (empty($newAt)) {
            return false;
        }
        if (empty($oldAt)) {
            return true;
        }

        $newTs = strtotime($newAt);
        $oldTs = strtotime($oldAt);
        if ($newTs !== false && $oldTs !== false) {
            if ($newTs > $oldTs) {
                return true;
            }
            if ($newTs < $oldTs) {
                return false;
            }
            return ($newId ?? 0) > ($oldId ?? 0);
        }

        $cmp = strcmp($newAt, $oldAt);
        if ($cmp > 0) {
            return true;
        }
        if ($cmp < 0) {
            return false;
        }

        return ($newId ?? 0) > ($oldId ?? 0);
    }

    /**
     * Obtiene el checkpoint de sincronización desde la caché precargada en memoria.
     */
    protected function getCheckpoint(string $channel, string $table): ?object
    {
        if (!$this->hasCheckpointsTable) {
            return null;
        }

        return $this->checkpointsCache["{$channel}:{$table}"] ?? null;
    }

    /**
     * Actualiza o crea el checkpoint en la base de datos local y sincroniza la caché en memoria.
     */
    protected function updateCheckpoint(
        string $channel,
        string $table,
        ?string $lastSyncedAt,
        ?int $lastSyncedId,
        int $recordsCount,
        string $status,
        ?string $lastError = null
    ): void {
        if (!$this->hasCheckpointsTable) {
            return;
        }

        $cacheKey = "{$channel}:{$table}";
        $existing = $this->checkpointsCache[$cacheKey] ?? null;
        $newCount = ($existing ? (int) $existing->records_count : 0) + $recordsCount;
        $now = now();

        DB::table('sync_checkpoints')->updateOrInsert(
            [
                'channel' => $channel,
                'table_name' => $table,
            ],
            [
                'last_synced_at' => $lastSyncedAt,
                'last_synced_id' => $lastSyncedId,
                'records_count' => $newCount,
                'status' => $status,
                'last_error' => $lastError,
                'updated_at' => $now,
            ]
        );

        $this->checkpointsCache[$cacheKey] = (object) [
            'channel' => $channel,
            'table_name' => $table,
            'last_synced_at' => $lastSyncedAt,
            'last_synced_id' => $lastSyncedId,
            'records_count' => $newCount,
            'status' => $status,
            'last_error' => $lastError,
            'updated_at' => $now,
        ];
    }

    /**
     * Determina la clave primaria de la tabla usando el esquema en memoria o consulta directa.
     */
    protected function getPrimaryKey(string $table): string
    {
        if (isset($this->localSchema[$table]['primary_key'])) {
            return $this->localSchema[$table]['primary_key'];
        }

        return $this->queryPrimaryKey($table);
    }

    protected function queryPrimaryKey(string $table): string
    {
        try {
            $keys = DB::select("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'");
            if (!empty($keys) && isset($keys[0]->Column_name)) {
                return $keys[0]->Column_name;
            }
        } catch (\Throwable $e) {
        }

        return 'id';
    }

    /**
     * Retorna todas las tablas sincronizables ordenadas aprovechando el esquema en memoria.
     */
    protected function getSyncableTables(): array
    {
        if (!empty($this->localSchema)) {
            $ignored = config('sync.ignore_tables', []);
            $priority = config('sync.priority_tables', []);

            $dbTables = [];
            foreach (array_keys($this->localSchema) as $tableName) {
                if (!in_array($tableName, $ignored, true)) {
                    $dbTables[] = $tableName;
                }
            }

            $ordered = [];
            foreach ($priority as $pTable) {
                if (in_array($pTable, $dbTables, true)) {
                    $ordered[] = $pTable;
                }
            }

            $remaining = array_diff($dbTables, $ordered);
            sort($remaining);

            return array_merge($ordered, $remaining);
        }

        return $this->getSyncableTablesFallback();
    }

    /**
     * Fallback clásico mediante SHOW TABLES si information_schema no estuvo disponible.
     */
    protected function getSyncableTablesFallback(): array
    {
        $ignored = config('sync.ignore_tables', []);
        $priority = config('sync.priority_tables', []);

        $dbTables = [];
        try {
            $rawTables = DB::select('SHOW TABLES');
            $dbName = DB::getDatabaseName();
            $property = 'Tables_in_' . $dbName;

            foreach ($rawTables as $row) {
                $tableName = $row->{$property} ?? array_values((array) $row)[0] ?? null;
                if ($tableName && !in_array($tableName, $ignored, true)) {
                    $dbTables[] = $tableName;
                }
            }
        } catch (\Throwable $e) {
            $dbTables = $priority;
        }

        $ordered = [];
        foreach ($priority as $pTable) {
            if (in_array($pTable, $dbTables, true)) {
                $ordered[] = $pTable;
            }
        }

        $remaining = array_diff($dbTables, $ordered);
        sort($remaining);

        return array_merge($ordered, $remaining);
    }

    /**
     * Sincroniza los archivos físicos de DOCUMENTACION_GIS usando 3-Way Manifest (baseline vs cPanel vs local).
     * - Si un archivo existía en el baseline, sigue en local pero ya NO está en cPanel -> FUE ELIMINADO EN CPANEL:
     *   se mueve a la papelera segura local (DOCUMENTACION_GIS_TRASH, retención 7 días) y JAMÁS se re-sube.
     * - Si un archivo es nuevo en local (NO estaba en baseline ni en cPanel) -> PUSH a cPanel.
     * - En conflicto (cambió en ambos lados) -> GANA CPANEL (Cloud-First) y respalda copia local en DOCUMENTACION_GIS_CONFLICTS.
     */
    protected function syncPhysicalFiles(string $cloudUrl, string $token, string $direction, bool $dryRun): array
    {
        $baseRelative = (string) config('sync.files_relative_dir', 'DOCUMENTACION_GIS');
        $baseDir = storage_path('app/' . $baseRelative);
        $trashDir = storage_path('app/' . (string) config('sync.files_trash_relative_dir', 'DOCUMENTACION_GIS_TRASH'));
        $conflictsDir = storage_path('app/' . (string) config('sync.files_conflicts_relative_dir', 'DOCUMENTACION_GIS_CONFLICTS'));
        $baselinePath = storage_path('app/sync_files_baseline.json');

        if (!is_dir($baseDir)) {
            @mkdir($baseDir, 0755, true);
        }

        $pulled = 0;
        $pushed = 0;
        $trashed = 0;
        $bytesMoved = 0;
        $timeout = (int) config('sync.timeout', 90);

        // Cargar baseline previo (estado conocido en el último ciclo sincronizado)
        $baselineFiles = [];
        $hasBaseline = is_file($baselinePath);
        if ($hasBaseline) {
            $decoded = json_decode((string) @file_get_contents($baselinePath), true);
            if (is_array($decoded)) {
                $baselineFiles = $decoded;
            }
        }
        $baselineByLower = [];
        foreach ($baselineFiles as $bPath => $bInfo) {
            $baselineByLower[mb_strtolower((string) $bPath)] = $bInfo;
        }

        try {
            $this->renderLiveLine('[FS  ] GET /api/sync/files/manifest (fetching remote file index)...');
            $response = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl) {
                return $this->httpClient($timeout)
                    ->withHeaders(['X-Sync-Token' => $token])
                    ->get("{$cloudUrl}/api/sync/files/manifest");
            }, 'FS_MANIFEST');
            $this->clearLiveLine();

            if (!$response->successful() || $response->json('success') !== true) {
                $this->line('<fg=yellow>[WARN]</> fs_manifest_unavailable status=HTTP_' . $response->status());
                return ['pulled' => 0, 'pushed' => 0, 'bytes' => 0];
            }

            $rawCloudFiles = $response->json('files', []);
            $cloudFiles = [];
            foreach ($rawCloudFiles as $cf) {
                $cloudFiles[$cf['path']] = $cf;
            }

            $this->renderLiveLine('[FS  ] Scanning local filesystem tree storage/app/' . $baseRelative . ' ...');
            $localFiles = $this->getLocalFilesManifest($baseDir);
            $this->clearLiveLine();

            // Mapas case-insensitive para evitar falsos positivos entre Linux (cPanel) y Windows (NTFS)
            $localByLower = [];
            foreach ($localFiles as $lPath => $lInfo) {
                $localByLower[mb_strtolower($lPath)] = $lInfo;
            }
            $cloudByLower = [];
            foreach ($cloudFiles as $cPath => $cInfo) {
                $cloudByLower[mb_strtolower($cPath)] = $cInfo;
            }

            $pullQueue = [];
            $pushQueue = [];
            $trashQueue = [];
            $conflictPaths = [];
            $conflictArchivedCount = 0;
            $conflictArchiveCap = 50;
            $conflictCapWarned = false;

            // 1. Evaluar archivos presentes en cPanel (Autoridad Cloud-First)
            $mtimeTolerance = 2;
            if (in_array($direction, ['pull', 'both'], true)) {
                foreach ($cloudFiles as $path => $cloudInfo) {
                    $lower = mb_strtolower($path);
                    $localMatch = $localFiles[$path] ?? $localByLower[$lower] ?? null;
                    $baseMatch = $baselineFiles[$path] ?? $baselineByLower[$lower] ?? null;

                    if ($localMatch === null) {
                        // Nuevo en cPanel (o borrado localmente mientras cPanel lo tiene vivo -> gana cPanel)
                        $pullQueue[$path] = $cloudInfo;
                    } else {
                        $cloudChanged = ($baseMatch === null)
                            || ((int) $cloudInfo['size'] !== (int) ($baseMatch['size'] ?? -1))
                            || ((int) $cloudInfo['mtime'] > (int) ($baseMatch['mtime'] ?? 0));
                        $localChanged = ($baseMatch !== null)
                            && (((int) $localMatch['size'] !== (int) ($baseMatch['size'] ?? -1))
                                || ((int) $localMatch['mtime'] > (int) ($baseMatch['mtime'] ?? 0)));

                        $diffSize = (int) $cloudInfo['size'] !== (int) $localMatch['size'];
                        $diffMtimeSignificant = abs((int) $cloudInfo['mtime'] - (int) $localMatch['mtime']) > $mtimeTolerance;

                        if ($cloudChanged && $localChanged && ($diffSize || $diffMtimeSignificant)) {
                            // Conflicto real (cambió en ambos lados) -> Gana cPanel, respaldamos copia local
                            $conflictPaths[$path] = $localMatch['path'];
                            $pullQueue[$path] = $cloudInfo;
                        } elseif (((int) $cloudInfo['mtime'] > (int) $localMatch['mtime'] && $diffSize)
                            || ($cloudChanged && (int) $cloudInfo['mtime'] > ((int) $localMatch['mtime'] + $mtimeTolerance))) {
                            $pullQueue[$path] = $cloudInfo;
                        }
                    }
                }
            }

            // 2. Evaluar archivos presentes en Local (distinguir Nuevo en Local vs Eliminado en cPanel)
            foreach ($localFiles as $path => $localInfo) {
                $lower = mb_strtolower($path);
                $cloudMatch = $cloudFiles[$path] ?? $cloudByLower[$lower] ?? null;
                $baseMatch = $baselineFiles[$path] ?? $baselineByLower[$lower] ?? null;

                if ($cloudMatch === null) {
                    if ($hasBaseline && $baseMatch !== null) {
                        // Estaba en baseline, sigue en local, pero YA NO está en cPanel -> ELIMINADO EN CPANEL
                        if (in_array($direction, ['pull', 'both'], true)) {
                            $trashQueue[$path] = $localInfo;
                        }
                    } elseif (in_array($direction, ['push', 'both'], true)) {
                        // No existía en baseline ni en cPanel -> NUEVO EN LOCAL
                        $pushQueue[$path] = $localInfo;
                    }
                } elseif (in_array($direction, ['push', 'both'], true)) {
                    // Existe en ambos: solo hacer PUSH si NO está en pullQueue y local es más reciente (distinto tamaño o mtime > +2s con cambio vs baseline)
                    if (!isset($pullQueue[$path]) && !isset($pullQueue[$cloudMatch['path'] ?? $path])) {
                        $localChanged = ($baseMatch !== null)
                            && (((int) $localInfo['size'] !== (int) ($baseMatch['size'] ?? -1))
                                || ((int) $localInfo['mtime'] > (int) ($baseMatch['mtime'] ?? 0)));
                        $diffSize = (int) $localInfo['size'] !== (int) $cloudMatch['size'];

                        if (((int) $localInfo['mtime'] > (int) $cloudMatch['mtime'] && $diffSize)
                            || ($localChanged && (int) $localInfo['mtime'] > ((int) $cloudMatch['mtime'] + $mtimeTolerance))) {
                            $pushQueue[$path] = $localInfo;
                        }
                    }
                }
            }

            $this->line(
                '<fg=green>[FS  ]</> root=' . $baseRelative
                . '  cloud_files=' . number_format(count($cloudFiles))
                . '  local_files=' . number_format(count($localFiles))
                . '  pull=' . count($pullQueue)
                . '  push=' . count($pushQueue)
                . '  trash_obey=' . count($trashQueue)
            );

            // 2.5 TRASH: Obedecer eliminaciones de cPanel moviendo archivos locales a papelera segura (7 días)
            if (!empty($trashQueue)) {
                foreach ($trashQueue as $path => $localInfo) {
                    if ($dryRun) {
                        $trashed++;
                        continue;
                    }

                    $srcPath = "{$baseDir}/{$path}";
                    $dstTrash = "{$trashDir}/{$path}";
                    if (is_file($srcPath)) {
                        $dstTrashDir = dirname($dstTrash);
                        if (!is_dir($dstTrashDir)) {
                            @mkdir($dstTrashDir, 0755, true);
                        }
                        if (@rename($srcPath, $dstTrash)) {
                            @touch($dstTrash);
                            $trashed++;
                            $relStorage = "{$baseRelative}/{$path}";
                            if (str_starts_with($path, 'DIBUJOS_MAQUINADOS/')) {
                                \App\Console\Commands\SyncMaquinadosDocs::syncSingleFile($relStorage, 'dibujo', 'delete');
                            } elseif (str_starts_with($path, 'AYUDAS_MAQUINADOS/')) {
                                \App\Console\Commands\SyncMaquinadosDocs::syncSingleFile($relStorage, 'ayuda', 'delete');
                            }
                        }
                    }
                }
                if ($trashed > 0) {
                    $tag = $dryRun ? '<fg=yellow>[SIM ]</>' : '<fg=yellow>[FS  ]</>';
                    $this->line("{$tag} op=FS_TRASH_OBEY moved_to_trash={$trashed} (deleted on cloud)");
                    $this->logSync("[FS-TRASH-OBEY] moved={$trashed}");
                }
            }

            // 3. PULL: Descargar cola de archivos nuevos/actualizados (respaldando conflictos locales si aplica)
            if (!empty($pullQueue)) {
                $totalPullFiles = count($pullQueue);
                $pullStart = microtime(true);
                $idx = 0;

                foreach ($pullQueue as $path => $cloudInfo) {
                    $idx++;
                    $shortFile = basename($path);
                    $this->renderProgressLine('FS_PULL', $shortFile, 'Downloading binary stream', $idx - 1, $totalPullFiles, $pullStart, $idx);

                    if ($dryRun) {
                        $pulled++;
                        $bytesMoved += (int) ($cloudInfo['size'] ?? 0);
                        continue;
                    }

                    // Si hubo conflicto, respaldar la versión local antes de sobreescribir (con circuit breaker de máx. 50 por corrida)
                    if (isset($conflictPaths[$path])) {
                        if ($conflictArchivedCount < $conflictArchiveCap) {
                            $localOrig = "{$baseDir}/" . $conflictPaths[$path];
                            if (is_file($localOrig)) {
                                $conflictDest = "{$conflictsDir}/" . date('Ymd_His') . '_' . $conflictPaths[$path];
                                $cDir = dirname($conflictDest);
                                if (!is_dir($cDir)) {
                                    @mkdir($cDir, 0755, true);
                                }
                                @copy($localOrig, $conflictDest);
                                $conflictArchivedCount++;
                                $this->logSync("[FS-CONFLICT] Cloud won for '{$path}'; local copy archived at '{$conflictDest}'", 'warning');
                            }
                        } elseif (!$conflictCapWarned) {
                            $conflictCapWarned = true;
                            $this->logSync("[FS-CONFLICT-CAP] Se alcanzó el límite de {$conflictArchiveCap} respaldos de conflicto en esta corrida; omitiendo respaldos adicionales para proteger el disco.", 'error');
                        }
                    }

                    $downRes = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $path) {
                        return $this->httpClient($timeout)
                            ->withHeaders(['X-Sync-Token' => $token])
                            ->get("{$cloudUrl}/api/sync/files/download", ['path' => $path]);
                    }, "FS_PULL {$shortFile}");

                    if ($downRes->successful()) {
                        $destPath = "{$baseDir}/{$path}";
                        $destDir = dirname($destPath);
                        if (!is_dir($destDir)) {
                            @mkdir($destDir, 0755, true);
                        }

                        try {
                            // En Windows/NTFS, quitar atributo Read-Only si el archivo ya existe antes de sobrescribir
                            if (file_exists($destPath) && !is_writable($destPath)) {
                                @chmod($destPath, 0666);
                            }

                            $written = @file_put_contents($destPath, $downRes->body());
                            if ($written === false) {
                                // Fallback atómico si el archivo estaba bloqueado momentáneamente
                                $tmpPath = $destPath . '.sync_tmp';
                                if (@file_put_contents($tmpPath, $downRes->body()) !== false) {
                                    @chmod($destPath, 0666);
                                    if (!@rename($tmpPath, $destPath)) {
                                        @unlink($tmpPath);
                                        throw new \RuntimeException("Permission denied writing '{$path}' (archivo en uso o sin permisos)");
                                    }
                                } else {
                                    throw new \RuntimeException("Permission denied writing '{$path}' (archivo en uso o sin permisos)");
                                }
                            }

                            if (isset($cloudInfo['mtime'])) {
                                @touch($destPath, (int) $cloudInfo['mtime']);
                            }

                            $relStorage = "{$baseRelative}/{$path}";
                            if (str_starts_with($path, 'DIBUJOS_MAQUINADOS/')) {
                                \App\Console\Commands\SyncMaquinadosDocs::syncSingleFile($relStorage, 'dibujo', 'upsert');
                            } elseif (str_starts_with($path, 'AYUDAS_MAQUINADOS/')) {
                                \App\Console\Commands\SyncMaquinadosDocs::syncSingleFile($relStorage, 'ayuda', 'upsert');
                            }

                            $pulled++;
                            $bytesMoved += (int) ($cloudInfo['size'] ?? 0);
                        } catch (\Throwable $fileEx) {
                            $this->clearLiveLine();
                            $this->line("<fg=yellow>[WARN]</> op=FS_PULL_SKIP path=\"{$path}\" reason=\"" . $fileEx->getMessage() . '"');
                            $this->logSync("[FS-PULL-SKIP] path={$path} err=" . $fileEx->getMessage(), 'warning');
                        }
                    } else {
                        $this->clearLiveLine();
                        $this->line("<fg=red>[ERR ]</> op=FS_PULL path=\"{$path}\" status=HTTP_" . $downRes->status());
                    }
                }

                $this->clearLiveLine();
                $this->line(
                    "<fg=green>[OK  ]</> op=FS_PULL  files={$pulled}/{$totalPullFiles}  elapsed="
                    . $this->formatDuration(microtime(true) - $pullStart)
                );
            }

            // 4. PUSH: Subir cola de archivos locales genuinamente nuevos o actualizados
            if (!empty($pushQueue)) {
                $totalPushFiles = count($pushQueue);
                $pushStart = microtime(true);
                $idx = 0;

                foreach ($pushQueue as $path => $localInfo) {
                    $idx++;
                    $shortFile = basename($path);
                    $this->renderProgressLine('FS_PUSH', $shortFile, 'Uploading multipart stream', $idx - 1, $totalPushFiles, $pushStart, $idx);

                    if ($dryRun) {
                        $pushed++;
                        $bytesMoved += (int) ($localInfo['size'] ?? 0);
                        continue;
                    }

                    $sourcePath = "{$baseDir}/{$path}";
                    if (file_exists($sourcePath)) {
                        $upRes = $this->sendWithResilience(function () use ($timeout, $token, $cloudUrl, $sourcePath, $path, $localInfo) {
                            return $this->httpClient($timeout)
                                ->withHeaders(['X-Sync-Token' => $token])
                                ->attach('file', file_get_contents($sourcePath), basename($sourcePath))
                                ->post("{$cloudUrl}/api/sync/files/upload", [
                                    'path' => $path,
                                    'mtime' => $localInfo['mtime'],
                                ]);
                        }, "FS_PUSH {$shortFile}");

                        if ($upRes->successful() && $upRes->json('success') === true) {
                            $pushed++;
                            $bytesMoved += (int) ($localInfo['size'] ?? 0);
                        } else {
                            $this->clearLiveLine();
                            $this->line("<fg=red>[ERR ]</> op=FS_PUSH path=\"{$path}\" status=HTTP_" . $upRes->status());
                        }
                    }
                }

                $this->clearLiveLine();
                $this->line(
                    "<fg=green>[OK  ]</> op=FS_PUSH  files={$pushed}/{$totalPushFiles}  elapsed="
                    . $this->formatDuration(microtime(true) - $pushStart)
                );
            }

            // 5. Actualizar baseline post-sincronización y purgar papelera/conflictos vencidos (> 7 días)
            if (!$dryRun) {
                $newBaseline = $this->getLocalFilesManifest($baseDir);
                @file_put_contents($baselinePath, json_encode($newBaseline, JSON_PRETTY_PRINT), LOCK_EX);
                $this->purgeExpiredTrashFiles($trashDir, (int) config('sync.trash_retention_days', 7));
                $this->purgeExpiredTrashFiles($conflictsDir, (int) config('sync.conflicts_retention_days', 7));
            }
        } catch (\Throwable $e) {
            $this->clearLiveLine();
            $this->line('<fg=red>[EXCP]</> op=FS_SYNC exception="' . $e->getMessage() . '"');
            $this->logSync('[FS-EXCP] exception=' . $e->getMessage(), 'error');
        }

        return ['pulled' => $pulled, 'pushed' => $pushed, 'trashed' => $trashed, 'bytes' => $bytesMoved];
    }

    /**
     * Purga archivos de la papelera segura que excedan los días de retención configurados.
     */
    protected function purgeExpiredTrashFiles(string $trashDir, int $retentionDays): void
    {
        if ($retentionDays <= 0 || !is_dir($trashDir)) {
            return;
        }

        $cutoff = time() - ($retentionDays * 86400);
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($trashDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isFile() && $item->getMTime() < $cutoff) {
                    @unlink($item->getPathname());
                } elseif ($item->isDir()) {
                    @rmdir($item->getPathname());
                }
            }
        } catch (\Throwable $e) {
        }
    }

    /**
     * Escanea el directorio local de almacenamiento y genera el manifiesto.
     */
    protected function getLocalFilesManifest(string $baseDir): array
    {
        $manifest = [];
        if (!is_dir($baseDir)) {
            return $manifest;
        }

        $allowedExtensions = config('sync.allowed_file_extensions', ['pdf', 'png', 'jpg', 'jpeg', 'dwg', 'dxf']);

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS)
            );

            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $ext = strtolower($fileInfo->getExtension());
                    if (!in_array($ext, $allowedExtensions, true)) {
                        continue;
                    }

                    $absolutePath = str_replace('\\', '/', $fileInfo->getRealPath());
                    $normalizedBase = str_replace('\\', '/', $baseDir);
                    $relative = ltrim(substr($absolutePath, strlen($normalizedBase)), '/');

                    $manifest[$relative] = [
                        'path' => $relative,
                        'size' => $fileInfo->getSize(),
                        'mtime' => $fileInfo->getMTime(),
                    ];
                }
            }
        } catch (\Throwable $e) {
        }

        return $manifest;
    }

    /**
     * Inicializa el soporte ANSI/VT100 en consolas interactivas (Windows PowerShell / Terminal)
     * y lo desactiva automáticamente cuando el comando corre en segundo plano vía Cron hacia sync.log.
     */
    protected function initInteractiveTerminal(): void
    {
        $isTty = false;
        if (defined('STDOUT')) {
            if (function_exists('stream_isatty')) {
                $isTty = @stream_isatty(STDOUT);
            }
            if ($isTty && function_exists('sapi_windows_vt100_support')) {
                @sapi_windows_vt100_support(STDOUT, true);
            }
        }

        $this->interactiveUi = $isTty && $this->output->isDecorated();

        try {
            $term = new \Symfony\Component\Console\Terminal();
            $w = $term->getWidth();
            $this->terminalWidth = ($w >= 60) ? $w : 96;
        } catch (\Throwable $e) {
            $this->terminalWidth = 96;
        }
    }

    /**
     * Formatea el indicador de tabla actual ej: [018/135].
     */
    protected function formatTableCounter(): string
    {
        if ($this->totalTablesCount <= 0 || $this->currentTableIndex <= 0) {
            return '';
        }

        $pad = max(2, strlen((string) $this->totalTablesCount));
        $cur = str_pad((string) $this->currentTableIndex, $pad, '0', STR_PAD_LEFT);
        $tot = str_pad((string) $this->totalTablesCount, $pad, '0', STR_PAD_LEFT);

        return "[{$cur}/{$tot}]";
    }

    /**
     * Muestra una línea efímera en la misma fila de la terminal sin ensuciar logs de Cron.
     */
    protected function renderLiveLine(string $text): void
    {
        if (!$this->interactiveUi) {
            return;
        }

        $frames = ['|', '/', '-', '\\'];
        $frame = $frames[$this->spinnerTick % count($frames)];
        $this->spinnerTick++;

        $this->output->write("\r\033[2K\033[36m[{$frame}]\033[0m {$text}");
    }

    /**
     * Muestra progreso global [SCAN 088/139] [#########...] 63% ajustado al ancho real de la consola para evitar saltos de línea.
     */
    protected function renderScanningLine(string $dir, string $table, string $desc, ?float $scanStartedAt = null): void
    {
        if (!$this->interactiveUi) {
            return;
        }

        $counter = $this->formatTableCounter();
        $barWidth = 12;

        if ($this->totalTablesCount > 1 && $this->currentTableIndex > 0) {
            $ratio = max(0.0, min(1.0, $this->currentTableIndex / $this->totalTablesCount));
            $pct = str_pad((int) round($ratio * 100) . '%', 4, ' ', STR_PAD_LEFT);
            $filled = (int) round($ratio * $barWidth);
            $empty = max(0, $barWidth - $filled);
            $bar = "\033[36m" . str_repeat('#', $filled) . "\033[90m" . str_repeat('.', $empty) . "\033[0m";

            $etaInfo = '';
            if ($scanStartedAt !== null && $this->currentTableIndex > 2) {
                $elapsed = max(0.01, microtime(true) - $scanStartedAt);
                $tblPerSec = $this->currentTableIndex / $elapsed;
                $remTbl = max(0, $this->totalTablesCount - $this->currentTableIndex);
                if ($tblPerSec > 0.05 && $remTbl > 0) {
                    $etaSec = (int) round($remTbl / $tblPerSec);
                    $etaInfo = ' | ' . number_format($tblPerSec, 1) . 't/s | eta=' . $this->formatDuration((float) $etaSec);
                }
            }

            $maxTblLen = max(12, min(24, $this->terminalWidth - 56));
            $shortTbl = mb_strlen($table) > $maxTblLen ? mb_substr($table, 0, $maxTblLen - 2) . '..' : $table;
            $this->output->write(
                "\r\033[2K\033[90m[SCAN]\033[0m {$counter} [{$bar}] \033[33m{$pct}\033[0m {$dir} \033[37m{$shortTbl}\033[0m\033[90m{$etaInfo}\033[0m"
            );
            return;
        }

        $this->renderLiveLine("\033[90m{$counter} {$dir}_CHECK\033[0m \033[37m{$table}\033[0m");
    }

    /**
     * Renderiza telemetría compacta que nunca excede el ancho de la ventana (evita que \r deje renglones repetidos):
     * [PULL] [025/138] piezas           [######......]  46% 52,000/114,142 | 924r/s | eta=1m 7s
     */
    protected function renderProgressLine(
        string $actionLabel,
        string $subject,
        string $description,
        int $current,
        ?int $total,
        float $startedAt,
        int $batchPage = 1
    ): void {
        if (!$this->interactiveUi) {
            return;
        }

        $this->spinnerTick++;
        $elapsed = max(0.001, microtime(true) - $startedAt);
        $rate = ($current > 0 && $elapsed >= 0.15) ? (int) round($current / $elapsed) : 0;
        $rateStr = $rate > 0 ? number_format($rate) . 'r/s' : 'init';
        $counter = $this->formatTableCounter();
        $counterPart = $counter !== '' ? " {$counter}" : '';
        $barWidth = 12;

        $tag = str_pad(substr($actionLabel, 0, 4), 4, ' ', STR_PAD_RIGHT);
        $subjMax = $this->terminalWidth < 95 ? 14 : 18;
        $shortSubj = str_pad(
            mb_strlen($subject) > $subjMax ? mb_substr($subject, 0, $subjMax - 2) . '..' : $subject,
            $subjMax,
            ' ',
            STR_PAD_RIGHT
        );

        if ($total !== null && $total > 0) {
            $effectiveCurrent = min($current, $total);
            $ratio = max(0.0, min(1.0, $effectiveCurrent / $total));
            $pct = (int) round($ratio * 100);
            $filled = (int) round($ratio * $barWidth);
            $empty = max(0, $barWidth - $filled);

            $bar = "\033[32m" . str_repeat('#', $filled) . "\033[90m" . str_repeat('.', $empty) . "\033[0m";
            $pctPad = str_pad($pct . '%', 4, ' ', STR_PAD_LEFT);
            $progressNums = number_format($current) . '/' . number_format($total);

            $etaStr = '';
            if ($rate > 0 && $current < $total && $this->terminalWidth >= 88) {
                $etaSec = max(1, (int) round(($total - $current) / $rate));
                $etaStr = ' | eta=' . $this->formatDuration((float) $etaSec);
            }

            $line = "\r\033[2K\033[36m[{$tag}]\033[0m\033[90m{$counterPart}\033[0m \033[1;37m{$shortSubj}\033[0m [{$bar}] \033[33m{$pctPad}\033[0m {$progressNums} | \033[36m{$rateStr}\033[0m{$etaStr}";
        } else {
            $pulseWidth = 4;
            $maxPos = $barWidth - $pulseWidth;
            $cycle = $maxPos * 2;
            $step = $cycle > 0 ? ($this->spinnerTick % $cycle) : 0;
            $pos = $step <= $maxPos ? $step : ($cycle - $step);

            $left = str_repeat('.', $pos);
            $mid = str_repeat('#', $pulseWidth);
            $right = str_repeat('.', max(0, $barWidth - $pos - $pulseWidth));
            $bar = "\033[90m{$left}\033[36m{$mid}\033[90m{$right}\033[0m";

            $curFormatted = number_format($current) . 'r';
            $elapsedStr = $this->formatDuration($elapsed);
            $line = "\r\033[2K\033[36m[{$tag}]\033[0m\033[90m{$counterPart}\033[0m \033[1;37m{$shortSubj}\033[0m [{$bar}] \033[33m{$curFormatted}\033[0m | p={$batchPage} | \033[36m{$rateStr}\033[0m | {$elapsedStr}";
        }

        $this->output->write($line);
    }

    /**
     * Limpia la línea temporal actual en consola interactiva.
     */
    protected function clearLiveLine(): void
    {
        if ($this->interactiveUi) {
            $this->output->write("\r\033[2K");
        }
    }

    /**
     * Imprime una fila tabular técnica compacta (<= 94 cols) al concluir la transferencia de una tabla.
     */
    protected function renderCompletedTableLine(
        string $dir,
        string $table,
        string $desc,
        int $totalRecords,
        float $elapsed,
        bool $dryRun,
        int $batches = 1
    ): void {
        $this->clearLiveLine();

        $counter = $this->formatTableCounter();
        $opTag = str_pad($dir, 4, ' ', STR_PAD_RIGHT);
        $statusTag = $dryRun ? '<fg=yellow>[SIM ]</>' : '<fg=green>[OK  ]</>';

        $tblCol = str_pad(
            mb_strlen($table) > 24 ? mb_substr($table, 0, 22) . '..' : $table,
            24,
            ' ',
            STR_PAD_RIGHT
        );

        $descClean = str_replace(' · ', '/', $desc);
        $descCol = str_pad(
            mb_strlen($descClean) > 22 ? mb_substr($descClean, 0, 20) . '..' : $descClean,
            22,
            ' ',
            STR_PAD_RIGHT
        );

        $rowsCol = str_pad(number_format($totalRecords), 8, ' ', STR_PAD_LEFT);
        $batchCol = str_pad('p=' . $batches, 5, ' ', STR_PAD_LEFT);
        $timeCol = str_pad($this->formatDuration($elapsed), 6, ' ', STR_PAD_LEFT);
        $rate = ($elapsed >= 0.05 && $totalRecords > 0) ? (int) round($totalRecords / $elapsed) : 0;
        $rateCol = $rate > 0 ? str_pad(number_format($rate) . 'r/s', 8, ' ', STR_PAD_LEFT) : '     n/a';

        $this->line(
            "{$statusTag} <fg=gray>{$counter}</> <fg=cyan>{$opTag}</> <fg=white;options=bold>{$tblCol}</> <fg=gray>| {$descCol} |</> rows=<fg=green;options=bold>{$rowsCol}</> <fg=gray>{$batchCol} {$timeCol} {$rateCol}</>"
        );
    }

    /**
     * Diccionario descriptivo industrial de tablas de Project Saavedra.
     */
    protected function describeTable(string $table): string
    {
        $catalog = [
            'perfiles' => 'Seguridad · Perfiles de Acceso',
            'puestos' => 'RH · Catálogo de Puestos',
            'users' => 'Usuarios · Personal y Operadores',
            'clases' => 'Catálogo · Clases de Moldura',
            'procesos' => 'Catálogo · Procesos de Planta',
            'maquinas' => 'Planta · Máquinas y Centros CNC',
            'molduras' => 'Ingeniería · Catálogo de Molduras',
            'orden_trabajo' => 'Producción · Órdenes de Trabajo (O.T.)',
            'metas' => 'Producción · Metas por Turno/Máquina',
            'parcialidades_ot' => 'Almacén · Parcialidades de O.T.',
            'remisiones_ot' => 'Almacén · Remisiones de Entrega',
            'herramientas_tecamac' => 'Planta Tecámac · Inventario Herramientas',
            'herramienta_imagenes' => 'Planta Tecámac · Galería de Herramientas',
            'pre_ordenes_fundicion' => 'Fundición · Pre-Órdenes de Entrada',
            'liberacion_modelos_fundicion' => 'Fundición · Liberación de Modelos',
            'fundicion_history' => 'Fundición · Historial de O.T.',
            'fundicion_file_logs' => 'Fundición · Bitácora de Documentos',
            'fundicion_state_logs' => 'Fundición · Bitácora de Estados',
            'preorden_logs' => 'Fundición · Seguimiento Pre-Órdenes',
            'soldadura' => 'Soldadura · Órdenes de Soldadura',
            'soldadurapta' => 'Soldadura PTA · Procedimientos Activos',
            'pta_resultados' => 'Soldadura PTA · Resultados de Inspección',
            'soldadurapta_pza' => 'Soldadura PTA · Piezas Recubiertas',
            'soldadura_pza' => 'Soldadura · Piezas Soldadas',
            'pta_reporte_logs' => 'Soldadura PTA · Bitácora de Reportes',
            'piezas' => 'Producción · Maestro General de Piezas',
            'piezas_historial' => 'Producción · Trazabilidad Histórica',
            'piezas_ocupadas' => 'Producción · Piezas en Máquina Activa',
            'pzas_generales' => 'Producción · Concentrado de Piezas',
            'pzas_liberadas' => 'Calidad · Piezas Liberadas',
            'fechas_procesos' => 'Producción · Cronología de Procesos',
            'tiempos_produccion' => 'Productividad · Tiempos Estándar y Reales',
            'catalogo_tiempos_estandar' => 'Catálogos · Plantilla Maestra de Tiempos',
            'tiempos_produccion_logs' => 'Auditoría · Bitácora de Tiempos de Producción',
            'tratamiento_termicos' => 'Producción · Tratamientos Térmicos',
            'scar_modelos' => 'Calidad · Reportes SCAR / No Conformidad',
            'scar_logs' => 'Calidad · Historial de SCARs',
            'rechazo_logs' => 'Calidad · Bitácora de Rechazos',
            'r_visuales' => 'Calidad · Inspecciones Visuales',
            'r_visual_medidas' => 'Calidad · Criterios Visuales',
            'r_visuales_pdfs' => 'Calidad · Evidencias PDF Visuales',
            'r_dimensionales' => 'Calidad · Inspecciones Dimensionales',
            'r_dimensional_medidas' => 'Calidad · Lecturas Dimensionales',
            'r_dimensionales_pdfs' => 'Calidad · Reportes PDF Dimensionales',
            'calidad_maquinados_docs' => 'Calidad · Índice Documental Maquinados',
            'dibujos_file_log' => 'Ingeniería · Bitácora Dibujos Maquinados',
            'dibujos_ot_history' => 'Ingeniería · Historial Dibujos por O.T.',
            'ayudas_visuales_file_log' => 'Ingeniería · Bitácora Ayudas Visuales',
            'ayudas_visuales_history' => 'Ingeniería · Historial Ayudas Visuales',
            'ayudas_visuales_fundicion_file_log' => 'Fundición · Bitácora Ayudas Visuales',
            'ayudas_visuales_fundicion_history' => 'Fundición · Historial Ayudas Visuales',
            'manuales_file_log' => 'Ingeniería · Bitácora de Manuales',
            'manuales_history' => 'Ingeniería · Historial de Manuales',
            'r_interno_salidas' => 'Calidad · Salidas Internas de Moldura',
            'r_interno_salidas_log' => 'Calidad · Bitácora Salidas de Moldura',
            'r_interno_salidas_pdfs' => 'Calidad · Formatos PDF de Salida',
            'r_interno_salidas_piezas' => 'Calidad · Piezas en Salida de Moldura',
            'system_logs' => 'Auditoría · Bitácora General del Sistema',
        ];

        if (isset($catalog[$table])) {
            return $catalog[$table];
        }

        // Traducción automática de las 19 familias de procesos de maquinado
        $processNames = [
            'cepillado' => 'Cepillado',
            'desbasteexterior' => 'Desbaste Exterior',
            'desbaste' => 'Desbaste Exterior',
            'rectificado' => 'Rectificado',
            'asentado' => 'Asentado',
            'barrenomaniobra' => 'Barreno Maniobra',
            'barrenoprofundidad' => 'Barreno Profundidad',
            'acabadobombillo' => 'Acabado Bombillo',
            'acabadomolde' => 'Acabado Molde',
            'cavidades' => 'Cavidades',
            'candadoobturador' => 'Candado Obturador',
            'copiado' => 'Copiado',
            'embudocm' => 'Embudo CM',
            'offset' => 'Offset',
            'primeraopesoldadura' => '1ra Op. Soldadura',
            'segundaopesoldadura' => '2da Op. Soldadura',
            'pysopesoldadura' => '1ra y 2da Op. Soldadura',
            'primeraoperacioncabezasoplo' => '1ra Op. Cabeza Soplo',
            'segundaoperacioncabezasoplo' => '2da Op. Cabeza Soplo',
            'revcalificado' => 'Rev. Calificado',
            'revlaterales' => 'Rev. Laterales',
        ];

        if (isset($processNames[$table])) {
            return "Maquinados · Cabecera {$processNames[$table]}";
        }

        foreach (['_cnominal' => 'Cotas Nominales', '_tolerancia' => 'Tolerancias', '_pza' => 'Piezas Procesadas'] as $suffix => $label) {
            if (str_ends_with($table, $suffix)) {
                $base = substr($table, 0, -strlen($suffix));
                $procLabel = $processNames[$base] ?? ucfirst(str_replace('_', ' ', $base));
                return "Maquinados · {$label} ({$procLabel})";
            }
        }

        return 'Datos · ' . ucwords(str_replace('_', ' ', $table));
    }

    /**
     * Formatea segundos en una cadena legible (ej. "0.4s", "14.2s", "2m 18s").
     */
    protected function formatDuration(float $seconds): string
    {
        if ($seconds < 60) {
            return number_format($seconds, 1) . 's';
        }

        $mins = (int) floor($seconds / 60);
        $secs = (int) round(fmod($seconds, 60));

        return "{$mins}m {$secs}s";
    }

    /**
     * Formatea bytes a KB / MB legibles.
     */
    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 2) . ' MB';
        }
        return round($bytes / 1024, 1) . ' KB';
    }

    /**
     * Envía un snapshot ligero de disco y tiempos de respuesta del servidor local hacia cPanel
     * para que el Dashboard de Sistemas pueda consultar el estado local desde la nube.
     */
    protected function pushNodeTelemetry(string $cloudUrl, string $token): void
    {
        try {
            $snapshot = app(SystemMonitoringService::class)->buildTelemetrySnapshot();

            $resp = Http::withHeaders([
                'X-Sync-Token' => $token,
                'Accept' => 'application/json',
            ])
                ->withOptions(['verify' => (bool) config('sync.ssl_verify', false)])
                ->timeout(max(10, (int) config('sync.ping_timeout', 4)))
                ->post("{$cloudUrl}/api/sync/telemetry", $snapshot);

            if (! $resp->successful()) {
                $this->logSync("[TELEMETRY] Fallo HTTP {$resp->status()} al enviar snapshot local a cPanel", 'warning');
            }
        } catch (\Throwable $e) {
            $this->logSync('[TELEMETRY] Excepción al enviar snapshot local: ' . $e->getMessage(), 'warning');
        }
    }

    /**
     * Escribe en el archivo de logs dedicado (storage/logs/sync.log).
     */
    protected function logSync(string $message, string $level = 'info'): void
    {
        try {
            Log::channel('sync')->{$level}($message);
        } catch (\Throwable $e) {
            try {
                $logPath = storage_path('logs/sync.log');
                $time = now()->format('Y-m-d H:i:s');
                file_put_contents($logPath, "[{$time}] [{$level}] {$message}\n", FILE_APPEND | LOCK_EX);
            } catch (\Throwable $e2) {
                // Silencioso
            }
        }
    }

    /**
     * Adquiere un lock cooperativo ligero mientras saavedra:sync escribe en BD,
     * para que LocalBackupService espere a un punto consistente antes de lanzar mysqldump.
     *
     * @return resource|null
     */
    protected function acquireSyncDbLock()
    {
        try {
            $lockPath = storage_path('app/saavedra_sync_running.lock');
            $dir = dirname($lockPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $handle = @fopen($lockPath, 'c+');
            if (!$handle) {
                return null;
            }
            if (@flock($handle, LOCK_EX | LOCK_NB)) {
                @ftruncate($handle, 0);
                @fwrite($handle, json_encode([
                    'pid' => function_exists('getmypid') ? getmypid() : 0,
                    'started_at' => now()->toIso8601String(),
                ]));
                @fflush($handle);
                return $handle;
            }
            @fclose($handle);
        } catch (\Throwable $e) {
            // Nunca interrumpir el sync por un problema de archivo de lock
        }

        return null;
    }

    /**
     * Libera el lock cooperativo de sincronización de BD.
     *
     * @param  resource|null  $handle
     */
    protected function releaseSyncDbLock($handle): void
    {
        if (!is_resource($handle)) {
            return;
        }
        try {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }

    /**
     * Persiste un resumen compacto del último ciclo de sincronización para consulta rápida (Telegram / Monitoreo).
     */
    protected function saveLastSyncStatus(array $payload): void
    {
        try {
            $path = storage_path('app/sync_last_status.json');
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }
}

