<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int      $id
 * @property string   $id_proceso
 * @property string   $id_ot
 * @property int|null $id_clase
 * @property int|null $catalogo_proceso_id
 */
class ProcesoGenerico extends Model
{
    protected $table = 'proceso_generico';

    protected $fillable = [
        'id_proceso',
        'id_ot',
        'id_clase',
        'catalogo_proceso_id',
    ];
}
