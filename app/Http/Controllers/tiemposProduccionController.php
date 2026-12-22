<?php

namespace App\Http\Controllers;

use App\Models\CatalogoTiempoEstandar;
use App\Models\Clase;
use App\Models\TiempoProduccionLog;
use App\Models\tiempoproduccion as TiempoProduccion;
use App\Services\ProductionTimesService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class tiemposProduccionController extends Controller
{
    protected ProductionTimesService $service;

    public function __construct()
    {
        $this->service = new ProductionTimesService();
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (auth()->check() && ! in_array((string) auth()->user()->perfil, ['1', '3', '10', '0'], true)) {
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Acceso denegado: solo Master, Supervisor y Sistemas pueden acceder al Catálogo de Tiempos.',
                    ], 403);
                }
                abort(403, 'Acceso denegado: solo Master, Supervisor y Sistemas pueden acceder al Catálogo de Tiempos.');
            }

            return $next($request);
        });
    }

    /**
     * Vista principal: Catálogo de Tiempos de Producción.
     * Carga ligera bajo demanda (sin volcar toda la BD en Blade).
     *
     * @param  mixed  $clase
     */
    public function show($clase = false)
    {
        $tablesReady = CatalogoTiempoEstandar::tableExists() && TiempoProduccionLog::tableExists();
        $initialWorkOrders = $this->service->getEligibleWorkOrders();
        $templateCatalog = $this->service->getTemplateCatalogPayload();
        $logsCount = TiempoProduccionLog::tableExists() ? TiempoProduccionLog::query()->count() : 0;

        return view('processes_views.productionTimes', [
            'tablesReady'       => $tablesReady,
            'initialWorkOrders' => $initialWorkOrders,
            'templateCatalog'   => $templateCatalog,
            'reasonCategories'  => TiempoProduccionLog::REASON_CATEGORIES,
            'maxOtAgeDays'      => ProductionTimesService::MAX_OT_AGE_DAYS,
            'logsCount'         => $logsCount,
            'clase'             => $clase ?: null,
        ]);
    }

    /**
     * API: Listado filtrable de OTs activas recientes (excluye finalizadas y muy viejas).
     */
    public function listWorkOrders(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $workOrders = $this->service->getEligibleWorkOrders($search);

        return response()->json([
            'success'     => true,
            'work_orders' => $workOrders,
            'total'       => count($workOrders),
        ]);
    }

    /**
     * API: Detalle de tiempos actuales, procesos activos y operadores en máquina de una clase activa.
     */
    public function showClassTimes(int $claseId): JsonResponse
    {
        $class = Clase::query()->find($claseId);
        if (! $class) {
            return response()->json(['success' => false, 'message' => 'Clase no encontrada.'], 404);
        }

        try {
            $payload = $this->service->getClassTimesPayload($class);

            return response()->json([
                'success' => true,
                'data'    => $payload,
            ]);
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * API: Guardar tiempos de producción modificados para UNA clase activa.
     * Blindado: transacción atómica, lockForUpdate, control de concurrencia, sin tocar metas iniciadas.
     */
    public function saveClassTimes(Request $request, int $claseId): JsonResponse
    {
        $class = Clase::query()->find($claseId);
        if (! $class) {
            return response()->json(['success' => false, 'message' => 'Clase no encontrada.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'times'           => 'required|array|min:1',
            'reason_category' => ['required', 'string', Rule::in(array_keys(TiempoProduccionLog::REASON_CATEGORIES))],
            'reason_detail'   => 'nullable|string|max:500',
            'updated_token'   => 'nullable|string|max:40',
        ], [
            'times.required'           => 'Debes enviar al menos un tiempo de producción.',
            'reason_category.required' => 'Selecciona el motivo de la modificación.',
            'reason_category.in'       => 'La categoría de motivo no es válida.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $reasonCategory = (string) $request->input('reason_category');
        $reasonDetail = trim((string) $request->input('reason_detail', ''));
        if ($reasonCategory === 'otro' && mb_strlen($reasonDetail, 'UTF-8') < 5) {
            return response()->json([
                'success' => false,
                'message' => 'Cuando el motivo es "Otro", especifica una breve descripción (mínimo 5 caracteres).',
            ], 422);
        }

        $result = $this->service->saveClassTimes(
            $class,
            (array) $request->input('times', []),
            $reasonCategory,
            $reasonDetail !== '' ? $reasonDetail : null,
            $request->input('updated_token')
        );

        $status = (int) ($result['status'] ?? 200);
        unset($result['status']);

        return response()->json($result, $status);
    }

    /**
     * API: Obtener matriz completa de Plantillas Maestras de Tiempos Estándar.
     */
    public function getTemplates(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'catalog' => $this->service->getTemplateCatalogPayload(),
        ]);
    }

    /**
     * API: Guardar tiempos en la Plantilla Maestra (aplica solo a futuras OTs).
     */
    public function saveTemplate(Request $request): JsonResponse
    {
        $isMatrixPayload = $request->has('times_by_size') && is_array($request->input('times_by_size'));

        $rules = [
            'tipo_base'       => 'required|string|max:60',
            'reason_category' => ['required', 'string', Rule::in(array_keys(TiempoProduccionLog::REASON_CATEGORIES))],
            'reason_detail'   => 'nullable|string|max:500',
        ];
        if ($isMatrixPayload) {
            $rules['times_by_size'] = 'required|array|min:1';
        } else {
            $rules['tamanio'] = 'required|string|max:20';
            $rules['times'] = 'required|array|min:1';
        }

        $validator = Validator::make($request->all(), $rules, [
            'tipo_base.required'       => 'Selecciona una familia de clase.',
            'tamanio.required'         => 'Selecciona un tamaño.',
            'times.required'           => 'Debes enviar al menos un tiempo estándar.',
            'times_by_size.required'   => 'Debes enviar al menos un tiempo estándar.',
            'reason_category.required' => 'Selecciona el motivo de la actualización.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $reasonCategory = (string) $request->input('reason_category');
        $reasonDetail = trim((string) $request->input('reason_detail', ''));
        if ($reasonCategory === 'otro' && mb_strlen($reasonDetail, 'UTF-8') < 5) {
            return response()->json([
                'success' => false,
                'message' => 'Cuando el motivo es "Otro", especifica una breve descripción (mínimo 5 caracteres).',
            ], 422);
        }

        if ($isMatrixPayload) {
            $result = $this->service->saveFamilyMatrixTimes(
                (string) $request->input('tipo_base'),
                (array) $request->input('times_by_size', []),
                $reasonCategory,
                $reasonDetail !== '' ? $reasonDetail : null
            );
        } else {
            $result = $this->service->saveTemplateTimes(
                (string) $request->input('tipo_base'),
                (string) $request->input('tamanio'),
                (array) $request->input('times', []),
                $reasonCategory,
                $reasonDetail !== '' ? $reasonDetail : null
            );
        }

        $status = (int) ($result['status'] ?? 200);
        unset($result['status']);

        return response()->json($result, $status);
    }

    /**
     * API: Bitácora paginada de modificaciones de tiempos de producción.
     */
    public function listLogs(Request $request): JsonResponse
    {
        if (! TiempoProduccionLog::tableExists()) {
            return response()->json([
                'success' => true,
                'logs'    => [],
                'meta'    => ['current_page' => 1, 'last_page' => 1, 'total' => 0],
            ]);
        }

        $scope = trim((string) $request->query('scope', 'all'));
        $search = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 20), 10), 50);

        $query = TiempoProduccionLog::query()->orderByDesc('created_at')->orderByDesc('id');

        if (in_array($scope, [TiempoProduccionLog::SCOPE_OT_CLASE, TiempoProduccionLog::SCOPE_PLANTILLA], true)) {
            $query->where('scope', '=', $scope, 'and');
        }

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('id_ot', 'LIKE', $like)
                    ->orWhere('clase_nombre', 'LIKE', $like)
                    ->orWhere('modified_by_name', 'LIKE', $like)
                    ->orWhere('modified_by_matricula', 'LIKE', $like)
                    ->orWhere('reason_detail', 'LIKE', $like);
            });
        }

        $paginator = $query->paginate($perPage);

        $items = $paginator->getCollection()->map(function (TiempoProduccionLog $log) {
            return [
                'id'                   => (int) $log->id,
                'scope'                => (string) $log->scope,
                'scope_label'          => $log->scope === TiempoProduccionLog::SCOPE_PLANTILLA ? 'Plantilla Maestra' : 'O.T. / Clase',
                'id_ot'                => $log->id_ot,
                'id_clase'             => $log->id_clase,
                'clase_nombre'         => (string) ($log->clase_nombre ?? ''),
                'tamanio'              => (string) ($log->tamanio ?? ''),
                'modified_by_matricula' => (string) $log->modified_by_matricula,
                'modified_by_name'     => (string) $log->modified_by_name,
                'reason_category'      => (string) $log->reason_category,
                'reason_label'         => TiempoProduccionLog::categoryLabel($log->reason_category),
                'reason_detail'        => $log->reason_detail,
                'changes'              => is_array($log->changes_json) ? $log->changes_json : [],
                'fechas_recalculadas'  => (bool) $log->fechas_recalculadas,
                'created_at'           => $log->created_at ? $log->created_at->format('d/m/Y H:i') : '',
            ];
        })->values()->all();

        return response()->json([
            'success' => true,
            'logs'    => $items,
            'meta'    => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    /**
     * Compatibilidad con `ClassController` y `WOController`:
     * Obtiene los tiempos estándar vigentes (desde `catalogo_tiempos_estandar` con fallback).
     *
     * @param  mixed  $class
     */
    public function getProductionTimes($class)
    {
        if (! $class instanceof Clase) {
            return null;
        }

        return $this->service->getStandardTimesForClass($class);
    }

    /**
     * Compatibilidad con `ClassController::store`, `ClassController::edit` y `WOController::updateMasterWO`:
     * Inicializa o actualiza tiempos estándar para una clase recién creada o editada.
     *
     * @param  mixed  $class
     */
    public function setProductionTimes($class)
    {
        if (! $class instanceof Clase) {
            return;
        }

        $productionTimes = $this->getProductionTimes($class);
        if ($productionTimes !== null) {
            foreach ($productionTimes as $process => $time) {
                $processName = $this->get_processName($process);
                $tiempo = TiempoProduccion::query()
                    ->where('id_clase', '=', $class->id, 'and')
                    ->where('proceso', '=', $processName, 'and')
                    ->first();

                if ($tiempo) {
                    if ($tiempo->tamanio == $class->tamanio) {
                        $tiempo->tiempo = ((int) $tiempo->tiempo !== 0) ? $tiempo->tiempo : (string) $time;
                    } else {
                        $tiempo->tiempo = (string) $time;
                    }
                    $tiempo->tamanio = (string) ($class->tamanio ?? 'Chico');
                } else {
                    $tiempo = new TiempoProduccion();
                    $tiempo->id_clase = $class->id;
                    $tiempo->clase = $class->nombre;
                    $tiempo->tamanio = (string) ($class->tamanio ?? 'Chico');
                    $tiempo->proceso = $processName;
                    $tiempo->tiempo = (string) $time;
                }
                $tiempo->save();
            }
        }
    }

    /**
     * Endpoint legado `POST /tiemposProduccion` redirigido al flujo blindado (por si algún cliente antiguo lo llama).
     */
    public function store(Request $request)
    {
        $classObj = Clase::query()
            ->where('nombre', '=', $request->input('class'), 'and')
            ->where('id_ot', '=', $request->input('workOrder'), 'and')
            ->first();

        if (! $classObj) {
            return redirect()->back()->with('error', 'Clase no encontrada.');
        }

        $times = [];
        foreach ($request->except(['_token', 'class', 'workOrder', 'reason_category', 'reason_detail']) as $key => $value) {
            $times[$key] = $value;
        }

        $res = $this->service->saveClassTimes(
            $classObj,
            $times,
            (string) $request->input('reason_category', 'ajuste_ingenieria'),
            $request->input('reason_detail'),
            null
        );

        if (! ($res['success'] ?? false)) {
            return redirect()->back()->with('error', $res['message'] ?? 'No se pudieron actualizar los tiempos.');
        }

        $clase = $request->input('class');

        return redirect()->route('showTimes', compact('clase'))
            ->with('success', $res['message'] ?? 'Tiempos de producción actualizados correctamente.');
    }

    /**
     * @param  mixed  $processName
     */
    public function get_processName($processName)
    {
        return ProductionTimesService::toTiempoKey((string) $processName);
    }

    /**
     * @param  mixed  $processName
     */
    public function get_processNormalName($processName)
    {
        return ProductionTimesService::toDisplayName((string) $processName);
    }
}
