<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FormatoImpresion extends Model
{
    use HasFactory, SoftDeletes;

    public const TIPO_PLANTILLA = 'plantilla';
    public const TIPO_ARCHIVO   = 'archivo';

    public const CATEGORIAS_SUGERIDAS = [
        'Almacén',
        'Administración',
        'Producción',
        'Calidad',
        'Recursos Humanos',
        'Mantenimiento',
        'Ingeniería',
        'General',
    ];

    protected $table = 'formatos_impresion';

    protected $fillable = [
        'nombre',
        'codigo',
        'categoria',
        'descripcion',
        'tipo_origen',
        'vista_pdf',
        'orientacion',
        'archivo_path',
        'archivo_nombre',
        'archivo_size',
        'activo',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'activo'       => 'boolean',
        'archivo_size' => 'integer',
    ];

    public function campos(): HasMany
    {
        return $this->hasMany(FormatoCampo::class, 'formato_id')->orderBy('orden')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('activo', '=', true, 'and');
    }

    /**
     * Devuelve un mapa clave => valor de los campos editables del formato.
     */
    public function getCamposMap(): array
    {
        $campos = $this->relationLoaded('campos') ? $this->campos : $this->campos()->get();
        $map = [];
        foreach ($campos as $campo) {
            $map[$campo->clave] = $campo->valor ?? '';
        }

        return $map;
    }

    /**
     * Indica si actualmente sirve un archivo PDF subido en disco.
     */
    public function usesUploadedPdf(): bool
    {
        return ! empty($this->archivo_path);
    }

    /**
     * Indica si cuenta con una plantilla Blade DomPDF nativa del sistema.
     */
    public function hasNativeTemplate(): bool
    {
        return ! empty($this->vista_pdf) && view()->exists($this->vista_pdf);
    }
}
