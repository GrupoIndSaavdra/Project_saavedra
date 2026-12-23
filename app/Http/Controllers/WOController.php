<?php

namespace App\Http\Controllers;

use App\Http\Requests\OTRequest;
use App\Models\Clase;
use App\Models\Fecha_proceso;
use App\Models\FundicionHistory;
use App\Models\LiberacionModeloFundicion;
use App\Models\Metas;
use App\Models\Moldura;
use App\Models\Orden_trabajo;
use App\Models\ParcialidadOt;
use App\Models\Pieza;
use App\Models\PreOrdenFundicion;
use App\Models\Procesos;
use App\Models\CertificadoFundicionOt;
use App\Models\RDimensional;
use App\Models\RInternoSalida;
use App\Models\RemisionOt;
use App\Models\RVisual;
use App\Models\ScarModelo;
use App\Models\SystemLog;
use App\Models\TratamientoTermico;
use App\Models\User;
use App\Services\FundicionPaths;
use Barryvdh\DomPDF\Facade\Pdf as FacadePdf;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * @noinspection PhpUndefinedFieldInspection
 * @noinspection PhpParamsInspection
 * @noinspection PhpMissingParamTypeInspection
 */
class WOController extends Controller
{
    /** @var \App\Http\Controllers\ClassController */
    protected $classController;

    /** @var array<string, \Illuminate\Database\Eloquent\Collection> */
    protected static array $fundicionHistoriesCache = [];

    protected static array $fundicionPreOrdenListCache = [];

    protected static array $fundicionCastingListCache = [];

    public function __construct()
    {
        $this->middleware('auth');
        $this->classController = new ClassController();
    }

    //Mostrar la vista para seleccionar o crear una Orden de Trabajo
    public function manage()
    {
        if (auth()->check() && ! in_array((string) auth()->user()->perfil, ['1', '2', '3', '5', '7', '10', '0'], true)) {
            abort(403, 'Acceso denegado: tu perfil no tiene permisos para acceder a esta sección.');
        }
        // Obtener todas las molduras (incluyendo las nuevas), a excepción de aquellas cuyas clases tienen finalizada = 2
        $moldings = Moldura::whereNotExists(function ($query) {
            $query->select(DB::raw(1))
                ->from('clases')
                ->join('orden_trabajo', 'clases.id_ot', '=', 'orden_trabajo.id')
                ->whereColumn('orden_trabajo.id_moldura', '=', 'molduras.id')
                ->where('clases.finalizada', '=', 2, 'and');
        }, 'and')->get();
        $workOrdersAll = Orden_trabajo::query()->with(['clases.procesos', 'moldura'])->orderByRaw('CAST(id AS UNSIGNED) ASC')->orderBy('id', 'ASC')->get();
        $workOrders = null;

        $user = auth()->user();
        $isOnlyProgramacion = $user && in_array((string) $user->perfil, ['3', '5'], true);
        $isAlmacen = ! $isOnlyProgramacion && (($user && in_array((string) $user->perfil, ['2', '7'], true)) || request('almacen_only') == 1);

        if ($workOrdersAll->isNotEmpty()) {
            $workOrders = [];
            $counter = 0;
            foreach ($workOrdersAll as $workOrder) {
                $clases = $workOrder->clases;
                if ($isAlmacen) {
                    if ($clases->count() == 0) {
                        continue;
                    }
                } else {
                    $clases = $clases->where('finalizada', '=', 0, 'and');
                    if ($clases->count() == 0) {
                        continue;
                    }
                }

                // Evaluar si la OT en programación está completa (tamaño, tipo_soldadura si aplica, fecha_inicio, hora_inicio y procesos si los requiere)
                $isProgrammingComplete = true;
                if ($clases->count() == 0) {
                    $isProgrammingComplete = false;
                } else {
                    foreach ($clases as $cl) {
                        if (empty($cl->tamanio) || empty($cl->fecha_inicio) || empty($cl->hora_inicio)) {
                            $isProgrammingComplete = false;
                            break;
                        }

                        // Verificar tipo de soldadura si la clase admite soldadura
                        $clLower = strtolower($cl->nombre ?? '');
                        $isWeldingClass = false;
                        $weldingClasses = config('global_classes.welding_classes', []);
                        foreach ($weldingClasses as $wCl) {
                            if (str_contains($clLower, $wCl)) {
                                $isWeldingClass = true;
                                break;
                            }
                        }
                        if ($isWeldingClass && (is_null($cl->tipo_soldadura) || $cl->tipo_soldadura === '')) {
                            $isProgrammingComplete = false;
                            break;
                        }

                        // Verificar procesos únicamente si la clase los requiere
                        if (Clase::normalizeClassName($cl->nombre) !== '') {
                            if (! $cl->procesos) {
                                $isProgrammingComplete = false;
                                break;
                            }
                            $p = $cl->procesos;
                            $procCols = [
                                'cepillado',
                                'desbaste_exterior',
                                'revision_laterales',
                                'pOperacion',
                                'barreno_maniobra',
                                'sOperacion',
                                'soldadura',
                                'soldaduraPTA',
                                'rectificado',
                                'asentado',
                                'calificado',
                                'acabadoBombillo',
                                'acabadoMolde',
                                'barreno_profundidad',
                                'cavidades',
                                'copiado',
                                'offSet',
                                'palomas',
                                'rebajes',
                                'grabado',
                                'operacionEquipo',
                                'embudoCM',
                            ];
                            $hasAnyProc = false;
                            foreach ($procCols as $col) {
                                if (isset($p->$col) && (int) $p->$col > 0) {
                                    $hasAnyProc = true;
                                    break;
                                }
                            }
                            if (! $hasAnyProc) {
                                $isProgrammingComplete = false;
                                break;
                            }
                        }
                    }
                }

                // Moldura ya cargada con eager loading (0 queries)
                $workOrders[$counter]['workOrder'] = $workOrder->id;
                $workOrders[$counter]['molding'] = $workOrder->moldura ? $workOrder->moldura->nombre : '?';
                $workOrders[$counter]['has_processes'] = $isProgrammingComplete;
                $counter++;
            }
        }

        return view('wo_views.manage_wo', compact('moldings', 'workOrders'));
    }

    public function store(OTRequest $request) //Funcion para registrar una OT.
    {
        if (auth()->check() && (string) auth()->user()->perfil === '8') {
            abort(403, 'Acceso denegado: tu perfil no tiene permisos para acceder a esta sección.');
        }
        if (isset($request->workOrderAdded)) {
            //Creacion de la orden de trabajo registrada
            $newWorkOrder = new Orden_trabajo();
            $newWorkOrder->id = $request->workOrderAdded;
            $newWorkOrder->id_moldura = $request->input('moldingSelected');
            $newWorkOrder->save();

            SystemLog::create([
                'user_matricula' => auth()->user()->matricula,
                'action' => 'Cargo de OT',
                'details' => "El administrador registró la OT {$request->input('workOrderAdded')} con id_moldura {$request->input('moldingSelected')}.",
                'ot' => $request->input('workOrderAdded'),
                'id_ot' => $request->input('workOrderAdded'),
            ]);
        }
        //Busqueda de la orden de trabajo ingresada o creada
        $workOrder = Orden_trabajo::query()->find(isset($request->workOrderAdded) ? $request->input('workOrderAdded') : $request->input('workOrderSelected'), ['*']);

        $redirectParams = ['workOrder' => $workOrder];
        // ÚNICAMENTE el perfil 5 (Almacén) debe usar el modo almacén
        // Admin (1) y Master (3) siempre necesitan la vista completa para editar todos los procesos
        $authUser = auth()->user();
        $isOnlyProgramacion = $authUser && in_array((string) $authUser->perfil, ['3', '5'], true);
        $userIsAlmacen = $authUser && in_array((string) $authUser->perfil, ['2', '7'], true);
        if (! $isOnlyProgramacion && ($userIsAlmacen || $request->filled('almacen_only'))) {
            $redirectParams['almacen_only'] = 1;
        }

        return redirect()->route('showWO', $redirectParams);
    }

    /**
     * Vista exclusiva para el perfil Master para crear una Orden de Trabajo con datos generales.
     */
    public function createMasterWO()
    {
        $moldings = Moldura::all();
        $workOrdersAll = Orden_trabajo::with(['clases', 'moldura'])->orderByRaw('CAST(id AS UNSIGNED) ASC')->orderBy('id', 'ASC')->get();

        $baseClients = [
            'BA GLASS',
            'COSMOS',
            'FEVCOM',
            'FEVISA',
            'GLASS & GLASS',
            'L. VERACRUZ',
            'MEXICALI',
            'SAVERGLASS',
            'SIVESA',
            'SLP',
            'VETRO',
            'VETRO CANTABRIO',
        ];

        $dbClients = Orden_trabajo::whereNotNull('cliente')
            ->where('cliente', '<>', '')
            ->distinct()
            ->pluck('cliente')
            ->map(function ($c) {
                return trim($c);
            })
            ->filter()
            ->toArray();

        $clientes = array_values(array_unique(array_merge($baseClients, $dbClients)));
        sort($clientes, SORT_NATURAL | SORT_FLAG_CASE);

        return view('wo_views.create_master_wo', compact('moldings', 'workOrdersAll', 'clientes'));
    }

    /**
     * Registrar la Orden de Trabajo creada por el perfil Master.
     */
    public function storeMasterWO(Request $request)
    {
        $request->validate([
            'workOrder' => 'required|digits_between:1,5|unique:orden_trabajo,id',
            'moldingSelected' => 'required|exists:molduras,id',
            'fecha_compra' => 'required|date',
            'orden_compra' => 'required|string|max:25|regex:/^[A-Za-z0-9-]+$/',
            'cliente' => 'required|string',
            'proveedor_material' => 'nullable|string',
            'semana_entrega_cliente' => 'nullable|string',
            'fecha_entrega_cliente' => 'required|date',
        ], [
            'workOrder.unique' => 'La Orden de Trabajo ingresada ya existe.',
            'workOrder.required' => 'El número de Orden de Trabajo es obligatorio.',
            'workOrder.digits_between' => 'La Orden de Trabajo debe ser numérica y tener un máximo de 5 dígitos.',
            'moldingSelected.required' => 'Debe seleccionar una moldura.',
            'fecha_compra.required' => 'La Fecha de Compra es obligatoria.',
            'orden_compra.required' => 'La Orden de Compra es obligatoria.',
            'orden_compra.max' => 'La Orden de Compra no puede exceder los 25 caracteres.',
            'orden_compra.regex' => 'La Orden de Compra solo admite números, letras y guiones, sin espacios.',
            'cliente.required' => 'El nombre del cliente es obligatorio.',
            'fecha_entrega_cliente.required' => 'La Fecha Entrega Comprometida con Cliente es obligatoria.',
        ]);

        $molding = Moldura::find($request->input('moldingSelected'));

        $fixDate = function ($dateStr) {
            if (! $dateStr) {
                return null;
            }
            if (preg_match('/(\d{4}-\d{2}-\d{2})$/', $dateStr, $matches)) {
                return $matches[1];
            }
            try {
                return Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Exception $e) {
                return substr($dateStr, -10);
            }
        };

        $fechaCompra = $fixDate($request->input('fecha_compra'));
        $fechaEntrega = $fixDate($request->input('fecha_entrega_cliente'));

        $ot = new Orden_trabajo();
        $ot->id = trim($request->input('workOrder'));
        $ot->id_moldura = $request->input('moldingSelected');
        $ot->fecha_compra = $fechaCompra;
        $ot->orden_compra = strtoupper(str_replace(' ', '', trim($request->input('orden_compra'))));
        $ot->cliente = $request->input('cliente');
        $ot->nombre_producto = $molding ? $molding->nombre : $request->input('nombre_producto');
        $ot->cantidad = 0;
        $ot->proveedor_material = $request->input('proveedor_material');
        $ot->semana_entrega_cliente = $request->input('semana_entrega_cliente');
        $ot->fecha_entrega_cliente = $fechaEntrega;
        $ot->save();

        SystemLog::create([
            'user_matricula' => auth()->user()->matricula,
            'action' => 'Alta de OT Master',
            'details' => "El Master registró la OT {$ot->id} para el cliente {$ot->cliente} del producto {$ot->nombre_producto}.",
            'ot' => $ot->id,
            'id_ot' => $ot->id,
        ]);

        return redirect()->route('showWO', ['workOrder' => $ot->id, 'from_master' => 1])->with('success', "¡Orden de Trabajo {$ot->id} creada exitosamente! Ahora puede dar de alta sus clases.");
    }

    /**
     * Modificar datos generales y/o cantidades de clases de una OT por el perfil Master.
     */
    public function updateMasterWO(Request $request)
    {
        $request->validate([
            'workOrderSelect' => 'required|exists:orden_trabajo,id',
            'fecha_compra' => 'required|date',
            'orden_compra' => 'required|string|max:25|regex:/^[A-Za-z0-9-]+$/',
            'cliente' => 'required|string',
            'proveedor_material' => 'nullable|string',
            'semana_entrega_cliente' => 'nullable|string',
            'fecha_entrega_cliente' => 'required|date',
        ], [
            'workOrderSelect.required' => 'Debe seleccionar una Orden de Trabajo a modificar.',
            'fecha_compra.required' => 'La Fecha de Compra es obligatoria.',
            'orden_compra.required' => 'La Orden de Compra es obligatoria.',
            'orden_compra.max' => 'La Orden de Compra no puede exceder los 25 caracteres.',
            'orden_compra.regex' => 'La Orden de Compra solo admite números, letras y guiones, sin espacios.',
            'cliente.required' => 'El nombre del cliente es obligatorio.',
            'fecha_entrega_cliente.required' => 'La F. Comprometida con el Cliente es obligatoria.',
        ]);

        $fixDate = function ($dateStr) {
            if (! $dateStr) {
                return null;
            }
            if (preg_match('/(\d{4}-\d{2}-\d{2})$/', $dateStr, $matches)) {
                return $matches[1];
            }
            try {
                return Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Exception $e) {
                return substr($dateStr, -10);
            }
        };

        $fechaCompra = $fixDate($request->input('fecha_compra'));
        $fechaEntrega = $fixDate($request->input('fecha_entrega_cliente'));

        $ot = Orden_trabajo::findOrFail($request->input('workOrderSelect'));
        $ot->fecha_compra = $fechaCompra;
        $ot->orden_compra = strtoupper(str_replace(' ', '', trim($request->input('orden_compra'))));
        $ot->cliente = $request->input('cliente');
        if ($request->filled('proveedor_material')) {
            $ot->proveedor_material = $request->input('proveedor_material');
        }
        if ($request->has('semana_entrega_cliente')) {
            $ot->semana_entrega_cliente = $request->input('semana_entrega_cliente');
        }
        $ot->fecha_entrega_cliente = $fechaEntrega;
        $ot->save();

        $hasUpdates = $ot->wasChanged();
        $addedClassesCount = 0;
        $deletedClassesCount = 0;
        $failedDeletes = [];

        // Eliminar clases
        if ($request->has('deleted_classes') && is_array($request->input('deleted_classes'))) {
            foreach ($request->input('deleted_classes') as $delClassId) {
                /** @var Clase|null $classToDel */
                $classToDel = Clase::find($delClassId);
                if ($classToDel && $classToDel->id_ot == $ot->id) {
                    $hasPieces = Pieza::where('id_clase', $classToDel->id)->exists();
                    $goals = Metas::where('id_clase', $classToDel->id)->exists();

                    if ($hasPieces || $goals) {
                        $failedDeletes[] = $classToDel->nombre;
                    } else {
                        /** @var Procesos|null $process */
                        $process = Procesos::where('id_clase', '=', $classToDel->id, 'and')->first();
                        if ($process) {
                            $process->delete();
                            Fecha_proceso::where('clase', '=', $classToDel->id, 'and')->delete();
                        }
                        $classToDel->delete();
                        $deletedClassesCount++;
                        $hasUpdates = true;
                    }
                }
            }
        }

        if ($request->has('class_orders') && is_array($request->input('class_orders'))) {
            $materials = $request->input('class_materials', []);
            $proveedores = $request->input('class_proveedores', []);
            foreach ($request->input('class_orders') as $classId => $qty) {
                $clase = Clase::find($classId);
                if ($clase && $clase->id_ot == $ot->id) {
                    $newQty = max(0, (int) $qty);
                    $newMat = isset($materials[$classId]) && trim($materials[$classId]) !== '' ? trim($materials[$classId]) : null;
                    $newProv = isset($proveedores[$classId]) && trim($proveedores[$classId]) !== '' ? trim($proveedores[$classId]) : null;
                    $classChanged = false;

                    if ($clase->pedido != $newQty || $clase->piezas != $newQty) {
                        $clase->pedido = $newQty;
                        $clase->piezas = $newQty;
                        $classChanged = true;
                    }

                    if ($clase->material != $newMat) {
                        $clase->material = $newMat;
                        $classChanged = true;
                    }

                    if ($clase->proveedor != $newProv) {
                        $clase->proveedor = $newProv;
                        $classChanged = true;
                    }

                    if ($classChanged) {
                        $clase->save();
                        $hasUpdates = true;
                    }
                }
            }
        }

        if ($request->has('new_classes') && is_array($request->input('new_classes'))) {
            $classController = new ClassController();
            foreach ($request->input('new_classes') as $newClass) {
                $nombre = $newClass['nombre'] ?? null;
                $cantidad = (int) ($newClass['cantidad'] ?? 0);
                $material = isset($newClass['material']) && trim($newClass['material']) !== '' ? trim($newClass['material']) : null;
                $proveedor = isset($newClass['proveedor']) && trim($newClass['proveedor']) !== '' ? trim($newClass['proveedor']) : null;

                if ($nombre && $cantidad > 0) {
                    // Check if class already exists
                    $exists = Clase::where('id_ot', $ot->id)->where('nombre', $nombre)->exists();
                    if (! $exists) {
                        $class = new Clase();
                        $class->id_ot = $ot->id;
                        $class->nombre = $nombre;
                        if (\Illuminate\Support\Facades\Schema::hasColumn('clases', 'catalogo_clase_id')) {
                            $class->catalogo_clase_id = \App\Models\CatalogoClase::resolveByNombre($nombre)?->id;
                        }
                        $class->pedido = $cantidad;
                        $class->piezas = $cantidad;
                        $class->tamanio = 'Chico';
                        $class->material = $material;
                        $class->proveedor = $proveedor;
                        $class->save();

                        $controllerProductionTime = new tiemposProduccionController();
                        $controllerProductionTime->setProductionTimes($class);

                        $process = new Procesos();
                        $classController->storeProcess($class, null, null, $process);

                        $addedClassesCount++;
                        $hasUpdates = true;
                    }
                }
            }
        }

        SystemLog::create([
            'user_matricula' => auth()->user()->matricula,
            'action' => 'Modificación de OT Master',
            'details' => "El Master modificó los datos generales, composiciones y/o cantidades de la OT {$ot->id}.",
            'ot' => $ot->id,
            'id_ot' => $ot->id,
        ]);

        $successMsg = "¡La Orden de Trabajo {$ot->id} fue procesada exitosamente!";
        $details = [];
        if ($hasUpdates) {
            $details[] = 'Se actualizaron los datos generales/composiciones/cantidades.';
        }
        if ($addedClassesCount > 0) {
            $details[] = "Se agregaron $addedClassesCount nuevas clases.";
        }
        if ($deletedClassesCount > 0) {
            $details[] = "Se eliminaron $deletedClassesCount clases.";
        }

        $finalMsg = $successMsg.' '.implode(' ', $details);

        $redirect = redirect()->route('createMasterWO', ['mode' => 'modify', 'ot_id' => $ot->id])->with('success', $finalMsg);

        \App\Models\CatalogoClase::clearCache();

        if (count($failedDeletes) > 0) {
            $redirect->with('error', 'No se pudieron eliminar las siguientes clases porque ya tienen piezas o metas registradas: '.implode(', ', $failedDeletes));
        }

        return $redirect;
    }

    /**
     * Vista de Prioridades (Dashboard Master)
     */
    public function prioritiesView(Request $request)
    {
        $startWeek = $request->input('start_week');
        $endWeek = $request->input('end_week');
        $otId = $request->input('ot_id');
        $currentYear = (int) now()->year;
        $currentWeek = Orden_trabajo::calendarWeekForDate();
        $currentWeekKey = ($currentYear * 100) + $currentWeek;

        $startWeekParsed = Orden_trabajo::parsePriorityWeek($startWeek, null, $currentYear);
        $endWeekParsed = Orden_trabajo::parsePriorityWeek($endWeek, null, $currentYear);
        $startWeekKey = $startWeekParsed['key'] ?? null;
        $endWeekKey = $endWeekParsed['key'] ?? null;

        $query = Orden_trabajo::with(['moldura', 'clases'])
            ->whereDoesntHave('clases', function ($q) {
                $q->where('finalizada', 2);
            })
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            });

        if (! empty($otId)) {
            $query->where('id', $otId);
        }

        $workOrders = $query
            ->orderByRaw('CASE WHEN prioridad IS NULL OR prioridad = 0 THEN 999999 ELSE prioridad END ASC')
            ->orderBy('id', 'ASC')
            ->get();

        // Agrupar por semana+año (YYYY-S##) y aplicar filtrado cronológico (año * 100 + semana)
        // Las OTs "Sin Semana" siempre aparecen en su sección al final; solo se excluyen al usar rango manual De/A Semana.
        $hasManualWeekRange = $startWeekKey !== null || $endWeekKey !== null;
        $groupedWOs = [];
        foreach ($workOrders as $wo) {
            $parsedWeek = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $woKey = $parsedWeek['key'] ?? null;

            if ($woKey === null && $hasManualWeekRange) {
                continue;
            }

            if ($startWeekKey !== null && $woKey !== null && $woKey < $startWeekKey) {
                continue;
            }
            if ($endWeekKey !== null && $woKey !== null && $woKey > $endWeekKey) {
                continue;
            }

            $semana = $parsedWeek ? $parsedWeek['code'] : 'Sin Semana';
            $groupedWOs[$semana][] = $wo;
        }

        // Ordenar semanas en orden cronológico ascendente (Semanas Pasadas desde Sem 1, luego Actuales y Futuras, y "Sin Semana" al final)
        uksort($groupedWOs, function ($a, $b) use ($currentYear) {
            if ($a === 'Sin Semana') {
                return 1;
            }
            if ($b === 'Sin Semana') {
                return -1;
            }

            $pa = Orden_trabajo::parsePriorityWeek((string) $a, null, $currentYear);
            $pb = Orden_trabajo::parsePriorityWeek((string) $b, null, $currentYear);
            $ka = $pa['key'] ?? 0;
            $kb = $pb['key'] ?? 0;

            return $ka <=> $kb;
        });

        // Para OTs sin semana asignada ("Sin Semana"), ordenarlas por fecha de creación de la más reciente a la menos reciente (DESC)
        if (isset($groupedWOs['Sin Semana'])) {
            usort($groupedWOs['Sin Semana'], function ($a, $b) {
                $timeA = $a->created_at ? $a->created_at->timestamp : 0;
                $timeB = $b->created_at ? $b->created_at->timestamp : 0;
                if ($timeA === $timeB) {
                    return (int) $b->id <=> (int) $a->id;
                }

                return $timeB <=> $timeA;
            });
        }

        // Obtener lista de OTs activas para el select con sus molduras (reutilizando $workOrders cuando no hay filtro de OT)
        if (empty($otId)) {
            $allOts = $workOrders->sortByDesc('id')->values();
        } else {
            $allOts = Orden_trabajo::whereDoesntHave('clases', function ($q) {
                $q->where('finalizada', 2);
            })
                ->whereHas('clases', function ($q) {
                    $q->where('finalizada', 0);
                })
                ->with('moldura')
                ->orderBy('id', 'desc')
                ->get();
        }

        // Precargar en 1 sola consulta qué OTs tienen PreOrdenFundicion (evita N+1 dentro de Blade)
        $pfcOtsList = \App\Models\PreOrdenFundicion::query()
            ->whereNotNull('ot')
            ->distinct()
            ->pluck('ot')
            ->all();

        $castingPfcMap = [];
        if (! empty($pfcOtsList)) {
            foreach ($workOrders as $wo) {
                $woIdStr = (string) $wo->id;
                foreach ($pfcOtsList as $pfcOt) {
                    if (stripos((string) $pfcOt, $woIdStr) !== false) {
                        $castingPfcMap[$wo->id] = true;
                        break;
                    }
                }
            }
        }

        // Obtener lista de semanas únicas para los selects (derivada en memoria de $allOts, 0 queries)
        $allWeeksRaw = $allOts
            ->map(function ($ot) use ($currentYear) {
                return Orden_trabajo::parsePriorityWeek($ot->semana_entrega_cliente, $ot->fecha_entrega_cliente, $currentYear);
            })
            ->filter()
            ->unique('code')
            ->sortBy('key')
            ->pluck('code')
            ->values()
            ->toArray();

        return view('wo_views.priorities', compact(
            'groupedWOs',
            'allOts',
            'allWeeksRaw',
            'startWeek',
            'endWeek',
            'otId',
            'currentWeek',
            'currentYear',
            'currentWeekKey',
            'castingPfcMap'
        ));
    }

    /**
     * Vista Seguimiento de Prioridades: tablero macro por OT y clase (solo consulta)
     * con el mismo alcance, agrupación semanal y estética de Prioridades.
     */
    public function prioritiesTrackingView(Request $request)
    {
        $data = $this->prioritiesView($request)->getData();
        $groupedWOs = $data['groupedWOs'] ?? [];

        $orders = collect($groupedWOs)->flatten(1)->unique('id')->values();
        $perPage = 15;
        $page = min(max(1, (int) $request->query('page', 1)), max(1, (int) ceil($orders->count() / $perPage)));
        $trackingPagination = new \Illuminate\Pagination\LengthAwarePaginator(
            $orders->forPage($page, $perPage)->values(), $orders->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );
        $orders = collect($trackingPagination->items());
        $pageIds = $orders->pluck('id')->all();
        $data['groupedWOs'] = collect($groupedWOs)->map(fn ($group) => collect($group)->whereIn('id', $pageIds)->values())
            ->filter(fn ($group) => $group->isNotEmpty());
        (new \Illuminate\Database\Eloquent\Collection($orders->flatMap(fn ($wo) => $wo->clases)->all()))
            ->loadMissing('fechasProcesos');
        $otIds = $orders->pluck('id')->map(fn ($id) => (string) $id)->all();
        $activeOtSet = array_flip($otIds);

        $allClassIds = [];
        foreach ($orders as $wo) {
            foreach (($wo->clases ?? collect()) as $cl) {
                $allClassIds[] = (int) $cl->id;
            }
        }
        $allClassIds = array_values(array_unique($allClassIds));

        $trackingByClass = [];

        if (! empty($allClassIds)) {
            $procesosByClass = Procesos::query()
                ->whereIn('id_clase', $allClassIds, 'and', false)
                ->get()
                ->keyBy('id_clase');

            // Limitar las piezas a las OTs de esta página; conservar los campos del conteo existente.
            $piecesByClass = [];
            DB::table('piezas')
                ->whereIn('id_clase', $allClassIds)
                ->select('piezas.*')
                ->orderBy('id')
                ->chunk(1000, function ($rows) use (&$piecesByClass) {
                    foreach ($rows as $row) {
                        $piecesByClass[(int) $row->id_clase][] = $row;
                    }
                });

            $tratadasByClass = TratamientoTermico::query()
                ->selectRaw('id_clase, SUM(cantidad) as total')
                ->whereIn('id_clase', $allClassIds, 'and', false)
                ->groupBy('id_clase')
                ->pluck('total', 'id_clase')
                ->all();

            $entregadasByClass = ParcialidadOt::query()
                ->selectRaw('id_clase, SUM(cantidad) as total')
                ->whereIn('id_clase', $allClassIds, 'and', false)
                ->groupBy('id_clase')
                ->pluck('total', 'id_clase')
                ->all();

            $remisionesByOt = [];
            $remisionesByClass = [];
            RemisionOt::query()
                ->whereIn('id_ot', $otIds, 'and', false)
                ->where('visible', '=', 1, 'and')
                ->get(['id', 'id_ot', 'id_clase'])
                ->each(function ($rem) use (&$remisionesByOt, &$remisionesByClass) {
                    $remisionesByOt[(string) $rem->id_ot] = true;
                    if (! empty($rem->id_clase)) {
                        $remisionesByClass[(int) $rem->id_clase] = true;
                    }
                });

            $dimensionalMap = $this->indexTrackingReportsByOt(
                RDimensional::query()->whereIn('ot_id', $otIds, 'and', false)->withCount(['pdfs', 'medidas'])->get(),
                'clase'
            );

            $volumetricMap = $this->indexTrackingReportsByOt(
                RVisual::query()->whereIn('ot_id', $otIds, 'and', false)->withCount(['pdfs', 'medidas'])->get(),
                'clase'
            );

            $salidasCollection = RInternoSalida::query()
                ->whereIn('ot_id', $otIds, 'and', false)
                ->withCount('pdfs')
                ->get();
            $salidaIds = $salidasCollection->pluck('id')->all();
            $salidasSentCounts = empty($salidaIds) ? [] : DB::table('r_interno_salidas_piezas')
                ->whereIn('r_interno_salida_id', $salidaIds)
                ->whereIn('valor_simple', ['1', '2'])
                ->selectRaw('r_interno_salida_id, COUNT(*) as sent_count')
                ->groupBy('r_interno_salida_id')
                ->pluck('sent_count', 'r_interno_salida_id')
                ->all();
            foreach ($salidasCollection as $sal) {
                $sal->setAttribute('sent_count', (int) ($salidasSentCounts[$sal->id] ?? 0));
            }
            $salidasMap = $this->indexTrackingReportsByOt($salidasCollection, 'clase');

            $foundryBundle = $this->preloadTrackingFoundryBundle($activeOtSet);
            $drawingsMap = $this->buildTrackingDrawingsMap($activeOtSet);

            $cotasMap = [];
            SystemLog::query()
                ->select(['id_ot', 'clase', 'proceso'])
                ->whereIn('id_ot', $otIds, 'and', false)
                ->where('action', '=', 'Cargo/Modificación Cotas Nominales', 'and')
                ->where('proceso', '!=', 'none', 'and')
                ->chunk(1000, function ($rows) use (&$cotasMap) {
                    foreach ($rows as $row) {
                        $cotasMap[(string) $row->id_ot][(string) $row->clase][(string) $row->proceso] = true;
                    }
                });

            foreach ($orders as $wo) {
                $otKey = (string) $wo->id;
                $otClases = $wo->clases ?? collect();
                $baseTypeCounts = [];
                foreach ($otClases as $c) {
                    $kNoSize = $this->normalizeTrackingClassKey($c->nombre, true);
                    $baseTypeCounts[$kNoSize] = ($baseTypeCounts[$kNoSize] ?? 0) + 1;
                }

                foreach ($otClases as $class) {
                    $classId = (int) $class->id;
                    $className = (string) $class->nombre;
                    $keyWithSize = $this->normalizeTrackingClassKey(trim($className.' '.$class->tamanio), false);
                    $keyWithName = $this->normalizeTrackingClassKey($className, false);
                    $keyNoSize = $this->normalizeTrackingClassKey($className, true);
                    $allowNoSizeFallback = ($baseTypeCounts[$keyNoSize] ?? 0) === 1;

                    $planned = is_numeric($class->piezas) ? (float) $class->piezas : 0.0;
                    $ordered = is_numeric($class->pedido) ? (float) $class->pedido : 0.0;
                    $requiresQualityFormats = RDimensional::resolverCodigoFormato($className) !== 'N/A';

                    $machiningRows = collect($piecesByClass[$classId] ?? []);
                    $machining = $this->evaluateTrackingMachiningStage(
                        $class,
                        $procesosByClass->get($classId),
                        $machiningRows,
                        $planned
                    );

                    $drawings = $this->evaluateTrackingDrawingsStage(
                        $drawingsMap[$otKey] ?? [],
                        $keyWithSize,
                        $keyWithName,
                        $keyNoSize,
                        $allowNoSizeFallback
                    );

                    $foundry = $this->evaluateTrackingFoundryStage(
                        $otKey,
                        $className,
                        $foundryBundle,
                        $machining['has_pieces'] || (int) $class->finalizada === 1
                    );

                    $tratadas = (float) ($tratadasByClass[$classId] ?? 0);
                    $thermal = $this->evaluateTrackingQuantityStage($tratadas, $planned, 'Sin T.T.');

                    $programming = $this->evaluateTrackingProgrammingStage(
                        $machining['active_ops'],
                        $cotasMap[$otKey][$className] ?? [],
                        $drawingsMap[$otKey] ?? [],
                        $keyWithSize,
                        $keyWithName,
                        $keyNoSize,
                        $allowNoSizeFallback
                    );

                    $salReport = $this->resolveTrackingReport($salidasMap[$otKey] ?? [], $keyWithSize, $keyWithName, $keyNoSize, $allowNoSizeFallback);
                    $shippingRaza = $this->evaluateTrackingSalidaRazaStage($salReport, $requiresQualityFormats);

                    $dimReport = $this->resolveTrackingReport($dimensionalMap[$otKey] ?? [], $keyWithSize, $keyWithName, $keyNoSize, $allowNoSizeFallback);
                    $dimensional = $this->evaluateTrackingDimensionalStage($dimReport, $planned > 0 ? $planned : $ordered, $requiresQualityFormats);

                    $volReport = $this->resolveTrackingReport($volumetricMap[$otKey] ?? [], $keyWithSize, $keyWithName, $keyNoSize, $allowNoSizeFallback);
                    $volumetric = $this->evaluateTrackingVolumetricStage($volReport, $requiresQualityFormats);

                    $entregadas = (float) ($entregadasByClass[$classId] ?? 0);
                    $hasRemision = ! empty($remisionesByClass[$classId]) || ! empty($remisionesByOt[$otKey]);
                    $deliveries = $this->evaluateTrackingDeliveriesStage(
                        $entregadas,
                        $ordered > 0 ? $ordered : $planned,
                        $hasRemision,
                        (int) $class->finalizada === 1
                    );

                    // Orden oficial del flujo: Dibujos -> Fundición -> T.T. -> Programación -> Maquinados -> Dimensional -> Volumétrico -> Envío La Raza -> Entregas
                    $trackingByClass[$classId] = [
                        'drawings' => $drawings,
                        'foundry' => $foundry,
                        'thermal' => $thermal,
                        'programming' => $programming,
                        'machining' => $machining['stage'],
                        'dimensional' => $dimensional,
                        'volumetric' => $volumetric,
                        'shipping_raza' => $shippingRaza,
                        'deliveries' => $deliveries,
                    ];
                }
            }
        }

        return view('wo_views.priorities_tracking', array_merge($data, compact('trackingByClass', 'trackingPagination')));
    }

    private function normalizeTrackingClassKey(?string $value, bool $stripSize = true): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return 'GENERAL';
        }

        $str = str_replace(['+', '_-_', '_'], [' ', ' - ', ' '], $str);
        $str = preg_replace('/\s+/', ' ', $str) ?? $str;
        $str = mb_strtoupper(trim($str), 'UTF-8');
        $str = strtr($str, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
        ]);
        $str = trim((string) preg_replace('/^\d+\s*[-_.]?\s*/', '', $str));

        if ($stripSize) {
            $str = trim((string) preg_replace('/\s+(?:EXTRA\s+GRANDE|CHICO|CHICA|MEDIANO|MEDIANA|GRANDE)$/u', '', $str));
        }

        $plurals = [
            'MOLDES' => 'MOLDE',
            'FONDOS' => 'FONDO',
            'BOMBILLOS' => 'BOMBILLO',
            'OBTURADORES' => 'OBTURADOR',
            'EMBUDOS' => 'EMBUDO',
            'PLATOS' => 'PLATO',
            'CORONAS' => 'CORONA',
            'ANILLOS' => 'ANILLO',
            'CONOS' => 'CONO',
        ];

        return $plurals[$str] ?? ($str !== '' ? $str : 'GENERAL');
    }

    private function indexTrackingReportsByOt(Collection $reports, string $classField): array
    {
        $indexed = [];
        foreach ($reports as $report) {
            $otKey = (string) ($report->ot_id ?? '');
            if ($otKey === '') {
                continue;
            }
            $rawClass = (string) ($report->{$classField} ?? '');
            $withSize = $this->normalizeTrackingClassKey($rawClass, false);
            $noSize = $this->normalizeTrackingClassKey($rawClass, true);
            $indexed[$otKey]['by_size'][$withSize] = $report;
            $indexed[$otKey]['by_base'][$noSize][] = $report;
        }

        return $indexed;
    }

    private function resolveTrackingReport(array $otReports, string $keyWithSize, string $keyWithName, string $keyNoSize, bool $allowNoSizeFallback)
    {
        if (isset($otReports['by_size'][$keyWithSize])) {
            return $otReports['by_size'][$keyWithSize];
        }
        if (isset($otReports['by_size'][$keyWithName])) {
            return $otReports['by_size'][$keyWithName];
        }
        if ($allowNoSizeFallback && ! empty($otReports['by_base'][$keyNoSize]) && count($otReports['by_base'][$keyNoSize]) === 1) {
            return $otReports['by_base'][$keyNoSize][0];
        }

        return null;
    }

    private function extractOtIdFromTrackingString(string $raw, array $activeOtSet): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || preg_match('/(?:_\d{8}_\d{6}|_del)$/i', $trimmed)) {
            return null;
        }
        if (preg_match('/^OT[\s_-]*0*([A-Za-z0-9]+)(?:_R\d+)?(?:\s|[_-]|$)/i', $trimmed, $m)) {
            $candidate = (string) $m[1];
            if (isset($activeOtSet[$candidate])) {
                return $candidate;
            }
            $noLeadingZero = ltrim($candidate, '0');
            if ($noLeadingZero !== '' && isset($activeOtSet[$noLeadingZero])) {
                return $noLeadingZero;
            }
        }

        return null;
    }

    private function buildTrackingDrawingsMap(array $activeOtSet): array
    {
        $disk = Storage::disk('local');
        $map = [];

        $maquinadosRoots = ['DOCUMENTACION_GIS/DIBUJOS_MAQUINADOS', 'DIBUJOS_GIS'];
        foreach ($maquinadosRoots as $root) {
            if (! $disk->exists($root)) {
                continue;
            }
            foreach ($disk->directories($root) as $dir) {
                $folder = basename($dir);
                if (preg_match('/_R\d+$/i', $folder)) {
                    continue;
                }
                $otId = $this->extractOtIdFromTrackingString($folder, $activeOtSet);
                if ($otId === null) {
                    continue;
                }
                foreach ($disk->allFiles($dir) as $path) {
                    if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
                        continue;
                    }
                    $rel = ltrim(substr(str_replace('\\', '/', $path), strlen($dir)), '/');
                    $parts = explode('/', $rel);
                    $classSeg = count($parts) > 1 ? $parts[0] : 'General';
                    $normSize = $this->normalizeTrackingClassKey($classSeg, false);
                    $normBase = $this->normalizeTrackingClassKey($classSeg, true);
                    $map[$otId]['maq'][$normSize] = true;
                    $map[$otId]['maq_base'][$normBase] = true;
                }
            }
        }

        $fundicionRoots = ['DOCUMENTACION_GIS/DIBUJOS_FUNDICION', 'FUNDICION_GIS'];
        foreach ($fundicionRoots as $root) {
            if (! $disk->exists($root)) {
                continue;
            }
            foreach ($disk->directories($root) as $dir) {
                $folder = basename($dir);
                if (preg_match('/_R\d+$/i', $folder)) {
                    continue;
                }
                $otId = $this->extractOtIdFromTrackingString($folder, $activeOtSet);
                if ($otId === null) {
                    continue;
                }
                foreach ($disk->allFiles($dir) as $path) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (! in_array($ext, ['pdf', 'dwg'], true)) {
                        continue;
                    }
                    $rel = ltrim(substr(str_replace('\\', '/', $path), strlen($dir)), '/');
                    $parts = explode('/', $rel);
                    $classSeg = count($parts) > 1 ? $parts[0] : 'General';
                    $normSize = $this->normalizeTrackingClassKey($classSeg, false);
                    $normBase = $this->normalizeTrackingClassKey($classSeg, true);
                    $map[$otId]['fund'][$normSize] = true;
                    $map[$otId]['fund_base'][$normBase] = true;
                }
            }
        }

        foreach (['DOCUMENTACION_GIS/ALMACEN_FUNDICION', 'DOCUMENTACION_GIS/CALIDAD_FUNDICION'] as $root) {
            if (! $disk->exists($root)) {
                continue;
            }
            foreach ($disk->directories($root) as $dir) {
                $otId = $this->extractOtIdFromTrackingString(basename($dir), $activeOtSet);
                if ($otId === null) {
                    continue;
                }
                foreach ($disk->allFiles($dir) as $path) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    $rel = ltrim(substr(str_replace('\\', '/', $path), strlen($dir)), '/');
                    $relLow = strtolower($rel);
                    if (! str_contains($relLow, 'dibujo') && ! str_contains($relLow, 'dwg_fundicion') && $ext !== 'dwg') {
                        continue;
                    }
                    $parts = explode('/', $rel);
                    $firstSeg = $parts[0] ?? '';
                    $reservedTop = ['dibujos_fundicion', 'dwg_fundicion', 'preordenes', 'formatos_liberacion', 'scar', 'fdrdm', 'fdldm', 'extras', 'escaneados'];
                    $classSeg = (count($parts) > 1 && ! in_array(strtolower($firstSeg), $reservedTop, true)) ? $firstSeg : 'General';
                    $normSize = $this->normalizeTrackingClassKey($classSeg, false);
                    $normBase = $this->normalizeTrackingClassKey($classSeg, true);
                    $map[$otId]['fund'][$normSize] = true;
                    $map[$otId]['fund_base'][$normBase] = true;
                }
            }
        }

        $cncRoot = 'DOCUMENTACION_GIS/PROGRAMAS_MAQUINADOS';
        if ($disk->exists($cncRoot)) {
            foreach ($disk->directories($cncRoot) as $dir) {
                $folder = basename($dir);
                if (preg_match('/_R\d+$/i', $folder)) {
                    continue;
                }
                $otId = $this->extractOtIdFromTrackingString($folder, $activeOtSet);
                if ($otId === null) {
                    continue;
                }
                foreach ($disk->allFiles($dir) as $path) {
                    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (! in_array($ext, ['nc', 'cnc'], true)) {
                        continue;
                    }
                    $rel = ltrim(substr(str_replace('\\', '/', $path), strlen($dir)), '/');
                    $parts = explode('/', $rel);
                    $classSeg = count($parts) > 1 ? $parts[0] : 'General';
                    $normSize = $this->normalizeTrackingClassKey($classSeg, false);
                    $normBase = $this->normalizeTrackingClassKey($classSeg, true);
                    $map[$otId]['cnc'][$normSize] = true;
                    $map[$otId]['cnc_base'][$normBase] = true;
                }
            }
        }

        return $map;
    }

    private function evaluateTrackingProgrammingStage(
        array $activeOps,
        array $otClassCotas,
        array $otDrawings,
        string $keyWithSize,
        string $keyWithName,
        string $keyNoSize,
        bool $allowNoSizeFallback
    ): array {
        if (empty($activeOps)) {
            return ['status' => 'pending', 'icon' => '○', 'text' => 'Pendiente', 'sub' => 'Sin procesos', 'title' => 'Sin procesos de maquinado asignados'];
        }

        $cotasRequired = 0;
        $cotasSaved = 0;
        foreach ($activeOps as $opName) {
            if (in_array($opName, ['Soldadura y Soldadura PTA', 'Asentado', 'Rectificado'], true)) {
                continue;
            }
            $cotasRequired++;
            $searchProc = explode('_', $opName)[0];
            if (! empty($otClassCotas[$searchProc])) {
                $cotasSaved++;
            }
        }

        $cncBucket = $otDrawings['cnc'] ?? [];
        $cncBaseBucket = $otDrawings['cnc_base'] ?? [];
        $hasCnc = ! empty($cncBucket[$keyWithSize])
            || ! empty($cncBucket[$keyWithName])
            || ! empty($cncBucket['GENERAL'])
            || ($allowNoSizeFallback && ! empty($cncBaseBucket[$keyNoSize]));

        $hasCotas = $cotasRequired === 0 || $cotasSaved >= $cotasRequired;
        $sub = ($cotasRequired > 0 ? "Cotas {$cotasSaved}/{$cotasRequired}" : 'Cotas N/A').' · '.($hasCnc ? 'CNC ✓' : 'CNC ○');

        if ($hasCotas && $hasCnc) {
            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => "Programación lista ({$sub})"];
        }
        if ($cotasSaved > 0 || $hasCnc) {
            $short = $cotasSaved > 0 && ! $hasCnc
                ? ($hasCotas ? 'Falta CNC' : "Cotas {$cotasSaved}/{$cotasRequired}")
                : 'CNC ✓';

            return ['status' => 'progress', 'icon' => '◐', 'sub' => $short, 'title' => "Programación en proceso: {$sub}"];
        }

        return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => "Pendiente de programación ({$sub})"];
    }

    private function evaluateTrackingDrawingsStage(array $otDrawings, string $keyWithSize, string $keyWithName, string $keyNoSize, bool $allowNoSizeFallback): array
    {
        $hasClassDrawings = static function (array $bucket, array $baseBucket) use ($keyWithSize, $keyWithName, $keyNoSize, $allowNoSizeFallback): bool {
            if (! empty($bucket[$keyWithSize]) || ! empty($bucket[$keyWithName]) || ! empty($bucket['GENERAL'])) {
                return true;
            }

            return $allowNoSizeFallback && ! empty($baseBucket[$keyNoSize]);
        };

        $hasFund = $hasClassDrawings($otDrawings['fund'] ?? [], $otDrawings['fund_base'] ?? []);
        $hasMaq = $hasClassDrawings($otDrawings['maq'] ?? [], $otDrawings['maq_base'] ?? []);

        $detail = ($hasFund ? 'Fund ✓' : 'Fund ○').' · '.($hasMaq ? 'Maq ✓' : 'Maq ○');

        if ($hasFund && $hasMaq) {
            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => 'Dibujos de Fundición y Maquinados disponibles'];
        }
        if ($hasFund || $hasMaq) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => $hasFund ? 'Solo Fund.' : 'Solo Maq.', 'title' => 'Dibujos parciales: '.$detail];
        }

        return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Sin dibujos cargados'];
    }

    private function preloadTrackingFoundryBundle(array $activeOtSet): array
    {
        $histories = [];
        FundicionHistory::query()
            ->where('status', '!=', 'inactiva', 'and')
            ->orderBy('id', 'asc')
            ->chunk(500, function ($rows) use (&$histories, $activeOtSet) {
                foreach ($rows as $row) {
                    $otId = $this->extractOtIdFromTrackingString((string) $row->ot, $activeOtSet);
                    if ($otId !== null) {
                        $histories[$otId][] = $row;
                    }
                }
            });

        $scars = [];
        ScarModelo::query()
            ->orderByDesc('created_at')
            ->chunk(500, function ($rows) use (&$scars, $activeOtSet) {
                foreach ($rows as $row) {
                    $otId = $this->extractOtIdFromTrackingString((string) $row->ot, $activeOtSet);
                    if ($otId !== null) {
                        $scars[(string) $row->ot][mb_strtolower(trim((string) $row->tipo_modelo), 'UTF-8')] ??= $row;
                    }
                }
            });

        $liberaciones = [];
        LiberacionModeloFundicion::query()
            ->orderByDesc('created_at')
            ->chunk(500, function ($rows) use (&$liberaciones, $activeOtSet) {
                foreach ($rows as $row) {
                    $otId = $this->extractOtIdFromTrackingString((string) $row->ot, $activeOtSet);
                    if ($otId !== null) {
                        $key = mb_strtolower(trim((string) $row->tipo_modelo), 'UTF-8');
                        if (! isset($liberaciones[(string) $row->ot][$key])) {
                            $liberaciones[(string) $row->ot][$key] ??= $row;
                        }
                    }
                }
            });

        $preOrdenes = [];
        PreOrdenFundicion::query()
            ->orderByDesc('created_at')
            ->chunk(500, function ($rows) use (&$preOrdenes, $activeOtSet) {
                foreach ($rows as $row) {
                    $otId = $this->extractOtIdFromTrackingString((string) $row->ot, $activeOtSet);
                    if ($otId !== null) {
                        $preOrdenes[$otId][] = $row;
                    }
                }
            });

        return compact('histories', 'scars', 'liberaciones', 'preOrdenes');
    }

    private function evaluateTrackingFoundryStage(string $otId, string $className, array $bundle, bool $alreadyInMachining): array
    {
        $histories = $bundle['histories'][$otId] ?? [];
        if (empty($histories)) {
            if ($alreadyInMachining) {
                return ['status' => 'attention', 'icon' => '!', 'sub' => 'Sin registro', 'title' => 'Hay maquinado, pero falta evidencia del flujo de Fundición'];
            }

            return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Flujo de fundición no iniciado'];
        }

        $classLow = mb_strtolower(trim($className), 'UTF-8');
        $history = end($histories);
        $otKey = (string) $history->ot;

        $liberacion = $bundle['liberaciones'][$otKey][$classLow] ?? null;
        $scar = $bundle['scars'][$otKey][$classLow] ?? null;
        $decision = $liberacion ? ($liberacion->decision ?? $liberacion->estado ?? null) : null;
        $esReproceso = $liberacion && in_array($decision, ['rechazar', 'rechazado', 'mixto'], true);
        $esReprocesoRegistro = (bool) preg_match('/_R\d+$/i', $otKey);

        $castingPreordenExists = false;
        $reprocesoPreordenExists = false;
        foreach (($bundle['preOrdenes'][$otId] ?? []) as $po) {
            $poOt = (string) $po->ot;
            $fname = (string) ($po->pdf_filename ?? '');
            $isCasting = stripos($fname, 'casting') !== false || stripos($fname, 'pfc') !== false;
            $matchesClass = false;
            $filas = is_string($po->filas) ? json_decode($po->filas, true) : $po->filas;
            if (is_array($filas)) {
                foreach ($filas as $f) {
                    if (strcasecmp((string) ($f['clase'] ?? ($f['clase_nombre'] ?? '')), $className) === 0) {
                        $matchesClass = true;
                        break;
                    }
                }
            }
            if (! $matchesClass) {
                continue;
            }
            if ($poOt === $otKey && $isCasting) {
                $castingPreordenExists = true;
            }
            if (($esReprocesoRegistro && $poOt === $otKey) || (! $esReprocesoRegistro && str_starts_with($poOt, $otKey.'_R'))) {
                $reprocesoPreordenExists = true;
            }
        }

        $castingEnviado = $history->calidad_revision_status === 'casting_aprobado';
        $pasoFinalGenerado = $esReproceso ? $reprocesoPreordenExists : $castingPreordenExists;

        if ($esReproceso && ! $reprocesoPreordenExists) {
            return ['status' => 'attention', 'icon' => '!', 'sub' => $scar ? 'SCAR' : 'Reproceso', 'title' => 'Modelo rechazado / en reproceso'];
        }
        if (! $esReproceso && $castingEnviado) {
            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => 'Casting aprobado en Calidad Fundición; no confirma recepción física'];
        }
        if ($pasoFinalGenerado) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Casting', 'title' => 'Preorden de casting generada, pendiente de envío'];
        }
        if ($history->documentos_firmados_cargados || $liberacion !== null) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Calidad OK', 'title' => 'Calidad liberó el modelo, pendiente de casting'];
        }
        if ($history->pre_orden_email_sent || $history->documentos_revisados_calidad) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Calidad', 'title' => 'En evaluación de Calidad Fundición'];
        }
        if ($history->tiene_modelo || $history->pre_orden_sent || $history->dibujos_vistos_almacen || $history->alert_sent_at !== null) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Almacén', 'title' => 'En revisión/gestión de modelo en Almacén'];
        }

        return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Pendiente en Almacén Fundición'];
    }

    private function evaluateTrackingMachiningStage(Clase $class, ?Procesos $procesos, Collection $piezasRows, float $planned): array
    {
        // Reutilizar exactamente las operaciones y el conteo de OT en Progreso.
        $class->setRelation('procesos', $procesos);
        $class->setRelation('piezas', Pieza::hydrate($piezasRows->map(fn ($row) => (array) $row)->all()));
        $processes = $this->insertProcessesData($class, []);
        $duplicates = $piezasRows->groupBy(fn ($row) => $row->proceso.'|'.$row->n_pieza)
            ->filter(fn ($rows) => $rows->count() > 1);
        $operations = [];
        $covered = 0;
        $rejectedBefore = 0.0;
        $hasBad = false;
        foreach ($processes as $name => $process) {
            $good = (float) $process['pieces']['good'];
            $bad = (float) $process['pieces']['bad'];
            $available = max(0.0, $planned - $rejectedBefore);
            $names = $name === 'Soldadura y Soldadura PTA' ? ['Soldadura', 'Soldadura PTA'] : [$name];
            $hasDuplicates = $duplicates->contains(fn ($rows) => in_array($rows->first()->proceso, $names, true));
            $complete = ! $hasDuplicates && $available > 0 && $good + $bad >= $available;
            $status = $hasDuplicates || $bad > 0 ? 'attention' : ($complete ? 'done' : ($good > 0 ? 'progress' : 'pending'));
            $operations[] = compact('name', 'good', 'bad', 'available', 'status', 'hasDuplicates');
            $covered += $complete ? 1 : 0;
            $hasBad = $hasBad || $bad > 0;
            $rejectedBefore += $bad;
        }
        $total = count($operations);
        $status = $duplicates->isNotEmpty() || $hasBad ? 'attention'
            : ($total > 0 && $covered === $total ? 'done' : ($piezasRows->isNotEmpty() ? 'progress' : 'pending'));
        $icons = ['done' => '✓', 'progress' => '◐', 'attention' => '!', 'pending' => '○'];
        return [
            'has_pieces' => $piezasRows->isNotEmpty(),
            'active_ops' => array_keys($processes),
            'stage' => [
                'status' => $status,
                'icon' => $icons[$status],
                'sub' => "{$covered}/{$total} procesos",
                'title' => $duplicates->isNotEmpty() ? 'Hay piezas duplicadas: revisar OT en Progreso'
                    : ($total ? "{$covered} de {$total} procesos cubiertos; consultar cantidades y bajas" : 'Sin procesos configurados'),
                'operations' => $operations,
            ],
        ];
    }

    private function evaluateTrackingQuantityStage(float $done, float $target, string $emptyLabel): array
    {
        $fmt = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        if ($target > 0 && $done >= $target) {
            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => "Completado: {$fmt($done)} de {$fmt($target)}"];
        }
        if ($done > 0) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => "{$fmt($done)}/".($target > 0 ? $fmt($target) : '?'), 'title' => "Avance parcial: {$fmt($done)} de ".($target > 0 ? $fmt($target) : '?')];
        }

        return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => $emptyLabel];
    }

    private function evaluateTrackingDimensionalStage($report, float $totalPiezas, bool $required): array
    {
        if (! $report) {
            if (! $required) {
                return ['status' => 'na', 'icon' => '—', 'sub' => '', 'title' => 'Clase auxiliar sin formato dimensional'];
            }

            return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Reporte dimensional pendiente'];
        }

        $pdfs = (int) ($report->pdfs_count ?? 0);
        $hasExcel = ! empty($report->archivo_excel_ruta);
        $insp = (int) ($report->cantidad_inspeccionada ?? 0);
        $medidas = (int) ($report->medidas_count ?? 0);

        if ($report->estado === 'completado') {
            $detail = $pdfs > 0 ? "PDF v{$pdfs}" : ($hasExcel ? 'Excel cargado' : "{$insp} pzas");

            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => "Reporte dimensional listo ({$detail})"];
        }
        if ($insp > 0 || $medidas > 0 || $pdfs > 0 || $hasExcel) {
            $detail = $insp > 0 ? "{$insp}/{$totalPiezas} pzas"
                : ($medidas > 0 ? "{$medidas} med." : 'Con documento');
            return ['status' => 'progress', 'icon' => '◐', 'sub' => $detail, 'title' => 'Reporte dimensional con captura o documentos; cierre pendiente'];
        }

        return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Borrador', 'title' => 'Reporte dimensional abierto; generar un archivo no confirma su cierre'];
    }

    private function evaluateTrackingVolumetricStage($report, bool $required): array
    {
        if (! $report) {
            if (! $required) {
                return ['status' => 'na', 'icon' => '—', 'sub' => '', 'title' => 'Clase auxiliar sin reporte volumétrico'];
            }

            return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Reporte volumétrico / inspección visual pendiente'];
        }

        $pdfs = (int) ($report->pdfs_count ?? 0);
        $hasFile = ! empty($report->archivo_ruta);
        $medidas = (int) ($report->medidas_count ?? 0);

        if ($report->estado === 'completado') {
            $detail = $pdfs > 0 ? "PDF v{$pdfs}" : 'Adjunto cargado';

            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => "Volumétrico / Insp. visual completado ({$detail})"];
        }

        return ['status' => 'progress', 'icon' => '◐', 'sub' => $medidas > 0 ? "{$medidas} reg." : ($pdfs > 0 || $hasFile ? 'Con documento' : 'Borrador'), 'title' => 'Volumétrico iniciado; el archivo no confirma cierre de inspección'];
    }

    private function evaluateTrackingSalidaRazaStage($report, bool $required): array
    {
        if (! $report) {
            if (! $required) {
                return ['status' => 'na', 'icon' => '—', 'sub' => '', 'title' => 'Clase auxiliar sin salida a La Raza'];
            }

            return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Sin registro de envío hacia La Raza'];
        }

        $pdfs = (int) ($report->pdfs_count ?? 0);
        $sent = (int) ($report->getAttribute('sent_count') ?? 0);
        $total = (int) $report->total_piezas;

        if ($total > 0 && $sent >= $total) {
            $detail = $pdfs > 0 ? "PDF · {$sent}/{$total}" : "{$sent}/{$total} pzas";

            return ['status' => 'progress', 'icon' => '◐', 'sub' => 'Captura completa', 'title' => "Reporte de salida capturado ({$detail}); no confirma entrega ni traslado"];
        }

        return ['status' => 'progress', 'icon' => '◐', 'sub' => "{$sent}/{$total}", 'title' => "Salida a La Raza en captura ({$sent}/{$total} pzas)"];
    }

    private function evaluateTrackingDeliveriesStage(float $entregadas, float $pedido, bool $hasRemision, bool $isFinished): array
    {
        $fmt = static fn (float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
        if ($pedido > 0 && $entregadas >= $pedido) {
            return ['status' => 'done', 'icon' => '✓', 'sub' => '', 'title' => $pedido > 0 ? "Entrega completa ({$fmt($entregadas)}/{$fmt($pedido)})" : 'Clase finalizada'];
        }
        if ($entregadas > 0 || $hasRemision) {
            return ['status' => 'progress', 'icon' => '◐', 'sub' => $entregadas > 0 ? "{$fmt($entregadas)}/{$fmt($pedido)}" : 'Remisión', 'title' => 'Entregas parciales registradas'];
        }

        return ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Sin entregas registradas'];
    }

    /**
     * Desactivar OTs seleccionadas desde el Dashboard de Prioridades.
     * Solo accesible para el perfil Master (perfil = 3).
     * Pone finalizada = 2 a todas las clases de las OTs seleccionadas.
     */
    public function deactivatePriorities(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para desactivar Órdenes de Trabajo.',
            ], 403);
        }

        $validated = $request->validate([
            'ot_ids' => 'required|array|min:1',
            'ot_ids.*' => 'required|string',
        ]);

        $otIds = $validated['ot_ids'];

        DB::beginTransaction();
        try {
            // Actualizar todas las clases de las OTs a finalizada = 2
            $affectedClasses = Clase::whereIn('id_ot', $otIds)->update(['finalizada' => 2]);

            DB::commit();
            \App\Models\CatalogoClase::clearCache();

            return response()->json([
                'success' => true,
                'message' => count($otIds).' Órden(es) de Trabajo desactivada(s) correctamente.',
                'deactivated_ots' => $otIds,
                'affected_classes' => $affectedClasses,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al desactivar OTs en prioridades: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'ot_ids' => $otIds,
            ]);

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Ocurrió un error al desactivar las OTs seleccionadas: '.$e->getMessage()
                    : 'Ocurrió un error al desactivar las OTs seleccionadas.',
            ], 500);
        }
    }

    /**
     * Vista de Prioridades Desactivadas (Exclusivo Master)
     */
    public function prioritiesDisabledView(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'])) {
            abort(403, 'Acceso denegado: Esta vista es de uso exclusivo para personal autorizado.');
        }

        $startWeek = $request->input('start_week');
        $endWeek = $request->input('end_week');
        $otId = $request->input('ot_id');

        $query = Orden_trabajo::with(['moldura', 'clases'])
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 2);
            });

        if (! empty($otId)) {
            $query->where('id', $otId);
        }

        $currentYear = (int) now()->year;
        $startWeekParsed = Orden_trabajo::parsePriorityWeek($startWeek, null, $currentYear);
        $endWeekParsed = Orden_trabajo::parsePriorityWeek($endWeek, null, $currentYear);
        $startWeekKey = $startWeekParsed['key'] ?? null;
        $endWeekKey = $endWeekParsed['key'] ?? null;

        $workOrders = $query
            ->orderByRaw('CASE WHEN prioridad IS NULL OR prioridad = 0 THEN 999999 ELSE prioridad END ASC')
            ->orderBy('id', 'ASC')
            ->get();

        $groupedWOs = [];
        foreach ($workOrders as $wo) {
            $parsedWeek = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $woKey = $parsedWeek['key'] ?? null;

            if ($woKey === null && ($startWeekKey !== null || $endWeekKey !== null)) {
                continue;
            }

            if ($startWeekKey !== null && $woKey !== null && $woKey < $startWeekKey) {
                continue;
            }
            if ($endWeekKey !== null && $woKey !== null && $woKey > $endWeekKey) {
                continue;
            }

            $semana = $parsedWeek ? $parsedWeek['code'] : 'Sin Semana';
            $groupedWOs[$semana][] = $wo;
        }

        uksort($groupedWOs, function ($a, $b) use ($currentYear) {
            if ($a === 'Sin Semana') {
                return 1;
            }
            if ($b === 'Sin Semana') {
                return -1;
            }

            $ka = Orden_trabajo::parsePriorityWeek((string) $a, null, $currentYear)['key'] ?? 0;
            $kb = Orden_trabajo::parsePriorityWeek((string) $b, null, $currentYear)['key'] ?? 0;

            return $ka <=> $kb;
        });

        if (isset($groupedWOs['Sin Semana'])) {
            usort($groupedWOs['Sin Semana'], function ($a, $b) {
                $timeA = $a->created_at ? $a->created_at->timestamp : 0;
                $timeB = $b->created_at ? $b->created_at->timestamp : 0;
                if ($timeA === $timeB) {
                    return (int) $b->id <=> (int) $a->id;
                }

                return $timeB <=> $timeA;
            });
        }

        $allOts = Orden_trabajo::whereHas('clases', function ($q) {
            $q->where('finalizada', 2);
        })
            ->with('moldura')
            ->orderBy('id', 'desc')
            ->get();

        $allWeeksRaw = $allOts
            ->map(function ($ot) use ($currentYear) {
                return Orden_trabajo::parsePriorityWeek($ot->semana_entrega_cliente, $ot->fecha_entrega_cliente, $currentYear);
            })
            ->filter()
            ->unique('code')
            ->sortBy('key')
            ->pluck('code')
            ->values()
            ->toArray();

        return view('wo_views.priorities_disabled', compact('groupedWOs', 'allOts', 'allWeeksRaw', 'startWeek', 'endWeek', 'otId', 'currentYear'));
    }

    /**
     * Descarga de Prioridades Desactivadas en PDF
     */
    public function downloadPrioritiesDisabledPdf(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'])) {
            abort(403, 'Acceso denegado: Esta vista es de uso exclusivo para personal autorizado.');
        }

        $startWeek = $request->input('start_week');
        $endWeek = $request->input('end_week');
        $otId = $request->input('ot_id');

        $query = Orden_trabajo::with(['moldura', 'clases'])
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 2);
            });

        if (! empty($otId)) {
            $query->where('id', $otId);
        }

        $currentYear = (int) now()->year;
        $startWeekParsed = Orden_trabajo::parsePriorityWeek($startWeek, null, $currentYear);
        $endWeekParsed = Orden_trabajo::parsePriorityWeek($endWeek, null, $currentYear);
        $startWeekKey = $startWeekParsed['key'] ?? null;
        $endWeekKey = $endWeekParsed['key'] ?? null;

        $workOrders = $query
            ->orderByRaw('CASE WHEN prioridad IS NULL OR prioridad = 0 THEN 999999 ELSE prioridad END ASC')
            ->orderBy('id', 'ASC')
            ->get();

        $groupedWOs = [];
        foreach ($workOrders as $wo) {
            $parsedWeek = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $woKey = $parsedWeek['key'] ?? null;

            if ($woKey === null && ($startWeekKey !== null || $endWeekKey !== null)) {
                continue;
            }

            if ($startWeekKey !== null && $woKey !== null && $woKey < $startWeekKey) {
                continue;
            }
            if ($endWeekKey !== null && $woKey !== null && $woKey > $endWeekKey) {
                continue;
            }

            $semana = $parsedWeek ? $parsedWeek['code'] : 'Sin Semana';
            $groupedWOs[$semana][] = $wo;
        }

        uksort($groupedWOs, function ($a, $b) use ($currentYear) {
            if ($a === 'Sin Semana') {
                return 1;
            }
            if ($b === 'Sin Semana') {
                return -1;
            }

            $ka = Orden_trabajo::parsePriorityWeek((string) $a, null, $currentYear)['key'] ?? 0;
            $kb = Orden_trabajo::parsePriorityWeek((string) $b, null, $currentYear)['key'] ?? 0;

            return $ka <=> $kb;
        });

        if (isset($groupedWOs['Sin Semana'])) {
            usort($groupedWOs['Sin Semana'], function ($a, $b) {
                $timeA = $a->created_at ? $a->created_at->timestamp : 0;
                $timeB = $b->created_at ? $b->created_at->timestamp : 0;
                if ($timeA === $timeB) {
                    return (int) $b->id <=> (int) $a->id;
                }

                return $timeB <=> $timeA;
            });
        }

        $pdfTitle = 'PRIORIDADES DESACTIVADAS';
        $pdf = FacadePdf::loadView('wo_views.priorities_pdf_export', compact('groupedWOs', 'startWeek', 'endWeek', 'pdfTitle'));

        $pdf->setOption(['isPhpEnabled' => true]);
        $pdf->setPaper('letter', 'landscape');

        return $pdf->download('Prioridades_Desactivadas_GIS.pdf');
    }

    /**
     * Reactivar OTs seleccionadas desde Prioridades Desactivadas.
     * Solo accesible para el perfil Master (perfil = 3).
     * Devuelve las clases con finalizada = 2 a finalizada = 0 para que reaparezcan en todas las vistas.
     */
    public function reactivatePriorities(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para reactivar Órdenes de Trabajo.',
            ], 403);
        }

        $validated = $request->validate([
            'ot_ids' => 'required|array|min:1',
            'ot_ids.*' => 'required|string',
        ]);

        $otIds = $validated['ot_ids'];

        DB::beginTransaction();
        try {
            // Actualizar las clases que estaban en finalizada = 2 de regreso a 0 (activas)
            $affectedClasses = Clase::whereIn('id_ot', $otIds)
                ->where('finalizada', 2)
                ->update(['finalizada' => 0]);

            DB::commit();
            \App\Models\CatalogoClase::clearCache();

            return response()->json([
                'success' => true,
                'message' => count($otIds).' Órden(es) de Trabajo reactivada(s) con éxito. Ya están disponibles en todas las vistas.',
                'reactivated_ots' => $otIds,
                'affected_classes' => $affectedClasses,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al reactivar OTs: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'ot_ids' => $otIds,
            ]);

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Ocurrió un error al reactivar las OTs seleccionadas: '.$e->getMessage()
                    : 'Ocurrió un error al reactivar las OTs seleccionadas.',
            ], 500);
        }
    }

    /**
     * Ocultar y respaldar OTs desde Prioridades Desactivadas (Exclusivo Master).
     * No elimina las filas de la base de datos (se preservan clases, piezas, procesos, trazabilidad),
     * actualiza clases.finalizada a 3 para ocultarlas y genera el respaldo automático
     * en PDF (Piezas, Soldadura, Soldadura PTA) y clonación de DOCUMENTACION_GIS respectiva,
     * empaquetando todo en ZIP "Reportes OT [Numero] - [Nombre] - [Fecha].zip"
     * guardado en storage/app/RESPALDO_PRIORIDADES/ y disponible para descarga inmediata.
     */
    public function deletePrioritiesPermanently(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            return response()->json([
                'success' => false,
                'message' => 'No tienes permisos para eliminar u ocultar Órdenes de Trabajo.',
            ], 403);
        }

        $validated = $request->validate([
            'ot_ids' => 'required|array|min:1',
            'ot_ids.*' => 'required|string',
        ]);

        $otIds = $validated['ot_ids'];

        @ini_set('max_execution_time', '600');
        @ini_set('memory_limit', '2048M');
        @set_time_limit(600);

        $baseBackupPath = storage_path('app/RESPALDO_PRIORIDADES');
        if (! file_exists($baseBackupPath)) {
            mkdir($baseBackupPath, 0755, true);
        }
        $baseDocGis = storage_path('app/DOCUMENTACION_GIS');
        $fecha = date('d-m-Y');

        $pzasController = app(PzasGeneralesController::class);
        $processedOts = [];
        $generatedZipFiles = [];

        DB::beginTransaction();
        try {
            foreach ($otIds as $idWOrder) {
                $ot = Orden_trabajo::with(['moldura', 'clases'])->find($idWOrder);
                if (! $ot) {
                    continue;
                }

                $productName = $ot->moldura ? $ot->moldura->nombre : ($ot->nombre_producto ?? 'Sin_Moldura');
                $cleanProduct = $this->sanitizePathSegment($productName);

                // Carpeta temporal de trabajo para compilar PDFs y clonar archivos antes de comprimir
                $tempFolderName = 'tmp_OT_'.$ot->id.'_'.uniqid();
                $otBackupPath = $baseBackupPath.DIRECTORY_SEPARATOR.$tempFolderName;
                if (! file_exists($otBackupPath)) {
                    mkdir($otBackupPath, 0755, true);
                }

                $reportNames = [];

                // 1. Reportes de Piezas (divididos por Clase y luego por Proceso para evitar reportes gigantes)
                $piecesReportCount = 0;
                foreach ($ot->clases as $clase) {
                    $totalPiecesInClass = Pieza::query()
                        ->where('id_ot', '=', $ot->id, 'and')
                        ->where('id_clase', '=', $clase->id, 'and')
                        ->count();

                    if ($totalPiecesInClass === 0) {
                        continue;
                    }

                    $cleanClase = $this->sanitizePathSegment($clase->nombre);

                    // Obtener procesos con piezas registradas en esta clase
                    $distinctProcesses = Pieza::query()
                        ->where('id_ot', '=', $ot->id, 'and')
                        ->where('id_clase', '=', $clase->id, 'and')
                        ->whereNotNull('proceso')
                        ->where('proceso', '!=', '', 'and')
                        ->distinct()
                        ->pluck('proceso');

                    if ($distinctProcesses->isEmpty()) {
                        // Respaldo de clase general si no tienen proceso asignado
                        try {
                            $selectedItems = [];
                            $infoPieces = [];
                            $filtersData = $pzasController->getFiltersInfo();
                            $piecesData = [
                                'workOrder' => (string) $ot->id,
                                'class' => $clase->nombre,
                                'action' => 'pdf',
                            ];
                            $pieces = $pzasController->buscarPiezas($piecesData, $selectedItems, true, true, true);
                            if (is_array($pieces) && count($pieces) > 0) {
                                $pzasController->saveInfoPzas($infoPieces, $pieces);
                                $pdfPiezas = FacadePdf::loadView('pieces_views.piecesReport.pdf', compact('pieces', 'piecesData', 'infoPieces', 'filtersData', 'selectedItems'));
                                $classDir = $otBackupPath.DIRECTORY_SEPARATOR.'Reportes_Piezas'.DIRECTORY_SEPARATOR.$cleanClase;
                                if (! file_exists($classDir)) {
                                    mkdir($classDir, 0755, true);
                                }
                                $piezasFile = "OT_{$ot->id}_{$cleanClase}_General_Reporte_Piezas.pdf";
                                file_put_contents($classDir.DIRECTORY_SEPARATOR.$piezasFile, $pdfPiezas->output());
                                $piecesReportCount++;
                            }
                        } catch (\Throwable $e) {
                            Log::warning("No se pudo generar Reporte de Piezas general para clase {$clase->nombre} de OT {$ot->id}: ".$e->getMessage());
                        }
                    } else {
                        foreach ($distinctProcesses as $proc) {
                            try {
                                $selectedItems = [];
                                $infoPieces = [];
                                $filtersData = $pzasController->getFiltersInfo();
                                $piecesData = [
                                    'workOrder' => (string) $ot->id,
                                    'class' => $clase->nombre,
                                    'process' => $proc,
                                    'action' => 'pdf',
                                ];
                                $pieces = $pzasController->buscarPiezas($piecesData, $selectedItems, true, true, true);
                                if (is_array($pieces) && count($pieces) > 0) {
                                    $pzasController->saveInfoPzas($infoPieces, $pieces);
                                    $pdfPiezas = FacadePdf::loadView('pieces_views.piecesReport.pdf', compact('pieces', 'piecesData', 'infoPieces', 'filtersData', 'selectedItems'));

                                    $cleanProc = $this->sanitizePathSegment($proc);
                                    $classDir = $otBackupPath.DIRECTORY_SEPARATOR.'Reportes_Piezas'.DIRECTORY_SEPARATOR.$cleanClase;
                                    if (! file_exists($classDir)) {
                                        mkdir($classDir, 0755, true);
                                    }
                                    $piezasFile = "OT_{$ot->id}_{$cleanClase}_{$cleanProc}_Reporte_Piezas.pdf";
                                    file_put_contents($classDir.DIRECTORY_SEPARATOR.$piezasFile, $pdfPiezas->output());
                                    $piecesReportCount++;
                                }
                            } catch (\Throwable $e) {
                                Log::warning("No se pudo generar Reporte de Piezas para clase {$clase->nombre} proceso {$proc} de OT {$ot->id}: ".$e->getMessage());
                            }
                        }
                    }
                }

                if ($piecesReportCount > 0) {
                    $reportNames[] = "Reportes de Piezas ({$piecesReportCount} PDFs por clase y proceso)";
                }

                // 2. Reporte de Soldadura (solo si la OT tiene piezas en proceso Soldadura)
                $hasSoldadura = Pieza::query()
                    ->where('id_ot', '=', $ot->id, 'and')
                    ->where('proceso', '=', 'Soldadura', 'and')
                    ->exists();

                if ($hasSoldadura) {
                    try {
                        $reqSold = new Request(['workOrder' => (string) $ot->id, 'process' => 'Soldadura']);
                        $respSold = $pzasController->downloadSoldaduraExtraInfoPDF($reqSold);
                        if ($respSold instanceof Response) {
                            $soldFile = "OT_{$ot->id}_{$cleanProduct}_Reporte_Soldadura.pdf";
                            file_put_contents($otBackupPath.DIRECTORY_SEPARATOR.$soldFile, $respSold->getContent());
                            $reportNames[] = 'Reporte de Soldadura';
                        }
                    } catch (\Throwable $e) {
                        Log::warning("No se pudo generar Reporte de Soldadura para respaldo de OT {$ot->id}: ".$e->getMessage());
                    }
                }

                // 3. Reporte de Soldadura PTA (solo si la OT tiene piezas en proceso Soldadura PTA)
                $hasPta = Pieza::query()
                    ->where('id_ot', '=', $ot->id, 'and')
                    ->where('proceso', '=', 'Soldadura PTA', 'and')
                    ->exists();

                if ($hasPta) {
                    try {
                        $reqPta = new Request(['workOrder' => (string) $ot->id, 'process' => 'Soldadura PTA']);
                        $respPta = $pzasController->downloadSoldaduraExtraInfoPDF($reqPta);
                        if ($respPta instanceof Response) {
                            $ptaFile = "OT_{$ot->id}_{$cleanProduct}_Reporte_Soldadura_PTA.pdf";
                            file_put_contents($otBackupPath.DIRECTORY_SEPARATOR.$ptaFile, $respPta->getContent());
                            $reportNames[] = 'Reporte de Soldadura PTA';
                        }
                    } catch (\Throwable $e) {
                        Log::warning("No se pudo generar Reporte de Soldadura PTA para respaldo de OT {$ot->id}: ".$e->getMessage());
                    }
                }

                // 4. Clonar carpetas respectivas de DOCUMENTACION_GIS (únicamente carpetas de esta OT con archivos reales, excluyendo INACTIVAS)
                $clonedDocCount = 0;
                if (is_dir($baseDocGis)) {
                    $categories = scandir($baseDocGis);
                    foreach ($categories as $cat) {
                        if ($cat === '.' || $cat === '..' || strtoupper($cat) === 'INACTIVAS') {
                            continue;
                        }
                        $catPath = $baseDocGis.DIRECTORY_SEPARATOR.$cat;
                        if (! is_dir($catPath)) {
                            continue;
                        }

                        // Caso A: Si la categoría misma es la carpeta de la OT (ej: DOCUMENTACION_GIS/OT 6844)
                        if (preg_match('/^OT[ _-]?'.preg_quote((string) $ot->id, '/').'(\b|[^0-9])/i', $cat)) {
                            $fileCount = $this->countFilesInDirectory($catPath);
                            if ($fileCount > 0) {
                                $targetDir = $otBackupPath.DIRECTORY_SEPARATOR.'DOCUMENTACION_GIS'.DIRECTORY_SEPARATOR.$cat;
                                File::copyDirectory($catPath, $targetDir);
                                $reportNames[] = "Documentación GIS ({$cat})";
                                $clonedDocCount++;
                            }

                            continue;
                        }

                        // Caso B: Subcarpetas por departamento/categoría (ALMACEN_FUNDICION, CALIDAD_FUNDICION, DIBUJOS, etc.)
                        $subDirs = scandir($catPath);
                        foreach ($subDirs as $sub) {
                            if ($sub === '.' || $sub === '..') {
                                continue;
                            }
                            $subPath = $catPath.DIRECTORY_SEPARATOR.$sub;
                            if (! is_dir($subPath)) {
                                continue;
                            }
                            if (preg_match('/^OT[ _-]?'.preg_quote((string) $ot->id, '/').'(\b|[^0-9])/i', $sub)) {
                                $fileCount = $this->countFilesInDirectory($subPath);
                                if ($fileCount > 0) {
                                    $targetDir = $otBackupPath.DIRECTORY_SEPARATOR.'DOCUMENTACION_GIS'.DIRECTORY_SEPARATOR.$cat.DIRECTORY_SEPARATOR.$sub;
                                    File::copyDirectory($subPath, $targetDir);
                                    $reportNames[] = "Documentación GIS ({$cat}/{$sub})";
                                    $clonedDocCount++;
                                }
                            }
                        }
                    }
                }

                // Si no se generaron reportes ni documentos, crear ficha mínima de información
                if (empty($reportNames)) {
                    file_put_contents(
                        $otBackupPath.DIRECTORY_SEPARATOR."OT_{$ot->id}_Info.txt",
                        "Respaldo de Orden de Trabajo {$ot->id} - {$productName}\nFecha: {$fecha}\nSin piezas ni documentación adicional registrada."
                    );
                    $reportNames[] = 'Ficha de Información';
                }

                // 5. Crear el archivo ZIP en storage/app/RESPALDO_PRIORIDADES/
                $zipFileName = "Reportes OT {$ot->id} - {$cleanProduct} - {$fecha}.zip";
                $zipFilePath = $baseBackupPath.DIRECTORY_SEPARATOR.$zipFileName;

                $zip = new ZipArchive();
                if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    $this->addDirectoryToZip($zip, $otBackupPath, '');
                    $zip->close();
                    $generatedZipFiles[] = [
                        'ot_id' => $ot->id,
                        'file_name' => $zipFileName,
                        'file_path' => $zipFilePath,
                    ];
                } else {
                    Log::warning("No se pudo crear archivo ZIP de respaldo para OT {$ot->id} en {$zipFilePath}");
                }

                // Eliminar carpeta temporal de trabajo
                File::deleteDirectory($otBackupPath);

                // 6. Ocultar la OT (actualizar clases a finalizada = 3) sin borrar ningún registro
                Clase::where('id_ot', '=', $ot->id, 'and')->update(['finalizada' => 3]);
                \App\Models\CatalogoClase::clearCache();

                // 7. Registrar en SystemLog
                SystemLog::create([
                    'user_matricula' => auth()->user()->matricula ?? 'MASTER',
                    'action' => 'Eliminación y Respaldo de OT',
                    'details' => "El usuario Master eliminó/ocultó la OT {$ot->id} y generó el respaldo comprimido ({$zipFileName}) con ".implode(', ', $reportNames).' en storage/app/RESPALDO_PRIORIDADES/.',
                    'ot' => $ot->id,
                    'id_ot' => $ot->id,
                ]);

                $processedOts[] = [
                    'id' => $ot->id,
                    'product' => $productName,
                    'zip_file' => $zipFileName,
                    'reports' => $reportNames,
                    'cloned_doc_count' => $clonedDocCount,
                ];
            }

            DB::commit();

            // Determinar archivo para descarga inmediata
            $downloadFileName = null;
            if (count($generatedZipFiles) === 1) {
                $downloadFileName = $generatedZipFiles[0]['file_name'];
            } elseif (count($generatedZipFiles) > 1) {
                $downloadFileName = "Reportes OTs - {$fecha}.zip";
                $bundlePath = $baseBackupPath.DIRECTORY_SEPARATOR.$downloadFileName;
                $bundleZip = new ZipArchive();
                if ($bundleZip->open($bundlePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                    foreach ($generatedZipFiles as $gz) {
                        $bundleZip->addFile($gz['file_path'], $gz['file_name']);
                    }
                    $bundleZip->close();
                }
            }

            Log::info('Master [user '.auth()->id().'] ocultó y respaldó '.count($processedOts).' OTs en formato ZIP.', [
                'ot_ids' => $otIds,
                'zip_file' => $downloadFileName,
                'backup_folder' => 'storage/app/RESPALDO_PRIORIDADES',
            ]);

            return response()->json([
                'success' => true,
                'message' => count($processedOts).' Órden(es) de Trabajo eliminada(s) y respaldada(s) en formato ZIP con éxito.',
                'deleted_ots' => $otIds,
                'backup_dir' => 'storage/app/RESPALDO_PRIORIDADES',
                'zip_file' => $downloadFileName,
                'download_url' => $downloadFileName ? route('master.priorities.download_backup_zip', ['file' => $downloadFileName]) : null,
                'processed' => $processedOts,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al ocultar y respaldar OTs desde prioridades desactivadas: '.$e->getMessage(), [
                'trace' => $e->getTraceAsString(),
                'ot_ids' => $otIds,
            ]);

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Ocurrió un error al procesar el respaldo y eliminación de las OTs: '.$e->getMessage()
                    : 'Ocurrió un error al procesar el respaldo y eliminación de las OTs.',
            ], 500);
        }
    }

    /**
     * Descargar archivo ZIP de respaldo de prioridades (Exclusivo Master).
     */
    public function downloadBackupZip(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            abort(403, 'No tienes permisos para descargar respaldos de Órdenes de Trabajo.');
        }

        $fileName = basename((string) $request->query('file'));
        if (empty($fileName) || ! str_ends_with(strtolower($fileName), '.zip')) {
            abort(400, 'Nombre de archivo de respaldo no válido.');
        }

        $filePath = storage_path('app/RESPALDO_PRIORIDADES'.DIRECTORY_SEPARATOR.$fileName);
        if (! file_exists($filePath)) {
            abort(404, 'El archivo de respaldo solicitado no existe en storage/app/RESPALDO_PRIORIDADES.');
        }

        return response()->download($filePath, $fileName, [
            'Content-Type' => 'application/zip',
        ]);
    }

    /**
     * Agregar directorio recursivamente a un archivo ZipArchive.
     */
    private function addDirectoryToZip(ZipArchive $zip, string $sourcePath, string $zipSubPath = ''): void
    {
        if (! is_dir($sourcePath)) {
            return;
        }

        $items = scandir($sourcePath);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $realItemPath = $sourcePath.DIRECTORY_SEPARATOR.$item;
            $inZipPath = $zipSubPath !== '' ? $zipSubPath.'/'.$item : $item;

            if (is_dir($realItemPath)) {
                $zip->addEmptyDir($inZipPath);
                $this->addDirectoryToZip($zip, $realItemPath, $inZipPath);
            } elseif (is_file($realItemPath)) {
                $zip->addFile($realItemPath, $inZipPath);
            }
        }
    }

    /**
     * Sanitizar nombre para uso seguro en archivos y directorios.
     */
    private function sanitizePathSegment(string $name): string
    {
        $clean = preg_replace('/[\\\\\/:\*\?"<>\|]/', '_', $name);

        return trim(preg_replace('/\s+/', ' ', $clean));
    }

    /**
     * Contar recursivamente la cantidad de archivos reales en un directorio.
     */
    private function countFilesInDirectory(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }

        $count = 0;
        $items = scandir($dir);
        if ($items === false) {
            return 0;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $fullPath = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_file($fullPath)) {
                $count++;
            } elseif (is_dir($fullPath)) {
                $count += $this->countFilesInDirectory($fullPath);
            }
        }

        return $count;
    }

    /**
     * Descarga de Prioridades en PDF (Dashboard Master)
     */
    public function downloadPrioritiesPdf(Request $request)
    {
        $startWeek = $request->input('start_week');
        $endWeek = $request->input('end_week');
        $otId = $request->input('ot_id');
        $currentYear = (int) now()->year;
        $currentWeek = Orden_trabajo::calendarWeekForDate();
        $currentWeekKey = ($currentYear * 100) + $currentWeek;

        $startWeekParsed = Orden_trabajo::parsePriorityWeek($startWeek, null, $currentYear);
        $endWeekParsed = Orden_trabajo::parsePriorityWeek($endWeek, null, $currentYear);
        $startWeekKey = $startWeekParsed['key'] ?? null;
        $endWeekKey = $endWeekParsed['key'] ?? null;

        $query = Orden_trabajo::with(['moldura', 'clases'])
            ->whereDoesntHave('clases', function ($q) {
                $q->where('finalizada', 2);
            })
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            });

        if (! empty($otId)) {
            $query->where('id', $otId);
        }

        $workOrders = $query
            ->orderByRaw('CASE WHEN prioridad IS NULL OR prioridad = 0 THEN 999999 ELSE prioridad END ASC')
            ->orderBy('id', 'ASC')
            ->get();

        $hasManualWeekRange = $startWeekKey !== null || $endWeekKey !== null;
        $hasActiveFilters = $hasManualWeekRange || ! empty($otId);

        $validSections = ['past', 'current_future', 'unassigned'];
        $selectedSections = null;
        if (! $hasActiveFilters) {
            $rawSections = $request->input('sections', '');
            $parsedSections = is_array($rawSections)
                ? $rawSections
                : explode(',', (string) $rawSections);
            $parsedSections = array_values(array_unique(array_filter(
                array_map('trim', $parsedSections),
                static fn ($sec) => in_array($sec, $validSections, true)
            )));

            // Si no hay filtros activos ni secciones desplegadas, descargar actual a futuros por defecto
            $selectedSections = count($parsedSections) > 0 ? $parsedSections : ['current_future'];
        }

        $groupedWOs = [];
        foreach ($workOrders as $wo) {
            $parsedWeek = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $woKey = $parsedWeek['key'] ?? null;

            if ($woKey === null && $hasManualWeekRange) {
                continue;
            }

            if ($startWeekKey !== null && $woKey !== null && $woKey < $startWeekKey) {
                continue;
            }
            if ($endWeekKey !== null && $woKey !== null && $woKey > $endWeekKey) {
                continue;
            }

            if ($selectedSections !== null) {
                if ($woKey === null) {
                    $woSection = 'unassigned';
                } elseif ($woKey >= $currentWeekKey) {
                    $woSection = 'current_future';
                } else {
                    $woSection = 'past';
                }

                if (! in_array($woSection, $selectedSections, true)) {
                    continue;
                }
            }

            $semana = $parsedWeek ? $parsedWeek['code'] : 'Sin Semana';
            $groupedWOs[$semana][] = $wo;
        }

        // Ordenar semanas en orden cronológico ascendente (Semanas Pasadas desde Sem 1, luego Actuales y Futuras, y "Sin Semana" al final)
        uksort($groupedWOs, function ($a, $b) use ($currentYear) {
            if ($a === 'Sin Semana') {
                return 1;
            }
            if ($b === 'Sin Semana') {
                return -1;
            }

            $ka = Orden_trabajo::parsePriorityWeek((string) $a, null, $currentYear)['key'] ?? 0;
            $kb = Orden_trabajo::parsePriorityWeek((string) $b, null, $currentYear)['key'] ?? 0;

            return $ka <=> $kb;
        });

        // Para OTs sin semana asignada ("Sin Semana"), ordenarlas por fecha de creación de la más reciente a la menos reciente (DESC)
        if (isset($groupedWOs['Sin Semana'])) {
            usort($groupedWOs['Sin Semana'], function ($a, $b) {
                $timeA = $a->created_at ? $a->created_at->timestamp : 0;
                $timeB = $b->created_at ? $b->created_at->timestamp : 0;
                if ($timeA === $timeB) {
                    return (int) $b->id <=> (int) $a->id;
                }

                return $timeB <=> $timeA;
            });
        }

        $pdf = FacadePdf::loadView('wo_views.priorities_pdf_export', compact(
            'groupedWOs',
            'startWeek',
            'endWeek',
            'otId',
            'selectedSections',
            'currentWeek',
            'currentYear',
            'currentWeekKey'
        ));

        $pdf->setOption(['isPhpEnabled' => true]);
        $pdf->setPaper('letter', 'landscape');

        return $pdf->download('Prioridades_GIS.pdf');
    }

    /**
     * Autoguardado AJAX para campos vacíos en la vista de Prioridades
     */
    public function autosavePriority(Request $request)
    {
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para modificar información en Prioridades (Modo Solo Lectura).'], 403);
        }

        $request->validate([
            'ot_id' => 'required|exists:orden_trabajo,id',
            'clase_id' => 'nullable|exists:clases,id',
            'field' => 'required|string',
            'value' => 'nullable|string',
        ]);

        $allowedFields = [
            'fecha_real',
            'forma_grabados',
            'entrega_tecamac',
            'observaciones_prioridad',
            'fecha_entrega_fundicion',
            'semana_entrega_cliente',
            'proveedor',
            'proveedor_material',
        ];

        $field = (string) $request->input('field');
        $value = $request->input('value');
        $otId = $request->input('ot_id');
        $claseId = $request->input('clase_id');

        if (! in_array($field, $allowedFields)) {
            return response()->json(['success' => false, 'message' => 'Campo no permitido.'], 403);
        }

        if ($field === 'fecha_entrega_fundicion' && ! empty($value)) {
            try {
                // Replace slashes with dashes to help Carbon parse DD/MM/YYYY better
                $cleanValue = str_replace('/', '-', $value);
                $value = Carbon::parse($cleanValue)->format('Y-m-d');
            } catch (\Exception $e) {
                return response()->json(['success' => false, 'message' => 'Formato de fecha inválido.'], 400);
            }
        }

        if ($request->boolean('apply_to_all') || $request->input('apply_to_all') == '1') {
            $wo = Orden_trabajo::find($otId);
            if ($wo) {
                if (in_array($field, ['fecha_entrega_fundicion', 'entrega_tecamac', 'fecha_real'])) {
                    $wo->{$field} = $value;
                    $wo->save();
                    Clase::where('id_ot', '=', $wo->id, 'and')->update([$field => $value]);

                    return response()->json(['success' => true]);
                }
                if (in_array($field, ['proveedor', 'proveedor_material'])) {
                    $wo->proveedor_material = $value;
                    $wo->save();
                    Clase::where('id_ot', '=', $wo->id, 'and')->update(['proveedor' => $value]);

                    return response()->json(['success' => true]);
                }
            }
        }

        $batchDates = $request->input('batch_dates');
        if ($request->has('batch_dates') && is_array($batchDates)) {
            if (in_array($field, ['fecha_entrega_fundicion', 'entrega_tecamac', 'fecha_real'])) {
                foreach ($batchDates as $item) {
                    if (isset($item['clase_id'])) {
                        $val = ! empty($item['fecha']) ? str_replace('/', '-', $item['fecha']) : null;
                        if ($val) {
                            try {
                                $val = Carbon::parse($val)->format('Y-m-d');
                            } catch (\Exception $e) {
                                $val = null;
                            }
                        }
                        Clase::where('id', '=', $item['clase_id'], 'and')->update([$field => $val]);
                    }
                }

                return response()->json(['success' => true]);
            }
        }

        $batchSuppliers = $request->input('batch_suppliers');
        if ($request->has('batch_suppliers') && is_array($batchSuppliers)) {
            $firstSupplier = null;
            foreach ($batchSuppliers as $item) {
                if (isset($item['clase_id'])) {
                    $val = isset($item['proveedor']) && trim($item['proveedor']) !== '' ? trim($item['proveedor']) : null;
                    Clase::where('id', '=', $item['clase_id'], 'and')->update(['proveedor' => $val]);
                    if ($firstSupplier === null && $val !== null) {
                        $firstSupplier = $val;
                    }
                }
            }
            if (! empty($otId)) {
                $wo = Orden_trabajo::find($otId);
                if ($wo && $firstSupplier !== null) {
                    $wo->proveedor_material = $firstSupplier;
                    $wo->save();
                }
            }

            return response()->json(['success' => true]);
        }

        if (! empty($claseId)) {
            $clase = Clase::find($claseId);
            if ($clase) {
                if (in_array($field, ['fecha_entrega_fundicion', 'entrega_tecamac', 'fecha_real'])) {
                    $clase->{$field} = $value;
                    $clase->save();

                    return response()->json(['success' => true]);
                }
                if (in_array($field, ['proveedor', 'proveedor_material'])) {
                    $clase->proveedor = $value;
                    $clase->save();

                    return response()->json(['success' => true]);
                }
            }
        }

        $wo = Orden_trabajo::find($otId);
        if ($wo) {
            if ($field === 'proveedor' || $field === 'proveedor_material') {
                $wo->proveedor_material = $value;
                $wo->save();

                return response()->json(['success' => true]);
            }
            if ($field === 'semana_entrega_cliente' && ! empty($value)) {
                $parsed = Orden_trabajo::parsePriorityWeek($value, $wo->fecha_entrega_cliente, (int) now()->year);
                $value = $parsed ? $parsed['code'] : $value;
            }
            $wo->{$field} = $value;
            $wo->save();

            if ($field === 'semana_entrega_cliente') {
                $this->normalizeActivePriorities([], [(string) $wo->id]);
            }

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'OT no encontrada.'], 404);
    }

    /**
     * @param  mixed  $workOrder
     */
    public function show($workOrder)
    {
        $showUser = auth()->user();
        $showPerfil = $showUser ? (string) $showUser->perfil : '';
        if ($showUser && (in_array($showPerfil, ['4', '8', '9'], true) || ($showPerfil === '6' && ! request()->filled('from_master')))) {
            abort(403, 'Acceso denegado: tu perfil no tiene permisos para acceder a esta sección.');
        }
        $workOrder = Orden_trabajo::query()->find($workOrder, ['*']);
        $molding = Moldura::query()->find($workOrder->id_moldura, ['*']);

        //Se obtienen las clases de la Orden de trabajo
        $classes = $this->classController->getClasses($workOrder);
        $classes = $classes->count() == 0 ? null : $classes;

        $isOnlyProgramacion = $showUser && in_array((string) $showUser->perfil, ['3', '5'], true);
        $isFromMaster = request()->filled('from_master');
        $userIsAlmacen = $showUser && ((string) $showUser->perfil === '7' || ((string) $showUser->perfil === '2' && ! $isFromMaster));
        if (! $isOnlyProgramacion && ($userIsAlmacen || (! $isFromMaster && request()->filled('almacen_only')))) {
            // Cargar remisiones y parcialidades agrupadas por id_clase
            $claseIds = $classes ? $classes->pluck('id')->toArray() : [];
            $remisiones = RemisionOt::with('usuario')->whereIn('id_clase', $claseIds, 'and', false)->where('visible', '=', 1, 'and')->orderByDesc('created_at')->get()->groupBy('id_clase');
            $parcialidades = ParcialidadOt::with(['usuario', 'remision'])->whereIn('id_clase', $claseIds, 'and', false)->orderByDesc('fecha_recepcion')->get()->groupBy('id_clase');
            $tratamientos = TratamientoTermico::whereIn('id_clase', $claseIds, 'and', false)->orderByDesc('created_at')->get()->groupBy('id_clase');
            $certificadosFundicion = CertificadoFundicionOt::with('usuario')->whereIn('id_clase', $claseIds, 'and', false)->orderByDesc('created_at')->get()->groupBy('id_clase');

            return view('wo_views.show_wo_almacen', compact('workOrder', 'molding', 'classes', 'remisiones', 'parcialidades', 'tratamientos', 'certificadosFundicion'));
        }

        //Se obtienen los procesos guardados
        $processes = $this->classController->getClassProcesses($classes);

        // Vista Master (Gestión de Clases): solo clase, cantidad, material, proveedor.
        if (request()->filled('from_master')) {
            return view('wo_views.show_wo_master', compact('workOrder', 'molding', 'classes'));
        }

        // Vista de Programación de O.T. (Admin / Perfil 1): procesos, fechas, máquinas.
        $allWorkOrders = Orden_trabajo::with(['moldura', 'clases.procesos'])->orderByRaw('CAST(id AS UNSIGNED) ASC')->get();

        return view('wo_views.show_wo_programacion', compact('workOrder', 'molding', 'classes', 'processes', 'allWorkOrders'));
    }

    public function destroy(string $idWOrder)
    {
        $hasPieces = Pieza::query()->where('id_ot', '=', $idWOrder, 'and')->exists(); //Busco si hay piezas de la OT
        $hasGoals = Metas::query()->where('id_ot', '=', $idWOrder, 'and')->exists();
        if (! $hasPieces && ! $hasGoals) { //Si la OT no tiene piezas ni metas asociadas entonces
            $classes = Clase::query()->where('id_ot', '=', $idWOrder)->get(); //Busco todas las clases que pertenecen a la OT
            foreach ($classes as $class) { //Recorro las clases de la OT
                $this->classController->destroy($class->id, $idWOrder); //Elimino las clases
            }
            /** @var Orden_trabajo|null $workOrder */
            $workOrder = Orden_trabajo::query()->find($idWOrder, ['*']);
            if ($workOrder) {
                // Desactivar en FundicionHistory (bandeja de Almacén/Calidad) para mantener históricos
                $isOriginal = ! preg_match('/_R\d+$/i', $idWOrder);
                if ($isOriginal) {
                    $histories = FundicionHistory::query()
                        ->where('ot', 'LIKE', "OT {$idWOrder}%", 'and')
                        ->where('ot', 'NOT LIKE', '%_del%', 'and')
                        ->where('status', '!=', 'inactiva')
                        ->get();
                    foreach ($histories as $history) {
                        $pattern = '/^OT\s*'.preg_quote($idWOrder, '/').'(?:\b|_R\d+|$)/i';
                        if (preg_match($pattern, $history->ot)) {
                            // Sincronizar y copiar dibujos a la carpeta protegida de Almacén antes de inactivar
                            DibujosFundicionPdfController::copyToAlmacen($history->ot);
                            // Archivar físicamente e inactivar registros en BD
                            DibujosFundicionPdfController::deactivateOtAndArchive($history->ot);
                        }
                    }
                } else {
                    $baseId = FundicionPaths::cleanOtRevision($idWOrder);
                    $histories = FundicionHistory::query()
                        ->where('ot', 'LIKE', "OT {$baseId}%", 'and')
                        ->where('ot', 'NOT LIKE', '%_del%', 'and')
                        ->where('status', '!=', 'inactiva')
                        ->get();
                    foreach ($histories as $history) {
                        preg_match('/_R\d+$/i', $idWOrder, $suffixMatch);
                        $suffix = $suffixMatch[0] ?? '';
                        if (! empty($suffix) && str_contains($history->ot, $suffix)) {
                            // Sincronizar y copiar dibujos a la carpeta protegida de Almacén antes de inactivar
                            DibujosFundicionPdfController::copyToAlmacen($history->ot);
                            // Archivar físicamente e inactivar registros en BD
                            DibujosFundicionPdfController::deactivateOtAndArchive($history->ot);
                        }
                    }
                }

                $workOrder->delete(); //Eliminar OT
            }

            return redirect()->route('manageWO')->with('success', '¡Orden de trabajo eliminada con éxito!'); //Redirecciono a la vista de registro de la OT
        }

        return redirect()->route('showWO', ['workOrder' => $idWOrder])->with('error', '¡La orden de trabajo no se puede eliminar porque tiene piezas o metas asociadas!');
    }

    public function generatePDF(string $idWOrder)
    {
        $workOrder = Orden_trabajo::query()->find($idWOrder, ['*']);
        if (! $workOrder) {
            return redirect()->back()->with('error', 'Orden de trabajo no encontrada');
        }
        $molding = Moldura::query()->find($workOrder->id_moldura, ['*']);

        $classes = $this->classController->getClasses($workOrder);
        $classes = ($classes && $classes->count() > 0) ? $classes : null;
        $processes = null;
        if ($classes) {
            $processesFounded = $this->classController->getClassProcesses($classes);
            if ($processesFounded != null) {
                $processes = [];
                // Obtener el nombre del campo del proceso y su número de máquinas
                foreach ($processesFounded as $idClass => $process) {
                    $processesList = [];
                    foreach ($process as $processName => $numMachines) {
                        $label = $this->nombreProceso($processName);
                        if ($numMachines && intval($numMachines) > 1) {
                            $processesList[] = "{$label} ({$numMachines} máq.)";
                        } else {
                            $processesList[] = $label;
                        }
                    }
                    $processes[$idClass] = implode(', ', $processesList);
                }
            }
        }

        // Seleccionar plantilla de PDF según la vista de origen:
        //  ?type=admin   → show_wo_programacion (ficha técnica con procesos y fechas)
        //  ?type=master  → show_wo_master (resumen tabular de clases)
        //  (sin tipo)    → pdf_wo por defecto
        $type = request()->query('type', 'master');
        $viewName = match ($type) {
            'admin' => 'wo_views.pdf_admin_wo',
            default => 'wo_views.pdf_wo',
        };

        $documentManifest = null;
        if (in_array((string) auth()->user()?->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true)) {
            $documentManifest = app(PriorityDocumentsController::class)->documentManifest($workOrder);
        }

        $pdf = FacadePdf::loadView($viewName, compact('workOrder', 'molding', 'classes', 'processes', 'documentManifest'));
        $pdf->setPaper('letter', 'landscape');

        return $pdf->download('Orden_de_trabajo_'.$workOrder->id.'.pdf');
    }

    /**
     * @param  mixed  $moldingId
     */
    public function getMolding($moldingId)
    {
        $molding = Moldura::query()->find($moldingId, ['*']);

        return $molding ? $molding->nombre : null;
    }

    /**
     * @param  array  $array
     * @param  mixed  $class
     */
    public function insertClassesData(&$array, $class, ?array $entregadasMap = null, ?array $tratadasMap = null, ?array $cotasLogsMap = null)
    {
        $array[$class->nombre] = [];
        $array[$class->nombre]['id'] = $class->id;
        $array[$class->nombre]['pieces'] = $class->piezas;
        $array[$class->nombre]['order'] = $class->pedido;
        $array[$class->nombre]['startDate'] = $this->getStringDate($class->fecha_inicio, $class->hora_inicio);
        $array[$class->nombre]['endDate'] = $class->fecha_termino ? $this->getStringDate($class->fecha_termino, $class->hora_termino) : '-';
        $array[$class->nombre]['entregadas'] = $entregadasMap !== null ? ($entregadasMap[$class->id] ?? 0) : ParcialidadOt::query()->where('id_clase', '=', $class->id, 'and')->sum('cantidad');
        $array[$class->nombre]['tratadas'] = $tratadasMap !== null ? ($tratadasMap[$class->id] ?? 0) : TratamientoTermico::query()->where('id_clase', '=', $class->id, 'and')->sum('cantidad');
        $array[$class->nombre]['processes'] = $this->insertProcessesData($class, $cotasLogsMap);

        // Flag para indicar si la clase lleva el proceso Soldadura PTA activo.
        // Se usa en el frontend para decidir si montar la PTACardComponent.
        $hasPTA = false;
        if ($class->procesos) {
            if ($class->procesos->soldaduraPTA != 0) {
                $hasPTA = true;
            } else {
                $baseType = $class->getBaseType();
                $ptaCapableTypes = ['Bombillo', 'Molde', 'Corona', 'Obturador', 'Fondo'];
                if (in_array($baseType, $ptaCapableTypes, true)) {
                    $allProcs = [
                        'cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion',
                        'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA',
                        'rectificado', 'asentado', 'calificado', 'acabadoBombillo',
                        'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado',
                        'offSet', 'palomas', 'rebajes', 'grabado', 'operacionEquipo',
                        'embudoCM', 'primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo',
                    ];
                    $anyActive = false;
                    foreach ($allProcs as $pCol) {
                        if (($class->procesos->$pCol ?? 0) != 0) {
                            $anyActive = true;
                            break;
                        }
                    }
                    if (! $anyActive) {
                        $hasPTA = true;
                    }
                }
            }
        }
        $array[$class->nombre]['hasPTA'] = $hasPTA;
    }

    /**
     * @param  mixed  $class
     */
    public function insertProcessesData($class, ?array $cotasLogsMap = null)
    {
        $processes = [];
        $processesFounded = $class->procesos;

        //Establecer el orden de los procesos
        $processesInOrder = [];
        $baseType = $class->getBaseType();
        switch ($baseType) {
            case 'Bombillo':
                $processesInOrder = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                break;
            case 'Molde':
                $processesInOrder = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                break;
            case 'Corona':
                $processesInOrder = ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
                break;
            case 'Obturador':
            case 'Fondo':
                $processesInOrder = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                break;
            case 'Candado Obturador':
                $processesInOrder = ['operacionEquipo'];
                break;
            case 'Plato':
                $processesInOrder = ['barreno_maniobra', 'operacionEquipo'];
                break;
            case 'Embudo':
                $processesInOrder = ['operacionEquipo', 'embudoCM'];
                break;
            case 'Cabeza de Soplo':
                $processesInOrder = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                break;
            default:
                $processesInOrder = $class->getCatalogNativeProcessColumns();
                break;
        }
        //Ordenar array
        $soldaduraBand = false;
        if ($processesFounded) {
            // Fallback: if all relevant processes are 0 (legacy data saved with wrong JS keys),
            // treat the standard processes for the class (or any with registered pieces) as active.
            $anyActive = false;
            foreach ($processesInOrder as $p) {
                if ($processesFounded[$p] != 0) {
                    $anyActive = true;
                    break;
                }
            }

            $defaultFallbackProcesses = match ($baseType) {
                'Bombillo' => ['cepillado', 'desbaste_exterior', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad'],
                'Molde' => ['cepillado', 'desbaste_exterior', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades'],
                default => $processesInOrder,
            };

            foreach ($processesInOrder as $process) {
                $field = $process == 'operacionEquipo' ? ['1 operacion', '2 operacion'] : [$process];
                foreach ($field as $processField) {
                    //Asignar el nombre del proceso
                    if (count($field) > 1) {
                        $processName = 'Operacion Equipo_'.$processField;
                    } else {
                        if (str_contains($processField, 'soldadura')) {
                            $processName = 'Soldadura y Soldadura PTA';
                        } else {
                            $processName = $this->nombreProceso($processField);
                        }
                    }

                    $piecesBadData = [];
                    $pieces = $this->getPieces($class, $processName, $piecesBadData);

                    // Decidir si está activo:
                    // 1. Si hay al menos un proceso configurado (!= 0 en la BD), usamos la configuración de la BD.
                    // 2. Si no hay configuración (todo en 0), mostramos el flujo estándar de la clase o cualquier proceso con piezas registradas.
                    $dbActive = $processesFounded->$process != 0;
                    $isDefaultFallback = in_array($process, $defaultFallbackProcesses, true);
                    $isActive = $anyActive ? $dbActive : ($isDefaultFallback || $pieces['total'] > 0);

                    if ($isActive) {
                        if (str_contains($process, 'soldadura') && $soldaduraBand) { // Verificar si soldadura o soldadura PTA ya fueron insertadas
                            continue;
                        }
                        $soldaduraBand = str_contains($process, 'soldadura') ? true : false;

                        $processes[$processName] = [];
                        $processes[$processName]['pieces'] = $pieces;
                        $processes[$processName]['piecesBadData'] = $piecesBadData; //Informacion de las piezas malas
                        $processes[$processName]['endDate'] = $this->getDateEndFromProcess($field, $class); //Fecha de termino del proceso

                        // Check if cotas are uploaded for this process
                        $searchProcess = explode('_', $processName)[0];
                        if (in_array($processName, ['Soldadura y Soldadura PTA', 'Asentado', 'Rectificado'])) {
                            $searchProcess = 'none';
                        }
                        $hasCotas = false;
                        $requiresCotas = ($searchProcess !== 'none');
                        if ($requiresCotas) {
                            if ($cotasLogsMap !== null) {
                                $hasCotas = isset($cotasLogsMap[$class->id_ot.'_'.$class->nombre.'_'.$searchProcess]);
                            } else {
                                $hasCotas = SystemLog::query()->where('id_ot', '=', $class->id_ot, 'and')
                                    ->where('clase', '=', $class->nombre, 'and')
                                    ->where('action', '=', 'Cargo/Modificación Cotas Nominales', 'and')
                                    ->where('proceso', '=', $searchProcess, 'and')
                                    ->exists();
                            }
                        }
                        $processes[$processName]['requiresCotas'] = $requiresCotas;
                        $processes[$processName]['hasCotas'] = $hasCotas;
                    }
                }
            }
        }

        return $processes;

    }

    /**
     * @param  mixed  $process
     * @param  mixed  $class
     */
    public function getDateEndFromProcess($process, $class)
    {
        if ($class instanceof Clase) {
            $processesArray = (array) $process;
            $dateEnd = $class->fechasProcesos
                ->first(function ($fp) use ($processesArray) {
                    return in_array($fp->proceso, $processesArray);
                });
        } else {
            $dateEnd = Fecha_proceso::query()->where('clase', '=', $class, 'and')->where('proceso', '=', $process, 'and')->first();
        }
        if ($dateEnd) {
            $formattedDate = new DateTime($dateEnd->fecha_fin);
            $formattedDate = $formattedDate->format('d-m-Y');

            $formattedTime = new DateTime($dateEnd->fecha_fin);
            $formattedTime = $formattedTime->format('H:i:s');

            return $this->getStringDate($formattedDate, $formattedTime);
        }
    }

    /**
     * Construye el array de checklist del flujo de fundición para una OT activa.
     */
    private function buildFundicionChecklistForOt(string $otId, ?string $className = null): ?array
    {
        if (! array_key_exists($otId, self::$fundicionHistoriesCache)) {
            self::$fundicionHistoriesCache[$otId] = FundicionHistory::query()
                ->where(function ($q) use ($otId) {
                    $q->where('ot', 'LIKE', "OT {$otId} - %")
                        ->orWhere('ot', 'LIKE', "OT {$otId}_R% - %")
                        ->orWhere('ot', '=', "OT {$otId}")
                        ->orWhere('ot', 'LIKE', "OT {$otId}_R%");
                })
                ->where('status', '!=', 'inactiva')
                ->orderBy('id', 'asc')
                ->get();
        }

        $histories = self::$fundicionHistoriesCache[$otId];

        if ($histories->isEmpty()) {
            return null;
        }

        $otKey = $histories->last()->ot;
        $history = $histories->last();

        if ($className) {
            foreach (array_reverse($histories) as $h) {
                $otKey = $h->ot;
                $history = $h;

                // Si la clase tiene un SCAR en esta iteración, significa que fue rechazada
                // y su flujo continúa en el siguiente Reproceso (_R).
                $hasScar = ScarModelo::query()
                    ->where('ot', $otKey)
                    ->where('tipo_modelo', $className)
                    ->exists();

                if (! $hasScar) {
                    // Si no tiene SCAR, su flujo de revisión se detuvo en este nivel (aprobada o pendiente).
                    break;
                }
            }
        }

        $libQ = LiberacionModeloFundicion::query()->where('ot', $otKey);
        if ($className) {
            $libQ->where('tipo_modelo', $className);
        }
        $liberacion = $libQ->orderByDesc('created_at')->first();

        $scarQ = ScarModelo::query()->where('ot', $otKey);
        if ($className) {
            $scarQ->where('tipo_modelo', $className);
        }
        $scar = $scarQ->orderByDesc('created_at')->first();

        $esReprocesoRegistro = (bool) preg_match('/_R\d+$/i', $otKey);
        if (! isset(self::$fundicionPreOrdenListCache[$otKey])) {
            $preOrdenReprocesoQ = PreOrdenFundicion::query()->orderByDesc('created_at');
            if ($esReprocesoRegistro) {
                $preOrdenReprocesoQ->where('ot', '=', $otKey);
            } else {
                $preOrdenReprocesoQ->where('ot', 'LIKE', "{$otKey}_R%");
            }
            self::$fundicionPreOrdenListCache[$otKey] = $preOrdenReprocesoQ->get();
        }
        $preOrdenList = self::$fundicionPreOrdenListCache[$otKey];
        $preOrdenReproceso = null;
        foreach ($preOrdenList as $po) {
            if (! $className) {
                $preOrdenReproceso = $po;
                break;
            }
            $filas = is_string($po->filas) ? json_decode($po->filas, true) : $po->filas;
            if (is_array($filas)) {
                foreach ($filas as $f) {
                    if (strcasecmp($f['clase'] ?? ($f['clase_nombre'] ?? ''), $className) === 0) {
                        $preOrdenReproceso = $po;
                        break 2;
                    }
                }
            }
        }

        $esReproceso = $liberacion && ($liberacion->decision === 'rechazar' || $liberacion->decision === 'rechazado' || $liberacion->decision === 'mixto');

        $isBadgeVisible = $esReprocesoRegistro || $esReproceso;
        $badgeText = 'Reproceso';
        if ($isBadgeVisible) {
            $iteration = 1;
            if ($esReprocesoRegistro && preg_match('/_R(\d+)$/i', $otKey, $matches)) {
                $iteration = (int) $matches[1];
                if ($esReproceso) {
                    $iteration++;
                }
            } elseif ($esReproceso) {
                $iteration = 1;
            }
            $ordinales = [1 => '1er', 2 => '2do', 3 => '3er', 4 => '4to', 5 => '5to', 6 => '6to', 7 => '7mo', 8 => '8vo', 9 => '9no', 10 => '10mo'];
            $prefix = $ordinales[$iteration] ?? "{$iteration}vo";
            $badgeText = "{$prefix} Reproceso";
        }

        $pasos = [];

        // --- Banderas individuales ---
        $tieneArchivos = ! empty($history->almacen_archivos) || $history->alert_sent_at !== null;
        $alertaAlmacen = $history->alert_sent_at !== null;
        $vistosAlmacen = $history->dibujos_vistos_almacen;

        $almacenProceso = $history->tiene_modelo || $history->pre_orden_sent;
        $preordenAutorizada = $history->pre_orden_email_sent;

        $alertaCalidad = $history->pre_orden_email_sent;
        $revisadosCalidad = $history->documentos_revisados_calidad;
        $tieneLiberacion = $liberacion !== null;
        $tieneScar = $esReproceso ? ($scar !== null) : true;
        $formatoCompletado = $tieneLiberacion && $tieneScar;

        $alertaAlmacen2 = ($history->calidad_revision_status !== null);
        $vistosAlmacen2 = $history->documentos_vistos_almacen_2;
        $firmadosCargados = $history->documentos_firmados_cargados;
        $castingPreordenExists = false;
        if (! isset(self::$fundicionCastingListCache[$otKey])) {
            self::$fundicionCastingListCache[$otKey] = PreOrdenFundicion::query()
                ->where('ot', '=', $otKey)
                ->where(function ($q) {
                    $q->where('pdf_filename', 'LIKE', '%casting%')
                        ->orWhere('pdf_filename', 'LIKE', '%Casting%')
                        ->orWhere('pdf_filename', 'LIKE', '%F_ALM_PFC_%')
                        ->orWhere('pdf_filename', 'LIKE', '%PFC%');
                })
                ->get();
        }
        $castingList = self::$fundicionCastingListCache[$otKey];

        foreach ($castingList as $po) {
            if (! $className) {
                $castingPreordenExists = true;
                break;
            }
            $filas = is_string($po->filas) ? json_decode($po->filas, true) : $po->filas;
            if (is_array($filas)) {
                foreach ($filas as $f) {
                    if (strcasecmp($f['clase'] ?? ($f['clase_nombre'] ?? ''), $className) === 0) {
                        $castingPreordenExists = true;
                        break 2;
                    }
                }
            }
        }
        $pasoFinalGenerado = $esReproceso ? ($preOrdenReproceso !== null) : $castingPreordenExists;

        // Determinar si la liberación de este ciclo fue aprobada o rechazada
        // (calculado ANTES de la cascada, con el valor real de $liberacion en BD)
        $decisionActual = $liberacion ? ($liberacion->decision ?? $liberacion->estado ?? null) : null;
        $cicloAprobado = in_array($decisionActual, ['aprobar', 'aprobado']);
        $cicloRechazado = in_array($decisionActual, ['rechazar', 'rechazado', 'mixto']);

        // --- AUTO-COMPLETADO ESCALONADO (de atrás hacia adelante) ---
        // Cada nivel sólo se auto-completa cuando hay evidencia REAL de actividad en niveles posteriores.
        // NOTA: almacenProceso (tiene_modelo=true) NO dispara solo la cascada de Fases 0/1
        //       porque puede setearse antes de que Admin haya enviado los dibujos.

        // Si hay paso final generado, Almacén debió cargar formatos firmados
        if ($pasoFinalGenerado) {
            $firmadosCargados = true;
        }

        // Si hay carga de formatos firmados, Almacén 2 debió recibir alerta y revisar
        if ($firmadosCargados || $pasoFinalGenerado) {
            $alertaAlmacen2 = true;
            $vistosAlmacen2 = true;
        }

        // Si hay actividad en Almacén 2 o posterior, Calidad debió completar formatos
        if ($alertaAlmacen2 || $firmadosCargados || $pasoFinalGenerado) {
            $tieneLiberacion = true;
            $tieneScar = true;
            $formatoCompletado = true;
        }

        // Si Calidad tiene liberación o hay actividad posterior, debió recibir la alerta
        if ($tieneLiberacion || $formatoCompletado || $alertaAlmacen2 || $firmadosCargados || $pasoFinalGenerado) {
            $alertaCalidad = true;
            $revisadosCalidad = true;
        }

        // Si Calidad ya fue alertada o hay actividad posterior, Fase 2 debió completarse
        if ($alertaCalidad || $revisadosCalidad || $tieneLiberacion || $alertaAlmacen2 || $firmadosCargados || $pasoFinalGenerado) {
            $almacenProceso = true;
            if (! $history->tiene_modelo) {
                $preordenAutorizada = true;
            }
        }

        // Fases 0 y 1 se auto-completan cuando hay evidencia de actividad real en Fase 2 o posteriores
        // (almacenProceso solo ya no es suficiente: esperamos alerta a Calidad, liberación, o más allá)
        if (
            $alertaCalidad || $tieneLiberacion || $alertaAlmacen2 || $firmadosCargados || $pasoFinalGenerado
            || $almacenProceso || $preordenAutorizada
        ) {
            $tieneArchivos = true;
            $alertaAlmacen = true;
            $vistosAlmacen = true;
        }

        // --- FASE 0: Administración (Programación) ---
        $estado0 = 'Incompleto';
        $label0 = 'Administración: Dibujos y Ayudas Visuales de Fundición Completadas';
        if (! $tieneArchivos) {
            $estado0 = 'En Espera';
            $label0 = 'Administración: Programación (Esperando Dibujos)';
        } elseif (! $alertaAlmacen) {
            $estado0 = 'En Espera';
            $label0 = 'Administración: Programación (Falta Alerta a Almacén)';
        } else {
            $estado0 = 'Completado';
        }

        $pasos['fase0'] = [
            'label' => $label0,
            'estado' => $estado0,
            'tooltip' => $label0,
            'subPasos' => [
                ['label' => 'Subida de Dibujos y Ayudas Visuales', 'estado' => $tieneArchivos ? 'Completado' : 'En Espera'],
                ['label' => 'Envío de Alerta a Almacén', 'estado' => $alertaAlmacen ? 'Completado' : 'En Espera'],
            ],
        ];

        // --- FASE 1: Almacén (Revisión de Dibujos) ---
        $estado1 = 'Incompleto';
        $label1 = 'Almacén: Revisión de Dibujos';
        if ($estado0 !== 'Completado') {
            $estado1 = 'Incompleto';
        } elseif (! $vistosAlmacen) {
            $estado1 = 'Revisando';
            $label1 = 'Almacén: Alerta Enviada (Esperando Revisión)';
        } else {
            $estado1 = 'Completado';
            $label1 = 'Almacén: Dibujos y Ayudas Visuales de Fundición Revisados';
        }

        $pasos['fase1'] = [
            'label' => $label1,
            'estado' => $estado1,
            'tooltip' => $label1,
            'subPasos' => [
                ['label' => 'Revisión de Dibujos por Almacén', 'estado' => $vistosAlmacen ? 'Completado' : 'Revisando'],
            ],
        ];

        // --- FASE 2: Almacén (Modelo) — DOS CAMINOS POSIBLES ---
        $estado2 = 'Incompleto';
        $label2 = 'Almacén: Gestión de Modelo';

        if ($estado1 !== 'Completado') {
            $estado2 = 'Incompleto';
        } elseif (! $almacenProceso) {
            $estado2 = 'En Espera';
            $label2 = 'Almacén: Esperando Evaluación de Modelo';
        } elseif ($history->tiene_modelo) {
            // CAMINO A: tiene modelo físico → sólo escaneo
            if (! $alertaCalidad) {
                $estado2 = 'Revisando';
                $label2 = 'Almacén: Escaneado de Modelo Existente (Falta Enviar a Calidad)';
            } else {
                $estado2 = 'Completado';
                $label2 = 'Almacén: Escaneado de Modelo Existente';
            }
        } else {
            // CAMINO B: no tiene modelo → preorden + escaneo firmado
            if (! $preordenAutorizada) {
                $estado2 = 'Revisando';
                $label2 = 'Almacén: Preorden Generada (Falta Subir Escaneo Firmado)';
            } else {
                $estado2 = 'Completado';
                $label2 = 'Almacén: Preorden de Modelo Autorizada';
            }
        }

        // Subpasos de Fase 2 según el camino
        if ($history->tiene_modelo) {
            // Camino A
            $subPasosFase2 = [
                ['label' => 'Evaluación de Modelo Físico', 'estado' => $almacenProceso ? 'Completado' : 'En Espera'],
                ['label' => 'Decisión: ¿Se tiene el modelo?', 'estado' => $almacenProceso ? 'Completado' : 'Incompleto', 'detalle' => $almacenProceso ? 'Se cuenta con el modelo físico' : ''],
                ['label' => 'Subida de Escaneo del Modelo Existente', 'estado' => $alertaCalidad ? 'Completado' : ($almacenProceso ? 'En Espera' : 'Incompleto')],
            ];
        } else {
            // Camino B
            $subPasosFase2 = [
                ['label' => 'Evaluación de Modelo Físico', 'estado' => $almacenProceso ? 'Completado' : 'En Espera'],
                ['label' => 'Decisión: ¿Se tiene el modelo?', 'estado' => $almacenProceso ? 'Completado' : 'Incompleto', 'detalle' => $almacenProceso ? 'No se tiene el modelo físico' : ''],
                ['label' => 'Generación de Preorden de Modelo', 'estado' => $almacenProceso ? ($preordenAutorizada ? 'Completado' : 'Revisando') : 'Incompleto'],
                ['label' => 'Subida de Preorden Firmada (Escaneo)', 'estado' => $preordenAutorizada ? 'Completado' : ($almacenProceso ? 'En Espera' : 'Incompleto')],
            ];
        }

        $pasos['fase2'] = [
            'label' => $label2,
            'estado' => $estado2,
            'tooltip' => $label2,
            'subPasos' => $subPasosFase2,
        ];

        // --- FASE 3: Calidad (Liberación de modelo) ---
        $labelFormatoFinal = $cicloRechazado ? 'Calidad: Formato de Rechazo (FDRM) y SCAR' : 'Calidad: Formato de Liberación (FDLM)';

        $estado3 = 'Incompleto';
        $label3 = 'Calidad: Liberación de Modelo';

        if ($estado2 !== 'Completado') {
            $estado3 = 'Incompleto';
        } elseif (! $alertaCalidad) {
            $estado3 = 'En Espera';
            $label3 = 'Calidad: Esperando Alerta de Almacén';
        } elseif (! $revisadosCalidad) {
            $estado3 = 'Revisando';
            $label3 = 'Calidad: Alerta Recibida (Esperando Evaluación)';
        } elseif (! $formatoCompletado) {
            $estado3 = 'Revisando';
            $label3 = 'Calidad: Documentos Revisados (Falta Generar Formato)';
        } else {
            $estado3 = 'Completado';
            $label3 = $labelFormatoFinal;
        }

        if ($alertaAlmacen2 || $firmadosCargados || $pasoFinalGenerado) {
            $estado3 = 'Completado';
            if (strpos($label3, 'Falta') !== false || $label3 === 'Calidad: Liberación de Modelo' || $label3 === 'Calidad: Esperando Alerta de Almacén' || $label3 === 'Calidad: Alerta Recibida (Esperando Evaluación)') {
                $label3 = $labelFormatoFinal;
            }
        }

        $detalleDecision = $tieneLiberacion ? ($cicloRechazado ? 'Modelo Rechazado' : 'Modelo Aprobado') : '';
        $labelGeneraFormato = $cicloRechazado ? 'Generación de FDRM (Rechazo) + SCAR' : 'Generación de FDLM (Liberación de Modelo)';

        $pasos['fase3'] = [
            'label' => $label3,
            'estado' => $estado3,
            'tooltip' => $label3,
            'subPasos' => [
                ['label' => 'Recepción de Alerta por Calidad', 'estado' => $alertaCalidad ? 'Completado' : 'En Espera'],
                ['label' => 'Evaluación del Modelo', 'estado' => $tieneLiberacion ? 'Completado' : ($alertaCalidad ? 'Revisando' : 'Incompleto'), 'detalle' => $detalleDecision],
                ['label' => $labelGeneraFormato, 'estado' => $formatoCompletado ? 'Completado' : ($tieneLiberacion ? 'Revisando' : 'Incompleto')],
            ],
        ];

        // --- FASE 4: Almacén (Casting si aprobado / Reproceso si rechazado) ---
        $esCaminoReproceso = $cicloRechazado; // El camino lo define la decisión de Calidad, no el ciclo estructural
        $labelPasoFinal = $esCaminoReproceso ? 'Almacén: Ciclo de Reproceso Iniciado' : 'Almacén: Enviado a Proveedor (Casting)';
        $labelStepFinal = $esCaminoReproceso ? 'Inicio de Reproceso de Modelo' : 'Generación de Preorden de Casting';
        $castingEnviado = $history->calidad_revision_status === 'casting_aprobado';

        $estado4 = 'Incompleto';
        $label4 = 'Almacén: Proceso de Casting';

        if ($estado3 !== 'Completado') {
            $estado4 = 'Incompleto';
        } elseif (! $alertaAlmacen2) {
            $estado4 = 'En Espera';
            $label4 = 'Almacén: Esperando Alerta de Calidad';
        } elseif (! $vistosAlmacen2) {
            $estado4 = 'Revisando';
            $label4 = 'Almacén: Alerta Recibida (Esperando Revisión)';
        } elseif (! $firmadosCargados) {
            $estado4 = 'En Espera';
            $label4 = 'Almacén: Falta Subir Formatos Firmados de Calidad';
        } elseif (! $pasoFinalGenerado) {
            $estado4 = 'En Espera';
            $label4 = $esCaminoReproceso ? 'Almacén: Iniciando Ciclo de Reproceso...' : 'Almacén: Falta Generar Preorden de Casting';
        } elseif (! $esCaminoReproceso && ! $castingEnviado) {
            $estado4 = 'Revisando';
            $label4 = 'Almacén: Falta Enviar Preorden a Proveedor';
        } else {
            $estado4 = 'Completado';
            $label4 = $labelPasoFinal;
        }

        $subPasos4 = [
            ['label' => 'Revisión de Respuesta de Calidad', 'estado' => $vistosAlmacen2 ? 'Completado' : ($alertaAlmacen2 ? 'Revisando' : 'En Espera')],
            ['label' => 'Carga de Formatos Firmados al Sistema', 'estado' => $firmadosCargados ? 'Completado' : ($vistosAlmacen2 ? 'En Espera' : 'Incompleto')],
            ['label' => $labelStepFinal, 'estado' => $pasoFinalGenerado ? 'Completado' : ($firmadosCargados ? 'En Espera' : 'Incompleto')],
        ];

        if (! $esCaminoReproceso) {
            $subPasos4[] = ['label' => 'Envío de Preorden a Proveedor', 'estado' => $castingEnviado ? 'Completado' : ($pasoFinalGenerado ? 'En Espera' : 'Incompleto')];
        }

        $pasos['fase4'] = [
            'label' => $label4,
            'estado' => $estado4,
            'tooltip' => $label4,
            'subPasos' => $subPasos4,
        ];

        return [
            'esReproceso' => $esReproceso,
            'isBadgeVisible' => $isBadgeVisible,
            'badgeText' => $badgeText,
            'pasos' => $pasos,
        ];
    }

    public function showViewPiecesInProgress(Request $request)
    {
        $perPage = 6;
        $page = max(1, (int) $request->input('page', 1));
        $offset = ($page - 1) * $perPage;

        $baseQuery = Orden_trabajo::query()
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            });

        // Permite abrir el detalle de una OT desde Seguimiento sin cargar las demás órdenes.
        if (is_string($request->query('ot_id')) && trim($request->query('ot_id')) !== '') {
            $baseQuery->whereKey(trim($request->query('ot_id')));
        }

        $totalWOs = (clone $baseQuery)->count();

        // ── OPTIMIZACIÓN: eager loading paginado evita saturación de memoria RAM y CPU ──
        $wOInProgress = [];
        $workOrders = (clone $baseQuery)
            ->with([
                'clases' => function ($q) {
                    $q->where('finalizada', 0);
                },
                'clases.procesos',
                'clases.fechasProcesos',
                'clases.piezas',
                'moldura',
            ])
            // Ordenar por prioridad ascendente; las OTs sin prioridad (NULL)
            // se ubican al final gracias al NULLS LAST implícito en MySQL.
            ->orderByRaw('prioridad IS NULL ASC')
            ->orderBy('prioridad')
            ->orderBy('id')
            ->skip($offset)
            ->take($perPage)
            ->get();

        // Pre-cargar totales de entregadas y tratadas en 2 consultas globales (evita N+1 en bucle)
        $allClassIds = $workOrders->pluck('clases')->flatten()->pluck('id')->filter()->unique()->toArray();
        $entregadasMap = empty($allClassIds) ? [] : ParcialidadOt::query()
            ->selectRaw('id_clase, SUM(cantidad) as total')
            ->whereIn('id_clase', $allClassIds, 'and', false)
            ->groupBy('id_clase')
            ->pluck('total', 'id_clase')
            ->toArray();

        $tratadasMap = empty($allClassIds) ? [] : TratamientoTermico::query()
            ->selectRaw('id_clase, SUM(cantidad) as total')
            ->whereIn('id_clase', $allClassIds, 'and', false)
            ->groupBy('id_clase')
            ->pluck('total', 'id_clase')
            ->toArray();

        $targetOtIds = $workOrders->pluck('id')->toArray();
        $cotasLogs = empty($targetOtIds) ? collect() : SystemLog::query()
            ->select(['id_ot', 'clase', 'proceso'])
            ->whereIn('id_ot', $targetOtIds, 'and', false)
            ->where('action', '=', 'Cargo/Modificación Cotas Nominales', 'and')
            ->get();

        $cotasLogsMap = [];
        foreach ($cotasLogs as $cl) {
            $cotasLogsMap[$cl->id_ot.'_'.$cl->clase.'_'.$cl->proceso] = true;
        }

        $clasesById = [];
        foreach ($workOrders as $workOrder) {
            $classes = $workOrder->clases; // Ya están filtradas en la query del database
            if ($classes->count() > 0) {
                foreach ($classes as $index => $class) {
                    $clasesById[$class->id] = $class;
                    $process = $class->procesos;
                    if ($process) {
                        if ($index === $classes->keys()->first()) {
                            $wOInProgress[$workOrder->id] = [];
                            $wOInProgress[$workOrder->id]['molding'] = $workOrder->moldura ? $workOrder->moldura->nombre : '?';
                            $wOInProgress[$workOrder->id]['classes'] = [];
                        }
                        $this->insertClassesData($wOInProgress[$workOrder->id]['classes'], $class, $entregadasMap, $tratadasMap, $cotasLogsMap);
                    }
                }
            }
        }

        // ── Datos de cards PTA (solo para las OTs de este lote) ────────
        // buildCardData devuelve null si la clase no tiene registros en PTA.
        $ptaCardsData = [];
        foreach (array_keys($wOInProgress) as $otId) {
            foreach ($wOInProgress[$otId]['classes'] as $className => $classData) {
                if (! isset($classData['id']) || empty($classData['hasPTA'])) {
                    continue;
                }
                $claseId = $classData['id'];
                $piezasPreload = isset($clasesById[$claseId]) && $clasesById[$claseId]->relationLoaded('piezas') ? $clasesById[$claseId]->getRelation('piezas') : null;
                $cardData = PtaResultsController::buildCardData((string) $otId, $claseId, $piezasPreload);
                if ($cardData !== null) {
                    if (! isset($ptaCardsData[$otId])) {
                        $ptaCardsData[$otId] = [];
                    }
                    $ptaCardsData[$otId][$claseId] = $cardData;
                }
            }
        }

        // ── Checklist de Fundición (solo para las OTs de este lote) ──
        // Se construye en bloque; OTs sin flujo de fundición retornan null y se omiten.
        $fundicionChecklist = [];
        foreach (array_keys($wOInProgress) as $otId) {
            $fundicionChecklist[$otId] = [];
            foreach ($wOInProgress[$otId]['classes'] as $className => $classData) {
                $checklistData = $this->buildFundicionChecklistForOt((string) $otId, $className);
                if ($checklistData !== null) {
                    $fundicionChecklist[$otId][$className] = $checklistData;
                }
            }
            if (empty($fundicionChecklist[$otId])) {
                unset($fundicionChecklist[$otId]);
            }
        }

        $orderedOtIds = array_keys($wOInProgress);
        $loadedSoFar = min($offset + $workOrders->count(), $totalWOs);
        $hasMore = $loadedSoFar < $totalWOs;
        $nextPage = $page + 1;
        $remaining = max(0, $totalWOs - $loadedSoFar);

        // Si es petición asíncrona para "Cargar más OTs":
        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'wOInProgress' => $wOInProgress,
                'orderedOtIds' => $orderedOtIds,
                'ptaCardsData' => $ptaCardsData,
                'fundicionChecklist' => $fundicionChecklist,
                'hasMore' => $hasMore,
                'nextPage' => $nextPage,
                'totalWOs' => $totalWOs,
                'loadedSoFar' => $loadedSoFar,
                'remaining' => $remaining,
            ]);
        }

        $pieces_Released = [];
        $info_Pieces = [];

        return view('pieces_views.piecesInProgress_view', compact(
            'wOInProgress',
            'orderedOtIds',
            'pieces_Released',
            'info_Pieces',
            'ptaCardsData',
            'fundicionChecklist',
            'hasMore',
            'nextPage',
            'totalWOs',
            'loadedSoFar',
            'remaining'
        ));
    }

    // ──────────────────────────────────────────────────────────────────────
    // ENDPOINTS PARA GESTIÓN DE PRIORIDADES DE OTs
    // ──────────────────────────────────────────────────────────────────────

    /**
     * Muestra el panel de gestión de prioridades de las OTs en progreso.
     * Solo accesible para perfiles 1 (Master) y 3 (Admin/Gerencia).
     * GET /piecesInProgress/priorityManager
     */
    public function showPriorityManager()
    {
        // Guard de perfil: solo Master (1), Admin (2), Supervisor (3), Gerencia (6) y Sistemas (10)
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (! in_array($userProfile, ['1', '2', '3', '6', '10', '0'])) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }

        // Traer todas las OTs activas (con al menos una clase no finalizada)
        $workOrders = Orden_trabajo::query()
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            })
            ->with([
                'clases' => function ($q) {
                    $q->where('finalizada', 0)->select('id', 'id_ot', 'nombre');
                },
                'moldura' => function ($q) {
                    $q->select('id', 'nombre');
                },
            ])
            ->get();

        // Agrupar por semana+año idéntico a prioritiesView
        $currentYear = (int) now()->year;
        $groupedWOs = [];
        foreach ($workOrders as $wo) {
            $parsedWeek = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $semana = $parsedWeek ? $parsedWeek['code'] : 'Sin Semana';
            $groupedWOs[$semana][] = $wo;
        }

        // Ordenar semanas cronológicamente (ascendente por año*100 + semana)
        uksort($groupedWOs, function ($a, $b) use ($currentYear) {
            if ($a === 'Sin Semana') {
                return 1;
            }
            if ($b === 'Sin Semana') {
                return -1;
            }

            $ka = Orden_trabajo::parsePriorityWeek((string) $a, null, $currentYear)['key'] ?? 0;
            $kb = Orden_trabajo::parsePriorityWeek((string) $b, null, $currentYear)['key'] ?? 0;

            return $ka <=> $kb;
        });

        // Aplanar ordenando OTs dentro de cada semana por prioridad
        $flatOrderedWorkOrders = collect();
        foreach ($groupedWOs as $semana => $wos) {
            $sortedWeekWOs = collect($wos)->sort(function ($a, $b) {
                $pA = ($a->prioridad === null || $a->prioridad == 0) ? 999999 : (int) $a->prioridad;
                $pB = ($b->prioridad === null || $b->prioridad == 0) ? 999999 : (int) $b->prioridad;
                if ($pA === $pB) {
                    return strcmp((string) $a->id, (string) $b->id);
                }

                return $pA <=> $pB;
            });
            foreach ($sortedWeekWOs as $wo) {
                $flatOrderedWorkOrders->push($wo);
            }
        }

        // Transformar a array plano para el frontend con prioridad idéntica a su posición en pantalla
        $otPriorities = $flatOrderedWorkOrders->values()->map(function ($ot, $index) {
            return [
                'ot_id' => $ot->id,
                'moldura' => $ot->moldura ? $ot->moldura->nombre : '—',
                'clases' => $ot->clases->pluck('nombre')->toArray(),
                'prioridad' => $index + 1,
            ];
        })->toArray();

        return view('pieces_views.priorityManager_view', compact('otPriorities'));
    }

    /**
     * Guarda el nuevo orden de prioridades de las OTs.
     * Solo accesible para perfiles 1 (Master) y 3 (Admin/Gerencia).
     * POST /piecesInProgress/priorities
     *
     * Payload esperado: { "priorities": [{"ot_id": "6748", "prioridad": 1}, ...] }
     */
    public function savePriorities(Request $request)
    {
        // Guard de perfil: Master, Ventas y Sistemas pueden reordenar y guardar prioridades
        $userProfile = (string) (auth()->user()->perfil ?? '');
        if (!in_array($userProfile, ['1', '6', '10', '0'])) {
            return response()->json(['success' => false, 'message' => 'No tienes permisos para modificar el orden de prioridades (Modo Solo Lectura).'], 403);
        }

        $priorities = $request->input('priorities');
        if (! is_array($priorities) || count($priorities) === 0) {
            return response()->json(['success' => false, 'message' => 'Payload inválido.'], 422);
        }

        try {
            DB::transaction(function () use ($priorities) {
                $submittedPositions = [];
                $weekChangedOtIds = [];
                foreach ($priorities as $idx => $item) {
                    if (! isset($item['ot_id'])) {
                        continue;
                    }
                    $otKey = (string) $item['ot_id'];
                    $submittedPositions[$otKey] = $idx;

                    if (isset($item['semana_entrega_cliente']) && $item['semana_entrega_cliente'] !== '') {
                        $existingOt = Orden_trabajo::query()
                            ->where('id', '=', $item['ot_id'], 'and')
                            ->first(['semana_entrega_cliente', 'fecha_entrega_cliente']);
                        $currentYear = (int) now()->year;
                        $prevParsed = Orden_trabajo::parsePriorityWeek(
                            $existingOt?->semana_entrega_cliente,
                            $existingOt?->fecha_entrega_cliente,
                            $currentYear
                        );
                        $newParsed = Orden_trabajo::parsePriorityWeek(
                            (string) $item['semana_entrega_cliente'],
                            $existingOt?->fecha_entrega_cliente,
                            $currentYear
                        );
                        $valueToSave = $newParsed ? $newParsed['code'] : (string) $item['semana_entrega_cliente'];

                        Orden_trabajo::query()->where('id', '=', $item['ot_id'], 'and')
                            ->update(['semana_entrega_cliente' => $valueToSave]);

                        if (($prevParsed['key'] ?? null) !== ($newParsed['key'] ?? null)) {
                            $weekChangedOtIds[] = $otKey;
                        }
                    }
                }

                // Re-normalizar prioridades globales: primero semana actual y futuras (asc), luego pasadas (desc) y Sin Semana al final.
                $this->normalizeActivePriorities($submittedPositions, $weekChangedOtIds);
            });

            return response()->json(['success' => true, 'message' => 'Prioridades guardadas correctamente.']);
        } catch (\Exception $e) {
            Log::error('Error al guardar prioridades OT', [
                'error' => $e->getMessage(),
                'payload' => $priorities,
            ]);

            return response()->json(['success' => false, 'message' => 'Error al guardar prioridades.'], 500);
        }
    }

    /**
     * Normaliza la columna `prioridad` (1..N) de todas las OTs activas respetando estrictamente
     * el orden cronológico ascendente de `semana_entrega_cliente` (y "Sin Semana" al final).
     *
     * @param  array<string, int>  $submittedPositions  Mapa ot_id => índice relativo enviado desde la tabla visible
     * @param  array<int, string>  $appendToWeekOtIds   OTs movidas directamente por cambio de semana (se colocan al final de su nueva semana)
     */
    private function normalizeActivePriorities(array $submittedPositions = [], array $appendToWeekOtIds = []): void
    {
        $activeWOs = Orden_trabajo::query()
            ->whereDoesntHave('clases', function ($q) {
                $q->where('finalizada', 2);
            })
            ->whereHas('clases', function ($q) {
                $q->where('finalizada', 0);
            })
            ->get(['id', 'semana_entrega_cliente', 'fecha_entrega_cliente', 'prioridad', 'created_at']);

        $currentYear = (int) now()->year;
        $currentWeek = Orden_trabajo::calendarWeekForDate();
        $currentWeekKey = ($currentYear * 100) + $currentWeek;

        $grouped = [];
        foreach ($activeWOs as $wo) {
            $parsed = Orden_trabajo::parsePriorityWeek($wo->semana_entrega_cliente, $wo->fecha_entrega_cliente, $currentYear);
            $weekKey = $parsed ? $parsed['code'] : 'Sin Semana';
            $grouped[$weekKey][] = $wo;
        }

        $weekSortKey = static function ($week) use ($currentWeekKey, $currentYear): int {
            if ($week === 'Sin Semana') {
                return 99999999;
            }
            $parsed = Orden_trabajo::parsePriorityWeek((string) $week, null, $currentYear);
            $key = $parsed['key'] ?? 0;
            if ($key >= $currentWeekKey) {
                return $key; // Actual y futuras: ascendente (202649..202653, 202701..202753)
            }

            return 10000000 - $key; // Pasadas: descendente (202648 antes que 202647...)
        };

        uksort($grouped, static function ($a, $b) use ($weekSortKey) {
            return $weekSortKey($a) <=> $weekSortKey($b);
        });

        $appendSet = array_flip(array_map('strval', $appendToWeekOtIds));
        $nextPriority = 1;

        foreach ($grouped as $weekKey => $wos) {
            usort($wos, function ($a, $b) use ($submittedPositions, $appendSet, $weekKey) {
                $idA = (string) $a->id;
                $idB = (string) $b->id;

                $inSubA = array_key_exists($idA, $submittedPositions);
                $inSubB = array_key_exists($idB, $submittedPositions);

                if ($inSubA && $inSubB) {
                    return $submittedPositions[$idA] <=> $submittedPositions[$idB];
                }

                $appA = isset($appendSet[$idA]) ? 1 : 0;
                $appB = isset($appendSet[$idB]) ? 1 : 0;
                if ($appA !== $appB) {
                    return $appA <=> $appB;
                }

                if ($weekKey === 'Sin Semana') {
                    $timeA = $a->created_at ? $a->created_at->timestamp : 0;
                    $timeB = $b->created_at ? $b->created_at->timestamp : 0;
                    if ($timeA !== $timeB) {
                        return $timeB <=> $timeA;
                    }

                    return (int) $b->id <=> (int) $a->id;
                }

                $pA = ($a->prioridad === null || (int) $a->prioridad === 0) ? 999999 : (int) $a->prioridad;
                $pB = ($b->prioridad === null || (int) $b->prioridad === 0) ? 999999 : (int) $b->prioridad;
                if ($pA !== $pB) {
                    return $pA <=> $pB;
                }

                return (int) $a->id <=> (int) $b->id;
            });

            foreach ($wos as $wo) {
                if ((int) $wo->prioridad !== $nextPriority) {
                    Orden_trabajo::query()->where('id', '=', $wo->id, 'and')
                        ->update(['prioridad' => $nextPriority]);
                }
                $nextPriority++;
            }
        }
    }

    /**
     * AJAX: devuelve JSON con los datos actualizados de la card PTA para una OT.
     * GET /piecesInProgress/ptaCard/{otId}
     */
    public function getPtaCardData(string $otId, string $claseId)
    {
        $cacheKey = "wo_pta_card:{$otId}:{$claseId}";
        $data = \Illuminate\Support\Facades\Cache::store('file')->remember($cacheKey, 20, function () use ($otId, $claseId) {
            return PtaResultsController::buildCardData($otId, (int) $claseId);
        });

        if ($data === null) {
            return response()->json(['error' => 'No PTA data'], 200);
        }

        return response()->json($data);
    }

    /**
     * AJAX: devuelve el checklist de fundición actualizado para una OT.
     * GET /piecesInProgress/fundicionChecklist/{otId}
     *
     * Retorna 404 si la OT no tiene flujo de fundición activo.
     * Usado por el polling del componente FundicionChecklistCard en el frontend.
     *
     * @param  string  $otId  Número de OT (ej. "6748" o "6748_R1")
     */
    public function getFundicionChecklist(string $otId, ?string $className = null)
    {
        $cacheKey = 'wo_fundicion_checklist:'.$otId.':'.($className ?? 'all');
        $data = \Illuminate\Support\Facades\Cache::store('file')->remember($cacheKey, 30, function () use ($otId, $className) {
            return $this->buildFundicionChecklistForOt($otId, $className);
        });

        if ($data === null) {
            return response()->json(['error' => 'No fundicion data'], 200);
        }

        return response()->json($data);
    }

    /**
     * AJAX: devuelve el checklist de Tratamiento Térmico actualizado para una OT.
     * GET /piecesInProgress/termicoChecklist/{otId}
     */
    public function getTermicoChecklist(string $otId)
    {
        if (auth()->check() && (string) auth()->user()->perfil === '5') {
            abort(403, 'Acceso denegado: tu perfil no tiene permisos para consultar tratamientos térmicos.');
        }

        $otIdClean = explode('_', $otId)[0];
        $cacheKey = "wo_termico_checklist:{$otIdClean}";

        $termicoData = \Illuminate\Support\Facades\Cache::store('file')->remember($cacheKey, 30, function () use ($otIdClean) {
            $ot = Orden_trabajo::with('clases')->find($otIdClean);
            if (! $ot) {
                return [];
            }

            $activeClases = $ot->clases->filter(fn ($c) => $c->finalizada == 0);
            if ($activeClases->isEmpty()) {
                return [];
            }

            // Una sola consulta agregada en lugar de N+1
            $tratadasPorClase = TratamientoTermico::query()
                ->selectRaw('id_clase, SUM(cantidad) as total')
                ->whereIn('id_clase', $activeClases->pluck('id')->all())
                ->groupBy('id_clase')
                ->pluck('total', 'id_clase');

            $result = [];
            foreach ($activeClases as $clase) {
                $result[$clase->nombre] = [
                    'tratadas' => (int) ($tratadasPorClase[$clase->id] ?? 0),
                    'pieces' => (int) $clase->piezas,
                ];
            }

            return $result;
        });

        return response()->json($termicoData);
    }

    /**
     * AJAX: devuelve los datos básicos de las clases de una OT (pedido, piezas).
     * GET /piecesInProgress/classesData/{otId}
     */
    public function getClassesData(string $otId)
    {
        $otIdClean = explode('_', $otId)[0];
        $ot = Orden_trabajo::with('clases')->find($otIdClean);
        if (! $ot) {
            return response()->json([]);
        }

        $classesData = [];
        foreach ($ot->clases as $clase) {
            $classesData[] = [
                'id' => $clase->id,
                'pedido' => (int) $clase->pedido,
                'piezas' => (int) $clase->piezas,
            ];
        }

        return response()->json($classesData);
    }

    /**
     * AJAX: devuelve el checklist de planeación actualizado para una OT (por clase).
     * GET /piecesInProgress/planeacionChecklist/{otId}
     */
    public function getPlaneacionChecklist(string $otId)
    {
        $otIdClean = explode('_', $otId)[0];
        $cacheKey = "wo_planeacion_checklist:{$otIdClean}";

        $checklist = \Illuminate\Support\Facades\Cache::store('file')->remember($cacheKey, 45, function () use ($otIdClean) {
            $ot = Orden_trabajo::with(['moldura', 'clases'])->find($otIdClean);
            if (! $ot) {
                return [];
            }

            $activeClases = $ot->clases->filter(fn ($c) => ! $c->finalizada);
            if ($activeClases->isEmpty()) {
                return [];
            }

            // Precarga en bloque: 1 query para Procesos + 1 query agregada para SystemLog (elimina 15-50 queries N+1)
            $procesosByClase = Procesos::query()
                ->whereIn('id_clase', $activeClases->pluck('id')->all())
                ->get()
                ->keyBy('id_clase');

            $cotaLogs = SystemLog::query()
                ->selectRaw('clase, proceso, MIN(created_at) as first_created_at')
                ->where('id_ot', '=', $ot->id, 'and')
                ->where('action', '=', 'Cargo/Modificación Cotas Nominales', 'and')
                ->where('proceso', '!=', 'none', 'and')
                ->whereIn('clase', $activeClases->pluck('nombre')->all())
                ->groupBy('clase', 'proceso')
                ->get();

            $cotasMap = [];
            $primeraCotaPorClase = [];
            foreach ($cotaLogs as $row) {
                $cotasMap[$row->clase][$row->proceso] = true;
                if ($row->first_created_at) {
                    $ts = Carbon::parse($row->first_created_at);
                    if (! isset($primeraCotaPorClase[$row->clase]) || $ts->lt($primeraCotaPorClase[$row->clase])) {
                        $primeraCotaPorClase[$row->clase] = $ts;
                    }
                }
            }

            $baseOtStr = 'OT '.$ot->id.($ot->moldura ? ' - '.$ot->moldura->nombre : '');

            $baseOtClean = str_replace(['—', '–', "\xc2\xa0"], '-', $baseOtStr);
            $baseOtClean = mb_strtoupper($baseOtClean, 'UTF-8');
            $baseOtClean = preg_replace('/\s+/', ' ', $baseOtClean);
            $baseOtClean = trim(preg_replace('/[\/\\\\]/', '', preg_replace('/\.\.+/', '', $baseOtClean)));

            $dibujosDir = 'DOCUMENTACION_GIS/DIBUJOS_MAQUINADOS/'.$baseOtClean;
            $oldDibujosDir = 'DIBUJOS_GIS/'.$baseOtClean;

            $result = [];

            foreach ($activeClases as $clase) {
                $claseNameClean = trim(preg_replace('/[\/\\\\]/', '', preg_replace('/\.\.+/', '', $clase->nombre)));

                $procesosActivosParaCotas = 0;
                $procesosTotalesAsignados = 0;
                $cotasGuardadas = 0;

                $procesosFounded = $procesosByClase->get($clase->id);
                $processesInOrder = [];
                $baseType = $clase->getBaseType();
                switch ($baseType) {
                    case 'Bombillo':
                        $processesInOrder = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                        break;
                    case 'Molde':
                        $processesInOrder = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                        break;
                    case 'Corona':
                        $processesInOrder = ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
                        break;
                    case 'Obturador':
                    case 'Fondo':
                        $processesInOrder = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                        break;
                    case 'Candado Obturador':
                        $processesInOrder = ['operacionEquipo'];
                        break;
                    case 'Plato':
                        $processesInOrder = ['barreno_maniobra', 'operacionEquipo'];
                        break;
                    case 'Embudo':
                        $processesInOrder = ['operacionEquipo', 'embudoCM'];
                        break;
                    case 'Cabeza de Soplo':
                        $processesInOrder = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                        break;
                    default:
                        $processesInOrder = $clase->getCatalogNativeProcessColumns();
                        break;
                }

                $soldaduraBand = false;
                if ($procesosFounded) {
                    $anyActive = false;
                    foreach ($processesInOrder as $p) {
                        if ($procesosFounded[$p] != 0) {
                            $anyActive = true;
                            break;
                        }
                    }

                    foreach ($processesInOrder as $process) {
                        $isActive = $anyActive ? ($procesosFounded[$process] != 0) : true;
                        if ($isActive) {
                            if (str_contains($process, 'soldadura') && $soldaduraBand) {
                                continue;
                            }
                            $soldaduraBand = str_contains($process, 'soldadura') ? true : false;
                            $field = $process == 'operacionEquipo' ? ['1 operacion', '2 operacion'] : [$process];

                            foreach ($field as $processField) {
                                $procesosTotalesAsignados++;

                                $processName = '';
                                if (count($field) > 1) {
                                    $processName = 'Operacion Equipo_'.$processField;
                                } else {
                                    if (str_contains($processField, 'soldadura')) {
                                        $processName = 'Soldadura y Soldadura PTA';
                                    } else {
                                        $processName = $this->nombreProceso($processField);
                                    }
                                }

                                if (! in_array($processName, ['Soldadura y Soldadura PTA', 'Asentado', 'Rectificado'])) {
                                    $procesosActivosParaCotas++;

                                    $searchProcess = explode('_', $processName)[0];
                                    if (! empty($cotasMap[$clase->nombre][$searchProcess])) {
                                        $cotasGuardadas++;
                                    }
                                }
                            }
                        }
                    }
                }

                // 1. Dibujos de maquinados subidos
                $dibujosSubidosCount = 0;
                $files = [];
                $newPath = $dibujosDir.'/'.$claseNameClean;
                $oldPath = $oldDibujosDir.'/'.$claseNameClean;

                if (Storage::disk('local')->exists($newPath)) {
                    $files = Storage::disk('local')->files($newPath);
                    $dibujosSubidosCount = count(array_filter($files, fn ($f) => strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'pdf'));
                }
                if ($dibujosSubidosCount === 0 && Storage::disk('local')->exists($oldPath)) {
                    $files = Storage::disk('local')->files($oldPath);
                    $dibujosSubidosCount = count(array_filter($files, fn ($f) => strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'pdf'));
                }
                $hasDibujos = $dibujosSubidosCount > 0;

                // Obtener fecha del primer dibujo subido
                $fechaPrimerDibujo = null;
                if ($dibujosSubidosCount > 0 && is_array($files)) {
                    $earliestTime = null;
                    foreach ($files as $f) {
                        if (strtolower(pathinfo($f, PATHINFO_EXTENSION)) === 'pdf') {
                            $mtime = Storage::disk('local')->lastModified($f);
                            if ($earliestTime === null || $mtime < $earliestTime) {
                                $earliestTime = $mtime;
                            }
                        }
                    }
                    if ($earliestTime) {
                        $fechaPrimerDibujo = Carbon::createFromTimestamp($earliestTime);
                    }
                }

                // Obtener fecha de la primera cota registrada (ya precargada en memoria)
                $fechaPrimeraCota = $cotasGuardadas > 0 ? ($primeraCotaPorClase[$clase->nombre] ?? null) : null;

                $cotasVaPrimero = false;
                if ($fechaPrimeraCota && $fechaPrimerDibujo) {
                    $cotasVaPrimero = $fechaPrimeraCota->lt($fechaPrimerDibujo);
                } elseif ($fechaPrimeraCota && ! $fechaPrimerDibujo) {
                    $cotasVaPrimero = true;
                }

                // 2. Cotas finalizadas
                $hasCotas = $procesosActivosParaCotas > 0 ? ($cotasGuardadas >= $procesosActivosParaCotas) : true;
                $hasProceso = $procesosTotalesAsignados > 0;

                $pasos = [];
                $pasos['fase1'] = [
                    'label' => "Procesos de Producción ({$procesosTotalesAsignados})",
                    'estado' => $hasProceso ? 'completado' : 'pendiente',
                ];

                $pasoDibujos = [
                    'label' => $dibujosSubidosCount > 0 ? "Dibujos de maquinados subidos ({$dibujosSubidosCount})" : 'Dibujos de maquinados subidos',
                ];

                $pasoCotas = [
                    'label' => $procesosActivosParaCotas > 0 ? "Cotas de OT/Clase subidas (Admin) ({$cotasGuardadas}/{$procesosActivosParaCotas})" : 'Cotas de OT/Clase subidas (Admin) (N/A)',
                ];

                if ($cotasVaPrimero) {
                    if ($procesosActivosParaCotas == 0) {
                        $pasoCotas['estado'] = 'no_aplica';
                    } else {
                        $pasoCotas['estado'] = $hasCotas ? 'completado' : ($hasProceso ? 'pendiente' : 'inactivo');
                    }
                    $pasoDibujos['estado'] = $hasDibujos ? 'completado' : (($hasCotas || $cotasGuardadas > 0 || $procesosActivosParaCotas == 0) ? 'pendiente' : 'inactivo');

                    $pasos['fase2'] = $pasoCotas;
                    $pasos['fase3'] = $pasoDibujos;
                } else {
                    $pasoDibujos['estado'] = $hasDibujos ? 'completado' : ($hasProceso ? 'pendiente' : 'inactivo');
                    if ($procesosActivosParaCotas == 0) {
                        $pasoCotas['estado'] = 'no_aplica';
                    } else {
                        $pasoCotas['estado'] = $hasCotas ? 'completado' : ($hasDibujos ? 'pendiente' : 'inactivo');
                    }

                    $pasos['fase2'] = $pasoDibujos;
                    $pasos['fase3'] = $pasoCotas;
                }

                $result[$clase->id] = $pasos;
            }

            return $result;
        });

        return response()->json($checklist);
    }

    /**
     * AJAX: actualiza un flag booleano en fundicion_history para el flujo de 12 pasos.
     * POST /fundicion/updateFlag
     */
    public function markFundicionFlag(Request $request)
    {
        $otId = $request->input('ot');
        $flag = $request->input('flag');

        $history = FundicionHistory::query()
            ->where(function ($q) use ($otId) {
                $q->where('ot', 'LIKE', "OT {$otId} - %")
                    ->orWhere('ot', 'LIKE', "OT {$otId}_R% - %")
                    ->orWhere('ot', '=', "OT {$otId}")
                    ->orWhere('ot', 'LIKE', "OT {$otId}_R%");
            })
            ->where('status', '!=', 'inactiva')
            ->orderByDesc('updated_at')
            ->first();

        if (! $history) {
            return response()->json(['success' => false, 'message' => 'No se encontró el flujo de fundición para esta OT.']);
        }

        $allowedFlags = [
            'dibujos_vistos_almacen',
            'pre_orden_autorizada',
            'alerta_calidad_sent',
            'documentos_revisados_calidad',
            'alerta_almacen_2_sent',
            'documentos_vistos_almacen_2',
            'documentos_firmados_cargados',
        ];

        if (in_array($flag, $allowedFlags)) {
            $history->$flag = true;
            $history->save();

            return response()->json(['success' => true]);
        }

        return response()->json(['success' => false, 'message' => 'Flag no válido.']);
    }

    /**
     * @param  string  $date
     * @param  string  $time
     */
    public function getStringDate($date, $time)
    {
        $formattedDate = new DateTime($date);
        $formattedDate = $formattedDate->format('d-m-Y');

        //Establecer la fecha en español
        $dayName = new DateTime($date);
        $dayName = $dayName->format('l');

        switch ($dayName) {
            case 'Monday':
                $dayName = 'Lunes';
                break;
            case 'Tuesday':
                $dayName = 'Martes';
                break;
            case 'Wednesday':
                $dayName = 'Miercoles';
                break;
            case 'Thursday':
                $dayName = 'Jueves';
                break;
            case 'Friday':
                $dayName = 'Viernes';
                break;
            case 'Saturday':
                $dayName = 'Sabado';
                break;
            case 'Sunday':
                $dayName = 'Domingo';
                break;
        }

        $formattedTime = new DateTime($time);
        $formattedTime = $formattedTime->format('H:i:s A');

        return $dayName.' '.$formattedDate.' '.$formattedTime;
    }

    /**
     * @param  string  $proceso
     */
    public function nombreProceso($proceso)
    {
        switch ($proceso) {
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
            case 'soldadura':
                return 'Soldadura';
            case 'soldaduraPTA':
                return 'Soldadura PTA';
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
            case 'cavidades':
                return 'Cavidades';
            case 'barreno_profundidad':
                return 'Barreno Profundidad';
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
            case 'operacionEquipo':
                return 'Operación Equipo';
            case 'embudoCM':
                return 'Embudo CM';
            case 'primeraOperacionCabezaSoplo':
                return 'Primera Operacion Cabeza Soplo';
            case 'segundaOperacionCabezaSoplo':
                return 'Segunda Operacion Cabeza Soplo';
        }
    }

    public function finishOrder(Request $request, $wOrderName = null, $className = null)
    {
        $wOrderName = $wOrderName ?? $request->route('wOrderName') ?? $request->input('wOrderName');
        $className = $className ?? $request->route('className') ?? $request->input('className');

        // Algoritmo para finalizar el pedido de una clase
        $class = Clase::query()
            ->where('id_ot', '=', $wOrderName, 'and')
            ->where('nombre', '=', $className, 'and')
            ->first();

        if (! $class) {
            $errorMsg = "No se localizó la clase especificada ({$className}) para la orden de trabajo {$wOrderName}.";
            $finishOrder = ['error', $errorMsg];
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $errorMsg,
                    0 => 'error',
                    1 => $errorMsg,
                ], 404);
            }

            return redirect()->back()->with('finishOrder', $finishOrder);
        }

        $arrayProcesses = $this->insertProcessesData($class);

        $counterRejected = 0;
        $text = '';
        $bandSold = false;
        foreach ($arrayProcesses as $key => $process) {
            $text = 'No se puede finalizar el pedido porque las piezas no se han completado en '.$key;
            $total = 0;
            // Sumar las piezas rechazadas de soldadura y soldadura pta
            if (str_contains($key, 'Soldadura')) {
                if (! $bandSold) {
                    $bandSold = true;
                    if (array_key_exists('Soldadura y Soldadura PTA', $arrayProcesses)) {
                        $counterRejected += $arrayProcesses['Soldadura y Soldadura PTA']['pieces']['bad'];
                    } else {
                        foreach (['Soldadura', 'Soldadura PTA'] as $processSold) {
                            $counterRejected += array_key_exists($processSold, $arrayProcesses) ? $arrayProcesses[$processSold]['pieces']['bad'] : 0;
                        }
                    }
                }
            } else { // Sumar las piezas rechazadas del proceso actual
                $counterRejected += $process['pieces']['bad'];
            }

            //Sumar las piezas buenas de los procesos
            if ($key == 'Soldadura y Soldadura PTA') {
                $total = $process['pieces']['good'];
                $text = 'No se puede finalizar el pedido porque las piezas no se han completado en las soldaduras';
            } elseif (($key == 'Soldadura' || $key == 'Soldadura PTA')) {
                if (array_key_exists('Soldadura', $arrayProcesses) && array_key_exists('Soldadura PTA', $arrayProcesses)) {
                    foreach (['Soldadura', 'Soldadura PTA'] as $processSold) {
                        $total += array_key_exists($processSold, $arrayProcesses) ? $arrayProcesses[$processSold]['pieces']['good'] : 0;
                    }
                } else {
                    $total = $process['pieces']['good'];
                }
                $text = 'No se puede finalizar el pedido porque las piezas no se han completado en las soldaduras';
            } else {
                $total = $process['pieces']['good'];
            }

            $total += $counterRejected; // Sumar las piezas rechazadas de los anteriores procesos con las piezas buenas del proceso

            if ($total < $class->piezas) {
                $finishOrder = ['error', $text];
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $text,
                        0 => 'error',
                        1 => $text,
                    ], 422);
                }

                return redirect()->back()->with('finishOrder', $finishOrder);
            }
        }

        DB::beginTransaction();
        try {
            $class->finalizada = 1;
            $class->save();
            DB::commit();

            $successMsg = 'Se ha finalizado el pedido correctamente';
            $finishOrder = ['success', $successMsg];
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => $successMsg,
                    0 => 'success',
                    1 => $successMsg,
                ]);
            }

            return redirect()->route('showPiecesInProgress')->with('finishOrder', $finishOrder);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al finalizar pedido', [
                'user_id' => auth()->id(),
                'wOrder' => $wOrderName,
                'class' => $className,
                'error' => $e->getMessage(),
            ]);
            $errorMsg = 'Ocurrió un error inesperado al finalizar el pedido.';
            $finishOrder = ['error', $errorMsg];
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $errorMsg,
                    0 => 'error',
                    1 => $errorMsg,
                ], 500);
            }

            return redirect()->back()->with('finishOrder', $finishOrder);
        }
    }

    /**
     * Evalúa si una pieza individual está en estado válido/bueno según las reglas de proceso y liberación.
     *
     * @param  Pieza|null  $piece
     */
    private function evaluatePieceStatus($piece, string $pName): bool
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

            // liberacion == 0: solo Fundicion bloquea en PTA
            return ! in_array($err, ['Fundicion', 'Fundición'], true);
        }

        if (in_array($lib, [1, 3], true)) {
            return true;
        }

        return $lib === 0 && $err === 'Ninguno';
    }

    /**
     * @param  mixed  $class
     * @param  string  $processName
     * @param  array  $piecesBadData
     */
    public function getPieces($class, $processName, &$piecesBadData)
    {
        $setStoredParts = [];
        $piecesArray = ['good' => [], 'bad' => [], 'total' => 0];
        $processNamesArray = $processName === 'Soldadura y Soldadura PTA'
            ? ['Soldadura', 'Soldadura PTA']
            : [$processName];

        // ── OPTIMIZACIÓN: pre-cargar users en memoria de forma estática (se ejecuta solo una vez por request) ──
        static $usersCache = null;
        if ($usersCache === null) {
            $usersCache = User::query()
                ->select(['matricula', 'nombre', 'a_paterno', 'a_materno'])
                ->get()
                ->keyBy('matricula');
        }

        foreach ($processNamesArray as $pName) {
            // ── OPTIMIZACIÓN: buscar piezas en memoria usando la relación pre-cargada de la clase ──
            $piezasRelation = $class->relationLoaded('piezas')
                ? $class->getRelation('piezas')
                : $class->piezas()->get();
            $pieces = $piezasRelation->where('proceso', $pName);

            if ($pieces->isEmpty()) {
                continue;
            }

            // ── Mapa n_pieza → pieza para buscar H/M sin queries adicionales ──
            $piecesMap = $pieces->keyBy('n_pieza');

            foreach ($pieces as $piece) {
                if (substr($piece->n_pieza, -1, 1) !== 'J') {
                    $pares = true;
                    preg_match('/^\d+/', $piece->n_pieza, $noSet);
                    $noSet = $noSet[0];
                    $setKey = $pName.'_'.$noSet;

                    if (! in_array($setKey, $setStoredParts, true)) {
                        $setStoredParts[] = $setKey;

                        // ── 0 queries: buscar H/M desde el mapa en memoria ──
                        $pFemale = $piecesMap->get($noSet.'H');
                        $pMale = $piecesMap->get($noSet.'M');

                        if ($pFemale && $pMale) {
                            $fGood = $this->evaluatePieceStatus($pFemale, $pName);
                            $mGood = $this->evaluatePieceStatus($pMale, $pName);

                            if ($fGood && $mGood) {
                                array_push($piecesArray['good'], $pFemale, $pMale);
                            } else {
                                array_push($piecesArray['bad'], $pFemale, $pMale);
                                if (! $fGood) {
                                    $label = ($pFemale->error !== 'Ninguno' && ! ((int) $pFemale->liberacion === 2 && $pFemale->error === 'Ninguno')) ? null : 'Rechazada';
                                    $piecesBadData[] = $this->getBadPiecesData($pFemale, $label, '- - - ', $usersCache);
                                }
                                if (! $mGood) {
                                    $label = ($pMale->error !== 'Ninguno' && ! ((int) $pMale->liberacion === 2 && $pMale->error === 'Ninguno')) ? null : 'Rechazada';
                                    $piecesBadData[] = $this->getBadPiecesData($pMale, $label, '- - - ', $usersCache);
                                }
                            }
                        } else {
                            $incompletePiece = $pFemale ?? $pMale;
                            if ($incompletePiece && in_array((int) $incompletePiece->liberacion, [2, 4, 5], true)) {
                                array_push($piecesArray['bad'], $incompletePiece, $incompletePiece);
                                $piecesBadData[] = $this->getBadPiecesData($incompletePiece, $incompletePiece->error !== 'Ninguno' ? null : 'Rechazada', '- - - ', $usersCache);
                            }
                        }
                    }
                } else {
                    $pares = false;
                    if ($this->evaluatePieceStatus($piece, $pName)) {
                        array_push($piecesArray['good'], $piece);
                    } else {
                        array_push($piecesArray['bad'], $piece);
                        $piecesBadData[] = $this->getBadPiecesData($piece, $piece->error !== 'Ninguno' ? null : 'Rechazada', '- - - ', $usersCache);
                    }
                }
            }
        }

        if (isset($pares)) {
            $goodCount = 0;
            foreach ($piecesArray['good'] as $p) {
                $goodCount += (substr($p->n_pieza, -1) === 'J') ? 1 : 0.5;
            }
            $badCount = 0;
            foreach ($piecesArray['bad'] as $p) {
                $badCount += (substr($p->n_pieza, -1) === 'J') ? 1 : 0.5;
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
     * @param  Pieza  $piece
     * @param  mixed  $rechazada
     * @param  string  $operation
     * @param  mixed  $usersCache
     */
    public function getBadPiecesData($piece, $rechazada = null, $operation = '- - - ', $usersCache = null)
    {
        $array = [];
        // ── Usa cache si está disponible; si no, hace la query ──
        $operador = $usersCache
            ? $usersCache->get($piece->id_operador)
            : User::query()
                ->select(['matricula', 'nombre', 'a_paterno', 'a_materno'])
                ->where('matricula', '=', $piece->id_operador, 'and')
                ->first();

        $array['piece'] = $piece->n_pieza;
        preg_match('/^\d+/', $piece->n_pieza, $n_juego);
        $array['setNumber'] = $n_juego[0].'J';
        $array['operator'] = $operador ? "{$operador->nombre} {$operador->a_paterno} {$operador->a_materno}" : '(desconocido)';
        $array['process'] = $piece->proceso;
        $array['operation'] = $operation;
        $array['error'] = $rechazada ?? $piece->error;

        return $array;
    }
}
