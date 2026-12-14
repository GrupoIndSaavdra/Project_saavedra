<?php

namespace App\Http\Controllers;

use App\Models\TratamientoTermico;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class TratamientoTermicoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            if (auth()->check() && (string) auth()->user()->perfil === '5') {
                abort(403, 'Acceso denegado: el perfil de Diseño y programación no tiene acceso a tratamientos térmicos.');
            }

            return $next($request);
        });
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_clase' => 'required|exists:clases,id',
            'archivo' => 'required|mimes:pdf|max:10240',
            'descripcion' => 'required_if:cantidad,0|nullable|string|max:255',
            'cantidad' => 'required|integer|min:0',
            'id_ot' => 'required',
        ], [
            'descripcion.required_if' => 'Es obligatorio ingresar una descripción del motivo cuando se registra un tratamiento térmico con 0 piezas.',
        ]);

        $path = $request->file('archivo')->store('tratamientos_termicos', 'public');

        TratamientoTermico::create([
            'id_clase' => $request->id_clase,
            'archivo' => $path,
            'descripcion' => $request->descripcion,
            'cantidad' => $request->cantidad,
            'registrado_por' => auth()->user() ? auth()->user()->nombre.' '.auth()->user()->a_paterno : 'Sistema',
        ]);

        return back()->with('success', 'Tratamiento térmico registrado correctamente.');
    }

    public function download(int|string $id)
    {
        $tratamiento = TratamientoTermico::findOrFail($id);
        $path = storage_path('app/public/'.$tratamiento->archivo);
        if (! file_exists($path)) {
            abort(404);
        }

        return response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.basename($path).'"',
        ]);
    }

    public function destroy(Request $request, int|string $id)
    {
        $password = $request->input('password');
        $authorized = false;

        // Si el usuario firmado es admin (2), master (1), supervisor (3, 6) o sistemas (10), está autorizado automáticamente
        if (auth()->check() && in_array((string) auth()->user()->perfil, ['1', '2', '3', '6', '10', '0'], true)) {
            $authorized = true;
        } elseif ($password) {
            // Verificar si el password corresponde a algún personal administrativo activo
            $users = User::query()
                ->where('estatus', '=', 1, 'and')
                ->whereIn('perfil', [1, 2, 3, 6, 10, '1', '2', '3', '6', '10', '0'], 'and', false)
                ->get(['id', 'contrasena']);
            foreach ($users as $user) {
                if (Hash::check($password, $user->contrasena)) {
                    $authorized = true;
                    break;
                }
            }
        }

        if (! $authorized) {
            return back()->with('error', 'Contraseña incorrecta. Solo administradores o personal master pueden autorizar la eliminación de tratamientos.');
        }

        $tratamiento = TratamientoTermico::findOrFail($id);

        // Delete file
        if (Storage::disk('public')->exists($tratamiento->archivo)) {
            Storage::disk('public')->delete($tratamiento->archivo);
        }

        $tratamiento->delete();

        return back()->with('success', 'Tratamiento térmico eliminado.');
    }

    public function update(Request $request, int|string $id)
    {
        $request->validate([
            'descripcion' => 'required_if:cantidad,0|nullable|string|max:255',
            'cantidad' => 'required|integer|min:0',
            'archivo' => 'nullable|file|mimes:pdf|max:10240',
        ], [
            'descripcion.required_if' => 'Es obligatorio ingresar una descripción del motivo cuando se registra un tratamiento térmico con 0 piezas.',
        ]);

        $tratamiento = TratamientoTermico::findOrFail($id);
        $archivoPath = $tratamiento->archivo;

        if ($request->hasFile('archivo')) {
            // Delete old file from public disk
            if (Storage::disk('public')->exists($tratamiento->archivo)) {
                Storage::disk('public')->delete($tratamiento->archivo);
            }
            // Store new file
            $archivoPath = $request->file('archivo')->store('tratamientos_termicos', 'public');
        }

        $tratamiento->update([
            'descripcion' => $request->descripcion,
            'cantidad' => $request->cantidad,
            'archivo' => $archivoPath,
        ]);

        return back()->with('success', 'Tratamiento térmico actualizado correctamente.');
    }
}
