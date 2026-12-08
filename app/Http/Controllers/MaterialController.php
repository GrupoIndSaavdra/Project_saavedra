<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\SystemLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class MaterialController extends Controller
{
    private const COMPOSICION_DIR = 'materiales_composicion';

    /**
     * Vista principal del Catálogo de Materiales (F-ING-TDM).
     * Acceso: Master (1), Administrador (2), Almacén (7) y Sistemas (10).
     */
    public function index()
    {
        $tableReady = Schema::hasTable('materiales');
        $materialesData = [];

        if ($tableReady) {
            $usageCounts = DB::table('clases')
                ->select('material', DB::raw('COUNT(*) as total'))
                ->whereNotNull('material')
                ->groupBy('material')
                ->pluck('total', 'material')
                ->toArray();

            $materiales = Material::orderBy('id', 'asc')->get();

            foreach ($materiales as $mat) {
                $materialesData[] = $this->formatMaterialPayload(
                    $mat,
                    (int) ($usageCounts[$mat->nombre] ?? 0)
                );
            }
        }

        $usoOptions = array_values(array_unique(array_filter(array_merge(
            Material::USO_OPTIONS,
            array_column($materialesData, 'uso')
        ))));

        $compraOptions = array_values(array_unique(array_filter(array_merge(
            Material::COMPRA_OPTIONS,
            array_column($materialesData, 'compra')
        ))));

        return view('materiales_views.index', [
            'tableReady'     => $tableReady,
            'materialesData' => $materialesData,
            'usoOptions'     => $usoOptions,
            'compraOptions'  => $compraOptions,
        ]);
    }

    /**
     * Alta de un nuevo material en el catálogo (con archivo opcional de composición química).
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre'              => 'required|string|max:80',
            'descripcion'         => 'nullable|string|max:255',
            'uso'                 => 'nullable|string|max:100',
            'compra'              => 'nullable|string|max:50',
            'composicion_archivo' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
        ], [
            'nombre.required'           => 'El nombre o grado del material es obligatorio.',
            'nombre.max'                => 'El nombre del material no puede exceder 80 caracteres.',
            'descripcion.max'           => 'La descripción no puede exceder 255 caracteres.',
            'uso.max'                   => 'El campo Uso no puede exceder 100 caracteres.',
            'compra.max'                => 'El campo Compra no puede exceder 50 caracteres.',
            'composicion_archivo.file'  => 'El archivo de composición química no es válido.',
            'composicion_archivo.mimes' => 'Solo se permiten archivos PDF, JPG, JPEG, PNG o WEBP.',
            'composicion_archivo.max'   => 'El archivo de composición química no debe superar los 10 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = trim((string) $request->input('nombre'));
        $descripcion = $this->cleanNullable($request->input('descripcion'));
        $uso = $this->cleanNullable($request->input('uso'));
        $compra = $this->cleanNullable($request->input('compra'));

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre o grado del material no puede estar vacío.',
            ], 422);
        }

        $duplicate = Material::withTrashed()
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])
            ->first();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe un material registrado con el nombre \"{$duplicate->nombre}\".",
            ], 422);
        }

        $storedFile = null;

        DB::beginTransaction();
        try {
            $user = auth()->user();

            $payload = [
                'nombre'      => $nombre,
                'descripcion' => $descripcion,
                'uso'         => $uso,
                'compra'      => $compra,
                'activo'      => true,
                'created_by'  => $user?->id,
                'updated_by'  => $user?->id,
            ];

            if ($request->hasFile('composicion_archivo') && $this->hasComposicionColumns()) {
                $storedFile = $this->storeComposicionFile($request->file('composicion_archivo'), $nombre);
                $payload['composicion_archivo'] = $storedFile['path'];
                $payload['composicion_nombre'] = $storedFile['original_name'];
                $payload['composicion_mime'] = $storedFile['mime'];
            }

            $material = Material::create($payload);

            $archivoInfo = $storedFile ? " | Archivo: {$storedFile['original_name']}" : '';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Alta de Material',
                'details'        => sprintf(
                    'Se dio de alta el material "%s" (Descripción: %s | Uso: %s | Compra: %s%s).',
                    $material->nombre,
                    $material->descripcion ?? '-',
                    $material->uso ?? '-',
                    $material->compra ?? '-',
                    $archivoInfo
                ),
            ]);

            DB::commit();

            $usageCount = (int) DB::table('clases')
                ->where('material', '=', $material->nombre, 'and')
                ->count();

            return response()->json([
                'success'  => true,
                'message'  => "Material \"{$material->nombre}\" registrado correctamente.",
                'material' => $this->formatMaterialPayload($material, $usageCount),
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($storedFile && Storage::disk('local')->exists($storedFile['path'])) {
                Storage::disk('local')->delete($storedFile['path']);
            }
            Log::error('Fallo al dar de alta material en catálogo', [
                'user_id' => auth()->id(),
                'nombre'  => $nombre,
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al registrar el material. Intente nuevamente.',
            ], 500);
        }
    }

    /**
     * Modificación de un material existente (incluye subir, reemplazar o quitar archivo opcional).
     * Nunca altera retroactivamente las O.T. históricas en `clases`.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $material = Material::find($id);
        if (! $material) {
            return response()->json([
                'success' => false,
                'message' => 'El material solicitado no existe.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre'               => 'required|string|max:80',
            'descripcion'          => 'nullable|string|max:255',
            'uso'                  => 'nullable|string|max:100',
            'compra'               => 'nullable|string|max:50',
            'composicion_archivo'  => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:10240',
            'eliminar_composicion' => 'nullable',
        ], [
            'nombre.required'           => 'El nombre o grado del material es obligatorio.',
            'nombre.max'                => 'El nombre del material no puede exceder 80 caracteres.',
            'descripcion.max'           => 'La descripción no puede exceder 255 caracteres.',
            'uso.max'                   => 'El campo Uso no puede exceder 100 caracteres.',
            'compra.max'                => 'El campo Compra no puede exceder 50 caracteres.',
            'composicion_archivo.file'  => 'El archivo de composición química no es válido.',
            'composicion_archivo.mimes' => 'Solo se permiten archivos PDF, JPG, JPEG, PNG o WEBP.',
            'composicion_archivo.max'   => 'El archivo de composición química no debe superar los 10 MB.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = trim((string) $request->input('nombre'));
        $descripcion = $this->cleanNullable($request->input('descripcion'));
        $uso = $this->cleanNullable($request->input('uso'));
        $compra = $this->cleanNullable($request->input('compra'));

        if ($nombre === '') {
            return response()->json([
                'success' => false,
                'message' => 'El nombre o grado del material no puede estar vacío.',
            ], 422);
        }

        $duplicate = Material::withTrashed()
            ->where('id', '!=', $material->id, 'and')
            ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre, 'UTF-8')])
            ->first();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe otro material registrado con el nombre \"{$duplicate->nombre}\".",
            ], 422);
        }

        $oldPath = $material->composicion_archivo;
        $storedFile = null;
        $shouldDeleteOld = false;
        $fileAuditNote = '';

        DB::beginTransaction();
        try {
            $user = auth()->user();

            $anterior = [
                'nombre'      => $material->nombre,
                'descripcion' => $material->descripcion ?? '-',
                'uso'         => $material->uso ?? '-',
                'compra'      => $material->compra ?? '-',
            ];

            $material->nombre = $nombre;
            $material->descripcion = $descripcion;
            $material->uso = $uso;
            $material->compra = $compra;

            if ($this->hasComposicionColumns()) {
                if ($request->hasFile('composicion_archivo')) {
                    $storedFile = $this->storeComposicionFile($request->file('composicion_archivo'), $nombre);
                    $material->composicion_archivo = $storedFile['path'];
                    $material->composicion_nombre = $storedFile['original_name'];
                    $material->composicion_mime = $storedFile['mime'];
                    $shouldDeleteOld = ! empty($oldPath);
                    $fileAuditNote = $shouldDeleteOld
                        ? " | Archivo reemplazado por: {$storedFile['original_name']}"
                        : " | Archivo adjuntado: {$storedFile['original_name']}";
                } elseif ($request->boolean('eliminar_composicion') && ! empty($oldPath)) {
                    $prevFileName = $material->composicion_nombre ?? basename($oldPath);
                    $material->composicion_archivo = null;
                    $material->composicion_nombre = null;
                    $material->composicion_mime = null;
                    $shouldDeleteOld = true;
                    $fileAuditNote = " | Archivo eliminado: {$prevFileName}";
                }
            }

            $material->updated_by = $user?->id;
            $material->save();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => 'Modificación de Material',
                'details'        => sprintf(
                    'Material #%d modificado. Antes: [%s | %s | %s | %s] -> Después: [%s | %s | %s | %s]%s.',
                    $material->id,
                    $anterior['nombre'],
                    $anterior['descripcion'],
                    $anterior['uso'],
                    $anterior['compra'],
                    $material->nombre,
                    $material->descripcion ?? '-',
                    $material->uso ?? '-',
                    $material->compra ?? '-',
                    $fileAuditNote
                ),
            ]);

            DB::commit();

            if ($shouldDeleteOld && $oldPath && Storage::disk('local')->exists($oldPath)) {
                Storage::disk('local')->delete($oldPath);
            }

            $usageCount = (int) DB::table('clases')
                ->where('material', '=', $material->nombre, 'and')
                ->count();

            return response()->json([
                'success'  => true,
                'message'  => "Material \"{$material->nombre}\" actualizado correctamente.",
                'material' => $this->formatMaterialPayload($material, $usageCount),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($storedFile && Storage::disk('local')->exists($storedFile['path'])) {
                Storage::disk('local')->delete($storedFile['path']);
            }
            Log::error('Fallo al modificar material en catálogo', [
                'user_id'     => auth()->id(),
                'material_id' => $id,
                'error'       => $e->getMessage(),
                'trace'       => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al actualizar el material. Intente nuevamente.',
            ], 500);
        }
    }

    /**
     * Sirve de forma protegida el archivo de composición química (inline para visor o descarga).
     */
    public function verComposicion(Request $request, int $id)
    {
        $material = Material::find($id);
        if (! $material || ! $material->hasComposicion()) {
            abort(404, 'Este material no tiene archivo de composición química registrado.');
        }

        if (! Storage::disk('local')->exists($material->composicion_archivo)) {
            abort(404, 'El archivo físico de composición química no se encontró en el servidor.');
        }

        $displayName = $material->composicion_nombre ?: basename($material->composicion_archivo);
        $safeDownloadName = preg_replace('/[^A-Za-z0-9_\-\.\s\(\)]/', '_', $displayName) ?: basename($material->composicion_archivo);

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($material->composicion_archivo, $safeDownloadName);
        }

        $fullPath = Storage::disk('local')->path($material->composicion_archivo);
        $mime = $material->composicion_mime
            ?: Storage::disk('local')->mimeType($material->composicion_archivo)
            ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'inline; filename="' . $safeDownloadName . '"',
            'Cache-Control'       => 'private, no-cache, must-revalidate',
        ]);
    }

    /**
     * Baja lógica o reactivación de un material (protege trazabilidad histórica).
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $material = Material::find($id);
        if (! $material) {
            return response()->json([
                'success' => false,
                'message' => 'El material solicitado no existe.',
            ], 404);
        }

        // Salvaguarda operativa: impedir desactivar el último material activo del catálogo
        if ($material->activo) {
            $activeCount = Material::activos()->count();
            if ($activeCount <= 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Debe permanecer al menos un material activo en el catálogo para las Órdenes de Trabajo.',
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $nuevoEstado = ! $material->activo;

            $material->activo = $nuevoEstado;
            $material->updated_by = $user?->id;
            $material->save();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? (string) ($user?->id ?? 'SISTEMA'),
                'action'         => $nuevoEstado ? 'Reactivación de Material' : 'Baja de Material',
                'details'        => $nuevoEstado
                    ? "Se reactivó el material \"{$material->nombre}\" (#{$material->id}) en el catálogo."
                    : "Se dio de baja lógica el material \"{$material->nombre}\" (#{$material->id}). Las O.T. históricas conservan su registro intacto.",
            ]);

            DB::commit();

            $usageCount = (int) DB::table('clases')
                ->where('material', '=', $material->nombre, 'and')
                ->count();

            return response()->json([
                'success'  => true,
                'message'  => $nuevoEstado
                    ? "Material \"{$material->nombre}\" reactivado correctamente."
                    : "Material \"{$material->nombre}\" desactivado correctamente.",
                'material' => $this->formatMaterialPayload($material, $usageCount),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Fallo al cambiar estado de material en catálogo', [
                'user_id'     => auth()->id(),
                'material_id' => $id,
                'error'       => $e->getMessage(),
                'trace'       => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al cambiar el estado del material. Intente nuevamente.',
            ], 500);
        }
    }

    /**
     * Almacena el archivo de composición química en Storage local seguro.
     */
    private function storeComposicionFile($file, string $nombreMaterial): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $slug = Str::slug($nombreMaterial, '_') ?: 'material';
        $safeFilename = sprintf('%s_%s_%s.%s', $slug, now()->format('YmdHis'), Str::random(6), $ext);
        $path = Storage::disk('local')->putFileAs(self::COMPOSICION_DIR, $file, $safeFilename);

        return [
            'path'          => $path,
            'original_name' => mb_substr((string) $file->getClientOriginalName(), 0, 250, 'UTF-8'),
            'mime'          => (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: 'application/octet-stream'),
        ];
    }

    /**
     * Verifica si las columnas de composición química ya existen en la tabla.
     */
    private function hasComposicionColumns(): bool
    {
        return Schema::hasColumn('materiales', 'composicion_archivo')
            && Schema::hasColumn('materiales', 'composicion_nombre')
            && Schema::hasColumn('materiales', 'composicion_mime');
    }

    /**
     * Normaliza campos opcionales de texto.
     */
    private function cleanNullable($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Estructura estándar del registro de material para la vista y respuestas AJAX.
     */
    private function formatMaterialPayload(Material $material, int $usageCount): array
    {
        $hasFile = $material->hasComposicion();

        return [
            'id'                 => $material->id,
            'nombre'             => $material->nombre,
            'descripcion'        => $material->descripcion ?? '',
            'uso'                => $material->uso ?? '',
            'compra'             => $material->compra ?? '',
            'has_composicion'    => $hasFile,
            'composicion_nombre' => $material->composicion_nombre ?? '',
            'composicion_mime'   => $material->composicion_mime ?? '',
            'composicion_tipo'   => $material->getComposicionTipo(),
            'composicion_url'    => $hasFile ? route('materiales.composicion', ['id' => $material->id]) : '',
            'activo'             => (bool) $material->activo,
            'usage_count'        => $usageCount,
            'updated_at'         => $material->updated_at ? $material->updated_at->format('d/m/Y H:i') : '-',
        ];
    }
}
