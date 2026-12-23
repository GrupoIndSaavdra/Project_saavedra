@php
    $trackingSelected = request()->routeIs('master.priorities.tracking');
    $viewFilters = request()->only(['ot_id', 'start_week', 'end_week']);
@endphp
<nav aria-label="Vista de prioridades" class="view-switch-nav no-print">
    <a href="{{ route('master.priorities', $viewFilters) }}" class="btn-switch-view"
        @if (!$trackingSelected) aria-current="page" @endif>Prioridades</a>
    <a href="{{ route('master.priorities.tracking', $viewFilters) }}" class="btn-switch-view"
        @if ($trackingSelected) aria-current="page" @endif>Seguimiento</a>
</nav>
