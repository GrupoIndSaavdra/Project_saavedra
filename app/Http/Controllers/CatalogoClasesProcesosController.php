<?php

namespace App\Http\Controllers;

use App\Models\CatalogoClase;
use App\Models\CatalogoProceso;
use App\Models\SystemLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CatalogoClasesProcesosController extends Controller
{
    public const BASE_TYPE_OPTIONS = [
        ''                  => 'Estándar / Sin perfil especial',
        'Molde'             => 'Molde',
        'Bombillo'          => 'Bombillo',
        'Fondo'             => 'Fondo (PTA juego completo)',
        'Obturador'         => 'Obturador (PTA juego completo)',
        'Corona'            => 'Corona',
        'Plato'             => 'Plato',
        'Embudo'            => 'Embudo',
        'Cabeza de Soplo'   => 'Cabeza de Soplo',
        'Candado Obturador' => 'Candado Obturador (Tabla Candado)',
    ];

    /**
     * Vista administrativa del Catálogo de Clases y Procesos.
     * Acceso exclusivo: Master (1) y Sistemas (10 / 0).
     */
    public function index()
    {
        $tablesReady = Schema::hasTable('catalogo_clases')
            && Schema::hasTable('catalogo_procesos')
            && Schema::hasTable('catalogo_clase_proceso');

        $clasesData = [];
        $procesosData = [];

        if ($tablesReady) {
            $clasesData = $this->buildClasesPayload();
            $procesosData = $this->buildProcesosPayload();
        }

        return view('catalogo_views.clases_procesos', [
            'tablesReady'     => $tablesReady,
            'clasesData'      => $clasesData,
            'procesosData'    => $procesosData,
            'baseTypeOptions' => self::BASE_TYPE_OPTIONS,
        ]);
    }

    /**
     * Alta de una nueva clase en el catálogo con su plantilla de procesos.
     */
    public function storeClase(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'orden'              => 'nullable|integer|min:1|max:999',
            'nombre'             => 'required|string|max:120',
            'prefijo'            => 'nullable|string|max:20',
            'tipo_base'          => 'nullable|string|max:60',
            'requiere_soldadura' => 'nullable|boolean',
            'procesos'           => 'nullable|array',
            'procesos.*'         => 'integer|exists:catalogo_procesos,id',
        ], [
            'nombre.required' => 'El nombre de la clase es obligatorio.',
            'nombre.max'      => 'El nombre no puede exceder 120 caracteres.',
            'orden.integer'   => 'El número de clase debe ser un entero positivo.',
            'orden.min'       => 'El número de clase debe ser mayor o igual a 1.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = mb_strtoupper(trim((string) $request->input('nombre')), 'UTF-8');
        $nombre = trim((string) preg_replace('/^\d+\s*-\s*/u', '', $nombre));
        if ($nombre === '') {
            return response()->json(['success' => false, 'message' => 'El nombre de la clase no puede estar vacío.'], 422);
        }

        $dup = CatalogoClase::whereRaw('UPPER(nombre) = ?', [$nombre])->first();
        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe una clase registrada con el nombre \"{$dup->nombre}\".",
            ], 422);
        }

        $prefijo = trim((string) $request->input('prefijo', ''));
        if ($prefijo === '') {
            $prefijo = mb_strtoupper(mb_substr($nombre, 0, 3, 'UTF-8'), 'UTF-8');
        } else {
            $prefijo = mb_strtoupper($prefijo, 'UTF-8');
        }

        $tipoBase = trim((string) $request->input('tipo_base', ''));
        $tipoBase = $tipoBase !== '' ? $tipoBase : null;
        $procesoIds = array_values(array_unique(array_map('intval', (array) $request->input('procesos', []))));

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $requestedOrden = $request->filled('orden') ? (int) $request->input('orden') : (((int) CatalogoClase::max('orden')) + 1);
            $dupOrden = CatalogoClase::where('orden', '=', $requestedOrden, 'and')->first();
            if ($dupOrden) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => "El número #{$requestedOrden} ya está asignado a \"{$dupOrden->nombre}\". Elige un número libre (ej. 19–29, 39, 45–49 o 57+).",
                ], 422);
            }

            $clase = CatalogoClase::create([
                'orden'              => $requestedOrden,
                'nombre'             => $nombre,
                'prefijo'            => $prefijo,
                'tipo_base'          => $tipoBase,
                'requiere_soldadura' => (bool) $request->boolean('requiere_soldadura'),
                'activo'             => true,
                'created_by'         => $user?->id,
                'updated_by'         => $user?->id,
            ]);

            $this->syncClaseProcesos($clase, $procesoIds);

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Clases: Alta',
                'details'        => "Se creó la clase #{$clase->orden} - {$clase->nombre} (prefijo: {$clase->prefijo}, procesos plantilla: " . count($procesoIds) . ').',
                'clase'          => $clase->etiqueta_oficial,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success' => true,
                'message' => "Clase \"{$clase->etiqueta_oficial}\" creada correctamente.",
                'clases'  => $this->buildClasesPayload(),
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al crear clase en catálogo', [
                'user_id' => auth()->id(),
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al crear la clase en el catálogo.'], 500);
        }
    }

    /**
     * Edición de una clase del catálogo y su plantilla de procesos.
     */
    public function updateClase(Request $request, int $id): JsonResponse
    {
        $clase = CatalogoClase::with('procesos')->find($id);
        if (! $clase) {
            return response()->json(['success' => false, 'message' => 'Clase no encontrada.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'orden'              => 'nullable|integer|min:1|max:999',
            'nombre'             => 'required|string|max:120',
            'prefijo'            => 'nullable|string|max:20',
            'tipo_base'          => 'nullable|string|max:60',
            'requiere_soldadura' => 'nullable|boolean',
            'procesos'           => 'nullable|array',
            'procesos.*'         => 'integer|exists:catalogo_procesos,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $nombre = mb_strtoupper(trim((string) $request->input('nombre')), 'UTF-8');
        $nombre = trim((string) preg_replace('/^\d+\s*-\s*/u', '', $nombre));
        if ($nombre === '') {
            return response()->json(['success' => false, 'message' => 'El nombre de la clase no puede estar vacío.'], 422);
        }

        $dup = CatalogoClase::where('id', '!=', $clase->id)
            ->whereRaw('UPPER(nombre) = ?', [$nombre])
            ->first();
        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe otra clase registrada como \"{$dup->nombre}\".",
            ], 422);
        }

        $links = $this->countClaseLinks($clase);
        if ($links > 0 && $nombre !== mb_strtoupper(trim($clase->nombre), 'UTF-8')) {
            return response()->json([
                'success' => false,
                'message' => "No se puede renombrar \"{$clase->nombre}\" porque ya tiene {$links} vínculo(s) en OTs/historial. Puedes modificar su plantilla de procesos, prefijo o desactivarla.",
            ], 422);
        }

        $newOrden = $request->filled('orden') ? (int) $request->input('orden') : (int) $clase->orden;
        if ($newOrden !== (int) $clase->orden) {
            if ($links > 0) {
                return response()->json([
                    'success' => false,
                    'message' => "No se puede cambiar el número #{$clase->orden} de \"{$clase->nombre}\" porque ya tiene {$links} vínculo(s) en OTs/historial.",
                ], 422);
            }
            $dupOrden = CatalogoClase::where('id', '!=', $clase->id)->where('orden', '=', $newOrden, 'and')->first();
            if ($dupOrden) {
                return response()->json([
                    'success' => false,
                    'message' => "El número #{$newOrden} ya está asignado a \"{$dupOrden->nombre}\".",
                ], 422);
            }
        }

        $prefijo = mb_strtoupper(trim((string) $request->input('prefijo', $clase->prefijo ?? '')), 'UTF-8');
        $tipoBase = trim((string) $request->input('tipo_base', ''));
        $tipoBase = $tipoBase !== '' ? $tipoBase : null;
        $procesoIds = array_values(array_unique(array_map('intval', (array) $request->input('procesos', []))));

        $beforeProcs = $clase->procesos->pluck('nombre_display')->all();

        DB::beginTransaction();
        try {
            $user = auth()->user();

            $clase->update([
                'orden'              => $newOrden,
                'nombre'             => $nombre,
                'prefijo'            => $prefijo !== '' ? $prefijo : $clase->prefijo,
                'tipo_base'          => $tipoBase,
                'requiere_soldadura' => (bool) $request->boolean('requiere_soldadura'),
                'updated_by'         => $user?->id,
            ]);

            $this->syncClaseProcesos($clase, $procesoIds);
            $afterProcs = $clase->fresh('procesos')->procesos->pluck('nombre_display')->all();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Clases: Edición',
                'details'        => "Se actualizó #{$clase->orden} - {$clase->nombre}. Procesos antes: [" . implode(', ', $beforeProcs) . '] | después: [' . implode(', ', $afterProcs) . '].',
                'clase'          => $clase->etiqueta_oficial,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => "Clase \"{$clase->etiqueta_oficial}\" actualizada correctamente.",
                'clases'   => $this->buildClasesPayload(),
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al actualizar clase en catálogo', [
                'user_id' => auth()->id(),
                'clase_id' => $id,
                'error'   => $e->getMessage(),
                'trace'   => $e->getTraceAsString(),
            ]);

            return response()->json(['success' => false, 'message' => 'Error al actualizar la clase.'], 500);
        }
    }

    /**
     * Activa o desactiva una clase del catálogo.
     */
    public function toggleClase(int $id): JsonResponse
    {
        $clase = CatalogoClase::find($id);
        if (! $clase) {
            return response()->json(['success' => false, 'message' => 'Clase no encontrada.'], 404);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $nuevoEstado = ! $clase->activo;
            $clase->update([
                'activo'     => $nuevoEstado,
                'updated_by' => $user?->id,
            ]);

            $accion = $nuevoEstado ? 'Reactivación' : 'Desactivación';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => "Catálogo Clases: {$accion}",
                'details'        => "{$accion} de la clase #{$clase->orden} - {$clase->nombre}.",
                'clase'          => $clase->etiqueta_oficial,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success' => true,
                'message' => $nuevoEstado
                    ? "Clase \"{$clase->etiqueta_oficial}\" reactivada."
                    : "Clase \"{$clase->etiqueta_oficial}\" desactivada. Ya no aparecerá al crear nuevas OTs.",
                'clases'  => $this->buildClasesPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al cambiar estado de clase', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'No se pudo cambiar el estado de la clase.'], 500);
        }
    }

    /**
     * Elimina físicamente una clase SOLO si no tiene ningún vínculo con OTs ni historial.
     */
    public function destroyClase(int $id): JsonResponse
    {
        $clase = CatalogoClase::find($id);
        if (! $clase) {
            return response()->json(['success' => false, 'message' => 'Clase no encontrada.'], 404);
        }

        $links = $this->countClaseLinks($clase);
        if ($links > 0) {
            return response()->json([
                'success' => false,
                'message' => "No se puede eliminar \"{$clase->etiqueta_oficial}\" porque tiene {$links} vínculo(s) registrados en OTs o historial. Use la opción Desactivar.",
            ], 422);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $label = $clase->etiqueta_oficial;
            $clase->procesos()->detach();
            $clase->delete();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Clases: Eliminación',
                'details'        => "Se eliminó definitivamente la clase sin vínculos: {$label}.",
                'clase'          => $label,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => "Clase \"{$label}\" eliminada definitivamente.",
                'clases'   => $this->buildClasesPayload(),
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al eliminar clase del catálogo', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Error al eliminar la clase.'], 500);
        }
    }

    /**
     * Alta de un nuevo proceso personalizado (Camino A: captura simple sin cotas en tabla genérica).
     */
    public function storeProceso(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'nombre_display'  => 'required|string|max:120',
            'orden_secuencia' => 'nullable|integer|min:1|max:999',
        ], [
            'nombre_display.required' => 'El nombre del proceso es obligatorio.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $display = trim((string) $request->input('nombre_display'));
        if ($display === '') {
            return response()->json(['success' => false, 'message' => 'El nombre del proceso no puede estar vacío.'], 422);
        }

        $dup = CatalogoProceso::whereRaw('LOWER(nombre_display) = ?', [mb_strtolower($display, 'UTF-8')])->first();
        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe un proceso registrado como \"{$dup->nombre_display}\".",
            ], 422);
        }

        $baseSlug = 'custom_' . Str::slug($display, '_');
        if ($baseSlug === 'custom_') {
            $baseSlug = 'custom_proc_' . time();
        }
        $clave = $baseSlug;
        $suffix = 2;
        while (CatalogoProceso::where('clave_columna', '=', $clave, 'and')->exists()) {
            $clave = $baseSlug . '_' . $suffix;
            $suffix++;
        }

        $orden = (int) ($request->input('orden_secuencia') ?: (((int) CatalogoProceso::max('orden_secuencia')) + 1));

        DB::beginTransaction();
        try {
            $user = auth()->user();

            $proceso = CatalogoProceso::create([
                'clave_columna'     => $clave,
                'nombre_display'    => $display,
                'orden_secuencia'   => $orden,
                'tiene_cotas'       => false,
                'tiene_subprocesos' => false,
                'es_nativo'         => false,
                'activo'            => true,
                'created_by'        => $user?->id,
                'updated_by'        => $user?->id,
            ]);

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Procesos: Alta',
                'details'        => "Se creó el proceso personalizado \"{$proceso->nombre_display}\" (clave: {$proceso->clave_columna}, orden: {$proceso->orden_secuencia}).",
                'proceso'        => $proceso->nombre_display,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => "Proceso \"{$proceso->nombre_display}\" creado correctamente (captura simple sin cotas).",
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al crear proceso en catálogo', ['error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Error al crear el proceso.'], 500);
        }
    }

    /**
     * Edición de un proceso del catálogo (clave_columna nativa es inmutable).
     */
    public function updateProceso(Request $request, int $id): JsonResponse
    {
        $proceso = CatalogoProceso::find($id);
        if (! $proceso) {
            return response()->json(['success' => false, 'message' => 'Proceso no encontrado.'], 404);
        }

        $validator = Validator::make($request->all(), [
            'nombre_display'  => 'required|string|max:120',
            'orden_secuencia' => 'required|integer|min:1|max:999',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        $display = trim((string) $request->input('nombre_display'));
        $orden = (int) $request->input('orden_secuencia');

        $dup = CatalogoProceso::where('id', '!=', $proceso->id)
            ->whereRaw('LOWER(nombre_display) = ?', [mb_strtolower($display, 'UTF-8')])
            ->first();
        if ($dup) {
            return response()->json([
                'success' => false,
                'message' => "Ya existe otro proceso llamado \"{$dup->nombre_display}\".",
            ], 422);
        }

        // Para procesos nativos o personalizados con historial, bloquear cambio de nombre_display para proteger trazabilidad en metas/piezas
        $links = $this->countProcesoLinks($proceso);
        if (($proceso->es_nativo || $links > 0) && $display !== $proceso->nombre_display) {
            return response()->json([
                'success' => false,
                'message' => "No se puede renombrar \"{$proceso->nombre_display}\" porque es un proceso nativo o ya cuenta con historial ({$links} vínculo(s)). Solo puede editar su orden de secuencia o desactivarlo.",
            ], 422);
        }

        $beforeOrden = $proceso->orden_secuencia;
        $beforeName = $proceso->nombre_display;

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $proceso->update([
                'nombre_display'  => $display,
                'orden_secuencia' => $orden,
                'updated_by'      => $user?->id,
            ]);

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Procesos: Edición',
                'details'        => "Se actualizó proceso \"{$beforeName}\" -> \"{$proceso->nombre_display}\" (orden: {$beforeOrden} -> {$proceso->orden_secuencia}).",
                'proceso'        => $proceso->nombre_display,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => "Proceso \"{$proceso->nombre_display}\" actualizado.",
                'clases'   => $this->buildClasesPayload(),
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al actualizar proceso', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Error al actualizar el proceso.'], 500);
        }
    }

    /**
     * Activa o desactiva un proceso del catálogo.
     */
    public function toggleProceso(int $id): JsonResponse
    {
        $proceso = CatalogoProceso::find($id);
        if (! $proceso) {
            return response()->json(['success' => false, 'message' => 'Proceso no encontrado.'], 404);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $nuevoEstado = ! $proceso->activo;
            $proceso->update([
                'activo'     => $nuevoEstado,
                'updated_by' => $user?->id,
            ]);

            $accion = $nuevoEstado ? 'Reactivación' : 'Desactivación';
            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => "Catálogo Procesos: {$accion}",
                'details'        => "{$accion} del proceso \"{$proceso->nombre_display}\" ({$proceso->clave_columna}).",
                'proceso'        => $proceso->nombre_display,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => $nuevoEstado
                    ? "Proceso \"{$proceso->nombre_display}\" reactivado."
                    : "Proceso \"{$proceso->nombre_display}\" desactivado.",
                'clases'   => $this->buildClasesPayload(),
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al cambiar estado de proceso', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Error al cambiar estado del proceso.'], 500);
        }
    }

    /**
     * Elimina físicamente un proceso SOLO si NO es nativo y tiene 0 vínculos.
     */
    public function destroyProceso(int $id): JsonResponse
    {
        $proceso = CatalogoProceso::find($id);
        if (! $proceso) {
            return response()->json(['success' => false, 'message' => 'Proceso no encontrado.'], 404);
        }

        if ($proceso->es_nativo) {
            return response()->json([
                'success' => false,
                'message' => "El proceso \"{$proceso->nombre_display}\" es un proceso nativo del sistema y no puede eliminarse; utilice Desactivar.",
            ], 422);
        }

        $links = $this->countProcesoLinks($proceso);
        if ($links > 0) {
            return response()->json([
                'success' => false,
                'message' => "No se puede eliminar \"{$proceso->nombre_display}\" porque tiene {$links} vínculo(s) activos o históricos. Use Desactivar.",
            ], 422);
        }

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $name = $proceso->nombre_display;
            $proceso->delete();

            SystemLog::create([
                'user_matricula' => $user?->matricula ?? 'SYSTEM',
                'action'         => 'Catálogo Procesos: Eliminación',
                'details'        => "Se eliminó definitivamente el proceso personalizado sin vínculos: {$name}.",
                'proceso'        => $name,
                'h_inicio'       => now()->format('H:i:s'),
                'h_termino'      => now()->format('H:i:s'),
            ]);

            DB::commit();
            CatalogoClase::clearCache();

            return response()->json([
                'success'  => true,
                'message'  => "Proceso \"{$name}\" eliminado definitivamente.",
                'procesos' => $this->buildProcesosPayload(),
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al eliminar proceso', ['id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'Error al eliminar el proceso.'], 500);
        }
    }

    /**
     * Sincroniza los procesos de plantilla respetando el orden_secuencia de cada proceso.
     *
     * @param  int[]  $procesoIds
     */
    private function syncClaseProcesos(CatalogoClase $clase, array $procesoIds): void
    {
        if (empty($procesoIds)) {
            $clase->procesos()->sync([]);

            return;
        }

        $ordered = CatalogoProceso::whereIn('id', $procesoIds, 'and', false)
            ->orderBy('orden_secuencia', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $sync = [];
        foreach ($ordered as $idx => $proc) {
            $sync[$proc->id] = ['orden' => $idx + 1];
        }

        $clase->procesos()->sync($sync);
    }

    /**
     * Cuenta los vínculos reales de una clase en OTs (`clases`) y en `fundicion_history`.
     */
    private function countClaseLinks(CatalogoClase $clase): int
    {
        $byFk = DB::table('clases')
            ->where('catalogo_clase_id', '=', $clase->id, 'and')
            ->count();

        $upperName = mb_strtoupper(trim($clase->nombre), 'UTF-8');
        $byName = DB::table('clases')
            ->whereNull('catalogo_clase_id')
            ->where(function ($q) use ($upperName, $clase) {
                $q->whereRaw('UPPER(nombre) = ?', [$upperName])
                    ->orWhereRaw('UPPER(nombre) = ?', [$clase->etiqueta_oficial])
                    ->orWhereRaw('UPPER(nombre) LIKE ?', ['% - ' . $upperName]);
            })
            ->count();

        $inHistory = 0;
        if (Schema::hasTable('fundicion_history')) {
            $inHistory = DB::table('fundicion_history')
                ->whereNotNull('ayudas_config')
                ->whereRaw('UPPER(ayudas_config) LIKE ?', ['%' . $upperName . '%'])
                ->count();
        }

        return $byFk + $byName + $inHistory;
    }

    /**
     * Cuenta todos los vínculos reales de un proceso (plantillas, OTs, metas, piezas, tiempos, fechas).
     */
    private function countProcesoLinks(CatalogoProceso $proceso): int
    {
        $total = DB::table('catalogo_clase_proceso')
            ->where('catalogo_proceso_id', '=', $proceso->id, 'and')
            ->count();

        if (Schema::hasTable('clase_procesos_custom')) {
            $total += DB::table('clase_procesos_custom')
                ->where('catalogo_proceso_id', '=', $proceso->id, 'and')
                ->count();
        }

        if ($proceso->es_nativo && in_array($proceso->clave_columna, CatalogoProceso::NATIVE_COLUMNS, true)) {
            $col = $proceso->clave_columna;
            if (Schema::hasColumn('procesos', $col)) {
                $total += DB::table('procesos')->where($col, '>', 0, 'and')->count();
            }
        }

        $total += DB::table('metas')
            ->where('proceso', '=', $proceso->nombre_display, 'and')
            ->orWhere('proceso', 'like', $proceso->nombre_display . '_%')
            ->count();

        $total += DB::table('piezas')
            ->where('proceso', '=', $proceso->nombre_display, 'and')
            ->orWhere('proceso', 'like', $proceso->nombre_display . '_%')
            ->count();

        if (Schema::hasTable('proceso_generico')) {
            $total += DB::table('proceso_generico')
                ->where('catalogo_proceso_id', '=', $proceso->id, 'and')
                ->count();
        }

        return $total;
    }

    /**
     * Construye el payload JSON de clases con conteo real de vínculos (sin N+1 costosos).
     */
    private function buildClasesPayload(): array
    {
        $clases = CatalogoClase::with('procesos')
            ->orderBy('orden', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $fkCounts = DB::table('clases')
            ->select('catalogo_clase_id', DB::raw('COUNT(*) as total'))
            ->whereNotNull('catalogo_clase_id')
            ->groupBy('catalogo_clase_id')
            ->pluck('total', 'catalogo_clase_id')
            ->toArray();

        $unlinkedNames = DB::table('clases')
            ->whereNull('catalogo_clase_id')
            ->pluck('nombre')
            ->map(fn ($n) => mb_strtoupper(trim((string) preg_replace('/^\d+\s*-\s*/u', '', (string) $n)), 'UTF-8'))
            ->countBy()
            ->toArray();

        $result = [];
        foreach ($clases as $c) {
            $upper = mb_strtoupper(trim($c->nombre), 'UTF-8');
            $links = (int) ($fkCounts[$c->id] ?? 0) + (int) ($unlinkedNames[$upper] ?? 0);

            $result[] = [
                'id'                 => $c->id,
                'orden'              => $c->orden,
                'etiqueta_oficial'   => $c->etiqueta_oficial,
                'nombre'             => $c->nombre,
                'prefijo'            => $c->prefijo ?? '',
                'tipo_base'          => $c->tipo_base ?? '',
                'requiere_soldadura' => (bool) $c->requiere_soldadura,
                'activo'             => (bool) $c->activo,
                'links_count'        => $links,
                'can_delete'         => $links === 0,
                'procesos'           => $c->procesos->map(fn ($p) => [
                    'id'             => $p->id,
                    'clave_columna'  => $p->clave_columna,
                    'nombre_display' => $p->nombre_display,
                    'activo'         => (bool) $p->activo,
                    'es_nativo'      => (bool) $p->es_nativo,
                ])->values()->all(),
            ];
        }

        return $result;
    }

    /**
     * Construye el payload JSON de procesos con conteo real de vínculos.
     */
    private function buildProcesosPayload(): array
    {
        $procesos = CatalogoProceso::orderBy('orden_secuencia', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $templateCounts = DB::table('catalogo_clase_proceso')
            ->select('catalogo_proceso_id', DB::raw('COUNT(*) as total'))
            ->groupBy('catalogo_proceso_id')
            ->pluck('total', 'catalogo_proceso_id')
            ->toArray();

        $customOtCounts = Schema::hasTable('clase_procesos_custom')
            ? DB::table('clase_procesos_custom')
                ->select('catalogo_proceso_id', DB::raw('COUNT(*) as total'))
                ->groupBy('catalogo_proceso_id')
                ->pluck('total', 'catalogo_proceso_id')
                ->toArray()
            : [];

        $metasCounts = DB::table('metas')
            ->select(DB::raw("SUBSTRING_INDEX(proceso, '_', 1) as base_proc"), DB::raw('COUNT(*) as total'))
            ->groupBy('base_proc')
            ->pluck('total', 'base_proc')
            ->toArray();

        $result = [];
        foreach ($procesos as $p) {
            $tpl = (int) ($templateCounts[$p->id] ?? 0);
            $otUse = (int) ($customOtCounts[$p->id] ?? 0) + (int) ($metasCounts[$p->nombre_display] ?? 0);
            $links = $tpl + $otUse;

            $result[] = [
                'id'                => $p->id,
                'clave_columna'     => $p->clave_columna,
                'nombre_display'    => $p->nombre_display,
                'orden_secuencia'   => $p->orden_secuencia,
                'tiene_cotas'       => (bool) $p->tiene_cotas,
                'tiene_subprocesos' => (bool) $p->tiene_subprocesos,
                'es_nativo'         => (bool) $p->es_nativo,
                'activo'            => (bool) $p->activo,
                'clases_count'      => $tpl,
                'links_count'       => $links,
                'can_delete'        => (! $p->es_nativo) && $links === 0,
            ];
        }

        return $result;
    }
}
