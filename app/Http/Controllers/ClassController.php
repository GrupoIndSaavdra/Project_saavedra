<?php

namespace App\Http\Controllers;

use App\Models\CatalogoClase;
use App\Models\CatalogoProceso;
use App\Models\Clase;
use App\Models\ClaseProcesoCustom;
use App\Models\Fecha_proceso;
use Illuminate\Support\Facades\Schema;
use App\Models\Metas;
use App\Models\Orden_trabajo;
use App\Models\Pieza;
use App\Models\Procesos;
use App\Models\SystemLog;
use App\Models\tiempoproduccion;
use Carbon\Carbon;
use DateTime;
use Illuminate\Http\Request;

class ClassController extends Controller
{
    /**
     * @param  mixed  $workOrder
     */
    public function getClasses($workOrder)
    {
        $classes = Clase::query()->where('id_ot', '=', $workOrder->id, 'and')->get();

        return $classes;
    }

    /**
     * @param  mixed  $classes
     */
    public function getClassProcesses($classes)
    {
        if ($classes != null && count($classes) > 0) {
            $processes = [];
            $classIds = $classes->pluck('id')->toArray();
            $procesosCache = Procesos::query()->whereIn('id_clase', $classIds, 'and', false)->get()->keyBy('id_clase');
            $customCache = Schema::hasTable('clase_procesos_custom')
                ? ClaseProcesoCustom::with('proceso')->whereIn('id_clase', $classIds, 'and', false)->get()->groupBy('id_clase')
                : collect();

            foreach ($classes as $class) {
                $process = $procesosCache->get($class->id);
                if ($process) {
                    // Obtener los campos donde el valor es igual a 1
                    foreach ($process->getAttributes() as $campo => $valor) { //Se recorren los campos del registro.
                        if ($campo != 'id' && $campo != 'id_clase') {
                            if ($valor != 0) {
                                $processes[$class->id][$campo] = $valor;
                            }
                        }
                    }
                }
                foreach ($customCache->get($class->id, collect()) as $customRow) {
                    if ($customRow->proceso && $customRow->maquinas > 0) {
                        $processes[$class->id][$customRow->proceso->clave_columna] = $customRow->maquinas;
                    }
                }
            }

            return $processes;
        }

        return null;
    }

    public function saveClass(Request $request)
    {
        if ($request->input('idClass') == null) {
            return $this->store($request);
        } else {
            return $this->edit($request->input('idClass'), $request);
        }
    }

    /**
     * @param  mixed  $request
     */
    public function store($request)
    {
        $composiciones = $request->input('composicion_quimica');
        if (! is_array($composiciones)) {
            $composiciones = $composiciones ? [$composiciones] : [];
        }
        $otro = $request->input('composicion_quimica_otro');
        if (! empty($otro)) {
            $otros_array = array_filter(array_map('trim', explode(',', $otro)));
            $composiciones = array_merge($composiciones, $otros_array);
        }

        $composicion = ! empty($composiciones) ? implode('/', $composiciones) : null;

        // Verificar si la clase ya existe en esta OT
        $foundClass = Clase::query()
            ->where('id_ot', '=', $request->input('workOrder'))
            ->where('nombre', '=', $request->input('class'))
            ->first();

        if ($foundClass) {
            return redirect()->back()->with('error', '¡La clase ingresada ya existe en la orden de trabajo!');
        }

        // Validar campos obligatorios
        if (empty($request->input('class'))) {
            return redirect()->back()->with('error', '¡El tipo de clase es obligatorio!');
        }
        if (empty($request->input('order')) || intval($request->input('order')) <= 0) {
            return redirect()->back()->with('error', '¡La cantidad / pedido es obligatoria!');
        }

        // Almacenar los datos ingresados de la clase.
        $workOrderModel = Orden_trabajo::find($request->input('workOrder'));
        $prov = $request->input('proveedor_fundicion') ?? $request->input('proveedor_material');

        $class = new Clase();
        $class->id_ot = $request->input('workOrder');
        $class->nombre = $request->input('class');
        if (Schema::hasColumn('clases', 'catalogo_clase_id')) {
            $class->catalogo_clase_id = CatalogoClase::resolveByNombre($class->nombre)?->id;
        }
        $class->material = $request->input('material');
        $class->proveedor = (! empty($prov) && trim($prov) !== '') ? trim($prov) : null;
        $class->pedido = $request->input('order');
        $class->piezas = $request->input('pieces') ?? $class->pedido;
        $class->fecha_inicio = $request->input('start_date') ?? now()->toDateString();
        $class->hora_inicio = $request->input('start_time') ?? now()->toTimeString();
        $class->tamanio = $request->input('size') ?? 'Chico';
        $class->composicion_quimica = $composicion;
        $class->tipo_soldadura = $request->input('tipo_soldadura');
        $class->seccion = null;

        $class->save();

        // Establecer los tiempos de producción
        $controllerProductionTime = new tiemposProduccionController();
        $controllerProductionTime->setProductionTimes($class);

        // Asignar los procesos a la clase
        if ($request->input('operations') != null) {
            $process = new Procesos();
            $this->storeProcess($class, $request->input('operations'), $request->input('machines'), $process);
        }

        CatalogoClase::clearCache();

        SystemLog::create([
            'user_matricula' => auth()->user()->matricula,
            'action' => 'Cargo de Clase de OT',
            'id_ot' => $request->input('workOrder'),
        ]);

        $redirectParams = ['workOrder' => $request->input('workOrder')];
        if ($request->filled('from_master')) {
            $redirectParams['from_master'] = 1;
        }

        return redirect()->route('showWO', $redirectParams)->with('success', '¡La clase se ha registrado con éxito!');
    }

    /**
     * @param  int|string  $idClass
     * @param  mixed  $request
     */
    public function edit($idClass, $request)
    {
        $class = Clase::query()->find($idClass, ['*']);
        $workOrder = Orden_trabajo::query()->find($class->id_ot, ['*']);

        $nameChanged = false;
        $isAlmacenUser = auth()->user() && (string) auth()->user()->perfil === '7';
        if (! $isAlmacenUser && $request->input('from_almacen') != 1) {
            if ($request->has('class')) {
                // Verificar si la nueva clase ya existe en la misma OT, para no tener duplicados
                if ($class->nombre !== $request->input('class')) {
                    $foundClass = Clase::query()
                        ->where('id_ot', '=', $workOrder->id)
                        ->where('nombre', '=', $request->input('class'))
                        ->first();
                    if ($foundClass) {
                        return redirect()->back()->with('error', '¡El tipo de clase que intentas asignar ya existe en la orden de trabajo!');
                    }
                    $class->nombre = $request->input('class');
                    if (Schema::hasColumn('clases', 'catalogo_clase_id')) {
                        $class->catalogo_clase_id = CatalogoClase::resolveByNombre($class->nombre)?->id;
                    }
                    $nameChanged = true;
                }
            }

            $class->pedido = $request->input('order') ?? $class->pedido;
            $class->piezas = $request->input('pieces') ?? $request->input('order') ?? $class->piezas;
            $class->material = $request->input('material') ?? $class->material;
            $class->fecha_inicio = $request->input('start_date') ?? $class->fecha_inicio;
            $class->hora_inicio = $request->input('start_time') ?? $class->hora_inicio;
            $class->tamanio = $request->input('size') ?? $class->tamanio;

            $comp = $request->input('composicion_quimica');
            if (! is_array($comp)) {
                $comp = $comp ? [$comp] : [];
            }
            $otro = $request->input('composicion_quimica_otro');
            if (! empty($otro)) {
                $otros_array = array_filter(array_map('trim', explode(',', $otro)));
                $comp = array_merge($comp, $otros_array);
            }

            if (! empty($comp)) {
                $class->composicion_quimica = implode('/', $comp);
            }

            if ($request->has('tipo_soldadura')) {
                $class->tipo_soldadura = $request->input('tipo_soldadura');
            }
            $class->seccion = null;
        } else {
            $class->piezas = $request->input('pieces') ?? $class->piezas;
            $class->pedido = $request->input('order') ?? $class->pedido;
        }
        if ($request->has('proveedor_fundicion') || $request->has('proveedor_material')) {
            $prov = $request->input('proveedor_fundicion') ?? $request->input('proveedor_material');
            $class->proveedor = (! empty($prov) && trim($prov) !== '') ? trim($prov) : null;
        }
        $class->save(); //Guardo los cambios.

        // Establecer los tiempos de producción (conserva tiempos personalizados si no cambió tamaño)
        $controllerProductionTime = new tiemposProduccionController();
        $controllerProductionTime->setProductionTimes($class);

        // Blindaje de integridad histórica: NO se recalculan `metas` ya iniciadas o cerradas al editar una clase.
        // Cualquier cambio de tamaño o tiempo estándar aplica exclusivamente a nuevos reportes de producción.

        //Actualizar los procesos de la clase ÚNICAMENTE si no es edición de almacén, no es parcial_edit,
        // y la petición incluye payload de operaciones, proviene de programación o cambió el nombre
        $isFromAlmacen = (int) $request->input('from_almacen') === 1;
        $isPartialEdit = $request->has('partial_edit');
        $hasOperationsPayload = $request->has('operations') || $request->filled('from_programming');

        if (! $isFromAlmacen && ! $isPartialEdit && ($hasOperationsPayload || $nameChanged)) {
            $process = Procesos::query()->where('id_clase', '=', $class->id, 'and')->first();
            if (! $process) {
                $process = new Procesos();
            }
            $this->storeProcess($class, $request->input('operations'), $request->input('machines'), $process); //Verifico las casillas.
        }

        CatalogoClase::clearCache();

        SystemLog::create([
            'user_matricula' => auth()->user()->matricula,
            'action' => 'Modificación de OT',
            'details' => "Se modificó la clase {$class->nombre} en la OT {$workOrder->id}. Piezas: {$class->piezas}, Pedido: {$class->pedido}.",
            'ot' => $workOrder->id,
            'clase' => $class->nombre,
            'id_ot' => $workOrder->id,
            'id_clase' => $class->id,
        ]);

        if ($request->input('from_almacen') == 1) {
            return redirect()->back()->with('success', "¡La clase {$class->nombre} se ha editado con éxito!");
        }

        $redirectParams = ['workOrder' => $request->input('workOrder')];
        if ($request->filled('from_master')) {
            $redirectParams['from_master'] = 1;
        }

        return redirect()->route('showWO', $redirectParams)->with('success', "¡La clase {$class->nombre} se ha editado con éxito!");
    }

    /**
     * @param  int|string  $idClass
     * @param  mixed  $workOrderParam
     */
    public function destroy($idClass, $workOrderParam = null)
    {
        $class = Clase::query()->find($idClass, ['*']);
        if (! $class) {
            return redirect()->back()->with('error', 'La clase que intentas eliminar no existe');
        }
        $workOrder = Orden_trabajo::query()->find($class->id_ot, ['*']); //Busco la OT ingresada

        // Si existen piezas o metas asociadas a la clase no se elimina
        $hasPieces = Pieza::query()->where('id_clase', $class->id)->exists();
        $goals = Metas::query()->where('id_clase', $class->id)->get();

        if ($hasPieces || count($goals) > 0) {
            $text = "La clase {$class->nombre} no se puede eliminar porque ya tiene piezas o metas asociadas";
            $param = 'error';
        } else {
            $process = Procesos::query()->where('id_clase', $class->id)->first();
            //Si el proceso existe.
            if ($process) {
                $process->delete(); //Elimino el proceso de la clase

                //Eliminar las fechas de los procesos
                $process_dates = Fecha_proceso::query()->where('clase', '=', $class->id, 'and')->get();
                if (count($process_dates) > 0) {
                    foreach ($process_dates as $process_date) {
                        $process_date->delete();
                    }
                }
            }
            if (Schema::hasTable('clase_procesos_custom')) {
                ClaseProcesoCustom::where('id_clase', '=', $class->id, 'and')->delete();
            }
            Clase::destroy($class->id); //Elimino la clase
            CatalogoClase::clearCache();
            $text = "La clase {$class->nombre} se elimino exitosamente";
            $param = 'success';
        }
        if ($workOrderParam == null) {
            $redirectParams = ['workOrder' => $workOrder->id];
            if (request('from_master') == 1) {
                $redirectParams['from_master'] = 1;
            }

            return redirect()->route('showWO', $redirectParams)->with($param, $text); //Redirecciono a la vista de registro de la OT
        }
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $dataProcess
     * @param  mixed  $machines
     * @param  mixed  $process
     */
    public function storeProcess($class, $dataProcess, $machines, $process = null)
    {
        if (! $process) {
            $process = Procesos::query()->where('id_clase', '=', $class->id)->first() ?? new Procesos();
        }

        // Si dataProcess es null y el registro de procesos ya existe, proteger la configuración existente
        if ($dataProcess === null && $process->exists) {
            return;
        }

        //Obtener la clase que sera registrada por su id único
        $class = Clase::query()->find($class->id);

        $processNames = [];
        $customProcessKeys = [];
        $catClase = $class ? $class->resolveCatalogoClase() : null;
        if ($catClase && $catClase->procesos && $catClase->procesos->isNotEmpty()) {
            foreach ($catClase->procesos->where('activo', true) as $catProc) {
                if ($catProc->es_nativo && in_array($catProc->clave_columna, CatalogoProceso::NATIVE_COLUMNS, true)) {
                    $processNames[] = $catProc->clave_columna;
                } elseif (! $catProc->es_nativo) {
                    $customProcessKeys[$catProc->clave_columna] = $catProc;
                }
            }
        }

        $baseType = Clase::normalizeClassName($class->nombre ?? '');

        if (empty($processNames) && empty($customProcessKeys) && $baseType !== '') {
            switch ($baseType) {
                case 'Bombillo':
                    $processNames = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Molde':
                    $processNames = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Fondo':
                case 'Obturador':
                    $processNames = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                    break;
                case 'Corona':
                    $processNames = ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
                    break;
                case 'Plato':
                    $processNames = ['barreno_maniobra', 'operacionEquipo'];
                    break;
                case 'Embudo':
                    $processNames = ['operacionEquipo', 'embudoCM'];
                    break;
                case 'Cabeza de Soplo':
                    $processNames = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                    break;
                case 'Candado Obturador':
                    $processNames = ['operacionEquipo'];
                    break;
            }
        }

        if (empty($processNames)) {
            $clLower = strtolower($class->nombre ?? '');
            $isExcluded = str_contains($clLower, 'base') || str_contains($clLower, 'tip') || str_contains($clLower, 'roll pin') || str_contains($clLower, 'porta') || str_contains($clLower, 'pastilla') || str_contains($clLower, 'canastilla');

            if (! $isExcluded) {
                if (str_contains($clLower, 'bombillo')) {
                    $processNames = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoBombillo', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                } elseif (str_contains($clLower, 'molde')) {
                    $processNames = ['cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion', 'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado', 'acabadoMolde', 'barreno_profundidad', 'cavidades', 'copiado', 'offSet', 'palomas', 'rebajes', 'grabado'];
                } elseif (str_contains($clLower, 'candado')) {
                    $processNames = ['operacionEquipo'];
                } elseif (str_contains($clLower, 'fondo') || str_contains($clLower, 'obturador')) {
                    $processNames = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                } elseif (str_contains($clLower, 'corona')) {
                    $processNames = ['cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado'];
                } elseif (str_contains($clLower, 'plato')) {
                    $processNames = ['barreno_maniobra', 'operacionEquipo'];
                } elseif (str_contains($clLower, 'embudo')) {
                    $processNames = ['operacionEquipo', 'embudoCM'];
                } elseif (str_contains($clLower, 'cabeza de soplo') || str_contains($clLower, 'soplo')) {
                    $processNames = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                }
            }
        }

        $process->id_clase = $class->id;
        $isUserAlmacen = auth()->user() && (string) auth()->user()->perfil === '7';
        if (! $isUserAlmacen) {
            //Inicializar los campos de los procesos en 0
            $fields = [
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
                'primeraOperacionCabezaSoplo',
                'segundaOperacionCabezaSoplo',
            ];
            foreach ($fields as $field) {
                $process->$field = 0;
            }
        }
        if ($dataProcess !== null || $isUserAlmacen) {
            if ($isUserAlmacen) {
                //Asignar los procesos a la clase
                $noProcess = 0;
                $processFounded = Procesos::query()->where('id_clase', '=', $class->id, 'and')->first();
                for ($i = 0; $i < count($processNames); $i++) {
                    if ($processFounded) {
                        //Crear el registro de la fecha de inicio del proceso solo si está activo
                        $string = $processNames[$i]; //Asigno el nombre del proceso.
                        if (isset($processFounded->$string) && $processFounded->$string > 0) {
                            $processDates = $this->registerProcessDates($class, $processNames, $i, $noProcess, $processFounded->$string);
                            $noProcess++;
                        }
                    }
                }
            } else {
                //Asignar los procesos a la clase
                $counterMachines = 0;
                $noProcess = 0;
                $dataProcessArray = is_array($dataProcess) ? $dataProcess : [];
                for ($i = 0; $i < count($processNames); $i++) {
                    if (in_array($processNames[$i], $dataProcessArray)) {
                        $string = $processNames[$i]; //Asigno el nombre del proceso.
                        //Asigno el valor de la máquina al campo correspondiente del proceso
                        $machineVal = 1;
                        if (is_array($machines)) {
                            if (isset($machines[$string]) && (int) $machines[$string] > 0) {
                                $machineVal = (int) $machines[$string];
                            } elseif (isset($machines[$counterMachines]) && (int) $machines[$counterMachines] > 0) {
                                $machineVal = (int) $machines[$counterMachines];
                            }
                        }
                        $process->$string = $machineVal;
                        $counterMachines++;

                        //Crear el registro de la fecha de inicio del proceso
                        $processDates = $this->registerProcessDates($class, $processNames, $i, $noProcess, $machineVal);
                        $noProcess++;
                    } else {
                        $dateProcess = Fecha_proceso::query()->where('clase', '=', $class->id, 'and')->where('proceso', '=', $processNames[$i], 'and')->first();
                        if ($dateProcess) {
                            $dateProcess->delete(); //Eliminar el registro de la fecha del proceso si no se selecciono.
                        }
                    }
                }
            }
        }
        $process->save(); //Guardo los cambios.

        // Guardar procesos personalizados (Camino A) en clase_procesos_custom sin alterar estructura de tabla procesos
        if (! $isUserAlmacen && $dataProcess !== null && Schema::hasTable('clase_procesos_custom')) {
            $dataProcessArray = is_array($dataProcess) ? $dataProcess : [];
            $allCustomProcs = CatalogoProceso::getCachedAll()->where('es_nativo', false)->keyBy('clave_columna');
            ClaseProcesoCustom::where('id_clase', '=', $class->id, 'and')->delete();
            foreach ($dataProcessArray as $opKey) {
                $customProc = $customProcessKeys[$opKey] ?? $allCustomProcs->get($opKey);
                if ($customProc) {
                    $mVal = (is_array($machines) && isset($machines[$opKey]) && (int) $machines[$opKey] > 0)
                        ? (int) $machines[$opKey]
                        : 1;
                    ClaseProcesoCustom::create([
                        'id_clase'            => $class->id,
                        'catalogo_proceso_id' => $customProc->id,
                        'maquinas'            => $mVal,
                    ]);
                }
            }
        }

        if (isset($processDates)) {
            //Guardar unicamente la fecha de termino
            $class->fecha_termino = Carbon::parse($processDates->fecha_fin)->format('Y-m-d');
            $class->hora_termino = Carbon::parse($processDates->fecha_fin)->format('H:i:s');
        } else {
            $class->fecha_termino = null;
            $class->hora_termino = null;
        }
        $class->save();
        CatalogoClase::clearCache();
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processes
     * @param  mixed  $i
     * @param  mixed  $noProcess
     * @param  mixed  $machines
     */
    public function registerProcessDates($class, $processes, $i, $noProcess, $machines)
    {
        //Si exister un registro de la fecha de un proceso se elimina para posteriormente crear uno nuevo
        $existingProcess = Fecha_proceso::query()->where('clase', '=', $class->id, 'and')->where('proceso', '=', $processes[$i], 'and')->first();
        if ($existingProcess) {
            $existingProcess->delete();
        }

        //Crear el registro de la fecha de inicio y termino del proceso
        $newProcess = new Fecha_proceso();
        $newProcess->clase = $class->id;
        $newProcess->proceso = $processes[$i];
        $fechaInicio = $this->calculateStartDate($class, $processes, $i, $noProcess);
        $newProcess->fecha_inicio = $fechaInicio;
        $newProcess->fecha_fin = $this->calculateEndDate($class, $processes, $i, $machines, $fechaInicio, $noProcess);
        $newProcess->save();

        // echo $newProcess . "<br>";
        return $newProcess;
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $processes
     * @param  mixed  $i
     * @param  mixed  $noProceso
     */
    public function calculateStartDate($class, $processes, $i, $noProceso)
    {
        $startDate = '';
        $startDate = $class->fecha_inicio.' '.$class->hora_inicio;
        $startDate = new DateTime($startDate);
        if ($noProceso != 0) {
            //Obtener el anterior proceso
            $startDate = $this->delayTime_start_end($processes, $i, $class, 'start');
        }

        return $startDate;
    }

    /**
     * @param  mixed  $processes
     * @param  mixed  $i
     * @param  mixed  $class
     * @param  mixed  $phase
     */
    public function delayTime_start_end($processes, $i, $class, $phase)
    {
        //Obtener el anterior proceso
        // echo "OT" . $clase->id_ot . $clase->nombre . "<br>";
        // echo $procesos[$i] . "<br>";
        $process_counter = $this->calculatePreviousProcess($processes, $i, $class);
        $previousProcess = $process_counter[0];
        $counter = $process_counter[1];
        //Calcular los juegos por maquina y por turno
        $juegosMaqTurn = $this->pieces_machShift($i - $counter, $class);
        if ($juegosMaqTurn != 0) {
            //Si se desea calcular la fecha de inicio
            if ($phase == 'start') {
                $date = new DateTime($previousProcess->fecha_inicio);
            } else { //Si se desea calcular la fecha de termmino
                $date = new DateTime($previousProcess->fecha_fin);
            }
            $dateAux = new DateTime($date->format('Y-m-d H:i:s'));
            //Se calcula cuanto tiempo se tarda en generar una pieza para calcular el tiempo de retraso entre el procesos
            $piecesProcesses = [];
            $baseType = $class->getBaseType();
            switch ($baseType) {
                case 'Bombillo':
                    $piecesProcesses = ['cepillado', 'desbaste', 'revLaterales', 'primeraOpeSoldadura', 'barrenoManiobra', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado', 'acabadoBombillo', 'barrenoProfundidad', 'cavidades', 'copiado', 'offset', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Molde':
                    $piecesProcesses = ['cepillado', 'desbaste', 'revLaterales', 'primeraOpeSoldadura', 'barrenoManiobra', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado', 'acabadoMolde', 'barrenoProfundidad', 'cavidades', 'copiado', 'offset', 'palomas', 'rebajes', 'grabado'];
                    break;
                case 'Fondo':
                case 'Obturador':
                    $piecesProcesses = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                    break;
                case 'Corona':
                    $piecesProcesses = ['cepillado', 'desbaste', 'primeraOpeSoldadura', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado'];
                    break;
                case 'Plato':
                    $piecesProcesses = ['barrenoManiobra', 'operacionEquipo'];
                    break;
                case 'Embudo':
                    $piecesProcesses = ['operacionEquipo', 'embudoCM'];
                    break;
                case 'Cabeza de Soplo':
                    $piecesProcesses = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                    break;
                case 'Candado Obturador':
                    $piecesProcesses = ['operacionEquipo'];
                    break;
                default:
                    $piecesProcesses = $class->getCatalogTiempoProcessKeys();
                    break;
            }

            $procKey = $i - $counter;
            $delayTime = (isset($piecesProcesses[$procKey]))
                ? tiempoproduccion::query()->where('id_clase', '=', $class->id, 'and')->where('proceso', '=', $piecesProcesses[$procKey], 'and')->first()
                : null;
            if ($delayTime) {
                //Agregar el factor de seguridad
                $safetyFactor = $delayTime->tiempo * .08;
                $safetyFactor = round($safetyFactor);
                $delayTime = $delayTime->tiempo + $safetyFactor;
            } else {
                $delayTime = 0;
            }

            $dateAux->modify("+{$delayTime} minutes");

            if ($dateAux->format('H') >= 22) {
                $date->modify('+1 days');
                $date->setTime(6, 0, 0);
                $date->modify("+{$delayTime} minutes");
            } elseif ($dateAux->format('H') >= 19 && $dateAux->format('l') == 'Saturday') {
                $date->modify('+2 days');
                $date->setTime(6, 0, 0);
                $date->modify("+{$delayTime} minutes");
            } else {
                $date->modify("+{$delayTime} minutes");
            }
        } else {
            //Obtener el anterior proceso
            $process_counter = $this->calculatePreviousProcess($processes, $i, $class);
            $previousProcess = $process_counter[0];
            $counter = $process_counter[1];

            if ($previousProcess) {
                $date = new DateTime($previousProcess->fecha_fin);
            } else {
                $startDateStr = ($class->fecha_inicio ?? now()->toDateString()).' '.($class->hora_inicio ?? '06:00:00');
                $date = new DateTime($startDateStr);
            }
        }

        return $date;
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $process
     * @param  mixed  $i
     * @param  mixed  $machines
     * @param  mixed  $date
     * @param  mixed  $noProcess
     */
    public function calculateEndDate($class, $process, $i, $machines, $date, $noProcess)
    {
        if ($noProcess == 0) {
            $startDate = new DateTime($date->format('Y-m-d H:i:s'));

            // echo "Proceso: " . $proceso . "<br>";
            // echo "Pedido: " . $clase->pedido . "<br>";

            //Calcular los dias que tarda en maquinar el proceso
            $diasMaq = $this->calculateMachiningDays($class, $i, $machines);

            // echo "Dias maquinar: " . $diasMaq . "<br>";

            //Convertir los dias a horas y minutos
            $time = $this->convertMachiningDaysToHours($diasMaq);
            $hours = $time[0];
            $minutes = $time[1];
            $endDate = $this->addHrsMnts($startDate, $hours, $minutes); //Sumar horas y minutos
        } else {
            //Obtener la fecha de termino con el tiempo de retraso
            $endDate = $this->delayTime_start_end($process, $i, $class, 'end');
        }

        // echo "Horas: " . $horas . " Minutos: " . $minutos . "<br>";
        // echo "Fecha inicio: " . $fecha->format('l') . " " . $fecha->format('Y-m-d H:i:s') . "<br>";
        // echo "Fecha termino: " . $fecha_termino->format('l') . " " . $fecha_termino->format('Y-m-d H:i:s') . "<br>";

        return $endDate;
    }

    /**
     * @param  mixed  $processes
     * @param  mixed  $i
     * @param  mixed  $class
     */
    public function calculatePreviousProcess($processes, $i, $class)
    {
        $counter = 1;
        $previousProcess = null;
        while (($i - $counter) >= 0) {
            $procName = $processes[$i - $counter] ?? null;
            if ($procName) {
                $previousProcess = Fecha_proceso::query()->where('proceso', '=', $procName, 'and')->where('clase', '=', $class->id, 'and')->first();
                if ($previousProcess != null) {
                    break;
                }
            }
            $counter++;
        }

        return [$previousProcess, $counter];
    }

    /**
     * @param  mixed  $class
     * @param  mixed  $i
     * @param  mixed  $machines
     */
    public function calculateMachiningDays($class, $i, $machines)
    {
        $piecesShift = $machines * $this->pieces_machShift($i, $class);

        $piecesDay = $piecesShift * 2;
        if ($piecesDay != 0) {
            $diasMaq = $class->pedido / $piecesDay;
            $diasMaq = floor($diasMaq * 100) / 100; //Tomar solo dos numeros despues del punto y redondearlo
        } else {
            $diasMaq = 0;
        }

        return $diasMaq;
    }

    /**
     * @param  mixed  $diasMaq
     */
    public function convertMachiningDaysToHours($diasMaq)
    {
        $MachiningTime = $diasMaq * 16;
        $hrsMach = (int) $MachiningTime;
        $mntsMach = round($MachiningTime - $hrsMach, 2) * 100;
        if ($mntsMach >= 60) {
            $hrsMach++;
            $mntsMach -= 60;
        }

        return [$hrsMach, $mntsMach];
    }

    /**
     * @param  mixed  $date
     * @param  mixed  $hours
     * @param  mixed  $minutes
     */
    public function addHrsMnts($date, $hours, $minutes)
    {
        $hours = (int) $hours;
        $minutes = (int) $minutes;
        if ($hours < 0) {
            return $date;
        }
        $safetyGuard = 0;
        while ($hours > 0 && $safetyGuard < 50000) {
            $safetyGuard++;
            if ($minutes >= 60) {
                $hours++;
                $minutes -= 60;
            }
            if ($date->format('H') == 21) {
                if ($date->format('i') > 0) {
                    $mntesLeft = 60 - $date->format('i');
                    $minutes += $mntesLeft;
                }
                $date->modify('+1 days');
                $hours--;
                $date->setTime(6, 0, 0);
            } elseif ($date->format('H') == 18 && $date->format('l') == 'Saturday') {
                if ($date->format('i') > 0) {
                    $mntesLeft = 60 - $date->format('i');
                    $minutes += $mntesLeft;
                }
                $hours--;
                $date->modify('+2 days');
                $date->setTime(6, 0, 0);
            } else {
                $hours--;
                $date->modify('+1 hours');
            }
        }
        if ($minutes > 0) {
            $date->modify("+{$minutes} minutes");
        }

        return $date;
    }

    /**
     * @param  mixed  $i
     * @param  mixed  $clase
     */
    public function pieces_machShift($i, $clase)
    {
        $baseType = $clase->getBaseType();
        switch ($baseType) {
            case 'Bombillo':
                $procesos = ['cepillado', 'desbaste', 'revLaterales', 'primeraOpeSoldadura', 'barrenoManiobra', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado', 'acabadoBombillo', 'barrenoProfundidad', 'cavidades', 'copiado', 'offset', 'palomas', 'rebajes', 'grabado'];
                break;
            case 'Molde':
                $procesos = ['cepillado', 'desbaste', 'revLaterales', 'primeraOpeSoldadura', 'barrenoManiobra', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado', 'acabadoMolde', 'barrenoProfundidad', 'cavidades', 'copiado', 'offset', 'palomas', 'rebajes', 'grabado'];
                break;
            case 'Fondo':
            case 'Obturador':
                $procesos = ['operacionEquipo', 'soldadura', 'soldaduraPTA'];
                break;
            case 'Corona':
                $procesos = ['cepillado', 'desbaste', 'primeraOpeSoldadura', 'segundaOpeSoldadura', 'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'revCalificado'];
                break;
            case 'Plato':
                $procesos = ['barrenoManiobra', 'operacionEquipo'];
                break;
            case 'Embudo':
                $procesos = ['operacionEquipo', 'embudoCM'];
                break;
            case 'Cabeza de Soplo':
                $procesos = ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'];
                break;
            case 'Candado Obturador':
                $procesos = ['operacionEquipo'];
                break;
            default:
                $procesos = $clase->getCatalogTiempoProcessKeys();
                break;
        }

        $juegos = 0;
        $procName = $procesos[$i] ?? null;
        if ($procName) {
            $t_estandar = tiempoproduccion::query()->where('id_clase', '=', $clase->id, 'and')->where('proceso', '=', $procName, 'and')->first();
            $tiempoNum = $t_estandar && is_numeric($t_estandar->tiempo) ? (float) $t_estandar->tiempo : 0;
            if ($tiempoNum > 0) {
                $juegos = 420 / $tiempoNum;
                $juegos = floor($juegos * 10) / 10;
            }
        }

        return $juegos;
    }

    /**
     * @param  mixed  $h_start
     * @param  mixed  $h_end
     */
    public function calculateHrs($h_start, $h_end) //Función para calcular las horas trabajadas.
    {
        // $carbon1 = Carbon::createFromFormat('H:i', $h_inicio);
        $carbon1 = Carbon::parse($h_start);
        $carbon2 = Carbon::parse($h_end);
        // $carbon2 = Carbon::createFromFormat('H:i', $h_termino);

        //Calcular la diferencia entre las horas en minutos
        $diference = $carbon1->diffInMinutes($carbon2) - 60; //Calculo de las horas trabajadas.

        return $diference; //Retorno las horas trabajadas.
    }

    /**
     * @param  mixed  $goal
     * @param  mixed  $hrsWorked
     * @param  mixed  $workOrder
     * @param  mixed  $className
     * @param  mixed  $process
     */
    public function AsignMetaData($goal, $hrsWorked, $workOrder, $className, $process) //Función para asignar los datos de la meta.
    {
        $class = null;
        if ($goal->id_clase) {
            $class = Clase::query()->find($goal->id_clase);
        }
        if (! $class) {
            $class = Clase::query()->where('id_ot', '=', $workOrder->id, 'and')->where('nombre', '=', $className, 'and')->first(); //Busco la clase.
        }
        $goal->id_clase = $class->id;

        $procKey = \App\Services\ProductionTimesService::toTiempoKey((string) $process);
        $time = tiempoproduccion::query()->where('id_clase', '=', $class->id, 'and')->where('proceso', '=', $procKey, 'and')->first();
        $goal->t_estandar = ($time && is_numeric($time->tiempo)) ? (int) round((float) $time->tiempo) : 0;
        $goal->meta = $this->calculateGoal($goal->t_estandar, $hrsWorked) ?? 0; //Se calcula la meta.

        $goal->save();

        return $class; //Se retorna la clase.
    }

    /**
     * @param  mixed  $t_standard
     * @param  mixed  $hrsWorked
     */
    public function calculateGoal($t_standard, $hrsWorked) //Función para calcular la meta.
    {
        //Calculo de la meta.
        $time = $t_standard != 0 ? round(($hrsWorked / $t_standard)) : 0;

        return $time;
    }
}
