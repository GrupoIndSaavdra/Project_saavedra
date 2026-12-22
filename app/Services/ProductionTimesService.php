<?php

namespace App\Services;

use App\Http\Controllers\ClassController;
use App\Models\CatalogoProceso;
use App\Models\CatalogoTiempoEstandar;
use App\Models\Clase;
use App\Models\ClaseProcesoCustom;
use App\Models\Maquinas;
use App\Models\Metas;
use App\Models\Orden_trabajo;
use App\Models\Procesos;
use App\Models\SystemLog;
use App\Models\tiempoproduccion as TiempoProduccion;
use App\Models\TiempoProduccionLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProductionTimesService
{
    /** Antigüedad máxima (en días) de una O.T. activa para mostrarse/editarse en el Catálogo de Tiempos. */
    public const MAX_OT_AGE_DAYS = 180;

    /** Rango válido en minutos por pieza/juego. */
    public const MIN_MINUTES = 1;
    public const MAX_MINUTES = 1440;

    /** Familias que manejan tiempos diferenciados por tamaño (Chico / Mediano / Grande). */
    public const SIZED_FAMILIES = ['Bombillo', 'Molde', 'Cabeza de Soplo'];

    /** Familias con tamaño único en plantilla estándar. */
    public const SINGLE_SIZE_FAMILIES = ['Corona', 'Fondo', 'Obturador', 'Embudo', 'Plato', 'Candado Obturador'];

    /**
     * Mapa oficial: nombre display -> clave en `tiempos_produccion.proceso`.
     */
    public const DISPLAY_TO_TIEMPO = [
        'Cepillado'                      => 'cepillado',
        'Desbaste Exterior'              => 'desbaste',
        'Revision Laterales'             => 'revLaterales',
        'Primera Operacion'              => 'primeraOpeSoldadura',
        'Barreno Maniobra'               => 'barrenoManiobra',
        'Segunda Operacion'              => 'segundaOpeSoldadura',
        'Soldadura'                      => 'soldadura',
        'Soldadura PTA'                  => 'soldaduraPTA',
        'Rectificado'                    => 'rectificado',
        'Asentado'                       => 'asentado',
        'Calificado'                     => 'revCalificado',
        'Acabado Bombillo'               => 'acabadoBombillo',
        'Acabado Molde'                  => 'acabadoMolde',
        'Barreno Profundidad'            => 'barrenoProfundidad',
        'Cavidades'                      => 'cavidades',
        'Copiado'                        => 'copiado',
        'Off Set'                        => 'offset',
        'Palomas'                        => 'palomas',
        'Rebajes'                        => 'rebajes',
        'Grabado'                        => 'grabado',
        'Operacion Equipo'               => 'operacionEquipo',
        'Operacion Equipo_1 operacion'   => 'operacionEquipo',
        'Operacion Equipo_2 operacion'   => 'operacionEquipo',
        'Embudo CM'                      => 'embudoCM',
        'Primera Operacion Cabeza Soplo' => 'primeraOperacionCabezaSoplo',
        'Segunda Operacion Cabeza Soplo' => 'segundaOperacionCabezaSoplo',
    ];

    /**
     * Mapa oficial: clave en `tiempos_produccion.proceso` -> nombre display legible.
     */
    public const TIEMPO_TO_DISPLAY = [
        'cepillado'                    => 'Cepillado',
        'desbaste'                     => 'Desbaste Exterior',
        'revLaterales'                 => 'Revision Laterales',
        'primeraOpeSoldadura'          => 'Primera Operacion',
        'barrenoManiobra'              => 'Barreno Maniobra',
        'segundaOpeSoldadura'          => 'Segunda Operacion',
        'soldadura'                    => 'Soldadura',
        'soldaduraPTA'                 => 'Soldadura PTA',
        'rectificado'                  => 'Rectificado',
        'asentado'                     => 'Asentado',
        'revCalificado'                => 'Calificado',
        'acabadoBombillo'              => 'Acabado Bombillo',
        'acabadoMolde'                 => 'Acabado Molde',
        'barrenoProfundidad'           => 'Barreno Profundidad',
        'cavidades'                    => 'Cavidades',
        'copiado'                      => 'Copiado',
        'offset'                       => 'Off Set',
        'palomas'                      => 'Palomas',
        'rebajes'                      => 'Rebajes',
        'grabado'                      => 'Grabado',
        'operacionEquipo'              => 'Operacion Equipo',
        'embudoCM'                     => 'Embudo CM',
        'primeraOperacionCabezaSoplo'  => 'Primera Operacion Cabeza Soplo',
        'segundaOperacionCabezaSoplo'  => 'Segunda Operacion Cabeza Soplo',
    ];

    /**
     * Mapa oficial: columna en tabla `procesos` -> clave en `tiempos_produccion.proceso`.
     */
    public const PROCESO_COL_TO_TIEMPO = [
        'cepillado'                   => 'cepillado',
        'desbaste_exterior'           => 'desbaste',
        'revision_laterales'          => 'revLaterales',
        'pOperacion'                  => 'primeraOpeSoldadura',
        'barreno_maniobra'            => 'barrenoManiobra',
        'sOperacion'                  => 'segundaOpeSoldadura',
        'soldadura'                   => 'soldadura',
        'soldaduraPTA'                => 'soldaduraPTA',
        'rectificado'                 => 'rectificado',
        'asentado'                    => 'asentado',
        'calificado'                  => 'revCalificado',
        'acabadoBombillo'             => 'acabadoBombillo',
        'acabadoMolde'                => 'acabadoMolde',
        'barreno_profundidad'         => 'barrenoProfundidad',
        'cavidades'                   => 'cavidades',
        'copiado'                     => 'copiado',
        'offSet'                      => 'offset',
        'palomas'                     => 'palomas',
        'rebajes'                     => 'rebajes',
        'grabado'                     => 'grabado',
        'operacionEquipo'             => 'operacionEquipo',
        'embudoCM'                    => 'embudoCM',
        'primeraOperacionCabezaSoplo' => 'primeraOperacionCabezaSoplo',
        'segundaOperacionCabezaSoplo' => 'segundaOperacionCabezaSoplo',
    ];

    /**
     * Tiempos estándar por defecto (respaldo inmutable si la tabla maestra aún no tiene filas).
     * Claves de proceso en formato display para compatibilidad con getProductionTimes().
     */
    public const DEFAULT_STANDARD_TIMES = [
        'Bombillo' => [
            'Chico'   => ['Cepillado' => 52, 'Desbaste Exterior' => 22, 'Revision Laterales' => 20, 'Primera Operacion' => 24, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 24, 'Soldadura' => 24, 'Soldadura PTA' => 24, 'Rectificado' => 12, 'Asentado' => 20, 'Calificado' => 22, 'Acabado Bombillo' => 25, 'Barreno Profundidad' => 27, 'Cavidades' => 42, 'Copiado' => 27, 'Off Set' => 16, 'Palomas' => 12, 'Rebajes' => 20, 'Grabado' => 12],
            'Mediano' => ['Cepillado' => 60, 'Desbaste Exterior' => 30, 'Revision Laterales' => 24, 'Primera Operacion' => 28, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 28, 'Soldadura' => 30, 'Soldadura PTA' => 30, 'Rectificado' => 13, 'Asentado' => 24, 'Calificado' => 24, 'Acabado Bombillo' => 27, 'Barreno Profundidad' => 40, 'Cavidades' => 34, 'Copiado' => 29, 'Off Set' => 16, 'Palomas' => 12, 'Rebajes' => 20, 'Grabado' => 12],
            'Grande'  => ['Cepillado' => 90, 'Desbaste Exterior' => 35, 'Revision Laterales' => 26, 'Primera Operacion' => 30, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 28, 'Soldadura' => 34, 'Soldadura PTA' => 34, 'Rectificado' => 14, 'Asentado' => 30, 'Calificado' => 26, 'Acabado Bombillo' => 28, 'Barreno Profundidad' => 60, 'Cavidades' => 26, 'Copiado' => 0, 'Off Set' => 0, 'Palomas' => 0, 'Rebajes' => 0, 'Grabado' => 0],
        ],
        'Molde' => [
            'Chico'   => ['Cepillado' => 53, 'Desbaste Exterior' => 22, 'Revision Laterales' => 20, 'Primera Operacion' => 20, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 24, 'Soldadura' => 24, 'Soldadura PTA' => 24, 'Rectificado' => 12, 'Asentado' => 20, 'Calificado' => 22, 'Acabado Molde' => 24, 'Barreno Profundidad' => 28, 'Cavidades' => 21, 'Copiado' => 0, 'Off Set' => 0, 'Palomas' => 0, 'Rebajes' => 0, 'Grabado' => 0],
            'Mediano' => ['Cepillado' => 64, 'Desbaste Exterior' => 30, 'Revision Laterales' => 24, 'Primera Operacion' => 24, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 28, 'Soldadura' => 30, 'Soldadura PTA' => 30, 'Rectificado' => 13, 'Asentado' => 24, 'Calificado' => 24, 'Acabado Molde' => 26, 'Barreno Profundidad' => 40, 'Cavidades' => 17, 'Copiado' => 0, 'Off Set' => 0, 'Palomas' => 0, 'Rebajes' => 0, 'Grabado' => 0],
            'Grande'  => ['Cepillado' => 120, 'Desbaste Exterior' => 35, 'Revision Laterales' => 26, 'Primera Operacion' => 26, 'Barreno Maniobra' => 15, 'Segunda Operacion' => 30, 'Soldadura' => 70, 'Soldadura PTA' => 70, 'Rectificado' => 20, 'Asentado' => 30, 'Calificado' => 26, 'Acabado Molde' => 30, 'Barreno Profundidad' => 90, 'Cavidades' => 13, 'Copiado' => 0, 'Off Set' => 0, 'Palomas' => 0, 'Rebajes' => 0, 'Grabado' => 0],
        ],
        'Corona' => [
            'Unico' => ['Cepillado' => 35, 'Desbaste Exterior' => 26, 'Primera Operacion' => 24, 'Segunda Operacion' => 24, 'Soldadura' => 24, 'Soldadura PTA' => 24, 'Rectificado' => 12, 'Asentado' => 20, 'Calificado' => 22, 'Acabado Bombillo' => 15],
        ],
        'Fondo' => [
            'Unico' => ['Operacion Equipo' => 24, 'Soldadura' => 30, 'Soldadura PTA' => 15],
        ],
        'Obturador' => [
            'Unico' => ['Operacion Equipo' => 24, 'Soldadura' => 30, 'Soldadura PTA' => 15],
        ],
        'Embudo' => [
            'Unico' => ['Operacion Equipo' => 24, 'Embudo CM' => 24],
        ],
        'Plato' => [
            'Unico' => ['Barreno Maniobra' => 15, 'Operacion Equipo' => 24],
        ],
        'Cabeza de Soplo' => [
            'Chico'   => ['Primera Operacion Cabeza Soplo' => 24, 'Segunda Operacion Cabeza Soplo' => 24],
            'Mediano' => ['Primera Operacion Cabeza Soplo' => 28, 'Segunda Operacion Cabeza Soplo' => 28],
            'Grande'  => ['Primera Operacion Cabeza Soplo' => 32, 'Segunda Operacion Cabeza Soplo' => 32],
        ],
        'Candado Obturador' => [
            'Unico' => ['Operacion Equipo' => 24],
        ],
    ];

    /**
     * Convierte cualquier variante de nombre de proceso (display o columna `procesos`)
     * a su clave canónica en `tiempos_produccion.proceso`.
     */
    public static function toTiempoKey(?string $process): string
    {
        $raw = trim((string) $process);
        if ($raw === '') {
            return '';
        }

        if (str_contains($raw, 'Operacion Equipo')) {
            return 'operacionEquipo';
        }

        if (isset(self::DISPLAY_TO_TIEMPO[$raw])) {
            return self::DISPLAY_TO_TIEMPO[$raw];
        }

        if (isset(self::PROCESO_COL_TO_TIEMPO[$raw])) {
            return self::PROCESO_COL_TO_TIEMPO[$raw];
        }

        if (isset(self::TIEMPO_TO_DISPLAY[$raw])) {
            return $raw;
        }

        return $raw;
    }

    /**
     * Convierte una clave de `tiempos_produccion.proceso` o columna a nombre display legible.
     */
    public static function toDisplayName(?string $processKey): string
    {
        $raw = trim((string) $processKey);
        if ($raw === '') {
            return '';
        }

        if (isset(self::TIEMPO_TO_DISPLAY[$raw])) {
            return self::TIEMPO_TO_DISPLAY[$raw];
        }

        if (isset(self::PROCESO_COL_TO_TIEMPO[$raw])) {
            $tKey = self::PROCESO_COL_TO_TIEMPO[$raw];

            return self::TIEMPO_TO_DISPLAY[$tKey] ?? $raw;
        }

        $catProc = CatalogoProceso::resolveByNameOrKey($raw);
        if ($catProc) {
            return (string) $catProc->nombre_display;
        }

        return $raw;
    }

    /**
     * Convierte una clave de `tiempos_produccion.proceso` a la columna correspondiente en tabla `procesos`.
     */
    public static function toProcesoColumn(?string $tiempoKey): ?string
    {
        $key = self::toTiempoKey($tiempoKey);
        $flipped = array_flip(self::PROCESO_COL_TO_TIEMPO);

        return $flipped[$key] ?? null;
    }

    /**
     * Precarga de manera idempotente los tiempos estándar por defecto en `catalogo_tiempos_estandar`
     * si la tabla existe y se encuentra vacía.
     */
    public function ensureDefaultsSeeded(): void
    {
        if (! CatalogoTiempoEstandar::tableExists()) {
            return;
        }

        if (CatalogoTiempoEstandar::query()->exists()) {
            return;
        }

        $now = now();
        $rows = [];

        foreach (self::DEFAULT_STANDARD_TIMES as $tipoBase => $sizes) {
            foreach ($sizes as $tamanio => $procesos) {
                foreach ($procesos as $displayName => $minutes) {
                    $rows[] = [
                        'tipo_base'         => $tipoBase,
                        'catalogo_clase_id' => null,
                        'tamanio'           => $tamanio,
                        'proceso_clave'     => self::toTiempoKey($displayName),
                        'tiempo_minutos'    => max(0, (int) $minutes),
                        'activo'            => true,
                        'updated_by'        => null,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ];
                }
            }
        }

        if (! empty($rows)) {
            DB::table('catalogo_tiempos_estandar')->insertOrIgnore($rows);
            CatalogoTiempoEstandar::clearCache();
        }
    }

    /**
     * Resuelve los tiempos estándar vigentes (displayName => minutos) para una clase de OT,
     * priorizando `catalogo_tiempos_estandar` y cayendo a DEFAULT_STANDARD_TIMES si falta algún valor.
     *
     * @return array<string, int>|null
     */
    public function getStandardTimesForClass(Clase $class): ?array
    {
        $this->ensureDefaultsSeeded();

        $baseType = $class->getBaseType();
        $effectiveSize = $this->resolveEffectiveSize($baseType, (string) ($class->tamanio ?? 'Chico'));

        // 1. Base desde defaults PHP
        $baseTimes = [];
        if (isset(self::DEFAULT_STANDARD_TIMES[$baseType])) {
            $familySizes = self::DEFAULT_STANDARD_TIMES[$baseType];
            $baseTimes = $familySizes[$effectiveSize]
                ?? $familySizes['Chico']
                ?? $familySizes['Unico']
                ?? [];
        }

        // 2. Sobreescribir con los tiempos maestros configurados en BD (`catalogo_tiempos_estandar`)
        if (CatalogoTiempoEstandar::tableExists()) {
            $cached = CatalogoTiempoEstandar::getCachedAll();
            $dbRows = $cached->filter(function (CatalogoTiempoEstandar $row) use ($baseType, $effectiveSize) {
                return $row->tipo_base === $baseType && $row->tamanio === $effectiveSize;
            });

            foreach ($dbRows as $row) {
                $displayName = self::toDisplayName($row->proceso_clave);
                $baseTimes[$displayName] = (int) $row->tiempo_minutos;
            }
        }

        // 3. Asegurar tiempos estándar para procesos asignados en la plantilla del catálogo de la clase
        if (method_exists($class, 'resolveCatalogoClase')) {
            $cat = $class->resolveCatalogoClase();
            if ($cat && $cat->procesos && $cat->procesos->isNotEmpty()) {
                foreach ($cat->procesos->where('activo', true) as $catProc) {
                    $display = (string) $catProc->nombre_display;
                    if (! array_key_exists($display, $baseTimes)) {
                        $baseTimes[$display] = 20;
                    }
                }
            }
        }

        return ! empty($baseTimes) ? $baseTimes : null;
    }

    /**
     * Normaliza el tamaño aplicable según la familia de clase.
     */
    public function resolveEffectiveSize(string $baseType, ?string $rawSize): string
    {
        if (in_array($baseType, self::SINGLE_SIZE_FAMILIES, true)) {
            return 'Unico';
        }

        $clean = ucfirst(mb_strtolower(trim((string) $rawSize), 'UTF-8'));

        return in_array($clean, ['Chico', 'Mediano', 'Grande'], true) ? $clean : 'Chico';
    }

    /**
     * Determina si una Orden de Trabajo es reciente/activa y elegible para modificación de tiempos.
     */
    public function isWorkOrderEligible(Orden_trabajo $ot): bool
    {
        $cutoff = now()->subDays(self::MAX_OT_AGE_DAYS)->startOfDay();

        if ($ot->created_at && Carbon::parse($ot->created_at)->greaterThanOrEqualTo($cutoff)) {
            return true;
        }

        // Respaldo: permitir si alguna clase activa de la OT tiene fecha_inicio reciente
        return Clase::query()
            ->where('id_ot', '=', $ot->id, 'and')
            ->where('finalizada', '=', 0, 'and')
            ->where('fecha_inicio', '>=', $cutoff->format('Y-m-d'), 'and')
            ->exists();
    }

    /**
     * Devuelve el listado filtrado de OTs activas recientes (sin completadas ni muy viejas)
     * junto con sus clases activas (`finalizada = 0`).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEligibleWorkOrders(string $search = ''): array
    {
        $cutoffDate = now()->subDays(self::MAX_OT_AGE_DAYS)->format('Y-m-d');
        $cutoffDateTime = now()->subDays(self::MAX_OT_AGE_DAYS)->startOfDay();

        $query = Orden_trabajo::query()
            ->with([
                'moldura:id,nombre',
                'clases' => function ($q) {
                    $q->select(['id', 'id_ot', 'nombre', 'tamanio', 'pedido', 'piezas', 'finalizada', 'fecha_inicio', 'fecha_termino'])
                        ->where('finalizada', '=', 0, 'and')
                        ->orderBy('id', 'asc');
                },
            ])
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', '=', 0, 'and');
            })
            ->where(function ($q) use ($cutoffDate, $cutoffDateTime) {
                $q->where('created_at', '>=', $cutoffDateTime)
                    ->orWhereHas('clases', function ($cq) use ($cutoffDate) {
                        $cq->where('finalizada', '=', 0, 'and')
                            ->where('fecha_inicio', '>=', $cutoffDate, 'and');
                    });
            });

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('id', 'LIKE', $like)
                    ->orWhere('cliente', 'LIKE', $like)
                    ->orWhere('nombre_producto', 'LIKE', $like)
                    ->orWhereHas('moldura', function ($mq) use ($like) {
                        $mq->where('nombre', 'LIKE', $like);
                    })
                    ->orWhereHas('clases', function ($cq) use ($like) {
                        $cq->where('finalizada', '=', 0, 'and')
                            ->where('nombre', 'LIKE', $like);
                    });
            });
        }

        $ots = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get();

        $classIds = $ots->flatMap(fn ($ot) => $ot->clases->pluck('id'))->values()->all();

        // Conteo de operadores activos por clase en 1 sola consulta
        $activeOpsByClass = [];
        if (! empty($classIds)) {
            $activeRows = Maquinas::query()
                ->join('metas', 'maquinas.id_meta', '=', 'metas.id')
                ->whereIn('metas.id_clase', $classIds)
                ->select(['metas.id_clase', DB::raw('COUNT(*) as total')])
                ->groupBy('metas.id_clase')
                ->get();

            foreach ($activeRows as $row) {
                $activeOpsByClass[(int) $row->id_clase] = (int) $row->total;
            }
        }

        return $ots->map(function (Orden_trabajo $ot) use ($activeOpsByClass) {
            return [
                'id'        => (string) $ot->id,
                'moldura'   => $ot->moldura?->nombre ?? 'Sin moldura',
                'cliente'   => (string) ($ot->cliente ?? ''),
                'fecha'     => (string) ($ot->created_at ? $ot->created_at->format('Y-m-d') : ($ot->fecha_compra ?? '')),
                'clases'    => $ot->clases->map(function (Clase $c) use ($activeOpsByClass) {
                    return [
                        'id'               => (int) $c->id,
                        'nombre'           => (string) $c->nombre,
                        'base_type'        => $c->getBaseType(),
                        'tamanio'          => (string) ($c->tamanio ?? 'Chico'),
                        'pedido'           => (int) ($c->pedido ?? 0),
                        'fecha_termino'    => $c->fecha_termino ? (string) $c->fecha_termino : null,
                        'active_operators' => $activeOpsByClass[(int) $c->id] ?? 0,
                    ];
                })->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Construye el detalle completo de tiempos de una clase activa para la UI.
     *
     * @return array<string, mixed>
     */
    public function getClassTimesPayload(Clase $class): array
    {
        $ot = Orden_trabajo::query()->with('moldura:id,nombre')->find($class->id_ot);
        if (! $ot || (int) $class->finalizada !== 0 || ! $this->isWorkOrderEligible($ot)) {
            throw new \DomainException('Esta O.T. o clase está finalizada o fuera del periodo activo editable (últimos ' . self::MAX_OT_AGE_DAYS . ' días).');
        }

        $standardByDisplay = $this->getStandardTimesForClass($class) ?? [];
        $standardByKey = [];
        foreach ($standardByDisplay as $disp => $mins) {
            $standardByKey[self::toTiempoKey($disp)] = (int) $mins;
        }

        // Procesos activos en `procesos` (nativos) + `clase_procesos_custom`
        $activeMachinesByKey = [];
        $procRow = Procesos::query()->where('id_clase', '=', $class->id, 'and')->first();
        if ($procRow) {
            foreach (self::PROCESO_COL_TO_TIEMPO as $col => $tKey) {
                $val = (int) ($procRow->$col ?? 0);
                if ($val > 0) {
                    $activeMachinesByKey[$tKey] = $val;
                }
            }
        }

        $customDisplayByKey = [];
        if (Schema::hasTable('clase_procesos_custom')) {
            $customRows = ClaseProcesoCustom::with('proceso')
                ->where('id_clase', '=', $class->id, 'and')
                ->get();
            foreach ($customRows as $cr) {
                if ($cr->proceso && (int) $cr->maquinas > 0) {
                    $k = self::toTiempoKey($cr->proceso->nombre_display);
                    $activeMachinesByKey[$k] = (int) $cr->maquinas;
                    $customDisplayByKey[$k] = (string) $cr->proceso->nombre_display;
                }
            }
        }

        // Tiempos actuales en BD (`tiempos_produccion`)
        $existingRows = TiempoProduccion::query()
            ->where('id_clase', '=', $class->id, 'and')
            ->orderBy('id', 'asc')
            ->get();

        $currentByKey = [];
        $lastUpdatedAt = null;
        foreach ($existingRows as $row) {
            $canonicalKey = self::toTiempoKey($row->proceso);
            if ($canonicalKey === '') {
                continue;
            }
            // Preferir la última fila válida si hubiese duplicados heredados
            $currentByKey[$canonicalKey] = is_numeric($row->tiempo) ? (int) round((float) $row->tiempo) : 0;
            if ($row->updated_at && ($lastUpdatedAt === null || $row->updated_at->gt($lastUpdatedAt))) {
                $lastUpdatedAt = $row->updated_at;
            }
        }

        // Operadores activos en máquina ahora mismo para esta clase (solo informativo — NUNCA se modifican sus metas)
        $activeOperators = Maquinas::query()
            ->join('metas', 'maquinas.id_meta', '=', 'metas.id')
            ->leftJoin('users', 'metas.id_usuario', '=', 'users.matricula')
            ->where('metas.id_clase', '=', $class->id, 'and')
            ->select([
                'maquinas.maquina as maquina',
                'metas.proceso',
                'metas.id_usuario as matricula',
                'metas.t_estandar',
                'users.nombre',
                'users.a_paterno',
            ])
            ->get()
            ->map(function ($op) {
                $fullName = trim(($op->nombre ?? '') . ' ' . ($op->a_paterno ?? ''));

                return [
                    'maquina'    => (string) ($op->maquina ?? ''),
                    'proceso'    => (string) ($op->proceso ?? ''),
                    'proceso_key' => self::toTiempoKey($op->proceso),
                    'matricula'  => (string) ($op->matricula ?? ''),
                    'operador'   => $fullName !== '' ? $fullName : (string) ($op->matricula ?? ''),
                    't_estandar' => (int) ($op->t_estandar ?? 0),
                ];
            })
            ->values()
            ->all();

        $activeOpsByProcKey = [];
        foreach ($activeOperators as $op) {
            $activeOpsByProcKey[$op['proceso_key']][] = $op;
        }

        // Unir claves ordenadas: primero los estándares de la familia, luego activos en `procesos`, luego existentes en BD
        $orderedKeys = array_values(array_unique(array_merge(
            array_keys($standardByKey),
            array_keys($activeMachinesByKey),
            array_keys($currentByKey)
        )));

        $items = [];
        foreach ($orderedKeys as $key) {
            $stdVal = $standardByKey[$key] ?? 0;
            $curVal = array_key_exists($key, $currentByKey) ? $currentByKey[$key] : $stdVal;
            $machines = $activeMachinesByKey[$key] ?? 0;
            $isActiveInOt = $machines > 0;
            $label = $customDisplayByKey[$key] ?? self::toDisplayName($key);
            $opsOnProc = $activeOpsByProcKey[$key] ?? [];

            $items[] = [
                'proceso_key'      => $key,
                'label'            => $label,
                'tiempo_actual'    => $curVal,
                'tiempo_estandar'  => $stdVal,
                'maquinas'         => $machines,
                'activo_en_ot'     => $isActiveInOt,
                'piezas_por_turno' => $curVal > 0 ? (int) round(420 / $curVal) : 0,
                'operadores_en_maquina' => count($opsOnProc),
            ];
        }

        // Ordenar poniendo procesos activos en la OT primero (preservando secuencia relativa)
        usort($items, function ($a, $b) {
            if ($a['activo_en_ot'] !== $b['activo_en_ot']) {
                return $a['activo_en_ot'] ? -1 : 1;
            }

            return 0;
        });

        return [
            'ot' => [
                'id'      => (string) $ot->id,
                'moldura' => $ot->moldura?->nombre ?? 'Sin moldura',
                'cliente' => (string) ($ot->cliente ?? ''),
                'fecha'   => (string) ($ot->created_at ? $ot->created_at->format('Y-m-d') : ($ot->fecha_compra ?? '')),
            ],
            'clase' => [
                'id'            => (int) $class->id,
                'nombre'        => (string) $class->nombre,
                'base_type'     => $class->getBaseType(),
                'tamanio'       => (string) ($class->tamanio ?? 'Chico'),
                'pedido'        => (int) ($class->pedido ?? 0),
                'fecha_termino' => $class->fecha_termino ? (string) $class->fecha_termino : null,
                'hora_termino'  => $class->hora_termino ? (string) $class->hora_termino : null,
                'updated_token' => $lastUpdatedAt ? $lastUpdatedAt->format('Y-m-d H:i:s') : '',
            ],
            'active_operators' => $activeOperators,
            'items'            => $items,
        ];
    }

    /**
     * Guarda de forma atómica y blindada los tiempos de producción de UNA clase activa.
     * - Verifica elegibilidad de la OT/clase (nunca finalizadas ni viejas).
     * - Verifica concurrencia optimista (`expected_updated_token`) + bloqueo pesimista `lockForUpdate()`.
     * - NUNCA modifica registros de la tabla `metas` (ni históricos ni ya iniciados).
     * - Recalcula `fechas_procesos` y `fecha_termino` SOLO para esta `id_clase`.
     * - Registra bitácora completa en `tiempos_produccion_logs` y `SystemLog`.
     *
     * @param  array<string, int>  $timesByKey
     * @return array<string, mixed>
     */
    public function saveClassTimes(
        Clase $class,
        array $timesByKey,
        string $reasonCategory,
        ?string $reasonDetail,
        ?string $expectedUpdatedToken
    ): array {
        $ot = Orden_trabajo::query()->find($class->id_ot);
        if (! $ot || (int) $class->finalizada !== 0 || ! $this->isWorkOrderEligible($ot)) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'No se pueden modificar tiempos de una O.T. finalizada o fuera del periodo activo editable.',
            ];
        }

        // Procesos activos en la clase (estos exigen >= 1 minuto)
        $activeKeys = [];
        $procRow = Procesos::query()->where('id_clase', '=', $class->id, 'and')->first();
        if ($procRow) {
            foreach (self::PROCESO_COL_TO_TIEMPO as $col => $tKey) {
                if ((int) ($procRow->$col ?? 0) > 0) {
                    $activeKeys[$tKey] = true;
                }
            }
        }

        // Validar todos los valores antes de abrir transacción
        $sanitized = [];
        foreach ($timesByKey as $rawKey => $rawVal) {
            $key = self::toTiempoKey((string) $rawKey);
            if ($key === '') {
                continue;
            }
            if (! is_numeric($rawVal) || (int) $rawVal != (float) $rawVal) {
                return [
                    'status'  => 422,
                    'success' => false,
                    'message' => 'El tiempo de "' . self::toDisplayName($key) . '" debe ser un número entero en minutos.',
                ];
            }
            $val = (int) $rawVal;
            $isActive = isset($activeKeys[$key]);
            $minAllowed = $isActive ? self::MIN_MINUTES : 0;

            if ($val < $minAllowed || $val > self::MAX_MINUTES) {
                $msg = $isActive
                    ? 'El proceso activo "' . self::toDisplayName($key) . '" debe tener entre ' . self::MIN_MINUTES . ' y ' . self::MAX_MINUTES . ' minutos.'
                    : 'El proceso "' . self::toDisplayName($key) . '" debe tener entre 0 y ' . self::MAX_MINUTES . ' minutos.';

                return [
                    'status'  => 422,
                    'success' => false,
                    'message' => $msg,
                ];
            }
            $sanitized[$key] = $val;
        }

        if (empty($sanitized)) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'No se recibieron tiempos válidos para guardar.',
            ];
        }

        $user = auth()->user();
        $userName = $user
            ? trim(($user->nombre ?? '') . ' ' . ($user->a_paterno ?? '') . ' ' . ($user->a_materno ?? ''))
            : 'Sistema';
        $userMatricula = (string) ($user?->matricula ?? 'SYSTEM');

        DB::beginTransaction();
        try {
            // Bloquear filas de tiempos de esta clase para evitar condiciones de carrera
            $lockedRows = TiempoProduccion::query()
                ->where('id_clase', '=', $class->id, 'and')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->get();

            // Control de concurrencia optimista
            $currentToken = '';
            foreach ($lockedRows as $r) {
                if ($r->updated_at) {
                    $ts = $r->updated_at->format('Y-m-d H:i:s');
                    if ($currentToken === '' || $ts > $currentToken) {
                        $currentToken = $ts;
                    }
                }
            }

            if ($expectedUpdatedToken !== null && $expectedUpdatedToken !== '' && $currentToken !== '' && $expectedUpdatedToken !== $currentToken) {
                DB::rollBack();

                return [
                    'status'  => 409,
                    'success' => false,
                    'message' => 'Otro usuario modificó los tiempos de esta clase hace unos segundos. Recarga los datos antes de guardar para no sobrescribir cambios.',
                ];
            }

            // Indexar filas existentes por clave canónica y detectar posibles duplicados heredados
            $rowsByKey = [];
            $duplicateIdsToDelete = [];
            foreach ($lockedRows as $r) {
                $k = self::toTiempoKey($r->proceso);
                if ($k === '') {
                    continue;
                }
                if (isset($rowsByKey[$k])) {
                    // Conservar la más reciente, marcar la anterior como duplicada
                    $duplicateIdsToDelete[] = $rowsByKey[$k]->id;
                }
                $rowsByKey[$k] = $r;
            }

            $changes = [];
            foreach ($sanitized as $key => $newVal) {
                $existing = $rowsByKey[$key] ?? null;
                $oldVal = $existing && is_numeric($existing->tiempo) ? (int) round((float) $existing->tiempo) : 0;

                if ($existing) {
                    $needsSave = ($oldVal !== $newVal) || ($existing->proceso !== $key) || ($existing->tamanio !== $class->tamanio);
                    if ($needsSave) {
                        $existing->clase = $class->nombre;
                        $existing->tamanio = (string) ($class->tamanio ?? 'Chico');
                        $existing->proceso = $key;
                        $existing->tiempo = (string) $newVal;
                        $existing->save();
                    }
                } else {
                    $nuevo = new TiempoProduccion();
                    $nuevo->id_clase = $class->id;
                    $nuevo->clase = $class->nombre;
                    $nuevo->tamanio = (string) ($class->tamanio ?? 'Chico');
                    $nuevo->proceso = $key;
                    $nuevo->tiempo = (string) $newVal;
                    $nuevo->save();
                }

                if ($oldVal !== $newVal) {
                    $changes[] = [
                        'proceso' => $key,
                        'label'   => self::toDisplayName($key),
                        'antes'   => $oldVal,
                        'despues' => $newVal,
                        'delta'   => $newVal - $oldVal,
                    ];
                }
            }

            if (! empty($duplicateIdsToDelete)) {
                TiempoProduccion::query()->whereIn('id', $duplicateIdsToDelete)->delete();
            }

            if (empty($changes)) {
                DB::commit();

                return [
                    'status'  => 200,
                    'success' => true,
                    'message' => 'No se detectaron cambios respecto a los tiempos actuales.',
                    'changes_count' => 0,
                    'data'    => $this->getClassTimesPayload($class->fresh()),
                ];
            }

            // Recálculo ESTRICTAMENTE ACOTADO a esta única clase (sin tocar otras clases ni tabla `metas`)
            $fechasRecalculadas = $this->recalculateProcessDatesForSingleClass($class);

            // Auditoría en tabla dedicada `tiempos_produccion_logs`
            TiempoProduccionLog::safeRecord([
                'scope'                 => TiempoProduccionLog::SCOPE_OT_CLASE,
                'id_ot'                 => (string) $class->id_ot,
                'id_clase'              => (int) $class->id,
                'clase_nombre'          => (string) $class->nombre,
                'tamanio'               => (string) ($class->tamanio ?? 'Chico'),
                'modified_by_matricula' => $userMatricula,
                'modified_by_name'      => $userName !== '' ? $userName : $userMatricula,
                'reason_category'       => $reasonCategory,
                'reason_detail'         => $reasonDetail ? trim($reasonDetail) : null,
                'changes_json'          => $changes,
                'fechas_recalculadas'   => $fechasRecalculadas,
            ]);

            // Auditoría en `system_logs`
            $summaryParts = array_map(
                fn ($c) => "{$c['label']}: {$c['antes']}→{$c['despues']} min",
                array_slice($changes, 0, 8)
            );
            if (count($changes) > 8) {
                $summaryParts[] = 'y ' . (count($changes) - 8) . ' más';
            }
            $motivoLabel = TiempoProduccionLog::categoryLabel($reasonCategory);
            $detailSuffix = $reasonDetail ? ' (' . trim($reasonDetail) . ')' : '';

            SystemLog::create([
                'user_matricula' => $userMatricula,
                'action'         => 'Catálogo Tiempos: Modificación OT',
                'details'        => "OT {$class->id_ot} / {$class->nombre} ({$class->tamanio}). Motivo: {$motivoLabel}{$detailSuffix}. Cambios: " . implode('; ', $summaryParts) . '. (No afecta metas iniciadas).',
                'ot'             => (string) $class->id_ot,
                'clase'          => (string) $class->nombre,
                'id_ot'          => (string) $class->id_ot,
                'id_clase'       => (int) $class->id,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();

            return [
                'status'        => 200,
                'success'       => true,
                'message'       => 'Se actualizaron ' . count($changes) . ' tiempo(s) de producción correctamente. Aplica a nuevos reportes.',
                'changes_count' => count($changes),
                'data'          => $this->getClassTimesPayload($class->fresh()),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al guardar tiempos de producción de clase', [
                'user_id'  => auth()->id(),
                'id_clase' => $class->id,
                'id_ot'    => $class->id_ot,
                'error'    => $e->getMessage(),
                'trace'    => $e->getTraceAsString(),
            ]);

            return [
                'status'  => 500,
                'success' => false,
                'message' => 'Error interno al guardar los tiempos de producción.',
            ];
        }
    }

    /**
     * Recalcula `fechas_procesos` y `clases.fecha_termino` / `hora_termino`
     * EXCLUSIVAMENTE para una clase activa (`id_clase`), sin tocar otras OTs ni `metas`.
     */
    public function recalculateProcessDatesForSingleClass(Clase $class): bool
    {
        if ((int) $class->finalizada !== 0) {
            return false;
        }

        $procRow = Procesos::query()->where('id_clase', '=', $class->id, 'and')->first();
        if (! $procRow) {
            return false;
        }

        $orderedCols = $this->getOrderedNativeColumnsForClass($class);
        if (empty($orderedCols)) {
            return false;
        }

        $activeCols = [];
        foreach ($orderedCols as $col) {
            if ((int) ($procRow->$col ?? 0) > 0) {
                $activeCols[] = $col;
            }
        }

        if (empty($activeCols)) {
            return false;
        }

        $classController = new ClassController();
        $noProceso = 0;
        $lastProcessDate = null;

        for ($i = 0; $i < count($orderedCols); $i++) {
            $col = $orderedCols[$i];
            $maquinas = (int) ($procRow->$col ?? 0);
            if ($maquinas > 0) {
                $lastProcessDate = $classController->registerProcessDates($class, $orderedCols, $i, $noProceso, $maquinas);
                $noProceso++;
            }
        }

        if ($lastProcessDate && $lastProcessDate->fecha_fin) {
            $freshClass = Clase::query()->find($class->id);
            if ($freshClass) {
                $freshClass->fecha_termino = Carbon::parse($lastProcessDate->fecha_fin)->format('Y-m-d');
                $freshClass->hora_termino = Carbon::parse($lastProcessDate->fecha_fin)->format('H:i:s');
                $freshClass->save();
            }

            return true;
        }

        return false;
    }

    /**
     * Devuelve las columnas nativas ordenadas de procesos para una clase (familias estándar o catálogo).
     *
     * @return string[]
     */
    protected function getOrderedNativeColumnsForClass(Clase $class): array
    {
        $baseType = $class->getBaseType();
        switch ($baseType) {
            case 'Bombillo':
                return ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
            case 'Molde':
                return ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
            case 'Obturador':
            case 'Fondo':
                return ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
            case 'Candado Obturador':
                return ['operacionEquipo'];
            case 'Corona':
                return ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
            case 'Plato':
                return ['barreno_maniobra', 'operacionEquipo'];
            case 'Embudo':
                return ['operacionEquipo', 'embudoCM'];
            case 'Cabeza de Soplo':
                return ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
            default:
                return $class->getCatalogNativeProcessColumns();
        }
    }

    /**
     * Construye la estructura completa de Plantillas Maestras de Tiempos Estándar para la Pestaña 2.
     *
     * @return array<string, mixed>
     */
    public function getTemplateCatalogPayload(): array
    {
        $this->ensureDefaultsSeeded();

        $dbByCombo = [];
        $updatedMeta = [];
        if (CatalogoTiempoEstandar::tableExists()) {
            $rows = CatalogoTiempoEstandar::query()
                ->with('updatedByUser:id,nombre,a_paterno')
                ->where('activo', '=', true, 'and')
                ->get();

            foreach ($rows as $row) {
                $combo = $row->tipo_base . '|' . $row->tamanio;
                $dbByCombo[$combo][$row->proceso_clave] = (int) $row->tiempo_minutos;
                if ($row->updated_at) {
                    $ts = $row->updated_at->format('Y-m-d H:i:s');
                    if (! isset($updatedMeta[$combo]) || $ts > $updatedMeta[$combo]['updated_at']) {
                        $updatedMeta[$combo] = [
                            'updated_at' => $ts,
                            'updated_by' => $row->updatedByUser
                                ? trim($row->updatedByUser->nombre . ' ' . $row->updatedByUser->a_paterno)
                                : null,
                        ];
                    }
                }
            }
        }

        $families = [];
        foreach (self::DEFAULT_STANDARD_TIMES as $tipoBase => $sizes) {
            $sizeList = [];
            foreach ($sizes as $tamanio => $defaultMap) {
                $combo = $tipoBase . '|' . $tamanio;
                $items = [];
                foreach ($defaultMap as $displayName => $defaultMin) {
                    $key = self::toTiempoKey($displayName);
                    $currentVal = $dbByCombo[$combo][$key] ?? (int) $defaultMin;
                    $items[] = [
                        'proceso_key'      => $key,
                        'label'            => self::toDisplayName($key),
                        'tiempo_minutos'   => $currentVal,
                        'default_minutos'  => (int) $defaultMin,
                        'piezas_por_turno' => $currentVal > 0 ? (int) round(420 / $currentVal) : 0,
                    ];
                }

                $sizeList[$tamanio] = [
                    'tamanio'    => $tamanio,
                    'updated_at' => $updatedMeta[$combo]['updated_at'] ?? '',
                    'updated_by' => $updatedMeta[$combo]['updated_by'] ?? null,
                    'items'      => $items,
                ];
            }

            $families[] = [
                'tipo_base'   => $tipoBase,
                'has_sizes'   => in_array($tipoBase, self::SIZED_FAMILIES, true),
                'sizes'       => array_keys($sizes),
                'templates'   => $sizeList,
            ];
        }

        return [
            'tables_ready' => CatalogoTiempoEstandar::tableExists(),
            'families'     => $families,
        ];
    }

    /**
     * Guarda cambios en la Plantilla Maestra (aplica solo a futuras OTs que se creen).
     *
     * @param  array<string, int>  $timesByKey
     * @return array<string, mixed>
     */
    public function saveTemplateTimes(
        string $tipoBase,
        string $tamanio,
        array $timesByKey,
        string $reasonCategory,
        ?string $reasonDetail
    ): array {
        if (! CatalogoTiempoEstandar::tableExists()) {
            return [
                'status'  => 503,
                'success' => false,
                'message' => 'La tabla catalogo_tiempos_estandar aún no está migrada. Ejecute php artisan migrate.',
            ];
        }

        if (! isset(self::DEFAULT_STANDARD_TIMES[$tipoBase])) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'Tipo de clase estándar no reconocido.',
            ];
        }

        $effectiveSize = $this->resolveEffectiveSize($tipoBase, $tamanio);
        if (! isset(self::DEFAULT_STANDARD_TIMES[$tipoBase][$effectiveSize])) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'Tamaño inválido para la familia seleccionada.',
            ];
        }

        $allowedDisplayMap = self::DEFAULT_STANDARD_TIMES[$tipoBase][$effectiveSize];
        $allowedKeys = [];
        foreach ($allowedDisplayMap as $disp => $defVal) {
            $allowedKeys[self::toTiempoKey($disp)] = (int) $defVal;
        }

        $sanitized = [];
        foreach ($timesByKey as $rawKey => $rawVal) {
            $key = self::toTiempoKey((string) $rawKey);
            if (! array_key_exists($key, $allowedKeys)) {
                continue;
            }
            if (! is_numeric($rawVal) || (int) $rawVal != (float) $rawVal) {
                return [
                    'status'  => 422,
                    'success' => false,
                    'message' => 'El tiempo estándar de "' . self::toDisplayName($key) . '" debe ser un número entero.',
                ];
            }
            $val = (int) $rawVal;
            if ($val < 0 || $val > self::MAX_MINUTES) {
                return [
                    'status'  => 422,
                    'success' => false,
                    'message' => 'El tiempo estándar de "' . self::toDisplayName($key) . '" debe estar entre 0 y ' . self::MAX_MINUTES . ' minutos.',
                ];
            }
            $sanitized[$key] = $val;
        }

        if (empty($sanitized)) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'No se recibieron tiempos válidos para actualizar en la plantilla.',
            ];
        }

        $this->ensureDefaultsSeeded();

        $user = auth()->user();
        $userName = $user
            ? trim(($user->nombre ?? '') . ' ' . ($user->a_paterno ?? '') . ' ' . ($user->a_materno ?? ''))
            : 'Sistema';
        $userMatricula = (string) ($user?->matricula ?? 'SYSTEM');

        DB::beginTransaction();
        try {
            $existingRows = CatalogoTiempoEstandar::query()
                ->where('tipo_base', '=', $tipoBase, 'and')
                ->where('tamanio', '=', $effectiveSize, 'and')
                ->lockForUpdate()
                ->get()
                ->keyBy('proceso_clave');

            $changes = [];
            foreach ($sanitized as $key => $newVal) {
                $row = $existingRows->get($key);
                $oldVal = $row ? (int) $row->tiempo_minutos : $allowedKeys[$key];

                if ($row) {
                    if ($oldVal !== $newVal) {
                        $row->tiempo_minutos = $newVal;
                        $row->updated_by = $user?->id;
                        $row->save();
                    }
                } else {
                    CatalogoTiempoEstandar::create([
                        'tipo_base'         => $tipoBase,
                        'catalogo_clase_id' => null,
                        'tamanio'           => $effectiveSize,
                        'proceso_clave'     => $key,
                        'tiempo_minutos'    => $newVal,
                        'activo'            => true,
                        'updated_by'        => $user?->id,
                    ]);
                }

                if ($oldVal !== $newVal) {
                    $changes[] = [
                        'proceso' => $key,
                        'label'   => self::toDisplayName($key),
                        'antes'   => $oldVal,
                        'despues' => $newVal,
                        'delta'   => $newVal - $oldVal,
                    ];
                }
            }

            if (empty($changes)) {
                DB::commit();

                return [
                    'status'        => 200,
                    'success'       => true,
                    'message'       => 'No se detectaron cambios en la plantilla estándar.',
                    'changes_count' => 0,
                    'catalog'       => $this->getTemplateCatalogPayload(),
                ];
            }

            TiempoProduccionLog::safeRecord([
                'scope'                 => TiempoProduccionLog::SCOPE_PLANTILLA,
                'id_ot'                 => null,
                'id_clase'              => null,
                'clase_nombre'          => $tipoBase,
                'tamanio'               => $effectiveSize,
                'modified_by_matricula' => $userMatricula,
                'modified_by_name'      => $userName !== '' ? $userName : $userMatricula,
                'reason_category'       => $reasonCategory,
                'reason_detail'         => $reasonDetail ? trim($reasonDetail) : null,
                'changes_json'          => $changes,
                'fechas_recalculadas'   => false,
            ]);

            $summaryParts = array_map(
                fn ($c) => "{$c['label']}: {$c['antes']}→{$c['despues']} min",
                array_slice($changes, 0, 8)
            );
            if (count($changes) > 8) {
                $summaryParts[] = 'y ' . (count($changes) - 8) . ' más';
            }
            $motivoLabel = TiempoProduccionLog::categoryLabel($reasonCategory);
            $detailSuffix = $reasonDetail ? ' (' . trim($reasonDetail) . ')' : '';

            SystemLog::create([
                'user_matricula' => $userMatricula,
                'action'         => 'Catálogo Tiempos: Plantilla Maestra',
                'details'        => "Plantilla {$tipoBase} ({$effectiveSize}). Motivo: {$motivoLabel}{$detailSuffix}. Cambios: " . implode('; ', $summaryParts) . '. (Aplica solo a futuras OTs).',
                'clase'          => "{$tipoBase} ({$effectiveSize})",
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoTiempoEstandar::clearCache();

            return [
                'status'        => 200,
                'success'       => true,
                'message'       => 'Plantilla estándar actualizada (' . count($changes) . ' cambio(s)). Aplicará automáticamente a futuras OTs.',
                'changes_count' => count($changes),
                'catalog'       => $this->getTemplateCatalogPayload(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al actualizar plantilla maestra de tiempos', [
                'user_id'   => auth()->id(),
                'tipo_base' => $tipoBase,
                'tamanio'   => $effectiveSize,
                'error'     => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
            ]);

            return [
                'status'  => 500,
                'success' => false,
                'message' => 'Error interno al actualizar la plantilla estándar.',
            ];
        }
    }

    /**
     * Guarda cambios en la matriz de los 3 tamaños (Chico / Mediano / Grande) de una familia
     * dentro de una sola transacción atómica, sin afectar OTs existentes ni metas iniciadas.
     *
     * @param  array<string, array<string, mixed>>  $timesBySize  Ej. ['Chico' => ['cepillado' => 52], 'Mediano' => [...]]
     * @return array<string, mixed>
     */
    public function saveFamilyMatrixTimes(
        string $tipoBase,
        array $timesBySize,
        string $reasonCategory,
        ?string $reasonDetail
    ): array {
        if (! CatalogoTiempoEstandar::tableExists()) {
            return [
                'status'  => 503,
                'success' => false,
                'message' => 'La tabla catalogo_tiempos_estandar aún no está migrada. Ejecute php artisan migrate.',
            ];
        }

        if (! isset(self::DEFAULT_STANDARD_TIMES[$tipoBase])) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'Familia de clase estándar no reconocida.',
            ];
        }

        $sanitizedBySize = [];
        foreach ($timesBySize as $rawSize => $procMap) {
            if (! is_array($procMap)) {
                continue;
            }
            $effectiveSize = $this->resolveEffectiveSize($tipoBase, (string) $rawSize);
            if (! isset(self::DEFAULT_STANDARD_TIMES[$tipoBase][$effectiveSize])) {
                return [
                    'status'  => 422,
                    'success' => false,
                    'message' => "Tamaño inválido ({$rawSize}) para la familia {$tipoBase}.",
                ];
            }

            $allowedDisplayMap = self::DEFAULT_STANDARD_TIMES[$tipoBase][$effectiveSize];
            $allowedKeys = [];
            foreach ($allowedDisplayMap as $disp => $defVal) {
                $allowedKeys[self::toTiempoKey($disp)] = (int) $defVal;
            }

            foreach ($procMap as $rawKey => $rawVal) {
                $key = self::toTiempoKey((string) $rawKey);
                if (! array_key_exists($key, $allowedKeys)) {
                    continue;
                }
                if (! is_numeric($rawVal) || (int) $rawVal != (float) $rawVal) {
                    return [
                        'status'  => 422,
                        'success' => false,
                        'message' => 'El tiempo de "' . self::toDisplayName($key) . "\" ({$effectiveSize}) debe ser un número entero.",
                    ];
                }
                $val = (int) $rawVal;
                if ($val < 0 || $val > self::MAX_MINUTES) {
                    return [
                        'status'  => 422,
                        'success' => false,
                        'message' => 'El tiempo de "' . self::toDisplayName($key) . "\" ({$effectiveSize}) debe estar entre 0 y " . self::MAX_MINUTES . ' minutos.',
                    ];
                }
                $sanitizedBySize[$effectiveSize][$key] = [
                    'value'   => $val,
                    'default' => $allowedKeys[$key],
                ];
            }
        }

        if (empty($sanitizedBySize)) {
            return [
                'status'  => 422,
                'success' => false,
                'message' => 'No se recibieron tiempos válidos para actualizar.',
            ];
        }

        $this->ensureDefaultsSeeded();

        $user = auth()->user();
        $userName = $user
            ? trim(($user->nombre ?? '') . ' ' . ($user->a_paterno ?? '') . ' ' . ($user->a_materno ?? ''))
            : 'Sistema';
        $userMatricula = (string) ($user?->matricula ?? 'SYSTEM');

        DB::beginTransaction();
        try {
            $lockedRows = CatalogoTiempoEstandar::query()
                ->where('tipo_base', '=', $tipoBase, 'and')
                ->whereIn('tamanio', array_keys($sanitizedBySize), 'and', false)
                ->lockForUpdate()
                ->get();

            $rowsMap = [];
            foreach ($lockedRows as $r) {
                $rowsMap[$r->tamanio . '|' . $r->proceso_clave] = $r;
            }

            $allChanges = [];
            $touchedSizes = [];

            foreach ($sanitizedBySize as $size => $items) {
                foreach ($items as $key => $meta) {
                    $newVal = $meta['value'];
                    $row = $rowsMap[$size . '|' . $key] ?? null;
                    $oldVal = $row ? (int) $row->tiempo_minutos : $meta['default'];

                    if ($row) {
                        if ($oldVal !== $newVal) {
                            $row->tiempo_minutos = $newVal;
                            $row->updated_by = $user?->id;
                            $row->save();
                        }
                    } else {
                        CatalogoTiempoEstandar::create([
                            'tipo_base'         => $tipoBase,
                            'catalogo_clase_id' => null,
                            'tamanio'           => $size,
                            'proceso_clave'     => $key,
                            'tiempo_minutos'    => $newVal,
                            'activo'            => true,
                            'updated_by'        => $user?->id,
                        ]);
                    }

                    if ($oldVal !== $newVal) {
                        $touchedSizes[$size] = true;
                        $sizeLabel = $size === 'Unico' ? '' : " [{$size}]";
                        $allChanges[] = [
                            'proceso' => $key,
                            'tamanio' => $size,
                            'label'   => self::toDisplayName($key) . $sizeLabel,
                            'antes'   => $oldVal,
                            'despues' => $newVal,
                            'delta'   => $newVal - $oldVal,
                        ];
                    }
                }
            }

            if (empty($allChanges)) {
                DB::commit();

                return [
                    'status'        => 200,
                    'success'       => true,
                    'message'       => 'No se detectaron cambios en la plantilla estándar.',
                    'changes_count' => 0,
                    'catalog'       => $this->getTemplateCatalogPayload(),
                ];
            }

            $sizeSummary = match (count($touchedSizes)) {
                1 => (string) array_key_first($touchedSizes),
                3 => 'Todos (3 tamaños)',
                default => implode(' / ', array_keys($touchedSizes)),
            };
            $sizeSummary = mb_substr($sizeSummary, 0, 50, 'UTF-8');

            TiempoProduccionLog::safeRecord([
                'scope'                 => TiempoProduccionLog::SCOPE_PLANTILLA,
                'id_ot'                 => null,
                'id_clase'              => null,
                'clase_nombre'          => $tipoBase,
                'tamanio'               => $sizeSummary,
                'modified_by_matricula' => $userMatricula,
                'modified_by_name'      => $userName !== '' ? $userName : $userMatricula,
                'reason_category'       => $reasonCategory,
                'reason_detail'         => $reasonDetail ? trim($reasonDetail) : null,
                'changes_json'          => $allChanges,
                'fechas_recalculadas'   => false,
            ]);

            $summaryParts = array_map(
                fn ($c) => "{$c['label']}: {$c['antes']}→{$c['despues']} min",
                array_slice($allChanges, 0, 8)
            );
            if (count($allChanges) > 8) {
                $summaryParts[] = 'y ' . (count($allChanges) - 8) . ' más';
            }
            $motivoLabel = TiempoProduccionLog::categoryLabel($reasonCategory);
            $detailSuffix = $reasonDetail ? ' (' . trim($reasonDetail) . ')' : '';

            SystemLog::create([
                'user_matricula' => $userMatricula,
                'action'         => 'Catálogo Tiempos: Plantilla Maestra',
                'details'        => "Plantilla {$tipoBase} ({$sizeSummary}). Motivo: {$motivoLabel}{$detailSuffix}. Cambios: " . implode('; ', $summaryParts) . '. (Aplica solo a futuras OTs).',
                'clase'          => "{$tipoBase} ({$sizeSummary})",
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoTiempoEstandar::clearCache();

            return [
                'status'        => 200,
                'success'       => true,
                'message'       => 'Plantilla estándar actualizada (' . count($allChanges) . ' cambio(s)). Aplicará automáticamente a futuras OTs.',
                'changes_count' => count($allChanges),
                'catalog'       => $this->getTemplateCatalogPayload(),
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al actualizar matriz de plantilla maestra de tiempos', [
                'user_id'   => auth()->id(),
                'tipo_base' => $tipoBase,
                'error'     => $e->getMessage(),
                'trace'     => $e->getTraceAsString(),
            ]);

            return [
                'status'  => 500,
                'success' => false,
                'message' => 'Error interno al actualizar la plantilla estándar.',
            ];
        }
    }
}
