<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * @property int         $id
 * @property int         $orden
 * @property string      $nombre
 * @property string|null $prefijo
 * @property string|null $tipo_base
 * @property bool        $requiere_soldadura
 * @property bool        $activo
 * @property int|null    $created_by
 * @property int|null    $updated_by
 */
class CatalogoClase extends Model
{
    public const CACHE_KEY = 'catalogo_clases_full_v1';

    /** @var \Illuminate\Support\Collection<int, self>|null */
    protected static ?\Illuminate\Support\Collection $runtimeAllCache = null;

    protected $table = 'catalogo_clases';

    protected $fillable = [
        'orden',
        'nombre',
        'prefijo',
        'tipo_base',
        'requiere_soldadura',
        'activo',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'orden'              => 'integer',
        'requiere_soldadura' => 'boolean',
        'activo'             => 'boolean',
    ];

    public function procesos()
    {
        return $this->belongsToMany(
            CatalogoProceso::class,
            'catalogo_clase_proceso',
            'catalogo_clase_id',
            'catalogo_proceso_id'
        )->withPivot('orden')
            ->withTimestamps()
            ->orderBy('catalogo_clase_proceso.orden', 'asc')
            ->orderBy('catalogo_procesos.orden_secuencia', 'asc');
    }

    public function clasesOt()
    {
        return $this->hasMany(Clase::class, 'catalogo_clase_id');
    }

    public function scopeActivas($query)
    {
        return $query->where('activo', '=', true, 'and');
    }

    /**
     * Etiqueta oficial con prefijo consecutivo (ej. "1 - MOLDE").
     */
    public function getEtiquetaOficialAttribute(): string
    {
        return $this->orden . ' - ' . mb_strtoupper(trim($this->nombre), 'UTF-8');
    }

    /**
     * Limpia el caché del catálogo de clases y árboles dependientes.
     */
    public static function clearCache(): void
    {
        static::$runtimeAllCache = null;
        try {
            Cache::store('file')->forget(self::CACHE_KEY);
            Cache::store('file')->forget(CatalogoProceso::CACHE_KEY);
            Cache::store('file')->forget('process_production_work_orders_tree');
            Cache::store('file')->forget('processes_cnominals_work_orders_tree');
        } catch (\Throwable $e) {
            // Ignorar errores de caché en entornos sin permisos de escritura
        }
    }

    /**
     * Obtiene todas las clases del catálogo con sus procesos (cacheadas en archivo y memoria por petición).
     * Retorna array vacío si la tabla aún no existe (fallback seguro).
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function getCachedAll()
    {
        if (static::$runtimeAllCache !== null) {
            return static::$runtimeAllCache;
        }

        try {
            static::$runtimeAllCache = Cache::store('file')->remember(self::CACHE_KEY, 300, function () {
                if (! Schema::hasTable('catalogo_clases')) {
                    return collect();
                }

                return static::query()
                    ->with('procesos')
                    ->orderBy('orden', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            });

            return static::$runtimeAllCache;
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Retorna la lista oficial de clases activas en formato "orden - NOMBRE" ordenadas ascendentemente.
     * Incluye fallback seguro a config('global_classes.clases').
     *
     * @return string[]
     */
    public static function getActiveCatalogLabels(): array
    {
        $all = self::getCachedAll();
        if ($all->isNotEmpty()) {
            return $all
                ->where('activo', true)
                ->sortBy('orden')
                ->map(fn (self $c) => $c->etiqueta_oficial)
                ->values()
                ->all();
        }

        $fallback = config('global_classes.clases', []);
        ksort($fallback, SORT_NUMERIC);
        $labels = [];
        foreach ($fallback as $orden => $nombre) {
            $labels[] = $orden . ' - ' . mb_strtoupper(trim($nombre), 'UTF-8');
        }

        return $labels;
    }

    /**
     * Retorna el mapa [orden => NOMBRE] de clases activas (o fallback).
     *
     * @return array<int, string>
     */
    public static function getActiveIdNameMap(): array
    {
        $all = self::getCachedAll();
        if ($all->isNotEmpty()) {
            $map = [];
            foreach ($all->where('activo', true)->sortBy('orden') as $c) {
                $map[(int) $c->orden] = mb_strtoupper(trim($c->nombre), 'UTF-8');
            }

            return $map;
        }

        $fallback = config('global_classes.clases', []);
        ksort($fallback, SORT_NUMERIC);

        return $fallback;
    }

    /**
     * Retorna el mapa de plantillas de procesos por etiqueta y por nombre normalizado para frontend/backend.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function getTemplatesMapForFrontend(): array
    {
        $all = self::getCachedAll();
        if ($all->isEmpty()) {
            return [];
        }

        $map = [];
        foreach ($all as $cat) {
            $activeProcs = $cat->procesos
                ->where('activo', true)
                ->sortBy(fn ($p) => [$p->pivot->orden ?? $p->orden_secuencia, $p->orden_secuencia])
                ->map(fn ($p) => [
                    'id'                => $p->id,
                    'clave_columna'     => $p->clave_columna,
                    'nombre_display'    => $p->nombre_display,
                    'es_nativo'         => (bool) $p->es_nativo,
                    'tiene_cotas'       => (bool) $p->tiene_cotas,
                    'tiene_subprocesos' => (bool) $p->tiene_subprocesos,
                ])
                ->values()
                ->all();

            $map[$cat->etiqueta_oficial] = $activeProcs;
            $map[mb_strtoupper(trim($cat->nombre), 'UTF-8')] = $activeProcs;
            $map[(string) $cat->id] = $activeProcs;
        }

        return $map;
    }

    /**
     * Resuelve una entrada del catálogo a partir de un nombre de clase (ej. "1 - MOLDE", "51 - PLATO PARA FONDO-BIPARTIDO", "Molde").
     */
    public static function resolveByNombre(?string $nombre): ?self
    {
        if (empty($nombre)) {
            return null;
        }

        $all = self::getCachedAll();
        if ($all->isEmpty()) {
            return null;
        }

        $trimmed = trim($nombre);
        $upper = mb_strtoupper($trimmed, 'UTF-8');
        $withoutPrefix = mb_strtoupper(trim((string) preg_replace('/^\d+\s*-\s*/u', '', $trimmed)), 'UTF-8');

        // 1. Coincidencia exacta por etiqueta oficial o nombre limpio
        foreach ($all as $cat) {
            $catUpper = mb_strtoupper(trim($cat->nombre), 'UTF-8');
            if ($upper === $cat->etiqueta_oficial || $upper === $catUpper || $withoutPrefix === $catUpper) {
                return $cat;
            }
        }

        // 2. Coincidencia sin tildes ni plurales simples
        $cleanTarget = self::stripForMatch($withoutPrefix);
        foreach ($all as $cat) {
            if (self::stripForMatch($cat->nombre) === $cleanTarget) {
                return $cat;
            }
        }

        // 3. Alias legacy comunes ("CANDADO OBTURADOR" -> "CANDADO PARA OBTURADOR-BIPARTIDO")
        if ($cleanTarget === 'candadoobturador' || $cleanTarget === 'candado') {
            return $all->first(fn (self $c) => $c->tipo_base === 'Candado Obturador');
        }

        return null;
    }

    private static function stripForMatch(string $value): string
    {
        $v = mb_strtolower(trim($value), 'UTF-8');
        $v = str_replace(['á', 'é', 'í', 'ó', 'ú', 'ü', 'ñ'], ['a', 'e', 'i', 'o', 'u', 'u', 'n'], $v);
        $v = (string) preg_replace('/[^a-z0-9]/u', '', $v);
        if (str_ends_with($v, 'es') && strlen($v) > 4) {
            $v = substr($v, 0, -2);
        } elseif (str_ends_with($v, 's') && strlen($v) > 3) {
            $v = substr($v, 0, -1);
        }

        return $v;
    }
}
