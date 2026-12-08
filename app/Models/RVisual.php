<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RVisual extends Model
{
    use HasFactory;

    public const CODIGO_FORMATO = 'F-CAL-RVM';

    protected $table = 'r_visuales';

    protected $fillable = [
        'ot_id',
        'clase',
        'nombre_moldura',
        'cliente',
        'codigo',
        'sistema',
        'codigo_formato',
        'nivel_revision',
        'fecha_elaboracion',
        'fecha_revision',
        'fecha_aprobacion',
        'vol_molde_sd',
        'vol_conjunto_fisico',
        'vol_bombillo_sd',
        'vol_conjunto_sd',
        'vol_desplazado_max',
        'vol_desplazado_ideal',
        'vol_desplazado_min',
        'observaciones_generales',
        'archivo_ruta',
        'archivo_nombre',
        'inspector_id',
        'estado',
    ];

    protected $casts = [
        'fecha_elaboracion' => 'date',
        'fecha_revision' => 'date',
        'fecha_aprobacion' => 'date',
        'nivel_revision' => 'integer',
    ];

    /**
     * Lista de archivos adjuntos (hasta 4)
     */
    public function getArchivosListAttribute(): array
    {
        if (!$this->archivo_ruta) {
            return [];
        }

        $decoded = json_decode($this->archivo_ruta, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return [
            [
                'id' => 1,
                'nombre' => $this->archivo_nombre ?: basename($this->archivo_ruta),
                'ruta' => $this->archivo_ruta,
                'fecha' => $this->updated_at ? $this->updated_at->format('d/m/Y H:i') : null,
            ]
        ];
    }

    /**
     * Medidas registradas para este reporte visual
     */
    public function medidas()
    {
        return $this->hasMany(RVisualMedida::class, 'r_visual_id')->orderBy('id');
    }

    /**
     * Formatos PDF generados para este reporte visual
     */
    public function pdfs()
    {
        return $this->hasMany(RVisualPdf::class, 'r_visual_id')->orderBy('version', 'desc');
    }

    /**
     * Inspector que elaboró el reporte
     */
    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    /**
     * Orden de Trabajo asociada
     */
    public function ordenTrabajo()
    {
        return $this->belongsTo(Orden_trabajo::class, 'ot_id', 'id');
    }

    public const INSPECTOR_GENERICO = 'Inspector de Calidad';

    /**
     * Indica si el usuario pertenece al perfil oficial de Calidad (perfil = 8).
     */
    public static function esPerfilCalidad(?User $user): bool
    {
        return $user !== null && (string) $user->perfil === '8';
    }

    /**
     * Resuelve el nombre a mostrar en el reporte/PDF para un usuario dado:
     * - Si es personal de Calidad (perfil 8): su nombre completo.
     * - Si es Master u otro perfil (o null): "Inspector de Calidad" (para firma manual).
     */
    public static function resolverNombreInspectorParaUsuario(?User $user): string
    {
        if (! self::esPerfilCalidad($user)) {
            return self::INSPECTOR_GENERICO;
        }

        $parts = array_filter([
            trim((string) ($user->nombre ?? '')),
            trim((string) ($user->a_paterno ?? '')),
            trim((string) ($user->a_materno ?? '')),
        ], static fn (string $p): bool => $p !== '');

        return count($parts) > 0
            ? implode(' ', $parts)
            : (trim((string) ($user->matricula ?? '')) ?: self::INSPECTOR_GENERICO);
    }

    /**
     * Nombre formateado del inspector
     */
    public function getInspectorNombreCompletoAttribute(): string
    {
        return self::resolverNombreInspectorParaUsuario($this->inspector);
    }
}
