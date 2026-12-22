<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * @property int         $id
 * @property string      $scope
 * @property string|null $id_ot
 * @property int|null    $id_clase
 * @property string|null $clase_nombre
 * @property string|null $tamanio
 * @property string      $modified_by_matricula
 * @property string      $modified_by_name
 * @property string      $reason_category
 * @property string|null $reason_detail
 * @property array       $changes_json
 * @property bool        $fechas_recalculadas
 */
class TiempoProduccionLog extends Model
{
    public const SCOPE_OT_CLASE = 'ot_clase';
    public const SCOPE_PLANTILLA = 'plantilla_maestra';

    public const REASON_CATEGORIES = [
        'ajuste_ingenieria'  => 'Ajuste de ingeniería / estudio de tiempos',
        'cambio_herramienta' => 'Cambio de herramienta, inserto o máquina',
        'cambio_material'    => 'Cambio de material o dureza de fundición',
        'correccion_error'   => 'Corrección de tiempo capturado incorrectamente',
        'nuevo_estandar'     => 'Actualización de tiempo estándar de planta',
        'restauracion'       => 'Restauración a tiempos estándar de plantilla',
        'otro'               => 'Otro motivo',
    ];

    protected $table = 'tiempos_produccion_logs';

    protected $fillable = [
        'scope',
        'id_ot',
        'id_clase',
        'clase_nombre',
        'tamanio',
        'modified_by_matricula',
        'modified_by_name',
        'reason_category',
        'reason_detail',
        'changes_json',
        'fechas_recalculadas',
    ];

    protected $casts = [
        'id_clase'            => 'integer',
        'changes_json'        => 'array',
        'fechas_recalculadas' => 'boolean',
    ];

    private static ?bool $hasTableCache = null;

    public static function tableExists(): bool
    {
        if (self::$hasTableCache === null) {
            self::$hasTableCache = Schema::hasTable('tiempos_produccion_logs');
        }

        return self::$hasTableCache;
    }

    public static function resetTableCache(): void
    {
        self::$hasTableCache = null;
    }

    public static function safeRecord(array $attributes): ?self
    {
        if (! self::tableExists()) {
            return null;
        }

        return self::create($attributes);
    }

    public static function categoryLabel(?string $key): string
    {
        if (! $key) {
            return 'Sin categoría';
        }

        return self::REASON_CATEGORIES[$key] ?? $key;
    }
}
