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
     * Columnas físicas de cotas existentes en la tabla r_dimensional_medidas.
     * Cualquier otro parámetro del catálogo se guarda automáticamente en datos_extra (JSON).
     */
    public static function columnasFisicasMedidas(): array
    {
        return [
            'c1', 'c2', 'c', 'cuello', 'e', 'd', 'f1', 'a_total', 'f', 'altura', 'altura_2', 'al_cuello',
            'altu_1', 'talon', 'b', 'b1', 'b2', 'k', 'l', 'f2', 'e1', 'e2', 'g1', 'g2', 'w', 'o', 'a', 'volumen',
        ];
    }

    /**
     * Resuelve el tipo de diagrama técnico según el nombre de la clase.
     * Retorna null cuando la clase no tiene diagrama registrado.
     */
    public static function resolverTipoDiagrama(?string $clase): ?string
    {
        $raw = mb_strtoupper(trim((string) $clase), 'UTF-8');
        $norm = strtr($raw, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U',
        ]);
        $norm = trim((string) preg_replace('/^\d+\s*[-_.]?\s*/', '', $norm));

        if ($norm === '') {
            return null;
        }

        // Clases derivadas/auxiliares que no usan el diagrama principal de la pieza base
        foreach (['PLATO', 'GAUGE', 'BASE PARA', 'TIP PARA', 'PORTA'] as $excluir) {
            if (str_contains($norm, $excluir)) {
                return null;
            }
        }

        if (str_contains($norm, 'FONDO')) {
            return 'fondo';
        }
        if (str_contains($norm, 'BOMBILLO')) {
            return 'bombillo';
        }
        if (str_contains($norm, 'MOLDE')) {
            return 'molde';
        }
        if (str_contains($norm, 'EMBUDO')) {
            return 'embudo';
        }
        if (str_contains($norm, 'OBTURADOR')) {
            return 'obturador';
        }

        return null;
    }

    /**
     * Resuelve el código oficial de formato SGC según la clase de pieza.
     */
    public static function resolverCodigoFormato(?string $clase): string
    {
        $raw = mb_strtoupper(trim((string) $clase), 'UTF-8');
        $norm = strtr($raw, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U',
        ]);
        $norm = trim((string) preg_replace('/^\d+\s*[-_.]?\s*/', '', $norm));

        if ($norm === '') {
            return 'N/A';
        }

        foreach (['PLATO', 'GAUGE', 'BASE PARA', 'TIP PARA', 'PORTA', 'ANILLO', 'PISTON', 'CANDADO'] as $excluir) {
            if (str_contains($norm, $excluir)) {
                return 'N/A';
            }
        }

        if (str_contains($norm, 'FONDO')) {
            return 'F-CAL-IPF';
        }
        if (str_contains($norm, 'BOMBILLO')) {
            return 'F-CAL-RIB';
        }
        if (str_contains($norm, 'MOLDE')) {
            return 'F-CAL-RIM';
        }
        if (str_contains($norm, 'OBTURADOR') || str_contains($norm, 'EMBUDO')) {
            return 'F-CAL-IOE';
        }
        if (str_contains($norm, 'CORONA')) {
            return 'F-CAL-IPC';
        }
        if (str_contains($norm, 'GUIA VIAJERA')) {
            return 'F-CAL-IGV';
        }
        if (str_contains($norm, 'ENFRIADOR') || str_contains($norm, 'PIPETA')) {
            return 'F-CAL-IEP';
        }

        return 'N/A';
    }

    /**
     * Devuelve la configuración del diagrama técnico (imagen, título, código y leyenda) para una clase.
     */
    public static function diagramaConfig(?string $clase): array
    {
        $type = self::resolverTipoDiagrama($clase);
        $codigoFormato = self::resolverCodigoFormato($clase);
        $cleanTitle = trim((string) preg_replace('/^\d+\s*[-_.]?\s*/', '', mb_strtoupper(trim((string) $clase), 'UTF-8')));

        return match ($type) {
            'bombillo' => [
                'type' => 'bombillo',
                'has_diagram' => true,
                'title' => 'BOMBILLO',
                'image_rel' => 'images/calidad/BOMBILLO_REPORTEDIMENSIONAL.jpg',
                'codigo_formato' => $codigoFormato,
                'legend' => [
                    ['key' => 'A',       'desc' => 'Ajuste de Cono'],
                    ['key' => 'B1 / B2', 'desc' => 'Conexión L.P. / 90°'],
                    ['key' => 'C1 / C2', 'desc' => 'Boca L.P. / 90°'],
                    ['key' => 'K',       'desc' => 'Altura de Cavidad'],
                    ['key' => 'L',       'desc' => 'Viaje'],
                    ['key' => 'F1 / F2', 'desc' => 'Grueso / Altura Ceja'],
                    ['key' => 'E1 / E2', 'desc' => 'Mordaza / Mordaza Inf.'],
                    ['key' => 'G1 / G2', 'desc' => 'Grueso / Altura Tacón'],
                    ['key' => 'W / O',   'desc' => 'Rebaje Borlioni / 90°'],
                ],
            ],
            'molde' => [
                'type' => 'molde',
                'has_diagram' => true,
                'title' => 'MOLDE',
                'image_rel' => 'images/calidad/molde_reporte_dimensional.jpg',
                'codigo_formato' => $codigoFormato,
                'legend' => [
                    ['key' => 'A1 / A2', 'desc' => 'Boca L.P. / Boca 90°'],
                    ['key' => 'V',       'desc' => 'Volumen'],
                    ['key' => 'B1 / E2', 'desc' => 'Conexión Fondo L.P. / 90°'],
                    ['key' => 'H1 / H2', 'desc' => 'Mordaza Superior / Inferior'],
                    ['key' => 'L1 / L2', 'desc' => 'Altura / Grueso de Ceja'],
                    ['key' => 'S1 / S2', 'desc' => 'Viaje / Rebaje Bombillo 90°'],
                    ['key' => 'R1 / R2', 'desc' => 'Salidas de Aire / Ventilas'],
                    ['key' => 'M / O',   'desc' => 'Radio Hombro / Radio'],
                    ['key' => 'G / J',   'desc' => 'Llanta / Grueso de Tacón'],
                    ['key' => 'K / W',   'desc' => 'Ranura Offset / Ranura Soplo'],
                ],
            ],
            'fondo' => [
                'type' => 'fondo',
                'has_diagram' => true,
                'title' => 'FONDO',
                'image_rel' => 'images/calidad/fondo_reporte_dimensional.jpg',
                'codigo_formato' => $codigoFormato,
                'legend' => [
                    ['key' => 'A / A1',  'desc' => 'Diám. Conexión Fondo Plano'],
                    ['key' => 'A2',      'desc' => 'Diám. Conexión Fondo Angular'],
                    ['key' => 'P / C',   'desc' => 'Profundidad / Radio Cavidad'],
                    ['key' => 'D / E',   'desc' => 'Diámetro Llanta / Altura'],
                    ['key' => 'E1 / E2', 'desc' => 'Alt. Poste / Alt. Fondo Angular'],
                    ['key' => 'F / G',   'desc' => 'Alt. Cono 20° / Límite Altura Molde'],
                    ['key' => 'H / I',   'desc' => 'Candado / Monograma'],
                    ['key' => 'J / K',   'desc' => 'Grafilado / Número de Molde'],
                    ['key' => 'L',       'desc' => 'Año de Fabricación'],
                ],
            ],
            'embudo' => [
                'type' => 'embudo',
                'has_diagram' => true,
                'title' => 'EMBUDO',
                'image_rel' => 'images/calidad/embudo_reporte_dimensional.jpg',
                'codigo_formato' => $codigoFormato,
                'legend' => [
                    ['key' => 'A / C', 'desc' => 'Diámetro Inferior / Exterior Base'],
                    ['key' => 'B / E', 'desc' => 'Altura Total / Altura Escalonada'],
                    ['key' => 'D / G', 'desc' => 'Ceja Superior / Cono Interior'],
                    ['key' => 'F / H', 'desc' => 'Ranuras / Espesor Base'],
                ],
            ],
            'obturador' => [
                'type' => 'obturador',
                'has_diagram' => true,
                'title' => 'OBTURADOR',
                'image_rel' => 'images/calidad/obturador_reporte_dimensional.jpg',
                'codigo_formato' => $codigoFormato,
                'legend' => [
                    ['key' => 'A / C', 'desc' => 'Medida Base Interior / Exterior'],
                    ['key' => 'B / D', 'desc' => 'Altura Total / Altura Chaflán'],
                    ['key' => 'E / F', 'desc' => 'Corona Superior / Diám. Superior'],
                    ['key' => 'G / H', 'desc' => 'Altura Corona / Cavidad Inferior'],
                ],
            ],
            default => [
                'type' => null,
                'has_diagram' => false,
                'title' => $cleanTitle !== '' ? $cleanTitle : 'SIN DIAGRAMA',
                'image_rel' => null,
                'codigo_formato' => $codigoFormato,
                'legend' => [],
            ],
        };
    }

    /**
     * Devuelve ['mas' => string, 'menos' => string] para la tolerancia de una cota.
     * Soporta el formato nuevo {mas, menos} y mantiene retrocompatibilidad con strings antiguos.
     */
    public function getToleranciaPar(string $cota): array
    {
        $tol = is_array($this->tolerancias) ? $this->tolerancias : [];
        $raw = $tol[$cota] ?? null;

        if (is_array($raw)) {
            $mas = isset($raw['mas']) ? trim((string) $raw['mas']) : '';
            $menos = isset($raw['menos']) ? trim((string) $raw['menos']) : '';

            return [
                'mas' => ($mas === '±' || $mas === '+') ? '' : $mas,
                'menos' => ($menos === '±' || $menos === '-') ? '' : $menos,
            ];
        }

        $str = $raw !== null ? trim((string) $raw) : '';
        if ($str === '' || $str === '±') {
            return ['mas' => '', 'menos' => ''];
        }

        return ['mas' => $str, 'menos' => $str];
    }

    /**
     * Accessor conveniente para obtener la información del diagrama del reporte actual.
     */
    public function getDiagramaInfoAttribute(): array
    {
        return self::diagramaConfig($this->clase);
    }

    /**
     * Catálogo maestro de parámetros dimensionales (estándar de tabla + cotas del diagrama de la clase).
     */
    public static function catalogoParametros(?string $clase = null): array
    {
        $estandar = [
            ['key' => 'c1',        'label' => 'C1',             'desc' => 'Boca L.P.',          'group' => 'estandar', 'default_active' => true],
            ['key' => 'c2',        'label' => 'C2',             'desc' => 'Boca 90°',           'group' => 'estandar', 'default_active' => true],
            ['key' => 'cuello',    'label' => 'CUELLO ",500"',  'desc' => 'Cuello',             'group' => 'estandar', 'default_active' => true],
            ['key' => 'e',         'label' => 'E',              'desc' => 'Mordaza / Altura',   'group' => 'estandar', 'default_active' => true],
            ['key' => 'd',         'label' => 'D',              'desc' => 'Diámetro Llanta',    'group' => 'estandar', 'default_active' => true],
            ['key' => 'f1',        'label' => 'F1',             'desc' => 'Grueso Ceja',        'group' => 'estandar', 'default_active' => true],
            ['key' => 'a_total',   'label' => 'A. TOTAL',       'desc' => 'Altura Total',       'group' => 'estandar', 'default_active' => true],
            ['key' => 'f',         'label' => 'F',              'desc' => 'Altura de Ceja / F', 'group' => 'estandar', 'default_active' => true],
            ['key' => 'altura',    'label' => 'ALTURA',         'desc' => 'Altura',             'group' => 'estandar', 'default_active' => true],
            ['key' => 'altura_2',  'label' => 'ALTURA 2',       'desc' => 'Altura 2',           'group' => 'estandar', 'default_active' => true],
            ['key' => 'al_cuello', 'label' => 'AL CUELLO',      'desc' => 'Al Cuello',          'group' => 'estandar', 'default_active' => true],
        ];

        $type = $clase !== null ? self::resolverTipoDiagrama($clase) : 'bombillo';

        $diagrama = match ($type) {
            'fondo' => [
                ['key' => 'a',   'label' => 'A',   'desc' => 'Diám. Conexión Fondo Plano',   'group' => 'diagrama', 'default_active' => false],
                ['key' => 'a1',  'label' => 'A1',  'desc' => 'Diám. Conexión Fondo Plano',   'group' => 'diagrama', 'default_active' => false],
                ['key' => 'a2',  'label' => 'A2',  'desc' => 'Diám. Conexión Fondo Angular', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b',   'label' => 'B',   'desc' => 'Cota B (Fondo)',               'group' => 'diagrama', 'default_active' => false],
                ['key' => 'c',   'label' => 'C',   'desc' => 'Radio de Cavidad',             'group' => 'diagrama', 'default_active' => false],
                ['key' => 'e1',  'label' => 'E1',  'desc' => 'Altura Poste.Poste',           'group' => 'diagrama', 'default_active' => false],
                ['key' => 'e2',  'label' => 'E2',  'desc' => 'Altura Fondo Angular',         'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g',   'label' => 'G',   'desc' => 'Altura Límite Total Molde',    'group' => 'diagrama', 'default_active' => false],
                ['key' => 'h',   'label' => 'H',   'desc' => 'Candado',                      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'i',   'label' => 'I',   'desc' => 'Monograma',                    'group' => 'diagrama', 'default_active' => false],
                ['key' => 'j',   'label' => 'J',   'desc' => 'Grafilado',                    'group' => 'diagrama', 'default_active' => false],
                ['key' => 'k',   'label' => 'K',   'desc' => 'Número de Molde',              'group' => 'diagrama', 'default_active' => false],
                ['key' => 'l',   'label' => 'L',   'desc' => 'Año de Fabricación',           'group' => 'diagrama', 'default_active' => false],
                ['key' => 'p',   'label' => 'P',   'desc' => 'Profundidad',                  'group' => 'diagrama', 'default_active' => false],
            ],
            'embudo' => [
                ['key' => 'a', 'label' => 'A', 'desc' => 'Cota A (Embudo)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b', 'label' => 'B', 'desc' => 'Cota B (Embudo)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'c', 'label' => 'C', 'desc' => 'Cota C (Embudo)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g', 'label' => 'G', 'desc' => 'Cota G (Embudo)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'h', 'label' => 'H', 'desc' => 'Cota H (Embudo)', 'group' => 'diagrama', 'default_active' => false],
            ],
            'obturador' => [
                ['key' => 'a', 'label' => 'A', 'desc' => 'Cota A (Obturador)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b', 'label' => 'B', 'desc' => 'Cota B (Obturador)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'c', 'label' => 'C', 'desc' => 'Cota C (Obturador)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g', 'label' => 'G', 'desc' => 'Cota G (Obturador)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'h', 'label' => 'H', 'desc' => 'Cota H (Obturador)', 'group' => 'diagrama', 'default_active' => false],
            ],
            'molde' => [
                ['key' => 'a1',      'label' => 'A1', 'desc' => 'Boca en Línea de Pantalla',   'group' => 'diagrama', 'default_active' => false],
                ['key' => 'a2',      'label' => 'A2', 'desc' => 'Boca a 90°',                  'group' => 'diagrama', 'default_active' => false],
                ['key' => 'volumen', 'label' => 'V',  'desc' => 'Volumen',                     'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b1',      'label' => 'B1', 'desc' => 'Conexión de Fondo L.P.',      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'e2',      'label' => 'E2', 'desc' => 'Conexión de Fondo 90°',       'group' => 'diagrama', 'default_active' => false],
                ['key' => 'c',       'label' => 'C',  'desc' => 'Mayor Cavidad MIR',           'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g',       'label' => 'G',  'desc' => 'Llanta',                      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'h1',      'label' => 'H1', 'desc' => 'Mordaza Superior',            'group' => 'diagrama', 'default_active' => false],
                ['key' => 'h2',      'label' => 'H2', 'desc' => 'Mordaza Inferior',            'group' => 'diagrama', 'default_active' => false],
                ['key' => 'i',       'label' => 'i',  'desc' => 'Ranura Perno Alineamiento',   'group' => 'diagrama', 'default_active' => false],
                ['key' => 'j',       'label' => 'J',  'desc' => 'Grueso de Tacón',             'group' => 'diagrama', 'default_active' => false],
                ['key' => 'k',       'label' => 'K',  'desc' => 'Ranura de Offset',            'group' => 'diagrama', 'default_active' => false],
                ['key' => 'l',       'label' => 'L',  'desc' => 'Cuello Parte Recta',          'group' => 'diagrama', 'default_active' => false],
                ['key' => 'l1',      'label' => 'L1', 'desc' => 'Altura de Ceja',              'group' => 'diagrama', 'default_active' => false],
                ['key' => 'l2',      'label' => 'L2', 'desc' => 'Grueso de Ceja',              'group' => 'diagrama', 'default_active' => false],
                ['key' => 'm',       'label' => 'M',  'desc' => 'Radio Hombro',                'group' => 'diagrama', 'default_active' => false],
                ['key' => 'n',       'label' => 'N',  'desc' => 'Prof. Soplo',                 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'enie',    'label' => 'Ñ',  'desc' => 'Radio de Conexión con Fondo', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'o',       'label' => 'O',  'desc' => 'Radio',                       'group' => 'diagrama', 'default_active' => false],
                ['key' => 'p',       'label' => 'P',  'desc' => 'Leyenda o Grabados',          'group' => 'diagrama', 'default_active' => false],
                ['key' => 'q',       'label' => 'Q',  'desc' => 'Tacón Etiqueta',              'group' => 'diagrama', 'default_active' => false],
                ['key' => 'r1',      'label' => 'R1', 'desc' => 'Salidas de Aire',             'group' => 'diagrama', 'default_active' => false],
                ['key' => 'r2',      'label' => 'R2', 'desc' => 'Ventilas',                    'group' => 'diagrama', 'default_active' => false],
                ['key' => 's1',      'label' => 'S1', 'desc' => 'Viaje',                       'group' => 'diagrama', 'default_active' => false],
                ['key' => 's2',      'label' => 'S2', 'desc' => 'Rebaje Bombillo 90°',         'group' => 'diagrama', 'default_active' => false],
                ['key' => 't',       'label' => 'T',  'desc' => 'Conexión Fondo / Filos Golpe', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'w',       'label' => 'W',  'desc' => 'Diám. Ranura para Soplo',     'group' => 'diagrama', 'default_active' => false],
            ],
            default => [
                ['key' => 'a',  'label' => 'A',  'desc' => 'Ajuste de Cono',    'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b1', 'label' => 'B1', 'desc' => 'Conexión L.P.',     'group' => 'diagrama', 'default_active' => false],
                ['key' => 'b2', 'label' => 'B2', 'desc' => 'Conexión 90°',      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'k',  'label' => 'K',  'desc' => 'Altura de Cavidad', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'l',  'label' => 'L',  'desc' => 'Viaje',             'group' => 'diagrama', 'default_active' => false],
                ['key' => 'f2', 'label' => 'F2', 'desc' => 'Altura Ceja (F2)',  'group' => 'diagrama', 'default_active' => false],
                ['key' => 'e1', 'label' => 'E1', 'desc' => 'Mordaza (E1)',      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'e2', 'label' => 'E2', 'desc' => 'Mordaza Inf. (E2)', 'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g1', 'label' => 'G1', 'desc' => 'Grueso Tacón',      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'g2', 'label' => 'G2', 'desc' => 'Altura Tacón',      'group' => 'diagrama', 'default_active' => false],
                ['key' => 'w',  'label' => 'W',  'desc' => 'Rebaje Borlioni',   'group' => 'diagrama', 'default_active' => false],
                ['key' => 'o',  'label' => 'O',  'desc' => 'Rebaje 90°',        'group' => 'diagrama', 'default_active' => false],
            ],
        };

        return array_merge($estandar, $diagrama);
    }

    /**
     * Devuelve el catálogo completo fusionado con la configuración guardada del reporte.
     * Si el reporte no tiene configuración previa (NULL), activa los 11 parámetros estándar.
     */
    public function getParametrosResueltosAttribute(): array
    {
        $catalogo = self::catalogoParametros($this->clase);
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
