<?php

namespace App\Http\Controllers;

use App\Models\Clase;
use App\Models\Maquinas;
use App\Models\MetaModificationLog;
use App\Models\Metas;
use App\Models\Orden_trabajo;
use App\Models\ProductionDateContingency;
use App\Models\SystemLog;
use App\Models\User;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OperatorReportsController extends Controller
{
    /** Ventana máxima de antigüedad (en días) permitida para modificar/eliminar reportes. */
    public const MAX_EDITABLE_DAYS = 14;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (auth()->check() && ! in_array((string) auth()->user()->perfil, ['1', '3', '10', '0'], true)) {
                abort(403, 'Acceso denegado: solo Master, Supervisor de Producción y Sistemas pueden acceder a este módulo.');
            }

            return $next($request);
        });
    }

    /**
     * Vista principal de Modificación de Reportes de Operadores y Control de Contingencias.
     */
    public function index()
    {
        $operators = User::query()
            ->select(['matricula', 'nombre', 'a_paterno', 'a_materno', 'perfil'])
            ->where(function ($q) {
                $q->where('perfil', '=', '9', 'and')
                    ->orWhereIn('matricula', function ($sub) {
                        $sub->select('id_usuario')->from('metas')->distinct();
                    });
            })
            ->orderBy('a_paterno')
            ->orderBy('nombre')
            ->get()
            ->map(function (User $u) {
                $fullName = trim($u->a_paterno.' '.$u->a_materno.' '.$u->nombre);

                return [
                    'matricula' => (string) $u->matricula,
                    'nombre' => $fullName !== '' ? $fullName : (string) $u->matricula,
                ];
            })
            ->values();

        $cutoffDate = now()->subDays(self::MAX_EDITABLE_DAYS)->format('Y-m-d');

        $processes = Metas::query()
            ->join('clases as c', 'metas.id_clase', '=', 'c.id')
            ->where('c.finalizada', '=', 0, 'and')
            ->where('metas.fecha', '>=', $cutoffDate, 'and')
            ->select('metas.proceso')
            ->distinct()
            ->whereNotNull('metas.proceso')
            ->orderBy('metas.proceso')
            ->pluck('metas.proceso')
            ->values();

        $machinesFromDb = Metas::query()
            ->join('clases as c', 'metas.id_clase', '=', 'c.id')
            ->where('c.finalizada', '=', 0, 'and')
            ->where('metas.fecha', '>=', $cutoffDate, 'and')
            ->select('metas.maquina')
            ->distinct()
            ->whereNotNull('metas.maquina')
            ->where('metas.maquina', '!=', '', 'and')
            ->orderBy('metas.maquina')
            ->pluck('metas.maquina')
            ->map(fn ($m) => (string) $m)
            ->values();

        $activeContingencies = ProductionDateContingency::getAllActive();

        return view('processes_views.operator_reports', [
            'operators' => $operators,
            'processes' => $processes,
            'machines' => $machinesFromDb,
            'reasonCategories' => MetaModificationLog::REASON_CATEGORIES,
            'activeContingenciesCount' => $activeContingencies->count(),
            'serverToday' => now()->format('Y-m-d'),
            'minEditableDate' => $cutoffDate,
            'maxEditableDays' => self::MAX_EDITABLE_DAYS,
            'tablesReady' => ProductionDateContingency::tableExists() && MetaModificationLog::tableExists(),
        ]);
    }

    /**
     * Listado paginado y filtrable de reportes de operadores (metas).
     */
    public function listReports(Request $request): JsonResponse
    {
        try {
            $perPage = min(max((int) $request->input('per_page', 25), 10), 100);
            $search = trim((string) $request->input('search', ''));
            $ot = trim((string) $request->input('ot', ''));
            $fechaInicio = trim((string) $request->input('fecha_inicio', ''));
            $fechaFin = trim((string) $request->input('fecha_fin', ''));
            $proceso = trim((string) $request->input('proceso', ''));
            $maquina = trim((string) $request->input('maquina', ''));
            $estadoFiltro = trim((string) $request->input('estado_filtro', 'all'));

            $cutoffDate = now()->subDays(self::MAX_EDITABLE_DAYS)->format('Y-m-d');

            $query = Metas::query()
                ->join('clases as c', 'metas.id_clase', '=', 'c.id')
                ->leftJoin('users as u', 'metas.id_usuario', '=', 'u.matricula')
                ->leftJoin('orden_trabajo as ot_tbl', 'metas.id_ot', '=', 'ot_tbl.id')
                ->leftJoin('molduras as m', 'ot_tbl.id_moldura', '=', 'm.id')
                ->where('c.finalizada', '=', 0, 'and')
                ->where('metas.fecha', '>=', $cutoffDate, 'and')
                ->select([
                    'metas.id',
                    'metas.id_ot',
                    'metas.id_usuario',
                    'metas.fecha',
                    'metas.h_inicio',
                    'metas.h_termino',
                    'metas.t_estandar',
                    'metas.meta',
                    'metas.resultado',
                    'metas.maquina',
                    'metas.id_clase',
                    'metas.proceso',
                    'metas.created_at',
                    'metas.updated_at',
                    'u.nombre as op_nombre',
                    'u.a_paterno as op_paterno',
                    'u.a_materno as op_materno',
                    'c.nombre as clase_nombre',
                    'm.nombre as moldura_nombre',
                ]);

            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like, $search) {
                    $q->where('metas.id_usuario', 'LIKE', $like)
                        ->orWhere('u.nombre', 'LIKE', $like)
                        ->orWhere('u.a_paterno', 'LIKE', $like)
                        ->orWhere('u.a_materno', 'LIKE', $like)
                        ->orWhereRaw("CONCAT_WS(' ', u.nombre, u.a_paterno, u.a_materno) LIKE ?", [$like])
                        ->orWhereRaw("CONCAT_WS(' ', u.a_paterno, u.a_materno, u.nombre) LIKE ?", [$like]);
                    if (ctype_digit($search)) {
                        $q->orWhere('metas.id', '=', (int) $search);
                    }
                });
            }

            if ($ot !== '') {
                $query->where('metas.id_ot', 'LIKE', '%'.$ot.'%', 'and');
            }

            if ($fechaInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
                $query->where('metas.fecha', '>=', $fechaInicio, 'and');
            }

            if ($fechaFin !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
                $query->where('metas.fecha', '<=', $fechaFin, 'and');
            }

            if ($proceso !== '' && $proceso !== 'Todos') {
                $query->where('metas.proceso', '=', $proceso, 'and');
            }

            if ($maquina !== '' && $maquina !== 'Todas') {
                $query->where('metas.maquina', '=', $maquina, 'and');
            }

            $logsTableReady = MetaModificationLog::tableExists();

            if ($estadoFiltro === 'active') {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('maquinas')
                        ->whereColumn('maquinas.id_meta', 'metas.id');
                });
            } elseif ($estadoFiltro === 'empty') {
                $query->where(function ($q) {
                    $q->whereNull('metas.resultado')
                        ->orWhere('metas.resultado', '<=', 0);
                });
            } elseif ($estadoFiltro === 'modified' && $logsTableReady) {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('meta_modification_logs')
                        ->whereColumn('meta_modification_logs.meta_id', 'metas.id')
                        ->where('meta_modification_logs.action_type', '=', MetaModificationLog::ACTION_UPDATED);
                });
            } elseif ($estadoFiltro === 'backdated' && $logsTableReady) {
                $query->whereExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('meta_modification_logs')
                        ->whereColumn('meta_modification_logs.meta_id', 'metas.id')
                        ->where('meta_modification_logs.action_type', '=', MetaModificationLog::ACTION_BACKDATED_CREATED);
                });
            }

            $paginator = $query
                ->orderByDesc('metas.fecha')
                ->orderByDesc('metas.id')
                ->paginate($perPage);

            $metaIds = $paginator->getCollection()->pluck('id')->all();

            // Verificar qué metas están activas en `maquinas`
            $activeMetaIds = [];
            if (! empty($metaIds)) {
                $activeMetaIds = Maquinas::query()
                    ->whereIn('id_meta', $metaIds)
                    ->pluck('id_meta')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->flip()
                    ->all();
            }

            // Enriquecer con resumen de auditoría (1 sola consulta)
            $auditByMeta = [];
            if (! empty($metaIds) && $logsTableReady) {
                $logs = MetaModificationLog::query()
                    ->whereIn('meta_id', $metaIds)
                    ->orderByDesc('created_at')
                    ->get(['meta_id', 'action_type', 'modified_by_name', 'reason_category', 'created_at']);

                foreach ($logs as $log) {
                    $mid = (int) $log->meta_id;
                    if (! isset($auditByMeta[$mid])) {
                        $auditByMeta[$mid] = [
                            'modifications_count' => 0,
                            'is_backdated' => false,
                            'last_modified_at' => null,
                            'last_modified_by' => null,
                        ];
                    }
                    if ($log->action_type === MetaModificationLog::ACTION_UPDATED) {
                        $auditByMeta[$mid]['modifications_count']++;
                        if ($auditByMeta[$mid]['last_modified_at'] === null) {
                            $auditByMeta[$mid]['last_modified_at'] = $log->created_at?->format('d/m/Y H:i');
                            $auditByMeta[$mid]['last_modified_by'] = $log->modified_by_name;
                        }
                    } elseif ($log->action_type === MetaModificationLog::ACTION_BACKDATED_CREATED) {
                        $auditByMeta[$mid]['is_backdated'] = true;
                    }
                }
            }

            $rows = $paginator->getCollection()->map(function ($row) use ($activeMetaIds, $auditByMeta) {
                $mid = (int) $row->id;
                $audit = $auditByMeta[$mid] ?? [
                    'modifications_count' => 0,
                    'is_backdated' => false,
                    'last_modified_at' => null,
                    'last_modified_by' => null,
                ];
                $fullName = trim(($row->op_paterno ?? '').' '.($row->op_materno ?? '').' '.($row->op_nombre ?? ''));
                $hInicio = substr((string) $row->h_inicio, 0, 5);
                $hTermino = substr((string) $row->h_termino, 0, 5);
                $resultado = (float) ($row->resultado ?? 0);

                return [
                    'id' => $mid,
                    'id_ot' => (string) $row->id_ot,
                    'moldura' => $row->moldura_nombre ?? '',
                    'clase' => $row->clase_nombre ?? '',
                    'id_clase' => $row->id_clase ? (int) $row->id_clase : null,
                    'proceso' => (string) $row->proceso,
                    'maquina' => (string) ($row->maquina ?? ''),
                    'maquina_display' => str_replace('_', ' y ', (string) ($row->maquina ?? '---')),
                    'id_usuario' => (string) $row->id_usuario,
                    'operador_nombre' => $fullName !== '' ? $fullName : 'Sin nombre registrado',
                    'fecha' => (string) $row->fecha,
                    'fecha_display' => $row->fecha ? Carbon::parse($row->fecha)->format('d/m/Y') : '---',
                    'h_inicio' => $hInicio,
                    'h_termino' => $hTermino,
                    'turno_label' => $this->resolveShiftLabel($hInicio, $hTermino),
                    't_estandar' => (int) ($row->t_estandar ?? 0),
                    'meta' => round((float) ($row->meta ?? 0), 2),
                    'resultado' => round($resultado, 2),
                    'is_active' => isset($activeMetaIds[$mid]),
                    'can_delete_hint' => $resultado <= 0,
                    'modifications_count' => $audit['modifications_count'],
                    'is_backdated' => $audit['is_backdated'],
                    'last_modified_at' => $audit['last_modified_at'],
                    'last_modified_by' => $audit['last_modified_by'],
                ];
            })->values();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al listar reportes de operadores', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al consultar los reportes de operadores.',
            ], 500);
        }
    }

    /**
     * Detalle completo de una meta + conteo real de piezas + historial de modificaciones.
     */
    public function showReportDetail(int $metaId): JsonResponse
    {
        try {
            $meta = Metas::query()->find($metaId);
            if (! $meta) {
                return response()->json(['success' => false, 'message' => 'El reporte especificado no existe.'], 404);
            }

            $piecesCount = $this->countRegisteredPieces($meta);
            $hasPieces = $piecesCount > 0 || ((float) ($meta->resultado ?? 0)) > 0;
            $isActive = Maquinas::query()->where('id_meta', '=', $meta->id, 'and')->exists();
            $operator = User::query()->where('matricula', '=', $meta->id_usuario, 'and')->first();
            $clase = $meta->id_clase ? Clase::query()->find($meta->id_clase) : null;
            $ot = Orden_trabajo::query()->with('moldura')->find($meta->id_ot);

            $history = [];
            if (MetaModificationLog::tableExists()) {
                $history = MetaModificationLog::query()
                    ->where('meta_id', '=', $meta->id, 'and')
                    ->orderByDesc('created_at')
                    ->get()
                    ->map(fn (MetaModificationLog $log) => $this->formatAuditLog($log))
                    ->values()
                    ->all();
            }

            return response()->json([
                'success' => true,
                'report' => [
                    'id' => (int) $meta->id,
                    'id_ot' => (string) $meta->id_ot,
                    'moldura' => $ot?->moldura?->nombre ?? '',
                    'clase' => $clase?->nombre ?? '',
                    'id_clase' => $meta->id_clase ? (int) $meta->id_clase : null,
                    'proceso' => (string) $meta->proceso,
                    'maquina' => (string) ($meta->maquina ?? ''),
                    'maquina_display' => str_replace('_', ' y ', (string) ($meta->maquina ?? '')),
                    'id_usuario' => (string) $meta->id_usuario,
                    'operador_nombre' => $operator ? trim($operator->a_paterno.' '.$operator->a_materno.' '.$operator->nombre) : '',
                    'fecha' => (string) $meta->fecha,
                    'h_inicio' => substr((string) $meta->h_inicio, 0, 5),
                    'h_termino' => substr((string) $meta->h_termino, 0, 5),
                    't_estandar' => (int) ($meta->t_estandar ?? 0),
                    'meta' => round((float) ($meta->meta ?? 0), 2),
                    'resultado' => round((float) ($meta->resultado ?? 0), 2),
                    'pieces_count' => $piecesCount,
                    'has_pieces' => $hasPieces,
                    'is_active' => $isActive,
                ],
                'history' => $history,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al consultar detalle del reporte de operador', [
                'user_id' => auth()->id(),
                'meta_id' => $metaId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al obtener el detalle del reporte.'], 500);
        }
    }

    /**
     * Modificación controlada de un reporte de operador con auditoría Antes -> Después.
     */
    public function updateReport(Request $request, int $metaId): JsonResponse
    {
        $validCategories = array_keys(MetaModificationLog::REASON_CATEGORIES);

        $validated = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'h_inicio' => ['required', 'date_format:H:i'],
            'h_termino' => ['required', 'date_format:H:i'],
            'maquina' => ['required', 'string', 'max:50'],
            'id_usuario' => ['required', 'string', 'max:50', 'exists:users,matricula'],
            'reason_category' => ['required', 'string', Rule::in($validCategories)],
            'reason_detail' => ['required', 'string', 'min:10', 'max:1000'],
            'id_ot' => ['nullable', 'string', 'max:50'],
            'proceso' => ['nullable', 'string', 'max:120'],
        ], [
            'fecha.before_or_equal' => 'No se permite asignar una fecha futura al reporte.',
            'id_usuario.exists' => 'La matrícula del operador seleccionado no existe en el sistema.',
            'reason_detail.min' => 'Describe el motivo de la modificación con al menos 10 caracteres.',
        ]);

        DB::beginTransaction();
        try {
            $meta = Metas::query()->lockForUpdate()->find($metaId);
            if (! $meta) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'El reporte no fue encontrado.'], 404);
            }

            $scopeCheck = $this->checkEditableScope($meta);
            if (! $scopeCheck['allowed']) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => $scopeCheck['message']], 422);
            }

            $piecesCount = $this->countRegisteredPieces($meta);
            $hasPieces = $piecesCount > 0 || ((float) ($meta->resultado ?? 0)) > 0;

            $newStart = DateTime::createFromFormat('H:i', $validated['h_inicio'])->format('H:i:s');
            $newEnd = DateTime::createFromFormat('H:i', $validated['h_termino'])->format('H:i:s');
            $newMachine = trim($validated['maquina']);
            $newOperator = trim($validated['id_usuario']);
            $newDate = $validated['fecha'];

            $oldOperatorUser = User::query()->where('matricula', '=', $meta->id_usuario, 'and')->first();
            $newOperatorUser = User::query()->where('matricula', '=', $newOperator, 'and')->first();

            $oldSnapshot = [
                'fecha' => (string) $meta->fecha,
                'h_inicio' => substr((string) $meta->h_inicio, 0, 5),
                'h_termino' => substr((string) $meta->h_termino, 0, 5),
                'maquina' => (string) ($meta->maquina ?? ''),
                'id_usuario' => (string) $meta->id_usuario,
                'operador_nombre' => $oldOperatorUser ? trim($oldOperatorUser->a_paterno.' '.$oldOperatorUser->nombre) : (string) $meta->id_usuario,
                'id_ot' => (string) $meta->id_ot,
                'proceso' => (string) $meta->proceso,
                'meta' => round((float) ($meta->meta ?? 0), 2),
            ];

            // Validar ocupación de máquina si el reporte sigue activo y cambió la máquina
            $activeMachineRows = Maquinas::query()->where('id_meta', '=', $meta->id, 'and')->get();
            $isActive = $activeMachineRows->isNotEmpty();

            if ($isActive && (string) $meta->maquina !== $newMachine) {
                $conflict = $this->findMachineConflict($newMachine, (int) $meta->id);
                if ($conflict) {
                    DB::rollBack();
                    $disp = str_replace('_', ' y ', (string) $conflict->maquina);

                    return response()->json([
                        'success' => false,
                        'message' => "La máquina {$disp} está ocupada actualmente en otro reporte activo ({$conflict->proceso}). Libérala primero o elige otra máquina.",
                    ], 422);
                }
            }

            // Si tiene 0 piezas, opcionalmente permitir cambiar proceso si fue enviado
            if (! $hasPieces && ! empty($validated['proceso']) && trim($validated['proceso']) !== (string) $meta->proceso) {
                $meta->proceso = trim($validated['proceso']);
            }

            $hoursOrMachineChanged = (substr((string) $meta->h_inicio, 0, 5) !== $validated['h_inicio'])
                || (substr((string) $meta->h_termino, 0, 5) !== $validated['h_termino'])
                || ((string) $meta->maquina !== $newMachine)
                || ($oldSnapshot['proceso'] !== (string) $meta->proceso);

            $meta->fecha = $newDate;
            $meta->h_inicio = $newStart;
            $meta->h_termino = $newEnd;
            $meta->maquina = $newMachine;
            $meta->id_usuario = $newOperator;

            if ($hoursOrMachineChanged) {
                $clase = $meta->id_clase ? Clase::query()->find($meta->id_clase) : null;
                if ($clase) {
                    try {
                        /** @var ProcessProductionController $prodCtrl */
                        $prodCtrl = app(ProcessProductionController::class);
                        $prodCtrl->calculateMeta($meta, $newStart, $newEnd, $clase, $newMachine);
                    } catch (\Throwable $calcEx) {
                        Log::warning('No se pudo recalcular meta automáticamente, conservando valor actual', [
                            'meta_id' => $meta->id,
                            'error' => $calcEx->getMessage(),
                        ]);
                        $meta->save();
                    }
                } else {
                    $meta->save();
                }
            } else {
                $meta->save();
            }

            // Sincronizar tabla `maquinas` si el reporte sigue activo
            if ($isActive) {
                foreach ($activeMachineRows as $mRow) {
                    $mRow->maquina = $newMachine;
                    $mRow->proceso = (string) $meta->proceso;
                    $mRow->save();
                }
            }

            $newSnapshot = [
                'fecha' => (string) $meta->fecha,
                'h_inicio' => substr((string) $meta->h_inicio, 0, 5),
                'h_termino' => substr((string) $meta->h_termino, 0, 5),
                'maquina' => (string) ($meta->maquina ?? ''),
                'id_usuario' => (string) $meta->id_usuario,
                'operador_nombre' => $newOperatorUser ? trim($newOperatorUser->a_paterno.' '.$newOperatorUser->nombre) : $newOperator,
                'id_ot' => (string) $meta->id_ot,
                'proceso' => (string) $meta->proceso,
                'meta' => round((float) ($meta->meta ?? 0), 2),
            ];

            // Verificar que haya habido al menos un cambio real
            $changedKeys = [];
            foreach (['fecha', 'h_inicio', 'h_termino', 'maquina', 'id_usuario', 'id_ot', 'proceso'] as $k) {
                if ((string) ($oldSnapshot[$k] ?? '') !== (string) ($newSnapshot[$k] ?? '')) {
                    $changedKeys[] = $k;
                }
            }

            if (empty($changedKeys)) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'No se detectaron cambios respecto a los datos actuales del reporte.',
                ], 422);
            }

            $modifier = auth()->user();
            $modifierName = trim($modifier->nombre.' '.$modifier->a_paterno.' '.$modifier->a_materno);

            MetaModificationLog::safeRecord([
                'meta_id' => $meta->id,
                'action_type' => MetaModificationLog::ACTION_UPDATED,
                'ot' => (string) $meta->id_ot,
                'proceso' => (string) $meta->proceso,
                'operator_matricula' => (string) $meta->id_usuario,
                'modified_by_matricula' => (string) $modifier->matricula,
                'modified_by_name' => $modifierName,
                'reason_category' => $validated['reason_category'],
                'reason_detail' => trim($validated['reason_detail']),
                'old_values' => $oldSnapshot,
                'new_values' => $newSnapshot,
                'source' => MetaModificationLog::SOURCE_SUPERVISOR_PANEL,
            ]);

            $claseNombre = $meta->id_clase ? (Clase::query()->find($meta->id_clase)?->nombre ?? '') : '';
            $summaryDiff = implode(', ', array_map(fn ($k) => "{$k}: {$oldSnapshot[$k]} → {$newSnapshot[$k]}", $changedKeys));

            SystemLog::create([
                'user_matricula' => (string) $modifier->matricula,
                'action' => 'Modificación de Reporte de Operador',
                'details' => "Meta #{$meta->id} modificada ({$summaryDiff}). Motivo [".MetaModificationLog::categoryLabel($validated['reason_category']).']: '.trim($validated['reason_detail']),
                'ot' => (string) $meta->id_ot,
                'clase' => $claseNombre,
                'proceso' => (string) $meta->proceso,
                'maquina' => (string) $meta->maquina,
                'h_inicio' => now()->format('H:i:s'),
                'h_termino' => now()->format('H:i:s'),
                'id_ot' => (string) $meta->id_ot,
                'id_clase' => $meta->id_clase,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Reporte #{$meta->id} actualizado y registrado en el historial de auditoría.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al modificar reporte de operador', [
                'user_id' => auth()->id(),
                'meta_id' => $metaId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al guardar la modificación del reporte.',
            ], 500);
        }
    }

    /**
     * Elimina únicamente reportes vacíos (0 piezas registradas) dejando respaldo completo en auditoría.
     */
    public function deleteEmptyReport(Request $request, int $metaId): JsonResponse
    {
        $validCategories = array_keys(MetaModificationLog::REASON_CATEGORIES);

        $validated = $request->validate([
            'reason_category' => ['required', 'string', Rule::in($validCategories)],
            'reason_detail' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason_detail.min' => 'Describe el motivo de eliminación con al menos 10 caracteres.',
        ]);

        DB::beginTransaction();
        try {
            $meta = Metas::query()->lockForUpdate()->find($metaId);
            if (! $meta) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'El reporte especificado no existe.'], 404);
            }

            $scopeCheck = $this->checkEditableScope($meta);
            if (! $scopeCheck['allowed']) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => $scopeCheck['message']], 422);
            }

            $piecesCount = $this->countRegisteredPieces($meta);
            if ($piecesCount > 0 || ((float) ($meta->resultado ?? 0)) > 0) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar este reporte porque ya cuenta con piezas registradas. Solo pueden eliminarse reportes vacíos (0 piezas).',
                ], 422);
            }

            $operatorUser = User::query()->where('matricula', '=', $meta->id_usuario, 'and')->first();
            $claseNombre = $meta->id_clase ? (Clase::query()->find($meta->id_clase)?->nombre ?? '') : '';

            $oldSnapshot = [
                'fecha' => (string) $meta->fecha,
                'h_inicio' => substr((string) $meta->h_inicio, 0, 5),
                'h_termino' => substr((string) $meta->h_termino, 0, 5),
                'maquina' => (string) ($meta->maquina ?? ''),
                'id_usuario' => (string) $meta->id_usuario,
                'operador_nombre' => $operatorUser ? trim($operatorUser->a_paterno.' '.$operatorUser->nombre) : (string) $meta->id_usuario,
                'id_ot' => (string) $meta->id_ot,
                'clase' => $claseNombre,
                'proceso' => (string) $meta->proceso,
                'meta' => round((float) ($meta->meta ?? 0), 2),
                'resultado' => 0,
            ];

            $modifier = auth()->user();
            $modifierName = trim($modifier->nombre.' '.$modifier->a_paterno.' '.$modifier->a_materno);

            // 1. Registrar respaldo inmutable en auditoría ANTES de borrar
            MetaModificationLog::safeRecord([
                'meta_id' => $meta->id,
                'action_type' => MetaModificationLog::ACTION_DELETED,
                'ot' => (string) $meta->id_ot,
                'proceso' => (string) $meta->proceso,
                'operator_matricula' => (string) $meta->id_usuario,
                'modified_by_matricula' => (string) $modifier->matricula,
                'modified_by_name' => $modifierName,
                'reason_category' => $validated['reason_category'],
                'reason_detail' => trim($validated['reason_detail']),
                'old_values' => $oldSnapshot,
                'new_values' => null,
                'source' => MetaModificationLog::SOURCE_SUPERVISOR_PANEL,
            ]);

            // 2. Liberar máquina ocupada si existía
            Maquinas::query()->where('id_meta', '=', $meta->id, 'and')->delete();

            // 3. Eliminar la meta vacía
            $deletedId = $meta->id;
            $meta->delete();

            // 4. Registrar en bitácora global
            SystemLog::create([
                'user_matricula' => (string) $modifier->matricula,
                'action' => 'Eliminación de Reporte Vacío',
                'details' => "Se eliminó reporte vacío #{$deletedId} (Operador: {$oldSnapshot['id_usuario']}, Fecha: {$oldSnapshot['fecha']}, Máquina: {$oldSnapshot['maquina']}). Motivo: ".trim($validated['reason_detail']),
                'ot' => $oldSnapshot['id_ot'],
                'clase' => $claseNombre,
                'proceso' => $oldSnapshot['proceso'],
                'maquina' => $oldSnapshot['maquina'],
                'h_inicio' => now()->format('H:i:s'),
                'h_termino' => now()->format('H:i:s'),
                'id_ot' => $oldSnapshot['id_ot'],
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => "Reporte vacío #{$deletedId} eliminado correctamente y respaldado en auditoría.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al eliminar reporte vacío de operador', [
                'user_id' => auth()->id(),
                'meta_id' => $metaId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el reporte vacío.',
            ], 500);
        }
    }

    /**
     * Historial paginado de auditoría de modificaciones, eliminaciones y reportes extemporáneos.
     */
    public function listHistory(Request $request): JsonResponse
    {
        if (! MetaModificationLog::tableExists()) {
            return response()->json([
                'success' => true,
                'data' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 20, 'total' => 0],
            ]);
        }

        try {
            $perPage = min(max((int) $request->input('per_page', 20), 10), 100);
            $search = trim((string) $request->input('search', ''));
            $ot = trim((string) $request->input('ot', ''));
            $actionType = trim((string) $request->input('action_type', 'all'));
            $category = trim((string) $request->input('reason_category', 'all'));
            $fechaInicio = trim((string) $request->input('fecha_inicio', ''));
            $fechaFin = trim((string) $request->input('fecha_fin', ''));

            $query = MetaModificationLog::query();

            if ($search !== '') {
                $like = '%'.$search.'%';
                $query->where(function ($q) use ($like, $search) {
                    $q->where('operator_matricula', 'LIKE', $like)
                        ->orWhere('modified_by_matricula', 'LIKE', $like)
                        ->orWhere('modified_by_name', 'LIKE', $like)
                        ->orWhere('reason_detail', 'LIKE', $like);
                    if (ctype_digit($search)) {
                        $q->orWhere('meta_id', '=', (int) $search);
                    }
                });
            }

            if ($ot !== '') {
                $query->where('ot', 'LIKE', '%'.$ot.'%', 'and');
            }

            if ($actionType !== '' && $actionType !== 'all') {
                $query->where('action_type', '=', $actionType, 'and');
            }

            if ($category !== '' && $category !== 'all') {
                $query->where('reason_category', '=', $category, 'and');
            }

            if ($fechaInicio !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
                $query->whereDate('created_at', '>=', $fechaInicio);
            }

            if ($fechaFin !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
                $query->whereDate('created_at', '<=', $fechaFin);
            }

            $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

            $rows = $paginator->getCollection()
                ->map(fn (MetaModificationLog $log) => $this->formatAuditLog($log))
                ->values();

            return response()->json([
                'success' => true,
                'data' => $rows,
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al listar historial de modificaciones de reportes', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al consultar el historial de modificaciones.'], 500);
        }
    }

    /**
     * Consulta ventanas de contingencia activas e historial reciente.
     */
    public function listContingencies(): JsonResponse
    {
        if (! ProductionDateContingency::tableExists()) {
            return response()->json([
                'success' => true,
                'active' => [],
                'history' => [],
                'server_today' => now()->format('Y-m-d'),
                'server_time' => now()->format('H:i'),
            ]);
        }

        try {
            $now = now();
            $all = ProductionDateContingency::query()
                ->withCount('logs')
                ->orderByDesc('created_at')
                ->limit(40)
                ->get();

            $active = [];
            $history = [];

            foreach ($all as $c) {
                $isActive = $c->isCurrentlyActive($now);
                $item = [
                    'id' => (int) $c->id,
                    'enabled_by_matricula' => $c->enabled_by_matricula,
                    'enabled_by_name' => $c->enabled_by_name,
                    'scope' => $c->scope,
                    'allowed_matriculas' => $c->allowed_matriculas ?? [],
                    'min_allowed_date' => $c->min_allowed_date?->format('Y-m-d'),
                    'min_allowed_date_display' => $c->min_allowed_date?->format('d/m/Y'),
                    'expires_at' => $c->expires_at?->toIso8601String(),
                    'expires_at_display' => $c->expires_at?->format('d/m/Y H:i'),
                    'revoked_at_display' => $c->revoked_at?->format('d/m/Y H:i'),
                    'revoked_by_matricula' => $c->revoked_by_matricula,
                    'remaining_minutes' => $isActive ? max(1, (int) $now->diffInMinutes($c->expires_at, false)) : 0,
                    'reason' => $c->reason,
                    'reports_created_count' => (int) ($c->logs_count ?? 0),
                    'status' => $isActive ? 'active' : ($c->revoked_at ? 'revoked' : 'expired'),
                    'created_at_display' => $c->created_at?->format('d/m/Y H:i'),
                ];

                if ($isActive) {
                    $active[] = $item;
                } else {
                    $history[] = $item;
                }
            }

            return response()->json([
                'success' => true,
                'active' => $active,
                'history' => array_slice($history, 0, 20),
                'server_today' => $now->format('Y-m-d'),
                'server_time' => $now->format('H:i'),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error al listar ventanas de contingencia', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al consultar contingencias.'], 500);
        }
    }

    /**
     * Activa una nueva ventana de contingencia con expiración automática.
     */
    public function storeContingency(Request $request): JsonResponse
    {
        if (! ProductionDateContingency::tableExists()) {
            return response()->json([
                'success' => false,
                'message' => 'La tabla de contingencias aún no ha sido creada en la base de datos. Ejecuta la migración pendiente.',
            ], 503);
        }

        $validated = $request->validate([
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:720'],
            'min_allowed_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'scope' => ['required', Rule::in([ProductionDateContingency::SCOPE_GLOBAL, ProductionDateContingency::SCOPE_OPERATORS])],
            'allowed_matriculas' => ['nullable', 'array'],
            'allowed_matriculas.*' => ['string', 'max:50'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'min_allowed_date.before_or_equal' => 'La fecha mínima permitida no puede ser futura.',
            'reason.min' => 'Indica el motivo de la contingencia (mínimo 10 caracteres).',
        ]);

        $matriculas = [];
        if ($validated['scope'] === ProductionDateContingency::SCOPE_OPERATORS) {
            $matriculas = array_values(array_unique(array_filter(array_map('trim', $validated['allowed_matriculas'] ?? []))));
            if (empty($matriculas)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selecciona al menos un operador cuando el alcance es por operadores específicos.',
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $userName = trim($user->nombre.' '.$user->a_paterno.' '.$user->a_materno);
            $expiresAt = now()->addMinutes((int) $validated['duration_minutes']);

            $contingency = ProductionDateContingency::create([
                'enabled_by_matricula' => (string) $user->matricula,
                'enabled_by_name' => $userName,
                'scope' => $validated['scope'],
                'allowed_matriculas' => $validated['scope'] === ProductionDateContingency::SCOPE_OPERATORS ? $matriculas : null,
                'min_allowed_date' => $validated['min_allowed_date'],
                'expires_at' => $expiresAt,
                'reason' => trim($validated['reason']),
            ]);

            $scopeLabel = $validated['scope'] === ProductionDateContingency::SCOPE_GLOBAL
                ? 'Toda la planta'
                : 'Operadores: '.implode(', ', $matriculas);

            SystemLog::create([
                'user_matricula' => (string) $user->matricula,
                'action' => 'Contingencia de Fechas Habilitada',
                'details' => "Ventana #{$contingency->id} habilitada ({$scopeLabel}) desde {$validated['min_allowed_date']} hasta {$expiresAt->format('d/m/Y H:i')}. Motivo: ".trim($validated['reason']),
                'h_inicio' => now()->format('H:i:s'),
                'h_termino' => now()->format('H:i:s'),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Ventana de contingencia activada. Expirará automáticamente el '.$expiresAt->format('d/m/Y H:i').'.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al crear ventana de contingencia', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al habilitar la ventana de contingencia.'], 500);
        }
    }

    /**
     * Desactiva manualmente una ventana de contingencia antes de su vencimiento.
     */
    public function revokeContingency(int $contingencyId): JsonResponse
    {
        if (! ProductionDateContingency::tableExists()) {
            return response()->json(['success' => false, 'message' => 'Tabla de contingencias no disponible.'], 503);
        }

        DB::beginTransaction();
        try {
            $contingency = ProductionDateContingency::query()->lockForUpdate()->find($contingencyId);
            if (! $contingency) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'Ventana de contingencia no encontrada.'], 404);
            }

            if ($contingency->revoked_at !== null) {
                DB::rollBack();

                return response()->json(['success' => false, 'message' => 'Esta ventana ya fue desactivada anteriormente.'], 422);
            }

            $user = auth()->user();
            $contingency->revoked_at = now();
            $contingency->revoked_by_matricula = (string) $user->matricula;
            $contingency->save();

            SystemLog::create([
                'user_matricula' => (string) $user->matricula,
                'action' => 'Contingencia de Fechas Desactivada',
                'details' => "Se desactivó manualmente la ventana de contingencia #{$contingency->id} (originalmente vigente hasta {$contingency->expires_at?->format('d/m/Y H:i')}).",
                'h_inicio' => now()->format('H:i:s'),
                'h_termino' => now()->format('H:i:s'),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Ventana de contingencia desactivada correctamente.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al revocar contingencia', [
                'user_id' => auth()->id(),
                'contingency_id' => $contingencyId,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al desactivar la contingencia.'], 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Helpers Privados
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Valida que el reporte pertenezca a una O.T./Clase en proceso (finalizada = 0)
     * y dentro de la ventana máxima de 14 días (2 semanas).
     *
     * @return array{allowed: bool, message: ?string}
     */
    private function checkEditableScope(Metas $meta): array
    {
        $clase = $meta->id_clase ? Clase::query()->find($meta->id_clase) : null;
        if (! $clase || (int) ($clase->finalizada ?? 1) !== 0) {
            return [
                'allowed' => false,
                'message' => 'No se permite modificar ni eliminar reportes de una O.T. o clase que ya fue finalizada.',
            ];
        }

        $cutoffDate = now()->subDays(self::MAX_EDITABLE_DAYS)->format('Y-m-d');
        if ((string) $meta->fecha < $cutoffDate) {
            return [
                'allowed' => false,
                'message' => 'No se permite modificar ni eliminar reportes con más de '.self::MAX_EDITABLE_DAYS.' días de antigüedad (límite: '.Carbon::parse($cutoffDate)->format('d/m/Y').').',
            ];
        }

        return ['allowed' => true, 'message' => null];
    }

    private function countRegisteredPieces(Metas $meta): int
    {
        try {
            /** @var ProcessProductionController $prodCtrl */
            $prodCtrl = app(ProcessProductionController::class);
            $count = $prodCtrl->verifyNumbersOfPieces($meta);

            return (int) ceil((float) $count);
        } catch (\Throwable $e) {
            // Fallback conservador: si no se pudo consultar la tabla específica, usar resultado
            return ((float) ($meta->resultado ?? 0)) > 0 ? (int) ceil((float) $meta->resultado) : 0;
        }
    }

    private function findMachineConflict(string $targetMachine, int $ignoreMetaId): ?Maquinas
    {
        $parts = array_filter(array_map('trim', explode('_', $targetMachine)));
        $activeMachines = Maquinas::query()
            ->where('id_meta', '!=', $ignoreMetaId, 'and')
            ->get();

        foreach ($activeMachines as $m) {
            $existingParts = array_filter(array_map('trim', explode('_', (string) $m->maquina)));
            if ((string) $m->maquina === $targetMachine || ! empty(array_intersect($parts, $existingParts))) {
                return $m;
            }
        }

        return null;
    }

    private function resolveShiftLabel(string $start, string $end): string
    {
        if ($start === '06:00' && $end === '14:00') {
            return 'Mañana';
        }
        if ($start === '13:45' && ($end === '21:45' || $end === '18:45')) {
            return 'Mixto';
        }
        if ($start === '22:00' && $end === '06:00') {
            return 'Noche';
        }

        return 'Personalizado';
    }

    private function formatAuditLog(MetaModificationLog $log): array
    {
        $old = is_array($log->old_values) ? $log->old_values : [];
        $new = is_array($log->new_values) ? $log->new_values : [];

        $fieldLabels = [
            'fecha' => 'Fecha',
            'h_inicio' => 'Hora Inicio',
            'h_termino' => 'Hora Término',
            'maquina' => 'Máquina',
            'id_usuario' => 'Operador (Matrícula)',
            'id_ot' => 'O.T.',
            'proceso' => 'Proceso',
            'meta' => 'Meta (pzas)',
        ];

        $diffs = [];
        if ($log->action_type === MetaModificationLog::ACTION_UPDATED) {
            foreach ($fieldLabels as $key => $label) {
                $oldVal = array_key_exists($key, $old) ? (string) $old[$key] : null;
                $newVal = array_key_exists($key, $new) ? (string) $new[$key] : null;
                if ($oldVal !== $newVal) {
                    if ($key === 'maquina') {
                        $oldVal = str_replace('_', ' y ', (string) $oldVal);
                        $newVal = str_replace('_', ' y ', (string) $newVal);
                    } elseif ($key === 'fecha') {
                        $oldVal = $oldVal ? Carbon::parse($oldVal)->format('d/m/Y') : '---';
                        $newVal = $newVal ? Carbon::parse($newVal)->format('d/m/Y') : '---';
                    }
                    $diffs[] = [
                        'field' => $label,
                        'old' => $oldVal ?? '---',
                        'new' => $newVal ?? '---',
                    ];
                }
            }
        }

        return [
            'id' => (int) $log->id,
            'meta_id' => (int) $log->meta_id,
            'action_type' => $log->action_type,
            'ot' => $log->ot ?? '---',
            'proceso' => $log->proceso ?? '---',
            'operator_matricula' => $log->operator_matricula,
            'modified_by_matricula' => $log->modified_by_matricula,
            'modified_by_name' => $log->modified_by_name,
            'contingency_id' => $log->contingency_id,
            'reason_category' => $log->reason_category,
            'reason_category_label' => MetaModificationLog::categoryLabel($log->reason_category),
            'reason_detail' => $log->reason_detail,
            'source' => $log->source,
            'old_values' => $old,
            'new_values' => $new,
            'diffs' => $diffs,
            'created_at_display' => $log->created_at?->format('d/m/Y H:i'),
        ];
    }
}
