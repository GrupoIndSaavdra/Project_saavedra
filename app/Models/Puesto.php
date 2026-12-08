<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Puesto extends Model
{
    use HasFactory;

    public const DIRECTIVO_IDS = [1, 41, 42, 43];
    public const GERENTE_PLANTA_IDS = [44, 45];
    public const ULTIMO_PUESTO_OFICIAL_ID = 63;

    protected $table = 'puestos';

    protected $fillable = [
        'area_id',
        'nombre',
        'codigo_nivel',
    ];

    public function users()
    {
        return $this->hasMany(User::class, 'puesto_id');
    }

    public static function esPuestoDirectivo(?self $puesto): bool
    {
        if (!$puesto) {
            return false;
        }

        if (in_array((int) $puesto->id, self::DIRECTIVO_IDS, true)) {
            return true;
        }

        $nombre = mb_strtoupper(trim((string) $puesto->nombre), 'UTF-8');

        return str_contains($nombre, 'DIRECTOR') && !str_contains($nombre, 'ASISTENTE');
    }

    public static function esGerentePlanta(?self $puesto): bool
    {
        if (!$puesto) {
            return false;
        }

        if (in_array((int) $puesto->id, self::GERENTE_PLANTA_IDS, true)) {
            return true;
        }

        $nombre = mb_strtoupper(trim((string) $puesto->nombre), 'UTF-8');

        return str_contains($nombre, 'GERENTE') || str_contains($nombre, 'JEFE DE PLANTA');
    }

    public static function esBecario(?self $puesto): bool
    {
        if (!$puesto) {
            return false;
        }

        $nombre = mb_strtoupper(trim((string) $puesto->nombre), 'UTF-8');

        return str_contains($nombre, 'BECARI')
            || str_contains($nombre, 'PRACTICANTE')
            || str_contains($nombre, 'RESIDENTE')
            || str_contains($nombre, 'SERVICIO SOCIAL');
    }

    public static function esEncargadoArea(?self $puesto): bool
    {
        if (!$puesto || self::esPuestoDirectivo($puesto) || self::esGerentePlanta($puesto) || self::esBecario($puesto)) {
            return false;
        }

        $nombre = mb_strtoupper(trim((string) $puesto->nombre), 'UTF-8');

        if (str_contains($nombre, 'AUXILIAR') || str_contains($nombre, 'ASISTENTE')) {
            return false;
        }

        return str_contains($nombre, 'JEFE')
            || str_contains($nombre, 'ENCARGAD')
            || str_contains($nombre, 'SUPERVISOR')
            || str_contains($nombre, 'COORDINADOR GENERAL')
            || str_contains($nombre, 'LIDER')
            || str_contains($nombre, 'LÍDER');
    }

    /**
     * Nivel jerárquico oficial en el organigrama:
     * 1 = Directores, 2 = Gerentes de Planta, 3 = Encargados de Área,
     * 4 = Operadores / Empleados, 5 = Becarios.
     */
    public static function nivelOrganigrama(?self $puesto): int
    {
        if (self::esPuestoDirectivo($puesto)) {
            return 1;
        }
        if (self::esGerentePlanta($puesto)) {
            return 2;
        }
        if (self::esBecario($puesto)) {
            return 5;
        }
        if (self::esEncargadoArea($puesto)) {
            return 3;
        }

        return 4;
    }

    /**
     * Catálogo estructurado por perfil y nivel jerárquico para creación y edición de usuarios.
     */
    public static function mapaPuestosPorPerfil(): array
    {
        return [
            Perfil::MASTER => [
                'groups' => [
                    [
                        'label' => 'Nivel 1 — Dirección (Solo Master)',
                        'requires_master' => true,
                        'ids' => [1, 41, 42, 43],
                    ],
                    [
                        'label' => 'Nivel 2 — Gerencia de Planta',
                        'ids' => [44, 45],
                    ],
                    [
                        'label' => 'Nivel 3 — Encargados y Jefes de Área (Multi-vista)',
                        'ids' => [46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56],
                    ],
                    [
                        'label' => 'Nivel 4 — Especialistas y Auxiliares (Multi-vista)',
                        'ids' => [57, 58, 59, 60, 61, 62],
                    ],
                    [
                        'label' => 'Nivel 5 — Becarios (Multi-vista)',
                        'ids' => [63],
                    ],
                ],
            ],
            Perfil::ADMINISTRADOR => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [35, 50]],
                    ['label' => 'Nivel 4 — Empleados y Auxiliares', 'ids' => [36, 57, 59]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [37]],
                ],
            ],
            Perfil::SUPERVISOR => [
                'groups_by_planta' => [
                    'TECAMAC' => [
                        ['label' => 'Nivel 3 — Encargados y Supervisores', 'ids' => [28, 47, 54, 56]],
                        ['label' => 'Nivel 4 — Auxiliares de Supervisión', 'ids' => [29]],
                        ['label' => 'Nivel 5 — Becarios', 'ids' => [30]],
                    ],
                    'CDMX' => [
                        ['label' => 'Nivel 3 — Encargados y Jefes de Taller', 'ids' => [14, 20, 47, 56]],
                        ['label' => 'Nivel 4 — Auxiliares de Supervisión', 'ids' => [15, 21]],
                        ['label' => 'Nivel 5 — Becarios', 'ids' => [16, 22]],
                    ],
                ],
            ],
            Perfil::INGENIERIA => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [8, 51]],
                    ['label' => 'Nivel 4 — Especialistas y Auxiliares', 'ids' => [58, 9]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [10]],
                ],
            ],
            Perfil::DISENO_PROGRAMACION => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [5, 52]],
                    ['label' => 'Nivel 4 — Auxiliares', 'ids' => [6]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [7]],
                ],
            ],
            Perfil::VENTAS => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [2, 53]],
                    ['label' => 'Nivel 4 — Auxiliares', 'ids' => [3]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [4]],
                ],
            ],
            Perfil::ALMACEN => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [25, 49]],
                    ['label' => 'Nivel 4 — Auxiliares', 'ids' => [26]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [27]],
                ],
            ],
            Perfil::CALIDAD => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [11, 48]],
                    ['label' => 'Nivel 4 — Inspectores y Auxiliares', 'ids' => [60, 12]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [13]],
                ],
            ],
            Perfil::OPERADOR => [
                'groups_by_planta' => [
                    'TECAMAC' => [
                        ['label' => 'Nivel 4 — Operadores y Personal Operativo', 'ids' => [31, 32, 33, 62, 34]],
                        ['label' => 'Nivel 5 — Becarios', 'ids' => [30]],
                    ],
                    'CDMX' => [
                        ['label' => 'Nivel 4 — Operadores y Personal Operativo', 'ids' => [17, 18, 23, 62, 19, 24]],
                        ['label' => 'Nivel 5 — Becarios', 'ids' => [16]],
                    ],
                ],
            ],
            Perfil::SISTEMAS => [
                'groups' => [
                    ['label' => 'Nivel 3 — Encargados de Área', 'ids' => [38, 55]],
                    ['label' => 'Nivel 4 — Especialistas y Auxiliares', 'ids' => [61, 39]],
                    ['label' => 'Nivel 5 — Becarios', 'ids' => [40]],
                ],
            ],
        ];
    }
}
