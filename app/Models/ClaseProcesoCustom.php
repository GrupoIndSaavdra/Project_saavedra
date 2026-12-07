<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $id_clase
 * @property int $catalogo_proceso_id
 * @property int $maquinas
 */
class ClaseProcesoCustom extends Model
{
    protected $table = 'clase_procesos_custom';

    protected $fillable = [
        'id_clase',
        'catalogo_proceso_id',
        'maquinas',
    ];

    protected $casts = [
        'id_clase'            => 'integer',
        'catalogo_proceso_id' => 'integer',
        'maquinas'            => 'integer',
    ];

    public function proceso()
    {
        return $this->belongsTo(CatalogoProceso::class, 'catalogo_proceso_id');
    }

    public function clase()
    {
        return $this->belongsTo(Clase::class, 'id_clase');
    }
}
