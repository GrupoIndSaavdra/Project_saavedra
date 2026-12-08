<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Perfil;
use App\Models\Puesto;
use App\Models\User;
use App\Traits\HasCursorPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    use HasCursorPagination;

    // This controller handles user-related actions such as creating, storing, and recovering passwords.
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function getLayout()
    {
        $profile = (string) (auth()->user()->perfil ?? '9');
        $layout = [
            '1' => 'layouts.appMenu',
            '2' => 'layouts.appMenu',
            '3' => 'layouts.appMenu',
            '4' => 'layouts.appMenu',
            '5' => 'layouts.appMenu',
            '6' => 'layouts.appMenu',
            '7' => 'layouts.appMenu',
            '8' => 'layouts.appMenu',
            '9' => 'layouts.appMenu',
            '10' => 'layouts.appMenu',
            '0' => 'layouts.appMenu',
        ];

        return $layout[$profile] ?? 'layouts.appMenu';
    }

    public function show(HttpRequest $request)
    {
        return $this->renderUsersTable($request, 'activos');
    }

    public function inactivos(HttpRequest $request)
    {
        return $this->renderUsersTable($request, 'inactivos');
    }

    private function renderUsersTable(HttpRequest $request, string $vistaMode)
    {
        $this->asegurarCatalogos();
        $layout = $this->getLayout();
        $estatusTarget = $vistaMode === 'inactivos' ? 0 : 1;

        $query = User::query()
            ->with(['puestoInfo'])
            ->where('estatus', '=', $estatusTarget, 'and')
            ->select([
                'id',
                'matricula',
                'nombre',
                'a_paterno',
                'a_materno',
                'perfil',
                'perfil_id',
                'turno',
                'planta',
                'puesto_id',
                'estatus',
                'created_at',
            ]);

        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function ($w) use ($q) {
                $w->where('matricula', 'like', "%{$q}%")
                    ->orWhere('nombre', 'like', "%{$q}%")
                    ->orWhere('a_paterno', 'like', "%{$q}%")
                    ->orWhere('a_materno', 'like', "%{$q}%")
                    ->orWhereHas('puestoInfo', fn($p) => $p->where('nombre', 'like', "%{$q}%"));
            });
        }

        if ($request->filled('rol') && $request->rol !== 'todos') {
            $query->where('perfil', '=', $request->rol, 'and');
        }

        $users = $query->orderBy('nombre')->orderBy('a_paterno')->orderByDesc('id')->get();
        $activeCount = User::where('estatus', '=', 1, 'and')->count();
        $inactiveCount = User::where('estatus', '=', 0, 'and')->count();
        $totalUsers = $vistaMode === 'inactivos' ? $inactiveCount : $activeCount;

        $perfiles = Perfil::orderBy('id')->get();
        $puestos = Puesto::orderBy('codigo_nivel')->orderBy('id')->get();
        $puestosPorPerfil = Puesto::mapaPuestosPorPerfil();
        $isAuthMaster = auth()->check() && auth()->user()->esMaster();
        $puestosDirectivosIds = Puesto::DIRECTIVO_IDS;
        $puestosGerenciaIds = Puesto::GERENTE_PLANTA_IDS;

        return view('users_views.users', compact(
            'layout',
            'users',
            'totalUsers',
            'activeCount',
            'inactiveCount',
            'vistaMode',
            'perfiles',
            'puestos',
            'puestosPorPerfil',
            'isAuthMaster',
            'puestosDirectivosIds',
            'puestosGerenciaIds'
        ));
    }

    public function organigrama(HttpRequest $request)
    {
        $this->asegurarCatalogos();
        $layout = $this->getLayout();
        $activeUsers = User::with(['puestoInfo', 'perfilInfo'])
            ->where('estatus', '=', 1, 'and')
            ->get();
        $activeCount = $activeUsers->count();
        $inactiveCount = User::where('estatus', '=', 0, 'and')->count();

        $orgTree = $this->buildOrganigramaData($activeUsers);

        return view('users_views.organigrama', compact(
            'layout',
            'activeUsers',
            'activeCount',
            'inactiveCount',
            'orgTree'
        ));
    }

    public function organigramaInactivos(HttpRequest $request)
    {
        $this->asegurarCatalogos();
        $layout = $this->getLayout();
        $inactiveUsers = User::with(['puestoInfo', 'perfilInfo'])
            ->where('estatus', '=', 0, 'and')
            ->orderBy('nombre')
            ->orderBy('a_paterno')
            ->get();
        $activeCount = User::where('estatus', '=', 1, 'and')->count();
        $inactiveCount = $inactiveUsers->count();

        $orgInactiveTree = $this->buildOrganigramaData($inactiveUsers);

        return view('users_views.organigrama_inactivos', compact(
            'layout',
            'inactiveUsers',
            'activeCount',
            'inactiveCount',
            'orgInactiveTree'
        ));
    }

    /**
     * Construye la jerarquía estricta de 5 niveles:
     * 1: Directores | 2: Gerentes de Planta | 3: Encargados de Área
     * 4: Operadores / Empleados | 5: Becarios
     */
    private function buildOrganigramaData(\Illuminate\Support\Collection $users): array
    {
        $directores = collect();
        $gerentes = collect();
        $operativos = collect();

        foreach ($users as $u) {
            $nivel = Puesto::nivelOrganigrama($u->puestoInfo);
            if ($nivel === 1) {
                $directores->push($u);
            } elseif ($nivel === 2) {
                $gerentes->push($u);
            } else {
                $operativos->push($u);
            }
        }

        $directores = $directores->sortBy(function ($u) {
            return [
                (int) $u->id === 1 ? 0 : 1,
                (int) ($u->puestoInfo->codigo_nivel ?? 1),
                mb_strtoupper((string) $u->name, 'UTF-8'),
            ];
        })->values();

        $gerentes = $gerentes->sortBy(function ($u) {
            return [
                (string) ($u->planta ?? 'ZZZ'),
                mb_strtoupper((string) $u->name, 'UTF-8'),
            ];
        })->values();

        $branchDefinitions = [
            'ADMINISTRACION' => 'ADMINISTRACIÓN',
            'SISTEMAS'       => 'SISTEMAS / TI',
            'CALIDAD'        => 'CALIDAD',
            'ALMACEN'        => 'ALMACÉN',
            'SOLDADURA'      => 'SOLDADURA & PTA',
            'HERRAMENTISTAS' => 'HERRAMENTISTAS',
            'DYP'            => 'DISEÑO Y PROGRAMACIÓN',
            'INGENIERIA'     => 'INGENIERÍA',
            'VENTAS'         => 'VENTAS',
            'PRODUCCION'     => 'PRODUCCIÓN Y MAQUINADOS',
            'OTRAS_AREAS'    => 'DIRECCIÓN OPERATIVA / GENERAL',
        ];

        $buckets = [];
        foreach (array_keys($branchDefinitions) as $k) {
            $buckets[$k] = collect();
        }

        foreach ($operativos as $u) {
            $branchKey = $this->resolveDepartmentKey($u);
            $buckets[$branchKey]->push($u);
        }

        $areas = [];
        foreach ($branchDefinitions as $branchKey => $label) {
            $members = $buckets[$branchKey];
            if ($members->isEmpty()) {
                continue;
            }

            $encargados = collect();
            $empleados = collect();
            $becarios = collect();

            foreach ($members as $u) {
                $nivel = Puesto::nivelOrganigrama($u->puestoInfo);
                if ($nivel === 3) {
                    $encargados->push($u);
                } elseif ($nivel === 5) {
                    $becarios->push($u);
                } else {
                    $empleados->push($u);
                }
            }

            $encargados = $encargados->sortBy(function ($u) {
                $p = mb_strtoupper(trim($u->puesto ?: ($u->puestoInfo->nombre ?? '')), 'UTF-8');
                $rank = 5;
                if (str_contains($p, 'COORDINADOR GENERAL')) {
                    $rank = 1;
                } elseif (str_contains($p, 'JEFE')) {
                    $rank = 2;
                } elseif (str_contains($p, 'ENCARGAD')) {
                    $rank = 3;
                } elseif (str_contains($p, 'SUPERVISOR')) {
                    $rank = 4;
                }

                return [$rank, mb_strtoupper((string) $u->name, 'UTF-8')];
            })->values();

            $empleadosByPuesto = $empleados
                ->sortBy(fn($u) => mb_strtoupper((string) $u->name, 'UTF-8'))
                ->groupBy(function ($u) {
                    return trim($u->puesto ?: ($u->puestoInfo->nombre ?? 'Operativo'));
                })
                ->sortBy(function ($group, $puestoName) {
                    $p = mb_strtoupper($puestoName, 'UTF-8');
                    if (str_contains($p, 'ASISTENTE')) return 1;
                    if (str_contains($p, 'COORDINADOR')) return 2;
                    if (str_contains($p, 'ESPECIALISTA') || str_contains($p, 'ANALISTA') || str_contains($p, 'AUDITOR')) return 3;
                    if (str_contains($p, 'AUXILIAR')) return 4;
                    if (str_contains($p, 'TORNO')) return 5;
                    if (str_contains($p, 'CENTRO')) return 6;
                    if (str_contains($p, 'SOLDADOR') || str_contains($p, 'PTA')) return 7;
                    if (str_contains($p, 'HERRAMENT')) return 8;
                    if (str_contains($p, 'ACABADO')) return 9;
                    if (str_contains($p, 'INSPECC') || str_contains($p, 'CALIDAD')) return 10;
                    if (str_contains($p, 'ALMACEN') || str_contains($p, 'ALMACÉN')) return 11;
                    if (str_contains($p, 'AYUDANTE')) return 12;

                    return 20;
                });

            $becarios = $becarios->sortBy(fn($u) => mb_strtoupper((string) $u->name, 'UTF-8'))->values();

            $areas[$branchKey] = [
                'label' => $label,
                'encargados' => $encargados,
                'empleadosByPuesto' => $empleadosByPuesto,
                'becarios' => $becarios,
                'total' => $members->count(),
            ];
        }

        return [
            'directores' => $directores,
            'gerentes' => $gerentes,
            'areas' => $areas,
        ];
    }

    /**
     * Determina el departamento de un usuario priorizando su puesto específico
     * (para que colaboradores con perfil Master queden en su área real).
     */
    private function resolveDepartmentKey(User $u): string
    {
        $perfil = (int) ($u->perfil_id ?? $u->perfil ?? 0);
        $puesto = mb_strtoupper(trim($u->puesto ?: ($u->puestoInfo->nombre ?? '')), 'UTF-8');

        // 1. Especialidades explícitas en el nombre del puesto
        if (str_contains($puesto, 'SISTEMA') || str_contains($puesto, 'SOFTWARE') || str_contains($puesto, ' TI')) {
            return 'SISTEMAS';
        }
        if (str_contains($puesto, 'CALIDAD') || str_contains($puesto, 'INSPECC') || str_contains($puesto, 'METROLOG') || str_contains($puesto, 'AUDITOR')) {
            return 'CALIDAD';
        }
        if (str_contains($puesto, 'ALMACEN') || str_contains($puesto, 'ALMACÉN')) {
            return 'ALMACEN';
        }
        if (str_contains($puesto, 'SOLDAD') || str_contains($puesto, 'PTA')) {
            return 'SOLDADURA';
        }
        if (str_contains($puesto, 'HERRAMENT')) {
            return 'HERRAMENTISTAS';
        }
        if (str_contains($puesto, 'DISEÑO') || str_contains($puesto, 'DISENO') || str_contains($puesto, 'PROGRAMACI')) {
            return 'DYP';
        }
        if (str_contains($puesto, 'INGENIER') || str_contains($puesto, 'PROYECTO')) {
            return 'INGENIERIA';
        }
        if (str_contains($puesto, 'VENTA')) {
            return 'VENTAS';
        }
        if (str_contains($puesto, 'ADMIN') || str_contains($puesto, 'ASISTENTE DE DIRECCIÓN')) {
            return 'ADMINISTRACION';
        }
        if (
            str_contains($puesto, 'PRODUCCI') ||
            str_contains($puesto, 'MAQUINAD') ||
            str_contains($puesto, 'TALLER') ||
            str_contains($puesto, 'ACABADO') ||
            str_contains($puesto, 'TORNO') ||
            str_contains($puesto, 'CENTRO') ||
            str_contains($puesto, 'AYUDANTE') ||
            str_contains($puesto, 'OPERADOR') ||
            str_contains($puesto, 'TURNO') ||
            str_contains($puesto, 'SUPERVISI') ||
            str_contains($puesto, 'OPERACIONES')
        ) {
            return 'PRODUCCION';
        }

        // 2. Respaldo por perfil del sistema
        return match ($perfil) {
            Perfil::ADMINISTRADOR       => 'ADMINISTRACION',
            Perfil::SUPERVISOR          => 'PRODUCCION',
            Perfil::INGENIERIA          => 'INGENIERIA',
            Perfil::DISENO_PROGRAMACION => 'DYP',
            Perfil::VENTAS              => 'VENTAS',
            Perfil::ALMACEN             => 'ALMACEN',
            Perfil::CALIDAD             => 'CALIDAD',
            Perfil::OPERADOR            => 'PRODUCCION',
            Perfil::SISTEMAS            => 'SISTEMAS',
            default                     => 'OTRAS_AREAS',
        };
    }

    public function create()
    {
        $this->asegurarCatalogos();
        $layout = auth()->user() && ($this->getLayout() == 'layouts.appMaster' || $this->getLayout() == 'layouts.appAdmin') ? $this->getLayout() : 'layouts.defaultLayout';

        $perfiles = Perfil::orderBy('id')->get();
        $puestos = Puesto::orderBy('codigo_nivel')->orderBy('id')->get();
        $puestosPorPerfil = Puesto::mapaPuestosPorPerfil();
        $isAuthMaster = auth()->check() && auth()->user()->esMaster();
        $puestosDirectivosIds = Puesto::DIRECTIVO_IDS;
        $puestosGerenciaIds = Puesto::GERENTE_PLANTA_IDS;

        return view('users_views.create_user', compact(
            'layout',
            'perfiles',
            'puestos',
            'puestosPorPerfil',
            'isAuthMaster',
            'puestosDirectivosIds',
            'puestosGerenciaIds'
        ));
    }

    private function asegurarCatalogos(): void
    {
        try {
            if (Perfil::count() === 0 || !Puesto::where('id', '=', Puesto::ULTIMO_PUESTO_OFICIAL_ID, 'and')->exists()) {
                \Illuminate\Support\Facades\Artisan::call('db:seed', [
                    '--class' => 'Database\\Seeders\\PerfilesPuestosSeeder',
                    '--force' => true,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo auto-sembrar catálogos de perfiles y puestos.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function store(CreateUserRequest $request)
    {
        $validated = $request->validated();
        $validated['perfil'] = (string) $validated['perfil'];
        $validated['perfil_id'] = (int) $validated['perfil'];

        $user = User::create($validated);

        return redirect()->route('createUser')->with('success', "Usuario {$user->nombre} {$user->a_paterno} registrado correctamente con matrícula {$user->matricula}.");
    }

    /**
     * @param  int|string  $id
     */
    public function altaUsuario(HttpRequest $request, $id)
    {
        try {
            DB::beginTransaction();
            $user = User::findOrFail($id);
            $user->estatus = 1;
            $user->save();
            DB::commit();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Usuario marcado como activo.',
                    'id' => $user->id,
                    'estatus' => 1,
                ]);
            }

            return redirect()->back()->with('success', 'Usuario marcado como activo.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al activar usuario.', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Error al activar el usuario.'], 500);
            }

            return redirect()->back()->with('error', 'Error al activar el usuario.');
        }
    }

    /**
     * @param  int|string  $id
     */
    public function bajaUsuario(HttpRequest $request, $id)
    {
        try {
            DB::beginTransaction();
            $user = User::with('puestoInfo')->findOrFail($id);
            $isAuthMaster = auth()->check() && auth()->user()->esMaster();
            if (Puesto::esPuestoDirectivo($user->puestoInfo) && !$isAuthMaster) {
                DB::rollBack();
                $msg = 'Solo un usuario Master puede inactivar a un Director / Master.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }

                return redirect()->back()->with('error', $msg);
            }
            $user->estatus = 0;
            $user->save();
            DB::commit();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Usuario marcado como inactivo.',
                    'id' => $user->id,
                    'estatus' => 0,
                ]);
            }

            return redirect()->back()->with('success', 'Usuario marcado como inactivo.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al inactivar usuario.', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Error al inactivar el usuario.'], 500);
            }

            return redirect()->back()->with('error', 'Error al inactivar el usuario.');
        }
    }

    /**
     * @param  int|string  $id
     */
    public function eliminarUsuario(HttpRequest $request, $id)
    {
        try {
            DB::beginTransaction();
            $user = User::with('puestoInfo')->findOrFail($id);
            if (auth()->check() && auth()->user()->id == $user->id) {
                DB::rollBack();
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => 'No puedes eliminar tu propio usuario.'], 403);
                }

                return redirect()->back()->with('error', 'No puedes eliminar tu propio usuario.');
            }
            $isAuthMaster = auth()->check() && auth()->user()->esMaster();
            if (Puesto::esPuestoDirectivo($user->puestoInfo) && !$isAuthMaster) {
                DB::rollBack();
                $msg = 'Solo un usuario Master puede eliminar a un Director / Master.';
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['success' => false, 'message' => $msg], 403);
                }

                return redirect()->back()->with('error', $msg);
            }
            $user->delete();
            DB::commit();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Usuario eliminado correctamente.',
                    'id' => (int) $id,
                ]);
            }

            return redirect()->back()->with('success', 'Usuario eliminado correctamente.');
        } catch (QueryException $e) {
            DB::rollBack();
            Log::error('Fallo de integridad al eliminar usuario.', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No se puede eliminar el usuario porque tiene registros asociados (OTs, piezas o inspecciones).',
                ], 422);
            }

            return redirect()->back()->with('error', 'No se puede eliminar el usuario porque tiene registros asociados (o error de base de datos).');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error inesperado al eliminar usuario.', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Error interno al procesar la eliminación.'], 500);
            }

            return redirect()->back()->with('error', 'Error interno al procesar la eliminación.');
        }
    }

    /**
     * @param  int|string  $id
     */
    public function updateUsuario(UpdateUserRequest $request, $id)
    {
        try {
            DB::beginTransaction();
            $user = User::findOrFail($id);
            $data = $request->validated();

            $data['perfil'] = (string) $data['perfil'];
            $data['perfil_id'] = (int) $data['perfil'];

            if (!empty($data['contrasena'])) {
                $data['contrasena'] = bcrypt($data['contrasena']);
            } else {
                unset($data['contrasena']);
            }

            $user->update($data);
            DB::commit();

            // Recargar relaciones para respuesta precisa
            $user->load(['puestoInfo', 'perfilInfo']);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Usuario actualizado correctamente.',
                    'user' => [
                        'id' => $user->id,
                        'matricula' => $user->matricula,
                        'nombre' => $user->nombre,
                        'a_paterno' => $user->a_paterno,
                        'a_materno' => $user->a_materno,
                        'nombre_completo' => $user->name,
                        'perfil' => (string) $user->perfil,
                        'perfil_id' => $user->perfil_id,
                        'planta' => $user->planta_label ?: ($user->planta ?? '—'),
                        'turno' => $user->turno ?? '—',
                        'puesto' => $user->puesto ?? '—',
                        'puesto_id' => $user->puesto_id,
                    ],
                ]);
            }

            return redirect()->back()->with('success', 'Usuario actualizado correctamente.');
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al actualizar usuario.', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Error al actualizar usuario.'], 500);
            }

            return redirect()->back()->with('error', 'Error al actualizar usuario.');
        }
    }

    public function showRecoverPassword()
    {
        return view('users_views.recoverPassword');
    }

    public function recoverPassword(HttpRequest $request)
    {
        $request->validate([
            'matricula' => 'required',
            'nueva_contraseña' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $user = User::query()->where('matricula', $request->matricula)->first();
        if (!$user) {
            return redirect()->to('recoverPassword')->withErrors('Matricula no encontrada.');
        }
        $user->update(['contrasena' => bcrypt($request->nueva_contraseña)]);

        return redirect()->route('recoverPassword')->with('success', 'Contraseña actualizada.');
    }
}
