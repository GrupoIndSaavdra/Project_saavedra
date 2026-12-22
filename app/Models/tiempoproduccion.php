<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class tiempoproduccion extends Model
{
    protected $table = 'tiempos_produccion';

    protected $fillable = [
        'id_clase',
        'clase',
        'tamanio',
        'proceso',
        'tiempo',
    ];

    public function claseModel()
    {
        return $this->belongsTo(Clase::class, 'id_clase');
    }
}
