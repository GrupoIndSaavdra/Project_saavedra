<?php

namespace App\Http\Controllers;

use App\Models\CandadoObturador_cnominal;
use App\Models\CandadoObturador_tolerancia;
use App\Models\Clase;
use App\Models\Orden_trabajo;
use App\Models\ParcialidadOt;
use App\Models\TratamientoTermico;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Controlador aislado de SOLO LECTURA para la propuesta Beta
 * de la vista "Orden de Trabajo en Progreso" (/piecesInProgress/beta).
 *
 * No altera registros en BD ni modifica la lógica productiva de WOController.
 */
class PiecesInProgressBetaController extends Controller
{
    /**
     * Renderiza la vista principal Beta (shell rápido + contadores iniciales).
     * GET /piecesInProgress/beta
     */
    public function index()
    {
        try {
            $inProgressCount = Orden_trabajo::query()
                ->whereHas('clases', function ($q) {
                    $q->where('finalizada', '=', 0, 'and');
                })
                ->count();

            $completedCount = Orden_trabajo::query()
                ->whereHas('clases', function ($q) {
                    $q->where('finalizada', '=', 1, 'and');
                })
                ->whereDoesntHave('clases', function ($q) {
                    $q->where('finalizada', '=', 0, 'and');
                })
                ->count();

            $userProfile = (string) (auth()->user()->perfil ?? '');

            return view('pieces_views.piecesInProgress_beta', [
                'inProgressCount' => $inProgressCount,
                'completedCount' => $completedCount,
                'userProfile' => $userProfile,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al cargar vista Beta de OTs en progreso', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            abort(500, 'No fue posible cargar la vista Beta de Órdenes de Trabajo en Progreso.');
        }
    }

    /**
     * Renderiza la vista dedicada (página completa, solo lectura) del expediente de una OT.
     * GET /piecesInProgress/beta/ot/{otId}
     */
    public function show(Request $request, string $otId)
    {
        try {
            $status = $request->input('status', 'in_progress') === 'completed' ? 'completed' : 'in_progress';
            $initialClassIndex = max(0, (int) $request->input('clase', 0));

            $workOrder = Orden_trabajo::query()
                ->with(['moldura'])
                ->where('id', '=', $otId, 'and')
                ->first();

            if (! $workOrder) {
                abort(404, "No se encontró la Orden de Trabajo {$otId}.");
            }

            // Calcular secuencia oficial para navegación Anterior / Siguiente
            if ($status === 'completed') {
                $orderedIds = Orden_trabajo::query()
                    ->whereHas('clases', fn ($q) => $q->where('finalizada', '=', 1, 'and'))
                    ->whereDoesntHave('clases', fn ($q) => $q->where('finalizada', '=', 0, 'and'))
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->take(500)
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all();
            } else {
                $orderedIds = Orden_trabajo::query()
                    ->whereHas('clases', fn ($q) => $q->where('finalizada', '=', 0, 'and'))
                    ->orderByRaw('prioridad IS NULL ASC')
                    ->orderBy('prioridad')
                    ->orderBy('id')
                    ->pluck('id')
                    ->map(fn ($id) => (string) $id)
                    ->values()
                    ->all();
            }

            $pos = array_search((string) $workOrder->id, $orderedIds, true);
            $prevOtId = ($pos !== false && $pos > 0) ? $orderedIds[$pos - 1] : null;
            $nextOtId = ($pos !== false && $pos < count($orderedIds) - 1) ? $orderedIds[$pos + 1] : null;
            $priorityRank = $pos !== false ? ($pos + 1) : null;
            $totalInQueue = count($orderedIds);

            return view('pieces_views.piecesInProgress_beta_detail', [
                'otId' => (string) $workOrder->id,
                'molding' => $workOrder->moldura ? $workOrder->moldura->nombre : 'Sin moldura',
                'cliente' => $workOrder->cliente ?: null,
                'status' => $status,
                'initialClassIndex' => $initialClassIndex,
                'priorityRank' => $priorityRank,
                'totalInQueue' => $totalInQueue,
                'prevOtId' => $prevOtId,
                'nextOtId' => $nextOtId,
                'userProfile' => (string) (auth()->user()->perfil ?? ''),
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Error al cargar vista dedicada Beta de OT', [
                'user_id' => auth()->id(),
                'ot_id' => $otId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            abort(500, 'No fue posible cargar el expediente de la Orden de Trabajo.');
        }
    }

    /**
     * Nivel 1 (AJAX): Devuelve el resumen optimizado de todas las OTs
     * según estado ('in_progress' | 'completed') sin paginación manual.
     * GET /piecesInProgress/beta/list
     */
    public function list(Request $request): JsonResponse
    {
        try {
            $status = $request->input('status', 'in_progress') === 'completed' ? 'completed' : 'in_progress';
            $search = trim((string) $request->input('q', ''));
            $showAllCompleted = (bool) $request->boolean('all', false);

            $inProgressCount = Orden_trabajo::query()
                ->whereHas('clases', function ($q) {
                    $q->where('finalizada', '=', 0, 'and');
                })
                ->count();

            $completedCount = Orden_trabajo::query()
                ->whereHas('clases', function ($q) {
                    $q->where('finalizada', '=', 1, 'and');
                })
                ->whereDoesntHave('clases', function ($q) {
                    $q->where('finalizada', '=', 0, 'and');
                })
                ->count();

            if ($status === 'completed') {
                return $this->buildCompletedListResponse($search, $showAllCompleted, $inProgressCount, $completedCount);
            }

            return $this->buildInProgressListResponse($inProgressCount, $completedCount);
        } catch (\Throwable $e) {
            Log::error('Error en PiecesInProgressBetaController::list', [
                'user_id' => auth()->id(),
                'status' => $request->input('status'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al consultar las Órdenes de Trabajo.',
            ], 500);
        }
    }

    /**
     * Nivel 2 (AJAX): Devuelve el detalle completo de UNA sola OT bajo demanda
     * reutilizando los cálculos oficiales de WOController y PtaResultsController.
     * GET /piecesInProgress/beta/detail/{otId}
     */
    public function detail(Request $request, string $otId): JsonResponse
    {
        try {
            $status = $request->input('status', 'in_progress') === 'completed' ? 'completed' : 'in_progress';
            $userProfile = (string) (auth()->user()->perfil ?? '');
            $canSeeChecklists = in_array($userProfile, ['1', '2', '3', '4', '5', '7', '8', '10', '0'], true);
            $canSeeTermico = $canSeeChecklists && $userProfile !== '5';

            $workOrder = Orden_trabajo::query()
                ->with([
                    'moldura',
                    'clases' => function ($q) use ($status) {
                        if ($status === 'in_progress') {
                            $q->where('finalizada', '=', 0, 'and');
                        }
                    },
                    'clases.procesos',
                    'clases.fechasProcesos',
                    'clases.piezas',
                ])
                ->where('id', '=', $otId, 'and')
                ->first();

            if (! $workOrder) {
                return response()->json([
                    'success' => false,
                    'message' => "No se encontró la Orden de Trabajo {$otId}.",
                ], 404);
            }

            $clases = $workOrder->clases;
            $classIds = $clases->pluck('id')->filter()->unique()->values()->all();

            $entregadasMap = empty($classIds) ? [] : ParcialidadOt::query()
                ->selectRaw('id_clase, SUM(cantidad) as total')
                ->whereIn('id_clase', $classIds, 'and', false)
                ->groupBy('id_clase')
                ->pluck('total', 'id_clase')
                ->toArray();

            $tratadasMap = empty($classIds) ? [] : TratamientoTermico::query()
                ->selectRaw('id_clase, SUM(cantidad) as total')
                ->whereIn('id_clase', $classIds, 'and', false)
                ->groupBy('id_clase')
                ->pluck('total', 'id_clase')
                ->toArray();

            /** @var WOController $woController */
            $woController = app(WOController::class);
            /** @var ProcessesController $processesController */
            $processesController = app(ProcessesController::class);

            // Pasamos mapa vacío a insertClassesData para evitar queries innecesarias a system_logs;
            // la existencia de cotas se valida directamente contra las tablas reales *_cnominal / *_tolerancia.
            $cotasLogsMap = [];

            // Planeación por OT (devuelve mapa [clase_id => pasos])
            $planeacionMap = [];
            if ($canSeeChecklists && $status === 'in_progress') {
                $planeacionResponse = $woController->getPlaneacionChecklist((string) $workOrder->id);
                $decodedPlan = json_decode($planeacionResponse->getContent(), true);
                if (is_array($decodedPlan)) {
                    $planeacionMap = $decodedPlan;
                }
            }

            $classesRaw = [];
            $clasesByName = [];
            foreach ($clases as $class) {
                if (! $class->procesos) {
                    continue;
                }
                $clasesByName[$class->nombre] = $class;
                $woController->insertClassesData($classesRaw, $class, $entregadasMap, $tratadasMap, $cotasLogsMap);
            }

            $classesDetail = [];
            $classProgressList = [];

            foreach ($classesRaw as $className => $classData) {
                $classModel = $clasesByName[$className] ?? null;
                $classId = (int) ($classData['id'] ?? 0);
                $processes = $classData['processes'] ?? [];

                // Calcular limitPieces, porcentajes por proceso y progreso general de la clase
                $formattedProcesses = [];
                $accumulatedBad = 0;
                $stepIndex = 1;
                $procPercentages = [];
                $totalBadClass = 0;
                $requiredCotasCount = 0;
                $savedCotasCount = 0;

                foreach ($processes as $procName => $procInfo) {
                    $good = (float) ($procInfo['pieces']['good'] ?? 0);
                    $bad = (float) ($procInfo['pieces']['bad'] ?? 0);
                    $limitPieces = max(0, (float) ($classData['pieces'] ?? 0) - $accumulatedBad);

                    $goodPct = $limitPieces == 0
                        ? ($good > 0 ? 100.0 : 0.0)
                        : min(100.0, ($good * 100.0) / $limitPieces);
                    $badPct = $limitPieces == 0
                        ? ($bad > 0 ? 100.0 : 0.0)
                        : min(100.0, ($bad * 100.0) / $limitPieces);

                    $procPercentages[] = $goodPct;
                    $accumulatedBad += $bad;
                    $totalBadClass += $bad;

                    // Verificar cotas directamente en tablas *_cnominal / *_tolerancia (sin depender de system_logs)
                    $cotasStatus = $classModel
                        ? $this->checkRealCotasStatus($classModel, (string) $procName, $processesController)
                        : ['requiresCotas' => false, 'hasCotas' => false];

                    if ($cotasStatus['requiresCotas']) {
                        $requiredCotasCount++;
                        if ($cotasStatus['hasCotas']) {
                            $savedCotasCount++;
                        }
                    }

                    $formattedProcesses[] = [
                        'step' => $stepIndex++,
                        'name' => $procName,
                        'limitPieces' => $this->cleanNumber($limitPieces),
                        'good' => $this->cleanNumber($good),
                        'bad' => $this->cleanNumber($bad),
                        'goodPercent' => round($goodPct, 1),
                        'badPercent' => round($badPct, 1),
                        'requiresCotas' => $cotasStatus['requiresCotas'],
                        'hasCotas' => $cotasStatus['hasCotas'],
                        'endDate' => $procInfo['endDate'] ?? null,
                        'badPieces' => array_values($procInfo['piecesBadData'] ?? []),
                    ];
                }

                $isFinalizada = $classModel ? ((int) $classModel->finalizada === 1) : false;
                $classProgress = $isFinalizada
                    ? 100.0
                    : (count($procPercentages) > 0 ? round(array_sum($procPercentages) / count($procPercentages), 1) : 0.0);
                $classProgressList[] = $classProgress;

                // PTA Card data (solo si tiene PTA y el perfil puede verla)
                $ptaData = null;
                if ($canSeeChecklists && ! empty($classData['hasPTA'])) {
                    $piezasPreload = ($classModel && $classModel->relationLoaded('piezas'))
                        ? $classModel->getRelation('piezas')
                        : null;
                    $ptaCard = PtaResultsController::buildCardData((string) $workOrder->id, $classId, $piezasPreload);
                    if ($ptaCard !== null) {
                        $rawTotal = (int) ($ptaCard['totalPTA'] ?? 0);
                        $totalJuegos = $rawTotal > 0 ? (int) round($rawTotal / 2) : 0;
                        $terminadas = (int) ($ptaCard['terminadas'] ?? 0);
                        $liberadas = (int) ($ptaCard['liberadas'] ?? 0);
                        $rechazadas = (int) ($ptaCard['rechazadas'] ?? 0);
                        $sinLiberar = max(0, $terminadas - $liberadas - $rechazadas);
                        $ptaData = [
                            'totalJuegos' => $totalJuegos,
                            'terminadas' => $terminadas,
                            'liberadas' => $liberadas,
                            'rechazadas' => $rechazadas,
                            'sinLiberar' => $sinLiberar,
                            'hasData' => $totalJuegos > 0,
                        ];
                    }
                }

                // Checklist de Fundición (solo si el perfil puede verlo)
                $fundicionData = null;
                if ($canSeeChecklists) {
                    $fundResponse = $woController->getFundicionChecklist((string) $workOrder->id, $className);
                    $decodedFund = json_decode($fundResponse->getContent(), true);
                    if (is_array($decodedFund) && empty($decodedFund['error']) && ! empty($decodedFund['pasos'])) {
                        $fundicionData = $decodedFund;
                    }
                }

                // Checklist Térmico
                $termicoData = null;
                if ($canSeeTermico) {
                    $totalPzas = (int) ($classData['pieces'] ?? 0);
                    $tratadas = (int) ($classData['tratadas'] ?? 0);
                    $termicoData = [
                        'pieces' => $totalPzas,
                        'tratadas' => $tratadas,
                        'percent' => $totalPzas > 0 ? min(100, round(($tratadas * 100) / $totalPzas, 1)) : 0,
                    ];
                }

                // Checklist Planeación (sincronizando el paso de cotas con las tablas reales *_cnominal)
                $planeacionData = null;
                if ($canSeeChecklists && isset($planeacionMap[$classId]) && is_array($planeacionMap[$classId])) {
                    $planeacionData = $this->syncPlaneacionCotasStep(
                        $planeacionMap[$classId],
                        $savedCotasCount,
                        $requiredCotasCount
                    );
                }

                $completedPieces = $this->computeCompletedPiecesFromProcesses($processes);

                $classesDetail[] = [
                    'id' => $classId,
                    'name' => $className,
                    'finalizada' => $isFinalizada,
                    'order' => (int) ($classData['order'] ?? 0),
                    'pieces' => (int) ($classData['pieces'] ?? 0),
                    'entregadas' => (int) ($classData['entregadas'] ?? 0),
                    'completedPieces' => $this->cleanNumber($completedPieces),
                    'totalBad' => $this->cleanNumber($totalBadClass),
                    'startDate' => $classData['startDate'] ?? '-',
                    'endDate' => $classData['endDate'] ?? '-',
                    'progress' => $classProgress,
                    'tier' => $this->resolveProgressTier($classProgress),
                    'hasPTA' => (bool) ($classData['hasPTA'] ?? false),
                    'pta' => $ptaData,
                    'checklists' => [
                        'visible' => $canSeeChecklists,
                        'fundicion' => $fundicionData,
                        'termico' => $termicoData,
                        'planeacion' => $planeacionData,
                    ],
                    'processes' => $formattedProcesses,
                ];
            }

            $overallProgress = count($classProgressList) > 0
                ? round(array_sum($classProgressList) / count($classProgressList), 1)
                : ($status === 'completed' ? 100.0 : 0.0);

            return response()->json([
                'success' => true,
                'ot' => [
                    'id' => (string) $workOrder->id,
                    'molding' => $workOrder->moldura ? $workOrder->moldura->nombre : 'Sin moldura',
                    'cliente' => $workOrder->cliente ?: null,
                    'prioridad' => $workOrder->prioridad,
                    'fechaEntregaCliente' => $workOrder->fecha_entrega_cliente ?: null,
                    'overallProgress' => $overallProgress,
                    'tier' => $this->resolveProgressTier($overallProgress),
                    'status' => $status,
                ],
                'classes' => $classesDetail,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error en PiecesInProgressBetaController::detail', [
                'user_id' => auth()->id(),
                'ot_id' => $otId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No fue posible cargar el detalle de la Orden de Trabajo.',
            ], 500);
        }
    }

    // ──────────────────────────────────────────────────────────────────────
    // CONSTRUCCIÓN OPTIMIZADA DEL LISTADO NIVEL 1
    // ──────────────────────────────────────────────────────────────────────

    private function buildInProgressListResponse(int $inProgressCount, int $completedCount): JsonResponse
    {
        $workOrders = Orden_trabajo::query()
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', '=', 0, 'and');
            })
            ->with([
                'moldura',
                'clases' => function ($q) {
                    $q->where('finalizada', '=', 0, 'and');
                },
                'clases.procesos',
            ])
            ->orderByRaw('prioridad IS NULL ASC')
            ->orderBy('prioridad')
            ->orderBy('id')
            ->get();

        $allClassIds = $workOrders->pluck('clases')->flatten()->pluck('id')->filter()->unique()->values()->all();

        // 1) Pre-cargar entregadas en 1 consulta
        $entregadasMap = empty($allClassIds) ? [] : ParcialidadOt::query()
            ->selectRaw('id_clase, SUM(cantidad) as total')
            ->whereIn('id_clase', $allClassIds, 'and', false)
            ->groupBy('id_clase')
            ->pluck('total', 'id_clase')
            ->toArray();

        // 2) Pre-cargar piezas en lotes ligeros (solo 5 columnas, cero modelos Eloquent)
        // Estructura: $piecesByClassProcess[$idClase][$proceso][] = stdClass(n_pieza, error, liberacion)
        $piecesByClassProcess = [];
        foreach (array_chunk($allClassIds, 100) as $chunkIds) {
            $rows = DB::table('piezas')
                ->select(['id_clase', 'proceso', 'n_pieza', 'error', 'liberacion'])
                ->whereIn('id_clase', $chunkIds)
                ->get();

            foreach ($rows as $row) {
                $piecesByClassProcess[$row->id_clase][$row->proceso][] = $row;
            }
        }

        /** @var WOController $woController */
        $woController = app(WOController::class);
        $today = Carbon::today();
        $items = [];
        $rank = 1;

        foreach ($workOrders as $wo) {
            $classesSummary = [];
            $classProgressValues = [];
            $totalOrder = 0;
            $totalPieces = 0;
            $totalDelivered = 0;
            $totalCompleted = 0;
            $totalBad = 0;
            $hasPTA = false;
            $nearestEndDateObj = null;
            $nearestEndDateStr = null;

            foreach ($wo->clases as $class) {
                if (! $class->procesos) {
                    continue;
                }

                $classPiecesMap = $piecesByClassProcess[$class->id] ?? [];
                $eval = $this->evaluateClassSummary($class, $classPiecesMap, $woController);

                $classProgressValues[] = $eval['progress'];
                $totalOrder += (int) ($class->pedido ?? 0);
                $totalPieces += (int) ($class->piezas ?? 0);
                $delivered = (int) ($entregadasMap[$class->id] ?? 0);
                $totalDelivered += $delivered;
                $totalCompleted += $eval['completedPieces'];
                $totalBad += $eval['totalBad'];

                if ($eval['hasPTA']) {
                    $hasPTA = true;
                }

                if (! empty($class->fecha_termino)) {
                    try {
                        $dt = Carbon::parse($class->fecha_termino)->startOfDay();
                        if ($nearestEndDateObj === null || $dt->lt($nearestEndDateObj)) {
                            $nearestEndDateObj = $dt;
                            $nearestEndDateStr = $dt->format('d/m/Y');
                        }
                    } catch (\Throwable $ignored) {
                        // Fecha con formato no parseable
                    }
                }

                $classesSummary[] = [
                    'id' => (int) $class->id,
                    'name' => $class->nombre,
                    'progress' => $eval['progress'],
                    'tier' => $this->resolveProgressTier($eval['progress']),
                    'order' => (int) ($class->pedido ?? 0),
                    'pieces' => (int) ($class->piezas ?? 0),
                    'delivered' => $delivered,
                    'completed' => $this->cleanNumber($eval['completedPieces']),
                    'bad' => $this->cleanNumber($eval['totalBad']),
                    'activeProcessesCount' => $eval['activeProcessesCount'],
                    'completedProcessesCount' => $eval['completedProcessesCount'],
                ];
            }

            if (empty($classesSummary)) {
                continue;
            }

            $overallProgress = round(array_sum($classProgressValues) / count($classProgressValues), 1);
            $tier = $this->resolveProgressTier($overallProgress);
            $isOverdue = ($nearestEndDateObj !== null && $nearestEndDateObj->lt($today) && $overallProgress < 100);

            $items[] = [
                'id' => (string) $wo->id,
                'rank' => $rank++,
                'prioridad' => $wo->prioridad !== null ? (int) $wo->prioridad : null,
                'molding' => $wo->moldura ? $wo->moldura->nombre : 'Sin moldura',
                'cliente' => $wo->cliente ?: null,
                'overallProgress' => $overallProgress,
                'tier' => $tier,
                'totalOrder' => $totalOrder,
                'totalPieces' => $totalPieces,
                'totalDelivered' => $totalDelivered,
                'totalCompleted' => $this->cleanNumber($totalCompleted),
                'totalBad' => $this->cleanNumber($totalBad),
                'hasPTA' => $hasPTA,
                'nearestEndDate' => $nearestEndDateStr,
                'nearestEndDateIso' => $nearestEndDateObj ? $nearestEndDateObj->format('Y-m-d') : null,
                'isOverdue' => $isOverdue,
                'classesCount' => count($classesSummary),
                'classes' => $classesSummary,
            ];
        }

        return response()->json([
            'success' => true,
            'status' => 'in_progress',
            'counts' => [
                'in_progress' => $inProgressCount,
                'completed' => $completedCount,
            ],
            'totalMatching' => count($items),
            'showingCount' => count($items),
            'hasMoreHistory' => false,
            'items' => $items,
        ]);
    }

    private function buildCompletedListResponse(
        string $search,
        bool $showAllCompleted,
        int $inProgressCount,
        int $completedCount
    ): JsonResponse {
        $query = Orden_trabajo::query()
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', '=', 1, 'and');
            })
            ->whereDoesntHave('clases', function ($q) {
                $q->where('finalizada', '=', 0, 'and');
            })
            ->with([
                'moldura',
                'clases',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('id', 'LIKE', $like)
                    ->orWhere('cliente', 'LIKE', $like)
                    ->orWhereHas('moldura', function ($mq) use ($like) {
                        $mq->where('nombre', 'LIKE', $like);
                    })
                    ->orWhereHas('clases', function ($cq) use ($like) {
                        $cq->where('nombre', 'LIKE', $like);
                    });
            });
        }

        $totalMatching = (clone $query)->count();
        $defaultLimit = 150;
        if (! $showAllCompleted && $search === '') {
            $query->take($defaultLimit);
        } else {
            // Protección máxima de memoria en búsqueda amplia
            $query->take(500);
        }

        $workOrders = $query->get();
        $allClassIds = $workOrders->pluck('clases')->flatten()->pluck('id')->filter()->unique()->values()->all();

        $entregadasMap = empty($allClassIds) ? [] : ParcialidadOt::query()
            ->selectRaw('id_clase, SUM(cantidad) as total')
            ->whereIn('id_clase', $allClassIds, 'and', false)
            ->groupBy('id_clase')
            ->pluck('total', 'id_clase')
            ->toArray();

        $items = [];
        $rank = 1;
        foreach ($workOrders as $wo) {
            $classesSummary = [];
            $totalOrder = 0;
            $totalPieces = 0;
            $totalDelivered = 0;
            $latestEndDateObj = null;
            $latestEndDateStr = null;

            foreach ($wo->clases as $class) {
                $order = (int) ($class->pedido ?? 0);
                $pieces = (int) ($class->piezas ?? 0);
                $delivered = (int) ($entregadasMap[$class->id] ?? 0);

                $totalOrder += $order;
                $totalPieces += $pieces;
                $totalDelivered += $delivered;

                if (! empty($class->fecha_termino)) {
                    try {
                        $dt = Carbon::parse($class->fecha_termino)->startOfDay();
                        if ($latestEndDateObj === null || $dt->gt($latestEndDateObj)) {
                            $latestEndDateObj = $dt;
                            $latestEndDateStr = $dt->format('d/m/Y');
                        }
                    } catch (\Throwable $ignored) {
                        // Fecha con formato no parseable
                    }
                }

                $classesSummary[] = [
                    'id' => (int) $class->id,
                    'name' => $class->nombre,
                    'progress' => 100,
                    'tier' => 'complete',
                    'order' => $order,
                    'pieces' => $pieces,
                    'delivered' => $delivered,
                    'completed' => $pieces,
                    'bad' => 0,
                    'activeProcessesCount' => 0,
                    'completedProcessesCount' => 0,
                ];
            }

            if (empty($classesSummary)) {
                continue;
            }

            $items[] = [
                'id' => (string) $wo->id,
                'rank' => $rank++,
                'prioridad' => $wo->prioridad !== null ? (int) $wo->prioridad : null,
                'molding' => $wo->moldura ? $wo->moldura->nombre : 'Sin moldura',
                'cliente' => $wo->cliente ?: null,
                'overallProgress' => 100,
                'tier' => 'complete',
                'totalOrder' => $totalOrder,
                'totalPieces' => $totalPieces,
                'totalDelivered' => $totalDelivered,
                'totalCompleted' => $totalPieces,
                'totalBad' => 0,
                'hasPTA' => false,
                'nearestEndDate' => $latestEndDateStr,
                'nearestEndDateIso' => $latestEndDateObj ? $latestEndDateObj->format('Y-m-d') : null,
                'isOverdue' => false,
                'classesCount' => count($classesSummary),
                'classes' => $classesSummary,
            ];
        }

        return response()->json([
            'success' => true,
            'status' => 'completed',
            'counts' => [
                'in_progress' => $inProgressCount,
                'completed' => $completedCount,
            ],
            'totalMatching' => $totalMatching,
            'showingCount' => count($items),
            'hasMoreHistory' => $totalMatching > count($items),
            'items' => $items,
        ]);
    }

    // ──────────────────────────────────────────────────────────────────────
    // HELPERS DE CÁLCULO (ESPEJO EXACTO DE WOController::insertProcessesData)
    // ──────────────────────────────────────────────────────────────────────

    private function evaluateClassSummary(Clase $class, array $classPiecesMap, WOController $woController): array
    {
        $processesFounded = $class->procesos;
        $baseType = $class->getBaseType();
        $processesInOrder = $this->getProcessesOrderForClass($class, $baseType);

        $anyActive = false;
        foreach ($processesInOrder as $p) {
            if (($processesFounded->$p ?? 0) != 0) {
                $anyActive = true;
                break;
            }
        }

        $defaultFallbackProcesses = match ($baseType) {
            'Bombillo' => ['cepillado', 'desbaste_exterior', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad'],
            'Molde' => ['cepillado', 'desbaste_exterior', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades'],
            default => $processesInOrder,
        };

        $activeProcesses = [];
        $soldaduraBand = false;

        foreach ($processesInOrder as $process) {
            $fields = $process === 'operacionEquipo' ? ['1 operacion', '2 operacion'] : [$process];
            foreach ($fields as $processField) {
                if (count($fields) > 1) {
                    $processName = 'Operacion Equipo_'.$processField;
                } elseif (str_contains($processField, 'soldadura')) {
                    $processName = 'Soldadura y Soldadura PTA';
                } else {
                    $processName = $woController->nombreProceso($processField);
                }

                $counts = $this->countProcessPiecesLightweight($classPiecesMap, $processName);
                $dbActive = ($processesFounded->$process ?? 0) != 0;
                $isDefaultFallback = in_array($process, $defaultFallbackProcesses, true);
                $isActive = $anyActive ? $dbActive : ($isDefaultFallback || $counts['total'] > 0);

                if ($isActive) {
                    if (str_contains($process, 'soldadura') && $soldaduraBand) {
                        continue;
                    }
                    $soldaduraBand = str_contains($process, 'soldadura');
                    $activeProcesses[$processName] = ['pieces' => $counts];
                }
            }
        }

        $accumulatedBad = 0.0;
        $totalBad = 0.0;
        $procPercentages = [];
        $completedProcessesCount = 0;
        $totalClassPieces = (float) ($class->piezas ?? 0);

        foreach ($activeProcesses as $procData) {
            $good = (float) $procData['pieces']['good'];
            $bad = (float) $procData['pieces']['bad'];
            $limitPieces = max(0.0, $totalClassPieces - $accumulatedBad);

            $goodPct = $limitPieces == 0.0
                ? ($good > 0.0 ? 100.0 : 0.0)
                : min(100.0, ($good * 100.0) / $limitPieces);

            $procPercentages[] = $goodPct;
            if ($goodPct >= 100.0) {
                $completedProcessesCount++;
            }

            $accumulatedBad += $bad;
            $totalBad += $bad;
        }

        $progress = count($procPercentages) > 0
            ? round(array_sum($procPercentages) / count($procPercentages), 1)
            : 0.0;

        $hasPTA = false;
        if (($processesFounded->soldaduraPTA ?? 0) != 0) {
            $hasPTA = true;
        } elseif (! $anyActive && in_array($baseType, ['Bombillo', 'Molde', 'Corona', 'Obturador', 'Fondo'], true)) {
            $hasPTA = true;
        }

        return [
            'progress' => $progress,
            'totalBad' => $totalBad,
            'completedPieces' => $this->computeCompletedPiecesFromProcesses($activeProcesses),
            'hasPTA' => $hasPTA,
            'activeProcessesCount' => count($activeProcesses),
            'completedProcessesCount' => $completedProcessesCount,
        ];
    }

    private function getProcessesOrderForClass(Clase $class, string $baseType): array
    {
        return match ($baseType) {
            'Bombillo' => ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'],
            'Molde' => ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'],
            'Corona' => ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'],
            'Obturador', 'Fondo' => ['operacionEquipo', 'soldadura', 'soldaduraPTA'],
            'Candado Obturador' => ['operacionEquipo'],
            'Plato' => ['barreno_maniobra', 'operacionEquipo'],
            'Embudo' => ['operacionEquipo', 'embudoCM'],
            'Cabeza de Soplo' => ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'],
            default => $class->getCatalogNativeProcessColumns(),
        };
    }

    private function countProcessPiecesLightweight(array $classPiecesMap, string $processName): array
    {
        $processNamesArray = $processName === 'Soldadura y Soldadura PTA'
            ? ['Soldadura', 'Soldadura PTA']
            : [$processName];

        $goodCount = 0.0;
        $badCount = 0.0;
        $setStoredParts = [];

        foreach ($processNamesArray as $pName) {
            $pieces = $classPiecesMap[$pName] ?? [];
            if (empty($pieces)) {
                continue;
            }

            $piecesMap = [];
            foreach ($pieces as $piece) {
                $piecesMap[$piece->n_pieza] = $piece;
            }

            foreach ($pieces as $piece) {
                $nPieza = (string) $piece->n_pieza;
                if (substr($nPieza, -1) !== 'J') {
                    if (! preg_match('/^\d+/', $nPieza, $match)) {
                        continue;
                    }
                    $noSet = $match[0];
                    $setKey = $pName.'_'.$noSet;

                    if (isset($setStoredParts[$setKey])) {
                        continue;
                    }
                    $setStoredParts[$setKey] = true;

                    $pFemale = $piecesMap[$noSet.'H'] ?? null;
                    $pMale = $piecesMap[$noSet.'M'] ?? null;

                    if ($pFemale && $pMale) {
                        $fGood = $this->evaluatePieceStatus($pFemale, $pName);
                        $mGood = $this->evaluatePieceStatus($pMale, $pName);

                        if ($fGood && $mGood) {
                            $goodCount += 1.0;
                        } else {
                            $badCount += 1.0;
                        }
                    } else {
                        $incompletePiece = $pFemale ?? $pMale;
                        if ($incompletePiece && in_array((int) $incompletePiece->liberacion, [2, 4, 5], true)) {
                            $badCount += 1.0;
                        }
                    }
                } else {
                    if ($this->evaluatePieceStatus($piece, $pName)) {
                        $goodCount += 1.0;
                    } else {
                        $badCount += 1.0;
                    }
                }
            }
        }

        return [
            'good' => $goodCount,
            'bad' => $badCount,
            'total' => $goodCount + $badCount,
        ];
    }

    private function evaluatePieceStatus(?object $piece, string $pName): bool
    {
        if (! $piece) {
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

            return ! in_array($err, ['Fundicion', 'Fundición'], true);
        }

        if (in_array($lib, [1, 3], true)) {
            return true;
        }

        return $lib === 0 && $err === 'Ninguno';
    }

    private function computeCompletedPiecesFromProcesses(array $processes): float
    {
        if (empty($processes)) {
            return 0.0;
        }

        $keys = array_keys($processes);
        $lastProcess = end($keys);

        if ($lastProcess === 'Soldadura y Soldadura PTA') {
            return (float) ($processes[$lastProcess]['pieces']['good'] ?? 0);
        }

        if ($lastProcess === 'Soldadura PTA' || $lastProcess === 'Soldadura') {
            $other = $lastProcess === 'Soldadura PTA' ? 'Soldadura' : 'Soldadura PTA';
            $total = (float) ($processes[$lastProcess]['pieces']['good'] ?? 0);
            if (isset($processes[$other])) {
                $total += (float) ($processes[$other]['pieces']['good'] ?? 0);
            }

            return $total;
        }

        return (float) ($processes[$lastProcess]['pieces']['good'] ?? 0);
    }

    private function resolveProgressTier(float $progress): string
    {
        if ($progress >= 100.0) {
            return 'complete';
        }
        if ($progress >= 80.0) {
            return 'high';
        }
        if ($progress >= 40.0) {
            return 'mid';
        }
        if ($progress > 0.0) {
            return 'low';
        }

        return 'none';
    }

    private function cleanNumber(float $val): int|float
    {
        return (floor($val) == $val) ? (int) $val : round($val, 1);
    }

    /**
     * Verifica la existencia real de cotas nominales y tolerancias directamente en las
     * tablas *_cnominal / *_tolerancia (sin depender de system_logs).
     *
     * @return array{requiresCotas: bool, hasCotas: bool}
     */
    private function checkRealCotasStatus(Clase $class, string $processName, ProcessesController $processesController): array
    {
        $parts = explode('_', $processName, 2);
        $rawBase = trim($parts[0]);
        $subProcess = isset($parts[1]) ? trim($parts[1]) : null;

        $normalizedBase = str_replace(
            ['á', 'é', 'í', 'ó', 'ú', 'Á', 'É', 'Í', 'Ó', 'Ú'],
            ['a', 'e', 'i', 'o', 'u', 'A', 'E', 'I', 'O', 'U'],
            $rawBase
        );

        // Procesos que NO manejan formulario ni tablas de cotas nominales
        $excluded = [
            'Soldadura y Soldadura PTA',
            'Soldadura',
            'Soldadura PTA',
            'Asentado',
            'Rectificado',
            'Grabado',
        ];

        if (in_array($normalizedBase, $excluded, true)) {
            return ['requiresCotas' => false, 'hasCotas' => false];
        }

        // Procesos que sí manejan tablas *_cnominal en ProcessesController::searchCNominals
        $supported = [
            'Cepillado',
            'Desbaste Exterior',
            'Revision Laterales',
            'Primera Operacion',
            'Primera Operacion Cabeza Soplo',
            'Segunda Operacion',
            'Segunda Operacion Cabeza Soplo',
            'Barreno Maniobra',
            'Calificado',
            'Acabado Bombillo',
            'Acabado Molde',
            'Barreno Profundidad',
            'Cavidades',
            'Copiado',
            'Off Set',
            'Palomas',
            'Rebajes',
            'Operacion Equipo',
            'Embudo CM',
        ];

        if (! in_array($normalizedBase, $supported, true)) {
            return ['requiresCotas' => false, 'hasCotas' => false];
        }

        $hasCotas = false;

        if ($normalizedBase === 'Copiado') {
            $hasCotas = $processesController->searchCNominals($class, 'Copiado', 'Cilindrado') !== null
                || $processesController->searchCNominals($class, 'Copiado', 'Cavidades') !== null
                || $processesController->searchCNominals($class, 'Copiado') !== null;
        } elseif ($normalizedBase === 'Operacion Equipo') {
            $hasCotas = $processesController->searchCNominals($class, 'Operacion Equipo', $subProcess) !== null;

            // Respaldo case-insensitive para clases Candado Obturador (ej. "52 - CANDADO OBTURADOR")
            if (! $hasCotas && stripos((string) $class->nombre, 'candado') !== false) {
                $rawName = (string) $class->nombre;
                $cleanName = trim(preg_replace('/^\d+\s*-\s*/', '', $rawName));
                $nameVars = array_unique([
                    $rawName,
                    $cleanName,
                    ucfirst(strtolower($cleanName)),
                    strtoupper($cleanName),
                    strtolower($cleanName),
                ]);
                $candidates = [];
                foreach ($nameVars as $nv) {
                    $candidates[] = "Operacion_Equipo_{$nv}_{$class->id_ot}";
                    if ($subProcess) {
                        $sub = str_replace(' ', '_', $subProcess);
                        $candidates[] = "Operacion_Equipo_{$sub}_{$nv}_{$class->id_ot}";
                    }
                }
                $candidates = array_unique($candidates);
                $hasNom = CandadoObturador_cnominal::query()->whereIn('id_proceso', $candidates, 'and', false)->exists();
                $hasTol = CandadoObturador_tolerancia::query()->whereIn('id_proceso', $candidates, 'and', false)->exists();
                $hasCotas = $hasNom && $hasTol;
            }
        } else {
            $hasCotas = $processesController->searchCNominals($class, $normalizedBase, $subProcess) !== null;
        }

        return [
            'requiresCotas' => true,
            'hasCotas' => $hasCotas,
        ];
    }

    /**
     * Actualiza el paso de "Cotas de OT/Clase subidas" dentro del checklist de Planeación
     * usando el conteo real obtenido de las tablas *_cnominal / *_tolerancia.
     */
    private function syncPlaneacionCotasStep(array $pasos, int $savedCotas, int $requiredCotas): array
    {
        foreach ($pasos as $key => $step) {
            if (! is_array($step) || ! isset($step['label'])) {
                continue;
            }
            if (stripos((string) $step['label'], 'Cotas de OT/Clase') !== false) {
                if ($requiredCotas === 0) {
                    $pasos[$key]['label'] = 'Cotas de OT/Clase subidas (Admin) (N/A)';
                    $pasos[$key]['estado'] = 'no_aplica';
                } else {
                    $pasos[$key]['label'] = "Cotas de OT/Clase subidas (Admin) ({$savedCotas}/{$requiredCotas})";
                    $pasos[$key]['estado'] = ($savedCotas >= $requiredCotas) ? 'completado' : 'pendiente';
                }
                break;
            }
        }

        return $pasos;
    }
}
