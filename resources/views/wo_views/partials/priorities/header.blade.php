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
    <div class="header-week">
        @if (($weekRange ?? '') === 'current_future')
            <h2>SEMANAS {{ $currentWeek ?? \Carbon\Carbon::now()->isoWeek() }}-52</h2>
        @elseif(($weekRange ?? '') === 'current_past')
            <h2>SEMANAS {{ $currentWeek ?? \Carbon\Carbon::now()->isoWeek() }}-1</h2>
        @elseif (!empty($startWeek) && !empty($endWeek) && $startWeek == $endWeek)
            <h2>SEMANA {{ $startWeek }}</h2>
        @elseif(!empty($startWeek) || !empty($endWeek))
            <h2>SEMANAS {{ $startWeek ?? 1 }}-{{ $endWeek ?? 52 }}</h2>
        @else
            <h2>SEMANA {{ \Carbon\Carbon::now()->isoWeek() }}</h2>
        @endif
        <p>REPORTE GENERAL</p>
    </div>
    <div class="header-date">
        <h3>{{ \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY') }}</h3>
    </div>
</div>
