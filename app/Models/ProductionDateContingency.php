<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ProductionDateContingency extends Model
{
    use HasFactory;

    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_OPERATORS = 'operators';

    protected $table = 'production_date_contingencies';

    protected $fillable = [
        'enabled_by_matricula',
        'enabled_by_name',
        'scope',
        'allowed_matriculas',
        'min_allowed_date',
        'expires_at',
        'revoked_at',
        'revoked_by_matricula',
        'reason',
    ];

    protected $casts = [
        'allowed_matriculas' => 'array',
        'min_allowed_date' => 'date:Y-m-d',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    private static ?bool $hasTableCache = null;

    public static function tableExists(): bool
    {
        if (self::$hasTableCache === null) {
            self::$hasTableCache = Schema::hasTable('production_date_contingencies');
        }

        return self::$hasTableCache;
    }

    public static function resetTableCache(): void
    {
        self::$hasTableCache = null;
    }

    public function logs()
    {
        return $this->hasMany(MetaModificationLog::class, 'contingency_id');
    }

    public function isCurrentlyActive(?Carbon $now = null): bool
    {
        $now = $now ?? now();

        return $this->revoked_at === null && $this->expires_at !== null && $this->expires_at->gt($now);
    }

    public function appliesToOperator(?string $matricula): bool
    {
        if ($this->scope === self::SCOPE_GLOBAL) {
            return true;
        }

        if (! $matricula || ! is_array($this->allowed_matriculas)) {
            return false;
        }

        $target = mb_strtoupper(trim($matricula));
        foreach ($this->allowed_matriculas as $allowed) {
            if (mb_strtoupper(trim((string) $allowed)) === $target) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retorna todas las ventanas de contingencia activas en este momento.
     */
    public static function getAllActive(?Carbon $now = null): Collection
    {
        if (! self::tableExists()) {
            return collect();
        }

        $now = $now ?? now();

        return self::query()
            ->whereNull('revoked_at')
            ->where('expires_at', '>', $now, 'and')
            ->orderBy('min_allowed_date', 'asc')
            ->orderByDesc('expires_at')
            ->get();
    }

    /**
     * Retorna la ventana de contingencia más permisiva activa para una matrícula.
     */
    public static function activeForOperator(?string $matricula = null, ?Carbon $now = null): ?self
    {
        $activeWindows = self::getAllActive($now);
        if ($activeWindows->isEmpty()) {
            return null;
        }

        $matching = $activeWindows->filter(fn (self $w) => $w->appliesToOperator($matricula));
        if ($matching->isEmpty()) {
            return null;
        }

        return $matching->sortBy(function (self $w) {
            return $w->min_allowed_date ? $w->min_allowed_date->format('Y-m-d') : '9999-12-31';
        })->first();
    }

    /**
     * Determina si la hora del servidor está dentro de la ventana de madrugada para Turno Noche (00:00 - 06:30).
     */
    public static function isNightShiftGraceTime(?Carbon $now = null): bool
    {
        $now = $now ?? now();
        $minutes = ($now->hour * 60) + $now->minute;

        return $minutes >= 0 && $minutes <= (6 * 60 + 30);
    }

    /**
     * Determina si un horario corresponde al Turno Noche (inicia >= 21:00 o termina en madrugada).
     */
    public static function isNightShiftHours(?string $startTime, ?string $endTime = null): bool
    {
        if (! $startTime) {
            return false;
        }

        $cleanStart = substr(trim($startTime), 0, 5);
        if (! preg_match('/^\d{2}:\d{2}$/', $cleanStart)) {
            return false;
        }

        [$sh, $sm] = array_map('intval', explode(':', $cleanStart));
        $startMin = $sh * 60 + $sm;

        // Turno Noche inicia típicamente a las 22:00 (21:00+) o continúa en madrugada (< 06:00)
        if ($startMin >= (21 * 60) || $startMin < (6 * 60)) {
            return true;
        }

        if ($endTime) {
            $cleanEnd = substr(trim($endTime), 0, 5);
            if (preg_match('/^\d{2}:\d{2}$/', $cleanEnd)) {
                [$eh, $em] = array_map('intval', explode(':', $cleanEnd));
                $endMin = $eh * 60 + $em;
                if ($endMin < $startMin) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Construye la política de fechas del servidor para inyectar a la vista de operador.
     */
    public static function getOperatorDatePolicy(?string $matricula = null, ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $todayStr = $now->format('Y-m-d');
        $yesterdayStr = $now->copy()->subDay()->format('Y-m-d');
        $isNightGrace = self::isNightShiftGraceTime($now);
        $contingency = self::activeForOperator($matricula, $now);

        $minDate = $todayStr;
        if ($contingency && $contingency->min_allowed_date) {
            $contMin = $contingency->min_allowed_date->format('Y-m-d');
            if ($contMin < $minDate) {
                $minDate = $contMin;
            }
        }

        return [
            'server_today' => $todayStr,
            'server_yesterday' => $yesterdayStr,
            'server_time' => $now->format('H:i'),
            'is_night_shift_grace' => $isNightGrace,
            'has_contingency' => $contingency !== null,
            'min_date' => $minDate,
            'max_date' => $todayStr,
            'contingency' => $contingency ? [
                'id' => $contingency->id,
                'scope' => $contingency->scope,
                'min_allowed_date' => $contingency->min_allowed_date?->format('Y-m-d'),
                'min_allowed_date_display' => $contingency->min_allowed_date?->format('d/m/Y'),
                'expires_at' => $contingency->expires_at?->toIso8601String(),
                'expires_at_display' => $contingency->expires_at?->format('d/m/Y H:i'),
                'remaining_minutes' => max(1, (int) $now->diffInMinutes($contingency->expires_at, false)),
                'reason' => $contingency->reason,
                'enabled_by_name' => $contingency->enabled_by_name,
            ] : null,
        ];
    }

    /**
     * Valida en servidor si un operador puede registrar un reporte en la fecha indicada.
     *
     * @return array{allowed: bool, is_backdated: bool, via_night_grace: bool, contingency: ?self, error: ?string}
     */
    public static function validateOperatorDate(
        string $dateStr,
        ?string $startTime = null,
        ?string $endTime = null,
        ?string $matricula = null,
        ?Carbon $now = null
    ): array {
        $now = $now ?? now();
        $todayStr = $now->format('Y-m-d');
        $yesterdayStr = $now->copy()->subDay()->format('Y-m-d');

        try {
            $targetDate = Carbon::createFromFormat('Y-m-d', trim($dateStr))->format('Y-m-d');
        } catch (\Throwable $e) {
            return [
                'allowed' => false,
                'is_backdated' => false,
                'via_night_grace' => false,
                'contingency' => null,
                'error' => 'El formato de fecha proporcionado no es válido.',
            ];
        }

        // 1. Nunca se permiten fechas futuras
        if ($targetDate > $todayStr) {
            return [
                'allowed' => false,
                'is_backdated' => false,
                'via_night_grace' => false,
                'contingency' => null,
                'error' => 'No se permite registrar reportes con fechas futuras. La fecha máxima permitida es hoy (' . $now->format('d/m/Y') . ').',
            ];
        }

        // 2. Fecha de hoy: siempre permitida
        if ($targetDate === $todayStr) {
            return [
                'allowed' => true,
                'is_backdated' => false,
                'via_night_grace' => false,
                'contingency' => null,
                'error' => null,
            ];
        }

        // 3. Regla automática de Turno Noche en madrugada (00:00 - 06:30): permite fecha de ayer
        if (
            $targetDate === $yesterdayStr
            && self::isNightShiftGraceTime($now)
            && self::isNightShiftHours($startTime, $endTime)
        ) {
            return [
                'allowed' => true,
                'is_backdated' => false,
                'via_night_grace' => true,
                'contingency' => null,
                'error' => null,
            ];
        }

        // 4. Ventana de Contingencia activa
        $contingency = self::activeForOperator($matricula, $now);
        if ($contingency && $contingency->min_allowed_date) {
            $minAllowed = $contingency->min_allowed_date->format('Y-m-d');
            if ($targetDate >= $minAllowed) {
                return [
                    'allowed' => true,
                    'is_backdated' => true,
                    'via_night_grace' => false,
                    'contingency' => $contingency,
                    'error' => null,
                ];
            }

            return [
                'allowed' => false,
                'is_backdated' => true,
                'via_night_grace' => false,
                'contingency' => $contingency,
                'error' => 'La fecha seleccionada es anterior al límite autorizado en la contingencia actual (desde ' . $contingency->min_allowed_date->format('d/m/Y') . ').',
            ];
        }

        // 5. Bloqueado por defecto
        return [
            'allowed' => false,
            'is_backdated' => true,
            'via_night_grace' => false,
            'contingency' => null,
            'error' => 'No está permitido registrar reportes con fechas anteriores a hoy (' . $now->format('d/m/Y') . '). Si requieres capturar un reporte atrasado, solicita autorización a tu Supervisor.',
        ];
    }
}
