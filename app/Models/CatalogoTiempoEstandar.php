<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * @property int      $id
 * @property string   $tipo_base
 * @property int|null $catalogo_clase_id
 * @property string   $tamanio
 * @property string   $proceso_clave
 * @property int      $tiempo_minutos
 * @property bool     $activo
 * @property int|null $updated_by
 */
class CatalogoTiempoEstandar extends Model
{
    public const CACHE_KEY = 'catalogo_tiempos_estandar_full_v1';

    protected $table = 'catalogo_tiempos_estandar';

    protected $fillable = [
        'tipo_base',
        'catalogo_clase_id',
        'tamanio',
        'proceso_clave',
        'tiempo_minutos',
        'activo',
        'updated_by',
    ];

    protected $casts = [
        'catalogo_clase_id' => 'integer',
        'tiempo_minutos'    => 'integer',
        'activo'            => 'boolean',
        'updated_by'        => 'integer',
    ];

    private static ?bool $hasTableCache = null;

    public static function tableExists(): bool
    {
        if (self::$hasTableCache === null) {
            self::$hasTableCache = Schema::hasTable('catalogo_tiempos_estandar');
        }

        return self::$hasTableCache;
    }

    public static function resetTableCache(): void
    {
        self::$hasTableCache = null;
    }

    public static function clearCache(): void
    {
        try {
            Cache::store('file')->forget(self::CACHE_KEY);
        } catch (\Throwable $e) {
            // Ignorar errores de caché en entornos sin permisos de escritura
        }
    }

    /**
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function getCachedAll()
    {
        try {
            if (! self::tableExists()) {
                return collect();
            }

            return Cache::store('file')->remember(self::CACHE_KEY, 300, function () {
                return static::query()
                    ->where('activo', '=', true, 'and')
                    ->orderBy('tipo_base')
                    ->orderBy('tamanio')
                    ->orderBy('proceso_clave')
                    ->get();
            });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    public function updatedByUser()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
