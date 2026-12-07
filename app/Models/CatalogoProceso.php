<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * @property int      $id
 * @property string   $clave_columna
 * @property string   $nombre_display
 * @property int      $orden_secuencia
 * @property bool     $tiene_cotas
 * @property bool     $tiene_subprocesos
 * @property bool     $es_nativo
 * @property bool     $activo
 * @property int|null $created_by
 * @property int|null $updated_by
 */
class CatalogoProceso extends Model
{
    public const CACHE_KEY = 'catalogo_procesos_full_v1';

    /**
     * Lista oficial de las 24 columnas nativas de la tabla `procesos`.
     */
    public const NATIVE_COLUMNS = [
        'cepillado',
        'desbaste_exterior',
        'revision_laterales',
        'pOperacion',
        'barreno_maniobra',
        'sOperacion',
        'soldadura',
        'soldaduraPTA',
        'rectificado',
        'asentado',
        'calificado',
        'acabadoBombillo',
        'acabadoMolde',
        'barreno_profundidad',
        'cavidades',
        'copiado',
        'offSet',
        'palomas',
        'rebajes',
        'grabado',
        'operacionEquipo',
        'embudoCM',
        'primeraOperacionCabezaSoplo',
        'segundaOperacionCabezaSoplo',
    ];

    protected $table = 'catalogo_procesos';

    protected $fillable = [
        'clave_columna',
        'nombre_display',
        'orden_secuencia',
        'tiene_cotas',
        'tiene_subprocesos',
        'es_nativo',
        'activo',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'orden_secuencia'   => 'integer',
        'tiene_cotas'       => 'boolean',
        'tiene_subprocesos' => 'boolean',
        'es_nativo'         => 'boolean',
        'activo'            => 'boolean',
    ];

    public function clases()
    {
        return $this->belongsToMany(
            CatalogoClase::class,
            'catalogo_clase_proceso',
            'catalogo_proceso_id',
            'catalogo_clase_id'
        )->withPivot('orden')->withTimestamps();
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', '=', true, 'and');
    }

    /**
     * Obtiene todos los procesos del catálogo ordenados por secuencia (cacheados).
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function getCachedAll()
    {
        try {
            if (! Schema::hasTable('catalogo_procesos')) {
                return collect();
            }

            return Cache::store('file')->remember(self::CACHE_KEY, 300, function () {
                return static::query()
                    ->orderBy('orden_secuencia', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();
            });
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Busca un proceso del catálogo por su clave_columna o nombre_display.
     */
    public static function resolveByNameOrKey(?string $value): ?self
    {
        if (empty($value)) {
            return null;
        }

        $clean = trim($value);
        if (str_contains($clean, 'Operacion Equipo')) {
            $clean = 'Operacion Equipo';
        }
        $lower = mb_strtolower($clean, 'UTF-8');

        return self::getCachedAll()->first(function (self $p) use ($lower) {
            return mb_strtolower($p->clave_columna, 'UTF-8') === $lower
                || mb_strtolower($p->nombre_display, 'UTF-8') === $lower;
        });
    }

    /**
     * Indica si un nombre de proceso corresponde a un proceso personalizado (Camino A, no nativo).
     */
    public static function isCustomProcess(?string $processName): bool
    {
        $proc = self::resolveByNameOrKey($processName);

        return $proc !== null && ! $proc->es_nativo;
    }

    /**
     * Lista de nombres display de procesos personalizados (no nativos) sin cotas.
     *
     * @return string[]
     */
    public static function getCustomProcessDisplayNames(): array
    {
        return self::getCachedAll()
            ->where('es_nativo', false)
            ->pluck('nombre_display')
            ->values()
            ->all();
    }
}
