<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

/**
 * @property int             $id
 * @property string          $nombre
 * @property string|null     $descripcion
 * @property string|null     $uso
 * @property string|null     $compra
 * @property string|null     $composicion_archivo
 * @property string|null     $composicion_nombre
 * @property string|null     $composicion_mime
 * @property bool            $activo
 * @property int|null        $created_by
 * @property int|null        $updated_by
 */
class Material extends Model
{
    use SoftDeletes;

    protected $table = 'materiales';

    /**
     * Lista de respaldo oficial por si la tabla aún no existe durante un despliegue.
     */
    public const DEFAULT_MATERIALS = [
        'HG - SS10',
        'HG - SS10CR',
        'HG - SS20',
        'HG - 50V',
        'HG - DUCTIL 654512',
        'SSMF - MINOX',
        'DAMERON',
        'DAMERON - SSMF',
        '1018',
        '4140',
        'INOX 304',
        'INOX 316',
        'INOX 416',
        'ALUMINIO',
    ];

    public const USO_OPTIONS = [
        'MOLDURA Y EQUIPO',
        'MOLDURA',
        'EQUIPO P/MOLDURA',
        'ACCESORIOS',
    ];

    public const COMPRA_OPTIONS = [
        'INTERNO',
        'EXTERNO',
        'INTERNO / EXTERNO',
    ];

    protected $fillable = [
        'nombre',
        'descripcion',
        'uso',
        'compra',
        'composicion_archivo',
        'composicion_nombre',
        'composicion_mime',
        'activo',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    /**
     * Scope para materiales activos disponibles en captura de nuevas O.T.
     */
    public function scopeActivos($query)
    {
        return $query->where('activo', '=', true, 'and');
    }

    /**
     * Relación opcional al usuario que creó el registro.
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relación opcional al último usuario que modificó el registro.
     */
    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Indica si el material tiene archivo de composición química adjunto.
     */
    public function hasComposicion(): bool
    {
        return ! empty($this->composicion_archivo);
    }

    /**
     * Determina el tipo de archivo adjunto ('pdf', 'image' o '').
     */
    public function getComposicionTipo(): string
    {
        if (! $this->hasComposicion()) {
            return '';
        }

        $mime = strtolower((string) ($this->composicion_mime ?? ''));
        $ext = strtolower(pathinfo((string) ($this->composicion_nombre ?: $this->composicion_archivo), PATHINFO_EXTENSION));

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return 'pdf';
        }

        return 'image';
    }

    /**
     * Retorna los nombres de materiales activos ordenados para inyectar en JS/vistas de O.T.
     * Incluye fallback seguro para garantizar continuidad operativa en producción.
     */
    public static function getActiveNames(): array
    {
        try {
            if (! Schema::hasTable('materiales')) {
                return self::DEFAULT_MATERIALS;
            }

            $names = static::activos()
                ->orderBy('id', 'asc')
                ->pluck('nombre')
                ->filter(fn ($n) => is_string($n) && trim($n) !== '')
                ->values()
                ->all();

            return ! empty($names) ? $names : self::DEFAULT_MATERIALS;
        } catch (\Throwable $e) {
            return self::DEFAULT_MATERIALS;
        }
    }
}
