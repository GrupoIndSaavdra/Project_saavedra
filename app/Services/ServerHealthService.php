<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use PDO;

class ServerHealthService
{
    public function __construct(
        protected SystemMonitoringService $monitoring,
        protected LocalBackupService $backupService
    ) {}

    /**
     * Obtiene reporte completo de espacio en disco (todas las unidades + desglose + carpeta backups).
     * Tolerante a caídas de MySQL.
     */
    public function getDiskReport(): array
    {
        $drives = $this->detectLocalDrives();
        $backupsInfo = $this->backupService->listBackups(5);

        $primaryDisk = null;
        try {
            $primaryDisk = $this->monitoring->getCurrentNodeDiskMetrics(true);
        } catch (\Throwable $e) {
            $primaryDisk = null;
        }

        // Si el monitoreo no devolvió la unidad principal, usar la unidad del proyecto
        if (!is_array($primaryDisk) || empty($primaryDisk['available'])) {
            $path = (string) config('services.monitoring.local_disk_path', base_path());
            $total = (float) (@disk_total_space($path) ?: 0);
            $free = (float) (@disk_free_space($path) ?: 0);
            $used = max(0.0, $total - $free);
            $pct = $total > 0 ? round(($used / $total) * 100, 1) : 0.0;
            $primaryDisk = [
                'available' => $total > 0,
                'drive' => strtoupper(substr($path, 0, 2)),
                'total_human' => $this->formatBytes($total),
                'used_human' => $this->formatBytes($used),
                'free_human' => $this->formatBytes($free),
                'used_percent' => $pct,
                'status' => $this->resolvePercentStatus($pct),
                'breakdown' => [],
            ];
        }

        return [
            'hostname' => (string) gethostname(),
            'os' => PHP_OS_FAMILY,
            'primary' => $primaryDisk,
            'drives' => $drives,
            'backups' => [
                'dir' => $backupsInfo['dir'],
                'secondary_dir' => $backupsInfo['secondary_dir'],
                'count' => $backupsInfo['total_count'],
                'total_size_mb' => $backupsInfo['total_size_mb'],
            ],
            'checked_at' => now()->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * Evalúa estado real de MySQL y Apache (XAMPP), latencia, conexiones, tamaño y Top 5 tablas.
     * Nunca lanza excepciones si MySQL está detenido.
     */
    public function getDatabaseStatus(): array
    {
        $dbName = (string) config('database.connections.mysql.database');
        $dbHost = (string) config('database.connections.mysql.host', '127.0.0.1');
        $dbPort = (string) config('database.connections.mysql.port', '3306');
        $dbUser = (string) config('database.connections.mysql.username', 'root');
        $dbPass = (string) config('database.connections.mysql.password', '');

        $processes = [
            'mysql_running' => $this->isWindowsProcessRunning('mysqld.exe', (int) $dbPort),
            'apache_running' => $this->isWindowsProcessRunning('httpd.exe', 80),
        ];

        $start = microtime(true);
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_TIMEOUT => 3,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $latencyMs = round((microtime(true) - $start) * 1000, 1);

            $version = (string) ($pdo->query('SELECT VERSION() AS v')->fetch()['v'] ?? 'Desconocida');

            $uptimeRow = $pdo->query("SHOW GLOBAL STATUS LIKE 'Uptime'")->fetch();
            $uptimeSec = (int) ($uptimeRow['Value'] ?? 0);

            $connRow = $pdo->query("SHOW GLOBAL STATUS LIKE 'Threads_connected'")->fetch();
            $threadsConnected = (int) ($connRow['Value'] ?? 0);

            $maxConnRow = $pdo->query("SHOW VARIABLES LIKE 'max_connections'")->fetch();
            $maxConnections = (int) ($maxConnRow['Value'] ?? 0);

            // Resumen global de tablas, vistas, tamaño y motores
            $stmtSummary = $pdo->prepare(
                'SELECT
                    COUNT(CASE WHEN TABLE_TYPE = "BASE TABLE" THEN 1 END) AS tables_count,
                    COUNT(CASE WHEN TABLE_TYPE = "VIEW" THEN 1 END) AS views_count,
                    COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS total_bytes,
                    COALESCE(SUM(TABLE_ROWS), 0) AS approx_rows
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ?'
            );
            $stmtSummary->execute([$dbName]);
            $summary = $stmtSummary->fetch() ?: [];

            $stmtEngines = $pdo->prepare(
                'SELECT COALESCE(ENGINE, "VIEW") AS engine_name, COUNT(*) AS cnt
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = "BASE TABLE"
                 GROUP BY ENGINE'
            );
            $stmtEngines->execute([$dbName]);
            $engines = [];
            foreach ($stmtEngines->fetchAll() as $eng) {
                $engines[(string) $eng['engine_name']] = (int) $eng['cnt'];
            }

            $stmtTop = $pdo->prepare(
                'SELECT
                    TABLE_NAME AS name,
                    ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb,
                    COALESCE(TABLE_ROWS, 0) AS approx_rows
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = "BASE TABLE"
                 ORDER BY (DATA_LENGTH + INDEX_LENGTH) DESC
                 LIMIT 5'
            );
            $stmtTop->execute([$dbName]);
            $topTables = $stmtTop->fetchAll() ?: [];

            return [
                'online' => true,
                'database' => $dbName,
                'host' => "{$dbHost}:{$dbPort}",
                'latency_ms' => $latencyMs,
                'version' => $version,
                'uptime_sec' => $uptimeSec,
                'uptime_human' => $this->formatDuration($uptimeSec),
                'threads_connected' => $threadsConnected,
                'max_connections' => $maxConnections,
                'tables_count' => (int) ($summary['tables_count'] ?? 0),
                'views_count' => (int) ($summary['views_count'] ?? 0),
                'size_bytes' => (float) ($summary['total_bytes'] ?? 0),
                'size_human' => $this->formatBytes((float) ($summary['total_bytes'] ?? 0)),
                'approx_rows' => (int) ($summary['approx_rows'] ?? 0),
                'engines' => $engines,
                'top_tables' => $topTables,
                'processes' => $processes,
                'error' => null,
                'checked_at' => now()->format('d/m/Y H:i:s'),
            ];
        } catch (\Throwable $e) {
            return [
                'online' => false,
                'database' => $dbName,
                'host' => "{$dbHost}:{$dbPort}",
                'latency_ms' => round((microtime(true) - $start) * 1000, 1),
                'processes' => $processes,
                'error' => mb_substr($e->getMessage(), 0, 260),
                'checked_at' => now()->format('d/m/Y H:i:s'),
            ];
        }
    }

    /**
     * Consulta estado de la sincronización Local <-> cPanel sin requerir RDP al servidor.
     */
    public function getSyncStatus(): array
    {
        $cloudUrl = rtrim((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), '/');
        $token = (string) (config('sync.is_dev', false)
            ? (config('sync.dev_token') ?: config('sync.token'))
            : config('sync.token'));

        // 1. Leer último estado estructurado guardado por saavedra:sync
        $lastStatus = null;
        $statusFile = storage_path('app/sync_last_status.json');
        if (is_file($statusFile)) {
            $decoded = json_decode((string) @file_get_contents($statusFile), true);
            if (is_array($decoded)) {
                $lastStatus = $decoded;
            }
        }

        // 2. Fallback: leer última línea relevante de storage/logs/sync.log
        $lastLogLine = $this->readLastSyncLogSummary();

        // 3. Verificar si saavedra:sync está corriendo justo ahora
        $syncRunningNow = $this->isLockHeld(storage_path('app/' . LocalBackupService::SYNC_LOCK_FILE));

        // 4. Ventana offline
        $offlineWindow = false;
        try {
            $offlineWindow = SyncDeletionTracker::isOfflineWindowActive();
        } catch (\Throwable $e) {
            $offlineWindow = false;
        }

        // 5. Ping en vivo a cPanel
        $cloudReachable = false;
        $cloudPingMs = null;
        $cloudError = null;
        if ($cloudUrl !== '') {
            $t0 = microtime(true);
            try {
                $client = Http::connectTimeout(3)->timeout(4);
                if (!config('sync.ssl_verify', false)) {
                    $client = $client->withoutVerifying();
                }
                $headers = $token !== '' ? ['X-Sync-Token' => $token] : [];
                $resp = $client->withHeaders($headers)->get("{$cloudUrl}/api/sync/ping");
                $cloudPingMs = (int) round((microtime(true) - $t0) * 1000);
                $cloudReachable = $resp->successful();
                if (!$cloudReachable) {
                    $cloudError = "HTTP {$resp->status()}";
                }
            } catch (\Throwable $e) {
                $cloudPingMs = (int) round((microtime(true) - $t0) * 1000);
                $cloudError = mb_substr($e->getMessage(), 0, 140);
            }
        }

        // 6. Conteo rápido de conflictos recientes (24h) si MySQL responde
        $recentConflicts = null;
        try {
            $dbName = (string) config('database.connections.mysql.database');
            $dbHost = (string) config('database.connections.mysql.host', '127.0.0.1');
            $dbPort = (string) config('database.connections.mysql.port', '3306');
            $dbUser = (string) config('database.connections.mysql.username', 'root');
            $dbPass = (string) config('database.connections.mysql.password', '');
            $pdo = new PDO("mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
                PDO::ATTR_TIMEOUT => 2,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $exists = $pdo->query("SHOW TABLES LIKE 'sync_conflicts_log'")->fetch();
            if ($exists) {
                $row = $pdo->query('SELECT COUNT(*) AS c FROM sync_conflicts_log WHERE created_at >= NOW() - INTERVAL 24 HOUR')->fetch(PDO::FETCH_ASSOC);
                $recentConflicts = (int) ($row['c'] ?? 0);
            }
        } catch (\Throwable $e) {
            $recentConflicts = null;
        }

        return [
            'auto_enabled' => (bool) config('sync.auto_enabled', true),
            'is_dev' => (bool) config('sync.is_dev', false),
            'cloud_url' => $cloudUrl,
            'cloud_reachable' => $cloudReachable,
            'cloud_ping_ms' => $cloudPingMs,
            'cloud_error' => $cloudError,
            'offline_window' => $offlineWindow,
            'running_now' => $syncRunningNow,
            'recent_conflicts_24h' => $recentConflicts,
            'last_status' => $lastStatus,
            'last_log_line' => $lastLogLine,
            'checked_at' => now()->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * Resumen consolidado para /status.
     */
    public function getQuickSummary(): array
    {
        return [
            'hostname' => (string) gethostname(),
            'local_ip' => $this->resolveLocalIp(),
            'disk' => $this->getDiskReport(),
            'db' => $this->getDatabaseStatus(),
            'sync' => $this->getSyncStatus(),
            'last_backup' => $this->backupService->getLastStatus(),
            'backup_schedule' => ucfirst((string) config('sync.backup_schedule_day', 'sunday'))
                . ' ' . (string) config('sync.backup_schedule_time', '08:00'),
            'checked_at' => now()->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * Detecta todas las unidades locales de Windows (C:, D:, etc.) o raíz en Linux.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function detectLocalDrives(): array
    {
        $drives = [];

        if (PHP_OS_FAMILY === 'Windows') {
            foreach (range('C', 'Z') as $letter) {
                $root = "{$letter}:\\";
                if (!@is_dir($root)) {
                    continue;
                }
                $total = @disk_total_space($root);
                $free = @disk_free_space($root);
                if ($total === false || $total <= 0) {
                    continue;
                }
                $free = $free !== false ? (float) $free : 0.0;
                $total = (float) $total;
                $used = max(0.0, $total - $free);
                $pct = round(($used / $total) * 100, 1);

                $drives[] = [
                    'drive' => "{$letter}:",
                    'total_bytes' => $total,
                    'used_bytes' => $used,
                    'free_bytes' => $free,
                    'total_human' => $this->formatBytes($total),
                    'used_human' => $this->formatBytes($used),
                    'free_human' => $this->formatBytes($free),
                    'used_percent' => $pct,
                    'status' => $this->resolvePercentStatus($pct),
                ];
            }
        } else {
            $root = '/';
            $total = (float) (@disk_total_space($root) ?: 0);
            $free = (float) (@disk_free_space($root) ?: 0);
            if ($total > 0) {
                $used = max(0.0, $total - $free);
                $pct = round(($used / $total) * 100, 1);
                $drives[] = [
                    'drive' => '/',
                    'total_bytes' => $total,
                    'used_bytes' => $used,
                    'free_bytes' => $free,
                    'total_human' => $this->formatBytes($total),
                    'used_human' => $this->formatBytes($used),
                    'free_human' => $this->formatBytes($free),
                    'used_percent' => $pct,
                    'status' => $this->resolvePercentStatus($pct),
                ];
            }
        }

        return $drives;
    }

    /**
     * Comprueba si un proceso específico está activo en Windows (mysqld.exe, httpd.exe)
     * con timeout estricto de 2s y fallback instantáneo por socket TCP local.
     */
    protected function isWindowsProcessRunning(string $imageName, ?int $fallbackPort = null): ?bool
    {
        if (PHP_OS_FAMILY === 'Windows' && function_exists('proc_open')) {
            $cmd = sprintf('tasklist /FI "IMAGENAME eq %s" /NH', $imageName);
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];

            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (is_resource($proc)) {
                @fclose($pipes[0]);
                @stream_set_blocking($pipes[1], false);
                @stream_set_blocking($pipes[2], false);

                $output = '';
                $deadline = microtime(true) + 2.0;
                $finished = false;

                while (microtime(true) < $deadline) {
                    $chunk = @stream_get_contents($pipes[1]);
                    if ($chunk !== false && $chunk !== '') {
                        $output .= $chunk;
                    }
                    $status = @proc_get_status($proc);
                    if (is_array($status) && empty($status['running'])) {
                        $finished = true;
                        break;
                    }
                    usleep(50000);
                }

                if ($finished) {
                    $rest = @stream_get_contents($pipes[1]);
                    if ($rest !== false) {
                        $output .= $rest;
                    }
                } else {
                    @proc_terminate($proc);
                }

                @fclose($pipes[1]);
                @fclose($pipes[2]);
                @proc_close($proc);

                if ($finished && $output !== '') {
                    return str_contains(strtolower($output), strtolower($imageName));
                }
            }
        }

        if ($fallbackPort !== null && $fallbackPort > 0) {
            $sock = @fsockopen('127.0.0.1', $fallbackPort, $errno, $errstr, 1.0);
            if (is_resource($sock)) {
                fclose($sock);
                return true;
            }
            return false;
        }

        return null;
    }

    /**
     * Verifica si un archivo de lock está actualmente retenido por otro proceso.
     */
    protected function isLockHeld(string $lockPath): bool
    {
        if (!is_file($lockPath)) {
            return false;
        }
        $fh = @fopen($lockPath, 'c+');
        if (!$fh) {
            return false;
        }
        if (@flock($fh, LOCK_EX | LOCK_NB)) {
            @flock($fh, LOCK_UN);
            @fclose($fh);
            return false;
        }
        @fclose($fh);
        return true;
    }

    protected function readLastSyncLogSummary(): ?string
    {
        $logPath = storage_path('logs/sync.log');
        if (!is_file($logPath)) {
            return null;
        }

        $fh = @fopen($logPath, 'rb');
        if (!$fh) {
            return null;
        }

        $size = (int) (@filesize($logPath) ?: 0);
        $readBytes = min($size, 16384);
        if ($readBytes <= 0) {
            fclose($fh);
            return null;
        }

        fseek($fh, -$readBytes, SEEK_END);
        $tail = (string) fread($fh, $readBytes);
        fclose($fh);

        $lines = array_reverse(array_filter(array_map('trim', explode("\n", $tail))));
        foreach ($lines as $line) {
            if (str_contains($line, '[SUMMARY]') || str_contains($line, '[NET-ERR]')) {
                return mb_substr($line, 0, 260);
            }
        }

        return $lines[0] ?? null;
    }

    protected function resolveLocalIp(): string
    {
        $host = (string) gethostname();
        $ip = $host !== '' ? @gethostbyname($host) : '';
        return ($ip !== '' && $ip !== $host) ? $ip : '127.0.0.1';
    }

    protected function resolvePercentStatus(float $pct): string
    {
        if ($pct >= 90.0) {
            return 'critical';
        }
        if ($pct >= 75.0) {
            return 'warning';
        }
        return 'ok';
    }

    public function formatBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $value = max(0.0, $bytes);
        $idx = 0;
        while ($value >= 1024 && $idx < count($units) - 1) {
            $value /= 1024;
            $idx++;
        }
        return round($value, 2) . ' ' . $units[$idx];
    }

    public function formatDuration(int $seconds): string
    {
        if ($seconds < 60) {
            return "{$seconds}s";
        }
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $mins = intdiv($seconds % 3600, 60);

        $parts = [];
        if ($days > 0) {
            $parts[] = "{$days}d";
        }
        if ($hours > 0) {
            $parts[] = "{$hours}h";
        }
        $parts[] = "{$mins}m";

        return implode(' ', $parts);
    }
}
