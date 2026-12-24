<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LocalBackupService
{
    public const STATUS_FILE = 'backup_last_status.json';
    public const LOCK_FILE = 'backup_running.lock';
    public const SYNC_LOCK_FILE = 'saavedra_sync_running.lock';

    /**
     * Ejecuta un respaldo completo y verificado de la base de datos local (.sql.gz).
     *
     * @param  array{
     *     path?: string|null,
     *     secondary_path?: string|null,
     *     keep_days?: int|null,
     *     min_keep?: int|null,
     *     source?: string,
     *     skip_sync_wait?: bool,
     *     on_progress?: callable|null
     * }  $options
     */
    public function run(array $options = []): array
    {
        $startTime = microtime(true);
        $source = (string) ($options['source'] ?? 'manual');
        $onProgress = isset($options['on_progress']) && is_callable($options['on_progress'])
            ? $options['on_progress']
            : null;

        $emit = static function (string $msg) use ($onProgress): void {
            if ($onProgress) {
                $onProgress($msg);
            }
        };

        $dbName = (string) config('database.connections.mysql.database');
        $dbHost = (string) config('database.connections.mysql.host', '127.0.0.1');
        $dbPort = (string) config('database.connections.mysql.port', '3306');
        $dbUser = (string) config('database.connections.mysql.username', 'root');
        $dbPass = (string) config('database.connections.mysql.password', '');

        $targetDir = $this->resolveTargetDir($options['path'] ?? null);
        $secondaryDir = $this->resolveSecondaryDir($options['secondary_path'] ?? null);
        $retentionDays = max(1, (int) ($options['keep_days'] ?? config('sync.backup_retention_days', 60)));
        $minKeep = max(1, (int) ($options['min_keep'] ?? config('sync.backup_min_keep', 8)));
        $skipSyncWait = (bool) ($options['skip_sync_wait'] ?? false);

        $previousStatus = $this->getLastStatus();
        $previousTablesCount = isset($previousStatus['tables_count']) ? (int) $previousStatus['tables_count'] : null;

        // 1. Adquirir lock exclusivo de backup (evita respaldos simultáneos)
        $backupLock = $this->acquireExclusiveLock(storage_path('app/' . self::LOCK_FILE));
        if (!$backupLock) {
            return [
                'success' => false,
                'busy' => true,
                'source' => $source,
                'database' => $dbName,
                'error' => 'Ya existe un respaldo en ejecución en este momento. Espera a que finalice.',
                'finished_at' => now()->toIso8601String(),
                'finished_at_human' => now()->format('d/m/Y H:i:s'),
            ];
        }

        $tempSqlPath = null;
        $gzPath = null;

        try {
            // 2. Coordinación cooperativa con saavedra:sync (evita fotos a mitad de PULL/PUSH)
            $waitedSyncSec = 0;
            if (!$skipSyncWait) {
                $maxWait = max(0, (int) config('sync.backup_sync_wait_seconds', 90));
                if ($maxWait > 0) {
                    $waitedSyncSec = $this->waitForSyncToFinish($maxWait, $emit);
                }
            }

            // 3. Contar tablas/vistas actuales en BD (dinámico, 100% schema-proof)
            $schemaStats = $this->inspectCurrentSchema($dbName);
            $tablesCount = $schemaStats['tables'];
            $viewsCount = $schemaStats['views'];

            $timestamp = date('Y_m_d_His');
            $gzFilename = "backup_saavedra_{$dbName}_{$timestamp}.sql.gz";
            $gzPath = "{$targetDir}/{$gzFilename}";
            $tempSqlPath = "{$targetDir}/temp_{$timestamp}.sql";

            $emit("Iniciando volcado de base de datos '{$dbName}' ({$tablesCount} tablas, {$viewsCount} vistas)...");

            // 4. Ejecutar dump (mysqldump primero, fallback PHP streaming)
            $engine = 'mysqldump';
            $mysqldumpError = null;
            $dumpResult = $this->dumpWithMysqldump($tempSqlPath, $dbHost, $dbPort, $dbUser, $dbPass, $dbName);
            $dumpSuccess = $dumpResult['ok'];

            if (!$dumpSuccess) {
                $mysqldumpError = $dumpResult['error'];
                $emit("mysqldump no disponible o falló ({$mysqldumpError}); usando motor PHP streaming...");
                $engine = 'php_native';
                $nativeResult = $this->dumpWithNativePhp($tempSqlPath);
                $dumpSuccess = $nativeResult['ok'];
                if (!$dumpSuccess) {
                    $errorMsg = "mysqldump: {$mysqldumpError} | php_native: {$nativeResult['error']}";
                    return $this->failAndRecord($source, $dbName, $targetDir, $errorMsg, $startTime);
                }
            }

            if (!is_file($tempSqlPath) || filesize($tempSqlPath) === 0) {
                return $this->failAndRecord($source, $dbName, $targetDir, 'El archivo SQL temporal resultó vacío.', $startTime);
            }

            $rawSizeBytes = (int) filesize($tempSqlPath);
            $rawSizeMb = round($rawSizeBytes / 1024 / 1024, 2);

            // 5. Comprimir a .sql.gz
            $emit("Comprimiendo volcado SQL ({$rawSizeMb} MB) a GZIP...");
            $compressed = $this->compressGzip($tempSqlPath, $gzPath);
            @unlink($tempSqlPath);
            $tempSqlPath = null;

            if (!$compressed || !is_file($gzPath)) {
                return $this->failAndRecord($source, $dbName, $targetDir, 'Fallo al comprimir el respaldo a formato GZIP.', $startTime);
            }

            // 6. Verificar integridad real del .sql.gz
            $emit('Verificando integridad del archivo .sql.gz...');
            $verification = $this->verifyGzipBackup($gzPath);
            if (!$verification['ok']) {
                @unlink($gzPath);
                return $this->failAndRecord(
                    $source,
                    $dbName,
                    $targetDir,
                    'Verificación de integridad fallida: ' . $verification['error'],
                    $startTime
                );
            }

            $gzSizeBytes = (int) filesize($gzPath);
            $gzSizeMb = round($gzSizeBytes / 1024 / 1024, 2);
            $ratio = $rawSizeBytes > 0 ? round((1 - ($gzSizeBytes / $rawSizeBytes)) * 100, 1) : 0.0;

            // Usar el conteo real verificado dentro del dump si no pudimos consultar information_schema
            if ($tablesCount === 0 && $verification['create_tables'] > 0) {
                $tablesCount = $verification['create_tables'];
            }
            $tablesDelta = ($previousTablesCount !== null && $tablesCount > 0)
                ? ($tablesCount - $previousTablesCount)
                : null;

            // 7. Copia espejo secundaria opcional (USB / otro disco / carpeta sincronizada)
            $secondaryCopied = false;
            $secondaryError = null;
            $secondaryFile = null;
            if ($secondaryDir !== null) {
                if (!is_dir($secondaryDir)) {
                    @mkdir($secondaryDir, 0755, true);
                }
                if (is_dir($secondaryDir) && is_writable($secondaryDir)) {
                    $destSecondary = "{$secondaryDir}/{$gzFilename}";
                    if (@copy($gzPath, $destSecondary) && is_file($destSecondary) && filesize($destSecondary) === $gzSizeBytes) {
                        $secondaryCopied = true;
                        $secondaryFile = $destSecondary;
                        $this->purgeOldBackups($secondaryDir, $retentionDays, $minKeep);
                    } else {
                        $secondaryError = "No se pudo copiar el respaldo a {$secondaryDir}";
                    }
                } else {
                    $secondaryError = "Ruta secundaria inaccesible o sin permisos: {$secondaryDir}";
                }
            }

            // 8. Rotación híbrida (días + mínimo garantizado)
            $purgedCount = $this->purgeOldBackups($targetDir, $retentionDays, $minKeep);

            $elapsed = round(microtime(true) - $startTime, 2);
            $freeDiskBytes = @disk_free_space($targetDir);
            $freeDiskGb = $freeDiskBytes !== false ? round($freeDiskBytes / 1024 / 1024 / 1024, 2) : null;

            $result = [
                'success' => true,
                'source' => $source,
                'database' => $dbName,
                'engine' => $engine,
                'mysqldump_warning' => $mysqldumpError,
                'filename' => $gzFilename,
                'path' => $gzPath,
                'target_dir' => $targetDir,
                'raw_size_bytes' => $rawSizeBytes,
                'raw_size_mb' => $rawSizeMb,
                'gz_size_bytes' => $gzSizeBytes,
                'gz_size_mb' => $gzSizeMb,
                'compression_ratio' => $ratio,
                'tables_count' => $tablesCount,
                'views_count' => $viewsCount,
                'tables_delta' => $tablesDelta,
                'create_tables_verified' => $verification['create_tables'],
                'verified_ok' => true,
                'waited_sync_sec' => $waitedSyncSec,
                'purged_count' => $purgedCount,
                'retention_days' => $retentionDays,
                'min_keep' => $minKeep,
                'secondary_configured' => $secondaryDir !== null,
                'secondary_copied' => $secondaryCopied,
                'secondary_path' => $secondaryFile,
                'secondary_error' => $secondaryError,
                'disk_free_gb' => $freeDiskGb,
                'duration_sec' => $elapsed,
                'finished_at' => now()->toIso8601String(),
                'finished_at_human' => now()->format('d/m/Y H:i:s'),
                'error' => null,
            ];

            $this->saveLastStatus($result);
            $this->logBackup(
                "OK [{$source}] {$gzFilename} ({$gzSizeMb} MB, -{$ratio}%, {$tablesCount} tablas, motor={$engine}) en {$elapsed}s"
                . ($waitedSyncSec > 0 ? " [esperó sync {$waitedSyncSec}s]" : '')
                . ($secondaryCopied ? ' [copia secundaria OK]' : '')
            );

            return $result;
        } catch (\Throwable $e) {
            if ($tempSqlPath && is_file($tempSqlPath)) {
                @unlink($tempSqlPath);
            }
            if ($gzPath && is_file($gzPath)) {
                @unlink($gzPath);
            }

            return $this->failAndRecord($source, $dbName, $targetDir, $e->getMessage(), $startTime);
        } finally {
            if ($tempSqlPath && is_file($tempSqlPath)) {
                @unlink($tempSqlPath);
            }
            $this->releaseLock($backupLock);
        }
    }

    /**
     * Lista los respaldos .sql.gz más recientes en el directorio configurado.
     *
     * @return array{
     *     dir: string,
     *     secondary_dir: string|null,
     *     total_count: int,
     *     total_size_bytes: int,
     *     total_size_mb: float,
     *     items: array<int, array<string, mixed>>
     * }
     */
    public function listBackups(int $limit = 10, ?string $customPath = null): array
    {
        $dir = $this->resolveTargetDir($customPath);
        $secondaryDir = $this->resolveSecondaryDir(null);
        $files = glob("{$dir}/backup_saavedra_*.sql.gz") ?: [];

        usort($files, static fn (string $a, string $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));

        $totalBytes = 0;
        foreach ($files as $file) {
            $totalBytes += (int) (@filesize($file) ?: 0);
        }

        $items = [];
        foreach (array_slice($files, 0, max(1, $limit)) as $file) {
            $name = basename($file);
            $bytes = (int) (@filesize($file) ?: 0);
            $mtime = (int) (@filemtime($file) ?: 0);
            $hasSecondary = $secondaryDir !== null && is_file("{$secondaryDir}/{$name}");

            $items[] = [
                'filename' => $name,
                'path' => $file,
                'size_bytes' => $bytes,
                'size_mb' => round($bytes / 1024 / 1024, 2),
                'modified_at' => $mtime > 0 ? date('d/m/Y H:i', $mtime) : '—',
                'modified_ts' => $mtime,
                'has_secondary' => $hasSecondary,
            ];
        }

        return [
            'dir' => $dir,
            'secondary_dir' => $secondaryDir,
            'total_count' => count($files),
            'total_size_bytes' => $totalBytes,
            'total_size_mb' => round($totalBytes / 1024 / 1024, 2),
            'items' => $items,
        ];
    }

    /**
     * Devuelve el último estado persistido de respaldo.
     */
    public function getLastStatus(): ?array
    {
        $path = storage_path('app/' . self::STATUS_FILE);
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Resuelve y crea el directorio destino principal de respaldos.
     */
    public function resolveTargetDir(?string $customPath = null): string
    {
        $targetDir = $customPath ?: (string) config('sync.backup_path', storage_path('app/backups'));
        $targetDir = rtrim(str_replace('\\', '/', trim($targetDir)), '/');

        if ($targetDir === '') {
            $targetDir = rtrim(str_replace('\\', '/', storage_path('app/backups')), '/');
        }

        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        if (!is_dir($targetDir) || !is_writable($targetDir)) {
            $targetDir = rtrim(str_replace('\\', '/', storage_path('app/backups')), '/');
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
        }

        return $targetDir;
    }

    /**
     * Resuelve ruta espejo secundaria opcional.
     */
    protected function resolveSecondaryDir(?string $customPath = null): ?string
    {
        $dir = $customPath !== null ? $customPath : (string) config('sync.backup_secondary_path', '');
        $dir = rtrim(str_replace('\\', '/', trim($dir)), '/');
        return $dir !== '' ? $dir : null;
    }

    /**
     * Espera de forma cooperativa si saavedra:sync está escribiendo en la BD local.
     */
    protected function waitForSyncToFinish(int $maxSeconds, callable $emit): int
    {
        $syncLockPath = storage_path('app/' . self::SYNC_LOCK_FILE);
        if (!is_file($syncLockPath)) {
            return 0;
        }

        $waited = 0;
        $announced = false;

        while ($waited < $maxSeconds) {
            $fh = @fopen($syncLockPath, 'c+');
            if (!$fh) {
                break;
            }

            if (@flock($fh, LOCK_EX | LOCK_NB)) {
                // El lock está libre: saavedra:sync no está escribiendo
                @flock($fh, LOCK_UN);
                @fclose($fh);
                break;
            }

            @fclose($fh);

            if (!$announced) {
                $emit('Sincronización cPanel en curso; esperando a que termine para tomar copia consistente...');
                $announced = true;
            }

            sleep(2);
            $waited += 2;
        }

        return $waited;
    }

    /**
     * Cuenta tablas base y vistas actuales de la BD de forma dinámica.
     *
     * @return array{tables: int, views: int}
     */
    protected function inspectCurrentSchema(string $dbName): array
    {
        try {
            $rows = DB::select(
                'SELECT TABLE_TYPE, COUNT(*) AS total FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? GROUP BY TABLE_TYPE',
                [$dbName]
            );
            $tables = 0;
            $views = 0;
            foreach ($rows as $row) {
                $type = strtoupper((string) ($row->TABLE_TYPE ?? ''));
                if ($type === 'VIEW') {
                    $views += (int) $row->total;
                } else {
                    $tables += (int) $row->total;
                }
            }
            return ['tables' => $tables, 'views' => $views];
        } catch (\Throwable $e) {
            return ['tables' => 0, 'views' => 0];
        }
    }

    /**
     * Ejecuta mysqldump con credenciales seguras (--defaults-extra-file) y flags no bloqueantes.
     *
     * @return array{ok: bool, error: string|null}
     */
    protected function dumpWithMysqldump(
        string $outputFile,
        string $host,
        string $port,
        string $user,
        string $pass,
        string $db
    ): array {
        $mysqldumpPath = $this->findMysqldumpBinary();
        if (!$mysqldumpPath) {
            return ['ok' => false, 'error' => 'No se encontró el binario mysqldump.exe'];
        }

        $tempDir = storage_path('app/temp_backup');
        if (!is_dir($tempDir)) {
            @mkdir($tempDir, 0755, true);
        }

        $uid = uniqid('mycnf_', true);
        $defaultsFile = str_replace('\\', '/', "{$tempDir}/{$uid}.cnf");
        $stderrFile = str_replace('\\', '/', "{$tempDir}/{$uid}.err");

        $escapedPass = str_replace(['\\', '"'], ['\\\\', '\\"'], $pass);
        $cnfContent = "[client]\n"
            . "host={$host}\n"
            . "port={$port}\n"
            . "user={$user}\n"
            . ($pass !== '' ? "password=\"{$escapedPass}\"\n" : '');

        if (@file_put_contents($defaultsFile, $cnfContent) === false) {
            return ['ok' => false, 'error' => 'No se pudo crear archivo temporal de credenciales'];
        }

        try {
            $attemptFlags = [
                '--single-transaction --quick --lock-tables=false --routines --triggers --events --hex-blob --default-character-set=utf8mb4 --no-tablespaces',
                // Fallback para versiones de MariaDB (ej. XAMPP 10.4) que no soportan --no-tablespaces
                '--single-transaction --quick --lock-tables=false --routines --triggers --events --hex-blob --default-character-set=utf8mb4',
            ];

            $lastError = 'mysqldump terminó con error desconocido';

            foreach ($attemptFlags as $idx => $flags) {
                @unlink($outputFile);
                @unlink($stderrFile);

                $cmd = sprintf(
                    '%s --defaults-extra-file=%s %s %s > %s 2> %s',
                    escapeshellarg($mysqldumpPath),
                    escapeshellarg($defaultsFile),
                    $flags,
                    escapeshellarg($db),
                    escapeshellarg($outputFile),
                    escapeshellarg($stderrFile)
                );

                $output = [];
                $returnCode = 1;
                @exec($cmd, $output, $returnCode);

                $stderrText = is_file($stderrFile) ? trim((string) @file_get_contents($stderrFile)) : '';

                if ($returnCode === 0 && is_file($outputFile) && filesize($outputFile) > 512) {
                    return ['ok' => true, 'error' => null];
                }

                $lastError = $stderrText !== '' ? mb_substr($stderrText, 0, 350) : "código de salida {$returnCode}";

                // Solo reintentar el segundo juego de flags si el error fue opción desconocida
                if ($idx === 0 && stripos($stderrText, 'unknown option') === false && stripos($stderrText, 'unknown variable') === false) {
                    break;
                }
            }

            return ['ok' => false, 'error' => $lastError];
        } finally {
            @unlink($defaultsFile);
            @unlink($stderrFile);
        }
    }

    /**
     * Busca la ruta de mysqldump en .env, XAMPP, Laragon, MySQL Server o PATH.
     */
    public function findMysqldumpBinary(): ?string
    {
        $configured = trim((string) config('sync.mysqldump_path', ''));
        if ($configured !== '' && is_file($configured)) {
            return $configured;
        }

        $candidates = [
            'C:/xampp/mysql/bin/mysqldump.exe',
            'D:/xampp/mysql/bin/mysqldump.exe',
            'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysqldump.exe',
            'C:/Program Files/MySQL/MySQL Server 8.4/bin/mysqldump.exe',
            'C:/Program Files/MySQL/MySQL Server 5.7/bin/mysqldump.exe',
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        // Buscar también en Laragon si existe
        $laragonMatches = glob('C:/laragon/bin/mysql/*/bin/mysqldump.exe') ?: [];
        foreach ($laragonMatches as $match) {
            if (is_file($match)) {
                return $match;
            }
        }

        @exec(PHP_OS_FAMILY === 'Windows' ? 'where mysqldump 2> nul' : 'which mysqldump 2>/dev/null', $pathOutput, $retCode);
        if ($retCode === 0 && !empty($pathOutput[0]) && is_file(trim($pathOutput[0]))) {
            return trim($pathOutput[0]);
        }

        return null;
    }

    /**
     * Volcado nativo en PHP optimizado con cursor() para no agotar memoria RAM en tablas grandes.
     *
     * @return array{ok: bool, error: string|null}
     */
    protected function dumpWithNativePhp(string $outputFile): array
    {
        try {
            $handle = @fopen($outputFile, 'w');
            if (!$handle) {
                return ['ok' => false, 'error' => 'No se pudo abrir archivo temporal SQL para escritura'];
            }

            $pdo = DB::connection()->getPdo();

            fwrite($handle, "-- Project Saavedra Native PHP Database Dump\n");
            fwrite($handle, "-- Generado: " . date('Y-m-d H:i:s') . "\n\n");
            fwrite($handle, "SET NAMES utf8mb4;\n");
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n");
            fwrite($handle, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

            $fullTables = DB::select('SHOW FULL TABLES');
            $baseTables = [];
            $views = [];

            foreach ($fullTables as $row) {
                $vals = array_values((array) $row);
                $name = (string) ($vals[0] ?? '');
                $type = strtoupper((string) ($vals[1] ?? 'BASE TABLE'));
                if ($name === '') {
                    continue;
                }
                if ($type === 'VIEW') {
                    $views[] = $name;
                } else {
                    $baseTables[] = $name;
                }
            }

            foreach ($baseTables as $table) {
                fwrite($handle, "-- --------------------------------------------------------\n");
                fwrite($handle, "-- Estructura de tabla para `{$table}`\n");
                fwrite($handle, "DROP TABLE IF EXISTS `{$table}`;\n");

                $createTable = DB::select("SHOW CREATE TABLE `{$table}`");
                if (!empty($createTable[0]->{'Create Table'})) {
                    fwrite($handle, $createTable[0]->{'Create Table'} . ";\n\n");
                }

                // Streaming con cursor() en bloques de 100 filas (cero picos de memoria)
                $batch = [];
                foreach (DB::table($table)->cursor() as $row) {
                    $vals = [];
                    foreach ((array) $row as $val) {
                        if ($val === null) {
                            $vals[] = 'NULL';
                        } elseif (is_int($val) || is_float($val)) {
                            $vals[] = (string) $val;
                        } else {
                            $vals[] = $pdo->quote((string) $val);
                        }
                    }
                    $batch[] = '(' . implode(', ', $vals) . ')';

                    if (count($batch) >= 100) {
                        fwrite($handle, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                }

                if (!empty($batch)) {
                    fwrite($handle, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
                }

                fwrite($handle, "\n");
            }

            foreach ($views as $view) {
                fwrite($handle, "-- Vista `{$view}`\n");
                fwrite($handle, "DROP VIEW IF EXISTS `{$view}`;\n");
                $createView = DB::select("SHOW CREATE VIEW `{$view}`");
                if (!empty($createView[0]->{'Create View'})) {
                    fwrite($handle, $createView[0]->{'Create View'} . ";\n\n");
                }
            }

            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
            fclose($handle);

            return ['ok' => true, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Comprime el volcado SQL a .gz en bloques de 512 KB.
     */
    protected function compressGzip(string $sourcePath, string $destGzPath): bool
    {
        $srcHandle = @fopen($sourcePath, 'rb');
        $gzHandle = @gzopen($destGzPath, 'wb9');

        if (!$srcHandle || !$gzHandle) {
            if ($srcHandle) {
                fclose($srcHandle);
            }
            if ($gzHandle) {
                gzclose($gzHandle);
            }
            return false;
        }

        while (!feof($srcHandle)) {
            $chunk = fread($srcHandle, 1024 * 512);
            if ($chunk === false) {
                fclose($srcHandle);
                gzclose($gzHandle);
                return false;
            }
            if ($chunk !== '') {
                gzwrite($gzHandle, $chunk);
            }
        }

        fclose($srcHandle);
        gzclose($gzHandle);

        return true;
    }

    /**
     * Verifica que el .sql.gz descomprime completamente sin errores y contiene estructura SQL válida.
     *
     * @return array{ok: bool, create_tables: int, error: string|null}
     */
    protected function verifyGzipBackup(string $gzPath): array
    {
        if (!is_file($gzPath) || filesize($gzPath) < 64) {
            return ['ok' => false, 'create_tables' => 0, 'error' => 'Archivo .sql.gz ausente o demasiado pequeño'];
        }

        $gz = @gzopen($gzPath, 'rb');
        if (!$gz) {
            return ['ok' => false, 'create_tables' => 0, 'error' => 'No se pudo abrir el flujo GZIP'];
        }

        $hasValidHeader = false;
        $createTables = 0;
        $totalRead = 0;
        $carry = '';

        while (!gzeof($gz)) {
            $chunk = @gzread($gz, 1024 * 256);
            if ($chunk === false) {
                @gzclose($gz);
                return ['ok' => false, 'create_tables' => 0, 'error' => 'Flujo GZIP corrupto durante descompresión'];
            }

            if ($totalRead === 0) {
                if (
                    stripos($chunk, 'MySQL dump') !== false
                    || stripos($chunk, 'MariaDB dump') !== false
                    || stripos($chunk, 'Project Saavedra') !== false
                    || stripos($chunk, 'CREATE TABLE') !== false
                    || stripos($chunk, 'SET FOREIGN_KEY_CHECKS') !== false
                ) {
                    $hasValidHeader = true;
                }
            }

            $totalRead += strlen($chunk);
            $scan = $carry . $chunk;
            $createTables += preg_match_all('/^CREATE TABLE\b/im', $scan) ?: 0;
            $carry = substr($chunk, -64);
        }

        @gzclose($gz);

        if ($totalRead === 0 || (!$hasValidHeader && $createTables === 0)) {
            return ['ok' => false, 'create_tables' => $createTables, 'error' => 'El contenido descomprimido no parece un volcado SQL válido'];
        }

        return ['ok' => true, 'create_tables' => $createTables, 'error' => null];
    }

    /**
     * Purga respaldos viejos respetando retención híbrida (días + mínimo garantizado).
     */
    protected function purgeOldBackups(string $dir, int $retentionDays, int $minKeep): int
    {
        $files = glob("{$dir}/backup_saavedra_*.sql.gz") ?: [];
        if (count($files) <= $minKeep) {
            return 0;
        }

        // Ordenar del más reciente al más antiguo
        usort($files, static fn (string $a, string $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));

        $cutoff = time() - ($retentionDays * 86400);
        $purged = 0;

        foreach ($files as $idx => $file) {
            // Nunca borrar los últimos $minKeep respaldos más recientes
            if ($idx < $minKeep) {
                continue;
            }
            if ((@filemtime($file) ?: 0) < $cutoff) {
                if (@unlink($file)) {
                    $purged++;
                }
            }
        }

        return $purged;
    }

    /**
     * Registra un fallo y persiste el último estado para diagnóstico en Telegram.
     */
    protected function failAndRecord(
        string $source,
        string $dbName,
        string $targetDir,
        string $error,
        float $startTime
    ): array {
        $elapsed = round(microtime(true) - $startTime, 2);
        $result = [
            'success' => false,
            'source' => $source,
            'database' => $dbName,
            'target_dir' => $targetDir,
            'duration_sec' => $elapsed,
            'error' => $error,
            'finished_at' => now()->toIso8601String(),
            'finished_at_human' => now()->format('d/m/Y H:i:s'),
        ];

        $this->saveLastStatus($result);
        $this->logBackup("ERROR [{$source}] BD={$dbName}: {$error}", 'error');

        return $result;
    }

    /**
     * @return resource|null
     */
    protected function acquireExclusiveLock(string $lockPath)
    {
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
            @fwrite($handle, (string) (function_exists('getmypid') ? getmypid() : 0));
            @fflush($handle);
            return $handle;
        }
        @fclose($handle);
        return null;
    }

    /**
     * @param  resource|null  $handle
     */
    protected function releaseLock($handle): void
    {
        if (!is_resource($handle)) {
            return;
        }
        @flock($handle, LOCK_UN);
        @fclose($handle);
    }

    protected function saveLastStatus(array $payload): void
    {
        try {
            $path = storage_path('app/' . self::STATUS_FILE);
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
        } catch (\Throwable $e) {
            // Silencioso
        }
    }

    protected function logBackup(string $message, string $level = 'info'): void
    {
        try {
            Log::channel('sync')->{$level}("[LOCAL-BACKUP] {$message}");
        } catch (\Throwable $e) {
            // Silencioso
        }

        try {
            $logPath = storage_path('logs/backup_local.log');
            $time = now()->format('Y-m-d H:i:s');
            @file_put_contents($logPath, "[{$time}] [{$level}] {$message}\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            Log::{$level}("[BACKUP] {$message}");
        }
    }
}
