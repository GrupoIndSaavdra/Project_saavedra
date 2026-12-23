<?php

namespace App\Http\Controllers;

use App\Services\SystemMonitoringService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class SistemasMonitoringController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'perfil:10']);
    }

    /**
     * Devuelve el JSON consolidado de almacenamiento (Local + cPanel) y
     * tiempos de respuesta desde view_performance_logs.
     */
    public function metrics(Request $request, SystemMonitoringService $monitoring): JsonResponse
    {
        $validated = $request->validate([
            'range' => 'nullable|string|in:1h,24h,72h',
            'source' => 'nullable|string|in:auto,local,cpanel',
            'force' => 'nullable|boolean',
        ]);

        $range = (string) ($validated['range'] ?? '24h');
        $source = (string) ($validated['source'] ?? 'auto');
        $force = (bool) ($validated['force'] ?? false);

        try {
            $payload = $monitoring->getDashboardPayload($range, $force, $source);

            return response()->json([
                'success' => true,
                'data' => $payload,
            ]);
        } catch (\Throwable $e) {
            Log::error('[SistemasMonitoringController::metrics] Fallo al obtener métricas de monitoreo', [
                'user_id' => auth()->id(),
                'range' => $range,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al consultar las métricas del sistema.',
            ], 500);
        }
    }

    /**
     * Ejecuta la depuración manual de registros antiguos (> 3 días) de view_performance_logs.
     */
    public function prunePerformanceLogs(Request $request): JsonResponse
    {
        try {
            Artisan::call('logs:prune-view-performance', ['--days' => 3]);
            $output = trim((string) Artisan::output());

            return response()->json([
                'success' => true,
                'message' => $output !== '' ? $output : 'Depuración de tiempos de respuesta completada.',
            ]);
        } catch (\Throwable $e) {
            Log::error('[SistemasMonitoringController::prunePerformanceLogs] Fallo al depurar view_performance_logs', [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'No se pudo ejecutar la depuración de logs de rendimiento.',
            ], 500);
        }
    }
}
