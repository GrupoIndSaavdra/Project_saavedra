<?php

namespace App\Http\Controllers;

use App\Models\FormatoImpresion;
use App\Models\SystemLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FormatoController extends Controller
{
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
                ->where('tipo_origen', '=', FormatoImpresion::TIPO_PLANTILLA, 'and')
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
     * Actualización de metadatos y campos editables del encabezado oficial del formato.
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
            'nombre'      => 'required|string|max:160',
            'codigo'      => 'nullable|string|max:50',
            'categoria'   => 'nullable|string|max:80',
            'descripcion' => 'nullable|string|max:300',
            'campos'      => 'nullable|array',
            'campos.*'    => 'nullable|string|max:255',
        ], [
            'nombre.required' => 'El nombre del formato es obligatorio.',
            'nombre.max'      => 'El nombre del formato no puede exceder 160 caracteres.',
            'codigo.max'      => 'El código no puede exceder 50 caracteres.',
            'categoria.max'   => 'La categoría no puede exceder 80 caracteres.',
            'descripcion.max' => 'La descripción no puede exceder 300 caracteres.',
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

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $changesLog = [];

            if ($formato->nombre !== $nombre) {
                $changesLog[] = "Nombre: \"{$formato->nombre}\" → \"{$nombre}\"";
            }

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
            $formato->save();

            $resumenCambios = ! empty($changesLog) ? implode(' | ', $changesLog) : 'Sin cambios relevantes';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Edición de Formato',
                'details'        => sprintf(
                    'Se actualizó el encabezado del formato "%s"%s: %s.',
                    $formato->nombre,
                    $formato->codigo ? " [{$formato->codigo}]" : '',
                    $resumenCambios
                ),
            ]);

            DB::commit();

            $formato->load('campos');

            return response()->json([
                'success' => true,
                'message' => "Formato \"{$formato->nombre}\" actualizado correctamente.",
                'formato' => $this->formatPayload($formato),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al actualizar encabezado de formato', [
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
     * Sirve el PDF en blanco de la plantilla oficial (inline para visor/impresión o attachment si ?download=1).
     */
    public function serve(Request $request, int $id)
    {
        $formato = FormatoImpresion::with('campos')->find($id);
        if (! $formato || ! $formato->hasNativeTemplate()) {
            abort(404, 'Formato no encontrado.');
        }

        $download = $request->boolean('download');
        $baseSlug = Str::slug(trim(($formato->codigo ? $formato->codigo . '_' : '') . $formato->nombre), '_') ?: 'formato_' . $formato->id;
        $downloadFilename = $baseSlug . '.pdf';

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
        [$datosSanitizados, $resumenAuditoria] = $this->sanitizeFilledData($plantillaKey, $rawDatos);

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

    private function sanitizeFilledData(?string $plantillaKey, array $rawDatos): array
    {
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
                if (implode('', $rowClean) !== '') {
                    $filasClean[] = $rowClean;
                }
            }

            return [
                ['folio' => $folio, 'filas' => $filasClean],
                sprintf('Folio: %s | Partidas: %d', $folio !== '' ? $folio : '(en blanco)', count($filasClean)),
            ];
        }

        if ($plantillaKey === 'vale_consumo') {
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

                $tieneAlgo = $valeClean['fecha'] !== '' || $valeClean['ot'] !== '' || $valeClean['operacion'] !== ''
                    || $valeClean['folio'] !== '' || $valeClean['maquina'] !== '' || $valeClean['observaciones'] !== ''
                    || $valeClean['solicitante'] !== '' || $valeClean['supervisor'] !== ''
                    || ! empty($valeClean['partidas']) || in_array(true, $valeClean['areas'], true);

                if ($tieneAlgo) {
                    $valesConDatos++;
                }

                $valesClean[] = $valeClean;
            }

            return [
                ['vales' => $valesClean],
                sprintf('Vales llenados en hoja: %d de 4', $valesConDatos),
            ];
        }

        if ($plantillaKey === 'salida_material') {
            $fecha = $this->cleanText($rawDatos['fecha'] ?? '', 30);
            $folio = $this->cleanText($rawDatos['folio'] ?? '', 40);
            $filasRaw = is_array($rawDatos['filas'] ?? null) ? array_slice($rawDatos['filas'], 0, 7) : [];
            $filasClean = [];

            foreach ($filasRaw as $f) {
                if (! is_array($f)) {
                    continue;
                }
                $row = [
                    'cantidad'      => $this->cleanText($f['cantidad'] ?? '', 20),
                    'unidad'        => $this->cleanText($f['unidad'] ?? '', 20),
                    'pieza'         => $this->cleanText($f['pieza'] ?? '', 50),
                    'proveedor'     => $this->cleanText($f['proveedor'] ?? '', 80),
                    'moldura'       => $this->cleanText($f['moldura'] ?? '', 120),
                    'ot'            => $this->cleanText($f['ot'] ?? '', 30),
                    'observaciones' => $this->cleanText($f['observaciones'] ?? '', 140),
                ];
                if (implode('', $row) !== '') {
                    $filasClean[] = $row;
                }
            }

            $firmasRaw = is_array($rawDatos['firmas'] ?? null) ? $rawDatos['firmas'] : [];
            $firmasClean = [
                'c_calidad'  => $this->cleanText($firmasRaw['c_calidad'] ?? '', 60),
                'envia'      => $this->cleanText($firmasRaw['envia'] ?? '', 60),
                'transporta' => $this->cleanText($firmasRaw['transporta'] ?? '', 60),
                'recibe'     => $this->cleanText($firmasRaw['recibe'] ?? '', 60),
            ];

            return [
                ['fecha' => $fecha, 'folio' => $folio, 'filas' => $filasClean, 'firmas' => $firmasClean],
                sprintf('Folio: %s | Partidas: %d', $folio !== '' ? $folio : '(en blanco)', count($filasClean)),
            ];
        }

        if ($plantillaKey === 'control_tiempo_extra') {
            $bloquesRaw = is_array($rawDatos['formatos'] ?? null) ? array_slice($rawDatos['formatos'], 0, 2) : [];
            $bloquesClean = [];
            $conDatos = 0;

            for ($idx = 0; $idx < 2; $idx++) {
                $b = is_array($bloquesRaw[$idx] ?? null) ? $bloquesRaw[$idx] : [];
                $filasRaw = is_array($b['filas'] ?? null) ? array_slice($b['filas'], 0, 9) : [];
                $filasClean = [];

                for ($r = 0; $r < 9; $r++) {
                    $rowRaw = is_array($filasRaw[$r] ?? null) ? $filasRaw[$r] : [];
                    $filasClean[] = [
                        'trabajador'   => $this->cleanText($rowRaw['trabajador'] ?? '', 80),
                        'hora_entrada' => $this->cleanText($rowRaw['hora_entrada'] ?? '', 20),
                        'hora_salida'  => $this->cleanText($rowRaw['hora_salida'] ?? '', 20),
                        'horas_extras' => $this->cleanText($rowRaw['horas_extras'] ?? '', 15),
                        'motivo'       => $this->cleanText($rowRaw['motivo'] ?? '', 160),
                        'no_maqs'      => $this->cleanText($rowRaw['no_maqs'] ?? '', 20),
                    ];
                }

                $firmasRaw = is_array($b['firmas'] ?? null) ? $b['firmas'] : [];
                $blkClean = [
                    'fecha'       => $this->cleanText($b['fecha'] ?? '', 30),
                    'no_semana'   => $this->cleanText($b['no_semana'] ?? '', 15),
                    'total_horas' => $this->cleanText($b['total_horas'] ?? '', 15),
                    'filas'       => $filasClean,
                    'firmas'      => [
                        'jefe_area'  => $this->cleanText($firmasRaw['jefe_area'] ?? '', 60),
                        'supervisor' => $this->cleanText($firmasRaw['supervisor'] ?? '', 60),
                        'gerencia'   => $this->cleanText($firmasRaw['gerencia'] ?? '', 60),
                    ],
                ];

                $hasRows = collect($filasClean)->contains(fn ($x) => implode('', $x) !== '');
                if ($blkClean['fecha'] !== '' || $blkClean['no_semana'] !== '' || $blkClean['total_horas'] !== '' || $hasRows) {
                    $conDatos++;
                }

                $bloquesClean[] = $blkClean;
            }

            return [
                ['formatos' => $bloquesClean],
                sprintf('Formatos llenados en hoja: %d de 2', $conDatos),
            ];
        }

        if ($plantillaKey === 'rechazo_material') {
            $bloquesRaw = is_array($rawDatos['formatos'] ?? null) ? array_slice($rawDatos['formatos'], 0, 2) : [];
            $bloquesClean = [];
            $conDatos = 0;

            for ($idx = 0; $idx < 2; $idx++) {
                $b = is_array($bloquesRaw[$idx] ?? null) ? $bloquesRaw[$idx] : [];
                $filasRaw = is_array($b['filas'] ?? null) ? array_slice($b['filas'], 0, 6) : [];
                $filasClean = [];

                foreach ($filasRaw as $rowRaw) {
                    if (! is_array($rowRaw)) {
                        continue;
                    }
                    $row = [
                        'cant_recibida'  => $this->cleanText($rowRaw['cant_recibida'] ?? '', 20),
                        'cant_rechazada' => $this->cleanText($rowRaw['cant_rechazada'] ?? '', 20),
                        'pieza'          => $this->cleanText($rowRaw['pieza'] ?? '', 50),
                        'motivo'         => $this->cleanText($rowRaw['motivo'] ?? '', 150),
                        'reposicion'     => $this->cleanText($rowRaw['reposicion'] ?? '', 20),
                        'operacion'      => $this->cleanText($rowRaw['operacion'] ?? '', 90),
                    ];
                    if (implode('', $row) !== '') {
                        $filasClean[] = $row;
                    }
                }

                $firmasRaw = is_array($b['firmas'] ?? null) ? $b['firmas'] : [];
                $blkClean = [
                    'proveedor' => $this->cleanText($b['proveedor'] ?? '', 100),
                    'folio'     => $this->cleanText($b['folio'] ?? '', 40),
                    'factura'   => $this->cleanText($b['factura'] ?? '', 60),
                    'ot'        => $this->cleanText($b['ot'] ?? '', 40),
                    'fecha'     => $this->cleanText($b['fecha'] ?? '', 30),
                    'moldura'   => $this->cleanText($b['moldura'] ?? '', 120),
                    'filas'     => $filasClean,
                    'firmas'    => [
                        'valida'   => $this->cleanText($firmasRaw['valida'] ?? '', 60),
                        'autorizo' => $this->cleanText($firmasRaw['autorizo'] ?? '', 60),
                        'recibio'  => $this->cleanText($firmasRaw['recibio'] ?? '', 60),
                        'entrega'  => $this->cleanText($firmasRaw['entrega'] ?? '', 60),
                    ],
                ];

                if ($blkClean['proveedor'] !== '' || $blkClean['folio'] !== '' || $blkClean['ot'] !== '' || $blkClean['moldura'] !== '' || ! empty($filasClean)) {
                    $conDatos++;
                }

                $bloquesClean[] = $blkClean;
            }

            return [
                ['formatos' => $bloquesClean],
                sprintf('Formatos llenados en hoja: %d de 2', $conDatos),
            ];
        }

        if ($plantillaKey === 'reporte_diario_reparaciones') {
            $bloquesRaw = is_array($rawDatos['reportes'] ?? null) ? array_slice($rawDatos['reportes'], 0, 2) : [];
            $bloquesClean = [];
            $conDatos = 0;

            for ($idx = 0; $idx < 2; $idx++) {
                $b = is_array($bloquesRaw[$idx] ?? null) ? $bloquesRaw[$idx] : [];
                $tiposRaw = is_array($b['tipos'] ?? null) ? $b['tipos'] : [];
                $filasRaw = is_array($b['filas'] ?? null) ? array_slice($b['filas'], 0, 5) : [];
                $filasClean = [];

                foreach ($filasRaw as $rowRaw) {
                    if (! is_array($rowRaw)) {
                        continue;
                    }
                    $row = [
                        'no_pieza'       => $this->cleanText($rowRaw['no_pieza'] ?? '', 25),
                        'peso_pieza'     => $this->cleanText($rowRaw['peso_pieza'] ?? '', 25),
                        'peso_juego'     => $this->cleanText($rowRaw['peso_juego'] ?? '', 25),
                        'temperatura'    => $this->cleanText($rowRaw['temperatura'] ?? '', 30),
                        'tiempo_total'   => $this->cleanText($rowRaw['tiempo_total'] ?? '', 25),
                        'tipo_soldadura' => $this->cleanText($rowRaw['tipo_soldadura'] ?? '', 50),
                        'parte_reparada' => $this->cleanText($rowRaw['parte_reparada'] ?? '', 90),
                        'observaciones'  => $this->cleanText($rowRaw['observaciones'] ?? '', 120),
                    ];
                    if (implode('', $row) !== '') {
                        $filasClean[] = $row;
                    }
                }

                $tiposClean = [
                    'corona'    => ! empty($tiposRaw['corona']),
                    'molde'     => ! empty($tiposRaw['molde']),
                    'bombillo'  => ! empty($tiposRaw['bombillo']),
                    'obturador' => ! empty($tiposRaw['obturador']),
                    'fondo'     => ! empty($tiposRaw['fondo']),
                ];

                $blkClean = [
                    'fecha'            => $this->cleanText($b['fecha'] ?? '', 30),
                    'moldura'          => $this->cleanText($b['moldura'] ?? '', 100),
                    'ot'               => $this->cleanText($b['ot'] ?? '', 40),
                    'operador'         => $this->cleanText($b['operador'] ?? '', 90),
                    'tipos'            => $tiposClean,
                    'otro_especifique' => $this->cleanText($b['otro_especifique'] ?? '', 60),
                    'filas'            => $filasClean,
                    'autoriza'         => $this->cleanText($b['autoriza'] ?? '', 80),
                ];

                if ($blkClean['fecha'] !== '' || $blkClean['moldura'] !== '' || $blkClean['ot'] !== '' || $blkClean['operador'] !== '' || ! empty($filasClean) || in_array(true, $tiposClean, true)) {
                    $conDatos++;
                }

                $bloquesClean[] = $blkClean;
            }

            return [
                ['reportes' => $bloquesClean],
                sprintf('Reportes llenados en hoja: %d de 2', $conDatos),
            ];
        }

        return [[], 'Generación estándar'];
    }

    private function formatPayload(FormatoImpresion $formato): array
    {
        $hasTemplate = $formato->hasNativeTemplate();
        $versionStamp = $formato->updated_at ? $formato->updated_at->timestamp : time();

        return [
            'id'                  => $formato->id,
            'nombre'              => $formato->nombre,
            'codigo'              => $formato->codigo,
            'categoria'           => $formato->categoria ?: 'General',
            'descripcion'         => $formato->descripcion,
            'tipo_origen'         => FormatoImpresion::TIPO_PLANTILLA,
            'has_native_template' => $hasTemplate,
            'plantilla_key'       => $hasTemplate ? $this->resolvePlantillaKey($formato->vista_pdf) : null,
            'orientacion'         => $formato->orientacion ?: 'landscape',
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
        $map = [
            'pdf.formatos.requisicion_interna'         => 'requisicion_interna',
            'pdf.formatos.vale_consumo'                => 'vale_consumo',
            'pdf.formatos.salida_material'             => 'salida_material',
            'pdf.formatos.control_tiempo_extra'        => 'control_tiempo_extra',
            'pdf.formatos.rechazo_material'            => 'rechazo_material',
            'pdf.formatos.reporte_diario_reparaciones' => 'reporte_diario_reparaciones',
        ];

        return $map[$vistaPdf] ?? null;
    }
}
