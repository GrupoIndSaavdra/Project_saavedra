<?php

namespace App\Http\Controllers;

use App\Models\Clase;
use App\Models\RDimensional;
use App\Models\RDimensionalMedida;
use App\Models\RDimensionalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Controlador para la vista "Reporte Dimensional" (Calidad).
 * Gestiona la selección de OT, el registro de cotas dimensionales
 * y la carga de archivos Excel de máquina de medición.
 *
 * Perfiles con acceso:
 *   1 = Administrador (lectura + escritura)
 *   3 = Master        (lectura + escritura)
 *   4 = Calidad       (lectura + escritura)
 */
class InspeccionDimensionalController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Vista principal: selector de OT y listado de reportes dimensionales registrados
     */
    public function index(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        return redirect()->route('calidad.inspeccion_visual.index', $request->query());
    }

    /**
     * Vista de detalle / formulario de reporte dimensional para una OT y Clase específicas
     */
    public function show(Request $request, string $ot, string $clase)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $clase = urldecode($clase);

        $otData = DB::table('orden_trabajo as ot')
            ->join('molduras as m', 'm.id', '=', 'ot.id_moldura')
            ->where('ot.id', $ot)
            ->select('ot.*', 'm.nombre as nombre_moldura')
            ->first();

        if (! $otData) {
            return redirect()->route('calidad.inspeccion_dimensional.index')
                ->with('error', "La Orden de Trabajo #{$ot} no existe.");
        }

        // Buscar información de la clase en tabla clases
        $claseData = Clase::where('id_ot', $ot)->where('nombre', $clase)->first();

        $pedido = $claseData ? (int) $claseData->pedido : (int) ($otData->cantidad ?? 0);
        $totalPiezas = $claseData ? (int) $claseData->piezas : $pedido;
        if ($totalPiezas <= 0) {
            $totalPiezas = $pedido;
        }
        $consignacion = ($totalPiezas > $pedido) ? ($totalPiezas - $pedido) : 0;

        // Cliente fallback
        $cliente = $otData->cliente;
        if (empty($cliente) || $cliente === 'Sin cliente') {
            $clienteFallback = DB::table('orden_trabajo')
                ->where('id_moldura', $otData->id_moldura)
                ->whereNotNull('cliente')
                ->where('cliente', '!=', '')
                ->value('cliente');
            $cliente = $clienteFallback ?: '—';
        }

        // Cargar o crear el reporte dimensional
        $codigoFormatoActual = RDimensional::resolverCodigoFormato($clase);

        $reporte = RDimensional::firstOrCreate(
            [
                'ot_id' => $ot,
                'clase' => $clase,
            ],
            [
                'nombre_moldura' => $otData->nombre_moldura ?? 'Sin moldura',
                'cliente' => $cliente,
                'moldura_numero' => null,
                'codigo_formato' => $codigoFormatoActual,
                'nivel_revision' => 0,
                'fecha_elaboracion' => now()->toDateString(),
                'fecha_revision' => now()->toDateString(),
                'fecha_aprobacion' => now()->toDateString(),
                'cantidad_pedido' => $pedido,
                'cantidad_consignacion' => $consignacion,
                'cantidad_inspeccionada' => 0,
                'porcentaje_inspeccion' => 0,
                'inspector_id' => RDimensional::esPerfilCalidad(auth()->user()) ? auth()->id() : null,
                'observaciones' => null,
                'estado' => 'en_proceso',
            ]
        );

        // Sincronizar cantidades y código de formato oficial si cambiaron
        if ($reporte->cantidad_pedido !== $pedido || $reporte->cantidad_consignacion !== $consignacion || $reporte->codigo_formato !== $codigoFormatoActual) {
            $reporte->cantidad_pedido = $pedido;
            $reporte->cantidad_consignacion = $consignacion;
            $reporte->codigo_formato = $codigoFormatoActual;
            $reporte->save();
        }

        // Calcular regla de muestreo con base en el total con consignación (informativo)
        $rangoMuestreo = RDimensional::calcularRangoMuestreo($totalPiezas);
        $totalFilasRequeridas = $rangoMuestreo['max'] ?: 1;

        // Si el reporte no tiene medidas registradas, crear 1 fila inicial por defecto
        if ($reporte->medidas()->count() === 0) {
            RDimensionalMedida::create([
                'r_dimensional_id' => $reporte->id,
                'numero_pieza' => '1',
            ]);
        }

        $medidas = $reporte->medidas()->get();
        $parametrosCatalogo = $reporte->parametros_resueltos;
        $parametrosActivos = $reporte->parametros_activos;
        $camposRequeridos = array_column($parametrosActivos, 'key');

        // Calcular cuántas piezas están completamente llenas según los parámetros seleccionados
        $piezasCompletas = $medidas->filter(function ($m) use ($camposRequeridos) {
            return self::isMedidaCompleta($m, $camposRequeridos);
        })->count();

        $porcentajeActual = $totalPiezas > 0 ? round(($piezasCompletas / $totalPiezas) * 100, 1) : 0;
        if ($reporte->cantidad_inspeccionada !== $piezasCompletas || $reporte->porcentaje_inspeccion !== (float) $porcentajeActual) {
            $reporte->cantidad_inspeccionada = $piezasCompletas;
            $reporte->porcentaje_inspeccion = $porcentajeActual;
            $reporte->save();
        }

        $pdfs = $reporte->pdfs()->with('creador')->get();
        $diagramaInfo = $reporte->diagrama_info;

        return view('calidad.inspeccion_dimensional.show', compact(
            'otData',
            'clase',
            'reporte',
            'medidas',
            'rangoMuestreo',
            'pedido',
            'consignacion',
            'totalPiezas',
            'totalFilasRequeridas',
            'piezasCompletas',
            'pdfs',
            'parametrosCatalogo',
            'parametrosActivos',
            'diagramaInfo'
        ));
    }

    /**
     * Verificar si una fila de medidas tiene todos los parámetros seleccionados (requeridos) llenos.
     *
     * @param  mixed  $m
     * @param  array<int, string>|null  $camposRequeridos
     */
    public static function isMedidaCompleta($m, ?array $camposRequeridos = null): bool
    {
        $campos = $camposRequeridos !== null
            ? $camposRequeridos
            : ['c1', 'c2', 'cuello', 'e', 'd', 'f1', 'a_total', 'f', 'altura', 'altura_2', 'al_cuello'];

        if (empty($campos)) {
            return false;
        }

        foreach ($campos as $campo) {
            $val = is_object($m) ? ($m->{$campo} ?? null) : (is_array($m) ? ($m[$campo] ?? null) : null);
            if ($val === null && is_object($m) && is_array($m->datos_extra ?? null)) {
                $val = $m->datos_extra[$campo] ?? null;
            }
            if (is_null($val) || trim((string) $val) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Autoguardado de celdas en la tabla de medidas (AJAX)
     */
    public function autosaveMedida(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'medida_id' => 'required|integer|exists:r_dimensional_medidas,id',
            'campo' => 'required|string|max:50',
            'valor' => 'nullable|string|max:100',
        ]);

        try {
            $medida = RDimensionalMedida::where('r_dimensional_id', $request->reporte_id)
                ->findOrFail($request->medida_id);

            $campo = $request->campo;
            $valor = ($request->valor !== null && trim((string) $request->valor) !== '') ? $request->valor : null;

            $camposValidos = [
                'numero_pieza',
                'c1', 'c2', 'cuello', 'e', 'd', 'f1', 'a_total', 'f', 'altura', 'altura_2', 'al_cuello',
                'observaciones',
                'c', 'altu_1', 'talon', 'b', 'b1', 'b2', 'k', 'l', 'f2', 'e1', 'e2', 'g1', 'g2', 'w', 'o', 'a', 'volumen',
            ];
            if (in_array($campo, $camposValidos, true)) {
                $medida->{$campo} = $valor;
                $medida->save();
            } else {
                $extra = $medida->datos_extra ?: [];
                $extra[$campo] = $valor;
                $medida->datos_extra = $extra;
                $medida->save();
            }

            // Recalcular cuántas piezas están completamente llenas según parámetros activos
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $camposRequeridos = array_column($reporte->parametros_activos, 'key');
            $medidas = $reporte->medidas()->get();
            $totalPiezas = max(1, (int) $reporte->cantidad_pedido + (int) $reporte->cantidad_consignacion);

            $piezasCompletas = $medidas->filter(function ($m) use ($camposRequeridos) {
                return self::isMedidaCompleta($m, $camposRequeridos);
            })->count();

            $porcentajeActual = round(($piezasCompletas / $totalPiezas) * 100, 1);
            $reporte->cantidad_inspeccionada = $piezasCompletas;
            $reporte->porcentaje_inspeccion = $porcentajeActual;
            $reporte->save();

            $filaCompleta = self::isMedidaCompleta($medida, $camposRequeridos);

            return response()->json([
                'success' => true,
                'message' => 'Guardado',
                'medida_id' => $medida->id,
                'fila_completa' => $filaCompleta,
                'piezas_completas' => $piezasCompletas,
                'total_requeridas' => $medidas->count(),
                'porcentaje_inspeccion' => $porcentajeActual,
            ]);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][autosaveMedida] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al guardar la cota'], 500);
        }
    }

    /**
     * Guardar especificaciones nominales o tolerancias de la cabecera de la tabla (AJAX)
     */
    public function updateNominalTolerancia(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'tipo' => 'required|in:nominal,tolerancia,tolerancia_mas,tolerancia_menos',
            'cota' => 'required|string|max:50',
            'valor' => 'nullable|string|max:100',
        ]);

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $tipo = (string) $request->tipo;
            $cota = (string) $request->cota;
            $valor = $request->valor !== null ? trim((string) $request->valor) : '';
            $valorLimpio = $valor !== '' ? $valor : null;

            if ($tipo === 'nominal') {
                $current = is_array($reporte->valores_nominales) ? $reporte->valores_nominales : [];
                $current[$cota] = $valorLimpio;
                $reporte->valores_nominales = $current;
            } elseif ($tipo === 'tolerancia_mas' || $tipo === 'tolerancia_menos') {
                $current = is_array($reporte->tolerancias) ? $reporte->tolerancias : [];
                $par = $reporte->getToleranciaPar($cota);
                $side = $tipo === 'tolerancia_mas' ? 'mas' : 'menos';
                $par[$side] = $valorLimpio ?? '';
                if ($par['mas'] === '' && $par['menos'] === '') {
                    $current[$cota] = null;
                } else {
                    $current[$cota] = [
                        'mas' => $par['mas'] !== '' ? $par['mas'] : null,
                        'menos' => $par['menos'] !== '' ? $par['menos'] : null,
                    ];
                }
                $reporte->tolerancias = $current;
            } else {
                $current = is_array($reporte->tolerancias) ? $reporte->tolerancias : [];
                $current[$cota] = $valorLimpio;
                $reporte->tolerancias = $current;
            }
            $reporte->save();

            return response()->json([
                'success' => true,
                'message' => 'Especificación guardada',
                'tolerancias' => $reporte->tolerancias ?: [],
            ]);
        } catch (\Throwable $e) {
            Log::error('[RDimensional][updateNominalTolerancia] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al guardar especificación'], 500);
        }
    }

    /**
     * Actualizar checklist y nombres de parámetros requeridos del reporte (AJAX).
     * Los parámetros no seleccionados se guardan como NULL en r_dimensional_medidas y en especificaciones.
     */
    public function updateParametros(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'parametros' => 'required|array|min:1',
            'parametros.*.key' => 'required|string|max:50',
            'parametros.*.label' => 'nullable|string|max:40',
            'parametros.*.active' => 'required|boolean',
        ]);

        $reporte = RDimensional::findOrFail($request->reporte_id);
        $catalogo = RDimensional::catalogoParametros($reporte->clase);
        $catalogoByKey = [];
        foreach ($catalogo as $item) {
            $catalogoByKey[$item['key']] = $item;
        }

        $inputMap = [];
        foreach ($request->input('parametros', []) as $entry) {
            $key = (string) ($entry['key'] ?? '');
            if (isset($catalogoByKey[$key])) {
                $inputMap[$key] = $entry;
            }
        }

        $configFinal = [];
        $activosKeys = [];
        $inactivosKeys = [];

        foreach ($catalogo as $item) {
            $key = $item['key'];
            $entry = $inputMap[$key] ?? null;
            $active = $entry !== null ? (bool) $entry['active'] : false;
            $rawLabel = $entry !== null ? trim((string) ($entry['label'] ?? '')) : '';
            $label = $rawLabel !== '' ? $rawLabel : $item['label'];

            $configFinal[] = [
                'key' => $key,
                'label' => $label,
                'active' => $active,
            ];

            if ($active) {
                $activosKeys[] = $key;
            } else {
                $inactivosKeys[] = $key;
            }
        }

        if (empty($activosKeys)) {
            return response()->json([
                'success' => false,
                'error' => 'Debes seleccionar al menos un parámetro para la tabla.',
            ], 422);
        }

        $columnasFisicas = RDimensional::columnasFisicasMedidas();
        $inactivosFisicos = array_values(array_intersect($inactivosKeys, $columnasFisicas));
        $inactivosExtra = array_values(array_diff($inactivosKeys, $columnasFisicas));

        DB::beginTransaction();
        try {
            $reporte->parametros_config = $configFinal;

            // Limpiar a NULL en nominales/tolerancias los parámetros no seleccionados
            $nominales = is_array($reporte->valores_nominales) ? $reporte->valores_nominales : [];
            $tolerancias = is_array($reporte->tolerancias) ? $reporte->tolerancias : [];
            foreach ($inactivosKeys as $key) {
                $nominales[$key] = null;
                $tolerancias[$key] = null;
            }
            $reporte->valores_nominales = $nominales;
            $reporte->tolerancias = $tolerancias;

            // Poner en NULL las columnas físicas de parámetros no seleccionados
            if (! empty($inactivosFisicos)) {
                $nullPayload = array_fill_keys($inactivosFisicos, null);
                RDimensionalMedida::where('r_dimensional_id', '=', $reporte->id, 'and')
                    ->update($nullPayload);
            }

            // Poner en NULL en datos_extra los parámetros del diagrama no seleccionados
            if (! empty($inactivosExtra)) {
                $medidasExtra = RDimensionalMedida::where('r_dimensional_id', '=', $reporte->id, 'and')->get();
                foreach ($medidasExtra as $medRow) {
                    $extra = is_array($medRow->datos_extra) ? $medRow->datos_extra : [];
                    $changed = false;
                    foreach ($inactivosExtra as $ek) {
                        if (array_key_exists($ek, $extra) && $extra[$ek] !== null) {
                            $extra[$ek] = null;
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        $medRow->datos_extra = $extra;
                        $medRow->save();
                    }
                }
            }

            // Recalcular completitud usando únicamente los parámetros seleccionados
            $medidas = $reporte->medidas()->get();
            $totalPiezas = max(1, (int) $reporte->cantidad_pedido + (int) $reporte->cantidad_consignacion);
            $filasCompletas = [];
            $piezasCompletas = 0;

            foreach ($medidas as $m) {
                $completa = self::isMedidaCompleta($m, $activosKeys);
                $filasCompletas[(string) $m->id] = $completa;
                if ($completa) {
                    $piezasCompletas++;
                }
            }

            $porcentajeActual = round(($piezasCompletas / $totalPiezas) * 100, 1);
            $reporte->cantidad_inspeccionada = $piezasCompletas;
            $reporte->porcentaje_inspeccion = $porcentajeActual;
            $reporte->save();

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Parámetros actualizados correctamente.',
                'parametros_catalogo' => $reporte->parametros_resueltos,
                'parametros_activos' => $reporte->parametros_activos,
                'valores_nominales' => $reporte->valores_nominales ?: [],
                'tolerancias' => $reporte->tolerancias ?: [],
                'medidas' => $medidas->values(),
                'filas_completas' => $filasCompletas,
                'piezas_completas' => $piezasCompletas,
                'porcentaje_inspeccion' => $porcentajeActual,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[RDimensional][updateParametros] Error.', [
                'user_id' => auth()->id(),
                'reporte_id' => $request->reporte_id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'error' => 'Error al actualizar los parámetros.'], 500);
        }
    }

    /**
     * Agregar una nueva fila de medición a solicitud del usuario (AJAX)
     */
    public function addRow(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'numero_pieza' => 'nullable|string|max:50',
        ]);

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $claseData = Clase::where('id_ot', $reporte->ot_id)->where('nombre', $reporte->clase)->first();
            $otData = DB::table('orden_trabajo')->where('id', $reporte->ot_id)->first();
            $pedido = $claseData ? (int) $claseData->pedido : (int) ($otData->cantidad ?? 0);
            $totalPiezas = $claseData ? (int) $claseData->piezas : $pedido;
            if ($totalPiezas <= 0) {
                $totalPiezas = $pedido;
            }

            $currentCount = $reporte->medidas()->count();
            if ($totalPiezas > 0 && $currentCount >= $totalPiezas) {
                return response()->json([
                    'success' => false,
                    'error' => "Se ha alcanzado el límite máximo de {$totalPiezas} piezas para este lote (incluyendo consignación).",
                ], 422);
            }

            $existingNumbers = $reporte->medidas()->pluck('numero_pieza')->map(fn ($v) => (int) $v)->filter()->values()->toArray();
            $requestedNum = $request->numero_pieza ? (int) $request->numero_pieza : null;
            if ($requestedNum && ! in_array($requestedNum, $existingNumbers)) {
                $numeroPieza = (string) $requestedNum;
            } else {
                $next = 1;
                while (in_array($next, $existingNumbers)) {
                    $next++;
                }
                $numeroPieza = (string) $next;
            }

            $medida = RDimensionalMedida::create([
                'r_dimensional_id' => $reporte->id,
                'numero_pieza' => $numeroPieza,
            ]);

            $medidas = $reporte->medidas()->get();
            $camposRequeridos = array_column($reporte->parametros_activos, 'key');
            $totalPiezas = max(1, (int) $reporte->cantidad_pedido + (int) $reporte->cantidad_consignacion);
            $piezasCompletas = $medidas->filter(function ($m) use ($camposRequeridos) {
                return self::isMedidaCompleta($m, $camposRequeridos);
            })->count();

            $porcentajeActual = round(($piezasCompletas / $totalPiezas) * 100, 1);
            $reporte->cantidad_inspeccionada = $piezasCompletas;
            $reporte->porcentaje_inspeccion = $porcentajeActual;
            $reporte->save();

            return response()->json([
                'success' => true,
                'message' => 'Fila agregada',
                'medida' => $medida,
                'cantidad_inspeccionada' => $piezasCompletas,
                'porcentaje_inspeccion' => $porcentajeActual,
            ]);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][addRow] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al agregar fila'], 500);
        }
    }

    /**
     * Eliminar una fila de medición (AJAX)
     */
    public function deleteRow(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'medida_id' => 'required|integer|exists:r_dimensional_medidas,id',
        ]);

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            RDimensionalMedida::where('r_dimensional_id', $reporte->id)
                ->where('id', $request->medida_id)
                ->delete();

            $medidas = $reporte->medidas()->get();
            $camposRequeridos = array_column($reporte->parametros_activos, 'key');
            $totalPiezas = max(1, (int) $reporte->cantidad_pedido + (int) $reporte->cantidad_consignacion);
            $piezasCompletas = $medidas->filter(function ($m) use ($camposRequeridos) {
                return self::isMedidaCompleta($m, $camposRequeridos);
            })->count();

            $porcentajeActual = round(($piezasCompletas / $totalPiezas) * 100, 1);
            $reporte->cantidad_inspeccionada = $piezasCompletas;
            $reporte->porcentaje_inspeccion = $porcentajeActual;
            $reporte->save();

            return response()->json([
                'success' => true,
                'message' => 'Fila eliminada',
                'cantidad_inspeccionada' => $piezasCompletas,
                'porcentaje_inspeccion' => $porcentajeActual,
            ]);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][deleteRow] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al eliminar fila'], 500);
        }
    }

    /**
     * Subir archivo adjunto (PDF / Excel de máquina de medición) (AJAX) - Hasta 4 archivos
     */
    public function uploadExcel(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'archivo_excel' => 'required|file|mimes:pdf,xlsx,xls,csv,txt|max:30720',
        ]);

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $archivos = $reporte->archivos_list;

            if (count($archivos) >= 4) {
                return response()->json(['error' => 'Has alcanzado el límite máximo de 4 archivos adjuntos para este reporte.'], 422);
            }

            $file = $request->file('archivo_excel');
            $nombreOriginal = $file->getClientOriginalName();
            $safeOt = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reporte->ot_id);
            $safeClase = preg_replace('/[^A-Za-z0-9_\-]/', '_', $reporte->clase);
            $fecha = now()->format('Ymd_His');
            $extension = $file->getClientOriginalExtension();

            $nextId = count($archivos) > 0 ? (max(array_column($archivos, 'id')) + 1) : 1;

            $folder = "DOCUMENTACION_GIS/REPORTES_DIMENSIONALES/OT_{$safeOt}/{$safeClase}";
            $filename = "Reporte_Dimensional_OT_{$safeOt}_{$safeClase}_{$fecha}_{$nextId}.{$extension}";
            $rutaCompleta = "{$folder}/{$filename}";

            // Guardar en Storage local
            Storage::disk('local')->put($rutaCompleta, file_get_contents($file->getRealPath()));

            $user = auth()->user();
            $primerNombre = $user ? explode(' ', trim($user->nombre))[0] : 'Usuario';
            $primerApellido = $user ? trim($user->a_paterno ?? '') : '';
            $subidoPor = trim("{$primerNombre} {$primerApellido}") ?: ($user->nombre ?? 'Usuario');

            $nuevoArchivo = [
                'id' => $nextId,
                'nombre' => $nombreOriginal,
                'ruta' => $rutaCompleta,
                'fecha' => now()->format('d/m/Y H:i'),
                'usuario' => $subidoPor,
            ];

            $archivos[] = $nuevoArchivo;

            // Actualizar registro en BD
            $reporte->archivo_excel_ruta = json_encode(array_values($archivos), JSON_UNESCAPED_UNICODE);
            $reporte->archivo_excel_nombre = json_encode(array_column($archivos, 'nombre'), JSON_UNESCAPED_UNICODE);
            $reporte->save();

            $token = md5($reporte->id.'_'.config('app.key'));
            $archivosFormat = array_map(function ($a) use ($reporte, $token) {
                $ext = strtolower(pathinfo($a['nombre'] ?? '', PATHINFO_EXTENSION));
                $isExcel = in_array($ext, ['xlsx', 'xls', 'csv']);
                $openUrl = url("/calidad/inspeccion-dimensional/open-file/{$reporte->id}?file_id={$a['id']}&token={$token}");
                $viewUrl = route('calidad.inspeccion_dimensional.view_excel', ['id' => $reporte->id, 'file_id' => $a['id']]);
                $downloadUrl = route('calidad.inspeccion_dimensional.download_excel', ['id' => $reporte->id, 'file_id' => $a['id']]);

                return array_merge($a, [
                    'usuario' => $a['usuario'] ?? '',
                    'is_excel' => $isExcel,
                    'open_url' => $openUrl,
                    'view_url' => $viewUrl,
                    'download_url' => $downloadUrl,
                ]);
            }, $reporte->archivos_list);

            return response()->json([
                'success' => true,
                'message' => 'Archivo adjunto guardado correctamente.',
                'archivos' => $archivosFormat,
                'total' => count($archivosFormat),
            ]);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][uploadExcel] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al subir el archivo adjunto'], 500);
        }
    }

    /**
     * Abrir directamente en la aplicación Microsoft Excel de escritorio o visor
     */
    public function openFile(Request $request, int $id)
    {
        $token = $request->query('token');
        $expectedToken = md5($id.'_'.config('app.key'));

        if (! $request->hasValidSignature() && ! auth()->check() && $token !== $expectedToken) {
            abort(403, 'Enlace no válido o expirado.');
        }

        $reporte = RDimensional::findOrFail($id);
        $archivos = $reporte->archivos_list;

        if (empty($archivos)) {
            abort(404, 'No hay archivos adjuntos en este reporte.');
        }

        $fileId = $request->query('file_id');
        $archivoTarget = null;

        if ($fileId !== null && $fileId !== '') {
            foreach ($archivos as $a) {
                if ((string) $a['id'] === (string) $fileId) {
                    $archivoTarget = $a;
                    break;
                }
            }
        } else {
            $archivoTarget = $archivos[0];
        }

        if (! $archivoTarget || empty($archivoTarget['ruta']) || ! Storage::disk('local')->exists($archivoTarget['ruta'])) {
            abort(404, 'El archivo adjunto no existe en el servidor.');
        }

        $fullPath = Storage::disk('local')->path($archivoTarget['ruta']);
        $nombre = $archivoTarget['nombre'] ?? basename($fullPath);
        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
        ];
        $contentType = $mimeTypes[$extension] ?? (Storage::disk('local')->mimeType($archivoTarget['ruta']) ?: 'application/octet-stream');

        return response()->file($fullPath, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
            'Accept-Ranges' => 'bytes',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * Ver/Abrir archivo adjunto (PDF / Excel) en el navegador o aplicación
     */
    public function viewExcel(Request $request, int $id)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $reporte = RDimensional::findOrFail($id);
        $archivos = $reporte->archivos_list;

        if (empty($archivos)) {
            abort(404, 'No hay archivos adjuntos en este reporte.');
        }

        $fileId = $request->query('file_id');
        $archivoTarget = null;

        if ($fileId !== null && $fileId !== '') {
            foreach ($archivos as $a) {
                if ((string) $a['id'] === (string) $fileId) {
                    $archivoTarget = $a;
                    break;
                }
            }
        } else {
            $archivoTarget = $archivos[0];
        }

        if (! $archivoTarget || empty($archivoTarget['ruta']) || ! Storage::disk('local')->exists($archivoTarget['ruta'])) {
            abort(404, 'El archivo adjunto no existe en el servidor.');
        }

        $fullPath = Storage::disk('local')->path($archivoTarget['ruta']);
        $nombre = $archivoTarget['nombre'] ?? basename($fullPath);
        $extension = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));

        $mimeTypes = [
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
        ];
        $contentType = $mimeTypes[$extension] ?? (Storage::disk('local')->mimeType($archivoTarget['ruta']) ?: 'application/octet-stream');

        return response()->file($fullPath, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'inline; filename="'.$nombre.'"',
        ]);
    }

    /**
     * Descargar el archivo adjunto (PDF / Excel)
     */
    public function downloadExcel(Request $request, int $id)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $reporte = RDimensional::findOrFail($id);
        $archivos = $reporte->archivos_list;

        if (empty($archivos)) {
            abort(404, 'No hay archivos adjuntos en este reporte.');
        }

        $fileId = $request->query('file_id');
        $archivoTarget = null;

        if ($fileId !== null && $fileId !== '') {
            foreach ($archivos as $a) {
                if ((string) $a['id'] === (string) $fileId) {
                    $archivoTarget = $a;
                    break;
                }
            }
        } else {
            $archivoTarget = $archivos[0];
        }

        if (! $archivoTarget || empty($archivoTarget['ruta']) || ! Storage::disk('local')->exists($archivoTarget['ruta'])) {
            abort(404, 'El archivo adjunto no existe en el servidor.');
        }

        return Storage::disk('local')->download($archivoTarget['ruta'], $archivoTarget['nombre'] ?? 'Reporte_Dimensional_Adjunto');
    }

    /**
     * Eliminar archivo adjunto con clave maestra CALIDAD2026 (AJAX)
     */
    public function deleteExcel(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'clave_maestra' => 'required|string',
            'file_id' => 'nullable',
        ]);

        if (trim($request->clave_maestra) !== 'CALIDAD2026') {
            return response()->json(['error' => 'Clave maestra incorrecta. No tienes autorización para eliminar este archivo.'], 403);
        }

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $archivos = $reporte->archivos_list;
            $fileId = $request->file_id;

            if (empty($archivos)) {
                return response()->json(['error' => 'No hay archivos para eliminar'], 404);
            }

            if ($fileId !== null && $fileId !== '') {
                $nuevosArchivos = [];
                $encontrado = false;
                foreach ($archivos as $a) {
                    if ((string) $a['id'] === (string) $fileId) {
                        $encontrado = true;
                        if (! empty($a['ruta']) && Storage::disk('local')->exists($a['ruta'])) {
                            Storage::disk('local')->delete($a['ruta']);
                        }
                    } else {
                        $nuevosArchivos[] = $a;
                    }
                }
                if (! $encontrado) {
                    return response()->json(['error' => 'Archivo no encontrado'], 404);
                }
                $archivos = $nuevosArchivos;
            } else {
                foreach ($archivos as $a) {
                    if (! empty($a['ruta']) && Storage::disk('local')->exists($a['ruta'])) {
                        Storage::disk('local')->delete($a['ruta']);
                    }
                }
                $archivos = [];
            }

            if (empty($archivos)) {
                $reporte->archivo_excel_ruta = null;
                $reporte->archivo_excel_nombre = null;
            } else {
                $reporte->archivo_excel_ruta = json_encode(array_values($archivos), JSON_UNESCAPED_UNICODE);
                $reporte->archivo_excel_nombre = json_encode(array_column($archivos, 'nombre'), JSON_UNESCAPED_UNICODE);
            }
            $reporte->save();

            return response()->json([
                'success' => true,
                'message' => 'Archivo eliminado correctamente.',
                'archivos' => $reporte->archivos_list,
                'total' => count($reporte->archivos_list),
            ]);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][deleteExcel] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al eliminar archivo'], 500);
        }
    }

    /**
     * Actualizar datos del encabezado (AJAX)
     */
    public function updateHeader(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'campo' => 'required|in:observaciones,estado',
            'valor' => 'nullable|string|max:500',
        ]);

        try {
            $reporte = RDimensional::findOrFail($request->reporte_id);
            $reporte->{$request->campo} = $request->valor;
            $reporte->save();

            return response()->json(['success' => true, 'message' => 'Encabezado actualizado']);

        } catch (\Throwable $e) {
            Log::error('[RDimensional][updateHeader] Error.', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Error al actualizar encabezado'], 500);
        }
    }

    /**
     * Generar y guardar el PDF oficial en el historial (DomPDF)
     */
    public function generatePdf(Request $request, int|string $id)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $reporte = RDimensional::with(['medidas', 'inspector'])->findOrFail($id);
        $otData = DB::table('orden_trabajo as ot')
            ->join('molduras as m', 'm.id', '=', 'ot.id_moldura')
            ->where('ot.id', $reporte->ot_id)
            ->select('ot.*', 'm.nombre as nombre_moldura')
            ->first();

        $claseData = Clase::where('id_ot', $reporte->ot_id)->where('nombre', $reporte->clase)->first();
        $pedido = $claseData ? (int) $claseData->pedido : (int) ($otData->cantidad ?? 0);
        $totalPiezas = $claseData ? (int) $claseData->piezas : $pedido;
        if ($totalPiezas <= 0) {
            $totalPiezas = $pedido;
        }
        $consignacion = ($totalPiezas > $pedido) ? ($totalPiezas - $pedido) : 0;

        $medidas = $reporte->medidas()->orderBy('numero_pieza')->get();
        $parametrosActivos = $reporte->parametros_activos;
        $camposRequeridos = array_column($parametrosActivos, 'key');

        // Validar que todos los parámetros activos (seleccionados) tengan tolerancias + y - capturadas
        $toleranciasFaltantes = [];
        foreach ($parametrosActivos as $param) {
            $par = $reporte->getToleranciaPar($param['key']);
            $lados = [];
            if ($par['mas'] === '') {
                $lados[] = '+';
            }
            if ($par['menos'] === '') {
                $lados[] = '-';
            }
            if (! empty($lados)) {
                $toleranciasFaltantes[] = $param['label'].' ('.implode(', ', $lados).')';
            }
        }

        if (! empty($toleranciasFaltantes)) {
            $msg = 'Completa las tolerancias (+ y -) obligatorias antes de generar el PDF: '.implode(', ', $toleranciasFaltantes).'.';
            if ($request->wantsJson() || $request->ajax() || $request->header('Accept') === 'application/json') {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'missing_tolerancias' => $toleranciasFaltantes,
                ], 422);
            }

            return back()->with('error', $msg);
        }

        // Calcular cuántas piezas están completamente llenas (todos los parámetros seleccionados con valor)
        $piezasCompletas = $medidas->filter(function ($m) use ($camposRequeridos) {
            return self::isMedidaCompleta($m, $camposRequeridos);
        })->count();

        $porcentajeActual = $totalPiezas > 0 ? round(($piezasCompletas / $totalPiezas) * 100, 1) : 0;

        $logoPath = public_path('images/logos/lg_saavedra.png');
        $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : '';

        $diagramaInfo = $reporte->diagrama_info;
        $esMolde = ($diagramaInfo['type'] === 'molde');
        $diagramaBase64 = '';
        if (! empty($diagramaInfo['has_diagram']) && ! empty($diagramaInfo['image_rel'])) {
            $diagramaPath = public_path($diagramaInfo['image_rel']);
            if (file_exists($diagramaPath)) {
                $extImg = strtolower(pathinfo($diagramaPath, PATHINFO_EXTENSION));
                $mimeImg = $extImg === 'png' ? 'image/png' : 'image/jpeg';
                $diagramaBase64 = 'data:'.$mimeImg.';base64,'.base64_encode(file_get_contents($diagramaPath));
            }
        }

        // Determinar inspector según la cuenta que genera el PDF:
        // - Calidad (perfil 8): sella con su nombre completo y actualiza inspector_id.
        // - Master u otro perfil: sella como "Inspector de Calidad" para firma manual (inspector_id = null).
        $usuarioActual = auth()->user();
        $esCalidad = RDimensional::esPerfilCalidad($usuarioActual);
        $inspectorNombrePdf = RDimensional::resolverNombreInspectorParaUsuario($usuarioActual);
        $reporte->inspector_id = $esCalidad ? $usuarioActual->id : null;
        $reporte->codigo_formato = $diagramaInfo['codigo_formato'] ?? RDimensional::resolverCodigoFormato($reporte->clase);
        $reporte->save();

        // Calcular versión incremental
        $siguienteVersion = RDimensionalPdf::where('r_dimensional_id', $id)->count() + 1;

        $pdf = Pdf::loadView('calidad.inspeccion_dimensional.pdf', compact(
            'reporte', 'otData', 'claseData', 'pedido', 'totalPiezas', 'consignacion', 'medidas', 'parametrosActivos', 'diagramaInfo', 'logoBase64', 'diagramaBase64', 'esMolde', 'piezasCompletas', 'porcentajeActual', 'siguienteVersion', 'inspectorNombrePdf'
        ));

        $pdf->setPaper('letter', 'landscape');
        $pdf->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', true)
            ->setOption('defaultFont', 'DejaVu Sans');

        // Sanitizar nombres de archivo y carpetas para almacenamiento
        $fechaStr = Carbon::now()->format('Y-m-d');
        $otNum = trim((string) $reporte->ot_id);
        $otNombreOriginal = trim((string) ($otData->nombre_moldura ?? $otData->nombre_pieza ?? ''));
        $otNombreSeguro = preg_replace('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/', '_', $otNombreOriginal);
        $claseSeguro = preg_replace('/[\\\\\\/\\:\\*\\?\\"\\<\\>\\|]/', '_', trim($reporte->clase));

        if (empty($otNombreSeguro)) {
            $folderName = "OT {$otNum}";
            $filePrefix = "OT_{$otNum}";
        } else {
            $folderName = trim("OT {$otNum} - {$otNombreSeguro}");
            $filePrefix = "OT_{$otNum}-{$otNombreSeguro}";
        }

        $nombreArchivo = "Reporte_Dimensional-{$filePrefix}-{$claseSeguro}-{$fechaStr}-V{$siguienteVersion}.pdf";
        $baseFolder = "DOCUMENTACION_GIS/REPORTES_DIMENSIONALES/{$folderName}/{$claseSeguro}";
        $rutaCompleta = "{$baseFolder}/{$nombreArchivo}";

        // Guardar archivo en disco
        Storage::disk('local')->put($rutaCompleta, $pdf->output());

        // Guardar registro en base de datos
        $pdfRecord = RDimensionalPdf::create([
            'r_dimensional_id' => $id,
            'version' => $siguienteVersion,
            'nombre_archivo' => $nombreArchivo,
            'ruta' => $rutaCompleta,
            'creado_por' => auth()->id(),
        ]);

        $creadorNombre = auth()->user() ? trim((auth()->user()->nombre ?? '').' '.(auth()->user()->a_paterno ?? '')) : 'Sistema';

        if ($request->wantsJson() || $request->ajax() || $request->header('Accept') === 'application/json') {
            return response()->json([
                'success' => true,
                'pdf_id' => $pdfRecord->id,
                'pdf' => [
                    'id' => $pdfRecord->id,
                    'version' => $pdfRecord->version,
                    'nombre_archivo' => $pdfRecord->nombre_archivo,
                    'creador_nombre' => $creadorNombre ?: 'Sistema',
                    'fecha' => $pdfRecord->created_at ? $pdfRecord->created_at->format('d/m/Y H:i A') : now()->format('d/m/Y H:i A'),
                    'view_url' => route('calidad.inspeccion_dimensional.pdf.view', [$id, $pdfRecord->id]),
                    'download_url' => route('calidad.inspeccion_dimensional.pdf.download', [$id, $pdfRecord->id]),
                ],
                'message' => 'PDF generado y guardado correctamente en el historial.',
            ]);
        }

        return Storage::disk('local')->download($pdfRecord->ruta, $pdfRecord->nombre_archivo);
    }

    /**
     * Descargar un PDF específico del historial
     */
    public function downloadPdf(int|string $id, int|string $pdf_id)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $pdfRecord = RDimensionalPdf::where('r_dimensional_id', $id)->findOrFail($pdf_id);

        if (! Storage::disk('local')->exists($pdfRecord->ruta)) {
            abort(404, 'El archivo PDF no existe en el servidor.');
        }

        return Storage::disk('local')->download($pdfRecord->ruta, $pdfRecord->nombre_archivo);
    }

    /**
     * Visualizar un PDF específico del historial en el navegador
     */
    public function viewPdf(int|string $id, int|string $pdf_id)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            abort(403, 'No tienes permisos para acceder a esta sección.');
        }

        $pdfRecord = RDimensionalPdf::where('r_dimensional_id', $id)->findOrFail($pdf_id);

        if (! Storage::disk('local')->exists($pdfRecord->ruta)) {
            abort(404, 'El archivo PDF no existe en el servidor.');
        }

        $path = Storage::disk('local')->path($pdfRecord->ruta);

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdfRecord->nombre_archivo.'"',
        ]);
    }

    /**
     * Eliminar un PDF del historial con clave maestra CALIDAD2026 (AJAX)
     */
    public function deletePdf(Request $request)
    {
        if (! in_array((string) auth()->user()->perfil, ['1', '2', '3', '4', '6', '8', '10', '0'], true)) {
            return response()->json(['error' => 'Sin permisos'], 403);
        }

        $request->validate([
            'reporte_id' => 'required|integer|exists:r_dimensionales,id',
            'pdf_id' => 'required|integer|exists:r_dimensionales_pdfs,id',
            'clave_maestra' => 'required|string',
        ]);

        if (trim($request->clave_maestra) !== 'CALIDAD2026') {
            return response()->json([
                'success' => false,
                'message' => 'Clave maestra incorrecta. No se tienen privilegios para eliminar este formato PDF.',
            ], 403);
        }

        try {
            $pdfRecord = RDimensionalPdf::where('r_dimensional_id', $request->reporte_id)
                ->findOrFail($request->pdf_id);

            if (Storage::disk('local')->exists($pdfRecord->ruta)) {
                Storage::disk('local')->delete($pdfRecord->ruta);
            }

            $pdfRecord->delete();

            return response()->json([
                'success' => true,
                'message' => 'Formato PDF eliminado correctamente del historial.',
            ]);
        } catch (\Exception $e) {
            Log::error('Error al eliminar PDF dimensional: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Error al eliminar el archivo PDF: '.$e->getMessage()
                    : 'Error al eliminar el archivo PDF.',
            ], 500);
        }
    }
}
