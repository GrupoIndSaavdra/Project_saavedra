<?php

namespace App\Http\Requests\Concerns;

use App\Models\Perfil;
use App\Models\Puesto;
use App\Models\User;
use Illuminate\Validation\Validator;

/**
 * Normalización y validación cruzada Planta → Puesto → Perfil (+ prefijo de matrícula).
 * Compartido por CreateUserRequest y UpdateUserRequest.
 */
trait ValidatesUserAssignment
{
    /**
     * Normaliza planta y perfil sin forzar puestos directivos por defecto.
     */
    protected function normalizarAsignacion(): void
    {
        $planta = mb_strtoupper(trim((string) $this->input('planta')), 'UTF-8');
        $planta = str_starts_with($planta, 'TEC') ? 'TECAMAC' : $planta;

        $perfil = (int) $this->input('perfil');
        $data = ['planta' => $planta, 'perfil' => $perfil ?: null, 'perfil_id' => $perfil ?: null];

        $this->merge($data);
    }

    protected function reglasAsignacion(): array
    {
        return [
            'planta' => 'required|string|in:TECAMAC,CDMX',
            'perfil' => 'required|integer|exists:perfiles,id',
            'perfil_id' => 'nullable|integer',
            'puesto_id' => 'required|integer|exists:puestos,id',
        ];
    }

    /**
     * Validación cruzada de coherencia y jerarquía de permisos.
     * Si $validarPrefijo es true, exige que la matrícula empiece con el prefijo calculado.
     */
    protected function validarCoherenciaAsignacion(Validator $validator, bool $validarPrefijo): void
    {
        $validator->after(function (Validator $v) use ($validarPrefijo) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            $perfil = Perfil::find($this->input('perfil'));
            $puesto = Puesto::find($this->input('puesto_id'));

            if (!$perfil || !$puesto) {
                return;
            }

            $esDirectivo = Puesto::esPuestoDirectivo($puesto);
            $esGerentePlanta = Puesto::esGerentePlanta($puesto);

            // Solo perfiles Master (permisos globales) pueden tener puestos de Dirección o Gerencia de Planta
            if (($esDirectivo || $esGerentePlanta) && (int) $perfil->id !== Perfil::MASTER) {
                $v->errors()->add('puesto_id', 'Los puestos de Dirección y Gerencia de Planta solo pueden asignarse con el perfil Master.');
                return;
            }

            $isAuthMaster = auth()->check() && auth()->user()->esMaster();

            // Solo un usuario autenticado con perfil Master puede asignar un puesto de Director / Master
            if ($esDirectivo && !$isAuthMaster) {
                $v->errors()->add('puesto_id', 'Solo un usuario con perfil Master puede asignar el puesto de Director / Master.');
                return;
            }

            // En edición, impedir que un no-Master degrade o modifique el perfil/puesto de un Director / Master
            $targetId = $this->route('id');
            if ($targetId && !$isAuthMaster) {
                $targetUser = User::with('puestoInfo')->find($targetId);
                if ($targetUser && Puesto::esPuestoDirectivo($targetUser->puestoInfo)) {
                    $cambiaPuesto = (int) $targetUser->puesto_id !== (int) $puesto->id;
                    $cambiaPerfil = (int) ($targetUser->perfil_id ?? $targetUser->perfil) !== (int) $perfil->id;
                    if ($cambiaPuesto || $cambiaPerfil) {
                        $v->errors()->add('puesto_id', 'Solo un usuario Master puede modificar el perfil o puesto de un Director / Master.');
                        return;
                    }
                }
            }

            if ($validarPrefijo) {
                $esperado = User::prefijoMatricula($perfil, null, $puesto);
                if (!str_starts_with((string) $this->input('matricula'), $esperado)) {
                    $v->errors()->add('matricula', "La matrícula debe iniciar con el prefijo {$esperado} según el perfil y puesto seleccionados.");
                }
            }
        });
    }

    protected function mensajesAsignacion(): array
    {
        return [
            'planta.in' => 'Selecciona una planta válida (TECÁMAC o CDMX).',
            'perfil.exists' => 'Selecciona un tipo de perfil válido.',
            'puesto_id.required' => 'Selecciona el puesto del usuario.',
        ];
    }
}

