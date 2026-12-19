<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SoldaduraPTA extends Model
{
    use HasFactory;
    protected $table = 'soldadurapta';
    protected $fillable = [
        'id',
        'id_proceso',
        'id_ot',
        'programa_pta',
    ];

    /**
     * Resuelve el proceso Soldadura PTA para una OT y Clase aceptando tanto el formato
     * exacto con espacios (ej. "Soldadura_PTA_3 - BOMBILLO_6874") como el formato con
     * guiones bajos ("Soldadura_PTA_3_-_BOMBILLO_6874").
     */
    public static function findForClase(string|int $otId, Clase $clase): ?self
    {
        $nombreExacto = (string) $clase->nombre;
        $nombreGuiones = str_replace(' ', '_', $nombreExacto);

        $candidatos = array_values(array_unique([
            "Soldadura_PTA_{$nombreExacto}_{$otId}",
            "Soldadura_PTA_{$nombreGuiones}_{$otId}",
        ]));

        return self::query()
            ->where('id_ot', '=', $otId, 'and')
            ->whereIn('id_proceso', $candidatos, 'and', false)
            ->latest()
            ->first();
    }
}
