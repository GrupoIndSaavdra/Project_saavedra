<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

class SyncDeletionTracker
{
    protected static bool $paused = false;

    protected static ?bool $tableExistsCache = null;

    /**
     * Registra el listener global de Eloquent para capturar eliminaciones en cualquier modelo.
     */
    public static function registerEloquentListeners(): void
    {
        Event::listen('eloquent.deleted: *', function (string $eventName, array $data): void {
            if (self::$paused) {
                return;
            }

            $model = $data[0] ?? null;
            if (!($model instanceof Model)) {
                return;
            }

            $table = $model->getTable();
            $key = $model->getKey();

            if ($table === '' || $key === null || $key === '') {
                return;
            }

            self::record($table, (string) $key);
        });
    }

    /**
     * Ejecuta un bloque pausando el rastreo de eliminaciones (usado por saavedra:sync al obedecer bajas).
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutTracking(callable $callback)
    {
        $previous = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $previous;
        }
    }

    /**
     * Registra una eliminación en la tabla sync_deletions.
     * Útil tanto desde Eloquent como manualmente tras DB::table(...)->delete().
     */
    public static function record(string $table, string|int $recordId, ?int $deletedBy = null, ?string $forceSourceNode = null, ?bool $forceDuringOffline = null): void
    {
        if (self::$paused || $table === '' || $recordId === '') {
            return;
        }

        $ignored = (array) config('sync.ignore_tables', []);
        if (in_array($table, $ignored, true) || $table === 'sync_deletions' || $table === 'sync_checkpoints') {
            return;
        }

        if (!self::deletionsTableExists()) {
            return;
        }

        try {
            $sourceNode = $forceSourceNode ?? (self::isCloudNode() ? 'cloud' : 'local');
            $duringOffline = $forceDuringOffline ?? ($sourceNode === 'local' && self::isOfflineWindowActive());
            $actorId = $deletedBy;

            if ($actorId === null) {
                try {
                    $authId = Auth::id();
                    $actorId = is_numeric($authId) ? (int) $authId : null;
                } catch (\Throwable $e) {
                    $actorId = null;
                }
            }

            DB::table('sync_deletions')->insert([
                'table_name' => $table,
                'record_id' => (string) $recordId,
                'source_node' => $sourceNode,
                'during_offline' => $duringOffline ? 1 : 0,
                'synced_to_cloud_at' => $sourceNode === 'cloud' ? now() : null,
                'deleted_by' => $actorId,
                'deleted_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Nunca interrumpir la operación principal del usuario si falla el registro del tombstone
        }
    }

    /**
     * Determina si la instancia actual es el nodo principal en la nube (cPanel / API).
     */
    public static function isCloudNode(): bool
    {
        $cloudUrl = rtrim((string) config('sync.cloud_url', 'https://api.grupoindsaavedra.com'), '/');
        $cloudHost = strtolower((string) (parse_url($cloudUrl, PHP_URL_HOST) ?? ''));

        if (!app()->runningInConsole()) {
            try {
                $reqHost = strtolower((string) request()->getHost());
                if ($reqHost !== '' && $cloudHost !== '') {
                    return $reqHost === $cloudHost;
                }
            } catch (\Throwable $e) {
            }
        }

        $appUrl = rtrim((string) config('app.url', ''), '/');
        $appHost = strtolower((string) (parse_url($appUrl, PHP_URL_HOST) ?? ''));

        return $cloudHost !== '' && ($cloudUrl === $appUrl || $cloudHost === $appHost);
    }

    /**
     * Ruta del archivo de estado local de sincronización / contingencia offline.
     */
    public static function stateFilePath(): string
    {
        return storage_path('app/sync_state.json');
    }

    /**
     * Lee el estado actual de conectividad/contingencia del nodo local.
     *
     * @return array{offline_since: ?string, last_online_at: ?string, last_reconcile_at: ?string}
     */
    public static function getState(): array
    {
        $default = [
            'offline_since' => null,
            'last_online_at' => null,
            'last_reconcile_at' => null,
        ];

        $path = self::stateFilePath();
        if (!is_file($path)) {
            return $default;
        }

        $decoded = json_decode((string) @file_get_contents($path), true);
        if (!is_array($decoded)) {
            return $default;
        }

        return array_merge($default, $decoded);
    }

    /**
     * Persiste el estado de sincronización en disco.
     */
    public static function saveState(array $state): void
    {
        $path = self::stateFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT), LOCK_EX);
    }

    /**
     * Activa la ventana de contingencia offline si aún no estaba abierta.
     */
    public static function markOffline(): void
    {
        $state = self::getState();
        if (empty($state['offline_since'])) {
            $state['offline_since'] = now()->toIso8601String();
            self::saveState($state);
        }
    }

    /**
     * Marca conexión exitosa con la API principal y opcionalmente cierra la ventana offline.
     */
    public static function markOnline(bool $clearOfflineWindow = true): void
    {
        $state = self::getState();
        $state['last_online_at'] = now()->toIso8601String();
        if ($clearOfflineWindow) {
            $state['offline_since'] = null;
        }
        self::saveState($state);
    }

    /**
     * Registra la última vez que se ejecutó reconciliación de IDs.
     */
    public static function markReconciled(): void
    {
        $state = self::getState();
        $state['last_reconcile_at'] = now()->toIso8601String();
        self::saveState($state);
    }

    /**
     * Indica si el nodo local se encuentra actualmente en ventana de contingencia sin internet.
     */
    public static function isOfflineWindowActive(): bool
    {
        $state = self::getState();
        return !empty($state['offline_since']);
    }

    /**
     * Verifica una sola vez por proceso si la tabla sync_deletions ya fue migrada.
     */
    protected static function deletionsTableExists(): bool
    {
        if (self::$tableExistsCache !== null) {
            return self::$tableExistsCache;
        }

        try {
            self::$tableExistsCache = Schema::hasTable('sync_deletions');
        } catch (\Throwable $e) {
            self::$tableExistsCache = false;
        }

        return self::$tableExistsCache;
    }

    /**
     * Reinicia caché interno (útil en tests).
     */
    public static function resetCache(): void
    {
        self::$tableExistsCache = null;
    }
}

