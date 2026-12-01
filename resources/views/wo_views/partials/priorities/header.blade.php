<!-- Encabezado Estilo Excel -->
<div class="excel-header">
    <div class="header-logo">
        <img src="{{ asset('images/logos/lg_saavedra.png') }}" alt="Grupo Industrial Saavedra" />
    </div>
    <div class="header-title" style="display: flex; align-items: center; justify-content: center; gap: 12px;">
        @if (file_exists(public_path('images/Color_Icons/Vistas/Prioridades.png')))
            <img src="{{ asset('images/Color_Icons/Vistas/Prioridades.png') }}" alt="Prioridades"
                style="height: 38px; width: auto; object-fit: contain;">
        @endif
        <h1>PRIORIDADES</h1>
    </div>
    @php
        $hdrCurrentYear = (int) ($currentYear ?? now()->year);
        $hdrCurrentWeek = (int) ($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
        $hdrStart = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($startWeek ?? null, null, $hdrCurrentYear);
        $hdrEnd = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($endWeek ?? null, null, $hdrCurrentYear);
        $fmtHdrPart = static fn (?array $p, string $fallback) => $p
            ? ($p['showYear'] ? "{$p['week']} ({$p['year']})" : (string) $p['week'])
            : $fallback;
    @endphp
    <div class="header-week">
        @if (($weekRange ?? '') === 'current_future')
            <h2>SEM {{ $hdrCurrentWeek }} → FUTURAS</h2>
        @elseif(($weekRange ?? '') === 'current_past')
            <h2>SEMANAS {{ $hdrCurrentWeek }}-1</h2>
        @elseif ($hdrStart && $hdrEnd && $hdrStart['code'] === $hdrEnd['code'])
            <h2>SEMANA {{ $fmtHdrPart($hdrStart, '') }}</h2>
        @elseif($hdrStart || $hdrEnd)
            <h2>SEMANAS {{ $fmtHdrPart($hdrStart, '1') }} – {{ $fmtHdrPart($hdrEnd, '53') }}</h2>
        @else
            <h2>SEMANA {{ $hdrCurrentWeek }}</h2>
        @endif
        <p>REPORTE GENERAL</p>
    </div>
    <div class="header-date">
        <h3>{{ \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY') }}</h3>
    </div>
</div>
