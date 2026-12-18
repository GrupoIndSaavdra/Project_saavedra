<?php

namespace App\Http\Controllers;

use App\Models\CalidadMaquinadoDoc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * CalidadMaquinadosController
 *
 * Vista de solo lectura para el perfil de Calidad.
 * Muestra los documentos de Maquinados (Dibujos y Ayudas Visuales)
 * indexados por el comando calidad:sync-maquinados.
 *
 * Acceso restringido al perfil de Calidad (perfil = 4) y Administrador (perfil = 1).
 */
class CalidadMaquinadosController extends Controller
{
    /**
     * Perfiles de usuario con acceso.
     * 1 = Master | 2 = Admin | 3 = Supervisor | 4 = Ing | 5 = Diseño | 7 = Almacen | 8 = Calidad | 10 = Sistemas
     */
    private const PERFILES_PERMITIDOS = ['1', '2', '7', '8', '10', '0'];

    // =========================================================================
    // GATE DE ACCESO
    // =========================================================================

    private function verificarAcceso(): void
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();
        $puestoNombre = strtoupper(trim((string) ($user->puestoInfo->nombre ?? '')));

        $tieneAcceso = $user && (
            in_array((string) $user->perfil, self::PERFILES_PERMITIDOS, true) ||
            str_contains($puestoNombre, 'SISTEMAS')
        );

        if (! $tieneAcceso) {
            abort(403, 'Acceso restringido. Solo Calidad y Administradores pueden ver esta sección.');
        }
    }

    // =========================================================================
    // VISTA PRINCIPAL
    // =========================================================================

    /**
     * Muestra la interfaz de solo lectura con las tres tablas:
     *   1. Dibujos de Maquinados (activos)
     *   2. Ayudas Visuales (activas)
     *   3. Documentos Inactivos (todos los tipos)
     */
    public function index(Request $request)
    {
        $this->verificarAcceso();

        // ── Parámetros de filtro ──────────────────────────────────────────────
        $filtroOt = trim($request->query('ot', ''));
        $filtroClase = trim($request->query('clase', ''));
        $filtroProceso = trim($request->query('proceso', ''));
        $desde = $request->query('desde', '');
        $hasta = $request->query('hasta', '');

        // ── Query base con filtros compartidos (Clase y Fechas) ──────────────
        $queryBase = CalidadMaquinadoDoc::query()
            ->when($filtroClase !== '', fn ($q) => $q->where('clase', '=', $filtroClase, 'and'))
            ->when($desde !== '', fn ($q) => $q->whereDate('fecha_archivo', '>=', $desde))
            ->when($hasta !== '', fn ($q) => $q->whereDate('fecha_archivo', '<=', $hasta));

        // ── Tabla 1: Dibujos activos (filtra por OT y Clase, sin Proceso) ────
        $dibujos = (clone $queryBase)
            ->when($filtroOt !== '', fn ($q) => $q->where('ot', '=', $filtroOt, 'and'))
            ->where('tipo', '=', 'dibujo', 'and')
            ->where('estado', '=', 'activo', 'and')
            ->orderBy('ot')
            ->orderBy('nombre_archivo')
            ->get();

        // ── Tabla 2: Ayudas activas (filtra por Clase y Proceso, sin OT) ─────
        $ayudas = (clone $queryBase)
            ->when($filtroProceso !== '', fn ($q) => $q->where('proceso', '=', $filtroProceso, 'and'))
            ->where('tipo', '=', 'ayuda', 'and')
            ->where('estado', '=', 'activo', 'and')
            ->orderBy('ot')
            ->orderBy('nombre_archivo')
            ->get();

        // ── Tabla 3: Inactivos (ambos tipos) ─────────────────────────────────
        $inactivos = (clone $queryBase)
            ->when($filtroOt !== '', fn ($q) => $q->where('ot', '=', $filtroOt, 'and'))
            ->when($filtroProceso !== '', fn ($q) => $q->where('proceso', '=', $filtroProceso, 'and'))
            ->where('estado', '=', 'inactivo', 'and')
            ->orderByDesc('updated_at')
            ->get();

        // ── Listas de valores únicos para los filtros ────────────────────────
        // OT:     de Dibujos activos e inactivos (para poder buscar en ambas tablas)
        // Clase:  de ambos tipos
        // Proceso: de Ayudas
        $listaOts = CalidadMaquinadoDoc::query()->where('tipo', '=', 'dibujo', 'and')->whereNotNull('ot')->distinct()->orderBy('ot')->pluck('ot')->filter()->values();
        $listaClases = CalidadMaquinadoDoc::query()->whereNotNull('clase')->distinct()->orderBy('clase')->pluck('clase')->filter()->values();
        $listaProcesos = CalidadMaquinadoDoc::query()->where('tipo', '=', 'ayuda', 'and')->whereNotNull('proceso')->distinct()->orderBy('proceso')->pluck('proceso')->filter()->values();

        // ── Stats globales (sin filtros) ──────────────────────────────────────
        $totalDibujos = CalidadMaquinadoDoc::query()->where('tipo', 'dibujo')->where('estado', 'activo')->count();
        $totalAyudas = CalidadMaquinadoDoc::query()->where('tipo', 'ayuda')->where('estado', 'activo')->count();
        $totalInactivos = CalidadMaquinadoDoc::query()->where('estado', 'inactivo')->count();

        return view('calidad.maquinados_index', compact(
            'dibujos',
            'ayudas',
            'inactivos',
            'listaOts',
            'listaClases',
            'listaProcesos',
            'filtroOt',
            'filtroClase',
            'filtroProceso',
            'desde',
            'hasta',
            'totalDibujos',
            'totalAyudas',
            'totalInactivos',
        ));
    }

    // =========================================================================
    // SERVIR ARCHIVOS (Solo Lectura, Protegido)
    // =========================================================================

    /**
     * Sirve un PDF / imagen desde el directorio de respaldo CALIDAD_MAQUINADOS.
     * Nunca expone la ruta de sistema; valida la ruta contra BD.
     */
    public function serveFile(Request $request): BinaryFileResponse
    {
        $this->verificarAcceso();

        $id = (int) $request->query('id', 0);

        if ($id <= 0) {
            abort(422, 'Parámetro inválido.');
        }

        /** @var CalidadMaquinadoDoc|null $doc */
        $doc = CalidadMaquinadoDoc::query()->find($id);

        if (! $doc) {
            abort(404, 'Documento no encontrado en el índice.');
        }

        $disk = Storage::disk('local');
        $targetPath = $doc->ruta_storage;

        if (! $disk->exists($targetPath)) {
            // Intentar fallback al archivo original en DOCUMENTACION_GIS o directorios legados
            $candidatas = \App\Console\Commands\SyncMaquinadosDocs::backupToSourceCandidates($doc->ruta_storage, $doc->tipo);
            $encontrado = null;
            foreach ($candidatas as $cand) {
                if ($disk->exists($cand)) {
                    $encontrado = $cand;
                    break;
                }
            }

            if ($encontrado) {
                // Recrear el archivo en el directorio de respaldo oportunísticamente
                \App\Console\Commands\SyncMaquinadosDocs::copiarArchivoStatic($encontrado, $doc->ruta_storage);
                $targetPath = $disk->exists($doc->ruta_storage) ? $doc->ruta_storage : $encontrado;
            } else {
                abort(404, 'El archivo físico del documento no se encontró en el servidor.');
            }
        }

        $fullPath = $disk->path($targetPath);
        $ext = strtolower(pathinfo($doc->nombre_archivo, PATHINFO_EXTENSION));

        $mimeMap = [
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'dwg' => 'application/octet-stream',
            'dxf' => 'application/octet-stream',
        ];

        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$doc->nombre_archivo.'"',
        ]);
    }

    // =========================================================================
    // API — Datos para el frontend reactivo (AJAX)
    // =========================================================================

    /**
     * Devuelve los documentos filtrados en formato JSON para consumo del JS.
     * Útil si en el futuro se desea hacer el filtrado completamente en el cliente.
     */
    public function getDocs(Request $request): JsonResponse
    {
        $this->verificarAcceso();

        $filtroOt = trim($request->query('ot', ''));
        $filtroClase = trim($request->query('clase', ''));
        $filtroProceso = trim($request->query('proceso', ''));
        $desde = $request->query('desde', '');
        $hasta = $request->query('hasta', '');

        $query = CalidadMaquinadoDoc::query()
            ->when($filtroOt !== '', fn ($q) => $q->where('ot', $filtroOt))
            ->when($filtroClase !== '', fn ($q) => $q->where('clase', $filtroClase))
            ->when($filtroProceso !== '', fn ($q) => $q->where('proceso', $filtroProceso))
            ->when($desde !== '', fn ($q) => $q->whereDate('fecha_archivo', '>=', $desde))
            ->when($hasta !== '', fn ($q) => $q->whereDate('fecha_archivo', '<=', $hasta));

        $dibujos = (clone $query)->where('tipo', 'dibujo')->where('estado', 'activo')->orderBy('ot')->get();
        $ayudas = (clone $query)->where('tipo', 'ayuda')->where('estado', 'activo')->orderBy('ot')->get();
        $inactivos = (clone $query)->where('estado', 'inactivo')->orderByDesc('updated_at')->get();

        return response()->json([
            'dibujos' => $dibujos,
            'ayudas' => $ayudas,
            'inactivos' => $inactivos,
        ]);
    }

    /**
     * Dispara la sincronización de Calidad Maquinados bajo demanda.
     * POST /calidad/maquinados/sync
     */
    public function sync(Request $request): JsonResponse
    {
        $this->verificarAcceso();

        try {
            \Illuminate\Support\Facades\Artisan::call('calidad:sync-maquinados');
            $output = \Illuminate\Support\Facades\Artisan::output();

            $totalDibujos = CalidadMaquinadoDoc::query()->where('tipo', 'dibujo')->where('estado', 'activo')->count();
            $totalAyudas = CalidadMaquinadoDoc::query()->where('tipo', 'ayuda')->where('estado', 'activo')->count();
            $totalInactivos = CalidadMaquinadoDoc::query()->where('estado', 'inactivo')->count();

            return response()->json([
                'success' => true,
                'message' => 'Documentación técnica de Maquinados sincronizada correctamente.',
                'stats' => [
                    'dibujos' => $totalDibujos,
                    'ayudas' => $totalAyudas,
                    'inactivos' => $totalInactivos,
                ],
                'output' => $output,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Fallo al sincronizar Calidad Maquinados: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => config('app.debug')
                    ? 'Ocurrió un error al ejecutar la sincronización: ' . $e->getMessage()
                    : 'Ocurrió un error al ejecutar la sincronización.',
            ], 500);
        }
    }
}
