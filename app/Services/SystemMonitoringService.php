<?php

namespace App\Services;

use Carbon\Carbon;
use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class SystemMonitoringService
{
    public const TELEMETRY_FILE = 'sistemas_local_telemetry.json';

    /**
     * Construye el payload completo para el Dashboard de Monitoreo de Sistemas.
     *
     * @param  string  $range   Ventana temporal ('1h', '24h', '72h')
     * @param  bool    $forceRefresh
     * @param  string  $source  Servidor seleccionado para métricas de rendimiento ('auto', 'local', 'cpanel')
     */
    public function getDashboardPayload(string $range = '24h', bool $forceRefresh = false, string $source = 'auto'): array
    {
        $range = in_array($range, ['1h', '24h', '72h'], true) ? $range : '24h';
        $isCloud = SyncDeletionTracker::isCloudNode();
        $isDev = $this->isDevEnvironment();

        // Resolver servidor seleccionado por defecto según entorno
        $selectedSource = in_array($source, ['local', 'cpanel'], true)
            ? $source
            : ($isCloud || $isDev ? 'cpanel' : 'local');

        $remoteCloudMetrics = null;
        if (! $isCloud) {
            $cloudRange = ($selectedSource === 'cpanel') ? $range : '24h';
            $remoteCloudMetrics = $this->fetchRemoteNodeMetrics(
                (string) config('sync.cloud_url', ''),
                "sistemas_monitoring_cloud_sync_v2_{$cloudRange}",
                $forceRefresh,
                $cloudRange
            );
        }

        $remoteLocalMetrics = null;
        if ($isCloud) {
            $currentDisk = $this->getCurrentNodeDiskMetrics($forceRefresh);
            $cpanelDisk = $this->getCpanelDiskMetrics($forceRefresh, $currentDisk, null);
            $localTelemetry = $this->getSavedLocalTelemetry();
            $localDisk = $this->formatLocalDiskFromTelemetry($localTelemetry);
        } elseif ($isDev) {
            $localServerUrl = (string) config('sync.local_url', '');
            $localRange = ($selectedSource === 'local') ? $range : '24h';
            $remoteLocalMetrics = $this->fetchRemoteNodeMetrics(
                $localServerUrl,
                "sistemas_monitoring_local_srv_v2_{$localRange}",
                $forceRefresh,
                $localRange
            );

            if (is_array($remoteLocalMetrics) && ! empty($remoteLocalMetrics['disk']['available'])) {
                $localDisk = $remoteLocalMetrics['disk'];
                $localDisk['ping_ms'] = $remoteLocalMetrics['ping_ms'] ?? null;
                $localDisk['source'] = 'remote_local_server';
                $localDisk['source_label'] = 'Servidor Planta (en vivo)';
            } elseif (is_array($remoteCloudMetrics) && ! empty($remoteCloudMetrics['local_telemetry']['disk']['available'])) {
                $localDisk = $this->formatLocalDiskFromTelemetry($remoteCloudMetrics['local_telemetry']);
            } else {
                $localHost = parse_url($localServerUrl, PHP_URL_HOST) ?: 'servidor local';
                $tokenMissing = $this->resolveSyncToken() === '';
                $localDisk = [
                    'available' => false,
                    'source' => 'dev_remote_unavailable',
                    'source_label' => 'Sin conexión al servidor',
                    'ping_ms' => $remoteLocalMetrics['ping_ms'] ?? null,
                    'error' => $tokenMissing
                        ? "Entorno de pruebas detectado: no se lee el disco de este equipo. Configura SYNC_DEV_TOKEN o SYNC_API_TOKEN en .env para consultar el servidor real ({$localHost})."
                        : ($remoteLocalMetrics['error'] ?? "No se pudo consultar el servidor local real ({$localHost}). Verifica que el endpoint esté desplegado y accesible en red."),
                ];
            }

            $cpanelDisk = $this->getCpanelDiskMetrics($forceRefresh, null, $remoteCloudMetrics);
        } else {
            // Servidor físico real de Planta Tecámac
            $localDisk = $this->getCurrentNodeDiskMetrics($forceRefresh);
            $localDisk['source'] = 'live';
            $localDisk['source_label'] = 'Lectura en tiempo real';
            $cpanelDisk = $this->getCpanelDiskMetrics($forceRefresh, null, $remoteCloudMetrics);
        }

        // Resolver las métricas de rendimiento (view_performance_logs) del servidor SELECCIONADO
        $performance = $this->resolveSelectedPerformance(
            $selectedSource,
            $range,
            $isCloud,
            $isDev,
            $remoteCloudMetrics,
            $remoteLocalMetrics,
            $isCloud ? ($localTelemetry ?? null) : ($remoteCloudMetrics['local_telemetry'] ?? null)
        );

        $nodeType = $isCloud ? 'cpanel' : ($isDev ? 'dev' : 'local');
        $nodeLabel = $isCloud ? 'cPanel / Nube' : ($isDev ? 'Entorno de Pruebas (Dev)' : 'Servidor Local');

        return [
            'generated_at' => now()->toIso8601String(),
            'generated_at_human' => now()->format('d/m/Y H:i:s'),
            'selected_source' => $selectedSource,
            'current_node' => [
                'type' => $nodeType,
                'label' => $nodeLabel,
                'host' => request()?->getHost() ?: (string) gethostname(),
                'php_version' => PHP_VERSION,
                'os' => PHP_OS_FAMILY,
                'cpanel_uapi_configured' => $this->isCpanelUapiConfigured(),
            ],
            'local_server' => $localDisk,
            'cpanel' => $cpanelDisk,
            'performance' => $performance,
        ];
    }

    /**
     * Resuelve las métricas de rendimiento (KPIs, tendencia, rutas lentas y peticiones)
     * correspondientes al servidor seleccionado por el usuario ('local' o 'cpanel').
     */
    protected function resolveSelectedPerformance(
        string $selectedSource,
        string $range,
        bool $isCloud,
        bool $isDev,
        ?array $remoteCloudMetrics,
        ?array $remoteLocalMetrics,
        ?array $localTelemetry
    ): array {
        $canPrune = ($selectedSource === 'cpanel' && $isCloud)
            || ($selectedSource === 'local' && ! $isCloud && ! $isDev);

        if ($selectedSource === 'cpanel') {
            $sourceLabel = 'Servidor cPanel · Neubox';
            $sourceHost = (string) (parse_url((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), PHP_URL_HOST) ?: 'api.grupoindsaavedra.com');

            if ($isCloud) {
                $perf = $this->getResponseTimeMetrics($range);
                $perf['source'] = 'cpanel';
                $perf['source_label'] = $sourceLabel;
                $perf['source_host'] = $sourceHost;
                $perf['source_mode'] = 'En vivo';
                $perf['available'] = true;
                $perf['can_prune'] = true;

                return $perf;
            }

            if (is_array($remoteCloudMetrics) && is_array($remoteCloudMetrics['performance'] ?? null)) {
                $perf = $remoteCloudMetrics['performance'];
                $perf['source'] = 'cpanel';
                $perf['source_label'] = $sourceLabel;
                $perf['source_host'] = $sourceHost;
                $perf['source_mode'] = 'Remoto en vivo (Sync API)';
                $perf['available'] = true;
                $perf['can_prune'] = false;

                return $perf;
            }

            $cloudErr = (! empty($remoteCloudMetrics['disk']['available']))
                ? 'cPanel respondió disco pero aún no tiene desplegada la consulta de tiempos de respuesta remotos.'
                : ($remoteCloudMetrics['error'] ?? 'No se pudieron consultar los tiempos de respuesta de cPanel.');

            return $this->emptyPerformancePayload(
                $range,
                'cpanel',
                $sourceLabel,
                $sourceHost,
                $cloudErr
            );
        }

        // selectedSource === 'local'
        $sourceLabel = 'Servidor Local · Planta Tecámac';
        $sourceHost = (string) (parse_url((string) config('sync.local_url', 'http://192.168.1.81'), PHP_URL_HOST) ?: '192.168.1.81');

        if (! $isCloud && ! $isDev) {
            $perf = $this->getResponseTimeMetrics($range);
            $perf['source'] = 'local';
            $perf['source_label'] = $sourceLabel;
            $perf['source_host'] = (string) gethostname();
            $perf['source_mode'] = 'En vivo';
            $perf['available'] = true;
            $perf['can_prune'] = true;

            return $perf;
        }

        // Desde Dev en LAN: lectura remota en vivo desde 192.168.1.81
        if (is_array($remoteLocalMetrics) && is_array($remoteLocalMetrics['performance'] ?? null)) {
            $perf = $remoteLocalMetrics['performance'];
            $perf['source'] = 'local';
            $perf['source_label'] = $sourceLabel;
            $perf['source_host'] = (string) ($remoteLocalMetrics['hostname'] ?? $sourceHost);
            $perf['source_mode'] = 'Remoto en vivo (Planta)';
            $perf['available'] = true;
            $perf['can_prune'] = false;

            return $perf;
        }

        // Desde cPanel (o Dev fuera de LAN): leer telemetría empujada por saavedra:sync
        if (is_array($localTelemetry)) {
            $byRange = $localTelemetry['performance_by_range'] ?? null;
            $snapPerf = (is_array($byRange) && is_array($byRange[$range] ?? null))
                ? $byRange[$range]
                : ($localTelemetry['performance'] ?? null);

            if (is_array($snapPerf)) {
                $perf = $snapPerf;
                $perf['source'] = 'local';
                $perf['source_label'] = $sourceLabel;
                $perf['source_host'] = (string) ($localTelemetry['hostname'] ?? $sourceHost);
                $perf['source_mode'] = 'Telemetría sync';
                $perf['reported_at'] = $localTelemetry['reported_at'] ?? null;
                $perf['available'] = true;
                $perf['can_prune'] = false;

                return $perf;
            }
        }

        $localErr = $isCloud
            ? 'Esperando telemetría de tiempos de respuesta desde Planta Tecámac (se envía en cada saavedra:sync).'
            : ((! empty($remoteLocalMetrics['disk']['available']))
                ? "El servidor local ({$sourceHost}) respondió disco pero aún no tiene desplegada la consulta de tiempos de respuesta remotos."
                : ($remoteLocalMetrics['error'] ?? "No se pudieron consultar los tiempos de respuesta del servidor local ({$sourceHost})."));

        return $this->emptyPerformancePayload(
            $range,
            'local',
            $sourceLabel,
            $sourceHost,
            $localErr
        );
    }

    /**
     * Estructura vacía consistente cuando no hay telemetría/conexión de rendimiento del nodo elegido.
     */
    protected function emptyPerformancePayload(
        string $range,
        string $source,
        string $sourceLabel,
        string $sourceHost,
        string $error
    ): array {
        return [
            'available' => false,
            'table_exists' => false,
            'range' => $range,
            'source' => $source,
            'source_label' => $sourceLabel,
            'source_host' => $sourceHost,
            'source_mode' => 'Sin datos',
            'can_prune' => false,
            'error' => $error,
            'summary' => [
                'total_requests' => 0,
                'avg_ms' => 0,
                'min_ms' => 0,
                'max_ms' => 0,
                'p95_ms' => 0,
                'fast_count' => 0,
                'moderate_count' => 0,
                'slow_count' => 0,
                'error_count' => 0,
                'status' => 'ok',
            ],
            'series' => [],
            'top_slow_routes' => [],
            'recent_requests' => [],
        ];
    }

    /**
     * Genera el paquete de métricas para responder en GET /api/sync/server-metrics.
     */
    public function getRemoteApiPayload(string $range = '24h'): array
    {
        $range = in_array($range, ['1h', '24h', '72h'], true) ? $range : '24h';
        $isCloud = SyncDeletionTracker::isCloudNode();
        $currentDisk = $this->getCurrentNodeDiskMetrics(false);
        $diskPayload = $isCloud
            ? $this->getCpanelDiskMetrics(false, $currentDisk, null)
            : $currentDisk;

        $perfFull = $this->getResponseTimeMetrics($range);
        $perfSummary = $perfFull['summary'];
        $perfSummary['reported_at'] = now()->toIso8601String();

        $payload = [
            'node' => $isCloud ? 'cpanel' : 'local',
            'hostname' => (string) gethostname(),
            'php_version' => PHP_VERSION,
            'os' => PHP_OS_FAMILY,
            'disk' => $diskPayload,
            'response_summary' => $perfSummary,
            'performance' => $perfFull,
            'reported_at' => now()->toIso8601String(),
        ];

        if ($isCloud) {
            $payload['local_telemetry'] = $this->getSavedLocalTelemetry();
        }

        return $payload;
    }

    /**
     * Construye el snapshot ligero que el servidor local empuja a cPanel durante saavedra:sync.
     * Evita URLs (http://) y barras invertidas (C:\) para no disparar reglas WAF/ModSecurity en Neubox.
     */
    public function buildTelemetrySnapshot(): array
    {
        $disk = $this->getCurrentNodeDiskMetrics(false);
        if (isset($disk['drive']) && is_string($disk['drive'])) {
            $disk['drive'] = str_replace('\\', '', $disk['drive']);
        }

        // Incluir métricas por ventana (1h, 24h, 72h) de forma compacta (<10 KB) y segura contra WAF
        $limits = [
            '1h' => [5, 5],
            '24h' => [6, 8],
            '72h' => [5, 5],
        ];
        $perfByRange = [];
        foreach ($limits as $r => [$topLim, $recLim]) {
            $perfByRange[$r] = $this->sanitizePerformanceForTelemetry($this->getResponseTimeMetrics($r, $topLim, $recLim));
        }

        $perfSummary = $perfByRange['24h']['summary'];
        $perfSummary['reported_at'] = now()->toIso8601String();

        return [
            'node' => 'local',
            'hostname' => (string) gethostname(),
            'php_version' => PHP_VERSION,
            'os' => PHP_OS_FAMILY,
            'disk' => $disk,
            'response_summary' => $perfSummary,
            'performance_by_range' => $perfByRange,
            'reported_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Compacta y sanitiza métricas de telemetría para mantener el POST <10 KB
     * y evitar falsos positivos WAF/ModSecurity en Neubox.
     */
    protected function sanitizePerformanceForTelemetry(array $perf): array
    {
        $cleanStr = static function ($val, int $max = 70): string {
            $s = (string) ($val ?? '');
            $qPos = strpos($s, '?');
            if ($qPos !== false) {
                $s = substr($s, 0, $qPos);
            }
            $s = str_replace(['\\', 'http://', 'https://'], ['', '', ''], $s);

            return mb_substr($s, 0, $max);
        };

        // Downsample serie si supera 18 puntos (ej. ventana 72h)
        $series = is_array($perf['series'] ?? null) ? $perf['series'] : [];
        if (count($series) > 18) {
            $chunkSize = (int) ceil(count($series) / 18);
            $compactSeries = [];
            foreach (array_chunk($series, $chunkSize) as $chunk) {
                $hits = 0;
                $weightedAvg = 0.0;
                $maxMs = 0.0;
                foreach ($chunk as $pt) {
                    $h = max(1, (int) ($pt['hits'] ?? 1));
                    $hits += $h;
                    $weightedAvg += ((float) ($pt['avg_ms'] ?? 0)) * $h;
                    $maxMs = max($maxMs, (float) ($pt['max_ms'] ?? 0));
                }
                $compactSeries[] = [
                    'label' => (string) ($chunk[0]['label'] ?? ''),
                    'avg_ms' => round($weightedAvg / max(1, $hits), 1),
                    'max_ms' => round($maxMs, 1),
                    'hits' => $hits,
                ];
            }
            $perf['series'] = $compactSeries;
        } else {
            $perf['series'] = array_map(static fn ($pt) => [
                'label' => (string) ($pt['label'] ?? ''),
                'avg_ms' => (float) ($pt['avg_ms'] ?? 0),
                'max_ms' => (float) ($pt['max_ms'] ?? 0),
                'hits' => (int) ($pt['hits'] ?? 0),
            ], $series);
        }

        $top = [];
        foreach (($perf['top_slow_routes'] ?? []) as $row) {
            $top[] = [
                'route' => $cleanStr($row['route'] ?? ''),
                'url' => $cleanStr($row['url'] ?? ''),
                'vista' => $cleanStr($row['vista'] ?? ''),
                'hits' => (int) ($row['hits'] ?? 0),
                'avg_ms' => (float) ($row['avg_ms'] ?? 0),
                'max_ms' => (float) ($row['max_ms'] ?? 0),
                'status' => (string) ($row['status'] ?? 'ok'),
                'last_seen' => (string) ($row['last_seen'] ?? '—'),
            ];
        }
        $perf['top_slow_routes'] = $top;

        $recent = [];
        foreach (($perf['recent_requests'] ?? []) as $row) {
            $recent[] = [
                'url' => $cleanStr($row['url'] ?? ''),
                'ruta' => $cleanStr($row['ruta'] ?? ''),
                'vista' => $cleanStr($row['vista'] ?? ''),
                'metodo' => (string) ($row['metodo'] ?? 'GET'),
                'tiempo_ms' => (float) ($row['tiempo_ms'] ?? 0),
                'matricula' => $cleanStr($row['matricula'] ?? '—', 24),
                'status_code' => (int) ($row['status_code'] ?? 200),
                'status' => (string) ($row['status'] ?? 'ok'),
                'created_at' => (string) ($row['created_at'] ?? '—'),
            ];
        }
        $perf['recent_requests'] = $recent;

        return $perf;
    }

    /**
     * Persiste la telemetría recibida del servidor local en storage/app/sistemas_local_telemetry.json.
     */
    public function saveLocalTelemetry(array $payload): void
    {
        $path = storage_path('app/' . self::TELEMETRY_FILE);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        $payload['received_at'] = now()->toIso8601String();
        @file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * Recupera el último snapshot de telemetría del servidor local almacenado en cPanel.
     */
    public function getSavedLocalTelemetry(): ?array
    {
        $path = storage_path('app/' . self::TELEMETRY_FILE);
        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) @file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Mide el espacio en disco del nodo actual (partición + desglose de carpetas y MySQL).
     */
    public function getCurrentNodeDiskMetrics(bool $forceRefresh = false): array
    {
        $configuredPath = trim((string) config('services.monitoring.local_disk_path', ''));
        $targetPath = $configuredPath !== '' && file_exists($configuredPath) ? $configuredPath : base_path();

        $totalBytes = @disk_total_space($targetPath);
        $freeBytes = @disk_free_space($targetPath);

        if ($totalBytes === false || $freeBytes === false || $totalBytes <= 0) {
            return [
                'available' => false,
                'source' => 'live',
                'source_label' => 'Lectura directa',
                'error' => 'No se pudo consultar el espacio en disco del servidor.',
                'path' => $targetPath,
            ];
        }

        $totalBytes = (float) $totalBytes;
        $freeBytes = (float) $freeBytes;
        $usedBytes = max(0.0, $totalBytes - $freeBytes);
        $usedPercent = round(($usedBytes / $totalBytes) * 100, 1);

        $breakdown = $this->getStorageBreakdown($forceRefresh);
        $driveLabel = $this->resolveDriveLabel($targetPath);

        return [
            'available' => true,
            'unlimited' => false,
            'source' => 'live',
            'source_label' => 'Lectura en tiempo real',
            'hostname' => (string) gethostname(),
            'drive' => $driveLabel,
            'os' => PHP_OS_FAMILY,
            'php_version' => PHP_VERSION,
            'total_bytes' => $totalBytes,
            'used_bytes' => $usedBytes,
            'free_bytes' => $freeBytes,
            'total_human' => $this->formatBytes($totalBytes),
            'used_human' => $this->formatBytes($usedBytes),
            'free_human' => $this->formatBytes($freeBytes),
            'used_percent' => $usedPercent,
            'status' => $this->resolveDiskStatus($usedPercent),
            'breakdown' => $breakdown,
            'reported_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Obtiene el espacio en disco de cPanel:
     * 1° Prioridad: cPanel UAPI (cuota exacta contratada).
     * 2° Fallback: Sync API remoto o lectura directa si estamos en cPanel.
     */
    public function getCpanelDiskMetrics(
        bool $forceRefresh = false,
        ?array $currentCloudDisk = null,
        ?array $remoteSyncMetrics = null
    ): array {
        $cacheKey = 'sistemas_monitoring_cpanel_uapi_v1';
        $ttl = max(15, (int) config('services.monitoring.cache_ttl_seconds', 60));

        // 1. Intentar cPanel UAPI si está configurado
        if ($this->isCpanelUapiConfigured()) {
            $uapi = ! $forceRefresh ? $this->safeCacheGet($cacheKey) : null;
            if (! is_array($uapi)) {
                $uapi = $this->queryCpanelUapi();
                $this->safeCachePut($cacheKey, $uapi, $ttl);
            }

            if (! empty($uapi['available'])) {
                // Enriquecer con desglose de BD/documentación si está disponible (en nube o vía Sync API)
                $extraBreakdown = $currentCloudDisk['breakdown']
                    ?? ($remoteSyncMetrics['disk']['breakdown'] ?? null);

                if (is_array($extraBreakdown)) {
                    $uapi['breakdown'] = array_merge($uapi['breakdown'] ?? [], $extraBreakdown);
                }

                return $uapi;
            }
        }

        // 2. Lectura nativa en cPanel (sin API Token): datastore ~/.cpanel/datastore/*quota* o cuota configurada
        if ($currentCloudDisk !== null) {
            $nativeQuota = $this->readNativeCpanelQuota($forceRefresh);
            if (! empty($nativeQuota['available'])) {
                if (is_array($currentCloudDisk['breakdown'] ?? null)) {
                    $nativeQuota['breakdown'] = array_merge($nativeQuota['breakdown'] ?? [], $currentCloudDisk['breakdown']);
                }

                return $nativeQuota;
            }

            if (! empty($currentCloudDisk['available'])) {
                $fallback = $currentCloudDisk;
                $fallback['source'] = 'cpanel_fs_fallback';
                $fallback['source_label'] = 'Partición servidor cPanel';
                $fallback['uapi_hint'] = 'Opcional: define CPANEL_QUOTA_GB=96 en .env de cPanel para mostrar el porcentaje exacto de tu plan.';

                return $fallback;
            }
        }

        // 3. Consulta vía endpoint protegido Sync API (cuando estamos en Servidor Local o Dev)
        if (is_array($remoteSyncMetrics) && ! empty($remoteSyncMetrics['disk']['available'])) {
            $remoteDisk = $remoteSyncMetrics['disk'];
            $remoteDisk['ping_ms'] = $remoteSyncMetrics['ping_ms'] ?? null;

            if (! in_array($remoteDisk['source'] ?? '', ['cpanel_uapi', 'cpanel_datastore', 'cpanel_quota_env'], true)) {
                $remoteDisk['source'] = 'sync_api_fallback';
                $remoteDisk['source_label'] = 'Sync API (cPanel)';
            }

            return $remoteDisk;
        }

        $reason = empty($this->resolveSyncToken())
            ? 'Configura SYNC_DEV_TOKEN o SYNC_API_TOKEN en .env para consultar el servidor cPanel.'
            : ($remoteSyncMetrics['error'] ?? 'No se pudo conectar con la API de cPanel.');

        return [
            'available' => false,
            'source' => 'unavailable',
            'source_label' => 'Sin conexión',
            'error' => $reason,
            'ping_ms' => $remoteSyncMetrics['ping_ms'] ?? null,
            'uapi_hint' => null,
        ];
    }

    /**
     * Consulta la tabla view_performance_logs para estadísticas, tendencia, top rutas y peticiones recientes.
     */
    public function getResponseTimeMetrics(string $range = '24h', int $topLimit = 10, int $recentLimit = 30): array
    {
        if (! Schema::hasTable('view_performance_logs')) {
            return [
                'table_exists' => false,
                'range' => $range,
                'summary' => [
                    'total_requests' => 0,
                    'avg_ms' => 0,
                    'min_ms' => 0,
                    'max_ms' => 0,
                    'p95_ms' => 0,
                    'fast_count' => 0,
                    'moderate_count' => 0,
                    'slow_count' => 0,
                    'error_count' => 0,
                    'status' => 'ok',
                ],
                'series' => [],
                'top_slow_routes' => [],
                'recent_requests' => [],
            ];
        }

        [$since, $bucketSql, $bucketLabelFormat] = $this->resolveRangeWindow($range);

        $summary = $this->computeSummarySince($since);

        // Serie temporal agrupada
        $seriesRows = DB::table('view_performance_logs')
            ->selectRaw("{$bucketSql} as bucket_key")
            ->selectRaw('ROUND(AVG(tiempo_ms), 1) as avg_ms')
            ->selectRaw('ROUND(MAX(tiempo_ms), 1) as max_ms')
            ->selectRaw('COUNT(*) as hits')
            ->where('created_at', '>=', $since)
            ->groupBy('bucket_key')
            ->orderBy('bucket_key', 'asc')
            ->get();

        $series = [];
        foreach ($seriesRows as $row) {
            try {
                $label = Carbon::parse($row->bucket_key)->format($bucketLabelFormat);
            } catch (\Throwable $e) {
                $label = (string) $row->bucket_key;
            }

            $series[] = [
                'bucket' => (string) $row->bucket_key,
                'label' => $label,
                'avg_ms' => (float) $row->avg_ms,
                'max_ms' => (float) $row->max_ms,
                'hits' => (int) $row->hits,
            ];
        }

        // Top 10 rutas / vistas más lentas
        $topSlowRows = DB::table('view_performance_logs')
            ->selectRaw("COALESCE(NULLIF(ruta, ''), url) as route_key")
            ->selectRaw('MAX(url) as sample_url')
            ->selectRaw('MAX(vista) as vista')
            ->selectRaw('COUNT(*) as hits')
            ->selectRaw('ROUND(AVG(tiempo_ms), 1) as avg_ms')
            ->selectRaw('ROUND(MAX(tiempo_ms), 1) as max_ms')
            ->selectRaw('MAX(created_at) as last_seen')
            ->where('created_at', '>=', $since)
            ->groupBy('route_key')
            ->orderByDesc('avg_ms')
            ->limit($topLimit)
            ->get();

        $topSlowRoutes = [];
        foreach ($topSlowRows as $row) {
            $avg = (float) $row->avg_ms;
            $topSlowRoutes[] = [
                'route' => (string) $row->route_key,
                'url' => (string) ($row->sample_url ?? ''),
                'vista' => (string) ($row->vista ?: '—'),
                'hits' => (int) $row->hits,
                'avg_ms' => $avg,
                'max_ms' => (float) $row->max_ms,
                'status' => $this->resolveLatencyStatus($avg),
                'last_seen' => $row->last_seen ? Carbon::parse($row->last_seen)->format('d/m H:i:s') : '—',
            ];
        }

        // Últimas 30 peticiones registradas en la ventana
        $recentRows = DB::table('view_performance_logs')
            ->select([
                'id',
                'url',
                'ruta',
                'vista',
                'metodo',
                'tiempo_ms',
                'matricula',
                'status_code',
                'created_at',
            ])
            ->where('created_at', '>=', $since)
            ->orderByDesc('id')
            ->limit($recentLimit)
            ->get();

        $recentRequests = [];
        foreach ($recentRows as $row) {
            $ms = round((float) $row->tiempo_ms, 1);
            $recentRequests[] = [
                'id' => (int) $row->id,
                'url' => (string) $row->url,
                'ruta' => (string) ($row->ruta ?: $row->url),
                'vista' => (string) ($row->vista ?: '—'),
                'metodo' => (string) $row->metodo,
                'tiempo_ms' => $ms,
                'status' => $this->resolveLatencyStatus($ms),
                'matricula' => (string) ($row->matricula ?: 'Sistema'),
                'status_code' => (int) $row->status_code,
                'created_at' => $row->created_at ? Carbon::parse($row->created_at)->format('d/m H:i:s') : '—',
            ];
        }

        return [
            'table_exists' => true,
            'range' => $range,
            'summary' => $summary,
            'series' => $series,
            'top_slow_routes' => $topSlowRoutes,
            'recent_requests' => $recentRequests,
        ];
    }

    /**
     * Resumen compacto de view_performance_logs (usado para telemetría y comparativa remota).
     */
    public function getResponseTimeSummary(string $range = '24h'): array
    {
        if (! Schema::hasTable('view_performance_logs')) {
            return [
                'total_requests' => 0,
                'avg_ms' => 0,
                'min_ms' => 0,
                'max_ms' => 0,
                'p95_ms' => 0,
                'slow_count' => 0,
                'reported_at' => now()->toIso8601String(),
            ];
        }

        [$since] = $this->resolveRangeWindow($range);
        $summary = $this->computeSummarySince($since);
        $summary['reported_at'] = now()->toIso8601String();

        return $summary;
    }

    /**
     * Determina si la instancia actual corre en una máquina de desarrollo/pruebas
     * en lugar del servidor físico de Planta Tecámac o cPanel.
     */
    public function isDevEnvironment(): bool
    {
        if (SyncDeletionTracker::isCloudNode()) {
            return false;
        }

        if ((bool) config('sync.is_dev', false)) {
            return true;
        }

        $localHost = strtolower((string) (parse_url((string) config('sync.local_url', ''), PHP_URL_HOST) ?? ''));
        $reqHost = '';
        if (! app()->runningInConsole()) {
            try {
                $reqHost = strtolower((string) request()->getHost());
            } catch (\Throwable $e) {
                $reqHost = '';
            }
        }
        $appHost = strtolower((string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?? ''));
        $activeHost = $reqHost !== '' ? $reqHost : $appHost;

        $isLoopback = in_array($activeHost, ['127.0.0.1', 'localhost', '::1'], true);
        if ($isLoopback && $localHost !== '' && ! in_array($localHost, ['127.0.0.1', 'localhost', '::1'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Lee la cuota exacta de la cuenta cPanel sin API Token (compatible con Neubox compartido):
     * 1° Datastore nativo de cPanel (~/.cpanel/datastore/*quota*).
     * 2° Comando `quota -v` si shell_exec está habilitado.
     * 3° Cuota manual CPANEL_QUOTA_GB en .env + tamaño real del directorio de cuenta / proyecto.
     */
    protected function readNativeCpanelQuota(bool $forceRefresh = false): array
    {
        $cacheKey = 'sistemas_monitoring_cpanel_native_quota_v1';
        $ttl = max(60, (int) config('services.monitoring.cache_ttl_seconds', 60));

        if (! $forceRefresh) {
            $cached = $this->safeCacheGet($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $homeDir = $this->resolveCpanelHomeDir();
        $accountUser = $homeDir !== '' ? basename($homeDir) : (string) config('services.cpanel.user', '');

        // 1. Buscar archivos de caché de cuota generados por cPanel en ~/.cpanel/datastore/
        if ($homeDir !== '') {
            $datastoreDir = rtrim($homeDir, '/\\') . '/.cpanel/datastore';
            if (@is_dir($datastoreDir)) {
                $candidates = @glob($datastoreDir . '/*quota*') ?: [];
                usort($candidates, fn ($a, $b) => (@filemtime($b) ?: 0) <=> (@filemtime($a) ?: 0));

                foreach ($candidates as $file) {
                    if (! @is_file($file) || ! @is_readable($file)) {
                        continue;
                    }
                    $raw = (string) @file_get_contents($file);
                    $parsed = $this->parseCpanelQuotaText($raw);
                    if ($parsed !== null) {
                        $result = $this->buildCpanelQuotaResult(
                            $parsed['used_bytes'],
                            $parsed['limit_bytes'],
                            $parsed['inodes_used'] ?? null,
                            $parsed['inodes_limit'] ?? null,
                            'cpanel_datastore',
                            'Cuota cPanel (Neubox)',
                            $accountUser
                        );
                        $this->safeCachePut($cacheKey, $result, $ttl);

                        return $result;
                    }
                }
            }
        }

        // 2. Intentar comando `quota -v` si shell_exec no está bloqueado en PHP
        if (PHP_OS_FAMILY === 'Linux' && function_exists('shell_exec')) {
            $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));
            if (! in_array('shell_exec', $disabled, true)) {
                $raw = (string) @shell_exec('quota -v 2>/dev/null');
                $parsed = $this->parseCpanelQuotaText($raw);
                if ($parsed !== null) {
                    $result = $this->buildCpanelQuotaResult(
                        $parsed['used_bytes'],
                        $parsed['limit_bytes'],
                        $parsed['inodes_used'] ?? null,
                        $parsed['inodes_limit'] ?? null,
                        'cpanel_datastore',
                        'Cuota cPanel (Neubox)',
                        $accountUser
                    );
                    $this->safeCachePut($cacheKey, $result, $ttl);

                    return $result;
                }
            }
        }

        // 3. Respaldo opcional con CPANEL_QUOTA_GB configurado en .env (ej. CPANEL_QUOTA_GB=96)
        $quotaGb = (float) config('services.cpanel.quota_gb', 0);
        if ($quotaGb > 0) {
            $limitBytes = $quotaGb * 1024 * 1024 * 1024;
            $scanDir = ($homeDir !== '' && @is_dir($homeDir)) ? $homeDir : base_path();
            $usedBytes = $this->calculateDirectorySize($scanDir) + $this->getDatabaseSizeBytes();

            $result = $this->buildCpanelQuotaResult(
                $usedBytes,
                $limitBytes,
                null,
                null,
                'cpanel_quota_env',
                'Cuota cPanel (' . rtrim(rtrim(number_format($quotaGb, 1, '.', ''), '0'), '.') . ' GB)',
                $accountUser
            );
            $this->safeCachePut($cacheKey, $result, max(300, $ttl));

            return $result;
        }

        return ['available' => false];
    }

    /**
     * Resuelve el directorio raíz de la cuenta cPanel (ej. /home/grupoi67).
     */
    protected function resolveCpanelHomeDir(): string
    {
        $configured = trim((string) config('services.cpanel.home_dir', ''));
        if ($configured !== '' && @is_dir($configured)) {
            return rtrim($configured, '/\\');
        }

        $base = base_path();
        if (preg_match('#^(/home\d*/[^/]+)#', $base, $m)) {
            return $m[1];
        }

        $envHome = trim((string) (getenv('HOME') ?: ($_SERVER['HOME'] ?? '')));
        if ($envHome !== '' && @is_dir($envHome)) {
            return rtrim($envHome, '/\\');
        }

        return '';
    }

    /**
     * Parsea la salida estándar de `quota -v` o archivos de caché de cuota en ~/.cpanel/datastore/.
     *
     * @return array{used_bytes: float, limit_bytes: float, inodes_used: ?int, inodes_limit: ?int}|null
     */
    public function parseCpanelQuotaText(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        // Caso JSON (algunas versiones de datastore cPanel guardan JSON)
        if ($raw[0] === '{') {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
                if (isset($data['megabytes_used'])) {
                    $usedBytes = (float) $data['megabytes_used'] * 1024 * 1024;
                    $limitBytes = (float) ($data['megabyte_limit'] ?? 0) * 1024 * 1024;

                    return [
                        'used_bytes' => $usedBytes,
                        'limit_bytes' => $limitBytes,
                        'inodes_used' => isset($data['inodes_used']) ? (int) $data['inodes_used'] : null,
                        'inodes_limit' => isset($data['inode_limit']) ? (int) $data['inode_limit'] : null,
                    ];
                }
            }
        }

        // Caso texto plano de `quota -v` (1K-blocks: blocks quota limit [grace] files quota limit)
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || stripos($trimmed, 'Filesystem') !== false || stripos($trimmed, 'Disk quotas') !== false) {
                continue;
            }

            if (preg_match('/^(?:\/\S+\s+)?(\d+)\*?\s+(\d+)\s+(\d+)(?:\s+(?:\d+\S*|none|-))?\s+(\d+)\*?\s+(\d+)\s+(\d+)/', $trimmed, $m)) {
                $usedKb = (float) $m[1];
                $softKb = (float) $m[2];
                $hardKb = (float) $m[3];
                $limitKb = $hardKb > 0 ? $hardKb : $softKb;

                $inodesUsed = (int) $m[4];
                $inodesLimit = max((int) $m[5], (int) $m[6]);

                return [
                    'used_bytes' => $usedKb * 1024,
                    'limit_bytes' => $limitKb * 1024,
                    'inodes_used' => $inodesUsed,
                    'inodes_limit' => $inodesLimit > 0 ? $inodesLimit : null,
                ];
            }
        }

        return null;
    }

    /**
     * Formatea el resultado estandarizado de cuota cPanel.
     */
    protected function buildCpanelQuotaResult(
        float $usedBytes,
        float $limitBytes,
        ?int $inodesUsed,
        ?int $inodesLimit,
        string $source,
        string $sourceLabel,
        string $accountUser = ''
    ): array {
        $unlimited = $limitBytes <= 0;
        $freeBytes = $unlimited ? 0.0 : max(0.0, $limitBytes - $usedBytes);
        $usedPercent = $unlimited ? 0.0 : min(100.0, round(($usedBytes / $limitBytes) * 100, 1));

        $breakdown = [];
        if ($inodesUsed !== null) {
            $breakdown['inodes'] = [
                'label' => 'Inodos',
                'value' => number_format($inodesUsed)
                    . ($inodesLimit ? ' / ' . number_format($inodesLimit) : ''),
            ];
        }

        return [
            'available' => true,
            'unlimited' => $unlimited,
            'source' => $source,
            'source_label' => $sourceLabel,
            'hostname' => (string) (parse_url((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), PHP_URL_HOST) ?: gethostname()),
            'drive' => $accountUser !== '' ? "Cuenta {$accountUser}" : 'Cuenta cPanel',
            'os' => PHP_OS_FAMILY,
            'total_bytes' => $limitBytes,
            'used_bytes' => $usedBytes,
            'free_bytes' => $freeBytes,
            'total_human' => $unlimited ? 'Ilimitado' : $this->formatBytes($limitBytes),
            'used_human' => $this->formatBytes($usedBytes),
            'free_human' => $unlimited ? 'Sin límite fijo' : $this->formatBytes($freeBytes),
            'used_percent' => $usedPercent,
            'status' => $unlimited ? 'ok' : $this->resolveDiskStatus($usedPercent),
            'breakdown' => $breakdown,
            'reported_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Indica si las credenciales de cPanel UAPI están configuradas.
     */
    public function isCpanelUapiConfigured(): bool
    {
        $host = trim((string) config('services.cpanel.host', ''));
        $user = trim((string) config('services.cpanel.user', ''));
        $token = trim((string) config('services.cpanel.api_token', ''));

        return $host !== '' && $user !== '' && $token !== '';
    }

    /**
     * Ejecuta la consulta oficial a cPanel UAPI (Quota/get_quota_info y DiskUsage/get_disk_usage).
     */
    protected function queryCpanelUapi(): array
    {
        $host = trim((string) config('services.cpanel.host', ''));
        $port = (int) config('services.cpanel.port', 2083);
        $user = trim((string) config('services.cpanel.user', ''));
        $token = trim((string) config('services.cpanel.api_token', ''));
        $sslVerify = (bool) config('services.cpanel.ssl_verify', false);
        $timeout = max(2, (int) config('services.cpanel.timeout', 6));

        $baseUrl = "https://{$host}:{$port}/execute";
        $headers = [
            'Authorization' => "cpanel {$user}:{$token}",
            'Accept' => 'application/json',
        ];

        $started = microtime(true);

        try {
            $resp = Http::withHeaders($headers)
                ->withOptions(['verify' => $sslVerify])
                ->timeout($timeout)
                ->get("{$baseUrl}/Quota/get_quota_info");

            $pingMs = round((microtime(true) - $started) * 1000, 1);

            if (! $resp->successful()) {
                return [
                    'available' => false,
                    'error' => "cPanel UAPI respondió HTTP {$resp->status()}.",
                    'ping_ms' => $pingMs,
                ];
            }

            $json = $resp->json();
            if (! is_array($json) || empty($json['status']) || ! isset($json['data']) || ! is_array($json['data'])) {
                $errMsg = is_array($json['errors'] ?? null) ? implode('; ', $json['errors']) : 'Respuesta UAPI inválida.';

                return [
                    'available' => false,
                    'error' => $errMsg,
                    'ping_ms' => $pingMs,
                ];
            }

            $data = $json['data'];
            $usedMb = (float) ($data['megabytes_used'] ?? 0);
            $limitMb = (float) ($data['megabyte_limit'] ?? 0);
            $unlimited = $limitMb <= 0;

            $usedBytes = $usedMb * 1024 * 1024;
            $totalBytes = $unlimited ? 0.0 : ($limitMb * 1024 * 1024);
            $freeBytes = $unlimited ? 0.0 : max(0.0, $totalBytes - $usedBytes);
            $usedPercent = $unlimited ? 0.0 : round(($usedBytes / $totalBytes) * 100, 1);

            $breakdown = [];
            if (isset($data['inodes_used'])) {
                $inodesLimit = (int) ($data['inode_limit'] ?? 0);
                $breakdown['inodes'] = [
                    'label' => 'Inodos',
                    'value' => number_format((int) $data['inodes_used'])
                        . ($inodesLimit > 0 ? ' / ' . number_format($inodesLimit) : ''),
                ];
            }

            return [
                'available' => true,
                'unlimited' => $unlimited,
                'source' => 'cpanel_uapi',
                'source_label' => 'cPanel UAPI (Cuota oficial)',
                'hostname' => $host,
                'drive' => "Cuenta {$user}",
                'total_bytes' => $totalBytes,
                'used_bytes' => $usedBytes,
                'free_bytes' => $freeBytes,
                'total_human' => $unlimited ? 'Ilimitado' : $this->formatBytes($totalBytes),
                'used_human' => $this->formatBytes($usedBytes),
                'free_human' => $unlimited ? 'Sin límite fijo' : $this->formatBytes($freeBytes),
                'used_percent' => $usedPercent,
                'status' => $unlimited ? 'ok' : $this->resolveDiskStatus($usedPercent),
                'ping_ms' => $pingMs,
                'breakdown' => $breakdown,
                'reported_at' => now()->toIso8601String(),
            ];
        } catch (\Throwable $e) {
            Log::warning('[SystemMonitoring] Fallo al consultar cPanel UAPI', [
                'host' => $host,
                'error' => $e->getMessage(),
            ]);

            return [
                'available' => false,
                'error' => 'No se pudo conectar con cPanel UAPI.',
                'ping_ms' => round((microtime(true) - $started) * 1000, 1),
            ];
        }
    }

    /**
     * Consulta las métricas remotas de otro nodo (cPanel o Servidor Local Planta)
     * vía GET {baseUrl}/api/sync/server-metrics con X-Sync-Token.
     */
    protected function fetchRemoteNodeMetrics(string $baseUrl, string $cacheKey, bool $forceRefresh = false, string $range = '24h'): ?array
    {
        $token = $this->resolveSyncToken();
        $cleanUrl = rtrim(trim($baseUrl), '/');

        if ($token === '' || $cleanUrl === '') {
            return null;
        }

        $ttl = max(15, (int) config('services.monitoring.cache_ttl_seconds', 60));

        if (! $forceRefresh) {
            $cached = $this->safeCacheGet($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $started = microtime(true);
        $targetHost = parse_url($cleanUrl, PHP_URL_HOST) ?: $cleanUrl;

        try {
            $resp = Http::withHeaders([
                'X-Sync-Token' => $token,
                'Accept' => 'application/json',
            ])
                ->withOptions(['verify' => (bool) config('sync.ssl_verify', false)])
                ->timeout(max(6, (int) config('sync.ping_timeout', 4)))
                ->get("{$cleanUrl}/api/sync/server-metrics", ['range' => $range]);

            $pingMs = round((microtime(true) - $started) * 1000, 1);

            if (! $resp->successful()) {
                return [
                    'available' => false,
                    'ping_ms' => $pingMs,
                    'error' => "El servidor ({$targetHost}) respondió HTTP {$resp->status()}.",
                ];
            }

            $data = $resp->json();
            if (! is_array($data) || empty($data['success'])) {
                return [
                    'available' => false,
                    'ping_ms' => $pingMs,
                    'error' => "Respuesta inválida desde {$targetHost}.",
                ];
            }

            $payload = $data['data'] ?? [];
            $payload['ping_ms'] = $pingMs;
            $this->safeCachePut($cacheKey, $payload, $ttl);

            return $payload;
        } catch (\Throwable $e) {
            return [
                'available' => false,
                'ping_ms' => round((microtime(true) - $started) * 1000, 1),
                'error' => "Sin conexión con el servidor ({$targetHost}).",
            ];
        }
    }

    /**
     * Adapta la telemetría guardada en cPanel al formato de tarjeta de Servidor Local.
     */
    protected function formatLocalDiskFromTelemetry(?array $telemetry): array
    {
        if (! is_array($telemetry) || empty($telemetry['disk']['available'])) {
            return [
                'available' => false,
                'source' => 'telemetry_pending',
                'source_label' => 'Esperando telemetría',
                'error' => 'Aún no se ha recibido reporte del servidor local vía saavedra:sync.',
            ];
        }

        $disk = $telemetry['disk'];
        $reportedAt = $telemetry['reported_at'] ?? ($telemetry['received_at'] ?? null);
        $ageMinutes = null;
        $isStale = false;

        if ($reportedAt) {
            try {
                $carbon = Carbon::parse($reportedAt);
                $ageMinutes = max(0, (int) $carbon->diffInMinutes(now()));
                $isStale = $ageMinutes > 15;
            } catch (\Throwable $e) {
                $ageMinutes = null;
            }
        }

        $disk['source'] = 'telemetry';
        $disk['source_label'] = $ageMinutes !== null
            ? ($ageMinutes === 0 ? 'Telemetría sync · hace <1 min' : "Telemetría sync · hace {$ageMinutes} min")
            : 'Telemetría sync';
        $disk['is_stale'] = $isStale;
        $disk['age_minutes'] = $ageMinutes;
        $disk['reported_at'] = $reportedAt;

        return $disk;
    }

    /**
     * Calcula el desglose de almacenamiento del nodo actual (con caché de 5 min).
     */
    protected function getStorageBreakdown(bool $forceRefresh = false): array
    {
        $cacheKey = 'sistemas_monitoring_storage_breakdown_v1';
        $ttl = max(60, (int) config('services.monitoring.dir_size_cache_ttl_seconds', 300));

        if (! $forceRefresh) {
            $cached = $this->safeCacheGet($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $docsDir = storage_path('app/' . trim((string) config('sync.files_relative_dir', 'DOCUMENTACION_GIS'), '/\\'));
        $backupsDir = (string) config('sync.backup_path', storage_path('app/backups'));
        $logsDir = storage_path('logs');

        $docsBytes = $this->calculateDirectorySize($docsDir);
        $backupsBytes = $this->calculateDirectorySize($backupsDir);
        $logsBytes = $this->calculateDirectorySize($logsDir);
        $dbBytes = $this->getDatabaseSizeBytes();

        $breakdown = [
            'database' => [
                'label' => 'Base de Datos',
                'bytes' => $dbBytes,
                'value' => $this->formatBytes($dbBytes),
            ],
            'documentacion' => [
                'label' => 'DOCUMENTACION_GIS',
                'bytes' => $docsBytes,
                'value' => $this->formatBytes($docsBytes),
            ],
            'backups' => [
                'label' => 'Respaldos',
                'bytes' => $backupsBytes,
                'value' => $this->formatBytes($backupsBytes),
            ],
            'logs' => [
                'label' => 'Logs Laravel',
                'bytes' => $logsBytes,
                'value' => $this->formatBytes($logsBytes),
            ],
        ];

        $this->safeCachePut($cacheKey, $breakdown, $ttl);

        return $breakdown;
    }

    /**
     * Lectura segura del caché en disco (tolerante a conflictos de permisos NTFS entre Apache y CLI).
     */
    protected function safeCacheGet(string $key): mixed
    {
        try {
            return Cache::store('file')->get($key);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Escritura segura del caché en disco (jamás interrumpe métricas ni telemetría si falla un permiso).
     */
    protected function safeCachePut(string $key, mixed $value, int $ttl): void
    {
        try {
            Cache::store('file')->put($key, $value, $ttl);
        } catch (\Throwable $e) {
            // Silencioso: si Apache y CLI difieren en permisos de archivo, continuamos con el cálculo en memoria
        }
    }

    /**
     * Obtiene el tamaño total (datos + índices) de la base de datos MySQL activa.
     */
    protected function getDatabaseSizeBytes(): float
    {
        try {
            $row = DB::selectOne(
                'SELECT COALESCE(SUM(data_length + index_length), 0) AS total_bytes
                 FROM information_schema.TABLES
                 WHERE table_schema = DATABASE()'
            );

            return (float) ($row->total_bytes ?? 0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    /**
     * Calcula el tamaño recursivo de un directorio de forma segura.
     */
    protected function calculateDirectorySize(string $path): float
    {
        if ($path === '' || ! is_dir($path)) {
            return 0.0;
        }

        $bytes = 0.0;
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST,
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );

            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $size = @$file->getSize();
                    if ($size !== false) {
                        $bytes += (float) $size;
                    }
                }
            }
        } catch (\Throwable $e) {
            return $bytes;
        }

        return $bytes;
    }

    /**
     * Calcula agregados estadísticos (promedio, mín, máx, P95 y conteos por umbral).
     */
    protected function computeSummarySince(Carbon $since): array
    {
        $agg = DB::table('view_performance_logs')
            ->selectRaw('COUNT(*) as total_requests')
            ->selectRaw('ROUND(COALESCE(AVG(tiempo_ms), 0), 1) as avg_ms')
            ->selectRaw('ROUND(COALESCE(MIN(tiempo_ms), 0), 1) as min_ms')
            ->selectRaw('ROUND(COALESCE(MAX(tiempo_ms), 0), 1) as max_ms')
            ->selectRaw('SUM(CASE WHEN tiempo_ms < 300 THEN 1 ELSE 0 END) as fast_count')
            ->selectRaw('SUM(CASE WHEN tiempo_ms >= 300 AND tiempo_ms <= 800 THEN 1 ELSE 0 END) as moderate_count')
            ->selectRaw('SUM(CASE WHEN tiempo_ms > 800 THEN 1 ELSE 0 END) as slow_count')
            ->selectRaw('SUM(CASE WHEN status_code >= 400 THEN 1 ELSE 0 END) as error_count')
            ->where('created_at', '>=', $since)
            ->first();

        $total = (int) ($agg->total_requests ?? 0);
        $p95 = 0.0;

        if ($total > 0) {
            $offset = max(0, (int) floor($total * 0.95) - 1);
            $p95Row = DB::table('view_performance_logs')
                ->where('created_at', '>=', $since)
                ->orderBy('tiempo_ms', 'asc')
                ->offset($offset)
                ->limit(1)
                ->value('tiempo_ms');

            $p95 = round((float) ($p95Row ?? 0), 1);
        }

        $avg = (float) ($agg->avg_ms ?? 0);

        return [
            'total_requests' => $total,
            'avg_ms' => $avg,
            'min_ms' => (float) ($agg->min_ms ?? 0),
            'max_ms' => (float) ($agg->max_ms ?? 0),
            'p95_ms' => $p95,
            'fast_count' => (int) ($agg->fast_count ?? 0),
            'moderate_count' => (int) ($agg->moderate_count ?? 0),
            'slow_count' => (int) ($agg->slow_count ?? 0),
            'error_count' => (int) ($agg->error_count ?? 0),
            'status' => $this->resolveLatencyStatus($avg),
        ];
    }

    /**
     * Determina fecha de corte y agrupación SQL según la ventana seleccionada.
     *
     * @return array{0: Carbon, 1: string, 2: string}
     */
    protected function resolveRangeWindow(string $range): array
    {
        return match ($range) {
            '1h' => [
                now()->subHour(),
                "FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(created_at) / 300) * 300)",
                'H:i',
            ],
            '72h' => [
                now()->subHours(72),
                "FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(created_at) / 10800) * 10800)",
                'd/m H:00',
            ],
            default => [
                now()->subHours(24),
                "DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00')",
                'H:00',
            ],
        };
    }

    protected function resolveSyncToken(): string
    {
        $prod = trim((string) config('sync.token', ''));
        if ($prod !== '') {
            return $prod;
        }

        return trim((string) config('sync.dev_token', ''));
    }

    protected function resolveDriveLabel(string $path): string
    {
        $real = realpath($path) ?: $path;
        if (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Za-z]:/', $real, $m)) {
            return strtoupper($m[0]);
        }

        return $real === '/' ? '/' : basename($real);
    }

    protected function resolveDiskStatus(float $usedPercent): string
    {
        if ($usedPercent >= 90) {
            return 'critical';
        }
        if ($usedPercent >= 75) {
            return 'warning';
        }

        return 'ok';
    }

    protected function resolveLatencyStatus(float $ms): string
    {
        if ($ms > 800) {
            return 'critical';
        }
        if ($ms >= 300) {
            return 'warning';
        }

        return 'ok';
    }

    public function formatBytes(float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 MB';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);
        $value = $bytes / (1024 ** $power);

        return number_format($value, $power >= 3 ? 2 : 1) . ' ' . $units[$power];
    }
}
