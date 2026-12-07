<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int              $id
 * @property string           $id_ot
 * @property string           $nombre
 * @property string|null      $tamanio
 * @property string|null      $material
 * @property string|null      $proveedor
 * @property string|null      $composicion_quimica
 * @property string|null      $tipo_soldadura
 * @property string|null      $seccion
 * @property int|null         $piezas
 * @property int|null         $pedido
 * @property int              $finalizada
 * @property string|null      $fecha_entrega_fundicion
 * @property string|null      $entrega_tecamac
 * @property string|null      $fecha_real
 * @property Procesos|null    $procesos
 */
class Clase extends Model
{
    use HasFactory;
    protected $fillable = [
        'id_ot',
        'nombre',
        'catalogo_clase_id',
        'tamanio',
        'material',
        'proveedor',
        'composicion_quimica',
        'tipo_soldadura',
        'seccion',
        'piezas',
        'pedido',
        'finalizada',
        'fecha_entrega_fundicion',
        'entrega_tecamac',
        'fecha_real',
    ];
    public $timestamps = false;

    public function catalogoClase()
    {
        return $this->belongsTo(\App\Models\CatalogoClase::class, 'catalogo_clase_id');
    }

    public function procesosCustom()
    {
        return $this->hasMany(\App\Models\ClaseProcesoCustom::class, 'id_clase');
    }

    /**
     * Piezas asociadas a esta clase
     */
    public function piezas()
    {
        return $this->hasMany(\App\Models\Pieza::class, 'id_clase');
    }

    public function procesos()
    {
        return $this->hasOne(\App\Models\Procesos::class, 'id_clase');
    }

    public function fechasProcesos()
    {
        return $this->hasMany(\App\Models\Fecha_proceso::class, 'clase');
    }

    /**
     * Resuelve el registro maestro de CatalogoClase asociado a esta clase de OT.
     */
    public function resolveCatalogoClase(): ?CatalogoClase
    {
        if (! empty($this->catalogo_clase_id)) {
            if ($this->relationLoaded('catalogoClase') && $this->catalogoClase) {
                return $this->catalogoClase;
            }
            $all = CatalogoClase::getCachedAll();
            $found = $all->firstWhere('id', (int) $this->catalogo_clase_id);
            if ($found) {
                return $found;
            }
        }

        return CatalogoClase::resolveByNombre($this->nombre);
    }

    /**
     * Obtiene el tipo base de la clase normalizado (Molde, Bombillo, Fondo, etc.)
     */
    public function getBaseType(): string
    {
        $cat = $this->resolveCatalogoClase();
        if ($cat) {
            return (string) ($cat->tipo_base ?? '');
        }

        return self::normalizeClassName($this->nombre);
    }

    /**
     * Normaliza un nombre de clase (e.g. "1 - MOLDE" -> "Molde", "3 - BOMBILLO" -> "Bombillo")
     */
    public static function normalizeClassName(?string $nombre): string
    {
        if (empty($nombre)) {
            return '';
        }

        // 1. Fuente oficial: consultar catálogo normalizado en BD (con caché y fallback)
        $cat = CatalogoClase::resolveByNombre($nombre);
        if ($cat) {
            return (string) ($cat->tipo_base ?? '');
        }

        // 2. Fallback defensivo para registros legacy o cuando la tabla aún no existe
        $clLower = mb_strtolower($nombre, 'UTF-8');
        $isExcluded = str_contains($clLower, 'base')
            || str_contains($clLower, 'tip')
            || str_contains($clLower, 'roll pin')
            || str_contains($clLower, 'porta')
            || str_contains($clLower, 'pastilla')
            || str_contains($clLower, 'canastilla')
            || str_contains($clLower, 'casquillo')
            || str_contains($clLower, 'gauge')
            || str_contains($clLower, 'anillo')
            || str_contains($clLower, 'pistón')
            || str_contains($clLower, 'piston');
        if ($isExcluded) {
            return '';
        }

        // Precedencia estricta: plato y candado ANTES de molde/bombillo/fondo/obturador
        if (str_contains($clLower, 'candado')) return 'Candado Obturador';
        if (str_contains($clLower, 'plato')) return 'Plato';
        if (str_contains($clLower, 'bombillo')) return 'Bombillo';
        if (str_contains($clLower, 'molde')) return 'Molde';
        if (str_contains($clLower, 'obturador')) return 'Obturador';
        if (str_contains($clLower, 'fondo')) return 'Fondo';
        if (str_contains($clLower, 'corona')) return 'Corona';
        if (str_contains($clLower, 'embudo')) return 'Embudo';
        if (str_contains($clLower, 'cabeza de soplo') || str_contains($clLower, 'soplo')) return 'Cabeza de Soplo';

        return '';
    }
}

