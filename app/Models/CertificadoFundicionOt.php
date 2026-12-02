<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CertificadoFundicionOt extends Model
{
    protected $table = 'certificados_fundicion_ot';

    protected $fillable = [
        'id_ot',
        'id_clase',
        'filename',
        'path',
        'descripcion',
        'uploaded_by',
    ];

    public function clase()
    {
        return $this->belongsTo(Clase::class, 'id_clase');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'matricula');
    }
}
