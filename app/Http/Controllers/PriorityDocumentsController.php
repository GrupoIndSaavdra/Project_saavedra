<?php

namespace App\Http\Controllers;

use App\Models\CertificadoFundicionOt;
use App\Models\Clase;
use App\Models\DibujoFileLog;
use App\Models\FundicionFileLog;
use App\Models\LiberacionModeloFundicion;
use App\Models\Orden_trabajo;
use App\Models\ParcialidadOt;
use App\Models\Pieza;
use App\Models\PreOrdenFundicion;
use App\Models\Procesos;
use App\Models\RDimensional;
use App\Models\RDimensionalPdf;
use App\Models\RemisionOt;
use App\Models\RInternoSalida;
use App\Models\RInternoSalidaPdf;
use App\Models\RVisual;
use App\Models\RVisualPdf;
use App\Models\ScarModelo;
use App\Models\TratamientoTermico;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class PriorityDocumentsController extends Controller
{
    private const DRAWINGS = [
        'maquinados' => ['DOCUMENTACION_GIS/DIBUJOS_MAQUINADOS', 'DIBUJOS_GIS'],
        'fundicion' => ['DOCUMENTACION_GIS/DIBUJOS_FUNDICION', 'FUNDICION_GIS'],
    ];

    private const ALLOWED_SIGNED_ROOTS = [
        'DOCUMENTACION_GIS/DIBUJOS_MAQUINADOS',
        'DOCUMENTACION_GIS/DIBUJOS_FUNDICION',
        'DIBUJOS_GIS',
        'FUNDICION_GIS',
        'DOCUMENTACION_GIS/ALMACEN_FUNDICION',
        'DOCUMENTACION_GIS/CALIDAD_FUNDICION',
        'DOCUMENTACION_GIS/AYUDAS_MAQUINADOS',
        'DOCUMENTACION_GIS/AYUDAS_FUNDICION',
        'DOCUMENTACION_GIS/REMISIONES',
        'DOCUMENTACION_GIS/CERTIFICADOS_FUNDICION',
        'DOCUMENTACION_GIS/REPORTES_INTERNOS_SALIDAS',
        'DOCUMENTACION_GIS/REPORTES_DIMENSIONALES',
        'DOCUMENTACION_GIS/REPORTES_VOLUMETRICOS',
        'DOCUMENTACION_GIS/PROGRAMAS_MAQUINADOS',
        'DOCUMENTACION_GIS/PROGRAMAS_SOLDADURA_PTA',
    ];

    private const INLINE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, Orden_trabajo $ot)
    {
        abort_unless(in_array((string) $request->user()->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);

        $ot->loadMissing(['moldura', 'clases']);

        return response()->json([
            'success' => true,
            'ot' => $ot->id,
            'classes' => $this->orderedClassLabels($ot),
            'sections' => $this->documentSections($ot),
        ]);
    }

    private function documentSections(Orden_trabajo $ot, bool $allVersions = false): array
    {
        $ot->loadMissing(['moldura', 'clases']);
        $claseIds = $ot->clases->pluck('id')->all();

        $hasPtaProcess = Pieza::query()
            ->where('id_ot', '=', $ot->id, 'and')
            ->where('proceso', '=', 'Soldadura PTA', 'and')
            ->exists();

        if (! $hasPtaProcess && ! empty($claseIds)) {
            $hasPtaProcess = Procesos::query()
                ->whereIn('id_clase', $claseIds, 'and', false)
                ->where('soldaduraPTA', '!=', 0, 'and')
                ->exists();
        }

        // Clasificar archivos de ALMACEN_FUNDICION y CALIDAD_FUNDICION una sola vez
        $fundicionBuckets = $this->collectFundicionBuckets($ot);

        $catalog = [
            ['key' => 'orden_trabajo', 'title' => 'Orden de Trabajo (PDF)', 'required' => true],
            ['key' => 'maquinados', 'title' => 'Dibujos de Maquinados', 'required' => true],
            ['key' => 'fundicion', 'title' => 'Dibujos de Fundición', 'required' => true],
            ['key' => 'preordenes', 'title' => 'Preórdenes de Fundición (Modelo / Casting)', 'required' => true],
            ['key' => 'liberacion_modelo', 'title' => 'Formatos de Liberación de Modelo', 'required' => true],
            ['key' => 'rechazo_modelo', 'title' => 'Formatos de Rechazo de Modelo', 'required' => false],
            ['key' => 'scar', 'title' => 'Reportes SCAR', 'required' => false],
            ['key' => 'extras_fundicion', 'title' => 'Documentos Extras y Escaneados de Fundición', 'required' => false],
            ['key' => 'ayudas_fundicion', 'title' => 'Ayudas Visuales de Fundición', 'required' => false],
            ['key' => 'tratamientos_termicos', 'title' => 'Tratamientos Térmicos', 'required' => true],
            ['key' => 'remisiones', 'title' => 'Remisiones', 'required' => true],
            ['key' => 'certificados_fundicion', 'title' => 'Certificados de Fundición', 'required' => false],
            ['key' => 'r_interno_salidas', 'title' => 'Reportes Internos de Salidas', 'required' => true],
            ['key' => 'volumetricos', 'title' => 'Reportes Volumétricos', 'required' => true],
            ['key' => 'dimensionales', 'title' => 'Reportes Dimensionales', 'required' => true],
            ['key' => 'piezas', 'title' => 'Reporte de Piezas', 'required' => true],
            ['key' => 'pta', 'title' => 'Reportes de PTA', 'required' => $hasPtaProcess],
            ['key' => 'programas_cnc', 'title' => 'Programas CNC (Maquinados)', 'required' => false],
            ['key' => 'programas_pta', 'title' => 'Programas Soldadura PTA', 'required' => $hasPtaProcess],
        ];

        $sections = [];
        foreach ($catalog as $item) {
            $type = $item['key'];
            $title = $item['title'];
            $required = $item['required'];
            $groupByClass = ! in_array($type, ['orden_trabajo', 'piezas'], true);

            try {
                $files = match ($type) {
                    'orden_trabajo' => $this->workOrderPdf($ot),
                    'maquinados' => $this->drawings($ot, 'maquinados'),
                    'fundicion' => $this->mergeUniqueFiles($ot, $this->drawings($ot, 'fundicion'), $fundicionBuckets['fundicion']),
                    'preordenes' => $this->preordenesFiles($ot, $fundicionBuckets['preordenes']),
                    'liberacion_modelo' => $this->liberacionFiles($ot, $fundicionBuckets['liberacion_modelo']),
                    'rechazo_modelo' => $this->rechazoFiles($ot, $fundicionBuckets['rechazo_modelo']),
                    'scar' => $this->scarFiles($ot, $fundicionBuckets['scar']),
                    'extras_fundicion' => $fundicionBuckets['extras_fundicion'],
                    'ayudas_fundicion' => $fundicionBuckets['ayudas_fundicion'],
                    'tratamientos_termicos' => $this->tratamientosFiles($ot, $claseIds),
                    'remisiones' => $this->remisionesFiles($ot),
                    'certificados_fundicion' => $this->certificadosFundicionFiles($ot),
                    'r_interno_salidas' => $this->rInternoSalidasFiles($ot, $allVersions),
                    'volumetricos', 'dimensionales' => $this->reports($ot, $type, $allVersions),
                    'piezas', 'pta' => $this->productionReports($ot, $type),
                    'programas_cnc' => $this->folderTreeFiles($ot, 'DOCUMENTACION_GIS/PROGRAMAS_MAQUINADOS', 'programa_cnc', 'Programa CNC'),
                    'programas_pta' => $this->folderTreeFiles($ot, 'DOCUMENTACION_GIS/PROGRAMAS_SOLDADURA_PTA', 'programa_pta', 'Programa PTA'),
                    default => [],
                };

                if ($groupByClass && $files !== []) {
                    $files = array_map(function (array $file) use ($ot): array {
                        $file['class'] = $this->resolveClassLabel($ot, $file['class'] ?? null);
                        if (! empty($file['previous_versions']) && is_array($file['previous_versions'])) {
                            $file['previous_versions'] = array_map(function (array $version) use ($ot): array {
                                $version['class'] = $this->resolveClassLabel($ot, $version['class'] ?? null);

                                return $version;
                            }, $file['previous_versions']);
                        }

                        return $file;
                    }, $files);
                    $files = $this->sortFilesForOrder($ot, $files);
                }

                $sections[] = [
                    'key' => $type,
                    'title' => $title,
                    'required' => $required,
                    'group_by_class' => $groupByClass,
                    'files' => $files,
                    'error' => null,
                ];
            } catch (\Throwable $error) {
                Log::error('No se pudieron consultar los documentos de una OT en Prioridades.', [
                    'user_id' => auth()->id(),
                    'ot' => $ot->id,
                    'section' => $type,
                    'error' => $error->getMessage(),
                ]);
                $sections[] = [
                    'key' => $type,
                    'title' => $title,
                    'required' => $required,
                    'group_by_class' => $groupByClass,
                    'files' => [],
                    'error' => 'No se pudo consultar esta sección. Vuelve a intentarlo.',
                ];
            }
        }

        return $sections;
    }

    /** Inventario fechado para el PDF; no genera ni modifica los documentos listados. */
    public function documentManifest(Orden_trabajo $ot): array
    {
        abort_unless(in_array((string) auth()->user()?->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);
        $sections = $this->documentSections($ot, true);
        $errors = [];
        $dates = $this->manifestDates($ot, $errors);
        $documents = [];
        $seen = [];

        foreach ($sections as $section) {
            // Estos PDF se generan al consultarlos; no son adjuntos guardados.
            if (in_array($section['key'], ['orden_trabajo', 'piezas', 'pta'], true)) {
                continue;
            }
            if ($section['error']) {
                $errors[] = $section['title'];
            }
            foreach ($section['files'] as $file) {
                foreach (array_merge([$file], $file['previous_versions'] ?? []) as $version) {
                    $key = $section['key'].'|'.$version['class'].'|'.$version['name'];
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $date = $version['registered_at'] ?? null;
                    $source = $version['date_source'] ?? 'Sin fecha verificable';
                    if (! $date) {
                        $classKey = mb_strtolower($version['class'].'|'.$version['name']);
                        $nameKey = mb_strtolower($version['name']);
                        $entry = $dates[$section['key']][$classKey] ?? $dates[$section['key']][$nameKey] ?? null;
                        $date = $entry['date'] ?? null;
                        $source = $entry['source'] ?? 'Sin fecha verificable';
                    }
                    $formatted = null;
                    if ($date) {
                        try {
                            $parsed = is_string($date) && preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', $date)
                                ? Carbon::createFromFormat('d/m/Y H:i', $date, config('app.timezone')) : Carbon::parse($date);
                            $formatted = $parsed->setTimezone(config('app.timezone'))->format('d/m/Y H:i');
                        } catch (\Throwable) {
                            $source = 'Sin fecha verificable';
                        }
                    }
                    $documents[] = [
                        'type' => $section['title'], 'class' => $version['class'],
                        'name' => $version['name'], 'detail' => $version['detail'],
                        'date' => $formatted, 'date_source' => $source,
                        'available' => $version['available'],
                    ];
                }
            }
        }

        return ['documents' => $documents, 'errors' => array_values(array_unique($errors)), 'generated_at' => now()];
    }

    /** Fechas de registro o carga, sin usar mtime/ctime como supuesta creación. */
    private function manifestDates(Orden_trabajo $ot, array &$errors): array
    {
        $dates = [];
        $add = static function (string $section, string $key, $date, string $source) use (&$dates) {
            if (! $date || $key === '') {
                return;
            }
            $key = mb_strtolower($key);
            $entry = ['date' => (string) $date, 'source' => $source];
            if (! array_key_exists($key, $dates[$section] ?? [])) {
                $dates[$section][$key] = $entry;
            } elseif ($dates[$section][$key] !== $entry) {
                // Nombres repetidos con fechas distintas no permiten fechar una copia con certeza.
                $dates[$section][$key] = null;
            }
        };

        foreach (['maquinados' => DibujoFileLog::class, 'fundicion' => FundicionFileLog::class] as $section => $model) {
            try {
                $logs = $model::query()->whereIn('action', ['subir_pdf', 'reemplazar_pdf'])
                    ->where('ruta', 'like', '%'.$ot->id.'%', 'and')->orderByDesc('id')->get();
                $pathsSeen = [];
                foreach ($logs as $log) {
                    $parts = explode('/', trim(str_replace('\\', '/', (string) $log->ruta), '/'));
                    if (! $this->isOrderFolder($parts[0] ?? '', (string) $ot->id, true)) {
                        continue;
                    }
                    $nameParts = explode(' → ', (string) $log->archivo);
                    $name = end($nameParts);
                    $pathKey = mb_strtolower(implode('/', $parts).'/'.$name);
                    if ($name === '' || isset($pathsSeen[$pathKey])) {
                        continue;
                    }
                    $pathsSeen[$pathKey] = true;
                    $add($section, ($parts[1] ?? 'General').'|'.$name, $log->created_at, 'Última carga registrada (auditoría)');
                    $add($section, $name, $log->created_at, 'Última carga registrada (auditoría)');
                }
            } catch (\Throwable $error) {
                Log::warning('No se pudieron consultar fechas de documentos de OT.', ['ot' => $ot->id, 'source' => $section, 'error' => $error->getMessage()]);
                $errors[] = 'Fechas de auditoría: '.$section;
            }
        }

        foreach ([PreOrdenFundicion::class, LiberacionModeloFundicion::class, ScarModelo::class] as $model) {
            try {
                foreach ($model::query()->where('ot', 'like', '%'.$ot->id.'%', 'and')->get() as $record) {
                    if (! $this->isOrderFolder((string) $record->ot, (string) $ot->id, true)) {
                        continue;
                    }
                    $section = match ($model) {
                        PreOrdenFundicion::class => 'preordenes',
                        ScarModelo::class => 'scar',
                        default => $record->decision === 'rechazar' ? 'rechazo_modelo' : 'liberacion_modelo',
                    };
                    $add($section, (string) $record->pdf_filename, $record->created_at, 'Creación del registro en BD');
                }
            } catch (\Throwable $error) {
                Log::warning('No se pudieron consultar fechas de documentos de OT.', ['ot' => $ot->id, 'source' => $model, 'error' => $error->getMessage()]);
                $errors[] = 'Fechas de registro: '.class_basename($model);
            }
        }

        return $dates;
    }

    public function availability(Request $request)
    {
        abort_unless(in_array((string) $request->user()->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);
        $data = $request->validate([
            'ots' => 'required|array|max:100',
            'ots.*' => 'required|string|max:255',
        ]);

        try {
            $ids = Orden_trabajo::query()->whereIn('id', $data['ots'])->pluck('id')->all();
            // Todas las OTs existentes cuentan al menos con su Orden de Trabajo (PDF) y la vista de faltantes.
            $available = array_fill_keys($ids, true);

            return response()->json(['success' => true, 'available' => (object) $available]);
        } catch (\Throwable $error) {
            Log::error('No se pudo comprobar la disponibilidad de archivos en Prioridades.', [
                'user_id' => $request->user()->id,
                'error' => $error->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => 'No se pudo comprobar la disponibilidad de archivos.'], 500);
        }
    }

    public function openDrawing(Request $request, Orden_trabajo $ot)
    {
        abort_unless(in_array((string) $request->user()->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);
        $type = $request->query('section');
        $path = $request->query('file');
        abort_unless(is_string($type) && is_string($path) && $path !== '', 404);

        $path = str_replace('\\', '/', $path);
        abort_if(str_contains($path, "\0") || preg_match('~(?:^|/)\.\.(?:/|$)~', $path), 404);

        $rootsToCheck = isset(self::DRAWINGS[$type])
            ? self::DRAWINGS[$type]
            : self::ALLOWED_SIGNED_ROOTS;

        $valid = false;
        $allowReproceso = ! isset(self::DRAWINGS[$type]);
        foreach ($rootsToCheck as $root) {
            if (! str_starts_with($path, $root.'/')) {
                continue;
            }
            $relative = substr($path, strlen($root) + 1);
            $folder = explode('/', $relative)[0] ?? '';
            if ($this->isOrderFolder($folder, (string) $ot->id, $allowReproceso)) {
                $valid = true;
                break;
            }
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (isset(self::DRAWINGS[$type])) {
            abort_unless($valid && in_array($extension, $type === 'fundicion' ? ['pdf', 'dwg'] : ['pdf'], true), 404);
        } else {
            abort_unless($valid && ! in_array($extension, ['php', 'phtml', 'phar'], true), 404);
        }

        $disk = Storage::disk('local');
        abort_unless($disk->fileExists($path), 404, 'El archivo ya no está disponible.');

        if (in_array($extension, self::INLINE_EXTENSIONS, true)) {
            $mime = $extension === 'pdf'
                ? 'application/pdf'
                : ($disk->mimeType($path) ?: 'application/octet-stream');

            return response()->file($disk->path($path), [
                'Content-Type' => $mime,
                'Content-Disposition' => 'inline; filename="'.basename($path).'"',
            ]);
        }

        return $disk->download($path);
    }

    public function openProductionReport(Request $request, Orden_trabajo $ot, string $type)
    {
        abort_unless(in_array((string) $request->user()->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);
        abort_unless(in_array($type, ['piezas', 'pta'], true), 404);

        if ($type === 'piezas') {
            $hasPieces = Pieza::query()->where('id_ot', '=', $ot->id, 'and')
                ->whereHas('clase', fn ($query) => $query->where('finalizada', '=', 0, 'and'))->exists();
            abort_unless($hasPieces, 404, 'No hay piezas activas para esta OT.');

            return app(PzasGeneralesController::class)->search([
                'workOrder' => $ot->id,
                'action' => 'pdf',
            ], 'admin', true);
        }

        $clase = Clase::query()->where('id_ot', '=', $ot->id, 'and')
            ->where('id', '=', $request->query('clase_id'), 'and')->firstOrFail();
        abort_unless($clase->piezas()->where('id_ot', '=', $ot->id, 'and')
            ->where('proceso', '=', 'Soldadura PTA', 'and')->exists(), 404, 'No hay piezas PTA para esta clase.');

        $pdfRequest = $request->duplicate(['ot_id' => $ot->id, 'clase_id' => $clase->id]);

        return app(PtaResultsController::class)->analysisPDF($pdfRequest, true);
    }

    private function workOrderPdf(Orden_trabajo $ot): array
    {
        $moldura = $ot->moldura ? $ot->moldura->nombre : 'General';

        return [[
            'name' => 'Orden de Trabajo #'.$ot->id.'.pdf',
            'class' => $moldura,
            'detail' => 'PDF generado al abrir con los datos actuales',
            'available' => true,
            'url' => route('generatePDFWO', ['wo' => $ot->id]),
        ]];
    }

    private function productionReports(Orden_trabajo $ot, string $type): array
    {
        if ($type === 'piezas') {
            $hasPieces = Pieza::query()->where('id_ot', '=', $ot->id, 'and')
                ->whereHas('clase', fn ($query) => $query->where('finalizada', '=', 0, 'and'))->exists();

            return $hasPieces ? [[
                'name' => 'Reporte de piezas - OT '.$ot->id.'.pdf',
                'class' => 'Todas las clases activas',
                'detail' => 'PDF generado al abrir con los datos actuales',
                'available' => true,
                'url' => route('master.priorities.documents.production', ['ot' => $ot->id, 'type' => $type]),
            ]] : [];
        }

        return Clase::query()->where('id_ot', '=', $ot->id, 'and')
            ->whereHas('piezas', fn ($query) => $query->where('id_ot', '=', $ot->id, 'and')
                ->where('proceso', '=', 'Soldadura PTA', 'and'))
            ->orderBy('nombre')->get()->map(fn ($clase) => [
                'name' => 'Reporte de PTA - OT '.$ot->id.'.pdf',
                'class' => trim($clase->nombre.' '.$clase->tamanio),
                'detail' => 'PDF generado al abrir con los datos actuales',
                'available' => true,
                'url' => route('master.priorities.documents.production', [
                    'ot' => $ot->id, 'type' => $type, 'clase_id' => $clase->id,
                ]),
            ])->all();
    }

    private function drawings(Orden_trabajo $ot, string $type): array
    {
        $disk = Storage::disk('local');
        $files = [];
        foreach (self::DRAWINGS[$type] as $root) {
            if (! $disk->exists($root)) {
                continue;
            }
            foreach ($disk->directories($root) as $directory) {
                if (! $this->isOrderFolder(basename($directory), (string) $ot->id)) {
                    continue;
                }

                foreach ($disk->allFiles($directory) as $path) {
                    $path = str_replace('\\', '/', $path);
                    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                    if (! in_array($extension, $type === 'fundicion' ? ['pdf', 'dwg'] : ['pdf'], true)) {
                        continue;
                    }

                    $relative = substr($path, strlen($directory) + 1);
                    $parts = explode('/', $relative);
                    $files[] = [
                        'name' => basename($path),
                        'class' => count($parts) > 1 ? $parts[0] : 'General',
                        'detail' => basename($directory),
                        'available' => true,
                        'url' => URL::signedRoute('master.priorities.documents.open', [
                            'ot' => $ot->id, 'section' => $type, 'file' => $path,
                        ]),
                    ];
                }
            }
        }

        return collect($files)->sortBy(['class', 'name', 'detail'])->values()->all();
    }

    private function collectFundicionBuckets(Orden_trabajo $ot): array
    {
        $buckets = [
            'fundicion' => [],
            'preordenes' => [],
            'liberacion_modelo' => [],
            'rechazo_modelo' => [],
            'scar' => [],
            'ayudas_fundicion' => [],
            'extras_fundicion' => [],
        ];

        $disk = Storage::disk('local');
        $seenKeys = [];

        foreach ([
            'Almacén Fundición' => 'DOCUMENTACION_GIS/ALMACEN_FUNDICION',
            'Calidad Fundición' => 'DOCUMENTACION_GIS/CALIDAD_FUNDICION',
        ] as $ownerLabel => $root) {
            if (! $disk->exists($root)) {
                continue;
            }

            foreach ($disk->directories($root) as $directory) {
                $folderName = basename($directory);
                if (! $this->isOrderFolder($folderName, (string) $ot->id, true)) {
                    continue;
                }

                foreach ($disk->allFiles($directory) as $path) {
                    $path = str_replace('\\', '/', $path);
                    $name = basename($path);
                    if ($name === '' || str_starts_with($name, '.')) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (in_array($ext, ['php', 'phtml', 'phar'], true)) {
                        continue;
                    }

                    $relative = ltrim(substr($path, strlen($directory)), '/');
                    $parts = explode('/', $relative);
                    $firstSeg = $parts[0] ?? '';
                    $reservedTop = [
                        'ayudas_visuales', 'ayudas_visuales_fundicion', 'dibujos_fundicion',
                        'documentos_aprobados', 'documentos_rechazados', 'escaneados',
                        'preordenes', 'formatos_liberacion', 'scar', 'fdrdm', 'fdldm',
                        'dwg_fundicion', 'extras', 'preorden_casting', 'preorden_modelo',
                        'confirmacion_modelo',
                    ];
                    $claseLabel = (count($parts) > 1 && ! in_array(strtolower($firstSeg), $reservedTop, true))
                        ? $firstSeg
                        : 'General';

                    $relLow = strtolower($relative);
                    $nameLow = strtolower($name);

                    // Clasificación por tipo de documento
                    if (str_contains($relLow, 'extras') || str_contains($relLow, 'escaneados') || str_starts_with($nameLow, 'escaneado_')) {
                        $bucket = 'extras_fundicion';
                        $detail = str_contains($relLow, 'extras') ? 'Extra · '.$ownerLabel : 'Escaneado · '.$ownerLabel;
                    } elseif (str_contains($relLow, 'scar') || str_contains($nameLow, 'scar')) {
                        $bucket = 'scar';
                        $detail = 'SCAR · '.$ownerLabel;
                    } elseif (str_contains($relLow, 'fdrdm') || str_contains($nameLow, 'rdm') || str_contains($nameLow, 'rechaz')) {
                        $bucket = 'rechazo_modelo';
                        $detail = 'Rechazo de modelo · '.$ownerLabel;
                    } elseif (
                        str_contains($relLow, 'formatos_liberacion')
                        || str_contains($relLow, 'fdldm')
                        || str_contains($relLow, 'liberacion_modelo')
                        || str_contains($relLow, 'confirmacion_modelo')
                        || str_contains($nameLow, 'ldm')
                        || str_contains($nameLow, 'aprobado')
                    ) {
                        $bucket = 'liberacion_modelo';
                        $detail = str_contains($relLow, 'confirmacion_modelo')
                            ? 'Confirmación de modelo · '.$ownerLabel
                            : 'Liberación de modelo · '.$ownerLabel;
                    } elseif (
                        str_contains($relLow, 'preorden')
                        || str_starts_with($nameLow, 'pre-orden')
                        || str_starts_with($nameLow, 'preorden')
                    ) {
                        $bucket = 'preordenes';
                        $detail = (str_contains($nameLow, 'casting') || str_contains($nameLow, 'pfc') || str_contains($relLow, 'casting'))
                            ? 'Preorden de Casting · '.$ownerLabel
                            : ((str_contains($nameLow, 'modelo') || str_contains($nameLow, 'mod-') || str_contains($relLow, 'modelo'))
                                ? 'Preorden de Fabricación de Modelo · '.$ownerLabel
                                : 'Preorden de Fundición · '.$ownerLabel);
                    } elseif (str_contains($relLow, 'ayudas_visuales')) {
                        $bucket = 'ayudas_fundicion';
                        $detail = 'Ayuda visual · '.$ownerLabel;
                    } elseif (str_contains($relLow, 'dibujo') || str_contains($relLow, 'dwg_fundicion') || $ext === 'dwg') {
                        $bucket = 'fundicion';
                        $detail = 'Dibujo · '.$folderName;
                    } else {
                        $bucket = 'extras_fundicion';
                        $detail = 'Documento · '.$ownerLabel;
                    }

                    // Deduplicar archivos espejados entre ALMACEN_FUNDICION y CALIDAD_FUNDICION conservando cada clase
                    $resolvedClass = $this->resolveClassLabel($ot, $claseLabel);
                    $dedupeKey = $bucket.'|'.$this->normalizeClassKey($resolvedClass, false).'|'.strtolower($name);
                    if (isset($seenKeys[$dedupeKey])) {
                        continue;
                    }
                    $seenKeys[$dedupeKey] = true;

                    $buckets[$bucket][] = [
                        'name' => $name,
                        'class' => $resolvedClass,
                        'detail' => $detail,
                        'available' => true,
                        'url' => URL::signedRoute('master.priorities.documents.open', [
                            'ot' => $ot->id, 'section' => $bucket, 'file' => $path,
                        ]),
                    ];
                }
            }
        }

        foreach ($buckets as $k => $list) {
            $buckets[$k] = $this->sortFilesForOrder($ot, $list);
        }

        return $buckets;
    }

    private function preordenesFiles(Orden_trabajo $ot, array $diskFiles): array
    {
        $existingKeys = [];
        foreach ($diskFiles as $f) {
            $resolved = $this->resolveClassLabel($ot, $f['class'] ?? null);
            $existingKeys[$this->normalizeClassKey($resolved, false).'|'.strtolower($f['name'])] = true;
            $existingKeys['*|'.strtolower($f['name'])] = true;
        }
        $records = PreOrdenFundicion::query()->where('ot', 'like', '%'.$ot->id.'%')->get();

        foreach ($records as $rec) {
            if (! $this->isOrderFolder((string) $rec->ot, (string) $ot->id, true)) {
                continue;
            }
            $fname = (string) ($rec->pdf_filename ?? '');
            if ($fname === '' || isset($existingKeys['*|'.strtolower($fname)])) {
                continue;
            }
            $existingKeys['*|'.strtolower($fname)] = true;
            $diskFiles[] = [
                'name' => $fname,
                'class' => 'General',
                'detail' => 'Folio '.($rec->folio ?: 'N/A').' · PDF no localizado en disco',
                'available' => false,
                'url' => null,
            ];
        }

        return $this->sortFilesForOrder($ot, $diskFiles);
    }

    private function liberacionFiles(Orden_trabajo $ot, array $diskFiles): array
    {
        $existingKeys = [];
        $existingGeneralNames = [];
        foreach ($diskFiles as $f) {
            $resolved = $this->resolveClassLabel($ot, $f['class'] ?? null);
            $normClass = $this->normalizeClassKey($resolved, false);
            $lowName = strtolower($f['name']);
            $existingKeys[$normClass.'|'.$lowName] = true;
            if ($normClass === 'GENERAL') {
                $existingGeneralNames[$lowName] = true;
            }
        }
        $records = LiberacionModeloFundicion::query()
            ->where('ot', 'like', '%'.$ot->id.'%')
            ->where('decision', '!=', 'rechazar')
            ->get();

        foreach ($records as $rec) {
            if (! $this->isOrderFolder((string) $rec->ot, (string) $ot->id, true)) {
                continue;
            }
            $fname = (string) ($rec->pdf_filename ?? '');
            if ($fname === '') {
                continue;
            }
            $resolvedClass = $this->resolveClassLabel($ot, $rec->tipo_modelo ?: 'General');
            $normClass = $this->normalizeClassKey($resolvedClass, false);
            $lowName = strtolower($fname);
            $key = $normClass.'|'.$lowName;
            if (isset($existingKeys[$key]) || ($normClass === 'GENERAL' && isset($existingGeneralNames[$lowName]))) {
                continue;
            }
            $existingKeys[$key] = true;
            $diskFiles[] = [
                'name' => $fname,
                'class' => $resolvedClass,
                'detail' => 'Formato de liberación · Archivo no localizado en disco',
                'available' => false,
                'url' => null,
            ];
        }

        return $this->sortFilesForOrder($ot, $diskFiles);
    }

    private function rechazoFiles(Orden_trabajo $ot, array $diskFiles): array
    {
        $existingKeys = [];
        $existingGeneralNames = [];
        foreach ($diskFiles as $f) {
            $resolved = $this->resolveClassLabel($ot, $f['class'] ?? null);
            $normClass = $this->normalizeClassKey($resolved, false);
            $lowName = strtolower($f['name']);
            $existingKeys[$normClass.'|'.$lowName] = true;
            if ($normClass === 'GENERAL') {
                $existingGeneralNames[$lowName] = true;
            }
        }
        $records = LiberacionModeloFundicion::query()
            ->where('ot', 'like', '%'.$ot->id.'%')
            ->where('decision', '=', 'rechazar', 'and')
            ->get();

        foreach ($records as $rec) {
            if (! $this->isOrderFolder((string) $rec->ot, (string) $ot->id, true)) {
                continue;
            }
            $fname = (string) ($rec->pdf_filename ?? '');
            if ($fname === '') {
                continue;
            }
            $resolvedClass = $this->resolveClassLabel($ot, $rec->tipo_modelo ?: 'General');
            $normClass = $this->normalizeClassKey($resolvedClass, false);
            $lowName = strtolower($fname);
            $key = $normClass.'|'.$lowName;
            if (isset($existingKeys[$key]) || ($normClass === 'GENERAL' && isset($existingGeneralNames[$lowName]))) {
                continue;
            }
            $existingKeys[$key] = true;
            $diskFiles[] = [
                'name' => $fname,
                'class' => $resolvedClass,
                'detail' => 'Formato de rechazo · Archivo no localizado en disco',
                'available' => false,
                'url' => null,
            ];
        }

        return $this->sortFilesForOrder($ot, $diskFiles);
    }

    private function scarFiles(Orden_trabajo $ot, array $diskFiles): array
    {
        $existingKeys = [];
        $existingGeneralNames = [];
        foreach ($diskFiles as $f) {
            $resolved = $this->resolveClassLabel($ot, $f['class'] ?? null);
            $normClass = $this->normalizeClassKey($resolved, false);
            $lowName = strtolower($f['name']);
            $existingKeys[$normClass.'|'.$lowName] = true;
            if ($normClass === 'GENERAL') {
                $existingGeneralNames[$lowName] = true;
            }
        }
        $records = ScarModelo::query()->where('ot', 'like', '%'.$ot->id.'%')->get();

        foreach ($records as $rec) {
            if (! $this->isOrderFolder((string) $rec->ot, (string) $ot->id, true)) {
                continue;
            }
            $resolvedClass = $this->resolveClassLabel($ot, $rec->tipo_modelo ?: 'General');
            $normClass = $this->normalizeClassKey($resolvedClass, false);
            foreach ([$rec->pdf_filename, $rec->pdf_firmado_filename] as $fname) {
                $fname = (string) ($fname ?? '');
                if ($fname === '') {
                    continue;
                }
                $lowName = strtolower($fname);
                $key = $normClass.'|'.$lowName;
                if (isset($existingKeys[$key]) || ($normClass === 'GENERAL' && isset($existingGeneralNames[$lowName]))) {
                    continue;
                }
                $existingKeys[$key] = true;
                $diskFiles[] = [
                    'name' => $fname,
                    'class' => $resolvedClass,
                    'detail' => 'SCAR '.($rec->no_scar ?: '').' · Archivo no localizado en disco',
                    'available' => false,
                    'url' => null,
                ];
            }
        }

        return $this->sortFilesForOrder($ot, $diskFiles);
    }

    private function tratamientosFiles(Orden_trabajo $ot, array $claseIds): array
    {
        if (empty($claseIds)) {
            return [];
        }

        $disk = Storage::disk('public');
        $files = [];
        $records = TratamientoTermico::query()
            ->with('clase')
            ->whereIn('id_clase', $claseIds, 'and', false)
            ->orderByDesc('id')
            ->get();

        foreach ($records as $rec) {
            $path = (string) ($rec->archivo ?? '');
            $available = $path !== '' && $disk->fileExists($path);
            $claseNombre = $rec->clase ? trim($rec->clase->nombre.' '.$rec->clase->tamanio) : 'General';
            $files[] = [
                'name' => $path !== '' ? basename($path) : 'Tratamiento_Termico_'.$rec->id.'.pdf',
                'class' => $claseNombre,
                'detail' => 'Cantidad: '.$rec->cantidad.($rec->descripcion ? ' · '.$rec->descripcion : ''),
                'registered_at' => $rec->created_at?->toISOString(),
                'date_source' => 'Creación del registro en BD',
                'available' => $available,
                'url' => $available ? route('wo.tratamiento.download', ['id' => $rec->id]) : null,
            ];
        }

        return $files;
    }

    private function remisionesFiles(Orden_trabajo $ot): array
    {
        $disk = Storage::disk('local');
        $files = [];
        $seen = [];

        $activeParcialidades = ParcialidadOt::query()
            ->where('id_ot', '=', $ot->id, 'and')
            ->whereNotNull('id_remision')
            ->get()
            ->keyBy('id_remision');

        $records = RemisionOt::query()
            ->with('clase')
            ->where('id_ot', '=', $ot->id, 'and')
            ->orderByDesc('id')
            ->get();

        foreach ($records as $rec) {
            $path = str_replace('\\', '/', (string) ($rec->path ?? ''));
            if ($path !== '') {
                $seen[strtolower($path)] = true;
            }
            $parcialidad = $activeParcialidades->get($rec->id);
            $isActive = (int) $rec->visible === 1 || $parcialidad !== null;
            if (! $isActive) {
                continue;
            }
            $available = $path !== '' && $disk->fileExists($path);
            $claseNombre = $rec->clase ? trim($rec->clase->nombre.' '.$rec->clase->tamanio) : 'General';
            $detail = $parcialidad
                ? 'Parcialidad: '.$parcialidad->cantidad.' pzas'.($parcialidad->descripcion ? ' · '.$parcialidad->descripcion : '')
                : ($rec->descripcion ?: 'Remisión registrada');
            $files[] = [
                'name' => $rec->filename ?: ($path !== '' ? basename($path) : 'Remision_'.$rec->id.'.pdf'),
                'class' => $claseNombre,
                'detail' => $detail,
                'registered_at' => $rec->created_at?->toISOString(),
                'date_source' => 'Creación del registro en BD',
                'available' => $available,
                'url' => $available ? route('wo.remision.serve', ['id' => $rec->id]) : null,
            ];
        }

        // Solo agregar archivos sin registro; los ocultos/eliminados sin parcialidad activa no deben reaparecer desde disco.
        foreach ($this->folderTreeFiles($ot, 'DOCUMENTACION_GIS/REMISIONES', 'remisiones', 'Remisión en disco', $seen) as $extra) {
            $files[] = $extra;
        }

        // Deduplicar por clase + nombre si ya vino por BD
        $unique = [];
        foreach ($files as $f) {
            $k = strtolower(($f['class'] ?? '').'|'.$f['name']);
            if (! isset($unique[$k])) {
                $unique[$k] = $f;
            }
        }

        return array_values($unique);
    }

    private function certificadosFundicionFiles(Orden_trabajo $ot): array
    {
        $disk = Storage::disk('local');
        $files = [];

        $records = CertificadoFundicionOt::query()
            ->with('clase')
            ->where('id_ot', '=', $ot->id, 'and')
            ->orderByDesc('id')
            ->get();

        foreach ($records as $rec) {
            $path = str_replace('\\', '/', (string) ($rec->path ?? ''));
            $available = $path !== '' && $disk->fileExists($path);
            $claseNombre = $rec->clase ? trim($rec->clase->nombre.' '.$rec->clase->tamanio) : 'General';
            $files[] = [
                'name' => $rec->filename ?: ($path !== '' ? basename($path) : 'Certificado_Fundicion_'.$rec->id.'.pdf'),
                'class' => $claseNombre,
                'detail' => $rec->descripcion ?: 'Certificado de fundición',
                'registered_at' => $rec->created_at?->toISOString(),
                'date_source' => 'Creación del registro en BD',
                'available' => $available,
                'url' => $available ? route('wo.certificado_fundicion.serve', ['id' => $rec->id]) : null,
            ];
        }

        return $files;
    }

    private function rInternoSalidasFiles(Orden_trabajo $ot, bool $allVersions = false): array
    {
        $files = [];
        $seenPaths = [];
        $seenClassNames = [];

        $reports = RInternoSalida::query()
            ->where('ot_id', '=', trim((string) $ot->id), 'and')
            ->get();

        foreach ($reports as $report) {
            $resolvedClass = $this->resolveClassLabel($ot, $report->clase ?: 'General');
            $normClass = $this->normalizeClassKey($resolvedClass, false);

            // Registrar rutas y (clase + nombre) existentes en BD para no duplicarlos con folderTreeFiles
            foreach ($report->pdfs()->get(['ruta', 'nombre_archivo']) as $pdfRow) {
                $path = strtolower(str_replace('\\', '/', (string) ($pdfRow->ruta ?? '')));
                if ($path !== '') {
                    $seenPaths[$path] = true;
                }
                if (! empty($pdfRow->nombre_archivo)) {
                    $seenClassNames[$normClass.'|'.strtolower((string) $pdfRow->nombre_archivo)] = true;
                }
            }

            // Tres versiones iniciales y una fila adicional para detectar si hay más (idéntico a Volumétricos y Dimensionales).
            $query = $report->pdfs()->reorder()->orderByDesc('version')->orderByDesc('id');
            $pdfs = $allVersions ? $query->get() : $query->limit(4)->get();
            $initial = $allVersions ? $pdfs : $pdfs->take(3);
            $versions = $initial->map(fn ($pdf) => $this->rInternoSalidaPdfFile($ot, $report, $pdf))->all();

            if ($versions !== []) {
                $latest = array_shift($versions);
                $latest['previous_versions'] = $versions;
                $latest['more_versions_url'] = ! $allVersions && $pdfs->count() > 3
                    ? $this->reportVersionsUrl($ot, $report, 'salidas', $initial->last()) : null;
                $files['pdf:'.$report->id] = $latest;
            }
        }

        $diskExtras = [];
        foreach ($this->folderTreeFiles($ot, 'DOCUMENTACION_GIS/REPORTES_INTERNOS_SALIDAS', 'r_interno_salidas', 'Reporte Interno de Salidas', $seenPaths) as $extra) {
            $resolvedClass = $this->resolveClassLabel($ot, $extra['class'] ?? 'General');
            $key = $this->normalizeClassKey($resolvedClass, false).'|'.strtolower($extra['name']);
            if (isset($seenClassNames[$key])) {
                continue;
            }
            $extra['class'] = $resolvedClass;
            $extra['registered_at'] = null;
            $extra['date_source'] = 'Sin fecha verificable';
            $diskExtras[] = $extra;
        }

        foreach ($this->groupDiskVersionedFiles($diskExtras) as $grouped) {
            $files[] = $grouped;
        }

        return $this->sortFilesForOrder($ot, array_values($files));
    }

    private function rInternoSalidaPdfFile(Orden_trabajo $ot, RInternoSalida $report, RInternoSalidaPdf $pdf): array
    {
        $disk = Storage::disk('local');
        $path = str_replace('\\', '/', (string) ($pdf->ruta ?? ''));
        $available = $path !== '' && $disk->fileExists($path);
        $name = $pdf->nombre_archivo ?: basename($path);

        $url = null;
        if ($available) {
            $rootPrefix = 'DOCUMENTACION_GIS/REPORTES_INTERNOS_SALIDAS/';
            $canSign = false;
            if (str_starts_with($path, $rootPrefix)) {
                $relative = substr($path, strlen($rootPrefix));
                $folder = explode('/', $relative)[0] ?? '';
                $canSign = $this->isOrderFolder($folder, (string) $ot->id, true);
            }
            $url = $canSign
                ? URL::signedRoute('master.priorities.documents.open', [
                    'ot' => $ot->id,
                    'section' => 'r_interno_salidas',
                    'file' => $path,
                ])
                : route('calidad.r_interno_salidas.pdf.download', ['id' => $report->id, 'pdf_id' => $pdf->id]);
        }

        return [
            'name' => $name,
            'class' => $this->resolveClassLabel($ot, $report->clase ?: 'General'),
            'detail' => 'PDF generado · Versión '.($pdf->version ?? 1),
            'registered_at' => $pdf->created_at?->toISOString(),
            'date_source' => 'Creación de la versión PDF',
            'available' => $available,
            'url' => $url,
        ];
    }

    private function folderTreeFiles(Orden_trabajo $ot, string $root, string $section, string $detailPrefix, array $excludedPaths = []): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($root)) {
            return [];
        }

        $files = [];
        foreach ($disk->directories($root) as $directory) {
            $folderName = basename($directory);
            if (! $this->isOrderFolder($folderName, (string) $ot->id)) {
                continue;
            }

            foreach ($disk->allFiles($directory) as $path) {
                $path = str_replace('\\', '/', $path);
                if (isset($excludedPaths[strtolower($path)])) {
                    continue;
                }
                $name = basename($path);
                if ($name === '' || str_starts_with($name, '.')) {
                    continue;
                }
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, ['php', 'phtml', 'phar'], true)) {
                    continue;
                }

                $relative = ltrim(substr($path, strlen($directory)), '/');
                $parts = explode('/', $relative);
                $claseLabel = count($parts) > 1 ? $parts[0] : 'General';
                $subLabel = count($parts) > 2 ? implode(' / ', array_slice($parts, 1, -1)) : '';

                $files[] = [
                    'name' => $name,
                    'class' => $claseLabel,
                    'detail' => $subLabel !== '' ? $detailPrefix.' · '.$subLabel : $detailPrefix,
                    'available' => true,
                    'url' => URL::signedRoute('master.priorities.documents.open', [
                        'ot' => $ot->id, 'section' => $section, 'file' => $path,
                    ]),
                ];
            }
        }

        return collect($files)->sortBy(['class', 'name'])->values()->all();
    }

    private function mergeUniqueFiles(Orden_trabajo $ot, array $primary, array $secondary): array
    {
        $merged = [];
        foreach (array_merge($primary, $secondary) as $file) {
            $resolvedClass = $this->resolveClassLabel($ot, $file['class'] ?? null);
            $file['class'] = $resolvedClass;
            $k = $this->normalizeClassKey($resolvedClass, false).'|'.strtolower($file['name']);
            if (! isset($merged[$k])) {
                $merged[$k] = $file;
            }
        }

        return $this->sortFilesForOrder($ot, array_values($merged));
    }

    private function isOrderFolder(string $folder, string $id, bool $allowReproceso = false): bool
    {
        $trimmed = trim($folder);
        if ($trimmed === '') {
            return false;
        }
        if (preg_match('/(?:_\d{8}_\d{6}|_del)$/i', $trimmed)) {
            return false;
        }
        if (! $allowReproceso && preg_match('/_R\d+$/i', $trimmed)) {
            return false;
        }

        return (bool) preg_match('/^OT[\s_-]*0*'.preg_quote($id, '/').'(?:\s|[_-]|$)/i', $trimmed);
    }

    private function reports(Orden_trabajo $ot, string $type, bool $allVersions = false): array
    {
        $model = $type === 'volumetricos' ? RVisual::class : RDimensional::class;
        $prefix = $type === 'volumetricos' ? 'calidad.inspeccion_visual.' : 'calidad.inspeccion_dimensional.';
        $attachmentRoute = $type === 'volumetricos' ? 'view_archivo' : 'view_excel';
        $disk = Storage::disk('local');
        $files = [];
        $seenPaths = [];
        $seenClassNames = [];

        $reports = $model::query()->where('ot_id', '=', trim((string) $ot->id), 'and')->get();
        foreach ($reports as $report) {
            $resolvedClass = $this->resolveClassLabel($ot, $report->clase ?: 'General');
            $normClass = $this->normalizeClassKey($resolvedClass, false);

            foreach ($report->pdfs()->get(['ruta', 'nombre_archivo']) as $pdfRow) {
                $pdfPath = strtolower(str_replace('\\', '/', (string) ($pdfRow->ruta ?? '')));
                if ($pdfPath !== '') {
                    $seenPaths[$pdfPath] = true;
                }
                if (! empty($pdfRow->nombre_archivo)) {
                    $seenClassNames[$normClass.'|'.strtolower((string) $pdfRow->nombre_archivo)] = true;
                }
            }

            // Tres versiones iniciales y una fila adicional para detectar si hay más.
            $query = $report->pdfs()->reorder()->orderByDesc('version')->orderByDesc('id');
            $pdfs = $allVersions ? $query->get() : $query->limit(4)->get();
            $initial = $allVersions ? $pdfs : $pdfs->take(3);
            $versions = $initial->map(fn ($pdf) => $this->reportPdfFile($report, $pdf, $type, $ot))->all();

            if ($versions !== []) {
                $latest = array_shift($versions);
                $latest['previous_versions'] = $versions;
                $latest['more_versions_url'] = ! $allVersions && $pdfs->count() > 3
                    ? $this->reportVersionsUrl($ot, $report, $type, $initial->last()) : null;
                $files['pdf:'.$report->id] = $latest;
            }

            $rawAttachments = json_decode((string) $report->getAttribute($type === 'volumetricos' ? 'archivo_ruta' : 'archivo_excel_ruta'), true);
            foreach ($report->archivos_list as $attachment) {
                if (empty($attachment['ruta']) || ! isset($attachment['id'])) {
                    continue;
                }

                $attPath = str_replace('\\', '/', (string) $attachment['ruta']);
                $attName = $attachment['nombre'] ?? basename($attPath);
                $seenPaths[strtolower($attPath)] = true;
                $seenClassNames[$normClass.'|'.strtolower($attName)] = true;

                $available = $disk->fileExists($attachment['ruta']);
                $files[$attachment['ruta']] = [
                    'name' => $attName,
                    'class' => $resolvedClass,
                    'detail' => 'Archivo adjunto',
                    'registered_at' => is_array($rawAttachments) ? ($attachment['fecha'] ?? null) : null,
                    'date_source' => 'Carga registrada del adjunto',
                    'available' => $available,
                    'url' => $available ? route($prefix.$attachmentRoute, ['id' => $report->id, 'file_id' => $attachment['id']]) : null,
                ];
            }
        }

        // Respaldo de disco para reportes guardados en storage que aún no tengan enlace activo en BD
        $diskRoot = $type === 'volumetricos'
            ? 'DOCUMENTACION_GIS/REPORTES_VOLUMETRICOS'
            : 'DOCUMENTACION_GIS/REPORTES_DIMENSIONALES';
        $detailLabel = $type === 'volumetricos' ? 'Reporte Volumétrico' : 'Reporte Dimensional';

        $diskExtras = [];
        foreach ($this->folderTreeFiles($ot, $diskRoot, $type, $detailLabel, $seenPaths) as $extra) {
            $resolvedClass = $this->resolveClassLabel($ot, $extra['class'] ?? 'General');
            $key = $this->normalizeClassKey($resolvedClass, false).'|'.strtolower($extra['name']);
            if (isset($seenClassNames[$key])) {
                continue;
            }
            $extra['class'] = $resolvedClass;
            $extra['registered_at'] = null;
            $extra['date_source'] = 'Sin fecha verificable';
            $diskExtras[] = $extra;
        }

        foreach ($this->groupDiskVersionedFiles($diskExtras) as $grouped) {
            $files[] = $grouped;
        }

        return $this->sortFilesForOrder($ot, array_values($files));
    }

    public function reportVersions(Request $request, Orden_trabajo $ot, string $type, int $report)
    {
        abort_unless(in_array((string) $request->user()->perfil, ['1', '2', '3', '4', '5', '6', '7', '8', '10', '0'], true), 403);
        abort_unless(in_array($type, ['volumetricos', 'dimensionales', 'salidas'], true), 404);
        $cursor = $request->validate([
            'before_version' => 'required|integer|min:0',
            'before_id' => 'required|integer|min:1',
        ]);
        $model = match ($type) {
            'volumetricos' => RVisual::class,
            'dimensionales' => RDimensional::class,
            'salidas' => RInternoSalida::class,
        };
        $record = $model::query()->where('ot_id', '=', $ot->id, 'and')->findOrFail($report);
        $pdfs = $record->pdfs()->reorder()
            ->where(function ($query) use ($cursor) {
                $query->where('version', '<', $cursor['before_version'], 'and')
                    ->orWhere(fn ($query) => $query->where('version', '=', $cursor['before_version'], 'and')
                        ->where('id', '<', $cursor['before_id'], 'and'));
            })
            ->orderByDesc('version')->orderByDesc('id')->limit(6)->get();
        $page = $pdfs->take(5);

        return response()->json([
            'success' => true,
            'files' => $page->map(fn ($pdf) => $type === 'salidas'
                ? $this->rInternoSalidaPdfFile($ot, $record, $pdf)
                : $this->reportPdfFile($record, $pdf, $type, $ot))->values()->all(),
            'next_url' => $pdfs->count() > 5 ? $this->reportVersionsUrl($ot, $record, $type, $page->last()) : null,
        ]);
    }

    private function reportPdfFile(RVisual|RDimensional $report, RVisualPdf|RDimensionalPdf $pdf, string $type, ?Orden_trabajo $ot = null): array
    {
        $prefix = $type === 'volumetricos' ? 'calidad.inspeccion_visual.' : 'calidad.inspeccion_dimensional.';
        $available = Storage::disk('local')->fileExists($pdf->ruta);
        $classLabel = $ot
            ? $this->resolveClassLabel($ot, $report->clase ?: 'General')
            : str_replace('+', ' ', (string) ($report->clase ?: 'General'));

        return [
            'name' => $pdf->nombre_archivo,
            'class' => $classLabel,
            'detail' => 'PDF generado · Versión '.$pdf->version,
            'registered_at' => $pdf->created_at?->toISOString(),
            'date_source' => 'Creación de la versión PDF',
            'available' => $available,
            'url' => $available ? route($prefix.'pdf.view', ['id' => $report->id, 'pdf_id' => $pdf->id]) : null,
        ];
    }

    private function reportVersionsUrl(Orden_trabajo $ot, RVisual|RDimensional|RInternoSalida $report, string $type, RVisualPdf|RDimensionalPdf|RInternoSalidaPdf $last): string
    {
        return route('master.priorities.documents.versions', [
            'ot' => $ot->id, 'type' => $type, 'report' => $report->id,
            'before_version' => $last->version, 'before_id' => $last->id,
        ]);
    }

    private function orderedClassLabels(Orden_trabajo $ot): array
    {
        $ot->loadMissing('clases');
        $counts = [];
        foreach ($ot->clases as $cl) {
            $key = $this->normalizeClassKey($cl->nombre, true);
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $labels = [];
        foreach ($ot->clases as $cl) {
            $key = $this->normalizeClassKey($cl->nombre, true);
            $nombre = trim((string) $cl->nombre);
            $tamanio = trim((string) ($cl->tamanio ?? ''));
            $label = ($counts[$key] ?? 0) > 1 && $tamanio !== ''
                ? trim($nombre.' '.$tamanio)
                : $nombre;
            if ($label !== '' && ! in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private function normalizeClassKey(?string $value, bool $stripSize = true): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return 'GENERAL';
        }

        $str = str_replace('+', ' ', $str);
        $str = str_replace('_-_', ' - ', $str);
        $str = str_replace('_', ' ', $str);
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
        if (isset($plurals[$str])) {
            $str = $plurals[$str];
        }

        return $str !== '' ? $str : 'GENERAL';
    }

    private function resolveClassLabel(Orden_trabajo $ot, ?string $rawClass): string
    {
        $clean = str_replace('+', ' ', (string) ($rawClass ?? ''));
        $clean = str_replace('_-_', ' - ', $clean);
        $clean = trim((string) (preg_replace('/\s+/', ' ', $clean) ?? $clean));

        if ($clean === '' || strcasecmp($clean, 'General') === 0) {
            return 'General';
        }
        if (strcasecmp($clean, 'Todas las clases activas') === 0) {
            return 'Todas las clases activas';
        }

        $ot->loadMissing('clases');
        $canonicalLabels = $this->orderedClassLabels($ot);

        // Coincidencia exacta primero (sin quitar tamaño), útil si hay homónimas con distinto tamaño
        $rawWithSize = $this->normalizeClassKey($clean, false);
        $sizeMatches = [];
        foreach ($canonicalLabels as $label) {
            if ($this->normalizeClassKey($label, false) === $rawWithSize) {
                $sizeMatches[] = $label;
            }
        }
        if (count($sizeMatches) === 1) {
            return $sizeMatches[0];
        }

        // Coincidencia normalizada sin tamaño (ej. "MOLDE" o "1_-_MOLDE" o "Molde Chico" -> "1 - MOLDE")
        $rawNoSize = $this->normalizeClassKey($clean, true);
        $baseMatches = [];
        foreach ($canonicalLabels as $label) {
            if ($this->normalizeClassKey($label, true) === $rawNoSize) {
                $baseMatches[] = $label;
            }
        }
        if (count($baseMatches) === 1) {
            return $baseMatches[0];
        }

        return trim(str_replace('_', ' ', $clean));
    }

    private function sortFilesForOrder(Orden_trabajo $ot, array $files): array
    {
        $orderMap = array_flip($this->orderedClassLabels($ot));

        usort($files, static function (array $a, array $b) use ($orderMap): int {
            $ca = $a['class'] ?? 'General';
            $cb = $b['class'] ?? 'General';

            $rankA = $orderMap[$ca] ?? (strcasecmp($ca, 'General') === 0 ? PHP_INT_MAX : PHP_INT_MAX - 1);
            $rankB = $orderMap[$cb] ?? (strcasecmp($cb, 'General') === 0 ? PHP_INT_MAX : PHP_INT_MAX - 1);

            if ($rankA !== $rankB) {
                return $rankA <=> $rankB;
            }
            $classCmp = strnatcasecmp($ca, $cb);
            if ($classCmp !== 0) {
                return $classCmp;
            }
            $nameCmp = strnatcasecmp($a['name'] ?? '', $b['name'] ?? '');
            if ($nameCmp !== 0) {
                return $nameCmp;
            }

            return strnatcasecmp($a['detail'] ?? '', $b['detail'] ?? '');
        });

        return array_values($files);
    }

    private function groupDiskVersionedFiles(array $diskFiles): array
    {
        $versionGroups = [];
        $plainFiles = [];

        foreach ($diskFiles as $file) {
            $name = (string) ($file['name'] ?? '');
            if (preg_match('/^(.+)-V(\d+)\.pdf$/i', $name, $m)) {
                $base = $m[1];
                $ver = (int) $m[2];
                $groupKey = $this->normalizeClassKey($file['class'] ?? 'General', false).'|'.strtolower($base);
                $file['_ver'] = $ver;
                $versionGroups[$groupKey][] = $file;
            } else {
                $plainFiles[] = $file;
            }
        }

        $grouped = [];
        foreach ($versionGroups as $items) {
            usort($items, static fn (array $a, array $b): int => $b['_ver'] <=> $a['_ver']);
            $normalized = array_map(static function (array $item): array {
                $ver = $item['_ver'];
                unset($item['_ver']);
                if (! str_contains((string) ($item['detail'] ?? ''), 'Versión')) {
                    $item['detail'] = trim(($item['detail'] ?? 'PDF generado').' · Versión '.$ver);
                }

                return $item;
            }, $items);

            $latest = array_shift($normalized);
            if ($normalized !== []) {
                $latest['previous_versions'] = $normalized;
            }
            $grouped[] = $latest;
        }

        return array_merge($grouped, $plainFiles);
    }
}
