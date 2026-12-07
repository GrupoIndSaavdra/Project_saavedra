<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int         $id
 * @property string      $id_pza
 * @property int         $id_proceso
 * @property int|null    $id_meta
 * @property string|null $n_juego
 * @property string|null $n_pieza
 * @property int         $estado
 * @property string|null $cumple
 * @property string      $error
 * @property string|null $observaciones
 */
class ProcesoGenerico_pza extends Model
{
    protected $table = 'proceso_generico_pza';

    protected $fillable = [
        'cumple',
        'observaciones',
    ];
}
