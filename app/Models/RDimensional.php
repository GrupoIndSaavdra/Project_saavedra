<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $ot_id
 * @property string $clase
 * @property int $cantidad_pedido
 * @property int $cantidad_consignacion
 * @property int $cantidad_inspeccionada
 * @property float $porcentaje_inspeccion
 * @property \Illuminate\Database\Eloquent\Collection<\App\Models\RDimensionalMedida> $medidas
 * @property \Illuminate\Database\Eloquent\Collection<\App\Models\RDimensionalPdf> $pdfs
 */
class RDimensional extends Model
{
    use HasFactory;

    protected $table = 'r_dimensionales';

    protected $fillable = [
        'ot_id',
        'clase',
        'nombre_moldura',
        'cliente',
        'moldura_numero',
        'codigo_formato',
        'nivel_revision',
        'fecha_elaboracion',
        'fecha_revision',
        'fecha_aprobacion',
        'cantidad_pedido',
        'cantidad_consignacion',
        'cantidad_inspeccionada',
        'porcentaje_inspeccion',
        'inspector_id',
        'archivo_excel_ruta',
        'archivo_excel_nombre',
        'observaciones',
        'estado',
        'valores_nominales',
        'tolerancias',
        'parametros_config',
    ];

    protected $casts = [
        'fecha_elaboracion' => 'date',
        'fecha_revision' => 'date',
        'fecha_aprobacion' => 'date',
        'nivel_revision' => 'integer',
        'cantidad_pedido' => 'integer',
        'cantidad_consignacion' => 'integer',
        'cantidad_inspeccionada' => 'integer',
        'porcentaje_inspeccion' => 'float',
        'valores_nominales' => 'array',
        'tolerancias' => 'array',
        'parametros_config' => 'array',
    ];

    /**
     * Catálogo maestro de parámetros dimensionales (estándar de tabla + leyenda del diagrama).
     */
    public static function catalogoParametros(): array
    {
        return [
            // ── Parámetros estándar de la tabla (activos por defecto) ──
            ['key' => 'c1',        'label' => 'C1',             'desc' => 'Boca L.P.',          'group' => 'estandar', 'default_active' => true],
            ['key' => 'c2',        'label' => 'C2',             'desc' => 'Boca 90°',           'group' => 'estandar', 'default_active' => true],
            ['key' => 'cuello',    'label' => 'CUELLO ",500"',  'desc' => 'Cuello',             'group' => 'estandar', 'default_active' => true],
            ['key' => 'e',         'label' => 'E',              'desc' => 'Mordaza (General)',  'group' => 'estandar', 'default_active' => true],
            ['key' => 'd',         'label' => 'D',              'desc' => 'Llanta',             'group' => 'estandar', 'default_active' => true],
            ['key' => 'f1',        'label' => 'F1',             'desc' => 'Grueso Ceja',        'group' => 'estandar', 'default_active' => true],
            ['key' => 'a_total',   'label' => 'A. TOTAL',       'desc' => 'Altura Total',       'group' => 'estandar', 'default_active' => true],
            ['key' => 'f',         'label' => 'F',              'desc' => 'Altura de Ceja',     'group' => 'estandar', 'default_active' => true],
            ['key' => 'altura',    'label' => 'ALTURA',         'desc' => 'Altura',             'group' => 'estandar', 'default_active' => true],
            ['key' => 'altura_2',  'label' => 'ALTURA 2',       'desc' => 'Altura 2',           'group' => 'estandar', 'default_active' => true],
            ['key' => 'al_cuello', 'label' => 'AL CUELLO',      'desc' => 'Al Cuello',          'group' => 'estandar', 'default_active' => true],

            // ── Parámetros adicionales del diagrama de referencia ──
            ['key' => 'a',         'label' => 'A',              'desc' => 'Ajuste de Cono',     'group' => 'diagrama', 'default_active' => false],
            ['key' => 'b1',        'label' => 'B1',             'desc' => 'Conexión L.P.',      'group' => 'diagrama', 'default_active' => false],
            ['key' => 'b2',        'label' => 'B2',             'desc' => 'Conexión 90°',       'group' => 'diagrama', 'default_active' => false],
            ['key' => 'k',         'label' => 'K',              'desc' => 'Altura de Cavidad',  'group' => 'diagrama', 'default_active' => false],
            ['key' => 'l',         'label' => 'L',              'desc' => 'Viaje',              'group' => 'diagrama', 'default_active' => false],
            ['key' => 'f2',        'label' => 'F2',             'desc' => 'Altura Ceja (F2)',   'group' => 'diagrama', 'default_active' => false],
            ['key' => 'e1',        'label' => 'E1',             'desc' => 'Mordaza (E1)',       'group' => 'diagrama', 'default_active' => false],
            ['key' => 'e2',        'label' => 'E2',             'desc' => 'Mordaza Inf. (E2)',  'group' => 'diagrama', 'default_active' => false],
            ['key' => 'g1',        'label' => 'G1',             'desc' => 'Grueso Tacón',       'group' => 'diagrama', 'default_active' => false],
            ['key' => 'g2',        'label' => 'G2',             'desc' => 'Altura Tacón',       'group' => 'diagrama', 'default_active' => false],
            ['key' => 'w',         'label' => 'W',              'desc' => 'Rebaje Borlioni',    'group' => 'diagrama', 'default_active' => false],
            ['key' => 'o',         'label' => 'O',              'desc' => 'Rebaje 90°',         'group' => 'diagrama', 'default_active' => false],
        ];
    }

    /**
     * Devuelve el catálogo completo fusionado con la configuración guardada del reporte.
     * Si el reporte no tiene configuración previa (NULL), activa los 11 parámetros estándar.
     */
    public function getParametrosResueltosAttribute(): array
    {
        $catalogo = self::catalogoParametros();
        $saved = is_array($this->parametros_config) ? $this->parametros_config : null;

        if ($saved === null) {
            return array_map(static function (array $item): array {
                return [
                    'key' => $item['key'],
                    'label' => $item['label'],
                    'default_label' => $item['label'],
                    'desc' => $item['desc'],
                    'group' => $item['group'],
                    'active' => $item['default_active'],
                ];
            }, $catalogo);
        }

        $savedMap = [];
        foreach ($saved as $entry) {
            if (is_array($entry) && ! empty($entry['key'])) {
                $savedMap[(string) $entry['key']] = $entry;
            }
        }

        return array_map(static function (array $item) use ($savedMap): array {
            $key = $item['key'];
            $entry = $savedMap[$key] ?? null;
            $label = is_array($entry) && isset($entry['label']) && trim((string) $entry['label']) !== ''
                ? trim((string) $entry['label'])
                : $item['label'];
            $active = is_array($entry) && array_key_exists('active', $entry)
                ? (bool) $entry['active']
                : false;

            return [
                'key' => $key,
                'label' => $label,
                'default_label' => $item['label'],
                'desc' => $item['desc'],
                'group' => $item['group'],
                'active' => $active,
            ];
        }, $catalogo);
    }

    /**
     * Devuelve únicamente los parámetros activos (seleccionados) para este reporte.
     */
    public function getParametrosActivosAttribute(): array
    {
        return array_values(array_filter(
            $this->parametros_resueltos,
            static fn (array $p): bool => ! empty($p['active'])
        ));
    }

    /**
     * Lista de archivos adjuntos (hasta 4)
     */
    public function getArchivosListAttribute(): array
    {
        if (!$this->archivo_excel_ruta) {
            return [];
        }

        $decoded = json_decode($this->archivo_excel_ruta, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        return [
            [
                'id' => 1,
                'nombre' => $this->archivo_excel_nombre ?: basename($this->archivo_excel_ruta),
                'ruta' => $this->archivo_excel_ruta,
                'fecha' => $this->updated_at ? $this->updated_at->format('d/m/Y H:i') : null,
            ]
        ];
    }

    /**
     * Medidas registradas para este reporte
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\RDimensionalMedida>
     */
    public function medidas()
    {
        return $this->hasMany(RDimensionalMedida::class, 'r_dimensional_id')->orderBy('id');
    }

    /**
     * Formatos PDF generados para este reporte
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\RDimensionalPdf>
     */
    public function pdfs()
    {
        return $this->hasMany(RDimensionalPdf::class, 'r_dimensional_id')->orderBy('version', 'desc');
    }

    /**
     * Inspector que elaboró el reporte
     */
    public function inspector()
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    /**
     * Nombre formateado del inspector
     */
    public function getInspectorNombreCompletoAttribute(): string
    {
        if ($this->inspector) {
            $parts = array_filter([
                $this->inspector->nombre ?? '',
                $this->inspector->a_paterno ?? '',
                $this->inspector->a_materno ?? '',
            ]);
            return count($parts) > 0 ? implode(' ', $parts) : ($this->inspector->matricula ?? '—');
        }
        return '—';
    }

    /**
     * Orden de Trabajo asociada
     */
    public function ordenTrabajo()
    {
        return $this->belongsTo(Orden_trabajo::class, 'ot_id', 'id');
    }

    /**
     * Calcular piezas mínimas y máximas sugeridas para muestreo
     */
    public static function calcularRangoMuestreo(int $totalPiezas): array
    {
        if ($totalPiezas <= 0) {
            return ['min' => 0, 'max' => 0, 'porcentaje_min' => 0, 'porcentaje_max' => 0];
        }

        if ($totalPiezas <= 50) {
            $min = max(1, (int) ceil($totalPiezas * 0.50));
            $max = max(1, (int) ceil($totalPiezas * 0.60));
            return ['min' => $min, 'max' => $max, 'porcentaje_min' => 50, 'porcentaje_max' => 60];
        } else {
            $min = max(1, (int) ceil($totalPiezas * 0.30));
            $max = max(1, (int) ceil($totalPiezas * 0.35));
            return ['min' => $min, 'max' => $max, 'porcentaje_min' => 30, 'porcentaje_max' => 35];
        }
    }
}
