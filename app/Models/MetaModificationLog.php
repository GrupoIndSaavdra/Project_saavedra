<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class MetaModificationLog extends Model
{
    use HasFactory;

    public const ACTION_UPDATED = 'updated';
    public const ACTION_DELETED = 'deleted';
    public const ACTION_BACKDATED_CREATED = 'backdated_created';

    public const SOURCE_SUPERVISOR_PANEL = 'supervisor_panel';
    public const SOURCE_OPERATOR_INLINE = 'operator_inline';
    public const SOURCE_OPERATOR_CONTINGENCY = 'operator_contingency';

    public const REASON_CATEGORIES = [
        'error_fecha' => 'Error de fecha',
        'error_turno' => 'Error de turno u horario',
        'sesion_equivocada' => 'Sesión de operador equivocada',
        'error_maquina' => 'Error de máquina',
        'error_ot_proceso' => 'Error de O.T., clase o proceso',
        'reporte_duplicado' => 'Reporte vacío o duplicado',
        'contingencia' => 'Contingencia / Falla de sistema o red',
        'otro' => 'Otro motivo',
    ];

    protected $table = 'meta_modification_logs';

    protected $fillable = [
        'meta_id',
        'action_type',
        'ot',
        'proceso',
        'operator_matricula',
        'modified_by_matricula',
        'modified_by_name',
        'contingency_id',
        'reason_category',
        'reason_detail',
        'old_values',
        'new_values',
        'source',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'meta_id' => 'integer',
        'contingency_id' => 'integer',
    ];

    private static ?bool $hasTableCache = null;

    public static function tableExists(): bool
    {
        if (self::$hasTableCache === null) {
            self::$hasTableCache = Schema::hasTable('meta_modification_logs');
        }

        return self::$hasTableCache;
    }

    public static function resetTableCache(): void
    {
        self::$hasTableCache = null;
    }

    public function contingency()
    {
        return $this->belongsTo(ProductionDateContingency::class, 'contingency_id');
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
