<?php

namespace App\Http\Controllers;

use App\Models\FormatoImpresion;
use App\Models\SystemLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FormatoController extends Controller
{
    private const STORAGE_DIR = 'DOCUMENTACION_GIS/FORMATOS';

    /**
     * Vista principal del módulo Formatos.
     * Acceso exclusivo: Master (1), Administrador (2) y Sistemas (10 / 0).
     */
    public function index()
    {
        $tableReady = Schema::hasTable('formatos_impresion') && Schema::hasTable('formato_campos');
        $formatosData = [];

        if ($tableReady) {
            $formatos = FormatoImpresion::with('campos')
                ->orderByRaw("CASE WHEN tipo_origen = 'plantilla' THEN 0 ELSE 1 END")
                ->orderBy('id', 'asc')
                ->get();

            foreach ($formatos as $formato) {
                $formatosData[] = $this->formatPayload($formato);
            }
        }

        $categoriasOptions = array_values(array_unique(array_filter(array_merge(
            FormatoImpresion::CATEGORIAS_SUGERIDAS,
            array_column($formatosData, 'categoria')
        ))));

        return view('formatos_views.index', [
            'tableReady'        => $tableReady,
            'formatosData'      => $formatosData,
            'categoriasOptions' => $categoriasOptions,
        ]);
    }

    /**
     * Alta de un nuevo formato PDF subido por el usuario.
     */
    public function store(Request $request): JsonResponse
    {
        if (! Schema::hasTable('formatos_impresion')) {
            return response()->json([
                'success' => false,
                'message' => 'La tabla formatos_impresion aún no ha sido creada.',
            ], 503);
        }

        $validator = Validator::make($request->all(), [
            'nombre'      => 'required|string|max:160',
            'codigo'      => 'nullable|string|max:50',
            'categoria'   => 'nullable|string|max:80',
            'descripcion' => 'nullable|string|max:300',
            'archivo'     => 'required|file|mimes:pdf|max:15360',
        ], [
            'nombre.required' => 'El nombre del formato es obligatorio.',
            'nombre.max'      => 'El nombre del formato no puede exceder 160 caracteres.',
            'codigo.max'      => 'El código no puede exceder 50 caracteres.',
            'categoria.max'   => 'La categoría no puede exceder 80 caracteres.',
            'descripcion.max' => 'La descripción no puede exceder 300 caracteres.',
            'archivo.required'=> 'Debes seleccionar un archivo PDF para registrar el formato.',
            'archivo.file'    => 'El archivo seleccionado no es válido.',
            'archivo.mimes'   => 'Solo se permiten archivos en formato PDF (.pdf).',
            'archivo.max'     => 'El archivo PDF no debe superar los 15 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = trim(strip_tags((string) $request->input('nombre')));
        $codigo = $this->cleanNullable($request->input('codigo'));
        $categoria = $this->cleanNullable($request->input('categoria')) ?? 'General';
        $descripcion = $this->cleanNullable($request->input('descripcion'));

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre del formato no puede estar vacío.',
            ], 422);
        }

        $storedFile = null;

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $storedFile = $this->storePdfFile($request->file('archivo'), $codigo ?: $nombre);

            $formato = FormatoImpresion::create([
                'nombre'         => $nombre,
                'codigo'         => $codigo,
                'categoria'      => $categoria,
                'descripcion'    => $descripcion,
                'tipo_origen'    => FormatoImpresion::TIPO_ARCHIVO,
                'vista_pdf'      => null,
                'orientacion'    => 'landscape',
                'archivo_path'   => $storedFile['path'],
                'archivo_nombre' => $storedFile['original_name'],
                'archivo_size'   => $storedFile['size'],
                'activo'         => true,
                'created_by'     => $user?->id,
                'updated_by'     => $user?->id,
            ]);

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Alta de Formato',
                'details'        => sprintf(
                    'Se registró el formato "%s"%s (Categoría: %s | Archivo: %s).',
                    $formato->nombre,
                    $formato->codigo ? " [{$formato->codigo}]" : '',
                    $formato->categoria,
                    $storedFile['original_name']
                ),
            ]);

            DB::commit();

            $formato->load('campos');

            return response()->json([
                'success' => true,
                'message' => "Formato \"{$formato->nombre}\" agregado correctamente.",
                'formato' => $this->formatPayload($formato),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($storedFile && Storage::disk('local')->exists($storedFile['path'])) {
                Storage::disk('local')->delete($storedFile['path']);
            }
            Log::error('Fallo al registrar nuevo formato PDF', [
                'user_id' => auth()->id(),
                'nombre'  => $nombre,
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el formato. Intente nuevamente.',
            ], 500);
        }
    }

    /**
     * Actualización de metadatos, campos editables dinámicos y/o reemplazo de archivo PDF.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $formato = FormatoImpresion::with('campos')->find($id);
        if (! $formato) {
            return response()->json([
                'success' => false,
                'message' => 'El formato solicitado no existe.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'              => 'required|string|max:160',
            'codigo'              => 'nullable|string|max:50',
            'categoria'           => 'nullable|string|max:80',
            'descripcion'         => 'nullable|string|max:300',
            'archivo'             => 'nullable|file|mimes:pdf|max:15360',
            'campos'              => 'nullable|array',
            'campos.*'            => 'nullable|string|max:255',
            'restaurar_plantilla' => 'nullable',
        ], [
            'nombre.required' => 'El nombre del formato es obligatorio.',
            'nombre.max'      => 'El nombre del formato no puede exceder 160 caracteres.',
            'codigo.max'      => 'El código no puede exceder 50 caracteres.',
            'categoria.max'   => 'La categoría no puede exceder 80 caracteres.',
            'descripcion.max' => 'La descripción no puede exceder 300 caracteres.',
            'archivo.file'    => 'El archivo seleccionado no es válido.',
            'archivo.mimes'   => 'Solo se permiten archivos en formato PDF (.pdf).',
            'archivo.max'     => 'El archivo PDF no debe superar los 15 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = trim(strip_tags((string) $request->input('nombre')));
        $codigo = $this->cleanNullable($request->input('codigo'));
        $categoria = $this->cleanNullable($request->input('categoria')) ?? 'General';
        $descripcion = $this->cleanNullable($request->input('descripcion'));
        $camposInput = $request->input('campos');
        $restaurarPlantilla = filter_var($request->input('restaurar_plantilla'), FILTER_VALIDATE_BOOLEAN);

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre del formato no puede estar vacío.',
            ], 422);
        }

        // Validar campos requeridos declarados en formato_campos
        if (is_array($camposInput) && $formato->campos->isNotEmpty()) {
            foreach ($formato->campos as $campo) {
                if (array_key_exists($campo->clave, $camposInput)) {
                    $val = trim(strip_tags((string) $camposInput[$campo->clave]));
                    if ($campo->requerido && $val === '') {
                        return response()->json([
                            'success' => false,
                            'message' => "El campo \"{$campo->etiqueta}\" es obligatorio.",
                        ], 422);
                    }
                }
            }
        }

        $storedFile = null;
        $oldFileToDelete = null;

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $changesLog = [];

            if ($formato->nombre !== $nombre) {
                $changesLog[] = "Nombre: \"{$formato->nombre}\" → \"{$nombre}\"";
            }

            // Actualizar campos dinámicos del formato
            if (is_array($camposInput) && $formato->campos->isNotEmpty()) {
                foreach ($formato->campos as $campo) {
                    if (! array_key_exists($campo->clave, $camposInput)) {
                        continue;
                    }
                    $newVal = $this->cleanNullable($camposInput[$campo->clave]);
                    $oldVal = $campo->valor;

                    if ($oldVal !== $newVal) {
                        $changesLog[] = sprintf(
                            '%s: "%s" → "%s"',
                            $campo->etiqueta,
                            $oldVal ?? '(vacío)',
                            $newVal ?? '(vacío)'
                        );
                        $campo->valor = $newVal;
                        $campo->save();
                    }

                    // Mantener sincronizado el código principal con el campo editable 'codigo'
                    if ($campo->clave === 'codigo' && $newVal !== null) {
                        $codigo = $newVal;
                    }
                }
            } elseif ($codigo !== $formato->codigo && $formato->campos->isNotEmpty()) {
                $codigoField = $formato->campos->firstWhere('clave', 'codigo');
                if ($codigoField && $codigoField->valor !== $codigo) {
                    $codigoField->valor = $codigo;
                    $codigoField->save();
                }
            }

            if ($formato->codigo !== $codigo) {
                $changesLog[] = sprintf('Código: "%s" → "%s"', $formato->codigo ?? '-', $codigo ?? '-');
            }
            if ($formato->categoria !== $categoria) {
                $changesLog[] = sprintf('Categoría: "%s" → "%s"', $formato->categoria ?? '-', $categoria);
            }

            $formato->nombre = $nombre;
            $formato->codigo = $codigo;
            $formato->categoria = $categoria;
            $formato->descripcion = $descripcion;
            $formato->updated_by = $user?->id;

            // Restaurar plantilla oficial DomPDF si el usuario lo solicitó
            if ($restaurarPlantilla && $formato->hasNativeTemplate()) {
                if (! empty($formato->archivo_path)) {
                    $oldFileToDelete = $formato->archivo_path;
                }
                $formato->archivo_path = null;
                $formato->archivo_nombre = null;
                $formato->archivo_size = null;
                $formato->tipo_origen = FormatoImpresion::TIPO_PLANTILLA;
                $changesLog[] = 'Se restauró la plantilla oficial editable';
            } elseif ($request->hasFile('archivo')) {
                $storedFile = $this->storePdfFile($request->file('archivo'), $codigo ?: $nombre);
                if (! empty($formato->archivo_path)) {
                    $oldFileToDelete = $formato->archivo_path;
                }
                $formato->archivo_path = $storedFile['path'];
                $formato->archivo_nombre = $storedFile['original_name'];
                $formato->archivo_size = $storedFile['size'];
                if (! $formato->hasNativeTemplate()) {
                    $formato->tipo_origen = FormatoImpresion::TIPO_ARCHIVO;
                }
                $changesLog[] = "PDF reemplazado por \"{$storedFile['original_name']}\"";
            }

            $formato->save();

            $resumenCambios = ! empty($changesLog) ? implode(' | ', $changesLog) : 'Sin cambios relevantes';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Edición de Formato',
                'details'        => sprintf(
                    'Se actualizó el formato "%s"%s: %s.',
                    $formato->nombre,
                    $formato->codigo ? " [{$formato->codigo}]" : '',
                    $resumenCambios
                ),
            ]);

            DB::commit();

            if ($oldFileToDelete && Storage::disk('local')->exists($oldFileToDelete)) {
                Storage::disk('local')->delete($oldFileToDelete);
            }

            $formato->load('campos');

            return response()->json([
                'success' => true,
                'message' => "Formato \"{$formato->nombre}\" actualizado correctamente.",
                'formato' => $this->formatPayload($formato),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($storedFile && Storage::disk('local')->exists($storedFile['path'])) {
                Storage::disk('local')->delete($storedFile['path']);
            }
            Log::error('Fallo al actualizar formato', [
                'user_id'    => auth()->id(),
                'formato_id' => $id,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el formato. Intente nuevamente.',
            ], 500);
        }
    }

    /**
     * Activar o desactivar un formato.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $formato = FormatoImpresion::with('campos')->find($id);
        if (! $formato) {
            return response()->json([
                'success' => false,
                'message' => 'El formato solicitado no existe.',
            ], 404);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $formato->activo = ! $formato->activo;
            $formato->updated_by = $user?->id;
            $formato->save();

            $accion = $formato->activo ? 'Activación de Formato' : 'Desactivación de Formato';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => $accion,
                'details'        => sprintf(
                    'El formato "%s"%s pasó a estado %s.',
                    $formato->nombre,
                    $formato->codigo ? " [{$formato->codigo}]" : '',
                    $formato->activo ? 'ACTIVO' : 'INACTIVO'
                ),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $formato->activo
                    ? "Formato \"{$formato->nombre}\" reactivado."
                    : "Formato \"{$formato->nombre}\" desactivado.",
                'formato' => $this->formatPayload($formato),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al cambiar estado de formato', [
                'user_id'    => auth()->id(),
                'formato_id' => $id,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cambiar el estado del formato.',
            ], 500);
        }
    }

    /**
     * Eliminación lógica de un formato (SoftDelete) y limpieza del PDF subido si aplica.
     */
    public function destroy(int $id): JsonResponse
    {
        $formato = FormatoImpresion::find($id);
        if (! $formato) {
            return response()->json([
                'success' => false,
                'message' => 'El formato solicitado no existe.',
            ], 404);
        }

        $fileToDelete = $formato->archivo_path;

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $nombre = $formato->nombre;
            $codigo = $formato->codigo;

            $formato->updated_by = $user?->id;
            $formato->save();
            $formato->delete();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Eliminación de Formato',
                'details'        => sprintf(
                    'Se eliminó el formato "%s"%s del catálogo.',
                    $nombre,
                    $codigo ? " [{$codigo}]" : ''
                ),
            ]);

            DB::commit();

            if ($fileToDelete && Storage::disk('local')->exists($fileToDelete)) {
                Storage::disk('local')->delete($fileToDelete);
            }

            return response()->json([
                'success' => true,
                'message' => "Formato \"{$nombre}\" eliminado correctamente.",
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al eliminar formato', [
                'user_id'    => auth()->id(),
                'formato_id' => $id,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al eliminar el formato.',
            ], 500);
        }
    }

    /**
     * Sirve el PDF del formato (inline para visor/impresión o attachment si ?download=1).
     */
    public function serve(Request $request, int $id)
    {
        $formato = FormatoImpresion::with('campos')->find($id);
        if (! $formato) {
            abort(404, 'Formato no encontrado.');
        }

        $download = $request->boolean('download');
        $baseSlug = Str::slug(trim(($formato->codigo ? $formato->codigo . '_' : '') . $formato->nombre), '_') ?: 'formato_' . $formato->id;
        $downloadFilename = $baseSlug . '.pdf';

        // 1. Si tiene archivo PDF subido en Storage, servir ese archivo
        if ($formato->usesUploadedPdf()) {
            $disk = Storage::disk('local');
            if (! $disk->exists($formato->archivo_path)) {
                abort(404, 'El archivo PDF asociado no se encuentra en el servidor.');
            }

            $fullPath = $disk->path($formato->archivo_path);
            $disposition = $download ? 'attachment' : 'inline';

            return response()->file($fullPath, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$downloadFilename}\"",
                'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        // 2. Si es plantilla nativa DomPDF, renderizar con los valores actuales de formato_campos
        if ($formato->hasNativeTemplate()) {
            $campos = $formato->getCamposMap();
            $orientacion = in_array($formato->orientacion, ['portrait', 'landscape'], true)
                ? $formato->orientacion
                : 'landscape';

            $pdf = Pdf::setOptions([
                'enable_javascript' => false,
                'enable_remote'     => false,
                'chroot'            => [public_path(), storage_path()],
                'default_font'      => 'helvetica',
                'dpi'               => 96,
            ])->loadView($formato->vista_pdf, [
                'formato' => $formato,
                'campos'  => $campos,
            ])->setPaper('letter', $orientacion);

            $content = $pdf->output();
            $disposition = $download ? 'attachment' : 'inline';

            return response($content, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$downloadFilename}\"",
                'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        abort(404, 'Este formato no tiene un PDF ni una plantilla configurada.');
    }

    /**
     * Genera al vuelo un PDF de la plantilla oficial rellenado con los datos capturados por el usuario.
     */
    public function generateFilled(Request $request, int $id)
    {
        $formato = FormatoImpresion::with('campos')->find($id);
        if (! $formato || ! $formato->hasNativeTemplate()) {
            return response()->json([
                'success' => false,
                'message' => 'Este formato no cuenta con una plantilla rellenable.',
            ], 404);
        }

        $plantillaKey = $this->resolvePlantillaKey($formato->vista_pdf);
        $rawDatos = $request->input('datos', []);
        if (is_string($rawDatos)) {
            $decoded = json_decode($rawDatos, true);
            $rawDatos = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($rawDatos)) {
            $rawDatos = [];
        }

        $accion = strtolower(trim((string) $request->input('accion', 'preview')));
        $download = $request->boolean('download');
        $datosSanitizados = [];
        $resumenAuditoria = '';

        if ($plantillaKey === 'requisicion_interna') {
            $folio = $this->cleanText($rawDatos['folio'] ?? '', 60);
            $filasRaw = is_array($rawDatos['filas'] ?? null) ? array_slice($rawDatos['filas'], 0, 18) : [];
            $filasClean = [];

            foreach ($filasRaw as $fila) {
                if (! is_array($fila)) {
                    continue;
                }
                $prio = strtoupper($this->cleanText($fila['prioridad'] ?? '', 5));
                if (! in_array($prio, ['URG', 'ORD'], true)) {
                    $prio = '';
                }
                $rowClean = [
                    'fecha'              => $this->cleanText($fila['fecha'] ?? '', 25),
                    'cantidad'           => $this->cleanText($fila['cantidad'] ?? '', 20),
                    'uds'                => $this->cleanText($fila['uds'] ?? '', 20),
                    'descripcion'        => $this->cleanText($fila['descripcion'] ?? '', 180),
                    'prioridad'          => $prio,
                    'area_solicitante'   => $this->cleanText($fila['area_solicitante'] ?? '', 60),
                    'nombre_solicitante' => $this->cleanText($fila['nombre_solicitante'] ?? '', 80),
                    'autoriza'           => $this->cleanText($fila['autoriza'] ?? '', 80),
                    'recibe_proveedor'   => $this->cleanText($fila['recibe_proveedor'] ?? '', 80),
                ];
                $hasAny = implode('', $rowClean) !== '';
                if ($hasAny) {
                    $filasClean[] = $rowClean;
                }
            }

            $datosSanitizados = [
                'folio' => $folio,
                'filas' => $filasClean,
            ];
            $resumenAuditoria = sprintf(
                'Folio: %s | Partidas capturadas: %d',
                $folio !== '' ? $folio : '(en blanco)',
                count($filasClean)
            );
        } elseif ($plantillaKey === 'vale_consumo') {
            $valesRaw = is_array($rawDatos['vales'] ?? null) ? array_slice($rawDatos['vales'], 0, 4) : [];
            $valesClean = [];
            $valesConDatos = 0;

            for ($idx = 0; $idx < 4; $idx++) {
                $v = is_array($valesRaw[$idx] ?? null) ? $valesRaw[$idx] : [];
                $areasRaw = is_array($v['areas'] ?? null) ? $v['areas'] : [];
                $partidasRaw = is_array($v['partidas'] ?? null) ? array_slice($v['partidas'], 0, 7) : [];
                $partidasClean = [];

                foreach ($partidasRaw as $p) {
                    if (! is_array($p)) {
                        continue;
                    }
                    $itemClean = [
                        'cantidad'           => $this->cleanText($p['cantidad'] ?? '', 20),
                        'descripcion'        => $this->cleanText($p['descripcion'] ?? '', 140),
                        'codigo'             => $this->cleanText($p['codigo'] ?? '', 40),
                        'a_cambio'           => strtoupper($this->cleanText($p['a_cambio'] ?? '', 10)),
                        'estado_herramienta' => $this->cleanText($p['estado_herramienta'] ?? '', 80),
                    ];
                    if (implode('', $itemClean) !== '') {
                        $partidasClean[] = $itemClean;
                    }
                }

                $valeClean = [
                    'fecha'         => $this->cleanText($v['fecha'] ?? '', 30),
                    'ot'            => $this->cleanText($v['ot'] ?? '', 40),
                    'operacion'     => $this->cleanText($v['operacion'] ?? '', 60),
                    'folio'         => $this->cleanText($v['folio'] ?? '', 40),
                    'maquina'       => $this->cleanText($v['maquina'] ?? '', 60),
                    'areas'         => [
                        'maquinados_tec' => ! empty($areasRaw['maquinados_tec']),
                        'maquinados_mex' => ! empty($areasRaw['maquinados_mex']),
                        'acabados_mex'   => ! empty($areasRaw['acabados_mex']),
                    ],
                    'partidas'      => $partidasClean,
                    'observaciones' => $this->cleanText($v['observaciones'] ?? '', 240),
                    'solicitante'   => $this->cleanText($v['solicitante'] ?? '', 80),
                    'supervisor'    => $this->cleanText($v['supervisor'] ?? '', 80),
                ];

                $tieneAlgo = $valeClean['fecha'] !== ''
                    || $valeClean['ot'] !== ''
                    || $valeClean['operacion'] !== ''
                    || $valeClean['folio'] !== ''
                    || $valeClean['maquina'] !== ''
                    || $valeClean['observaciones'] !== ''
                    || $valeClean['solicitante'] !== ''
                    || $valeClean['supervisor'] !== ''
                    || ! empty($valeClean['partidas'])
                    || in_array(true, $valeClean['areas'], true);

                if ($tieneAlgo) {
                    $valesConDatos++;
                }

                $valesClean[] = $valeClean;
            }

            $datosSanitizados = [
                'vales' => $valesClean,
            ];
            $resumenAuditoria = sprintf('Vales llenados en hoja: %d de 4', $valesConDatos);
        }

        try {
            $campos = $formato->getCamposMap();
            $orientacion = in_array($formato->orientacion, ['portrait', 'landscape'], true)
                ? $formato->orientacion
                : 'landscape';

            $pdf = Pdf::setOptions([
                'enable_javascript' => false,
                'enable_remote'     => false,
                'chroot'            => [public_path(), storage_path()],
                'default_font'      => 'helvetica',
                'dpi'               => 96,
            ])->loadView($formato->vista_pdf, [
                'formato' => $formato,
                'campos'  => $campos,
                'datos'   => $datosSanitizados,
            ])->setPaper('letter', $orientacion);

            $content = $pdf->output();

            if ($accion === 'imprimir') {
                $user = auth()->user();
                SystemLog::create([
                    'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                    'action'         => 'Impresión de Formato',
                    'details'        => sprintf(
                        'Se generó e imprimió el formato "%s"%s (%s).',
                        $formato->nombre,
                        $formato->codigo ? " [{$formato->codigo}]" : '',
                        $resumenAuditoria
                    ),
                ]);
            }

            $baseSlug = Str::slug(trim(($formato->codigo ? $formato->codigo . '_' : '') . $formato->nombre), '_') ?: 'formato_' . $formato->id;
            $filename = $baseSlug . '_' . date('Ymd_His') . '.pdf';
            $disposition = $download ? 'attachment' : 'inline';

            return response($content, 200, [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
                'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        } catch (\Throwable $e) {
            Log::error('Fallo al generar PDF rellenado de formato', [
                'user_id'    => auth()->id(),
                'formato_id' => $id,
                'error'      => $e->getMessage(),
                'trace'      => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al generar el PDF con los datos capturados.',
            ], 500);
        }
    }

    // =========================================================================
    // HELPERS PRIVADOS
    // =========================================================================

    private function formatPayload(FormatoImpresion $formato): array
    {
        $usesUploaded = $formato->usesUploadedPdf();
        $hasTemplate = $formato->hasNativeTemplate();
        $versionStamp = $formato->updated_at ? $formato->updated_at->timestamp : time();

        return [
            'id'                  => $formato->id,
            'nombre'              => $formato->nombre,
            'codigo'              => $formato->codigo,
            'categoria'           => $formato->categoria ?: 'General',
            'descripcion'         => $formato->descripcion,
            'tipo_origen'         => $usesUploaded ? FormatoImpresion::TIPO_ARCHIVO : $formato->tipo_origen,
            'has_native_template' => $hasTemplate,
            'plantilla_key'       => $hasTemplate ? $this->resolvePlantillaKey($formato->vista_pdf) : null,
            'uses_uploaded_pdf'   => $usesUploaded,
            'orientacion'         => $formato->orientacion ?: 'landscape',
            'archivo_nombre'      => $formato->archivo_nombre,
            'archivo_size'        => $formato->archivo_size,
            'archivo_size_label'  => $this->formatBytes($formato->archivo_size),
            'activo'              => (bool) $formato->activo,
            'updated_at_label'    => $formato->updated_at ? $formato->updated_at->format('d/m/Y H:i') : '-',
            'pdf_url'             => route('formatos.pdf', ['id' => $formato->id]) . '?v=' . $versionStamp,
            'download_url'        => route('formatos.pdf', ['id' => $formato->id, 'download' => 1]) . '&v=' . $versionStamp,
            'campos'              => $formato->campos->map(function ($campo) {
                return [
                    'id'          => $campo->id,
                    'clave'       => $campo->clave,
                    'etiqueta'    => $campo->etiqueta,
                    'valor'       => $campo->valor ?? '',
                    'tipo_input'  => $campo->tipo_input ?: 'text',
                    'placeholder' => $campo->placeholder ?? '',
                    'requerido'   => (bool) $campo->requerido,
                    'orden'       => (int) $campo->orden,
                ];
            })->values()->all(),
        ];
    }

    private function storePdfFile(UploadedFile $file, string $prefixLabel): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists(self::STORAGE_DIR)) {
            $disk->makeDirectory(self::STORAGE_DIR);
        }

        $originalName = $this->sanitizeOriginalFilename($file->getClientOriginalName());
        $slugPrefix = Str::slug(Str::limit($prefixLabel, 40, ''), '_') ?: 'formato';
        $uniqueName = $slugPrefix . '_' . date('Ymd_His') . '_' . Str::lower(Str::random(6)) . '.pdf';

        $storedPath = $file->storeAs(self::STORAGE_DIR, $uniqueName, 'local');
        $normalizedPath = str_replace('\\', '/', $storedPath);

        return [
            'path'          => $normalizedPath,
            'original_name' => $originalName,
            'size'          => (int) ($file->getSize() ?: 0),
        ];
    }

    private function sanitizeOriginalFilename(string $name): string
    {
        $name = str_replace(['\\', '/'], '', $name);
        $name = preg_replace('/\.\.+/', '.', $name);
        $name = trim(strip_tags($name));

        return $name !== '' ? $name : 'formato.pdf';
    }

    private function cleanNullable($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = trim(strip_tags((string) $value));

        return $clean === '' ? null : $clean;
    }

    private function cleanText($value, int $maxLength = 255): string
    {
        if ($value === null) {
            return '';
        }
        $clean = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $value)));

        return Str::limit($clean, $maxLength, '');
    }

    private function resolvePlantillaKey(?string $vistaPdf): ?string
    {
        if ($vistaPdf === 'pdf.formatos.requisicion_interna') {
            return 'requisicion_interna';
        }
        if ($vistaPdf === 'pdf.formatos.vale_consumo') {
            return 'vale_consumo';
        }

        return null;
    }

    private function formatBytes(?int $bytes): ?string
    {
        if (! $bytes || $bytes <= 0) {
            return null;
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }

        return number_format(max(1, $bytes / 1024), 0) . ' KB';
    }
}
