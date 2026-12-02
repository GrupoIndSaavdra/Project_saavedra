<?php

namespace App\Http\Controllers;

use App\Models\CertificadoFundicionOt;
use App\Models\Clase;
use App\Models\Moldura;
use App\Models\Orden_trabajo;
use App\Models\ParcialidadOt;
use App\Models\RemisionOt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AlmacenWOController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (auth()->check() && (string) auth()->user()->perfil === '5') {
                abort(403, 'Acceso denegado: el perfil de Diseño y programación no tiene acceso a remisiones.');
            }

            return $next($request);
        });
    }

    /**
     * Sube un archivo de remisión (PDF/imagen) vinculado a una OT y Clase.
     */
    public function storeRemision(Request $request)
    {
        $request->validate([
            'id_ot' => 'required|string',
            'id_clase' => 'required|integer',
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'descripcion' => 'nullable|string|max:255',
        ]);

        $file = $request->file('archivo');

        $otReal = Orden_trabajo::find($request->input('id_ot'), ['*']);
        $molding = $otReal ? Moldura::find($otReal->id_moldura, ['*']) : null;
        $claseReal = Clase::find($request->input('id_clase'), ['*']);

        $otFolderName = 'OT '.$request->input('id_ot');
        if ($molding && $molding->nombre) {
            $otFolderName .= ' - '.$molding->nombre;
        }

        $claseFolderName = $claseReal ? $claseReal->nombre : 'Clase_'.$request->input('id_clase');

        $folder = 'DOCUMENTACION_GIS/REMISIONES/'.$otFolderName.'/'.$claseFolderName;
        $otNameClean = $molding && $molding->nombre ? $molding->nombre : '';
        $cleanOtName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $otNameClean);
        $cleanClaseName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $claseFolderName);
        $cleanOriginalName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $file->getClientOriginalName());

        $filename = 'OT_'.$request->input('id_ot').'_'.$cleanClaseName.'_Remision_'.($cleanOtName ? $cleanOtName.'_' : '').$cleanOriginalName;
        $path = $file->storeAs($folder, $filename);

        RemisionOt::create([
            'id_ot' => $request->input('id_ot'),
            'id_clase' => $request->input('id_clase'),
            'filename' => $filename,
            'path' => $path,
            'descripcion' => $request->input('descripcion'),
            'uploaded_by' => auth()->user()->matricula ?? auth()->user()->name,
        ]);

        return back()->with('success', 'Remisión subida correctamente.');
    }

    /**
     * Elimina un archivo de remisión.
     */
    public function destroyRemision(int|string $id)
    {
        $remision = RemisionOt::findOrFail($id);
        // No borramos la fila de la base de datos para no desvincular las parcialidades ya registradas.
        // Solo la ocultamos del pool de remisiones activas.
        $remision->update(['visible' => 0]);

        return back()->with('success', 'Remisión eliminada.');
    }

    /**
     * Sirve el archivo de remisión protegido.
     */
    public function serveRemision(int|string $id)
    {
        $remision = RemisionOt::findOrFail($id);

        if (! Storage::disk('local')->exists($remision->path)) {
            abort(404, 'Archivo no encontrado.');
        }

        $fullPath = storage_path('app/'.$remision->path);
        $mime = Storage::disk('local')->mimeType($remision->path);

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$remision->filename.'"',
        ]);
    }

    /**
     * Registra una parcialidad (entrega parcial) vinculada a una OT y Clase.
     */
    public function storeParcialidad(Request $request)
    {
        $request->validate([
            'id_ot' => 'required|string',
            'id_clase' => 'required|integer',
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'cantidad' => 'required|integer|min:0',
            'descripcion' => 'required_if:cantidad,0|nullable|string|max:255',
            'fecha_recepcion' => 'required|date',
        ], [
            'descripcion.required_if' => 'Es obligatorio ingresar una descripción del motivo cuando se registra una remisión con 0 piezas.',
        ]);

        $file = $request->file('archivo');

        $otReal = Orden_trabajo::find($request->input('id_ot'), ['*']);
        $molding = $otReal ? Moldura::find($otReal->id_moldura, ['*']) : null;
        $claseReal = Clase::find($request->input('id_clase'), ['*']);
        if ($claseReal) {
            $currentSum = ParcialidadOt::where('id_clase', '=', $request->input('id_clase'), 'and')->sum('cantidad');
            if ($currentSum + $request->input('cantidad') > $claseReal->piezas) {
                return back()->with('error', "No se pueden recibir más piezas de las que hay en Consignación ({$claseReal->piezas}). Actualmente recibidas: {$currentSum}.");
            }
        }

        $otFolderName = 'OT '.$request->input('id_ot');
        if ($molding && $molding->nombre) {
            $otFolderName .= ' - '.$molding->nombre;
        }

        $claseFolderName = $claseReal ? $claseReal->nombre : 'Clase_'.$request->input('id_clase');

        $folder = 'DOCUMENTACION_GIS/REMISIONES/'.$otFolderName.'/'.$claseFolderName;

        $otNameClean = $molding && $molding->nombre ? $molding->nombre : '';
        $cleanOtName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $otNameClean);
        $cleanClaseName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $claseFolderName);
        $cleanOriginalName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $file->getClientOriginalName());

        $filename = 'OT_'.$request->input('id_ot').'_'.$cleanClaseName.'_Remision_'.($cleanOtName ? $cleanOtName.'_' : '').$cleanOriginalName;
        $path = $file->storeAs($folder, $filename, 'local');

        $remision = RemisionOt::create([
            'id_ot' => $request->input('id_ot'),
            'id_clase' => $request->input('id_clase'),
            'filename' => $filename,
            'path' => $path,
            'descripcion' => 'Adjunto a parcialidad',
            'uploaded_by' => auth()->user()->matricula ?? auth()->user()->name,
            'visible' => 0,
        ]);

        ParcialidadOt::create([
            'id_ot' => $request->input('id_ot'),
            'id_clase' => $request->input('id_clase'),
            'id_remision' => $remision->id,
            'cantidad' => $request->input('cantidad'),
            'descripcion' => $request->input('descripcion'),
            'fecha_recepcion' => $request->input('fecha_recepcion'),
            'registrado_por' => auth()->user()->matricula ?? auth()->user()->name,
        ]);

        return back()->with('success', 'Parcialidad y remisión registradas correctamente.');
    }

    public function destroyParcialidad(Request $request, int|string $id)
    {
        $password = $request->input('password');
        $authorized = false;

        // Si el usuario firmado es admin (2), master (1), supervisor (3) o sistemas (10), está autorizado automáticamente
        if (auth()->check() && in_array((string) auth()->user()->perfil, ['1', '2', '3', '10', '0'], true)) {
            $authorized = true;
        } elseif ($password) {
            // Verificar si el password corresponde a algún usuario administrativo (1, 2, 3, 10)
            $users = User::whereIn('perfil', [1, 2, 3, 10, '1', '2', '3', '10', '0'], 'and', false)->get();
            foreach ($users as $user) {
                if (Hash::check($password, $user->contrasena)) {
                    $authorized = true;
                    break;
                }
            }
        }

        if (! $authorized) {
            return back()->with('error', 'Contraseña incorrecta. Solo administradores o personal master pueden autorizar la eliminación de parcialidades.');
        }

        $parcialidad = ParcialidadOt::findOrFail($id);
        $parcialidad->delete();

        return back()->with('success', 'Parcialidad eliminada correctamente.');
    }

    /**
     * Actualiza una parcialidad registrada.
     */
    public function updateParcialidad(Request $request, int|string $id)
    {
        $request->validate([
            'cantidad' => 'required|integer|min:0',
            'descripcion' => 'required_if:cantidad,0|nullable|string|max:255',
            'fecha_recepcion' => 'required|date',
            'archivo' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'descripcion.required_if' => 'Es obligatorio ingresar una descripción del motivo cuando se registra una remisión con 0 piezas.',
        ]);

        $parcialidad = ParcialidadOt::findOrFail($id);

        $claseReal = Clase::find($parcialidad->id_clase, ['*']);
        if ($claseReal) {
            $currentSum = ParcialidadOt::where('id_clase', '=', $parcialidad->id_clase, 'and')
                ->where('id', '!=', $id, 'and')
                ->sum('cantidad');
            if ($currentSum + $request->input('cantidad') > $claseReal->piezas) {
                return response()->json([
                    'message' => "No se pueden recibir más piezas de las que hay en Consignación ({$claseReal->piezas}). Las otras parcialidades suman {$currentSum}.",
                ], 422);
            }
        }

        $id_remision = $parcialidad->id_remision;

        if ($request->hasFile('archivo')) {
            $file = $request->file('archivo');

            $otReal = Orden_trabajo::find($parcialidad->id_ot, ['*']);
            $molding = $otReal ? Moldura::find($otReal->id_moldura, ['*']) : null;
            $claseReal = Clase::find($parcialidad->id_clase, ['*']);

            $otFolderName = 'OT '.$parcialidad->id_ot;
            if ($molding && $molding->nombre) {
                $otFolderName .= ' - '.$molding->nombre;
            }

            $claseFolderName = $claseReal ? $claseReal->nombre : 'Clase_'.$parcialidad->id_clase;
            $folder = 'DOCUMENTACION_GIS/REMISIONES/'.$otFolderName.'/'.$claseFolderName;

            $otNameClean = $molding && $molding->nombre ? $molding->nombre : '';
            $cleanOtName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $otNameClean);
            $cleanClaseName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $claseFolderName);
            $cleanOriginalName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $file->getClientOriginalName());

            $filename = 'OT_'.$parcialidad->id_ot.'_'.$cleanClaseName.'_Remision_'.($cleanOtName ? $cleanOtName.'_' : '').$cleanOriginalName;
            $path = $file->storeAs($folder, $filename, 'local');

            $remision = RemisionOt::create([
                'id_ot' => $parcialidad->id_ot,
                'id_clase' => $parcialidad->id_clase,
                'filename' => $filename,
                'path' => $path,
                'descripcion' => 'Reemplazo adjunto a parcialidad',
                'uploaded_by' => auth()->user()->matricula ?? auth()->user()->name,
                'visible' => 0,
            ]);

            $id_remision = $remision->id;
        }

        $parcialidad->update([
            'cantidad' => $request->input('cantidad'),
            'descripcion' => $request->input('descripcion'),
            'fecha_recepcion' => $request->input('fecha_recepcion'),
            'id_remision' => $id_remision,
        ]);

        return back()->with('success', 'Parcialidad actualizada.');
    }

    /**
     * Sube un Certificado de Fundición (PDF o imagen) vinculado a una OT y Clase.
     */
    public function storeCertificadoFundicion(Request $request)
    {
        $request->validate([
            'id_ot' => 'required|string|max:50',
            'id_clase' => 'required|integer',
            'archivo' => 'required|file|mimes:pdf,jpg,jpeg,png,webp,gif,bmp|max:15360',
            'descripcion' => 'nullable|string|max:255',
        ], [
            'archivo.required' => 'Debes seleccionar un archivo (PDF o imagen).',
            'archivo.mimes' => 'El certificado debe ser un archivo PDF o imagen (JPG, JPEG, PNG, WEBP, GIF, BMP).',
            'archivo.max' => 'El archivo no debe exceder 15 MB.',
        ]);

        $file = $request->file('archivo');
        $path = null;

        DB::beginTransaction();
        try {
            $otReal = Orden_trabajo::find($request->input('id_ot'), ['*']);
            $molding = $otReal ? Moldura::find($otReal->id_moldura, ['*']) : null;
            $claseReal = Clase::find($request->input('id_clase'), ['*']);

            $otFolderName = 'OT '.$request->input('id_ot');
            if ($molding && $molding->nombre) {
                $otFolderName .= ' - '.$molding->nombre;
            }

            $claseFolderName = $claseReal ? $claseReal->nombre : 'Clase_'.$request->input('id_clase');
            $folder = 'DOCUMENTACION_GIS/CERTIFICADOS_FUNDICION/'.$otFolderName.'/'.$claseFolderName;

            $otNameClean = $molding && $molding->nombre ? $molding->nombre : '';
            $cleanOtName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $otNameClean);
            $cleanClaseName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $claseFolderName);
            $cleanOriginalName = str_replace(['/', '\\', ' ', ':', '*', '?', '"', '<', '>', '|'], '_', $file->getClientOriginalName());

            $filename = 'OT_'.$request->input('id_ot').'_'.$cleanClaseName.'_Certificado_Fundicion_'.($cleanOtName ? $cleanOtName.'_' : '').$cleanOriginalName;
            $path = $file->storeAs($folder, $filename, 'local');

            CertificadoFundicionOt::create([
                'id_ot' => $request->input('id_ot'),
                'id_clase' => $request->input('id_clase'),
                'filename' => $filename,
                'path' => $path,
                'descripcion' => $request->input('descripcion'),
                'uploaded_by' => auth()->user()->matricula ?? auth()->user()->nombre ?? auth()->user()->name,
            ]);

            DB::commit();

            return back()->with('success', 'Certificado de fundición subido correctamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($path && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
            Log::error('[AlmacenWOController][storeCertificadoFundicion] Error al subir certificado.', [
                'user_id' => auth()->id(),
                'id_ot' => $request->input('id_ot'),
                'id_clase' => $request->input('id_clase'),
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'No se pudo subir el certificado de fundición.');
        }
    }

    /**
     * Sirve o descarga un Certificado de Fundición protegido.
     */
    public function serveCertificadoFundicion(Request $request, int|string $id)
    {
        $certificado = CertificadoFundicionOt::findOrFail($id);

        if (! Storage::disk('local')->exists($certificado->path)) {
            abort(404, 'Archivo no encontrado.');
        }

        if ($request->boolean('download')) {
            return Storage::disk('local')->download($certificado->path, $certificado->filename);
        }

        $fullPath = storage_path('app/'.$certificado->path);
        $mime = Storage::disk('local')->mimeType($certificado->path) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$certificado->filename.'"',
        ]);
    }

    /**
     * Elimina un Certificado de Fundición (registro y archivo).
     */
    public function destroyCertificadoFundicion(int|string $id)
    {
        DB::beginTransaction();
        try {
            $certificado = CertificadoFundicionOt::findOrFail($id);
            $path = $certificado->path;
            $certificado->delete();

            if ($path && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            DB::commit();

            return back()->with('success', 'Certificado de fundición eliminado.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[AlmacenWOController][destroyCertificadoFundicion] Error al eliminar certificado.', [
                'user_id' => auth()->id(),
                'certificado_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', 'No se pudo eliminar el certificado de fundición.');
        }
    }
}
