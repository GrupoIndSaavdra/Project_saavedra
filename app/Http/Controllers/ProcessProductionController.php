<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHeaderProcessRequest;
use App\Models\CatalogoClase;
use App\Models\CatalogoProceso;
use App\Models\Clase;
use App\Models\Maquinas;
use App\Models\MetaModificationLog;
use App\Models\Metas;
use App\Models\Moldura;
use App\Models\Orden_trabajo;
use App\Models\Pieza;
use App\Models\ProcesoGenerico;
use App\Models\ProcesoGenerico_pza;
use App\Models\Procesos;
use App\Models\ProductionDateContingency;
use App\Models\SoldaduraPTA;
use App\Models\SoldaduraPTA_pza;
use App\Models\SystemLog;
use App\Models\tiempoproduccion;
use App\Models\User;
use Carbon\Carbon;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ProcessProductionController extends Controller
{
    /** @var \App\Http\Controllers\ProcessesController */
    protected $processesController;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (auth()->check() && !in_array((string) auth()->user()->perfil, ['9', '10', '0'], true)) {
                abort(403, 'Acceso denegado: tu perfil no tiene permisos para acceder a esta sección.');
            }

            return $next($request);
        });
        $this->processesController = new ProcessesController();
    }

    /**
     * Resuelve el problema de max_input_vars truncando datos en formularios grandes.
     * Si el front-end envía 'piece_data_json', se decodifica y se fusiona en el request.
     */
    protected function mergeJsonIntoRequest(Request $request)
    {
        if ($request->has('piece_data_json')) {
            $jsonData = json_decode($request->input('piece_data_json'), true);
            if (is_array($jsonData)) {
                $request->merge($jsonData);
            }
        }
    }

    /**
     * @param  mixed  $returnArray
     * @return \Illuminate\Contracts\View\View|array<int|string, array<string, mixed>>|null
     */
    public function show($returnArray = null)
    {
        // ── OPTIMIZACIÓN: Cache en archivo de órdenes de trabajo activas por 5 minutos (driver file para no saturar MySQL) ──
        /** @var array<int|string, array<string, mixed>>|null $workOrders */
        $workOrders = null;
        try {
            $workOrders = Cache::store('file')->remember('process_production_work_orders_tree', 300, function () {
                return $this->buildActiveWorkOrdersTree();
            });
        } catch (\Throwable $e) {
            $workOrders = $this->buildActiveWorkOrdersTree();
        }

        if ($returnArray != null) {
            return $workOrders; // Si se solicita un array, se retorna el array de órdenes de trabajo
        }

        $operatorRecentMetas = $this->getOperatorIncompleteMetasByDate($workOrders);

        return view('processes_views.processProduction_view', compact('workOrders', 'operatorRecentMetas'));
    }

    /**
     * Determina si una meta aún no se registró completa (avance < meta, resultado en 0 o piezas pendientes en estado 0/1).
     */
    protected function isMetaIncomplete(Metas $meta, ?Clase $class = null): bool
    {
        $resultado = (float) ($meta->resultado ?? 0);
        $targetMeta = (float) ($meta->meta ?? 0);

        if ($resultado <= 0) {
            return true;
        }

        if ($targetMeta > 0 && $resultado < $targetMeta) {
            return true;
        }

        // Verificar también si dejó alguna pieza a medias (estado 0 o 1) en su tabla del proceso
        $rawProceso = (string) ($meta->proceso ?? '');
        $processString = str_contains($rawProceso, 'Operacion Equipo') ? $this->getSub_Process($rawProceso, 0) : $rawProceso;
        $claseObj = $class ?? ($meta->id_clase ? Clase::query()->find($meta->id_clase) : null);
        $modelPieces = $this->get_ModelProcessPieces($processString, $claseObj);

        if ($modelPieces && class_exists($modelPieces)) {
            $hasPendingPieces = $modelPieces::query()
                ->where('id_meta', '=', $meta->id, 'and')
                ->whereIn('estado', [0, 1], 'and', false)
                ->exists();
            if ($hasPendingPieces) {
                return true;
            }
        }

        return false;
    }

    /**
     * Obtiene los reportes (metas) incompletos recientes del operador logueado dentro de sus fechas permitidas,
     * para permitir auto-relleno y reanudación automática por fecha en el formulario de producción.
     *
     * @param  array<int|string, array<string, mixed>>|null  $workOrders
     * @return array<int, array<string, mixed>>
     */
    public function getOperatorIncompleteMetasByDate(?array $workOrders = null): array
    {
        $user = auth()->user();
        if (! $user || empty($user->matricula)) {
            return [];
        }

        $policy = ProductionDateContingency::getOperatorDatePolicy((string) $user->matricula);
        $minDate = $policy['min_date'] ?? now()->subDay()->format('Y-m-d');
        $maxDate = $policy['max_date'] ?? now()->format('Y-m-d');

        // Asegurar al menos hoy y ayer (turno nocturno) dentro de la consulta
        $yesterday = now()->subDay()->format('Y-m-d');
        if ($minDate > $yesterday) {
            $minDate = $yesterday;
        }

        $metas = Metas::query()
            ->where('id_usuario', '=', (string) $user->matricula, 'and')
            ->where('fecha', '>=', $minDate, 'and')
            ->where('fecha', '<=', $maxDate, 'and')
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        if ($metas->isEmpty()) {
            return [];
        }

        $classIds = $metas->pluck('id_clase')->filter()->unique()->values()->all();
        $classesById = Clase::query()
            ->whereIn('id', $classIds, 'and', false)
            ->where('finalizada', '=', 0, 'and')
            ->get()
            ->keyBy('id');

        $result = [];
        $seenKeys = [];

        foreach ($metas as $meta) {
            $class = $classesById->get($meta->id_clase);
            if (! $class) {
                continue;
            }

            if (! $this->isMetaIncomplete($meta, $class)) {
                continue;
            }

            $rawProceso = (string) ($meta->proceso ?? '');
            $processName = (string) $this->getSub_Process($rawProceso, 0);
            $subprocessName = $this->getSub_Process($rawProceso, 1);

            // Resolver la llave exacta de clase usada en el árbol $workOrders para hacer match directo en el <select>
            $classKey = trim((string) $class->nombre);
            $woKey = (string) $meta->id_ot;
            if (is_array($workOrders) && isset($workOrders[$woKey])) {
                if (! array_key_exists($classKey, $workOrders[$woKey])) {
                    $altKey = $classKey . ' (#' . $class->id . ')';
                    if (array_key_exists($altKey, $workOrders[$woKey])) {
                        $classKey = $altKey;
                    }
                }
            }

            // Mantener solo la meta incompleta más reciente por (fecha + OT + clase + proceso)
            $dedupKey = "{$meta->fecha}|{$woKey}|{$class->id}|{$rawProceso}";
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;

            $result[] = [
                'id' => (int) $meta->id,
                'workOrder' => $woKey,
                'class' => $classKey,
                'class_raw' => trim((string) $class->nombre),
                'process' => $processName,
                'subprocess' => $subprocessName ? (string) $subprocessName : '',
                'full_process' => $rawProceso,
                'date' => (string) $meta->fecha,
                'startTime' => substr((string) $meta->h_inicio, 0, 5),
                'endTime' => substr((string) $meta->h_termino, 0, 5),
                'machine' => (string) ($meta->maquina ?? ''),
                'resultado' => round((float) ($meta->resultado ?? 0), 2),
                'meta' => round((float) ($meta->meta ?? 0), 2),
            ];
        }

        return $result;
    }

    /**
     * Determina de forma segura si una clase corresponde a Candado Obturador
     * (independientemente de si su nombre incluye prefijo numérico o variante del catálogo).
     */
    protected function isCandadoClass(?Clase $class): bool
    {
        return $class !== null && ($class->getBaseType() === 'Candado Obturador' || $class->nombre === 'Candado Obturador');
    }

    /**
     * Resuelve la clase exacta de una OT priorizando ID explícito, nombre exacto y luego tipo base.
     *
     * @param  Collection<int, Clase>  $otClasses
     */
    protected function resolveClassFromCollection(Collection $otClasses, string $targetClassInput): ?Clase
    {
        if (preg_match('/\(#(\d+)\)$/', $targetClassInput, $m)) {
            $byId = $otClasses->firstWhere('id', (int) $m[1]);
            if ($byId) {
                return $byId;
            }
        }

        $exact = $otClasses->first(fn($c) => $c->nombre === $targetClassInput);
        if ($exact) {
            return $exact;
        }

        $byBase = $otClasses->first(fn($c) => $c->getBaseType() === $targetClassInput);
        if ($byBase) {
            return $byBase;
        }

        $targetNorm = Clase::normalizeClassName($targetClassInput);
        if ($targetNorm !== '') {
            return $otClasses->first(fn($c) => Clase::normalizeClassName($c->nombre) === $targetNorm);
        }

        return null;
    }

    /**
     * Construye el árbol de órdenes de trabajo activas con sus clases y procesos.
     * Solo incluye las clases asignadas a cada OT (finalizada = 0) que tengan procesos activos o plantilla.
     *
     * @return array<int|string, array<string, mixed>>|null
     */
    protected function buildActiveWorkOrdersTree(): ?array
    {
        /** @var array<int|string, mixed> $relations */
        $relations = [
            'moldura:id,nombre',
            'clases' => function ($q) {
                $q->where('finalizada', 0);
            },
            'clases.procesos',
        ];
        $hasCustomTable = Cache::store('file')->remember('schema_has_clase_procesos_custom', 3600, function () {
            return Schema::hasTable('clase_procesos_custom');
        });
        if ($hasCustomTable) {
            $relations[] = 'clases.procesosCustom.proceso';
        }

        /** @var Collection<int, Orden_trabajo> $wOrdersFounded */
        $wOrdersFounded = Orden_trabajo::query()
            ->select('id', 'id_moldura')
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            })
            ->with($relations)
            ->get();

        /** @var array<int|string, array<string, mixed>> $workOrdersTree */
        $workOrdersTree = [];
        if ($wOrdersFounded->isNotEmpty()) {
            foreach ($wOrdersFounded as $workOrder) {
                /** @var Collection<int, Clase>|null $classes */
                $classes = $workOrder->clases;
                if ($classes && $classes->isNotEmpty()) {
                    foreach ($classes as $class) {
                        if ($class->finalizada == 0) {
                            /** @var Procesos|null $processes */
                            $processes = $class->procesos;
                            if (!$processes) {
                                $processes = new Procesos();
                                $processes->id_clase = $class->id;
                                $processes->save();
                            }

                            $orderedProcesses = $this->setOrderedProcess($class, $processes);
                            if (!empty($orderedProcesses)) {
                                $woId = $workOrder->id;
                                if (!array_key_exists($woId, $workOrdersTree)) {
                                    /** @var Moldura|null $moldura */
                                    $moldura = $workOrder->moldura;
                                    $workOrdersTree[$woId] = [
                                        'moldura' => $moldura ? (string) $moldura->nombre : 'Moldura no encontrada',
                                    ];
                                }

                                // Mostrar siempre el nombre completo real de la clase al operador
                                $classKey = trim((string) $class->nombre);

                                // Resguardo adicional si por datos históricos repetidos ya existe la llave
                                if (array_key_exists($classKey, $workOrdersTree[$woId])) {
                                    $classKey = $classKey . ' (#' . $class->id . ')';
                                }

                                $workOrdersTree[$woId][$classKey] = $orderedProcesses;
                            }
                        }
                    }
                }
            }
        }

        return count($workOrdersTree) > 0 ? $workOrdersTree : null;
    }

    /**
     * Obtiene la lista ordenada de claves de proceso (nativas y personalizadas) permitidas/activas para una clase.
     *
     * @param  mixed  $class
     * @param  mixed  $processes
     * @return array<int, string>
     */
    protected function resolveOrderedProcessKeys($class, $processes = null): array
    {
        $baseType = $class->getBaseType();
        $processesNotEmpty = $processes ?? $class->procesos ?? Procesos::query()->where('id_clase', $class->id)->first();

        // 1. Obtener plantilla oficial desde catalogo_clase_proceso (si existe)
        $templateKeys = [];
        $catClase = method_exists($class, 'resolveCatalogoClase') ? $class->resolveCatalogoClase() : null;
        if ($catClase && $catClase->procesos && $catClase->procesos->isNotEmpty()) {
            foreach ($catClase->procesos->where('activo', true) as $catProc) {
                $templateKeys[] = $catProc->clave_columna;
            }
        }

        // 2. Fallback a reglas por baseType solo si la clase no existe en catalogo_clases (legacy o despliegue sin migración)
        if (empty($templateKeys) && !$catClase && $baseType !== '') {
            switch ($baseType) {
                case 'Bombillo':
                    $templateKeys = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Molde':
                    $templateKeys = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Obturador':
                case 'Fondo':
                    $templateKeys = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                    break;
                case 'Corona':
                    $templateKeys = ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
                    break;
                case 'Plato':
                    $templateKeys = ['barreno_maniobra', 'operacionEquipo'];
                    break;
                case 'Embudo':
                    $templateKeys = ['operacionEquipo', 'embudoCM'];
                    break;
                case 'Cabeza de Soplo':
                    $templateKeys = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                    break;
                case 'Candado Obturador':
                    $templateKeys = ['operacionEquipo'];
                    break;
            }
        }

        // 3. Recolectar procesos explícitamente activos (> 0) en la OT actual (nativos + personalizados Camino A)
        $activeNativeKeys = [];
        if ($processesNotEmpty) {
            foreach (CatalogoProceso::NATIVE_COLUMNS as $col) {
                if (isset($processesNotEmpty->$col) && (int) $processesNotEmpty->$col > 0) {
                    $activeNativeKeys[] = $col;
                }
            }
        }

        $activeCustomKeys = [];
        if (Schema::hasTable('clase_procesos_custom')) {
            $customRows = $class->relationLoaded('procesosCustom')
                ? $class->procesosCustom
                : $class->procesosCustom()->with('proceso')->get();
            foreach ($customRows as $row) {
                if ($row->proceso && (int) $row->maquinas > 0) {
                    $activeCustomKeys[] = $row->proceso->clave_columna;
                }
            }
        }

        $hasExplicitConfig = !empty($activeNativeKeys) || !empty($activeCustomKeys);

        if ($hasExplicitConfig) {
            $activeSet = array_flip(array_merge($activeNativeKeys, $activeCustomKeys));
            // Respetar el orden de la plantilla y agregar al final cualquier proceso activo extra fuera de la plantilla
            $ordered = [];
            foreach ($templateKeys as $k) {
                if (isset($activeSet[$k])) {
                    $ordered[] = $k;
                    unset($activeSet[$k]);
                }
            }
            if (!empty($activeSet)) {
                $catalogSeq = CatalogoProceso::getCachedAll()->pluck('orden_secuencia', 'clave_columna')->toArray();
                $remaining = array_keys($activeSet);
                usort($remaining, fn($a, $b) => ($catalogSeq[$a] ?? 999) <=> ($catalogSeq[$b] ?? 999));
                $ordered = array_merge($ordered, $remaining);
            }

            return array_values(array_unique($ordered));
        }

        // 4. Si no tiene configuración explícita aún (todos en 0), usar la plantilla oficial de la clase
        return array_values(array_unique($templateKeys));
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processes
     * @return array<int, string>
     */
    public function setOrderedProcess($class, $processes = null): array
    {
        $orderedKeys = $this->resolveOrderedProcessKeys($class, $processes);
        if (empty($orderedKeys)) {
            return [];
        }

        $catalogMap = CatalogoProceso::getCachedAll()->keyBy('clave_columna');
        /** @var array<int, string> $result */
        $result = [];
        foreach ($orderedKeys as $key) {
            $catProc = $catalogMap->get($key);
            if ($catProc) {
                $result[] = (string) $catProc->nombre_display;
            } else {
                $converted = $this->processesController->convertProcessToString($key);
                if ($converted) {
                    $result[] = (string) $converted;
                }
            }
        }

        return $result;
    }

    /**
     * @param  int|string  $meta
     * @param  string  $process
     * @param  int|string|bool  $edit
     * @return \Illuminate\Contracts\View\View|\Illuminate\Http\RedirectResponse
     */
    public function showReportFormat($meta, $process, $edit)
    {
        $this->updateMeta($meta);
        /** @var array<int|string, array<string, mixed>>|null $workOrders */
        $workOrders = $this->show(true);

        /** @var Metas|null $metaModel */
        $metaModel = Metas::query()->find($meta);
        if (!$metaModel) {
            return redirect()->route('processProduction')->with('error', 'Meta no encontrada.');
        }

        /** @var Maquinas|null $machine */
        $machine = Maquinas::query()->where('id_meta', $metaModel->id)->first();
        if (!$machine) {
            return redirect()->route('processProduction')->with('error', 'La máquina ha sido liberada. Por favor, crea una nueva meta para continuar registrando piezas.');
        }

        /** @var Clase $class */
        $class = Clase::query()->find($metaModel->id_clase);
        $isEdit = $edit != 0 ? $edit : false;

        $arrayData = $this->prepareReportData($metaModel, $class, $isEdit);
        $piecesData = $this->get_ArrayPieces($metaModel->proceso, $class, $metaModel);
        $pieceToBeUsed = $this->get_pieceToBeUsed($metaModel->proceso, $piecesData['availableAssemblies'], $metaModel, $class);

        if ($pieceToBeUsed instanceof \Illuminate\Http\RedirectResponse) {
            return $pieceToBeUsed;
        }

        return view('processes_views.processProduction_view', compact('arrayData', 'workOrders', 'pieceToBeUsed'));
    }

    /**
     * Prepare all data needed for the report view
     *
     * @return array<string, mixed>
     */
    private function prepareReportData(Metas $meta, Clase $class, bool|int $edit): array
    {
        /** @var Orden_trabajo|null $workOrder */
        $workOrder = Orden_trabajo::query()->find($meta->id_ot);
        /** @var Moldura|null $molding */
        $molding = Moldura::query()->find($workOrder->id_moldura);

        $process = (string) $this->getSub_Process($meta->proceso, 0);
        $subprocess = $this->getSub_Process($meta->proceso, 1);
        $piecesData = $this->get_ArrayPieces($meta->proceso, $class, $meta);

        $ptaTableHtml = $process === 'Soldadura PTA'
            ? $this->buildPtaTableHtml($meta, $class, $workOrder, $molding, $piecesData, $edit)
            : null;

        return [
            'operator' => $this->getOperatorName(),
            'workOrder' => $workOrder->id . ' - ' . $molding->nombre,
            'class' => $class->nombre,
            'process' => $process,
            'subprocess' => $subprocess,
            'startTime' => $meta->h_inicio,
            'endTime' => $meta->h_termino,
            'machine' => $meta->maquina,
            'date' => $meta->fecha,
            'edit' => $edit,
            'meta' => $meta,
            'numberPieces' => $this->verifyNumbersOfPieces($meta),
            'consignmentPieces' => $piecesData['consignmentPieces'],
            'remainingPieces' => $piecesData['remainingPieces'],
            'machinedPiecesInMeta' => $piecesData['machinedPiecesInMeta'],
            'availableAssemblies' => $piecesData['availableAssemblies'],
            'cNominals' => $this->saveCNominals($class, $process, $subprocess),
            'history' => $this->getProcessHistory($class),
            'ptaTableHtml' => $ptaTableHtml,
            'tipo_soldadura' => $class->tipo_soldadura,
        ];
    }

    /**
     * Renderiza la tabla simplificada de Soldadura PTA para la vista de producción.
     */
    private function buildPtaTableHtml(
        Metas $meta,
        Clase $class,
        Orden_trabajo $workOrder,
        Moldura $molding,
        array $piecesData,
        bool|int $edit
    ): string {
        $rawHistoryPieces = collect($piecesData['machinedPiecesInMeta'] ?? [])
            ->map(fn($item) => $item['piece'])
            ->sortBy(fn($p) => [(int) filter_var($p->n_pieza, FILTER_SANITIZE_NUMBER_INT), $p->n_pieza]);

        $piezasGroupHistory = $rawHistoryPieces->groupBy('n_pieza');

        $ptaLiberacion = [];
        foreach ($piezasGroupHistory->keys() as $nPieza) {
            $piezaDB = Pieza::query()->where('n_pieza', '=', $nPieza, 'and')
                ->where('proceso', '=', 'Soldadura PTA', 'and')
                ->where('id_clase', '=', $class->id, 'and')
                ->first();
            $ptaLiberacion[$nPieza] = $piezaDB ? (int) $piezaDB->liberacion : null;
        }

        $processIdString = str_replace(' ', '_', 'Soldadura PTA') . '_' . $class->nombre . '_' . $class->id_ot;
        $ptaProcessDB = SoldaduraPTA::query()->where('id_proceso', '=', $processIdString, 'and')->first();

        $firstActivePieceName = $ptaProcessDB
            ? SoldaduraPTA_pza::query()->where('id_proceso', '=', $ptaProcessDB->id, 'and')
                ->where('id_meta', '=', $meta->id, 'and')
                ->where('estado', '=', 1, 'and')
                ->orderBy('n_pieza')
                ->value('n_pieza')
            : null;

        $piezasGroupActivas = ($ptaProcessDB && $firstActivePieceName)
            ? SoldaduraPTA_pza::query()->where('id_proceso', '=', $ptaProcessDB->id, 'and')
                ->where('id_meta', '=', $meta->id, 'and')
                ->where('estado', '=', 1, 'and')
                ->where('n_pieza', '=', $firstActivePieceName, 'and')
                ->orderByRaw("FIELD(tipo_medida, 'D_Conexion_pico', 'D_Conexion_obt', 'Perfilado')")
                ->get()
                ->groupBy('n_pieza')
            : collect();

        $displayClass = $class->getBaseType() ?: $class->nombre;

        return view('processes_views.soldaduraPTA_table_partial', [
            'piezasGroup' => $piezasGroupHistory,
            'piezasGroupActivas' => $piezasGroupActivas,
            'modo' => ($edit == 2) ? 'captura' : 'reporte',
            'ptaLiberacion' => $ptaLiberacion,
            'esJuegoCompleto' => in_array(strtoupper($displayClass), ['OBTURADOR', 'FONDO']),
            'claseNombre' => $displayClass,
            'ptaProcessId' => $ptaProcessDB?->id,
            'ptaActiveProgram' => $ptaProcessDB?->programa_pta,
            'ptaOtId' => $workOrder->id,
            'ptaClaseId' => $class->id,
            'ptaOtLabel' => 'OT ' . $workOrder->id . ' - ' . $molding->nombre,
            'ptaClaseLabel' => $class->nombre,
        ])->render();
    }

    /**
     * Get formatted operator name
     */
    private function getOperatorName()
    {
        $user = auth()->user();

        return $user->matricula . ' - ' . $user->a_paterno . ' ' . $user->a_materno . ' ' . $user->nombre;
    }

    /**
     * @param  mixed  $processName
     * @param  mixed  $availableAssemblies
     * @param  mixed  $meta
     * @param  mixed  $class
     * @return mixed
     */
    public function get_pieceToBeUsed($processName, $availableAssemblies, $meta, $class): mixed
    {
        // Obtener el proceso
        $processString = str_contains($processName, 'Operacion Equipo') ? $this->getSub_Process($processName, 0) : $processName;
        $modelProcess = $this->get_ModelProcess($processString, $class);
        $id_process = str_replace(' ', '_', $processName) . '_' . $class->nombre . '_' . $class->id_ot;
        $process = $modelProcess::query()->where('id_proceso', $id_process)->first();
        // Obtener el modelo de las piezas del proceso
        $modelPieces = $this->get_ModelProcessPieces($processString, $class);
        if (!$modelProcess || !$modelPieces) {
            return 'NoPreviousPieces';
        }
        if ($process) { // Si no existe el proceso, no se puede obtener una pieza
            // 1. Verificar si ya hay piezas activas/pendientes asociadas a la meta del operador
            $pieceMeta = $modelPieces::query()
                ->where('id_meta', '=', $meta->id, 'and')
                ->where('estado', '!=', 2, 'and')
                ->get();
            if (count($pieceMeta) > 0) {
                foreach ($pieceMeta as $pMeta) {
                    if ($this->verifiedRejectedPiece($pMeta, $class, $processName)) {
                        if ((int) $pMeta->estado !== 1) {
                            $pMeta->estado = 1;
                            $pMeta->save();
                        }

                        return $pMeta;
                    }
                }
            }

            // 2. Verificar de forma atómica si hay una mitad libre (estado = 0) o huérfana (estado = 1 sin máquina activa) disponible
            $claimedUnoccupied = DB::transaction(function () use ($modelProcess, $modelPieces, $process, $class, $processName, $meta) {
                // Serializar reservas de piezas sobre este proceso específico (OT + Clase)
                $modelProcess::query()->where('id', '=', $process->id, 'and')->lockForUpdate()->first();

                $candidatePieces = $modelPieces::query()
                    ->where('id_proceso', '=', $process->id, 'and')
                    ->whereIn('estado', [0, 1], 'and', false)
                    ->orderBy('estado', 'asc')
                    ->lockForUpdate()
                    ->get();

                $activeMachineMetaIds = Maquinas::query()->pluck('id_meta')->filter()->toArray();

                foreach ($candidatePieces as $uPiece) {
                    if (!$this->verifiedRejectedPiece($uPiece, $class, $processName)) {
                        continue;
                    }

                    $metaPiece = $uPiece->id_meta ? Metas::query()->find($uPiece->id_meta) : null;
                    $isSameMachine = $metaPiece && ($metaPiece->maquina == $meta->maquina);
                    $isOrphan = !$metaPiece || !in_array($metaPiece->id, $activeMachineMetaIds);

                    if ((int) $uPiece->estado === 0 && ($isSameMachine || $isOrphan)) {
                        // Marcar la pieza como ocupada de forma exclusiva para la meta actual
                        $uPiece->estado = 1;
                        $uPiece->id_meta = $meta->id;
                        $uPiece->save();

                        return $uPiece;
                    }

                    // Recuperar mitades huérfanas en estado 1 cuya máquina ya fue liberada (fuera de ventana de gracia)
                    $isOlderThanGraceWindow = !$uPiece->created_at || $uPiece->created_at->lt(now()->subSeconds(10));
                    if ((int) $uPiece->estado === 1 && $isOrphan && $isOlderThanGraceWindow) {
                        $uPiece->estado = 1;
                        $uPiece->id_meta = $meta->id;
                        $uPiece->save();

                        return $uPiece;
                    }
                }

                // 2b. Auto-recuperación: si en un proceso por mitades (ej. Cepillado) un juego tiene 1 mitad terminada (estado=2)
                // y su pareja fue eliminada previamente, recrear la mitad faltante para no bloquear el juego ni el siguiente proceso
                if (!$this->isWholeGameProcess((string) $processName, $class)) {
                    $allInProcess = $modelPieces::query()
                        ->where('id_proceso', '=', $process->id, 'and')
                        ->lockForUpdate()
                        ->get()
                        ->groupBy('n_juego');

                    foreach ($allInProcess as $nJuego => $rowsInGame) {
                        if ($rowsInGame->count() === 1) {
                            $existingHalf = $rowsInGame->first();
                            if ((int) $existingHalf->estado === 2 && !empty($existingHalf->n_pieza)) {
                                $noAssembly = substr((string) $nJuego, 0, -1);
                                $existingLetter = strtoupper(substr((string) $existingHalf->n_pieza, -1));
                                $missingLetter = $existingLetter === 'M' ? 'H' : ($existingLetter === 'H' ? 'M' : null);

                                if ($missingLetter !== null && $noAssembly !== '') {
                                    $newPiece = new $modelPieces();
                                    $newPiece->id_pza = $noAssembly . $missingLetter . $process->id;
                                    $newPiece->id_meta = $meta->id;
                                    $newPiece->id_proceso = $process->id;
                                    $newPiece->estado = 1;
                                    $newPiece->n_pieza = $noAssembly . $missingLetter;
                                    $newPiece->n_juego = $nJuego;
                                    $newPiece->save();

                                    return $newPiece;
                                }
                            }
                        }
                    }
                }

                return null;
            });

            if ($claimedUnoccupied) {
                return $claimedUnoccupied;
            }

            // 3. Si no hay piezas asignadas ni mitades libres, asignar automáticamente el siguiente juego libre en Cepillado / Candado Op 1
            $isCandadoOpeEquipo = $processName === 'Operacion Equipo_1 operacion' && $this->isCandadoClass($class);
            if ($processString == 'Cepillado' || $isCandadoOpeEquipo) {
                if (count($availableAssemblies) > 0) {
                    return DB::transaction(function () use ($modelProcess, $modelPieces, $process, $availableAssemblies, $meta, $class, $processName) {
                        // Bloqueo pesimista sobre el proceso padre para serializar asignaciones concurrentes entre máquinas
                        $modelProcess::query()->where('id', '=', $process->id, 'and')->lockForUpdate()->first();

                        // Re-verificar si en paralelo esta misma meta ya recibió una pieza activa
                        $alreadyAssigned = $modelPieces::query()
                            ->where('id_meta', '=', $meta->id, 'and')
                            ->where('estado', '!=', 2, 'and')
                            ->first();
                        if ($alreadyAssigned && $this->verifiedRejectedPiece($alreadyAssigned, $class, $processName)) {
                            if ((int) $alreadyAssigned->estado !== 1) {
                                $alreadyAssigned->estado = 1;
                                $alreadyAssigned->save();
                            }

                            return $alreadyAssigned;
                        }

                        // Buscar el primer juego completamente libre (sin M ni H creadas por otro operador)
                        foreach ($availableAssemblies as $assembly) {
                            $noAssembly = substr((string) $assembly, 0, -1); // Extraer el numero de juego
                            $halfNames = [$noAssembly . 'M', $noAssembly . 'H'];

                            $existingInGame = $modelPieces::query()
                                ->where('id_proceso', '=', $process->id, 'and')
                                ->whereIn('n_pieza', $halfNames, 'and', false)
                                ->lockForUpdate()
                                ->get();

                            if ($existingInGame->isNotEmpty()) {
                                // Si alguna mitad pertenece a otra meta o ya está terminada, saltar al siguiente juego libre
                                $ownedByOtherOrDone = $existingInGame->contains(function ($row) use ($meta) {
                                    return (int) $row->estado === 2 || ((int) $row->estado === 1 && (int) $row->id_meta !== (int) $meta->id);
                                });
                                if ($ownedByOtherOrDone) {
                                    continue;
                                }

                                // Si existe una mitad de esta misma meta o en estado 0, reclamarla de forma segura
                                $reusable = $existingInGame->first(function ($row) use ($meta) {
                                    return (int) $row->estado === 0 || (int) $row->id_meta === (int) $meta->id;
                                });
                                if ($reusable) {
                                    $reusable->id_meta = $meta->id;
                                    $reusable->estado = 1;
                                    $reusable->save();

                                    return $reusable;
                                }

                                continue;
                            }

                            // Crear ambas mitades (M y H) atómicamente dentro de la misma transacción
                            $pieceToBeUsed = null;
                            try {
                                for ($i = 1; $i <= 2; $i++) {
                                    $pieceLetter = $i > 1 ? 'H' : 'M';
                                    $newPiece = new $modelPieces();
                                    $newPiece->id_pza = $noAssembly . $pieceLetter . $process->id;
                                    $newPiece->id_meta = $meta->id;
                                    $newPiece->id_proceso = $process->id;
                                    $newPiece->estado = 1;
                                    $newPiece->n_pieza = $noAssembly . $pieceLetter;
                                    $newPiece->n_juego = $assembly;
                                    $newPiece->save();

                                    if ($i === 1) {
                                        $pieceToBeUsed = $newPiece;
                                    }
                                }

                                return $pieceToBeUsed;
                            } catch (QueryException $ex) {
                                if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1062) {
                                    // Colisión de última milésima: limpiar cualquier mitad parcial de esta meta y probar el siguiente juego
                                    $modelPieces::query()
                                        ->where('id_proceso', '=', $process->id, 'and')
                                        ->where('id_meta', '=', $meta->id, 'and')
                                        ->where('n_juego', '=', $assembly, 'and')
                                        ->where('estado', '=', 1, 'and')
                                        ->delete();
                                    Log::warning('Colisión 1062 evitada en asignación automática de juego', [
                                        'process' => $processName,
                                        'id_proceso' => $process->id,
                                        'assembly' => $assembly,
                                        'meta_id' => $meta->id,
                                        'user_matricula' => auth()->user()?->matricula,
                                    ]);

                                    continue;
                                }
                                throw $ex;
                            }
                        }

                        return null;
                    });
                } else {
                    return null;
                }
            } else {
                //Verificar que haya piezas registradas en el proceso anterior
                $previousProcess = $this->resolvePreviousProcessName($class, $processName);

                // Modificación para el Gateway de Copiado (Requiere Barreno Profundidad y Cavidades si ambos están activos)
                if ($processString == 'Copiado' && $this->isCopiadoDualGatewayActive($class)) {
                    $requiredProcesses = ['Barreno Profundidad', 'Cavidades'];
                    foreach ($requiredProcesses as $reqProc) {
                        $modelReqProcess = $this->get_ModelProcess($reqProc, $class);
                        $modelReqPieces = $this->get_ModelProcessPieces($reqProc, $class);
                        if (!$modelReqProcess || !$modelReqPieces) {
                            return 'NoPreviousPieces';
                        }
                        $reqProcessId = str_replace(' ', '_', $reqProc) . '_' . $class->nombre . '_' . $class->id_ot;
                        $reqProcessDB = $modelReqProcess::query()->where('id_proceso', $reqProcessId)->first();

                        if ($reqProcessDB) {
                            $finishedPieces = $modelReqPieces::query()->where('id_proceso', $reqProcessDB->id)->where('estado', 2)->exists();
                            if (!$finishedPieces) {
                                return 'NoPreviousPieces';
                            }
                        } else {
                            return 'NoPreviousPieces';
                        }
                    }

                    return null; // Si ambos tienen piezas, permitimos continuar (el usuario seleccionará pieza manualmente)
                }

                if ($previousProcess) {
                    $specialProcess = ['Soldadura', 'Soldadura PTA', 'Desbaste Exterior', 'Revision Laterales'];
                    if (in_array($previousProcess, $specialProcess)) {
                        $specialProcesses = $previousProcess == 'Soldadura' || $previousProcess == 'Soldadura PTA' ? ['Soldadura', 'Soldadura PTA'] : ['Desbaste Exterior', 'Revision Laterales'];
                        $hasPieces = false;
                        foreach ($specialProcesses as $specProcess) {
                            $modelPreviousProcess = $this->get_ModelProcess($specProcess, $class);
                            $modelPreviousProcessPieces = $this->get_ModelProcessPieces($specProcess, $class);
                            if (!$modelPreviousProcess || !$modelPreviousProcessPieces) {
                                continue;
                            }
                            $previousProcessId = str_replace(' ', '_', $specProcess) . '_' . $class->nombre . '_' . $class->id_ot;
                            $previousProcessDB = $modelPreviousProcess::query()->where('id_proceso', $previousProcessId)->first();
                            if ($previousProcessDB) {
                                $previousPieces = $modelPreviousProcessPieces::query()->where('id_proceso', $previousProcessDB->id)->where('estado', 2)->get();
                                if ($previousPieces->isNotEmpty()) {
                                    $hasPieces = true;
                                    break;
                                }
                            }
                        }
                        if (!$hasPieces) {
                            return 'NoPreviousPieces';
                        }
                    } else {
                        $preProcessString = str_contains($previousProcess, 'Operacion Equipo') ? $this->getSub_Process($previousProcess, 0) : $previousProcess;
                        $modelPreviousProcess = $this->get_ModelProcess($preProcessString, $class);
                        $modelPreviousProcessPieces = $this->get_ModelProcessPieces($preProcessString, $class);
                        if (!$modelPreviousProcess || !$modelPreviousProcessPieces) {
                            return 'NoPreviousPieces';
                        }
                        $previousProcessId = str_replace(' ', '_', $previousProcess) . '_' . $class->nombre . '_' . $class->id_ot;
                        $previousProcessDB = $modelPreviousProcess::query()->where('id_proceso', $previousProcessId)->first();
                        if ($previousProcessDB) {
                            $previousPieces = $modelPreviousProcessPieces::query()->where('id_proceso', $previousProcessDB->id)->where('estado', 2)->get();
                            if (!$previousPieces->isNotEmpty()) {
                                return 'NoPreviousPieces';
                            }
                        } else {
                            return 'NoPreviousPieces';
                        }
                    }
                }

                return null;
            }
        } else {
            return 'NoPreviousPieces';
        }
    }

    /**
     * @param  mixed  $piece
     * @param  mixed  $class
     * @param  mixed  $processName
     */
    public function verifiedRejectedPiece($piece, $class, $processName)
    {
        //Verificar que la pieza aun no este rechazada
        $n_juego = $piece->n_pieza ? $piece->n_pieza : $piece->n_juego;
        $n_juego = substr($n_juego, 0, -1);

        $n_juego_regex = '^' . preg_replace('/([\\\\.^$*+?()[\]{}|])/', '\\\\$1', (string) $n_juego) . '[A-Z]$';

        $unoccupiedPieceV = Pieza::query()->where('id_clase', $class->id)
            ->where('proceso', $processName)
            ->whereRaw('n_pieza REGEXP ?', [$n_juego_regex])
            ->first();

        if ($unoccupiedPieceV) {
            if ($unoccupiedPieceV->liberacion == 0) {
                return true;
            }
        } else {
            return true;
        }

        return false;
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $process
     * @param  mixed  $subprocess
     * @return mixed
     */
    public function saveCNominals($class, $process, $subprocess): mixed
    {
        if ($process == 'Copiado') {
            $data = [];
            $data['Cilindrado'] = $this->processesController->searchCNominals($class, $process, 'Cilindrado');
            $data['Cavidades'] = $this->processesController->searchCNominals($class, $process, 'Cavidades');

            return $data;
        } else {
            return $this->processesController->searchCNominals($class, $process, $subprocess);
        }
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $param
     */
    public function getSub_Process($process, $param)
    {
        $subprocess = explode('_', $process);

        return isset($subprocess[$param]) ? $subprocess[$param] : null;
    }

    /**
     * @param  mixed  $passwordEntered
     */
    public function validatePasswordAdmin($passwordEntered)
    {
        if ($passwordEntered) {
            // ── OPTIMIZACIÓN: admins (1, 2), master (1, 3), calidad (4, 8), almacén (5, 7), supervisor (3, 6) y sistemas (10) ──
            $users = User::query()
                ->where('estatus', '=', 1, 'and')
                ->whereIn('perfil', [1, 2, 3, 4, 5, 6, 7, 8, 10, '1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], 'and', false)
                ->get(['id', 'contrasena']);
            foreach ($users as $user) {
                if (Hash::check($passwordEntered, $user->contrasena)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function verifiedPasswordAdmin(Request $request)
    {
        $password = $request->input('passwordAdmin');
        if ($this->validatePasswordAdmin($password)) {
            $meta = Metas::query()->find($request->input('meta'));
            $process = $meta->proceso;

            // REGLA DE ORO: REGISTRAR AUTORIZACIÓN (OPCIÓN 2)
            if ($request->has('h_inicio_solicitud')) {
                SystemLog::create([
                    'user_matricula' => auth()->user()->matricula,
                    'action' => 'Autorización de Edición',
                    'details' => 'El supervisor/administrador autorizó el acceso a edición tras validar su identidad.',
                    'ot' => $meta->id_ot,
                    'clase' => $meta->id_clase,
                    'proceso' => $process,
                    'maquina' => $meta->maquina,
                    'h_inicio' => $request->input('h_inicio_solicitud'),
                    'h_termino' => now()->format('H:i:s'),
                ]);
            }

            if (!$request->input('editPieces')) {
                if ($meta) {
                    return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $process, 'edit' => 1])->with('success', 'Contraseña correcta. Ahora puedes editar tu meta');
                }
            }

            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $process, 'edit' => 2])->with('success', 'Contraseña correcta. Ahora puedes editar las piezas que has registrado');
        }

        return redirect()->back()->with('error', 'Contraseña incorrecta, intenta de nuevo');
    }

    /**
     * @param  mixed  $meta
     * @return int|float
     */
    public function verifyNumbersOfPieces($meta): int|float
    {
        $class = Clase::query()->find($meta->id_clase);
        $processString = str_contains($meta->proceso, 'Operacion Equipo') ? $this->getSub_Process($meta->proceso, 0) : $meta->proceso;
        $model = $this->get_ModelProcessPieces($processString, $class);

        if ($processString === 'Soldadura PTA') {
            $class = Clase::query()->find($meta->id_clase);
            $displayClass = $class ? ($class->getBaseType() ?: $class->nombre) : '';
            $esJuegoCompleto = in_array(strtoupper($displayClass), ['OBTURADOR', 'FONDO'], true);
            // Dividimos entre 2 porque las metas y procesos paralelos originales evalúan PTA por Juego, no por mitad.
            // 2 mitades (M y H) = 1 juego. Para Juego Completo el divisor es 1.
            $divisor = $esJuegoCompleto ? 1 : 2;

            return $model::query()->where('id_meta', $meta->id)->distinct('n_pieza')->count('n_pieza') / $divisor;
        }

        $piecesCount = $model::query()->where('id_meta', $meta->id)->count();

        return $piecesCount;
    }

    /**
     * Valida en servidor que las medidas numéricas obligatorias vengan completas (no nulas ni vacías).
     * Retorna mensaje de error si falta alguna medida o null si todo es válido.
     */
    protected function validateRequiredMeasurements(Request $request, string $processName, ?int $index = null): ?string
    {
        $requiredMap = [
            'Acabado Molde' => AcabadoMoldeController::REQUIRED_NUMERIC_FIELDS,
            'Barreno Profundidad' => BarrenoProfundidadController::REQUIRED_NUMERIC_FIELDS,
        ];

        if (!isset($requiredMap[$processName])) {
            return null;
        }

        $missing = [];
        foreach ($requiredMap[$processName] as $field) {
            if ($index !== null) {
                $arr = $request->input($field);
                $val = is_array($arr) ? ($arr[$index] ?? null) : null;
            } else {
                $val = $request->input($field);
            }

            if ($val === null || trim((string) $val) === '' || !is_numeric($val)) {
                $missing[] = $field;
            }
        }

        if (!empty($missing)) {
            return 'No se puede guardar la pieza sin capturar todas las medidas obligatorias (faltan: ' . implode(', ', $missing) . ').';
        }

        return null;
    }

    public function storePiece(Request $request)
    {
        $this->mergeJsonIntoRequest($request);
        $meta = Metas::query()->find($request->input('meta'));
        if (!$meta) {
            return redirect()->route('processProduction')->with('error', 'La meta no fue encontrada. Por favor, inicia un nuevo reporte.');
        }

        $user = auth()->user();
        if ($user && in_array((string) $user->perfil, ['2', '9'], true) && (string) $meta->id_usuario !== (string) $user->matricula) {
            return redirect()->route('processProduction')->with('error', 'No tienes permiso para registrar piezas en la meta de otro operador.');
        }

        $machine = Maquinas::query()->where('id_meta', '=', $meta->id, 'and')->first();
        if (!$machine) {
            return redirect()->route('processProduction')->with('error', 'La máquina ha sido liberada. Por favor, crea una nueva meta para continuar registrando piezas.');
        }

        $validationError = $this->validateRequiredMeasurements($request, (string) $meta->proceso);
        if ($validationError !== null) {
            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                ->with('error', $validationError);
        }

        $class = Clase::query()->find($meta->id_clase);
        if (!$class) {
            return redirect()->route('processProduction')->with('error', 'La clase asociada a la meta no existe.');
        }

        $processString = str_contains((string) $meta->proceso, 'Operacion Equipo')
            ? $this->getSub_Process($meta->proceso, 0)
            : (string) $meta->proceso;
        $modelProcessPiece = $this->get_ModelProcessPieces($processString, $class);

        DB::beginTransaction();
        try {
            // Re-verificar con bloqueo que la pieza a guardar pertenece a esta meta y no fue ya capturada por otro operador / doble envío
            if ($modelProcessPiece && class_exists($modelProcessPiece)) {
                if ((string) $request->input('process') === 'Soldadura PTA') {
                    $pieceIds = array_values(array_filter((array) $request->input('piece_id', [])));
                    if (!empty($pieceIds)) {
                        $lockedRows = $modelProcessPiece::query()
                            ->whereIn('id', $pieceIds, 'and', false)
                            ->lockForUpdate()
                            ->get();

                        foreach ($lockedRows as $lockedRow) {
                            if ((int) $lockedRow->id_meta !== (int) $meta->id) {
                                DB::rollBack();
                                $pieceLabel = $lockedRow->n_pieza ?: $lockedRow->n_juego;
                                Log::warning('Bloqueo de sobrescritura PTA entre metas distintas', [
                                    'piece_id' => $lockedRow->id,
                                    'piece_label' => $pieceLabel,
                                    'piece_meta_id' => $lockedRow->id_meta,
                                    'request_meta_id' => $meta->id,
                                    'user_matricula' => $user?->matricula,
                                ]);

                                return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                                    ->with('error', "La pieza {$pieceLabel} pertenece a otro reporte/operador y no puede sobrescribirse.");
                            }
                        }
                    }
                } else {
                    $pieceId = $request->input('piece');
                    if ($pieceId) {
                        $lockedPiece = $modelProcessPiece::query()
                            ->where('id', '=', $pieceId, 'and')
                            ->lockForUpdate()
                            ->first();

                        if (!$lockedPiece) {
                            DB::rollBack();

                            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                                ->with('error', 'La pieza ya no está disponible o fue liberada. Se actualizó tu vista.');
                        }

                        $pieceLabel = $lockedPiece->n_pieza ?: $lockedPiece->n_juego;

                        if ((int) $lockedPiece->id_meta !== (int) $meta->id) {
                            DB::rollBack();
                            Log::warning('Bloqueo de sobrescritura de pieza entre metas distintas', [
                                'process' => $meta->proceso,
                                'piece_id' => $lockedPiece->id,
                                'piece_label' => $pieceLabel,
                                'piece_meta_id' => $lockedPiece->id_meta,
                                'request_meta_id' => $meta->id,
                                'user_matricula' => $user?->matricula,
                            ]);

                            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                                ->with('error', "La pieza {$pieceLabel} está asignada a otro reporte/operador y no puede sobrescribirse.");
                        }

                        if ((int) $lockedPiece->estado === 2) {
                            DB::rollBack();
                            Log::info('Evitado registro duplicado de pieza ya guardada (estado=2)', [
                                'process' => $meta->proceso,
                                'piece_id' => $lockedPiece->id,
                                'piece_label' => $pieceLabel,
                                'meta_id' => $meta->id,
                                'user_matricula' => $user?->matricula,
                            ]);

                            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                                ->with('warning', "La pieza {$pieceLabel} ya había sido registrada. Se cargó la siguiente pieza disponible.");
                        }
                    }
                }
            }

            $saved = $this->savePiece($class, $meta->proceso, $request, $meta);
            if ($saved === false) {
                DB::rollBack();

                return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                    ->with('error', 'No se pudo guardar la pieza: faltan medidas obligatorias o no se localizó el registro.');
            }

            if ($user instanceof User && in_array((string) $user->perfil, ['2', '9'], true)) {
                // REINICIAR CRONÓMETRO: Se registra actividad de producción (con 00 segs)
                $user->update(['prod_start_at' => now()->setSeconds(0), 'prod_locked_type' => null]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al guardar pieza en producción', [
                'meta_id' => $meta->id,
                'proceso' => $meta->proceso,
                'piece_id' => $request->input('piece'),
                'user_matricula' => $user?->matricula,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])
                ->with('error', 'Ocurrió un error al registrar la pieza. Por favor, verifica tu vista e intenta de nuevo.');
        }

        //Retornar pieza siguiente
        return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])->with('success', 'Pieza registrada correctamente.');
    }

    /**
     * Inserta o actualiza el registro en la tabla general `piezas` evitando duplicados por concurrencia.
     */
    protected function upsertGeneralPiece(Clase $class, Metas $meta, string $proceso, string $nPiece, string $error, ?string $observacionOperador = null): void
    {
        $applyFields = function (Pieza $record) use ($error, $observacionOperador): void {
            $record->error = $error;
            if ($observacionOperador !== null) {
                $record->observacion_operador = $observacionOperador;
            }
            $record->save();
        };

        $pieceInPiezas = Pieza::query()
            ->where('id_clase', '=', $class->id, 'and')
            ->where('proceso', '=', $proceso, 'and')
            ->where('n_pieza', '=', $nPiece, 'and')
            ->lockForUpdate()
            ->first();

        if (!$pieceInPiezas) {
            $pieceInPiezas = new Pieza();
            $pieceInPiezas->id_ot = $class->id_ot;
            $pieceInPiezas->id_clase = $class->id;
            $pieceInPiezas->n_pieza = $nPiece;
            $pieceInPiezas->id_operador = $meta->id_usuario;
            $pieceInPiezas->maquina = $meta->maquina;
            $pieceInPiezas->proceso = $proceso;
        }

        try {
            $applyFields($pieceInPiezas);
        } catch (QueryException $ex) {
            if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1062) {
                $existing = Pieza::query()
                    ->where('id_clase', '=', $class->id, 'and')
                    ->where('proceso', '=', $proceso, 'and')
                    ->where('n_pieza', '=', $nPiece, 'and')
                    ->first();
                if ($existing) {
                    $applyFields($existing);

                    return;
                }
            }
            throw $ex;
        }
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processName
     * @param  mixed  $request
     * @param  mixed  $meta
     * @param  int  $index
     * @param  mixed  $arrayPieces
     */
    public function savePiece($class, $processName, $request, $meta, $index = null, $arrayPieces = null)
    {
        $processString = str_contains($processName, 'Operacion Equipo') ? $this->getSub_Process($processName, 0) : $processName;
        // Obtener los datos de CNominal y Tolerancia del proceso
        if ($processString != 'Soldadura' && $processString != 'Asentado' && $processString != 'Rectificado' && $processString != 'Soldadura PTA' && !CatalogoProceso::isCustomProcess($processString)) {
            $id_process = str_replace(' ', '_', $processName) . '_' . $class->nombre . '_' . $class->id_ot;
            [$cNominalModel, $toleranceModel] = $this->getModelProcessCNominal_Tolerance($processString, $class);
            $cNominal = $cNominalModel::query()->where('id_proceso', $id_process)->first();
            $tolerance = $toleranceModel::query()->where('id_proceso', $id_process)->first();

            //Guardar los datos de la pieza en su respectiva tabla del proceso
            $controllerProcess = $this->get_ControllerProcess($processString, $class);
            if ($processName == 'Copiado') {
                $stored = $controllerProcess->storePiece($request, $cNominal, $tolerance, $index !== null ? $index : null, $arrayPieces);
            } else {
                $stored = $controllerProcess->storePiece($request, $cNominal, $tolerance, $index !== null ? $index : null);
            }
            if ($stored === false) {
                return false;
            }
        } else {
            //Guardar los datos de la pieza en su respectiva tabla del proceso
            $controllerProcess = $this->get_ControllerProcess($processString, $class);
            $controllerProcess->storePiece($request, $index !== null ? $index : null);
        }

        //Guardar la pieza en la tabla Piezas
        $modelProcessPiece = $this->get_ModelProcessPieces($processString, $class);

        // ── Hotfix para Soldadura PTA (arrays de pieza iterativos) ──
        if ($request->input('process') == 'Soldadura PTA') {
            $pieceIds = $request->input('piece_id') ?? [];
            if (empty($pieceIds)) {
                return;
            }

            $piecesToProcess = [];
            $piecesToProcess = [];
            foreach ($pieceIds as $key => $pid) {
                if (!$pid) {
                    continue;
                }
                $pieceRow = $modelProcessPiece::query()->find($pid);
                if (!$pieceRow) {
                    continue;
                }

                $n_piece = $pieceRow->n_pieza ? $pieceRow->n_pieza : $pieceRow->n_juego;
                if (!isset($piecesToProcess[$n_piece])) {
                    $piecesToProcess[$n_piece] = [
                        'hasFundicion' => false,
                        'hasMal' => false,
                        'obs' => [],
                        'p2_obs' => [],
                    ];
                }

                $defecto = $request->input('defecto_pta')[$key] ?? 'Ninguno';
                $resultado = $request->input('resultado')[$key] ?? 'En correcto estado';

                if ($defecto === 'Fundición' || $defecto === 'Fundicion') {
                    $piecesToProcess[$n_piece]['hasFundicion'] = true;
                }
                if (in_array($resultado, ['En mal estado', 'Mal'], true)) {
                    $piecesToProcess[$n_piece]['hasMal'] = true;
                }

                $p2Activa = $request->input("p2_activa.{$n_piece}") === '1';
                if ($p2Activa) {
                    $p2Res = $request->input("p2_resultado.{$n_piece}");
                    if (in_array($p2Res, ['En mal estado', 'Mal'], true)) {
                        $piecesToProcess[$n_piece]['hasMal'] = true;
                    }
                    $p2Obs = $request->input("p2_observaciones.{$n_piece}");
                    if (!empty($p2Obs) && $p2Obs !== '—') {
                        $piecesToProcess[$n_piece]['p2_obs'][] = $p2Obs;
                    }
                }

                // Colectar observaciones de esta sub-fila
                if (!empty($pieceRow->observaciones) && $pieceRow->observaciones !== '—') {
                    $piecesToProcess[$n_piece]['obs'][] = $pieceRow->observaciones;
                }
                if (!empty($pieceRow->p2_observaciones) && $pieceRow->p2_observaciones !== '—') {
                    $piecesToProcess[$n_piece]['p2_obs'][] = $pieceRow->p2_observaciones;
                }
            }

            foreach ($piecesToProcess as $n_piece => $data) {
                $error = $data['hasFundicion'] ? 'Fundicion' : ($data['hasMal'] ? 'Maquinado' : 'Ninguno');

                // Combinar observaciones de sub-filas y pasadas
                $allObs = array_unique(array_merge($data['obs'], $data['p2_obs']));
                $obsCombinada = empty($allObs) ? '—' : implode(' | ', $allObs);

                $this->upsertGeneralPiece($class, $meta, 'Soldadura PTA', (string) $n_piece, $error, $obsCombinada);
            }

            return; // Termina la función ya que PTA fue procesado completamente
        } else {
            $pieceId = $index !== null ? $request->input('piece')[$index] : $request->input('piece');
            $piece = $modelProcessPiece::query()->find($pieceId);
        }

        if (!$piece) {
            return;
        }

        $n_piece = $piece->n_pieza ? $piece->n_pieza : $piece->n_juego;
        if ($request->input('process') == 'Copiado') {
            $hasMaquinado = $piece->error_cilindrado === 'Maquinado' || $piece->error_cavidades === 'Maquinado';
            $hasFundicion = $piece->error_cilindrado === 'Fundicion' || $piece->error_cavidades === 'Fundicion';

            if ($hasFundicion) {
                $error = 'Fundicion';
            } elseif ($hasMaquinado) {
                $error = 'Maquinado';
            } else {
                $error = 'Ninguno';
            }
        } else {
            $error = $piece->error;
        }
        $observacionOperador = isset($piece->observaciones) ? (string) $piece->observaciones : null;
        $this->upsertGeneralPiece($class, $meta, (string) $request->input('process'), (string) $n_piece, (string) ($error ?? 'Ninguno'), $observacionOperador);
    }

    public function selectAssembly(Request $request)
    {
        $this->mergeJsonIntoRequest($request);
        // Obtener las variables principales
        $meta = Metas::query()->find($request->input('meta'));
        $machine = Maquinas::query()->where('id_meta', $meta->id)->first();
        if (!$machine) {
            return redirect()->route('processProduction')->with('error', 'La máquina ha sido liberada. Por favor, crea una nueva meta para continuar registrando piezas.');
        }

        $user = auth()->user();
        if ($user && in_array((string) $user->perfil, ['2', '9'], true)) {
            // REINICIAR CRONÓMETRO: Selección de juego cuenta como inicio de actividad (con 00 segs)
            $user->update(['prod_start_at' => now()->setSeconds(0), 'prod_locked_type' => null]);
        }

        $class = Clase::query()->find($meta->id_clase);

        // Obtener los modelos de la tabla de las piezas del proceso
        $fullProcessName = (string) $request->input('process');
        $processString = str_contains($fullProcessName, 'Operacion Equipo') ? $this->getSub_Process($fullProcessName, 0) : $fullProcessName;
        $processIdString = str_replace(' ', '_', $fullProcessName) . '_' . $class->nombre . '_' . $class->id_ot;
        $modelProcess = $this->get_ModelProcess($processString, $class);
        $modelPieces = $this->get_ModelProcessPieces($processString, $class);
        if (!$modelProcess || !$modelPieces) {
            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $fullProcessName, 'edit' => 0])->with('error', 'Este proceso aún no tiene soporte para captura de piezas.');
        }
        $process = $modelProcess::query()->where('id_proceso', $processIdString)->first();
        if (!$process) {
            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $fullProcessName, 'edit' => 0])->with('error', 'No se encontró el registro del proceso actual.');
        }

        $param = null;
        $message = null;

        // Crear las piezas la tabla de piezas del proceso
        if ($request->input('selectedAssembly')) {
            $noAssembly = substr($request->input('selectedAssembly'), 0, -1); // Extraer el numero de juego
            if ($processString == 'Soldadura' || $processString == 'Soldadura PTA') {
                $reverseBlockMsg = $this->isAssemblyOccupiedInReverseWelding($processString, $class, $meta, $request->input('selectedAssembly'), $noAssembly);
                if ($reverseBlockMsg !== null) {
                    return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])->with('error', $reverseBlockMsg);
                }
            }

            $processAssembly = ['Barreno Maniobra', 'Soldadura', 'Rectificado', 'Asentado', 'Barreno Profundidad', 'Palomas', 'Rebajes', 'Grabado', 'Embudo CM'];
            // Operacion Equipo is set-based ONLY when class is NOT Candado Obturador
            if (!($processString === 'Operacion Equipo' && $this->isCandadoClass($class))) {
                $processAssembly[] = 'Operacion Equipo';
            }
            if (CatalogoProceso::isCustomProcess($processString)) {
                $processAssembly[] = $processString;
            }
            if (in_array($processString, $processAssembly)) {
                [$param, $message] = DB::transaction(function () use ($modelProcess, $modelPieces, $process, $request, $meta, $class, $fullProcessName, $noAssembly) {
                    $modelProcess::query()->where('id', '=', $process->id, 'and')->lockForUpdate()->first();

                    // Verificar que no exista la pieza que se quiere crear
                    $existingPiece = $modelPieces::query()
                        ->where('id_proceso', '=', $process->id, 'and')
                        ->where('n_juego', '=', $request->input('selectedAssembly'), 'and')
                        ->lockForUpdate()
                        ->first();

                    $canClaimExisting = $existingPiece && (
                        (int) $existingPiece->estado === 0
                        || ((int) $existingPiece->id_meta === (int) $meta->id && (int) $existingPiece->estado !== 2)
                    );

                    if (!$existingPiece || $canClaimExisting) {
                        // Obtener el proceso anterior
                        $previousProcess = $this->resolvePreviousProcessName($class, $fullProcessName);
                        if ($previousProcess == 'Desbaste Exterior' || $previousProcess == 'Revision Laterales') {
                            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_LateralesOrDesbaste($fullProcessName, $previousProcess, $class);
                        } elseif ($previousProcess == 'Soldadura PTA' || $previousProcess == 'Soldadura') {
                            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_Soldaduras($fullProcessName, $class);
                        } elseif ($fullProcessName == 'Copiado' && $this->isCopiadoDualGatewayActive($class)) {
                            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_BarrenoCavidades($fullProcessName, $class);
                        } else {
                            [$availableAssemblies, $remainingPieces, $totalGood] = $this->get_RemainingPieces($fullProcessName, $previousProcess, $class);
                        }

                        if (!in_array($request->input('selectedAssembly'), $availableAssemblies) && !($existingPiece && (int) $existingPiece->id_meta === (int) $meta->id)) {
                            return ['error', 'El juego ' . $noAssembly . ' no está disponible. Por favor, elija otro juego de la lista.'];
                        }

                        // Creación o reactivación de piezas
                        if ($existingPiece) {
                            $existingPiece->id_meta = $meta->id;
                            $existingPiece->estado = 1;
                            $existingPiece->save();
                        } else {
                            $newPiece = new $modelPieces();
                            $newPiece->id_pza = $request->input('selectedAssembly') . $process->id;
                            $newPiece->id_meta = $meta->id;
                            $newPiece->id_proceso = $process->id;
                            $newPiece->estado = 1;
                            $newPiece->n_juego = $request->input('selectedAssembly');
                            try {
                                $newPiece->save();
                            } catch (QueryException $ex) {
                                if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1062) {
                                    return ['error', 'Este juego ya fue asignado.'];
                                }
                                throw $ex;
                            }
                        }

                        return ['success', 'Juego ' . $noAssembly . ' seleccionado correctamente'];
                    }

                    return ['error', 'El juego ' . $noAssembly . ' ya está en uso. Por favor, elija otro juego.'];
                });
            } else {
                $esJuegoCompleto = false;
                if ($processString === 'Soldadura PTA') {
                    $esJuegoCompleto = in_array(strtoupper($class->getBaseType() ?: $class->nombre), ['OBTURADOR', 'FONDO']);
                }
                $maxMitades = $esJuegoCompleto ? 1 : 2;

                [$param, $message] = DB::transaction(function () use ($modelProcess, $modelPieces, $process, $processString, $class, $meta, $request, $noAssembly, $esJuegoCompleto, $maxMitades) {
                    $modelProcess::query()->where('id', '=', $process->id, 'and')->lockForUpdate()->first();

                    // Pre-verificar todas las mitades del juego antes de crear o reactivar ninguna
                    $expectedLetters = $esJuegoCompleto ? ['J'] : ['M', 'H'];
                    $existingMap = [];
                    foreach ($expectedLetters as $letter) {
                        $row = $modelPieces::query()
                            ->where('id_proceso', '=', $process->id, 'and')
                            ->where('n_pieza', '=', $noAssembly . $letter, 'and')
                            ->lockForUpdate()
                            ->first();
                        if ($row) {
                            $isBlocked = (int) $row->estado === 2
                                || ((int) $row->estado === 1 && (int) $row->id_meta !== (int) $meta->id);
                            if ($isBlocked) {
                                return ['error', 'El juego ' . $noAssembly . ' ya está en uso. Por favor, elija otro juego.'];
                            }
                            $existingMap[$letter] = $row;
                        }
                    }

                    // Verificar proceso intermedio una sola vez si falta crear alguna mitad en Laterales / Desbaste
                    if (count($existingMap) < $maxMitades && ($processString == 'Revision Laterales' || $processString == 'Desbaste Exterior')) {
                        $intermediateProcess = $processString == 'Revision Laterales' ? 'Desbaste Exterior' : 'Revision Laterales';
                        $intermediateProcessId = str_replace(' ', '_', $intermediateProcess) . '_' . $class->nombre . '_' . $class->id_ot;
                        $intermediateProcessDB = $this->get_ModelProcess($intermediateProcess, $class)::query()->where('id_proceso', $intermediateProcessId)->first();
                        if ($intermediateProcessDB) {
                            $assembly = $this->get_ModelProcessPieces($intermediateProcess, $class)::query()->where('n_juego', $request->input('selectedAssembly'))->where('id_proceso', $intermediateProcessDB->id)->get();
                            if ($assembly->isNotEmpty()) {
                                $status = 0;
                                $correct = 0;
                                $error = false;
                                foreach ($assembly as $piece) {
                                    if ($piece->estado == 2) {
                                        $releasedPiece = $this->verifyPiece(Pieza::query()->where('n_pieza', $piece->n_pieza)->where('proceso', $intermediateProcess)->where('id_clase', $class->id)->first());
                                        if ($releasedPiece) {
                                            $status += 1;
                                            $correct += 1;
                                        } else {
                                            $error = true;
                                        }
                                    } elseif ($piece->estado == 0) {
                                        $status += 1;
                                    }
                                }
                                if (!($status > 1 && ($correct == 0 || $correct > 1))) {
                                    if ($error) {
                                        return ['error', 'El juego ' . $noAssembly . ' esta incorrecto en el proceso ' . $intermediateProcess . '. Por favor, elija otro juego.'];
                                    }

                                    return ['error', 'El juego ' . $noAssembly . ' ya está en uso en el proceso ' . $intermediateProcess . '. Por favor, elija otro juego.'];
                                }
                            }
                        }
                    }

                    foreach ($expectedLetters as $pieceLetter) {
                        $existingPiece = $existingMap[$pieceLetter] ?? null;

                        if (!$existingPiece) {
                            if ($processString === 'Soldadura PTA') {
                                $newPiece = new $modelPieces();
                                $newPiece->id_pza = $noAssembly . $pieceLetter . '_0_' . $process->id;
                                $newPiece->id_meta = $meta->id;
                                $newPiece->id_proceso = $process->id;
                                $newPiece->estado = 1;
                                $newPiece->n_pieza = $noAssembly . $pieceLetter;
                                $newPiece->n_juego = $request->input('selectedAssembly');
                                $newPiece->tipo_medida = 'D_Conexion_pico';
                                $newPiece->programa_pta = $process->programa_pta ?? null;
                            } else {
                                $newPiece = new $modelPieces();
                                $newPiece->id_pza = $noAssembly . $pieceLetter . $process->id;
                                $newPiece->id_meta = $meta->id;
                                $newPiece->id_proceso = $process->id;
                                $newPiece->estado = 1;
                                $newPiece->n_pieza = $noAssembly . $pieceLetter;
                                $newPiece->n_juego = $request->input('selectedAssembly');
                            }

                            try {
                                $newPiece->save();
                            } catch (QueryException $ex) {
                                if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1062) {
                                    return ['error', 'Este juego ya fue asignado.'];
                                }
                                throw $ex;
                            }
                        } else {
                            $existingPiece->id_meta = $meta->id;
                            $existingPiece->estado = 1;
                            if ($processString === 'Soldadura PTA' && empty($existingPiece->programa_pta) && !empty($process->programa_pta)) {
                                $existingPiece->programa_pta = $process->programa_pta;
                            }
                            $existingPiece->save();
                        }
                    }

                    return ['success', 'Juego ' . $noAssembly . ' seleccionado correctamente'];
                });
            }
        } else {
            $param = 'error';
            $message = 'No fue posible seleccionar el juego. Intenta de nuevo.';
        }

        return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])->with($param, $message);
    }

    public function editPieces(Request $request)
    {
        $this->mergeJsonIntoRequest($request);
        $meta = Metas::query()->find($request->input('meta'));
        $machine = Maquinas::query()->where('id_meta', $meta->id)->first();
        if (!$machine) {
            return redirect()->route('processProduction')->with('error', 'La máquina ha sido liberada. Por favor, crea una nueva meta para continuar registrando piezas.');
        }

        $user = auth()->user();
        if ($user && in_array((string) $user->perfil, ['2', '9'], true)) {
            // REINICIAR CRONÓMETRO: La edición manual también cuenta como actividad activa (con 00 segs)
            $user->update(['prod_start_at' => now()->setSeconds(0), 'prod_locked_type' => null]);
        }

        $class = Clase::query()->find($meta->id_clase);

        if ($meta->proceso === 'Soldadura PTA') {
            $ptaController = new SoldaduraPTAController();
            $ptaController->storePiece($request);

            // Sincronizar los errores de PTA en la tabla general de Piezas
            $this->savePiece($class, $meta->proceso, $request, $meta);
        } else {
            $arrayPieces = $request->input('piece') ? array_unique($request->input('piece')) : [];
            foreach ($arrayPieces as $index => $piece) {
                $validationError = $this->validateRequiredMeasurements($request, (string) $meta->proceso, (int) $index);
                if ($validationError !== null) {
                    return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 2])
                        ->with('error', $validationError);
                }
            }
            foreach ($arrayPieces as $index => $piece) {
                if ($meta->proceso == 'Copiado') {
                    $this->savePiece($class, $meta->proceso, $request, $meta, $index, $arrayPieces);
                } else {
                    $this->savePiece($class, $meta->proceso, $request, $meta, $index);
                }
            }
        }

        //Retornar pieza siguiente
        return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])->with('success', 'Piezas editadas correctamente.');
    }

    public function editMeta(Request $request)
    {
        // Verificar que la clase ingresada exista (priorizando coincidencia exacta por nombre antes de tipo base)
        $workOrder = strtok($request->input('workOrder'), ' ');
        $targetClassInput = (string) $request->input('class');
        $otClasses = Clase::query()->where('id_ot', $workOrder)->get();
        $class = $this->resolveClassFromCollection($otClasses, $targetClassInput);
        if ($class) {
            $foundedMeta = Metas::query()->find($request->input('meta'));
            if ($foundedMeta) {
                //Cambiar el formato de las horas ingresadas 00:00 a 00:00:00
                $startTime = DateTime::createFromFormat('H:i', $request->input('startTime'));
                $startTime = $startTime->format('H:i:s');
                $endTime = DateTime::createFromFormat('H:i', $request->input('endTime'));
                $endTime = $endTime->format('H:i:s');
                $date = Carbon::createFromFormat('Y-m-d', $request->input('date'))->format('Y-m-d');
                if ($date > now()->format('Y-m-d')) {
                    return redirect()->route('showReportFormat', ['meta' => $foundedMeta, 'process' => $foundedMeta->proceso, 'edit' => 0])
                        ->with('error', 'No se permite asignar una fecha futura al reporte.');
                }

                $oldSnapshot = [
                    'id_ot' => (string) $foundedMeta->id_ot,
                    'proceso' => (string) $foundedMeta->proceso,
                    'maquina' => (string) $foundedMeta->maquina,
                    'fecha' => (string) $foundedMeta->fecha,
                    'h_inicio' => substr((string) $foundedMeta->h_inicio, 0, 5),
                    'h_termino' => substr((string) $foundedMeta->h_termino, 0, 5),
                    'meta' => $foundedMeta->meta,
                ];

                //Verificar si ya hay piezas registradas de esa meta
                if ($this->verifyNumbersOfPieces($foundedMeta) == 0) {
                    \App\Http\Controllers\MachinesController::cleanupExpiredMachines();
                    DB::beginTransaction();
                    try {
                        // Verificar si la maquina no esta siendo ocupada por otra meta (con bloqueo pesimista)
                        /** @var Maquinas|null $machineOccupied */
                        $machineOccupied = $this->isMachineOccupied($request->input('machine'), $foundedMeta->id, true);
                        if ($machineOccupied) {
                            DB::rollBack();
                            $displayOccupiedName = str_replace('_', ' y ', (string) $machineOccupied->maquina);

                            return redirect()->route('showReportFormat', ['meta' => $foundedMeta, 'process' => $foundedMeta->proceso, 'edit' => 0])->with('error', "La máquina {$displayOccupiedName} está ocupada en el proceso '{$machineOccupied->proceso}'. Por favor, elija otra máquina o pida a un supervisor desbloquearla.");
                        }

                        // Limpiar registros previos de máquina para esta meta de forma atómica dentro de la transacción
                        Maquinas::query()->where('id_meta', '=', $foundedMeta->id, 'and')->delete();
                        if (!empty($foundedMeta->maquina) && $foundedMeta->maquina != $request->input('machine')) {
                            Maquinas::query()->where('maquina', '=', (string) $foundedMeta->maquina, 'and')->where('id_meta', '=', $foundedMeta->id, 'and')->delete();
                        }

                        //Verificar si existe una meta creada con los datos ingresados
                        $existingMeta = Metas::query()->where('id_ot', '=', $workOrder, 'and')
                            ->where('id_clase', '=', $class->id, 'and')
                            ->where('fecha', '=', $date, 'and')
                            ->where('h_inicio', '=', $startTime, 'and')
                            ->where('h_termino', '=', $endTime, 'and')
                            ->where('maquina', '=', $request->input('machine'), 'and')
                            ->where('proceso', '=', $request->input('process'), 'and')
                            ->where('id_usuario', '=', auth()->user()->matricula, 'and')
                            ->first();

                        $shouldLogEdit = false;
                        $newSnapshot = null;

                        if ($existingMeta && $existingMeta->id != $foundedMeta->id) { // Si existe la meta y es diferente a la anterior
                            // Si existe, borrar la meta
                            /** @var Metas $foundedMeta */
                            $foundedMeta->delete();
                            $this->storeMachine($request, $existingMeta); // Si la máquina no existe, se crea una nueva máquina ocupada asociada a la meta
                            $successMessage = 'Se ha ingresado correctamente a la meta de ' . auth()->user()->a_paterno . ' ' . auth()->user()->a_materno . ' ' . auth()->user()->nombre;
                            $meta = $existingMeta;
                        } else {
                            //Si no existe se edita la meta que habia ingresado
                            $this->storeMeta($request, $class, $startTime, $endTime, $date, $foundedMeta);
                            $this->storeMachine($request, $foundedMeta); // Se crea una nueva máquina ocupada asociada a la meta
                            $successMessage = 'Tu meta se ha editado correctamente';
                            $meta = $foundedMeta;

                            $newSnapshot = [
                                'id_ot' => (string) $foundedMeta->id_ot,
                                'proceso' => (string) $foundedMeta->proceso,
                                'maquina' => (string) $foundedMeta->maquina,
                                'fecha' => (string) $foundedMeta->fecha,
                                'h_inicio' => substr((string) $foundedMeta->h_inicio, 0, 5),
                                'h_termino' => substr((string) $foundedMeta->h_termino, 0, 5),
                                'meta' => $foundedMeta->meta,
                            ];
                            $shouldLogEdit = ($oldSnapshot != $newSnapshot);
                        }

                        DB::commit();

                        if ($shouldLogEdit && $newSnapshot !== null) {
                            MetaModificationLog::safeRecord([
                                'meta_id' => $foundedMeta->id,
                                'action_type' => MetaModificationLog::ACTION_UPDATED,
                                'ot' => (string) $foundedMeta->id_ot,
                                'proceso' => (string) $foundedMeta->proceso,
                                'operator_matricula' => (string) $foundedMeta->id_usuario,
                                'modified_by_matricula' => (string) auth()->user()->matricula,
                                'modified_by_name' => trim(auth()->user()->nombre . ' ' . auth()->user()->a_paterno . ' ' . auth()->user()->a_materno),
                                'reason_category' => 'otro',
                                'reason_detail' => 'Edición directa desde vista de operador (autorizada con contraseña).',
                                'old_values' => $oldSnapshot,
                                'new_values' => $newSnapshot,
                                'source' => MetaModificationLog::SOURCE_OPERATOR_INLINE,
                            ]);
                        }

                        // Se retorna al reporte con el mensaje de exito
                        return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $request->input('process'), 'edit' => 0])->with('success', $successMessage);
                    } catch (\Throwable $e) {
                        DB::rollBack();
                        Log::error('Error en editMeta al actualizar meta/máquina', [
                            'meta_id' => $foundedMeta->id,
                            'user_matricula' => auth()->user()?->matricula,
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);

                        return redirect()->route('showReportFormat', ['meta' => $foundedMeta, 'process' => $foundedMeta->proceso, 'edit' => 0])
                            ->with('error', 'No se pudo actualizar la meta. Intenta de nuevo.');
                    }
                } else {
                    $foundedMeta->fecha = $date;
                    $foundedMeta->h_inicio = $startTime;
                    $foundedMeta->h_termino = $endTime;
                    $this->calculateMeta($foundedMeta, $startTime, $endTime, $class, $foundedMeta->maquina);
                    $foundedMeta->save();

                    $newSnapshot = [
                        'id_ot' => (string) $foundedMeta->id_ot,
                        'proceso' => (string) $foundedMeta->proceso,
                        'maquina' => (string) $foundedMeta->maquina,
                        'fecha' => (string) $foundedMeta->fecha,
                        'h_inicio' => substr((string) $foundedMeta->h_inicio, 0, 5),
                        'h_termino' => substr((string) $foundedMeta->h_termino, 0, 5),
                        'meta' => $foundedMeta->meta,
                    ];
                    if ($oldSnapshot != $newSnapshot) {
                        MetaModificationLog::safeRecord([
                            'meta_id' => $foundedMeta->id,
                            'action_type' => MetaModificationLog::ACTION_UPDATED,
                            'ot' => (string) $foundedMeta->id_ot,
                            'proceso' => (string) $foundedMeta->proceso,
                            'operator_matricula' => (string) $foundedMeta->id_usuario,
                            'modified_by_matricula' => (string) auth()->user()->matricula,
                            'modified_by_name' => trim(auth()->user()->nombre . ' ' . auth()->user()->a_paterno . ' ' . auth()->user()->a_materno),
                            'reason_category' => 'otro',
                            'reason_detail' => 'Edición directa desde vista de operador (autorizada con contraseña).',
                            'old_values' => $oldSnapshot,
                            'new_values' => $newSnapshot,
                            'source' => MetaModificationLog::SOURCE_OPERATOR_INLINE,
                        ]);
                    }

                    return redirect()->route('showReportFormat', ['meta' => $foundedMeta, 'process' => $request->input('process'), 'edit' => 0])->with('success', 'Tu meta se ha editado correctamente');
                }
            }

            return redirect()->route('processProduction')->with('error', 'La meta a editar no se ha encontrado.'); // Si la meta a editar no existe, retornar error
        }

        return redirect()->route('processProduction')->with('error', 'La clase ingresada no existe.'); // Si la clase no existe, retornar error
    }

    public function storeHeaderdata(StoreHeaderProcessRequest $request)
    {
        $validatedData = $request->validated(); //Validación de los datos ingresados.
        $date = Carbon::createFromFormat('Y-m-d', $request->input('date'))->format('Y-m-d');

        // Validación estricta de fecha en servidor (Hoy + Regla Turno Noche + Ventana de Contingencia)
        $dateValidation = ProductionDateContingency::validateOperatorDate(
            $date,
            $request->input('startTime'),
            $request->input('endTime'),
            (string) auth()->user()->matricula
        );
        if (!$dateValidation['allowed']) {
            return redirect()->route('processProduction')->with('error', $dateValidation['error']);
        }

        // Verificar que la clase ingresada exista (priorizando coincidencia exacta por nombre antes de tipo base)
        $targetClassInput = (string) $request->input('class');
        $otClasses = Clase::query()->where('id_ot', $request->input('workOrder'))->get();
        $class = $this->resolveClassFromCollection($otClasses, $targetClassInput);
        if ($class) {
            // Limpiar máquinas vencidas antes de iniciar la transacción de asignación
            \App\Http\Controllers\MachinesController::cleanupExpiredMachines();

            //Cambiar el formato de las horas ingresadas 00:00 a 00:00:00
            $startTime = DateTime::createFromFormat('H:i', $request->input('startTime'));
            $startTime = $startTime->format('H:i:s');
            $endTime = DateTime::createFromFormat('H:i', $request->input('endTime'));
            $endTime = $endTime->format('H:i:s');
            $processString = $request->input('subprocess') ? $request->input('process') . '_' . $request->input('subprocess') : $request->input('process');

            $machineOccupied = null;
            $meta = null;
            $successMessage = '';
            $isNewMeta = false;
            $resumedByDate = false;

            DB::beginTransaction();
            try {
                // 1 Operador = Máximo 1 Máquina activa. Obtener metas del operador actual para ignorar
                // únicamente sus propias ocupaciones previas, pero bloquear SIEMPRE cualquier máquina (individual o pareada) ocupada por OTRO operador
                $prevUserMetaIds = Metas::query()
                    ->where('id_usuario', '=', auth()->user()->matricula, 'and')
                    ->pluck('id')
                    ->all();

                // Serializar asignación de máquina con bloqueo pesimista verificando conflictos con otros operadores
                $machineOccupied = $this->isMachineOccupied($request->input('machine'), $prevUserMetaIds, true);
                if ($machineOccupied) {
                    DB::rollBack();
                    $displayOccupiedName = str_replace('_', ' y ', (string) $machineOccupied->maquina);

                    return redirect()->route('processProduction')->with('warning', "La máquina {$displayOccupiedName} está ocupada en el proceso '{$machineOccupied->proceso}'. Por favor, elija otra máquina o pida a un supervisor desbloquearla.");
                }

                // Nivel 1: Coincidencia exacta (misma OT, clase, fecha, horario, máquina, proceso y operador)
                $foundedMeta = Metas::query()->where('id_ot', '=', $request->input('workOrder'), 'and')
                    ->where('id_clase', '=', $class->id, 'and')
                    ->where('fecha', '=', $date, 'and')
                    ->where('h_inicio', '=', $startTime, 'and')
                    ->where('h_termino', '=', $endTime, 'and')
                    ->where('maquina', '=', $request->input('machine'), 'and')
                    ->where('proceso', '=', $processString, 'and')
                    ->where('id_usuario', '=', auth()->user()->matricula, 'and')
                    ->first();

                // Nivel 2: Detección inteligente por fecha (si el mismo día el operador ya llevaba un reporte INCOMPLETO
                // de la misma OT, clase, proceso y máquina, aunque haya variado el horario, retomarlo automáticamente)
                if (! $foundedMeta) {
                    $sameDayCandidates = Metas::query()
                        ->where('id_ot', '=', $request->input('workOrder'), 'and')
                        ->where('id_clase', '=', $class->id, 'and')
                        ->where('fecha', '=', $date, 'and')
                        ->where('maquina', '=', $request->input('machine'), 'and')
                        ->where('proceso', '=', $processString, 'and')
                        ->where('id_usuario', '=', auth()->user()->matricula, 'and')
                        ->orderByDesc('id')
                        ->get();

                    foreach ($sameDayCandidates as $candidateMeta) {
                        if ($this->isMetaIncomplete($candidateMeta, $class)) {
                            $foundedMeta = $candidateMeta;
                            $resumedByDate = true;
                            break;
                        }
                    }
                }

                // Liberar cualquier máquina previa asignada a este operador antes de asignar la actual
                if (! empty($prevUserMetaIds)) {
                    Maquinas::query()->whereIn('id_meta', $prevUserMetaIds, 'and', false)->delete();
                }

                // Liberar piezas de metas previas vacías (resultado == 0) EXCEPTO la meta que se está retomando ahora
                $previousEmptyMetasQuery = Metas::query()
                    ->where('id_usuario', '=', auth()->user()->matricula, 'and')
                    ->where('resultado', '=', 0, 'and');
                if ($foundedMeta) {
                    $previousEmptyMetasQuery->where('id', '!=', $foundedMeta->id, 'and');
                }
                $previousEmptyMetas = $previousEmptyMetasQuery->get();

                foreach ($previousEmptyMetas as $prevEmptyMeta) {
                    $prevProcess = str_contains($prevEmptyMeta->proceso, 'Operacion Equipo') ? $this->getSub_Process($prevEmptyMeta->proceso, 0) : $prevEmptyMeta->proceso;
                    $prevClass = Clase::query()->find($prevEmptyMeta->id_clase);
                    if ($prevClass) {
                        $prevModelPieces = $this->get_ModelProcessPieces($prevProcess, $prevClass);
                        if (class_exists($prevModelPieces)) {
                            $prevModelPieces::query()
                                ->where('id_meta', '=', $prevEmptyMeta->id, 'and')
                                ->where('estado', '=', 1, 'and')
                                ->delete();
                        }
                    }
                }

                if ($foundedMeta) { // Se encontró una meta exacta o un reporte incompleto del mismo día
                    $this->storeMachine($request, $foundedMeta); // Asociar la máquina a la meta retomada
                    $meta = $foundedMeta;
                    $successMessage = $resumedByDate
                        ? 'Se detectó tu reporte incompleto del día (' . Carbon::parse($date)->format('d/m/Y') . ') y se retomó automáticamente con tu avance.'
                        : 'Se ha ingresado correctamente a la meta de ' . auth()->user()->a_paterno . ' ' . auth()->user()->a_materno . ' ' . auth()->user()->nombre;
                } else { // Si no existe meta exacta ni incompleta del mismo día, se crea una nueva meta y máquina
                    $meta = $this->storeMeta($request, $class, $startTime, $endTime, $date);
                    $meta = Metas::query()->find($meta->id);
                    $this->storeMachine($request, $meta); // Se crea una nueva máquina ocupada asociada a la meta
                    $successMessage = 'Se ha creado correctamente la meta';
                    $isNewMeta = true;
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error('Error en storeHeaderdata al asignar máquina/meta', [
                    'work_order' => $request->input('workOrder'),
                    'machine' => $request->input('machine'),
                    'process' => $processString,
                    'user_matricula' => auth()->user()?->matricula,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);

                return redirect()->route('processProduction')->with('error', 'No se pudo iniciar el reporte en la máquina seleccionada. Intenta de nuevo.');
            }

            SystemLog::create([
                'user_matricula' => auth()->user()->matricula,
                'action' => $isNewMeta ? 'Nueva Meta Creada' : 'Ingreso a Meta Existente',
                'details' => $successMessage . " (OT: {$request->input('workOrder')}, Clase: {$class->nombre}, Maquina: {$request->input('machine')})",
                'ot' => $request->input('workOrder'),
                'clase' => $class->nombre,
                'maquina' => $request->input('machine'),
                'proceso' => $processString,
                'h_inicio' => now()->format('H:i:s'),
                'h_termino' => now()->format('H:i:s'),
                'id_ot' => $request->input('workOrder'),
            ]);

            // Si el reporte fue creado con fecha anterior bajo Ventana de Contingencia, registrar trazabilidad en auditoría
            if ($isNewMeta && !empty($dateValidation['is_backdated']) && !empty($dateValidation['contingency'])) {
                $contingency = $dateValidation['contingency'];
                MetaModificationLog::safeRecord([
                    'meta_id' => $meta->id,
                    'action_type' => MetaModificationLog::ACTION_BACKDATED_CREATED,
                    'ot' => (string) $meta->id_ot,
                    'proceso' => (string) $meta->proceso,
                    'operator_matricula' => (string) $meta->id_usuario,
                    'modified_by_matricula' => (string) auth()->user()->matricula,
                    'modified_by_name' => trim(auth()->user()->nombre . ' ' . auth()->user()->a_paterno . ' ' . auth()->user()->a_materno),
                    'contingency_id' => $contingency->id,
                    'reason_category' => 'contingencia',
                    'reason_detail' => 'Reporte registrado con fecha anterior bajo contingencia autorizada por ' . $contingency->enabled_by_name . ': ' . $contingency->reason,
                    'old_values' => null,
                    'new_values' => [
                        'id_ot' => (string) $meta->id_ot,
                        'proceso' => (string) $meta->proceso,
                        'maquina' => (string) $meta->maquina,
                        'fecha' => (string) $meta->fecha,
                        'h_inicio' => substr((string) $meta->h_inicio, 0, 5),
                        'h_termino' => substr((string) $meta->h_termino, 0, 5),
                        'meta' => $meta->meta,
                    ],
                    'source' => MetaModificationLog::SOURCE_OPERATOR_CONTINGENCY,
                ]);
            }

            return redirect()->route('showReportFormat', ['meta' => $meta, 'process' => $processString, 'edit' => 0])->with('success', $successMessage);
        }

        return redirect()->route('processProduction')->with('error', 'La clase ingresada no existe.'); // Si la clase no existe, retornar error
    }

    /**
     * @param  mixed  $request
     * @param  mixed  $class
     * @param  mixed  $startTime
     * @param  mixed  $endTime
     * @param  mixed  $date
     * @param  mixed  $meta
     */
    public function storeMeta($request, $class, $startTime, $endTime, $date, $meta = null)
    {
        // Si no se encontró la meta, se puede crear una nueva
        if (!$meta) {
            $meta = new Metas();
        }
        $meta->id_ot = strtok($request->input('workOrder'), ' ');
        $meta->id_usuario = auth()->user()->matricula;
        $meta->fecha = $date;
        $meta->h_inicio = $startTime;
        $meta->h_termino = $endTime;
        $meta->maquina = $request->input('machine');
        $meta->id_clase = $class->id;
        $meta->proceso = $request->input('subprocess') ? $request->input('process') . '_' . $request->input('subprocess') : $request->input('process');
        $this->calculateMeta($meta, $startTime, $endTime, $class, $request->input('machine'));
        $meta->save();

        return $meta;
    }

    /**
     * @param  mixed  $request
     * @param  mixed  $newMeta
     * @param  mixed  $machineOccupied
     */
    public function storeMachine($request, $newMeta, $machineOccupied = null)
    {
        $machineVal = (string) $request->input('machine');
        $processVal = $request->input('subprocess') ? $request->input('process') . '_' . $request->input('subprocess') : $request->input('process');

        // 1. Evitar duplicar si ya existe un registro de máquina para esta meta
        $existing = Maquinas::query()->where('id_meta', $newMeta->id)->first();
        if ($existing) {
            $existing->maquina = $machineVal;
            $existing->proceso = $processVal;
            $existing->save();

            return;
        }

        // 2. Si ya existía un registro de esta máquina sin meta o con meta previa, actualizarlo
        $sameMachine = Maquinas::query()->where('maquina', $machineVal)->first();
        if ($sameMachine) {
            $sameMachine->id_meta = $newMeta->id;
            $sameMachine->proceso = $processVal;
            $sameMachine->save();

            return;
        }

        // 3. Crear registro único
        if (!$machineOccupied) {
            $machineOccupied = new Maquinas();
        }
        $machineOccupied->maquina = $machineVal;
        $machineOccupied->proceso = $processVal;
        $machineOccupied->id_meta = $newMeta->id;
        $machineOccupied->save();
    }

    /**
     * @param  mixed  $meta
     */
    public function finishReport($meta)
    {
        $meta = Metas::query()->find($meta);
        if ($meta) {
            $user = auth()->user();
            if ($user && in_array((string) $user->perfil, ['2', '9'], true)) {
                // Registrar finalización en log técnico de productividad
                try {
                    Log::channel('productivity')->info("[FINALIZACIÓN] El operador {$user->matricula} ha finalizado su meta de producción (OT: {$meta->id_ot}). El sistema entra en fase de espera.");
                } catch (\Throwable) {
                }

                // Reiniciar estado de productividad al finalizar el reporte para evitar bloqueos fantasmales
                $user->update([
                    'prod_status' => 'inicio',
                    'prod_start_at' => now(),
                    'prod_locked_type' => null,
                ]);
            }

            $class = Clase::query()->find($meta->id_clase);
            // Desocupar la máquina, su meta y cualquier par pareado vinculado
            Maquinas::query()->where('id_meta', $meta->id)->delete();
            if (!empty($meta->maquina)) {
                $machVal = (string) $meta->maquina;
                $normalized = str_replace(' y ', '_', $machVal);
                $spaced = str_replace('_', ' y ', $machVal);
                Maquinas::query()->whereIn('maquina', [$machVal, $normalized, $spaced])->delete();

                $pairedMap = [
                    '1_2' => ['1', '2'],
                    '1 y 2' => ['1', '2'],
                    '5_6' => ['5', '6'],
                    '5 y 6' => ['5', '6'],
                    '25_26' => ['25', '26'],
                    '25 y 26' => ['25', '26'],
                    '27_28' => ['27', '28'],
                    '27 y 28' => ['27', '28'],
                    '1' => ['1_2', '1 y 2'],
                    '2' => ['1_2', '1 y 2'],
                    '5' => ['5_6', '5 y 6'],
                    '6' => ['5_6', '5 y 6'],
                    '25' => ['25_26', '25 y 26'],
                    '26' => ['25_26', '25 y 26'],
                    '27' => ['27_28', '27 y 28'],
                    '28' => ['27_28', '27 y 28'],
                ];
                if (isset($pairedMap[$machVal])) {
                    Maquinas::query()->whereIn('maquina', (array) $pairedMap[$machVal])->delete();
                }
                if (isset($pairedMap[$normalized])) {
                    Maquinas::query()->whereIn('maquina', (array) $pairedMap[$normalized])->delete();
                }
            }
            // Desocupar piezas en la meta si es que estaban ocupadas
            $rawProceso = (string) ($meta->proceso ?? '');
            $processString = str_contains($rawProceso, 'Operacion Equipo') ? $this->getSub_Process($rawProceso, 0) : $rawProceso;
            $modelProcessPieces = $this->get_ModelProcessPieces($processString, $class);
            $occupiedPieces = $modelProcessPieces
                ? $modelProcessPieces::query()->where('id_meta', $meta->id)->where('estado', 1)->get()
                : collect();
            if (count($occupiedPieces) > 0) {
                $isAssemblyOpeEquipo = $processString === 'Operacion Equipo' && !$this->isCandadoClass($class);
                $processesAssemblies = ['Barreno Maniobra', 'Soldadura', 'Soldadura PTA', 'Rectificado', 'Asentado', 'Barreno Profundidad', 'Palomas', 'Rebajes', 'Grabado', 'Embudo CM'];
                if ($isAssemblyOpeEquipo) {
                    $processesAssemblies[] = 'Operacion Equipo';
                }
                if (CatalogoProceso::isCustomProcess($processString)) {
                    $processesAssemblies[] = $processString;
                }
                if (in_array($processString, $processesAssemblies)) {
                    foreach ($occupiedPieces as $piece) { // Si es un juego marcar como desocupado
                        $piece->delete();
                    }
                } else {
                    if (count($occupiedPieces) < 2) { // Si es una mitad marcar como desocupada
                        foreach ($occupiedPieces as $piece) {
                            $piece->estado = 0;
                            $piece->save();
                        }
                    } else {
                        foreach ($occupiedPieces as $piece) { // Si son dos mitades eliminarlas
                            $piece->delete();
                        }
                    }
                }
            }

            return redirect()->route('home');
        }

        return redirect()->route('home')->with('error', 'Meta no encontrada.');
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     * @param  mixed  $meta
     * @return array{consignmentPieces: int|float, machinedPiecesInMeta: mixed, availableAssemblies: array<int, mixed>, remainingPieces: int|float}
     */
    public function get_ArrayPieces($process, $class, $meta): array
    {
        $arrayData = [];
        // Obtener pedido con piezas de consignacion (o pedido base si piezas es 0 o nulo)
        $consignmentPieces = ($class->piezas > 0) ? $class->piezas : ($class->pedido ?: 1);

        //Obtener las piezas maquinadas en la meta
        $machinedPiecesInMeta = $this->get_machinedPiecesInMeta($meta);

        //Calcular piezas restantes por maquinar y devolver las que estan disponibles
        $previousProcess = $this->resolvePreviousProcessName($class, (string) $process);

        if ($previousProcess == 'Desbaste Exterior' || $previousProcess == 'Revision Laterales') {
            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_LateralesOrDesbaste($process, $previousProcess, $class);
        } elseif ($previousProcess == 'Soldadura PTA' || $previousProcess == 'Soldadura') {
            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_Soldaduras($process, $class);
        } elseif ($process == 'Copiado' && $this->isCopiadoDualGatewayActive($class)) {
            [$availableAssemblies, $remainingPieces, $totalGood] = $this->getRemainingPieces_BarrenoCavidades($process, $class);
        } else {
            [$availableAssemblies, $remainingPieces, $totalGood] = $this->get_RemainingPieces($process, $previousProcess, $class);
        }

        if ($process == 'Soldadura' || $process == 'Soldadura PTA') {
            $reverseProcess = $process == 'Soldadura' ? 'Soldadura PTA' : 'Soldadura';
            $this->get_FilteredPiecesSoldadura_SoldaduraPTA($reverseProcess, $class, $availableAssemblies, $remainingPieces);
        }

        // Garantizar unicidad estricta para evitar que una misma pieza aparezca múltiples veces
        $availableAssemblies = array_values(array_unique($availableAssemblies));

        // Asignar los valores en el array
        $arrayData = [
            'consignmentPieces' => $consignmentPieces,
            'machinedPiecesInMeta' => $machinedPiecesInMeta,
            'availableAssemblies' => $availableAssemblies,
            'remainingPieces' => $remainingPieces,
        ];

        return $arrayData;
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     */
    public function getRemainingPieces_BarrenoCavidades($process, $class)
    {
        $remainingPieces = 0;
        $totalGood = 0;
        $availableAssemblies = [];

        // Obtener las piezas maquinadas de Barreno Profundidad y Cavidades
        $processes = ['Barreno Profundidad', 'Cavidades'];
        $goodPieces = [];

        foreach ($processes as $procName) {
            $id_process = str_replace(' ', '_', $procName) . '_' . $class->nombre . '_' . $class->id_ot;
            $modelProcess = $this->get_ModelProcess($procName, $class);
            $processDB = $modelProcess::query()->where('id_proceso', $id_process)->first();

            if ($processDB) {
                // Obtener piezas maquinadas (estado 2)
                $modelPiecesProcess = $this->get_ModelProcessPieces($procName, $class);
                $pieces = $modelPiecesProcess::query()->where('id_proceso', $processDB->id)->where('estado', 2)->get();

                foreach ($pieces as $piece) {
                    $pieceName = $piece->n_pieza ?: $piece->n_juego; // Puede ser por pieza o juego
                    // Verificar si está correcta/liberada
                    $fullPiece = Pieza::query()->where('n_pieza', $pieceName)
                        ->where('proceso', $procName)
                        ->where('id_clase', $class->id)
                        ->first();

                    if ($this->verifyPiece($fullPiece)) {
                        // Almacenar como buena para este proceso
                        $goodPieces[$procName][] = $pieceName;
                    }
                }
            }
        }

        // Intersección: Piezas que están buenas en AMBOS procesos
        // Barreno Profundidad registra por juego ('1J', '2J') mientras que Cavidades registra por mitades ('1M', '1H') o juego
        $commonPieces = [];
        if (isset($goodPieces['Barreno Profundidad']) && isset($goodPieces['Cavidades'])) {
            $cavGames = [];
            $cavHalves = [];
            foreach ($goodPieces['Cavidades'] as $cavPiece) {
                $letter = substr($cavPiece, -1);
                $num = substr($cavPiece, 0, -1);
                if ($letter === 'J') {
                    $cavGames[] = $cavPiece;
                } elseif ($letter === 'M' || $letter === 'H') {
                    $cavHalves[$num][] = $letter;
                    if (count(array_unique($cavHalves[$num])) === 2) {
                        $cavGames[] = $num . 'J';
                    }
                }
            }
            $commonPieces = array_values(array_intersect($goodPieces['Barreno Profundidad'], array_unique($cavGames)));
        }

        $totalGood = count($commonPieces);

        // Ahora filtrar las que ya están ocupadas o terminadas en Copiado
        [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($process, $class); // Copiado

        foreach ($commonPieces as $pieceName) {
            if (!in_array($pieceName, $occupiedAssemblies)) {
                $remainingPieces++;
                $availableAssemblies[] = $pieceName;
            } else {
                if ($this->isWholeGameProcess((string) $process, $class)) {
                    if (!in_array($pieceName, $machinedPieces)) {
                        $remainingPieces += 1;
                    }
                } else {
                    for ($i = 1; $i <= 2; $i++) {
                        $halfPiece = substr($pieceName, 0, -1) . ($i == 1 ? 'H' : 'M');
                        if (!in_array($halfPiece, $machinedPieces)) {
                            $remainingPieces += 0.5;
                        }
                    }
                }
            }
        }

        return [$availableAssemblies, $remainingPieces, $totalGood];
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     */
    public function getRemainingPieces_Soldaduras($process, $class)
    {
        //Obtener los juegos buenos maquinados en Soldadura y Soldadura PTA
        $processes = ['Soldadura', 'Soldadura PTA'];
        $goodAvailableAssemblies = [];
        $halvesTracker = []; // Array auxiliar para llevar el registro de mitades de Soldadura PTA

        foreach ($processes as $processArray) {
            [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($processArray, $class);

            // Para Soldadura PTA eliminamos duplicados porque tiene 3 filas por mitad
            if ($processArray == 'Soldadura PTA') {
                $machinedPieces = array_unique($machinedPieces);
            }

            foreach ($machinedPieces as $piece) {
                // Verificar si está aprobada en su respectiva tabla
                $liberatedPiece = $this->verifyPiece(Pieza::query()->where('n_pieza', $piece)->where('proceso', $processArray)->where('id_clase', $class->id)->first());
                if ($liberatedPiece) {
                    $pieceLetter = substr($piece, -1);
                    $noAssembly = substr($piece, 0, -1);

                    if ($pieceLetter == 'J') {
                        // Es de Soldadura directa, se guarda como juego entero
                        if (!in_array($piece, $goodAvailableAssemblies)) {
                            $goodAvailableAssemblies[] = $piece;
                        }
                    } elseif ($pieceLetter == 'M' || $pieceLetter == 'H') {
                        // Es de Soldadura PTA, se rige por mitades
                        $halvesTracker[$noAssembly][] = $pieceLetter;

                        // Si ya tiene ambas mitades válidas, conformamos el juego
                        if (count(array_unique($halvesTracker[$noAssembly])) == 2) {
                            $juegoFormado = $noAssembly . 'J';
                            if (!in_array($juegoFormado, $goodAvailableAssemblies)) {
                                $goodAvailableAssemblies[] = $juegoFormado;
                            }
                        }
                    }
                }
            }
        }

        $totalGood = count($goodAvailableAssemblies);
        $availableAssemblies = [];
        $remainingPieces = 0;
        //Filtrar los juegos que pasaron y los que se encuentran registrados en el proceso actual
        [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($process, $class); //Obtener las piezas maquinadas en el proceso actual
        foreach ($goodAvailableAssemblies as $assembly) {
            if (!in_array($assembly, $occupiedAssemblies)) {
                $remainingPieces++;
                $availableAssemblies[] = $assembly;
            } else { // Si el juego ya esta ocupado en el proceso actual pero no ha sido maquinado
                if ($this->isWholeGameProcess((string) $process, $class)) {
                    if (!in_array($assembly, $machinedPieces)) {
                        $remainingPieces += 1;
                    }
                } else {
                    for ($i = 1; $i <= 2; $i++) {
                        $halfPiece = substr($assembly, 0, -1) . ($i == 1 ? 'H' : 'M');
                        if (!in_array($halfPiece, $machinedPieces)) {
                            $remainingPieces += 0.5;
                        }
                    }
                }
            }
        }

        return [$availableAssemblies, $remainingPieces, $totalGood];
    }

    /**
     * Verifica si un juego ya está ocupado o procesado en el proceso inverso de soldadura (Soldadura <-> Soldadura PTA).
     */
    private function isAssemblyOccupiedInReverseWelding(string $processString, Clase $class, Metas $meta, string $selectedAssembly, string $noAssembly): ?string
    {
        $reverseProcess = $processString === 'Soldadura' ? 'Soldadura PTA' : 'Soldadura';
        $processReverseIdString = str_replace(' ', '_', $reverseProcess) . '_' . $class->nombre . '_' . $class->id_ot;
        $modelProcessReverse = $this->get_ModelProcess($reverseProcess, $class);
        if (!$modelProcessReverse) {
            return null;
        }

        $reverseProcessDB = $modelProcessReverse::query()->where('id_proceso', '=', $processReverseIdString, 'and')->first();
        if (!$reverseProcessDB) {
            return null;
        }

        $modelReversePieces = $this->get_ModelProcessPieces($reverseProcess, $class);
        if (!$modelReversePieces) {
            return null;
        }

        $existingRows = $modelReversePieces::query()
            ->where('id_proceso', '=', $reverseProcessDB->id, 'and')
            ->where('n_juego', '=', $selectedAssembly, 'and')
            ->get();

        foreach ($existingRows as $existingReverse) {
            if ((int) $existingReverse->estado === 2) {
                return 'El juego ' . $noAssembly . ' ya está procesado en ' . $reverseProcess . '. Por favor, elija otro juego.';
            }

            if ((int) $existingReverse->estado === 1 && $existingReverse->id_meta != $meta->id) {
                $hasActiveMachine = Maquinas::query()->where('id_meta', '=', $existingReverse->id_meta, 'and')->exists();
                if ($hasActiveMachine) {
                    return 'El juego ' . $noAssembly . ' ya está en uso en ' . $reverseProcess . '. Por favor, elija otro juego.';
                }
            }
        }

        return null;
    }

    /**
     * @param  mixed  $reverseProcess
     * @param  mixed  $class
     * @param  mixed  &$availableAssemblies
     * @param  mixed  &$remainingPieces
     */
    public function get_FilteredPiecesSoldadura_SoldaduraPTA($reverseProcess, $class, &$availableAssemblies, &$remainingPieces)
    {
        // Filtrar los juegos que ya están ocupados o maquinados en el proceso inverso
        [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($reverseProcess, $class);
        foreach ($occupiedAssemblies as $occAssembly) {
            if (in_array($occAssembly, $availableAssemblies)) {
                $key = array_search($occAssembly, $availableAssemblies);
                if ($key !== false) {
                    unset($availableAssemblies[$key]);
                    // Reindexar el array para evitar huecos en las claves
                    $availableAssemblies = array_values($availableAssemblies);
                    $modelProcess = $this->get_ModelProcess($reverseProcess, $class);
                    $id_processId = str_replace(' ', '_', $reverseProcess) . '_' . $class->nombre . '_' . $class->id_ot;
                    $processDB = $modelProcess::query()->where('id_proceso', $id_processId)->first();
                    if ($processDB) {
                        $modelProcessPieces = $this->get_ModelProcessPieces($reverseProcess, $class);
                        if ($reverseProcess === 'Soldadura PTA') {
                            $finishedPieces = $modelProcessPieces::query()
                                ->where('id_proceso', '=', $processDB->id, 'and')
                                ->where('n_juego', '=', $occAssembly, 'and')
                                ->where('estado', '=', 2, 'and')
                                ->pluck('n_pieza')
                                ->unique()
                                ->values();
                            if ($finishedPieces->isNotEmpty()) {
                                $isWholeGame = $finishedPieces->contains(fn($np) => str_ends_with(strtoupper((string) $np), 'J'));
                                $decrement = $isWholeGame ? 1 : min(1, $finishedPieces->count() * 0.5);
                                $remainingPieces = max(0, $remainingPieces - $decrement);
                            }
                        } else {
                            $hasFinished = $modelProcessPieces::query()
                                ->where('id_proceso', '=', $processDB->id, 'and')
                                ->where('n_juego', '=', $occAssembly, 'and')
                                ->where('estado', '=', 2, 'and')
                                ->exists();
                            if ($hasFinished) {
                                $remainingPieces = max(0, $remainingPieces - 1);
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * @param  mixed  $metaId
     */
    public function updateMeta($metaId)
    {
        $meta = Metas::query()->find($metaId);
        $class = Clase::query()->find($meta->id_clase);
        $process = $meta->proceso;

        // Obtener cadena de proceso y subproceso (Si existe)
        $process = $this->getSub_Process($meta->proceso, 0);
        $subprocess = $this->getSub_Process($meta->proceso, 1);
        //Actualizar las piezas de la meta (correctas o incorrectas) en base a las Cotas nominales y Tolerancias
        $this->updatePieces($process, $subprocess, $meta, $class);

        //Obtener array de las piezas maquinadas en la meta
        $machinedPiecesInMeta = $this->get_machinedPiecesInMeta($meta);

        //Calcular la meta
        $this->calculateMeta($meta, $meta->h_inicio, $meta->h_termino, $class, $meta->maquina);
        $meta->resultado = $this->calculate_metaResult($machinedPiecesInMeta, $class, $meta->proceso);
        $meta->save();
    }

    // //Se actualiza las piezas de cada proceso para verificar que este correcta
    /**
     * @param  mixed  $process
     * @param  mixed  $subprocess
     * @param  mixed  $meta
     * @param  mixed  $class
     */
    public function updatePieces($process, $subprocess, $meta, $class)
    {
        $processString = str_replace(' ', '_', $process); // Reemplazar espacios por guiones bajos
        $subprocessString = $subprocess ? str_replace(' ', '_', $subprocess) : null; // Reemplazar espacios por guiones bajos
        $completeString = $subprocessString ? $processString . '_' . $subprocessString : $processString;

        $processId = $completeString . '_' . $class->nombre . '_' . $meta->id_ot; // Obtener la cadena "id" del proceso

        //Obtener registro del proceso
        $modelProcess = $this->get_ModelProcess($process, $class);
        $processDB = $modelProcess::query()->where('id_proceso', $processId)->first();
        if ($processDB && ($process != 'Soldadura PTA' && $process != 'Soldadura' && $process != 'Asentado' && $process != 'Rectificado' && !CatalogoProceso::isCustomProcess($process))) { // Si ya hay piezas creadas de  esa clase y proceso
            //Obtener las piezas registradas del proceso
            $modelProcessPieces = $this->get_ModelProcessPieces($process, $class);
            $piecesInMeta = $modelProcessPieces::query()->where('id_proceso', $processDB->id)->where('estado', 2)->where('id_meta', $meta->id)->get();

            if ($piecesInMeta->count() > 0) { // Si hay piezas registradas
                //Actualizar las piezas del proceso
                $controllerProcess = $this->get_ControllerProcess($process, $class); // Obtener el controlador del proceso

                [$cNominalModel, $toleranceModel] = $this->getModelProcessCNominal_Tolerance($process, $class); // Obtener los modelos de las Cotas nominales y Tolerancias del proceso
                $cNominal = $cNominalModel::query()->where('id_proceso', $processId)->first();
                $tolerance = $toleranceModel::query()->where('id_proceso', $processId)->first();

                //Verificar si las medidas de la pieza estan correctas
                foreach ($piecesInMeta as $piece) {
                    if ($meta->proceso == 'Copiado') {
                        $correctSubprocess = $controllerProcess->comparePieceData($piece, $cNominal, $tolerance);
                        foreach ($correctSubprocess as $key => $value) {
                            if ($value == 0 && ($piece->$key == 'Ninguno' || $piece->$key == 'Maquinado')) {
                                $piece->$key = 'Maquinado';
                                $piece->correcto = 0;
                            } elseif (($value == 0 && $piece->$key == 'Fundicion') || ($value == 1 && $piece->$key == 'Fundicion')) {
                                $piece->$key = $piece->$key;
                                $piece->correcto = 0;
                            } else {
                                $piece->$key = 'Ninguno';
                                $piece->correcto = 1;
                            }
                        }
                    } else {
                        $correct = $controllerProcess->comparePieceData($piece, $cNominal, $tolerance);
                        if ($correct == 0 && ($piece->error == 'Ninguno' || $piece->error == 'Maquinado')) {
                            $piece->error = 'Maquinado';
                            $piece->correcto = 0;
                        } elseif (($correct == 0 && $piece->error == 'Fundicion') || ($correct == 1 && $piece->error == 'Fundicion')) {
                            $piece->correcto = 0;
                        } else {
                            $piece->error = 'Ninguno';
                            $piece->correcto = 1;
                        }
                    }
                    $piece->save(); // Actualizar la pieza en su tabla

                    //Actualizar la pieza en la tabla de Piezas (En donde se almacenan todas las piezas)
                    $n_piece = $piece->n_pieza ? $piece->n_pieza : $piece->n_juego; // Obtener el nombre de la pieza o del juego
                    if ($meta->proceso == 'Copiado') {
                        $hasMaquinado = $piece->error_cilindrado === 'Maquinado' || $piece->error_cavidades === 'Maquinado';
                        $hasFundicion = $piece->error_cilindrado === 'Fundicion' || $piece->error_cavidades === 'Fundicion';

                        if ($hasFundicion) {
                            $error = 'Fundicion';
                        } elseif ($hasMaquinado) {
                            $error = 'Maquinado';
                        } else {
                            $error = 'Ninguno';
                        }
                    } else {
                        $error = $piece->error;
                    }
                    $this->upsertGeneralPiece($class, $meta, (string) $meta->proceso, (string) $n_piece, (string) ($error ?? 'Ninguno'));
                }
            }
        }
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     */
    public function get_ControllerProcess($process, $class = null)
    {
        $normalizedProcess = str_contains((string) $process, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $process;

        if (CatalogoProceso::isCustomProcess($normalizedProcess)) {
            return new ProcesoGenericoController();
        }

        return match ($normalizedProcess) {
            'Cepillado' => new CepilladoController(),
            'Desbaste Exterior' => new DesbasteExteriorController(),
            'Revision Laterales' => new RevLateralesController(),
            'Primera Operacion' => new PrimeraOpeSoldaduraController(),
            'Barreno Maniobra' => new BarrenoManiobraController(),
            'Segunda Operacion' => new SegundaOpeSoldaduraController(),
            'Soldadura' => new SoldaduraController(),
            'Soldadura PTA' => new SoldaduraPTAController(),
            'Rectificado' => new RectificadoController(),
            'Asentado' => new AsentadoController(),
            'Calificado' => new revCalificadoController(),
            'Acabado Bombillo' => new AcabadoBombilloController(),
            'Acabado Molde' => new AcabadoMoldeController(),
            'Barreno Profundidad' => new BarrenoProfundidadController(),
            'Cavidades' => new CavidadesController(),
            'Copiado' => new CopiadoController(),
            'Off Set' => new OffSetController(),
            'Palomas' => new PalomasController(),
            'Rebajes' => new RebajesController(),
            'Embudo CM' => new EmbudoCMController(),

            'Operacion Equipo' => $this->isCandadoClass($class) ? new CandadoObturadorController() : new PySOpeSoldaduraController(),
            'Primera Operacion Cabeza Soplo' => new PrimeraOperacionCabezaSoploController(),
            'Segunda Operacion Cabeza Soplo' => new SegundaOperacionCabezaSoploController(),
            default => null,
        };
    }

    /**
     * @param  mixed  $arrayPiecesInMeta
     * @param  mixed  $class
     * @param  mixed  $process
     */
    public function calculate_metaResult($arrayPiecesInMeta, $class, $process)
    {
        $total = 0;
        if ($arrayPiecesInMeta) {

            $usedAssemblies = [];
            foreach ($arrayPiecesInMeta as $piece) {
                // Obtener el número de pieza o juego (Soldadura normal solo tiene n_juego)
                $nPiece = $piece['piece']->n_pieza ? $piece['piece']->n_pieza : $piece['piece']->n_juego;

                //Verificar si la pieza se registra por mitad o por juego
                $char = substr($nPiece, -1) ? substr($nPiece, -1) : 'J';
                if ($char == 'J') {
                    $total += $piece['color'] == '#ACF980A8' || $piece['color'] == '#79BFED' ? 1 : 0;
                } else {
                    $badPieces = 0;
                    // Extraer el numero de pieza
                    $noAssembly = substr($nPiece, 0, -1);
                    // Encontrar la primera mitad del juego en la tabla Piezas
                    $halfPiece = Pieza::query()->where('id_clase', $class->id)->where('proceso', $process)->where('n_pieza', $nPiece)->first();

                    //Verificar si ese juego aun no ha sido contado
                    if (!in_array($noAssembly, $usedAssemblies)) {
                        array_push($usedAssemblies, $noAssembly);

                        // Si la pieza no existe en la tabla piezas, omitir este juego
                        if ($halfPiece === null) {
                            continue;
                        }

                        // Buscar la segunda mitad del juego
                        $halfLetter = substr($halfPiece->n_pieza, -1) == 'M' ? 'H' : 'M';
                        $halfPiece2 = Pieza::query()->where('id_clase', $class->id)->where('proceso', $process)->where('n_pieza', $noAssembly . $halfLetter)->first();
                        if ($halfPiece2 == null) { // Si aun no existe la otra mitad
                            $total += $this->verifyPiece($halfPiece) ? 0.5 : 0;
                        } else {
                            //Verificar si las dos piezas estan bien para contarlo en la meta
                            $correct = 0;
                            if ($halfPiece->id_operador == $halfPiece2->id_operador) {
                                $correct += $this->verifyPiece($halfPiece) ? 0.5 : 0;
                                $correct += $this->verifyPiece($halfPiece2) ? 0.5 : 0;
                                $total += $correct < 1 ? 0 : 1;

                                // Verificar si las mitades no pertenecen a la misma meta
                                $processForQuery = str_contains((string) $process, 'Operacion Equipo') ? $this->getSub_Process($process, 0) : $process;
                                $id_process = str_replace(' ', '_', $process) . '_' . $class->nombre . '_' . $class->id_ot;
                                $modelProcessForQuery = $this->get_ModelProcess($processForQuery, $class);
                                $processDB = $modelProcessForQuery ? $modelProcessForQuery::query()->where('id_proceso', $id_process)->first() : null;

                                $modelProcessPieces = $this->get_ModelProcessPieces($processForQuery, $class);
                                $piece2 = ($processDB && $modelProcessPieces)
                                    ? $modelProcessPieces::query()->where('id_proceso', $processDB->id)
                                        ->where(function ($query) use ($halfPiece2) {
                                            $query->where('n_pieza', $halfPiece2->n_pieza)
                                                ->orWhere('n_juego', substr($halfPiece2->n_pieza, 0, -1));
                                        })
                                        ->first()
                                    : null;
                                if ($piece2 && $piece2->id_meta != $piece['piece']->id_meta) {
                                    // Si las mitades pertenecen a diferentes metas, restar la mitad correspondiente
                                    $total -= 0.5;
                                }
                            } else {
                                // Seleccionar la pieza que corresponda al operador de la meta y verificarla
                                if ($halfPiece->id_operador == auth()->user()->matricula) {
                                    $total += $this->verifyPiece($halfPiece) ? 0.5 : 0;
                                } else {
                                    $total += $this->verifyPiece($halfPiece2) ? 0.5 : 0;
                                }
                            }
                        }
                    }
                }
            }
        }

        return $total;
    }

    /**
     * @param  mixed  $halfPiece
     */
    public function verifyPiece($halfPiece)
    {
        if ($halfPiece) {
            // Special logic for Soldadura PTA:
            // - Rechazada (2) o Incompleta (5) → siempre bloqueada
            // - Error de Fundicion → bloqueada hasta que sea liberada
            // - Cualquier otro defecto → pasa (no bloquea)
            if ($halfPiece->proceso === 'Soldadura PTA') {
                if (in_array($halfPiece->liberacion, [2, 5])) {
                    return false;
                }
                // Si tiene defecto de Fundicion y NO ha sido liberada formalmente, bloquear
                if (in_array($halfPiece->error, ['Fundicion', 'Fundición']) && !in_array($halfPiece->liberacion, [1, 3])) {
                    return false;
                }

                return true;
            }

            // Standard logic for other processes
            // Estados válidos:
            // - liberacion = 1 (Liberado): Pieza aprobada por calidad
            // - liberacion = 3 (Buena sin liberación): Pieza correcta sin liberación formal
            // - liberacion = 0 con error = "Ninguno": Lógica legacy para piezas sin inspección

            if ($halfPiece->liberacion == 1 || $halfPiece->liberacion == 3) {
                // Pieza liberada o buena sin liberación
                return true;
            } elseif ($halfPiece->liberacion == 0 && $halfPiece->error == 'Ninguno') {
                // Lógica legacy: pieza sin liberación pero sin errores
                return true;
            }
        }

        return false;
    }

    /**
     * @param  mixed  $meta
     */
    public function get_machinedPiecesInMeta($meta)
    {
        //Obtener las piezas desde la tabla del proceso y despues compararla para ver si esta liberada o no
        $class = Clase::query()->find($meta->id_clase);
        $modelPiecesProcess = $this->get_ModelProcessPieces($this->getSub_Process($meta->proceso, 0), $class);
        $piecesProcess = $modelPiecesProcess::query()->where('id_meta', $meta->id)->where('estado', 2)->get();
        if (count($piecesProcess) > 0) {
            $machinedPieces = [];
            foreach ($piecesProcess as $key => $piece) {
                if ($meta->proceso == 'Copiado') {
                    $color = $piece->error_cilindrado === 'Ninguno' && $piece->error_cavidades === 'Ninguno' ? '#ACF980A8' : '#EC7063';
                } else {
                    $color = $piece->error == 'Ninguno' ? '#ACF980A8' : '#EC7063';
                }
                $nPiece = $piece->n_pieza ? $piece->n_pieza : $piece->n_juego;
                $releasedPiece = Pieza::query()->where('id_clase', $meta->id_clase)->where('proceso', $meta->proceso)->where('n_pieza', $nPiece)->first();
                if ($releasedPiece) { //Verificar si la pieza esta inspeccionada (sin liberación, liberada, rechazada)
                    $color = match ($releasedPiece->liberacion) {
                        0 => $color, //Sin liberación (mantiene color basado en error)
                        1 => '#79BFED', // Liberada - Azul
                        2 => '#FF6B6B', // Rechazada - Rojo
                        3 => '#90EE90', // Buena sin liberación - Verde
                        4 => '#DDA0DD', // Mala sin liberación - Morado
                        5 => '#FFD700', // Incompleto - Amarillo
                        default => $color
                    };
                }
                $machinedPieces[$key] = [
                    'piece' => $piece,
                    'color' => $color,
                ];
            }

            return $machinedPieces;
        }

        return null;
    }

    /**
     * Resuelve el nombre display exacto del proceso anterior (preservando subprocesos como Operacion Equipo_1/2 operacion).
     */
    public function resolvePreviousProcessName(Clase $class, string $processName): ?string
    {
        $rawPrevious = $this->get_previousProcess($class, $processName);
        if ($rawPrevious === null || $rawPrevious === '') {
            return null;
        }

        $previousProcess = $this->convertProcessToString($rawPrevious);
        if ($previousProcess === 'operacionEquipo' || $previousProcess === 'Operacion Equipo') {
            return 'Operacion Equipo_2 operacion';
        }

        return $previousProcess;
    }

    /**
     * Determina si un proceso registra piezas por juego completo (J) o por mitades (M/H).
     */
    public function isWholeGameProcess(string $processName, ?Clase $class = null): bool
    {
        $processForCheck = str_contains($processName, 'Operacion Equipo') ? 'Operacion Equipo' : $processName;

        if ($processForCheck === 'Operacion Equipo') {
            return !$this->isCandadoClass($class);
        }

        if ($processForCheck === 'Soldadura PTA') {
            $displayClass = $class ? ($class->getBaseType() ?: $class->nombre) : '';

            return $displayClass !== '' && in_array(strtoupper($displayClass), ['OBTURADOR', 'FONDO'], true);
        }

        if (CatalogoProceso::isCustomProcess($processForCheck)) {
            return true;
        }

        return in_array($processForCheck, [
            'Barreno Maniobra',
            'Soldadura',
            'Rectificado',
            'Asentado',
            'Barreno Profundidad',
            'Palomas',
            'Rebajes',
            'Grabado',
            'Embudo CM',
        ], true);
    }

    /**
     * Indica si Copiado debe usar la compuerta dual (Barreno Profundidad + Cavidades) según los procesos activos de la clase.
     */
    public function isCopiadoDualGatewayActive(Clase $class): bool
    {
        $orderedKeys = $this->resolveOrderedProcessKeys($class);

        return in_array('barreno_profundidad', $orderedKeys, true) && in_array('cavidades', $orderedKeys, true);
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processName
     */
    public function get_previousProcess($class, $processName)
    {
        $processString = str_contains($processName, 'Operacion Equipo') ? $this->getSub_Process($processName, 0) : $processName;
        $process = $this->get_processNameDB($processString);

        //Establecer el orden de los procesos (usando catálogo normalizado + configuración activa)
        $processesInOrder = $this->resolveOrderedProcessKeys($class);

        //Obtener el proceso anterior al actual
        $positionActualProcess = array_search($process, $processesInOrder);

        if ($positionActualProcess === false) {
            return null;
        }

        $previousProcess = $positionActualProcess !== 0 ? $processesInOrder[$positionActualProcess - 1] : null;

        if ($process == 'operacionEquipo') {
            $subOperation = $this->getSub_Process($processName, 1);
            if ($subOperation !== null && str_starts_with((string) $subOperation, '2')) {
                return 'Operacion Equipo_1 operacion';
            }

            return $previousProcess;
        }

        // Procesos paralelos (en cualquier orden de catálogo): ambos miran al proceso previo común
        $parallelPairs = [
            ['barreno_profundidad', 'cavidades'],
            ['soldadura', 'soldaduraPTA'],
            ['desbaste_exterior', 'revision_laterales'],
        ];
        foreach ($parallelPairs as [$procA, $procB]) {
            if (($process === $procA && $previousProcess === $procB) || ($process === $procB && $previousProcess === $procA)) {
                return $positionActualProcess >= 2 ? $processesInOrder[$positionActualProcess - 2] : null;
            }
        }

        return $previousProcess;
    }

    /**
     * @param  mixed  $processName
     */
    public function get_processNameDB($processName)
    {
        $normalizedProcess = str_contains((string) $processName, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $processName;

        $catProc = CatalogoProceso::resolveByNameOrKey($normalizedProcess);
        if ($catProc) {
            return $catProc->clave_columna;
        }

        $process = match ($normalizedProcess) {
            'Cepillado' => 'cepillado',
            'Desbaste Exterior' => 'desbaste_exterior',
            'Revision Laterales' => 'revision_laterales',
            'Primera Operacion' => 'pOperacion',
            'Barreno Maniobra' => 'barreno_maniobra',
            'Segunda Operacion' => 'sOperacion',
            'Rectificado' => 'rectificado',
            'Asentado' => 'asentado',
            'Calificado' => 'calificado',
            'Acabado Bombillo' => 'acabadoBombillo',
            'Acabado Molde' => 'acabadoMolde',
            'Barreno Profundidad' => 'barreno_profundidad',
            'Cavidades' => 'cavidades',
            'Copiado' => 'copiado',
            'Off Set' => 'offSet',
            'Palomas' => 'palomas',
            'Rebajes' => 'rebajes',
            'Grabado' => 'grabado',
            'Operacion Equipo' => 'operacionEquipo',
            'Embudo CM' => 'embudoCM',
            'Soldadura' => 'soldadura',
            'Soldadura PTA' => 'soldaduraPTA',
            'Primera Operacion Cabeza Soplo' => 'primeraOperacionCabezaSoplo',
            'Segunda Operacion Cabeza Soplo' => 'segundaOperacionCabezaSoplo',
            default => str_replace(' ', '_', strtolower((string) $processName)),
        };

        return $process;
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $previousProcess
     * @param  mixed  $class
     */
    public function getRemainingPieces_LateralesOrDesbaste($process, $previousProcess, $class)
    {
        $remainingPieces = 0;
        $totalGood = 0;
        $availableAssemblies = [];

        // Precargar piezas generales para evitar consultas N+1 en el bucle
        $generalPieces = Pieza::query()
            ->select(['id', 'id_ot', 'id_clase', 'n_pieza', 'proceso', 'liberacion', 'error', 'id_operador'])
            ->where('id_clase', '=', $class->id, 'and')
            ->get()
            ->groupBy('proceso');

        // Obtener las piezas maquinadas de Desbaste y Revision Laterales y oragizarlas en arrays como buenas y malas
        $assembliesProcesses = [
            'Desbaste Exterior' => ['good' => [], 'bad' => [], 'incomplete' => []],
            'Revision Laterales' => ['good' => [], 'bad' => [], 'incomplete' => []],
        ];
        foreach ($assembliesProcesses as $processName => $assemblies) {
            // Obtener el id del proceso anterior
            $id_process = str_replace(' ', '_', $processName) . '_' . $class->nombre . '_' . $class->id_ot;
            $modelProcess = $this->get_ModelProcess($processName, $class);
            $processDB = $modelProcess::query()->where('id_proceso', '=', $id_process, 'and')->first();

            $countedAssemblies = []; // Array para almacenar los juegos que ya han pasado
            if ($processDB) {
                // Obtener las piezas maquinadas en el proceso
                $modelPiecesProcess = $this->get_ModelProcessPieces($processName, $class);
                $pieces = $modelPiecesProcess::query()->where('id_proceso', '=', $processDB->id, 'and')->where('estado', '=', 2, 'and')->get();
                if (count($pieces) > 0) {
                    foreach ($pieces as $piece) {
                        if (!in_array($piece->n_juego, $countedAssemblies)) { // Si el juego aun no ha sido contado
                            array_push($countedAssemblies, $piece->n_juego); // Contar el juego
                            // Obtener las mitades de ese juego
                            $halfPieces = $modelPiecesProcess::query()->where('n_juego', '=', $piece->n_juego, 'and')->where('id_proceso', '=', $processDB->id, 'and')->get();
                            // Verificar si el juego esta completo
                            if ($halfPieces->count() > 1) { // Si el juego esta completo
                                $correct = false;
                                foreach ($halfPieces as $halfPiece) {
                                    // Verificar si la pieza ya esta maquinada
                                    $half = $generalPieces->get($processName)?->firstWhere('n_pieza', $halfPiece->n_pieza);
                                    if ($half) { // Si esta maquinada
                                        $releasedPiece = $this->verifyPiece($half);
                                        if ($releasedPiece) { // Verificar si la mitad esta correcta
                                            $correct = true;
                                        } else {
                                            $correct = false;
                                            array_push($assembliesProcesses[$processName]['bad'], $piece->n_juego);
                                            break;
                                        }
                                    } else {
                                        $correct = false;
                                        array_push($assembliesProcesses[$processName]['incomplete'], $piece->n_juego);
                                        break;
                                    }
                                }
                                if ($correct) { // Si las dos piezas estan correctas y maquinadas
                                    array_push($assembliesProcesses[$processName]['good'], $piece->n_juego);
                                }
                            } else {
                                array_push($assembliesProcesses[$processName]['incomplete'], $piece->n_juego);
                            }
                        }
                    }
                }
            }
        }

        // Filtrar los juegos que pasan al siguiente proceso, unicamente pasan los que estan buenos en ambos procesos o los que en un proceso estan bien y en el otro aun no se han registrado
        $goodAssemblies = [];
        foreach ($assembliesProcesses as $processName => $assemblies) {
            $reverseProcess = $processName == 'Desbaste Exterior' ? 'Revision Laterales' : 'Desbaste Exterior';
            foreach ($assembliesProcesses[$processName]['good'] as $goodAssembly) {
                if (!in_array($goodAssembly, $goodAssemblies)) {
                    if (!in_array($goodAssembly, $assembliesProcesses[$reverseProcess]['bad']) && !in_array($goodAssembly, $assembliesProcesses[$reverseProcess]['incomplete'])) {
                        array_push($goodAssemblies, $goodAssembly);
                    }
                }
            }
        }

        $totalGood = count($goodAssemblies);

        //Filtrar los juegos que pasaron y los que se encuentran registrados en el proceso actual
        [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($process, $class); //Obtener las piezas maquinadas en el proceso actual
        foreach ($goodAssemblies as $assembly) {
            if (!in_array($assembly, $occupiedAssemblies)) {
                $remainingPieces++;
                array_push($availableAssemblies, $assembly);
            } else { // Si el juego ya esta ocupado en el proceso actual pero no ha sido maquinado
                if ($this->isWholeGameProcess((string) $process, $class)) {
                    if (!in_array($assembly, $machinedPieces)) {
                        $remainingPieces += 1;
                    }
                } else {
                    for ($i = 1; $i <= 2; $i++) {
                        $halfPiece = substr($assembly, 0, -1) . ($i == 1 ? 'H' : 'M');
                        if (!in_array($halfPiece, $machinedPieces)) {
                            $remainingPieces += 0.5;
                        }
                    }
                }
            }
        }

        return [$availableAssemblies, $remainingPieces, $totalGood];
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $previousProcess
     * @param  mixed  $class
     */
    public function get_RemainingPieces($process, $previousProcess, $class)
    {
        // Normalize sub-process names for assembly-type checks
        // "Operacion Equipo_1 operacion" / "Operacion Equipo_2 operacion" → "Operacion Equipo"
        $preProcessString = ($previousProcess !== null && str_contains($previousProcess, 'Operacion Equipo')) ? 'Operacion Equipo' : $previousProcess;
        $remainingPieces = 0;
        $totalGood = 0;
        $availableAssemblies = [];
        if ($previousProcess != null) {
            //Obtener las piezas maquinadas que esten correctas o liberadas del proceso anterior
            //Obtener el id del proceso anterior

            $modelPreProcess = $this->get_ModelProcess($preProcessString, $class);
            $modelPiecesPreProcess = $this->get_ModelProcessPieces($preProcessString, $class);
            if (!$modelPreProcess || !$modelPiecesPreProcess) {
                return [$availableAssemblies, $remainingPieces, $totalGood];
            }
            $stringPreProcess = str_replace(' ', '_', $previousProcess);
            $stringPreProcess = $stringPreProcess . '_' . $class->nombre . '_' . $class->id_ot; // Obtener el registro de la tabla del proceso anterior
            $preProcessDB = $modelPreProcess::query()->where('id_proceso', '=', $stringPreProcess, 'and')->first();
            if ($preProcessDB) {
                //Obtener las piezas maquinadas en el proceso anterior
                $prePieces = $modelPiecesPreProcess::query()->where('id_proceso', '=', $preProcessDB->id, 'and')->where('estado', '=', 2, 'and')->get();
                if ($prePieces->isNotEmpty()) {
                    [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($process, $class); //Obtener las piezas maquinadas en el proceso actual

                    // Pre-fetch all general pieces for this OT and class to avoid N+1 in the loop
                    $generalPieces = Pieza::query()
                        ->select(['id', 'id_ot', 'id_clase', 'n_pieza', 'proceso', 'liberacion', 'error', 'id_operador'])
                        ->where('id_clase', '=', $class->id, 'and')
                        ->get()
                        ->groupBy('proceso');

                    $countedAssemblies = [];
                    // Piece assembly cache
                    $assembliesByGame = $prePieces->groupBy('n_juego');

                    //Guardar en un array los juegos restantes de la piezas del proceso anterior
                    foreach ($prePieces as $prePiece) {
                        // Skip if already counted
                        if (in_array($prePiece->n_juego, $countedAssemblies)) {
                            continue;
                        }

                        $assembly = $assembliesByGame->get($prePiece->n_juego);
                        array_push($countedAssemblies, $prePiece->n_juego);
                        $status = 0;
                        $correct = 0;
                        $isGoodInPrevious = false;

                        if ($assembly->count() > 1) { //Si el juego tiene dos mitades
                            foreach ($assembly as $piece) {
                                // Optimized lookup via pre-fetched collection
                                $generalPiece = $generalPieces->get($previousProcess)?->where('n_pieza', $piece->n_pieza)->first();
                                $releasedPiece = $this->verifyPiece($generalPiece);

                                if ($releasedPiece) { // Si la pieza esta correcta o liberada en el proceso anterior
                                    if ($process == 'Revision Laterales' || $process == 'Desbaste Exterior') {
                                        // Verificar si la pieza ha sido registrada en el proceso intermedio
                                        $intermediateProcess = $process == 'Revision Laterales' ? 'Desbaste Exterior' : 'Revision Laterales';
                                        $id_process_int = str_replace(' ', '_', $intermediateProcess) . '_' . $class->nombre . '_' . $class->id_ot;
                                        $processIntermediateDB = $this->get_ModelProcess($intermediateProcess, $class)::query()->where('id_proceso', $id_process_int)->first();

                                        if ($processIntermediateDB) {
                                            $pieceIntermedio = $this->get_ModelProcessPieces($intermediateProcess, $class)::query()->where('n_pieza', $piece->n_pieza)->where('id_proceso', $processIntermediateDB->id)->first();
                                            if ($pieceIntermedio) {
                                                if ($pieceIntermedio->estado == 2) { // Si la pieza esta registrada y maquinada en el proceso intermedio
                                                    $generalPieceInt = $generalPieces->get($intermediateProcess)?->where('n_pieza', $pieceIntermedio->n_pieza)->first();
                                                    if ($this->verifyPiece($generalPieceInt)) {
                                                        $status += 1;
                                                        $correct += 1;
                                                    }
                                                } elseif ($pieceIntermedio->estado == 0) {
                                                    $status += 1;
                                                }
                                            } else {
                                                $status += 1;
                                                $correct += 1;
                                            }
                                        } else {
                                            $status += 1;
                                            $correct += 1;
                                        }
                                    } else {
                                        $status += 1;
                                        $correct += 1;
                                    }
                                }
                            }
                            if ($status > 1 && ($correct == 0 || $correct > 1)) { //Si las dos piezas estan correctas o liberadas contar el juego
                                $isGoodInPrevious = true;
                            }
                        } else { // Si el juego es completo
                            // Verificar si la pieza esta correcta
                            $generalPiece = $generalPieces->get($previousProcess)?->where('n_pieza', $assembly[0]->n_juego)->first();
                            if ($this->verifyPiece($generalPiece)) {
                                $isGoodInPrevious = true;
                            }
                        }

                        if ($isGoodInPrevious) {
                            $totalGood++;
                            if (!in_array($prePiece->n_juego, $occupiedAssemblies)) {
                                $remainingPieces++;
                                array_push($availableAssemblies, $prePiece->n_juego);
                            } else {
                                if ($this->isWholeGameProcess((string) $process, $class)) {
                                    if (!in_array($prePiece->n_juego, $machinedPieces)) {
                                        $remainingPieces += 1;
                                    }
                                } else {
                                    for ($i = 1; $i <= 2; $i++) {
                                        $halfPiece = substr($prePiece->n_juego, 0, -1) . ($i == 1 ? 'H' : 'M');
                                        if (!in_array($halfPiece, $machinedPieces)) {
                                            $remainingPieces += 0.5;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        } else {
            // Obtener las piezas con consignación (o pedido base si piezas es 0 o nulo)
            $consignamentPieces = ($class->piezas > 0) ? $class->piezas : ($class->pedido ?: 1);
            [$occupiedAssemblies, $machinedPieces] = $this->get_machinedPieces($process, $class); //Obtener las piezas maquinadas

            //Calcular las piezas restantes
            $remainingPieces = $consignamentPieces;
            $totalGood = $consignamentPieces;
            $uniqueMachined = array_values(array_unique($machinedPieces));
            if (count($uniqueMachined) > 0) {
                $letterPiece = substr($uniqueMachined[0], -1);
                foreach ($uniqueMachined as $piece) {
                    if ($letterPiece != 'J') {
                        $remainingPieces = $remainingPieces - 0.5; //Si las piezas se registran por mitad restar .5
                    } else {
                        $remainingPieces = $remainingPieces - 1; //Si las piezas se registran completas restar 1
                    }
                }
                $remainingPieces = max(0, $remainingPieces);
            }

            //Filtrar las piezas disponibles en los procesos quitando las piezas maquinadas
            for ($i = 1; $i <= $consignamentPieces; $i++) {
                $n_juego_string = $i . 'J';
                if (!in_array($n_juego_string, $occupiedAssemblies)) {
                    array_push($availableAssemblies, $n_juego_string);
                }
            }
        }

        return [$availableAssemblies, $remainingPieces, $totalGood];
    }

    /**
     * @param  mixed  $processName
     * @param  mixed  $class
     */
    public function get_machinedPieces($processName, $class)
    {
        $processString = str_contains($processName, 'Operacion Equipo') ? $this->getSub_Process($processName, 0) : $processName;
        // Obtener el modelo del proceso
        $modelProcess = $this->get_ModelProcess($processString, $class);
        $modelPiecesProcess = $this->get_ModelProcessPieces($processString, $class);
        if (!$modelProcess || !$modelPiecesProcess) {
            return [[], []];
        }
        $id_process_string = str_replace(' ', '_', $processName) . '_' . $class->nombre . '_' . $class->id_ot;
        $processDB = $modelProcess::query()->where('id_proceso', '=', $id_process_string, 'and')->first();

        //Si el proceso no existe crearlo para retornar las piezas
        if (!$processDB) {
            // Guard: "Operacion Equipo" without a sub-process number cannot be inserted
            // (operacion column would be empty). Return empty arrays instead.
            if ($processString == 'Operacion Equipo' && !str_contains($processName, 'operacion')) {
                return [[], []];
            }
            $processDB = new $modelProcess();
            $processDB->id_proceso = $id_process_string;
            $processDB->id_ot = $class->id_ot;
            if ($processString == 'Operacion Equipo') {
                $processDB->id_clase = $class->id;
                $noOperation = explode(' ', $this->getSub_Process($processName, 1));
                $processDB->operacion = $noOperation[0];
            } elseif ($modelProcess === ProcesoGenerico::class) {
                $processDB->id_clase = $class->id;
                $processDB->catalogo_proceso_id = CatalogoProceso::resolveByNameOrKey($processString)?->id;
            }
            $processDB->save();
        }

        // Obtener las piezas maquinadas en el proceso correspondiente
        $machinedPiecesInProcess = $modelPiecesProcess::query()->where('id_proceso', '=', $processDB->id, 'and')->where('estado', '=', 2, 'and')->get();

        //Insertar los juegos maquinados en un array
        $machinedPieces = [];
        foreach ($machinedPiecesInProcess as $piece) {
            if ($piece->n_pieza) {
                array_push($machinedPieces, $piece->n_pieza);
            } else {
                array_push($machinedPieces, $piece->n_juego);
            }
        }
        // Pre-cargar IDs de metas con máquina activa actualmente para filtrar piezas huérfanas
        $activeMachineMetaIds = Maquinas::query()->pluck('id_meta')->filter()->toArray();

        //Obtener las piezas ocupadas en el proceso correspondiente
        $occupiedPieces = $modelPiecesProcess::query()->where('id_proceso', '=', $processDB->id, 'and')->whereIn('estado', [1, 2], 'and', false)->get();

        // Juegos que ya tienen al menos una mitad maquinada (estado = 2)
        $gamesWithFinishedHalf = [];
        foreach ($machinedPiecesInProcess as $finishedPiece) {
            if (!empty($finishedPiece->n_juego)) {
                $gamesWithFinishedHalf[$finishedPiece->n_juego] = true;
            }
        }

        //Insertar los juegos ocupados en un array
        $occupiedAssemblies = [];
        foreach ($occupiedPieces as $piece) {
            // Si la pieza está en estado 1 (ocupada/reservada), pero su meta ya no tiene máquina activa (es huérfana)
            if ($piece->estado == 1 && $piece->id_meta && !in_array($piece->id_meta, $activeMachineMetaIds)) {
                // Evitar eliminar reservas creadas hace segundos por otra transacción concurrente en curso
                $isOlderThanGraceWindow = !$piece->created_at || $piece->created_at->lt(now()->subSeconds(10));

                // Si la otra mitad del mismo juego ya fue maquinada (estado = 2), NO borrar la mitad pendiente:
                // liberarla a estado = 0 para que otro operador pueda completarla y el juego pase al siguiente proceso.
                if ($isOlderThanGraceWindow && !empty($piece->n_juego) && isset($gamesWithFinishedHalf[$piece->n_juego])) {
                    $piece->estado = 0;
                    $piece->save();

                    continue;
                }

                // En procesos iniciales (ej. Cepillado) sin mediciones capturadas y sin otra mitad terminada, eliminar el registro fantasma para liberar el juego
                if ($processString === 'Cepillado' && $isOlderThanGraceWindow && empty($piece->radiof_mordaza) && empty($piece->radiof_mayor)) {
                    $piece->delete();

                    continue;
                }

                // Si la máquina ya fue liberada (fuera de ventana de gracia), no bloquear el juego a nuevos operadores
                if ($isOlderThanGraceWindow) {
                    continue;
                }
            }

            if (!in_array($piece->n_juego, $occupiedAssemblies)) {
                $occupiedAssemblies[] = $piece->n_juego;
            }
        }

        return [$occupiedAssemblies, $machinedPieces];
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     * @return class-string<\Illuminate\Database\Eloquent\Model>|null
     */
    public function get_ModelProcess($process, $class = null): ?string
    {
        $normalizedProcess = str_contains((string) $process, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $process;

        if (CatalogoProceso::isCustomProcess($normalizedProcess)) {
            return ProcesoGenerico::class;
        }

        $modelProcess = match ($normalizedProcess) {
            'Cepillado' => 'Cepillado',
            'Desbaste Exterior' => 'DesbasteExterior',
            'Revision Laterales' => 'RevLaterales',
            'Primera Operacion' => 'PrimeraOpeSoldadura',
            'Barreno Maniobra' => 'BarrenoManiobra',
            'Segunda Operacion' => 'SegundaOpeSoldadura',
            'Rectificado' => 'Rectificado',
            'Asentado' => 'Asentado',
            'Calificado' => 'revCalificado',
            'Acabado Bombillo' => 'AcabadoBombilo',
            'Acabado Molde' => 'AcabadoMolde',
            'Barreno Profundidad' => 'BarrenoProfundidad',
            'Cavidades' => 'Cavidades',
            'Copiado' => 'Copiado',
            'Off Set' => 'OffSet',
            'Palomas' => 'Palomas',
            'Rebajes' => 'Rebajes',
            'Grabado' => 'Grabado',
            'Operacion Equipo' => $this->isCandadoClass($class) ? 'CandadoObturador' : 'PySOpeSoldadura',
            'Embudo CM' => 'EmbudoCM',
            'Soldadura' => 'Soldadura',
            'Soldadura PTA' => 'SoldaduraPTA',
            'Primera Operacion Cabeza Soplo' => 'PrimeraOperacionCabezaSoplo',
            'Segunda Operacion Cabeza Soplo' => 'SegundaOperacionCabezaSoplo',
            'Candado Obturador' => 'CandadoObturador',
            default => null,
        };

        if (!$modelProcess) {
            return null;
        }

        $fqcn = "App\\Models\\" . $modelProcess;

        return class_exists($fqcn) ? $fqcn : null;
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     * @return array{0: class-string<\Illuminate\Database\Eloquent\Model>|null, 1: class-string<\Illuminate\Database\Eloquent\Model>|null}
     */
    public function getModelProcessCNominal_Tolerance($process, $class = null): array
    {
        $normalizedProcess = str_contains((string) $process, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $process;

        $cNominal = match ($normalizedProcess) {
            'Cepillado' => 'Cepillado_cnominal',
            'Desbaste Exterior' => 'Desbaste_cnominal',
            'Revision Laterales' => 'RevLaterales_cnominal',
            'Primera Operacion' => 'PrimeraOpeSoldadura_cnominal',
            'Barreno Maniobra' => 'BarrenoManiobra_cnominal',
            'Segunda Operacion' => 'SegundaOpeSoldadura_cnominal',
            'Calificado' => 'revCalificado_cnominal',
            'Acabado Bombillo' => 'AcabadoBombilo_cnominal',
            'Acabado Molde' => 'AcabadoMolde_cnominal',
            'Barreno Profundidad' => 'BarrenoProfundidad_cnominal',
            'Cavidades' => 'Cavidades_cnominal',
            'Copiado' => 'Copiado_cnominal',
            'Off Set' => 'OffSet_cnominal',
            'Palomas' => 'Palomas_cnominal',
            'Rebajes' => 'Rebajes_cnominal',
            'Grabado' => 'Grabado_cnominal',
            'Operacion Equipo' => $this->isCandadoClass($class) ? 'CandadoObturador_cnominal' : 'PySOpeSoldadura_cnominal',
            'Embudo CM' => 'EmbudoCM_cnominal',
            'Primera Operacion Cabeza Soplo' => 'PrimeraOperacionCabezaSoplo_cnominal',
            'Segunda Operacion Cabeza Soplo' => 'SegundaOperacionCabezaSoplo_cnominal',
            'Candado Obturador' => 'CandadoObturador_cnominal',
            default => null,
        };
        $cNominal = $cNominal ? "App\\Models\\" . $cNominal : null;

        $tolerance = match ($normalizedProcess) {
            'Cepillado' => 'Cepillado_tolerancia',
            'Desbaste Exterior' => 'Desbaste_tolerancia',
            'Revision Laterales' => 'RevLaterales_tolerancia',
            'Primera Operacion' => 'PrimeraOpeSoldadura_tolerancia',
            'Barreno Maniobra' => 'BarrenoManiobra_tolerancia',
            'Segunda Operacion' => 'SegundaOpeSoldadura_tolerancia',
            'Calificado' => 'revCalificado_tolerancia',
            'Acabado Bombillo' => 'AcabadoBombilo_tolerancia',
            'Acabado Molde' => 'AcabadoMolde_tolerancia',
            'Barreno Profundidad' => 'BarrenoProfundidad_tolerancia',
            'Cavidades' => 'Cavidades_tolerancia',
            'Copiado' => 'Copiado_tolerancia',
            'Off Set' => 'OffSet_tolerancia',
            'Palomas' => 'Palomas_tolerancia',
            'Rebajes' => 'Rebajes_tolerancia',
            'Grabado' => 'Grabado_tolerancia',
            'Operacion Equipo' => $this->isCandadoClass($class) ? 'CandadoObturador_tolerancia' : 'PySOpeSoldadura_tolerancia',
            'Embudo CM' => 'EmbudoCM_tolerancias',
            'Primera Operacion Cabeza Soplo' => 'PrimeraOperacionCabezaSoplo_tolerancia',
            'Segunda Operacion Cabeza Soplo' => 'SegundaOperacionCabezaSoplo_tolerancia',
            'Candado Obturador' => 'CandadoObturador_tolerancia',
            default => null,
        };
        $tolerance = $tolerance ? "App\\Models\\" . $tolerance : null;

        return [$cNominal, $tolerance];
    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     * @return class-string<\Illuminate\Database\Eloquent\Model>|null
     */
    public function get_ModelProcessPieces($process, $class = null): ?string
    {
        $normalizedProcess = str_contains((string) $process, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $process;

        if (CatalogoProceso::isCustomProcess($normalizedProcess)) {
            return ProcesoGenerico_pza::class;
        }

        $modelProcess = match ($normalizedProcess) {
            'Cepillado' => 'Pza_cepillado',
            'Desbaste Exterior' => 'Desbaste_pza',
            'Revision Laterales' => 'RevLaterales_pza',
            'Primera Operacion' => 'PrimeraOpeSoldadura_pza',
            'Barreno Maniobra' => 'BarrenoManiobra_pza',
            'Segunda Operacion' => 'SegundaOpeSoldadura_pza',
            'Rectificado' => 'Rectificado_pza',
            'Asentado' => 'Asentado_pza',
            'Calificado' => 'revCalificado_pza',
            'Acabado Bombillo' => 'AcabadoBombilo_pza',
            'Acabado Molde' => 'AcabadoMolde_pza',
            'Barreno Profundidad' => 'BarrenoProfundidad_pza',
            'Cavidades' => 'Cavidades_pza',
            'Copiado' => 'Copiado_pza',
            'Off Set' => 'OffSet_pza',
            'Palomas' => 'Palomas_pza',
            'Rebajes' => 'Rebajes_pza',
            // 'Grabado' => "Grabado_pza", // No existe, crearlo
            'Operacion Equipo' => $this->isCandadoClass($class) ? 'CandadoObturador_pza' : 'PySOpeSoldadura_pza',
            'Embudo CM' => 'EmbudoCM_pza',
            'Soldadura' => 'Soldadura_pza',
            'Soldadura PTA' => 'SoldaduraPTA_pza',
            'Primera Operacion Cabeza Soplo' => 'PrimeraOperacionCabezaSoplo_pza',
            'Segunda Operacion Cabeza Soplo' => 'SegundaOperacionCabezaSoplo_pza',
            'Candado Obturador' => 'CandadoObturador_pza',
            default => null,
        };

        if (!$modelProcess) {
            return null;
        }

        $fqcn = "App\\Models\\" . $modelProcess;

        return class_exists($fqcn) ? $fqcn : null;
    }

    /**
     * @param  mixed  $h_inicio
     * @param  mixed  $h_termino
     */
    public function calculateHrs($h_inicio, $h_termino) //Función para calcular las horas trabajadas.
    {
        $carbon1 = Carbon::parse($h_inicio);
        $carbon2 = Carbon::parse($h_termino);

        // Si la hora de termino es menor o igual a la hora de inicio, se le suma un día a la hora de termino
        if ($carbon2 <= $carbon1) {
            $carbon2->addDay();
        }

        //Calcular la diferencia entre las horas en minutos
        $diferencia = $carbon1->diffInMinutes($carbon2);
        if ($diferencia > 480) {
            $diferencia = $diferencia - 90; //Si la diferencia es mayor a 8 horas, se le resta media hora de limpieza y una hora de comida
        } else {
            $diferencia = $diferencia - 60; //Si la diferencia es menor o igual a 8 horas, se le resta media hora de limpieza y media hora de comida
        }

        return $diferencia; //Retorno las horas trabajadas.
    }

    /**
     * @param  mixed  &$meta
     * @param  mixed  $h_inicio
     * @param  mixed  $h_termino
     * @param  mixed  $class
     * @param  mixed  $machine
     */
    public function calculateMeta(&$meta, $h_inicio, $h_termino, $class, $machine) //Función para calcular la meta.
    {
        //Asignar tiempo estándar
        $tiempo = tiempoproduccion::query()->where('id_clase', $class->id)->where('proceso', $this->nameProcess($meta->proceso))->first();
        $meta->t_estandar = $tiempo->tiempo ?? 0;

        //Calcular las horas de trabajo de cada operador
        if ($tiempo) {
            $workHrs = $this->calculateHrs($h_inicio, $h_termino);
            $tiempo = $tiempo->tiempo != 0 ? round(($workHrs / $tiempo->tiempo)) : 0;
            $meta->meta = str_contains($machine, '_') ? $tiempo * 2 : $tiempo; //Asignar la meta calculada
        } else {
            $meta->meta = 0; //Si no se encuentra el tiempo, se asigna 0 a la meta
        }
        $meta->save();
    }

    /**
     * @param  mixed  $process
     */
    public function nameProcess($process)
    {
        $normalizedProcess = str_contains((string) $process, 'Operacion Equipo') ? 'Operacion Equipo' : (string) $process;

        $nameProcess = match ($normalizedProcess) {
            'Cepillado' => 'cepillado',
            'Desbaste Exterior' => 'desbaste',
            'Revision Laterales' => 'revLaterales',
            'Primera Operacion' => 'primeraOpeSoldadura',
            'Barreno Maniobra' => 'barrenoManiobra',
            'Segunda Operacion' => 'segundaOpeSoldadura',
            'Primera Operacion Cabeza Soplo' => 'primeraOperacionCabezaSoplo',
            'Segunda Operacion Cabeza Soplo' => 'segundaOperacionCabezaSoplo',
            'Rectificado' => 'rectificado',
            'Asentado' => 'asentado',
            'Calificado' => 'revCalificado',
            'Acabado Bombillo' => 'acabadoBombillo',
            'Acabado Molde' => 'acabadoMolde',
            'Barreno Profundidad' => 'barrenoProfundidad',
            'Cavidades' => 'cavidades',
            'Copiado' => 'copiado',
            'Off Set' => 'offset',
            'Palomas' => 'palomas',
            'Rebajes' => 'rebajes',
            'Grabado' => 'grabado',
            'Operacion Equipo' => 'operacionEquipo',
            'Operacion Equipo_1 operacion' => 'operacionEquipo',
            'Operacion Equipo_2 operacion' => 'operacionEquipo',
            'Embudo CM' => 'embudoCM',
            'Soldadura' => 'soldadura',
            'Soldadura PTA' => 'soldaduraPTA',
            default => str_replace(' ', '', strtolower((string) $process)),
        };

        return $nameProcess;
    }

    /**
     * @param  mixed  $process
     */
    public function convertProcessToString($process)
    {
        if ($process === null || $process === '') {
            return $process;
        }

        if (str_contains((string) $process, 'Operacion Equipo_')) {
            return (string) $process;
        }

        switch ($process) {
            case 'operacionEquipo':
                return 'Operacion Equipo';
            case 'cepillado':
                return 'Cepillado';
            case 'desbaste_exterior':
                return 'Desbaste Exterior';
            case 'revision_laterales':
                return 'Revision Laterales';
            case 'pOperacion':
                return 'Primera Operacion';
            case 'barreno_maniobra':
                return 'Barreno Maniobra';
            case 'sOperacion':
                return 'Segunda Operacion';
            case 'rectificado':
                return 'Rectificado';
            case 'asentado':
                return 'Asentado';
            case 'calificado':
                return 'Calificado';
            case 'acabadoBombillo':
                return 'Acabado Bombillo';
            case 'acabadoMolde':
                return 'Acabado Molde';
            case 'barreno_profundidad':
                return 'Barreno Profundidad';
            case 'primeraOperacionCabezaSoplo':
                return 'Primera Operacion Cabeza Soplo';
            case 'segundaOperacionCabezaSoplo':
                return 'Segunda Operacion Cabeza Soplo';
            case 'cavidades':
                return 'Cavidades';
            case 'copiado':
                return 'Copiado';
            case 'offSet':
                return 'Off Set';
            case 'palomas':
                return 'Palomas';
            case 'rebajes':
                return 'Rebajes';
            case 'grabado':
                return 'Grabado';
            case 'embudoCM':
                return 'Embudo CM';
            case 'soldadura':
                return 'Soldadura';
            case 'soldaduraPTA':
                return 'Soldadura PTA';
            default:
                $catProc = CatalogoProceso::resolveByNameOrKey($process);

                return $catProc ? $catProc->nombre_display : $process;
        }
    }

    /**
     * @param  string|null  $passwordEntered
     * @return User|false
     */
    public function validatePasswordQuality($passwordEntered)
    {
        if ($passwordEntered) {
            // Permitir Calidad Maquinados/Fundición (4, 8), Admin (1, 2), Master (1, 3) y Sistemas (10)
            $users = User::query()
                ->where('estatus', '=', 1, 'and')
                ->whereIn('perfil', [1, 2, 3, 4, 8, 10, '1', '2', '3', '4', '8', '10', '0'], 'and', false)
                ->get();
            foreach ($users as $user) {
                if (Hash::check($passwordEntered, $user->contrasena)) {
                    return $user; // Retornar el usuario de calidad
                }
            }
        }

        return false;
    }

    /**
     * Verificar contraseña de calidad y retornar datos de piezas para liberación
     */
    public function verifyQualityPassword(Request $request)
    {
        $password = $request->input('passwordQuality');
        $qualityUser = $this->validatePasswordQuality($password);

        if ($qualityUser) {
            $meta = Metas::query()->find($request->input('meta'));
            if (!$meta) {
                return response()->json([
                    'success' => false,
                    'message' => 'Meta no encontrada',
                ], 404);
            }

            // Obtener el modelo de piezas específico del proceso
            $processString = str_contains($meta->proceso, 'Operacion Equipo')
                ? $this->getSub_Process($meta->proceso, 0)
                : $meta->proceso;

            try {
                $class = Clase::query()->find($meta->id_clase);
                $modelPiecesProcess = $this->get_ModelProcessPieces($processString, $class);
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Proceso no soportado para liberación de calidad',
                ], 400);
            }

            // Obtener piezas del proceso específico filtradas por id_meta
            $processPieces = $modelPiecesProcess::query()->where('id_meta', $meta->id)
                ->where('estado', 2) // Solo piezas maquinadas
                ->orderBy('created_at', 'asc') // Ordenar por fecha de creación
                ->get();

            // Evitar múltiples registros por una misma pieza (ej. Soldadura PTA tiene 3 sub-records por pieza M/H)
            $processPieces = $processPieces->unique(function ($item) {
                return $item->n_pieza ?? $item->n_juego;
            })->values();

            // Obtener información de liberación de la tabla Pieza
            $piecesWithReleaseInfo = [];
            foreach ($processPieces as $processPiece) {
                $nPiece = $processPiece->n_pieza ?? $processPiece->n_juego;
                $releasedPiece = Pieza::query()->where('id_clase', $meta->id_clase)
                    ->where('proceso', $meta->proceso)
                    ->where('n_pieza', $nPiece)
                    ->first();

                // Determinar el error
                $error = 'Ninguno';
                if ($meta->proceso == 'Copiado') {
                    if ($processPiece->error_cilindrado !== 'Ninguno' || $processPiece->error_cavidades !== 'Ninguno') {
                        $error = trim($processPiece->error_cilindrado . ' ' . $processPiece->error_cavidades);
                    }
                } else {
                    $error = $releasedPiece ? $releasedPiece->error : ($processPiece->error ?? 'Ninguno');
                }

                $piecesWithReleaseInfo[] = [
                    'id' => $releasedPiece ? $releasedPiece->id : null,
                    'n_pieza' => $nPiece,
                    'proceso' => $meta->proceso,
                    'error' => $error,
                    'liberacion' => $releasedPiece ? $releasedPiece->liberacion : 0,
                    'comments' => $releasedPiece ? ($releasedPiece->observacion_liberacion ?? '') : '',
                    'operator' => $meta->id_usuario,
                    'operator_id' => $meta->id_usuario,
                    'created_at' => $processPiece->created_at,
                ];
            }

            // Agrupar piezas en juegos completos
            $completeSets = $this->groupPiecesIntoCompleteSets($piecesWithReleaseInfo);

            // Guardar el usuario de calidad en sesión para usarlo después
            session(['quality_user' => $qualityUser->matricula]);

            // Retornar JSON con los datos de los juegos completos
            return response()->json([
                'success' => true,
                'message' => 'Contraseña correcta. Acceso a liberación de piezas.',
                'pieces' => $completeSets,
                'qualityUser' => $qualityUser->nombre . ' ' . $qualityUser->a_paterno . ' ' . $qualityUser->a_materno,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Contraseña incorrecta. Solo personal de calidad puede acceder.',
        ], 200);
    }

    /**
     * Agrupar piezas en juegos completos (M + H = J)
     * Solo retorna juegos completos, ignora piezas sueltas
     *
     * @param  array  $pieces
     * @return array
     */
    private function groupPiecesIntoCompleteSets($pieces)
    {
        $completeSets = [];
        $processedIndices = [];

        for ($i = 0; $i < count($pieces); $i++) {
            // Saltar si ya fue procesada
            if (in_array($i, $processedIndices)) {
                continue;
            }

            $piece = $pieces[$i];
            $pieceNumber = $piece['n_pieza'];

            // Verificar si la pieza termina en M o H
            if (preg_match('/^(\d+)M$/', $pieceNumber, $matchM)) {
                // Buscar la pieza H correspondiente
                $baseNumber = $matchM[1];
                $hPieceIndex = null;

                for ($j = $i + 1; $j < count($pieces); $j++) {
                    if (in_array($j, $processedIndices)) {
                        continue;
                    }
                    if ($pieces[$j]['n_pieza'] === "{$baseNumber}H") {
                        $hPieceIndex = $j;
                        break;
                    }
                }

                if ($hPieceIndex !== null) {
                    // Encontramos ambas mitades, crear un juego
                    $completeSets[] = [
                        'displayName' => "{$baseNumber}J",
                        'isSet' => true,
                        'pieces' => [$piece, $pieces[$hPieceIndex]],
                    ];
                    $processedIndices[] = $i;
                    $processedIndices[] = $hPieceIndex;
                }
                // Si no hay H correspondiente, ignorar la pieza M (no se agrega)
            } elseif (preg_match('/^(\d+)H$/', $pieceNumber, $matchH)) {
                // Buscar la pieza M correspondiente
                $baseNumber = $matchH[1];
                $mPieceIndex = null;

                for ($j = $i + 1; $j < count($pieces); $j++) {
                    if (in_array($j, $processedIndices)) {
                        continue;
                    }
                    if ($pieces[$j]['n_pieza'] === "{$baseNumber}M") {
                        $mPieceIndex = $j;
                        break;
                    }
                }

                if ($mPieceIndex !== null) {
                    // Encontramos ambas mitades, crear un juego (M primero, H segundo)
                    $completeSets[] = [
                        'displayName' => "{$baseNumber}J",
                        'isSet' => true,
                        'pieces' => [$pieces[$mPieceIndex], $piece],
                    ];
                    $processedIndices[] = $i;
                    $processedIndices[] = $mPieceIndex;
                }
                // Si no hay M correspondiente, ignorar la pieza H (no se agrega)
            } else {
                // No es una pieza M o H, podría ser un juego completo (NJ)
                // En este caso, agregarlo como está
                if ($piece['id']) {
                    $completeSets[] = [
                        'displayName' => $pieceNumber,
                        'isSet' => false,
                        'pieces' => [$piece],
                    ];
                    $processedIndices[] = $i;
                }
            }
        }

        return $completeSets;
    }

    /**
     * Procesar la liberación de piezas
     */
    public function releasePieces(Request $request)
    {
        $meta = Metas::query()->find($request->input('meta'));
        if (!$meta) {
            return redirect()->back()->with('error', 'Meta no encontrada');
        }

        $qualityUserMatricula = session('quality_user');
        if (!$qualityUserMatricula) {
            return redirect()->back()->with('error', 'Sesión de calidad expirada. Por favor, vuelva a autenticarse.');
        }

        $pieces = $request->input('pieces', []);

        // Contadores para cada tipo de estado
        $statusCounts = [
            1 => 0, // Liberado
            2 => 0, // Rechazado
            3 => 0, // Buena sin liberación
            4 => 0, // Mala sin liberación
            5 => 0,  // Incompleto
        ];

        $statusPieceNumbers = [
            1 => [],
            2 => [],
            5 => [],
        ];

        foreach ($pieces as $pieceData) {
            // Verificar si es un juego completo (tiene múltiples IDs)
            $isSet = isset($pieceData['isSet']) && $pieceData['isSet'] == '1';
            $pieceIds = [];

            if ($isSet && isset($pieceData['ids'])) {
                // Es un juego completo, obtener todos los IDs
                $pieceIds = array_values($pieceData['ids']);
            } elseif (!empty($pieceData['id'])) {
                // Es una pieza individual (formato antiguo para compatibilidad)
                $pieceIds = [$pieceData['id']];
            } elseif (isset($pieceData['ids']) && is_array($pieceData['ids'])) {
                // Formato nuevo pero pieza individual
                $pieceIds = array_values($pieceData['ids']);
            }

            // Procesar cada pieza del grupo (o la pieza individual)
            if (!empty($pieceData['action']) && !empty($pieceIds)) {
                foreach ($pieceIds as $pieceId) {
                    $piece = Pieza::query()->find($pieceId);
                    if ($piece) {
                        $action = intval($pieceData['action']);
                        $comments = $pieceData['comments'] ?? '';

                        // Validar que el valor de acción esté en el rango permitido (1-5)
                        if ($action >= 1 && $action <= 5) {
                            // Actualizar el estado de liberación
                            $piece->liberacion = $action;
                            $piece->fecha_liberacion = now();
                            $piece->user_liberacion = $qualityUserMatricula;
                            $piece->observacion_liberacion = $comments;
                            $piece->save();

                            // Incrementar el contador correspondiente
                            $statusCounts[$action]++;

                            // Guardar el número de juego limpio (solo el número + J)
                            if (isset($statusPieceNumbers[$action])) {
                                $cleanNum = preg_replace('/[a-zA-Z]/', '', (string) $piece->n_pieza);
                                if ($cleanNum) {
                                    $statusPieceNumbers[$action][] = $cleanNum . 'J';
                                }
                            }
                        }
                    }
                }
            }
        }

        // Obtener el nombre del inspector de calidad
        $qualityUser = User::query()->where('matricula', $qualityUserMatricula)->first();
        $qualityName = $qualityUser ? "{$qualityUser->nombre} {$qualityUser->a_paterno}" : 'Inspector';

        // Limpiar la sesión de calidad
        session()->forget('quality_user');

        // Construir mensajes diferenciados
        $statusMessagesToast = [];
        $htmlLogPartsArr = [];

        $labelsToast = [1 => 'Liberadas', 2 => 'Rechazadas', 5 => 'Incompletas'];
        $labelsLog = [1 => 'registro de Liberación', 2 => 'registro de rechazos', 5 => 'registro de incompletas'];
        $colorsLog = [1 => '#2E86C1', 2 => '#C0392B', 5 => '#B7950B'];

        foreach ([1, 2, 5] as $status) {
            $count = $statusCounts[$status];
            if ($count > 0) {
                $unique = array_unique($statusPieceNumbers[$status]);
                sort($unique, SORT_NATURAL);
                $nums = implode(', ', $unique);

                // Mensaje para el Toast (Directo)
                $statusMessagesToast[] = "{$labelsToast[$status]}: {$count} [{$nums}]";

                // Mensaje para el Log (Narrativo + Colores)
                $labelLog = $labelsLog[$status];
                $colorLog = $colorsLog[$status];
                $htmlLogPartsArr[] = "{$labelLog} de los juegos <span style='color:{$colorLog}; font-weight:bold;'>[{$nums}]</span>";
            }
        }

        if (count($statusMessagesToast) > 0) {
            // --- CONSTRUCCIÓN DE MENSAJE SIMPLIFICADO PARA EL TOAST (OPERADOR) ---
            $actionsPerformed = [];
            if ($statusCounts[1] > 0) {
                $actionsPerformed[] = 'liberaciones';
            }
            if ($statusCounts[2] > 0) {
                $actionsPerformed[] = 'rechazos';
            }
            if ($statusCounts[5] > 0) {
                $actionsPerformed[] = 'registro de incompletos';
            }

            $actionsText = '';
            if (count($actionsPerformed) === 1) {
                $actionsText = $actionsPerformed[0];
            } elseif (count($actionsPerformed) === 2) {
                $actionsText = $actionsPerformed[0] . ' y ' . $actionsPerformed[1];
            } else {
                $lastAct = array_pop($actionsPerformed);
                $actionsText = implode(', ', $actionsPerformed) . ' y ' . $lastAct;
            }

            $message = "El inspector de calidad {$qualityName} realizó {$actionsText} correctamente.";

            // --- CONSTRUCCIÓN DE NARRATIVA DINÁMICA... (se mantiene igual para el Log)
            $activeResults = [];

            // 1. Lógica para LIBERADOS (AZUL)
            if (!empty($statusPieceNumbers[1])) {
                $unique = array_unique($statusPieceNumbers[1]);
                sort($unique, SORT_NATURAL);
                $nums = implode(', ', $unique);
                $isPlural = count($unique) > 1;
                $verb = $isPlural ? 'se liberaron los juegos' : 'se liberó el juego';
                $activeResults[] = "<span style='color:#2E86C1; font-weight:bold;'>{$verb} [{$nums}]</span>";
            }

            // 2. Lógica para RECHAZADOS (ROJO)
            if (!empty($statusPieceNumbers[2])) {
                $unique = array_unique($statusPieceNumbers[2]);
                sort($unique, SORT_NATURAL);
                $nums = implode(', ', $unique);
                $isPlural = count($unique) > 1;
                $verb = $isPlural ? "los juegos [{$nums}] fueron rechazados" : "el juego [{$nums}] fue rechazado";
                $activeResults[] = "<span style='color:#C0392B; font-weight:bold;'>{$verb}</span>";
            }

            // 3. Lógica para INCOMPLETOS (AMARILLO)
            if (!empty($statusPieceNumbers[5])) {
                $unique = array_unique($statusPieceNumbers[5]);
                sort($unique, SORT_NATURAL);
                $nums = implode(', ', $unique);
                $isPlural = count($unique) > 1;
                $verb = $isPlural ? "los juegos [{$nums}] quedaron registrados como incompletos" : "el juego [{$nums}] quedó registrado como incompleto";
                $activeResults[] = "<span style='color:#B7950B; font-weight:bold;'>{$verb}</span>";
            }

            // Construir el cuerpo de la oración con conectores naturales
            $introText = count($activeResults) > 1 ? 'los siguientes resultados' : 'el siguiente resultado';
            $narrative = '';

            // Construir el cuerpo de la oración con conectores naturales
            $introText = count($activeResults) > 1 ? 'los siguientes resultados' : 'el siguiente resultado';
            $narrative = '';

            if (count($activeResults) === 1) {
                $narrative = $activeResults[0];
            } elseif (count($activeResults) === 2) {
                $narrative = $activeResults[0] . ' mientras que ' . $activeResults[1];
            } else {
                $last = array_pop($activeResults);
                $narrative = implode(', ', $activeResults) . ' mientras que ' . $last;
            }

            // Obtener nombres descriptivos para los logs (en lugar de IDs)
            $otObj = Orden_trabajo::query()->with('moldura')->find($meta->id_ot);
            $otLabel = $otObj ? ($otObj->id . ($otObj->moldura ? ' - ' . $otObj->moldura->nombre : '')) : $meta->id_ot;

            $claseObj = Clase::query()->find($meta->id_clase);
            $classLabel = $claseObj ? $claseObj->nombre : $meta->id_clase;

            // Determinar la acción principal para el log
            $mainAction = 'Liberación por Calidad';
            if ($statusCounts[2] > 0 && $statusCounts[1] == 0) {
                $mainAction = 'Rechazo por Calidad';
            }

            // Recopilar todos los números de juegos/piezas afectados
            $allAffectedNums = [];
            foreach ([1, 2, 5] as $status) {
                if (!empty($statusPieceNumbers[$status])) {
                    $allAffectedNums = array_merge($allAffectedNums, $statusPieceNumbers[$status]);
                }
            }
            $cleanAffected = implode(', ', array_unique($allAffectedNums));

            // Obtener h_inicio del usuario (prioridad: inicio de solicitud de calidad -> inicio producción)
            $user = auth()->user();
            $h_inicio = $request->input('h_inicio_solicitud') ?: ($user->prod_start_at ? Carbon::parse($user->prod_start_at)->format('H:i:s') : 'N/A');
            $h_termino = now()->format('H:i:s');

            // --- LOG 1: CIERRE DE INTERFAZ (Abandono de Liberación) ---
            SystemLog::create([
                'user_matricula' => $qualityUserMatricula,
                'action' => 'Abandono de Liberación',
                'details' => "El inspector <b>{$qualityName}</b> finalizó el registro y cerró la interfaz de calidad.",
                'ot' => $otLabel,
                'clase' => $classLabel,
                'proceso' => $meta->proceso,
                'maquina' => $meta->maquina,
                'n_pieza' => $cleanAffected ?: 'N/A',
                'h_inicio' => $h_inicio,
                'h_termino' => $h_termino,
                'id_ot' => $meta->id_ot,
                'id_clase' => $meta->id_clase,
            ]);

            // --- LOG 2: RESULTADOS DE PRODUCCIÓN (Liberación o Rechazo) ---
            SystemLog::create([
                'user_matricula' => $qualityUserMatricula,
                'action' => $mainAction,
                'details' => "El inspector <b>{$qualityName}</b> finalizó la revisión de los juegos con {$introText}: {$narrative}.",
                'ot' => $otLabel,
                'clase' => $classLabel,
                'proceso' => $meta->proceso,
                'maquina' => $meta->maquina,
                'n_pieza' => $cleanAffected ?: 'N/A',
                'h_inicio' => $h_inicio,
                'h_termino' => $h_termino,
                'id_ot' => $meta->id_ot,
                'id_clase' => $meta->id_clase,
            ]);

        } else {
            $message = "El inspector de calidad {$qualityName} no realizó cambios en las piezas.";
        }

        return redirect()->route('showReportFormat', [
            'meta' => $meta->id,
            'process' => $meta->proceso,
            'edit' => 0,
        ])->with('success', $message);
    }

    /**
     * Obtener piezas para liberación (API endpoint)
     */
    public function getPiecesForRelease(Request $request)
    {
        $metaId = $request->input('meta');
        $meta = Metas::query()->find($metaId);

        if (!$meta) {
            return response()->json([
                'success' => false,
                'message' => 'Meta no encontrada',
            ], 404);
        }

        // Obtener las piezas del operador para esta meta
        $pieces = Pieza::query()->where('id_clase', $meta->id_clase)
            ->where('id_operador', $meta->id_usuario)
            ->where('proceso', $meta->proceso)
            ->get();

        return response()->json([
            'success' => true,
            'pieces' => $pieces,
        ]);
    }

    /**
     * @param  mixed  $class
     * @return array<string, array<string, mixed>>
     */
    public function getProcessHistory($class): array
    {
        $processes = [];
        $orderedProcesses = $this->setOrderedProcess($class);

        if ($orderedProcesses) {
            // ── OPTIMIZACIÓN: Pre-cargar piezas de la clase y usuarios para evitar 500+ queries N+1 ──
            $allPieces = Pieza::query()->where('id_clase', $class->id)->get()->groupBy('proceso');
            $usersCache = User::query()->select(['matricula', 'nombre', 'a_paterno', 'a_materno'])->get()->keyBy('matricula');

            $soldaduraIncluded = false;
            foreach ($orderedProcesses as $processName) {
                // Modificación para agrupar Soldadura y Soldadura PTA
                if ($processName == 'Soldadura' || $processName == 'Soldadura PTA') {
                    if ($soldaduraIncluded) {
                        continue;
                    }
                    $processNameKey = 'Soldadura y Soldadura PTA';
                    $soldaduraIncluded = true;
                } elseif ($processName == 'Operacion Equipo') {
                    // Split Operacion Equipo into its subprocesses
                    $subprocesses = ['Operacion Equipo_1 operacion', 'Operacion Equipo_2 operacion'];
                    foreach ($subprocesses as $subprocess) {
                        $processes[$subprocess] = [];
                        $piecesBadData = [];
                        $processes[$subprocess]['pieces'] = $this->getPieces($class, $subprocess, $piecesBadData, $allPieces, $usersCache);
                        $processes[$subprocess]['piecesBadData'] = $piecesBadData;
                    }

                    continue; // Skip the main "Operacion Equipo" key
                } else {
                    $processNameKey = $processName;
                }

                $processes[$processNameKey] = [];
                $piecesBadData = [];
                $processes[$processNameKey]['pieces'] = $this->getPieces($class, $processNameKey, $piecesBadData, $allPieces, $usersCache);
                $processes[$processNameKey]['piecesBadData'] = $piecesBadData;
            }
        }

        return $processes;
    }

    /**
     * Evalúa si una pieza individual está en estado válido/bueno según las reglas de proceso y liberación.
     *
     * @param  Pieza|null  $piece
     */
    private function evaluatePieceStatus($piece, string $pName): bool
    {
        if (!$piece) {
            return false;
        }

        $lib = (int) $piece->liberacion;
        $err = (string) ($piece->error ?? 'Ninguno');

        if ($pName === 'Soldadura PTA') {
            if (in_array($lib, [2, 4, 5], true)) {
                return false;
            }
            if (in_array($lib, [1, 3], true)) {
                return true;
            }

            return !in_array($err, ['Fundicion', 'Fundición'], true);
        }

        if (in_array($lib, [1, 3], true)) {
            return true;
        }

        return $lib === 0 && $err === 'Ninguno';
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processName
     * @param  mixed  &$piecesBadData
     * @param  mixed  $allPiecesCache
     * @param  mixed  $usersCache
     */
    public function getPieces($class, $processName, &$piecesBadData, $allPiecesCache = null, $usersCache = null)
    {
        $setStoredParts = [];
        $piecesArray = [];
        $piecesArray['good'] = [];
        $piecesArray['bad'] = [];
        $piecesArray['total'] = 0;

        $processNamesArray = $processName == 'Soldadura y Soldadura PTA' ? ['Soldadura', 'Soldadura PTA'] : [$processName];

        foreach ($processNamesArray as $pName) {
            $pieces = $allPiecesCache ? $allPiecesCache->get($pName, collect()) : Pieza::query()->where('proceso', $pName)->where('id_clase', $class->id)->get();
            $piecesIndex = $allPiecesCache ? $pieces->keyBy('n_pieza') : null;

            if (count($pieces) > 0) {
                foreach ($pieces as $piece) {
                    if (substr($piece->n_pieza, -1, 1) != 'J') {
                        $pares = true;
                        preg_match('/^\d+/', $piece->n_pieza, $noSet);
                        if (isset($noSet[0])) {
                            $noSet = $noSet[0];
                            $setKey = $pName . '_' . $noSet;
                            if (!in_array($setKey, $setStoredParts, true)) {
                                array_push($setStoredParts, $setKey);

                                $pFemale = $piecesIndex ? $piecesIndex->get($noSet . 'H') : Pieza::query()->where('n_pieza', $noSet . 'H')->where('id_clase', $class->id)->where('proceso', $pName)->first();
                                $pMale = $piecesIndex ? $piecesIndex->get($noSet . 'M') : Pieza::query()->where('n_pieza', $noSet . 'M')->where('id_clase', $class->id)->where('proceso', $pName)->first();

                                if ($pFemale && $pMale) {
                                    $fGood = $this->evaluatePieceStatus($pFemale, $pName);
                                    $mGood = $this->evaluatePieceStatus($pMale, $pName);

                                    if ($fGood && $mGood) {
                                        array_push($piecesArray['good'], $pFemale, $pMale);
                                    } else {
                                        array_push($piecesArray['bad'], $pFemale, $pMale);
                                        if (!$fGood) {
                                            $label = ($pFemale->error != 'Ninguno' && !((int) $pFemale->liberacion === 2 && $pFemale->error == 'Ninguno')) ? null : 'Rechazada';
                                            array_push($piecesBadData, $this->getBadPiecesData($pFemale, $label, '- - - ', $usersCache));
                                        }
                                        if (!$mGood) {
                                            $label = ($pMale->error != 'Ninguno' && !((int) $pMale->liberacion === 2 && $pMale->error == 'Ninguno')) ? null : 'Rechazada';
                                            array_push($piecesBadData, $this->getBadPiecesData($pMale, $label, '- - - ', $usersCache));
                                        }
                                    }
                                } else {
                                    $imcompletePiece = $pFemale ? $pFemale : $pMale;
                                    if ($imcompletePiece && in_array((int) $imcompletePiece->liberacion, [2, 4, 5], true)) {
                                        array_push($piecesArray['bad'], $imcompletePiece, $imcompletePiece);
                                        array_push($piecesBadData, $this->getBadPiecesData($imcompletePiece, $imcompletePiece->error != 'Ninguno' ? null : 'Rechazada', '- - - ', $usersCache));
                                    }
                                }
                            }
                        }
                    } else {
                        $pares = false;
                        if ($this->evaluatePieceStatus($piece, $pName)) {
                            array_push($piecesArray['good'], $piece);
                        } else {
                            array_push($piecesArray['bad'], $piece);
                            array_push($piecesBadData, $this->getBadPiecesData($piece, $piece->error != 'Ninguno' ? null : 'Rechazada', '- - - ', $usersCache));
                        }
                    }
                }
            }
        }

        if (isset($pares)) {
            // Contar las piezas en base a si son juegos completos o mitades
            $goodCount = 0;
            foreach ($piecesArray['good'] as $p) {
                if (substr($p->n_pieza, -1) == 'J') {
                    $goodCount += 1;
                } else {
                    $goodCount += 0.5;
                }
            }

            $badCount = 0;
            foreach ($piecesArray['bad'] as $p) {
                if (substr($p->n_pieza, -1) == 'J') {
                    $badCount += 1;
                } else {
                    $badCount += 0.5;
                }
            }

            $piecesArray['good'] = $goodCount;
            $piecesArray['bad'] = $badCount;
            $piecesArray['total'] = $goodCount + $badCount;
        } else {
            $piecesArray['good'] = 0;
            $piecesArray['bad'] = 0;
            $piecesArray['total'] = 0;
        }

        return $piecesArray;
    }

    /**
     * @param  mixed  $piece
     * @param  mixed  $rechazada
     * @param  mixed  $operation
     * @param  mixed  $usersCache
     */
    public function getBadPiecesData($piece, $rechazada = null, $operation = '- - - ', $usersCache = null)
    {
        $array = [];
        $operador = $usersCache ? $usersCache->get($piece->id_operador) : User::query()->where('matricula', $piece->id_operador)->first();
        $array['piece'] = $piece->n_pieza;
        preg_match('/^\d+/', $piece->n_pieza, $n_juego);
        $array['setNumber'] = isset($n_juego[0]) ? $n_juego[0] . 'J' : $piece->n_pieza;
        $array['operator'] = $operador ? ($operador->nombre . ' ' . $operador->a_paterno . ' ' . $operador->a_materno) : 'Desconocido';
        $array['process'] = $piece->proceso;
        $array['operation'] = $operation;
        $array['error'] = $rechazada ? $rechazada : $piece->error;

        return $array;
    }

    /**
     * Verifica si una máquina está ocupada en el sistema considerando máquinas individuales y pareadas/duales.
     *
     * @param string|int|null $targetMachine
     * @param int|array<int, int>|null $ignoreMetaId
     * @param bool $lockForUpdate
     * @return Maquinas|null
     */
    public function isMachineOccupied($targetMachine, $ignoreMetaId = null, bool $lockForUpdate = false)
    {
        // 1. Limpiar automáticamente máquinas ocupadas de turnos vencidos antes de evaluar (evitar fuera de lock)
        if (!$lockForUpdate) {
            \App\Http\Controllers\MachinesController::cleanupExpiredMachines();
        }

        $target = trim((string) $targetMachine);
        if ($target === '') {
            return null;
        }

        $normalizedTarget = str_replace(' y ', '_', $target);
        $spacedTarget = str_replace('_', ' y ', $target);
        $conflicting = [$target, $normalizedTarget, $spacedTarget];

        // Mapeo cruzado de máquinas pareadas/duales oficiales (soportando tanto 1_2 como 1 y 2)
        $pairedMap = [
            '1' => ['1_2', '1 y 2'],
            '2' => ['1_2', '1 y 2'],
            '1_2' => ['1', '2', '1_2', '1 y 2'],
            '1 y 2' => ['1', '2', '1_2', '1 y 2'],
            '5' => ['5_6', '5 y 6'],
            '6' => ['5_6', '5 y 6'],
            '5_6' => ['5', '6', '5_6', '5 y 6'],
            '5 y 6' => ['5', '6', '5_6', '5 y 6'],
            '25' => ['25_26', '25 y 26'],
            '26' => ['25_26', '25 y 26'],
            '25_26' => ['25', '26', '25_26', '25 y 26'],
            '25 y 26' => ['25', '26', '25_26', '25 y 26'],
            '27' => ['27_28', '27 y 28'],
            '28' => ['27_28', '27 y 28'],
            '27_28' => ['27', '28', '27_28', '27 y 28'],
            '27 y 28' => ['27', '28', '27_28', '27 y 28'],
        ];

        if (isset($pairedMap[$target])) {
            $conflicting = array_merge($conflicting, (array) $pairedMap[$target]);
        }
        if (isset($pairedMap[$normalizedTarget])) {
            $conflicting = array_merge($conflicting, (array) $pairedMap[$normalizedTarget]);
        }

        $query = Maquinas::query()->whereIn('maquina', array_unique($conflicting), 'and', false);
        if (is_array($ignoreMetaId)) {
            if (! empty($ignoreMetaId)) {
                $query->whereNotIn('id_meta', $ignoreMetaId, 'and');
            }
        } elseif ($ignoreMetaId) {
            $query->where('id_meta', '!=', $ignoreMetaId, 'and');
        }
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }
}