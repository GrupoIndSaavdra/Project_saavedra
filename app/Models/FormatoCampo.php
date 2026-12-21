<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormatoCampo extends Model
{
    use HasFactory;

    protected $table = 'formato_campos';

    protected $fillable = [
        'formato_id',
        'clave',
        'etiqueta',
        'valor',
        'tipo_input',
        'placeholder',
        'requerido',
        'orden',
    ];

    protected $casts = [
        'requerido' => 'boolean',
        'orden'     => 'integer',
    ];

    public function formato(): BelongsTo
    {
        return $this->belongsTo(FormatoImpresion::class, 'formato_id');
    }
}
