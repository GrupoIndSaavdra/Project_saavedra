<?php

namespace App\Models;

use App\Models\Moldura;
use App\Models\PtaResultado;
use App\Models\SoldaduraPTA;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string           $id
 * @property int|null         $id_usuario
 * @property int              $id_moldura
 * @property string|null      $fecha
 * @property string|null      $hora_inicio
 * @property string|null      $hora_termino
 * @property int|null         $prioridad   Orden de prioridad en la vista de progreso (1 = mayor urgencia, NULL = sin asignar)
 * @property string|null      $fecha_compra
 * @property string|null      $orden_compra
 * @property string|null      $cliente
 * @property string|null      $nombre_producto
 * @property int|null         $cantidad
 * @property string|null      $proveedor_material
 * @property string|null      $material
 * @property string|null      $fecha_entrega_fundicion
 * @property string|null      $semana_entrega_cliente
 * @property string|null      $fecha_entrega_cliente
 * @property string|null      $fecha_real
 * @property string|null      $forma_grabados
 * @property string|null      $entrega_tecamac
 * @property string|null      $observaciones_prioridad
 * @property \Carbon\Carbon   $created_at
 * @property \Carbon\Carbon   $updated_at
 * @property Moldura|null     $moldura
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Clase[] $clases
 */
class Orden_trabajo extends Model
{
    use HasFactory;
    protected $table = 'orden_trabajo';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'id_usuario',
        'id_moldura',
        'fecha',
        'hora_inicio',
        'hora_termino',
        'prioridad',
        'fecha_compra',
        'orden_compra',
        'cliente',
        'nombre_producto',
        'cantidad',
        'proveedor_material',
        'material',
        'fecha_entrega_fundicion',
        'semana_entrega_cliente',
        'fecha_entrega_cliente',
        'fecha_real',
        'forma_grabados',
        'entrega_tecamac',
        'observaciones_prioridad',
    ];

    /**
     * Resultados de Soldadura PTA asociados a esta OT
     */
    public function ptaResultados()
    {
        return $this->hasMany(PtaResultado::class, 'ot_id');
    }

    /**
     * Registros principales de Soldadura PTA de esta OT
     */
    public function soldaduraPTA()
    {
        return $this->hasMany(SoldaduraPTA::class, 'id_ot');
    }

    /**
     * Moldura asociada a esta OT
     */
    public function moldura()
    {
        return $this->belongsTo(Moldura::class, 'id_moldura');
    }

    /**
     * Clases asociadas a esta OT
     */
    public function clases()
    {
        return $this->hasMany(\App\Models\Clase::class, 'id_ot');
    }

    /**
     * Calcula el número de semana calendario (1..53) para una fecha dada
     * bajo el esquema lunes–domingo acotado al año (1 ene → primer domingo = Semana 1).
     */
    public static function calendarWeekForDate(?Carbon $date = null): int
    {
        $d = ($date ? $date->copy() : Carbon::now())->startOfDay();
        $jan1 = Carbon::create($d->year, 1, 1)->startOfDay();
        $jan1Dow = $jan1->dayOfWeekIso; // 1 = lun .. 7 = dom
        $firstSundayDay = 1 + (7 - $jan1Dow);

        if ($d->month === 1 && $d->day <= $firstSundayDay) {
            return 1;
        }

        $week2Start = Carbon::create($d->year, 1, $firstSundayDay)->addDay()->startOfDay();

        return 2 + intdiv((int) $week2Start->diffInDays($d), 7);
    }

    /**
     * Devuelve la cantidad total de semanas calendario (52 o 53) de un año dado.
     */
    public static function calendarWeeksInYear(int $year): int
    {
        return self::calendarWeekForDate(Carbon::create($year, 12, 31));
    }

    /**
     * Parsea un valor de `semana_entrega_cliente` en formato con año ("2027-S01", "1/2027")
     * o legado ("49", "Semana 49"), devolviendo ['year', 'week', 'key', 'code'] o null.
     */
    public static function parsePriorityWeek(?string $raw, ?string $fechaEntrega = null, ?int $defaultYear = null): ?array
    {
        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return null;
        }

        $year = null;
        $week = null;

        // Formatos explícitos con año: "2027-S01", "2027-W01", "2027-01", "2027/01"
        if (preg_match('/^(\d{4})[\-\/\s]?[SWsw]?(\d{1,2})$/', $str, $m)) {
            $year = (int) $m[1];
            $week = (int) $m[2];
        } elseif (preg_match('/^(\d{1,2})\s*[\/\-]\s*(\d{4})$/', $str, $m)) {
            // Formato "1/2027" o "01-2027"
            $week = (int) $m[1];
            $year = (int) $m[2];
        } else {
            // Formato legado solo número: "49" o "Semana 49"
            $digits = preg_replace('/[^0-9]/', '', $str);
            if ($digits === '' || (int) $digits <= 0) {
                return null;
            }
            $week = (int) $digits;

            // Inferir año desde fecha_entrega_cliente si existe y es válida
            if (! empty($fechaEntrega)) {
                try {
                    $cleanDate = str_replace('/', '-', trim($fechaEntrega));
                    $year = (int) Carbon::parse($cleanDate)->year;
                } catch (\Throwable $e) {
                    $year = null;
                }
            }

            if ($year === null) {
                $year = $defaultYear ?? (int) Carbon::now()->year;
            }
        }

        if ($week < 1 || $week > 53 || $year < 2000 || $year > 2100) {
            return null;
        }

        return [
            'year' => $year,
            'week' => $week,
            'key' => ($year * 100) + $week,
            'code' => sprintf('%04d-S%02d', $year, $week),
        ];
    }

    /**
     * Formatea datos de visualización para una semana de prioridad.
     * Muestra insignia de año solo si pertenece a un año distinto al actual.
     */
    public static function formatPriorityWeekDisplay(?string $raw, ?string $fechaEntrega = null, ?int $currentYear = null): ?array
    {
        $refYear = $currentYear ?? (int) Carbon::now()->year;
        $parsed = self::parsePriorityWeek($raw, $fechaEntrega, $refYear);
        if (! $parsed) {
            return null;
        }

        $parsed['showYear'] = ($parsed['year'] !== $refYear);
        $parsed['label'] = $parsed['showYear']
            ? "Semana {$parsed['week']} ({$parsed['year']})"
            : "Semana {$parsed['week']}";

        return $parsed;
    }
}
