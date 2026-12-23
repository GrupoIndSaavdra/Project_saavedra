@extends('layouts.appMenu')

@section('head')
    <title>Dashboard de Prioridades — Seguimiento</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    <style>
        /* Reglas críticas en head para fijar geometría exacta y ocultar secciones colapsadas desde el primer pintado */
        #prioritiesTable { width: 100%; min-width: 1380px; border-collapse: collapse; table-layout: fixed; }
        #prioritiesTable tr.pm-table-row.is-section-collapsed { display: none !important; }
    </style>
    @vite(['resources/css/wo_views/priorities_tracking.css', 'resources/js/wo_views/priorities_pdf.js'])
@endsection

@php
    $userPerfil = (string) (auth()->user()->perfil ?? '');
    $canEditPriorities = in_array($userPerfil, ['1', '6', '10', '0'], true);

    $tbCurrentYear = (int) ($currentYear ?? now()->year);
    $tbNextYear = $tbCurrentYear + 1;
    $tbCurrentWeek = (int) ($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
    $tbWeeksCurrYear = \App\Models\Orden_trabajo::calendarWeeksInYear($tbCurrentYear);
    $tbWeeksNextYear = \App\Models\Orden_trabajo::calendarWeeksInYear($tbNextYear);
    $tbStartCode = \App\Models\Orden_trabajo::parsePriorityWeek($startWeek ?? null, null, $tbCurrentYear)['code'] ?? '';
    $tbEndCode = \App\Models\Orden_trabajo::parsePriorityWeek($endWeek ?? null, null, $tbCurrentYear)['code'] ?? '';

    $hdrStart = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($startWeek ?? null, null, $tbCurrentYear);
    $hdrEnd = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($endWeek ?? null, null, $tbCurrentYear);
    $fmtHdrPart = static fn (?array $p, string $fallback) => $p
        ? ($p['showYear'] ? "{$p['week']} ({$p['year']})" : (string) $p['week'])
        : $fallback;

    // Secuencia oficial: Dibujos -> Fundición -> T. Térmico -> Programación -> Maquinados -> Dimensional -> Volumétrico -> Envío La Raza -> Entregas
    $stageColumns = [
        'drawings' => 'DIBUJOS',
        'foundry' => 'FUNDICIÓN',
        'thermal' => 'T. TÉRMICO',
        'programming' => 'PROGRAMACIÓN',
        'machining' => 'MAQUINADOS',
        'dimensional' => 'DIMENSIONAL',
        'volumetric' => 'VOLUMÉTRICO',
        'shipping_raza' => 'ENVÍO LA RAZA',
        'deliveries' => 'ENTREGAS',
    ];

    $defaultStage = ['status' => 'pending', 'icon' => '○', 'sub' => '', 'title' => 'Sin información'];

    if (!function_exists('getPastelColorForWeek')) {
        function getPastelColorForWeek($weekString)
        {
            $premiumPastels = [
                '#d4f0f0', '#ffdfd3', '#e2f0cb', '#f3e5f5', '#ffebd2',
                '#d6e4ff', '#ffe5e5', '#e8f4d9', '#f0e6ff', '#fff2cc',
                '#d9f0f9', '#fbe4e4', '#e0f7fa', '#f5f5dc', '#e6e6fa',
                '#ffefd5', '#e0e8f5', '#f0fff0', '#fff0f5', '#fdf5e6',
            ];

            $weekNum = (int) preg_replace('/[^0-9]/', '', (string) $weekString);
            if ($weekNum === 0) {
                $weekNum = crc32((string) $weekString) % count($premiumPastels);
            }

            return $premiumPastels[$weekNum % count($premiumPastels)];
        }
    }
@endphp

@section('content')
@section('background-body')
    background-image: url('{{ asset('images/fondos/fondoLogin.jpg') }}');
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    background-attachment: fixed;
@endsection

<div class="priorities-wrapper tracking-wrapper">
    {{-- Barra de Filtros y Herramientas (Idéntica a Prioridades Original) --}}
    <div class="toolbar no-print">
        <form method="GET" action="{{ route('master.priorities.tracking') }}" class="filters-form">
            <div class="filter-group">
                <label for="start_week">De Semana:</label>
                <select id="start_week" name="start_week" onchange="this.form.submit()">
                    <option value="">Cualquiera</option>
                    <optgroup label="{{ $tbCurrentYear }}">
                        @for ($i = 1; $i <= $tbWeeksCurrYear; $i++)
                            @php $code = sprintf('%04d-S%02d', $tbCurrentYear, $i); @endphp
                            <option value="{{ $code }}" @selected($tbStartCode === $code)>Semana {{ $i }}</option>
                        @endfor
                    </optgroup>
                    <optgroup label="{{ $tbNextYear }} (Siguiente año)">
                        @for ($i = 1; $i <= $tbWeeksNextYear; $i++)
                            @php $code = sprintf('%04d-S%02d', $tbNextYear, $i); @endphp
                            <option value="{{ $code }}" @selected($tbStartCode === $code)>Semana {{ $i }} ({{ $tbNextYear }})</option>
                        @endfor
                    </optgroup>
                </select>
            </div>

            <div class="filter-group">
                <label for="end_week">A Semana:</label>
                <select id="end_week" name="end_week" onchange="this.form.submit()">
                    <option value="">Cualquiera</option>
                    <optgroup label="{{ $tbCurrentYear }}">
                        @for ($i = 1; $i <= $tbWeeksCurrYear; $i++)
                            @php $code = sprintf('%04d-S%02d', $tbCurrentYear, $i); @endphp
                            <option value="{{ $code }}" @selected($tbEndCode === $code)>Semana {{ $i }}</option>
                        @endfor
                    </optgroup>
                    <optgroup label="{{ $tbNextYear }} (Siguiente año)">
                        @for ($i = 1; $i <= $tbWeeksNextYear; $i++)
                            @php $code = sprintf('%04d-S%02d', $tbNextYear, $i); @endphp
                            <option value="{{ $code }}" @selected($tbEndCode === $code)>Semana {{ $i }} ({{ $tbNextYear }})</option>
                        @endfor
                    </optgroup>
                </select>
            </div>

            <div class="filter-group">
                <label for="ot_id">Por OT:</label>
                <select id="ot_id" name="ot_id" onchange="this.form.submit()">
                    <option value="">Todas las OTs</option>
                    @foreach ($allOts as $ot)
                        <option value="{{ $ot->id }}" @selected((string) $otId === (string) $ot->id)>
                            OT {{ $ot->id }} - {{ $ot->cliente ?? 'Sin Cliente' }}
                            ({{ $ot->moldura->nombre ?? 'Sin Moldura' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-actions">
                <a href="{{ route('master.priorities.tracking') }}" class="btn-clear">General / Limpiar</a>
            </div>
        </form>

        <div class="export-actions">
            @include('wo_views.partials.priorities.view_switch')

            <div class="pm-table-status-badge pm-status-readonly no-print" title="Modo Solo Lectura">
                <span class="tracking-readonly-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    Modo Solo Lectura Activo
                </span>
            </div>

            @if ($canEditPriorities)
                <a href="{{ route('master.priorities.disabled') }}" class="btn-switch-view" title="Ver OTs desactivadas">
                    <img src="{{ asset('images/Color_Icons/Generales/inactivar.png') }}" class="btn-switch-icon" alt="">
                    <span>Prioridades Desactivadas</span>
                </a>
            @endif

            {{-- Menú de Acciones --}}
            <div class="actions-dropdown-container" id="actionsDropdownContainer">
                <button type="button" class="btn-actions-trigger" id="btnActionsTrigger" aria-expanded="false" onclick="toggleActionsDropdown(event)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                    </svg>
                    <span>Acciones</span>
                    <svg class="dropdown-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>

                <div class="actions-dropdown-menu" id="actionsDropdownMenu">
                    <div class="actions-menu-header">
                        <span>Acciones Disponibles</span>
                    </div>
                    <button type="button" class="actions-menu-item item-excel"
                        onclick="exportTableToExcel('prioritiesTable', 'Seguimiento_Prioridades_GIS')">
                        <div class="action-icon-wrapper">
                            <img src="{{ asset('images/Color_Icons/Generales/Descargar_Excel-Icon.png') }}"
                                class="action-icon-main" alt="Descargar Excel">
                        </div>
                        <div class="action-text">
                            <strong>Descargar Excel</strong>
                            <small>Exportar esta página de seguimiento .xls</small>
                        </div>
                    </button>
                    <button type="button" class="actions-menu-item item-print" onclick="window.print()">
                        <div class="action-icon-wrapper">
                            <img src="{{ asset('images/Color_Icons/Generales/Imprimir-Icon.png') }}"
                                class="action-icon-main" alt="Imprimir">
                        </div>
                        <div class="action-text">
                            <strong>Imprimir</strong>
                            <small>Impresión directa de pantalla</small>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabla y Encabezado Estilo Excel GIS --}}
    <div class="excel-table-container">
        <div class="excel-header">
            <div class="header-logo">
                <img src="{{ asset('images/logos/lg_saavedra.png') }}" alt="Grupo Industrial Saavedra" />
            </div>
            <div class="header-title tracking-header-title">
                @if (file_exists(public_path('images/Color_Icons/Vistas/Prioridades.png')))
                    <img src="{{ asset('images/Color_Icons/Vistas/Prioridades.png') }}" alt="Prioridades"
                        class="tracking-header-icon">
                @endif
                <h1>SEGUIMIENTO</h1>
            </div>
            <div class="header-week">
                @if ($hdrStart && $hdrEnd && $hdrStart['code'] === $hdrEnd['code'])
                    <h2>SEMANA {{ $fmtHdrPart($hdrStart, '') }}</h2>
                @elseif ($hdrStart || $hdrEnd)
                    <h2>SEMANAS {{ $fmtHdrPart($hdrStart, '1') }} – {{ $fmtHdrPart($hdrEnd, '53') }}</h2>
                @else
                    <h2>SEMANA {{ $tbCurrentWeek }}</h2>
                @endif
                <p>AVANCE POR CLASE</p>
            </div>
            <div class="header-date">
                <h3>{{ \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY') }}</h3>
            </div>
        </div>

        <table class="excel-table tracking-table" id="prioritiesTable">
            <colgroup>
                <col class="col-num">
                <col class="col-ot">
                <col class="col-cliente">
                <col class="col-producto">
                <col class="col-tracking-class">
                @foreach ($stageColumns as $stageKey => $stageMeta)
                    <col class="col-tracking-stage">
                @endforeach
                <col class="col-semana">
                <col class="col-tracking-actions no-print">
            </colgroup>
            <thead>
                <tr>
                    <th class="col-num">Nº</th>
                    <th class="col-ot">ORDEN DE TRABAJO</th>
                    <th class="col-cliente">CLIENTE</th>
                    <th class="col-producto">NOMBRE DEL PRODUCTO</th>
                    <th class="col-tracking-class">CLASE / CANT.</th>
                    @foreach ($stageColumns as $stageTitle)
                        <th class="col-tracking-stage">{{ $stageTitle }}</th>
                    @endforeach
                    <th class="col-semana">SEM.</th>
                    <th class="col-tracking-actions no-print">ARCHIVOS / OT</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $rowCount = $trackingPagination->firstItem() ?? 1;
                    $totalWosCount = 0;
                    foreach ($groupedWOs as $wos) {
                        $totalWosCount += count($wos);
                    }
                    $activeCurrentYear = (int) ($currentYear ?? \Carbon\Carbon::now()->year);
                    $activeCurrentWeek = (int) ($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
                    $activeCurrentKey = (int) ($currentWeekKey ?? (($activeCurrentYear * 100) + $activeCurrentWeek));
                    $showSectionDividers = empty($startWeek) && empty($endWeek) && empty($otId);
                    $tableVisibleCols = 16;
                    $renderedSectionKey = null;

                    $sectionCounts = [
                        'current_future' => 0,
                        'past' => 0,
                        'unassigned' => 0,
                    ];
                    if ($showSectionDividers) {
                        foreach ($groupedWOs as $gSemana => $gWos) {
                            if ($gSemana === 'Sin Semana') {
                                $sectionCounts['unassigned'] += count($gWos);
                            } else {
                                $gParsed = \App\Models\Orden_trabajo::parsePriorityWeek((string) $gSemana, null, $activeCurrentYear);
                                $gKey = $gParsed['key'] ?? null;
                                if ($gKey !== null && $gKey >= $activeCurrentKey) {
                                    $sectionCounts['current_future'] += count($gWos);
                                } else {
                                    $sectionCounts['past'] += count($gWos);
                                }
                            }
                        }
                    }
                @endphp

                @if ($totalWosCount === 0)
                    <tr>
                        <td colspan="{{ $tableVisibleCols }}" class="tracking-empty-row">
                            <div class="tracking-empty-state">
                                <img src="{{ asset('images/Color_Icons/Generales/calendario.png') }}" alt="Calendario">
                                <span class="tracking-empty-title">
                                    Esta semana o consulta no tiene ninguna Orden de Trabajo asignada actualmente.
                                </span>
                                <span class="tracking-empty-subtitle">
                                    Intenta seleccionando otro número de semana o limpiando los filtros de búsqueda.
                                </span>
                            </div>
                        </td>
                    </tr>
                @else
                    @foreach ($groupedWOs as $semana => $wos)
                        @php
                            $semanaGroupParsed = ($semana === 'Sin Semana')
                                ? null
                                : \App\Models\Orden_trabajo::parsePriorityWeek((string) $semana, null, $activeCurrentYear);
                            $semanaGroupKey = $semanaGroupParsed['key'] ?? null;

                            if ($showSectionDividers) {
                                if ($semana === 'Sin Semana') {
                                    $sectionKey = 'unassigned';
                                    $sectionTitle = 'SIN SEMANA ASIGNADA';
                                    $sectionStyle = 'background: #e2e8f0; color: #1e293b; border-left: 5px solid #64748b;';
                                    $isSectionExpanded = false;
                                } elseif ($semanaGroupKey !== null && $semanaGroupKey >= $activeCurrentKey) {
                                    $sectionKey = 'current_future';
                                    $sectionTitle = 'SEMANAS ACTUALES Y FUTURAS (Sem ' . $activeCurrentWeek . ' ' . $activeCurrentYear . ' → ' . ($activeCurrentYear + 1) . ')';
                                    $sectionStyle = 'background: #033966; color: #ffffff; border-left: 5px solid #0A8504;';
                                    $isSectionExpanded = true;
                                } else {
                                    $sectionKey = 'past';
                                    $pastMaxWeek = max(1, $activeCurrentWeek - 1);
                                    $sectionTitle = 'SEMANAS PASADAS (Sem 1 → ' . $pastMaxWeek . ')';
                                    $sectionStyle = 'background: #475569; color: #ffffff; border-left: 5px solid #f59e0b;';
                                    $isSectionExpanded = false;
                                }
                                $sectionOtCount = $sectionCounts[$sectionKey] ?? 0;
                            } else {
                                $sectionKey = null;
                                $isSectionExpanded = true;
                                $sectionOtCount = 0;
                            }
                        @endphp

                        @if ($showSectionDividers && $sectionKey !== $renderedSectionKey)
                            @php $renderedSectionKey = $sectionKey; @endphp
                            <tr class="week-section-divider {{ $isSectionExpanded ? '' : 'is-collapsed' }}"
                                data-section="{{ $sectionKey }}"
                                data-expanded="{{ $isSectionExpanded ? 'true' : 'false' }}"
                                role="button"
                                tabindex="0"
                                aria-expanded="{{ $isSectionExpanded ? 'true' : 'false' }}"
                                title="{{ $isSectionExpanded ? 'Clic para contraer sección' : 'Clic para desplegar sección' }}"
                                onclick="window.togglePrioritySection('{{ $sectionKey }}')"
                                onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.togglePrioritySection('{{ $sectionKey }}');}">
                                <td colspan="{{ $tableVisibleCols }}"
                                    class="week-section-divider-cell"
                                    style="{{ $sectionStyle }}">
                                    <div class="week-section-divider-inner">
                                        <span class="section-toggle-chevron no-print" aria-hidden="true">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.75" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="6 9 12 15 18 9"></polyline>
                                            </svg>
                                        </span>
                                        <span class="week-section-title">{{ $sectionTitle }}</span>
                                        <span class="week-section-count-badge no-print">
                                            {{ $sectionOtCount }} {{ $sectionOtCount === 1 ? 'OT' : 'OTs' }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @endif

                        @foreach ($wos as $wo)
                            @php
                                $isInactive = $wo->clases->where('finalizada', 0)->count() === 0;
                                $rowColor = $isInactive ? '#d6d6d6' : getPastelColorForWeek($semana);

                                $rawClases = $wo->clases ?? collect();
                                $sortedClases = $rawClases->count() > 0
                                    ? $rawClases->sortBy(fn ($cl) => !empty($cl->fecha_entrega_fundicion) ? trim($cl->fecha_entrega_fundicion) : trim((string) $wo->fecha_entrega_fundicion))->values()
                                    : collect();

                                $classRowSpan = max(1, $sortedClases->count());
                                $currentRowNum = $rowCount++;

                                $woWeekDisplay = \App\Models\Orden_trabajo::formatPriorityWeekDisplay(
                                    $wo->semana_entrega_cliente,
                                    $wo->fecha_entrega_cliente,
                                    $activeCurrentYear
                                );
                            @endphp

                            @if ($sortedClases->isEmpty())
                                <tr class="pm-table-row tracking-order-start {{ $isInactive ? 'is-inactive-ot' : '' }} {{ $showSectionDividers && !$isSectionExpanded ? 'is-section-collapsed' : '' }}"
                                    data-ot-id="{{ $wo->id }}"
                                    @if ($showSectionDividers) data-section="{{ $sectionKey }}" @endif
                                    style="background-color: {{ $rowColor }};">
                                    <td class="text-center font-bold font-large cell-row-num">{{ $currentRowNum }}</td>
                                    <td class="text-center font-bold cell-ot-val">
                                        {{ $wo->id }}
                                        @if ($wo->prioridad)
                                            <span class="tracking-ot-priority">P{{ $wo->prioridad }}</span>
                                        @endif
                                    </td>
                                    <td class="text-center font-bold tracking-client-cell">{{ $wo->cliente }}</td>
                                    <td class="text-center font-bold cell-producto-val">
                                        {{ $wo->moldura ? $wo->moldura->nombre : $wo->nombre_producto }}
                                    </td>
                                    <td class="text-center tracking-class-cell">
                                        <span class="tracking-class-name">General</span>
                                        <small class="tracking-class-qty">Cant: {{ $wo->cantidad ?? 0 }}</small>
                                    </td>
                                    @foreach ($stageColumns as $stageTitle)
                                        <td class="text-center tracking-stage-cell">
                                            <span class="tracking-check-badge tracking-stage--na" title="Sin clase">
                                                <span aria-hidden="true">—</span>
                                            </span>
                                        </td>
                                    @endforeach
                                    <td class="text-center font-large font-bold cell-semana">
                                        @if ($woWeekDisplay)
                                            <span class="week-num-val">{{ $woWeekDisplay['week'] }}</span>
                                            @if ($woWeekDisplay['showYear'])
                                                <span class="week-year-badge">{{ $woWeekDisplay['year'] }}</span>
                                            @endif
                                        @else
                                            <span class="tracking-no-week">—</span>
                                        @endif
                                    </td>
                                    <td class="text-center no-print tracking-actions-cell">
                                        <div class="tracking-actions-stack">
                                            <button type="button" class="btns blue priority-documents-button tracking-action-btn"
                                                data-priority-documents="{{ $wo->id }}"
                                                data-label="OT {{ $wo->id }} — {{ $wo->moldura->nombre ?? $wo->nombre_producto }}"
                                                title="Consultar archivos y reportes de esta OT">
                                                Ver archivos
                                            </button>
                                            <a class="btns tracking-action-btn"
                                                href="{{ route('showPiecesInProgress', ['ot_id' => $wo->id]) }}"
                                                title="Abrir detalle de fabricación en OT en Progreso">
                                                OT en Progreso
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @else
                                @foreach ($sortedClases as $cl)
                                    <tr class="pm-table-row @if ($loop->first) tracking-order-start @endif {{ $isInactive ? 'is-inactive-ot' : '' }} {{ $showSectionDividers && !$isSectionExpanded ? 'is-section-collapsed' : '' }}"
                                        data-ot-id="{{ $wo->id }}"
                                        data-class-id="{{ $cl->id }}"
                                        @if ($showSectionDividers) data-section="{{ $sectionKey }}" @endif
                                        style="background-color: {{ $rowColor }};">
                                        @if ($loop->first)
                                            <td rowspan="{{ $classRowSpan }}" class="text-center font-bold font-large cell-row-num">{{ $currentRowNum }}</td>
                                            <td rowspan="{{ $classRowSpan }}" class="text-center font-bold cell-ot-val">
                                                {{ $wo->id }}
                                                @if ($wo->prioridad)
                                                    <span class="tracking-ot-priority">P{{ $wo->prioridad }}</span>
                                                @endif
                                            </td>
                                            <td rowspan="{{ $classRowSpan }}" class="text-center font-bold tracking-client-cell">{{ $wo->cliente }}</td>
                                            <td rowspan="{{ $classRowSpan }}" class="text-center font-bold cell-producto-val">
                                                {{ $wo->moldura ? $wo->moldura->nombre : $wo->nombre_producto }}
                                            </td>
                                        @endif

                                        <td class="text-center tracking-class-cell">
                                            <span class="tracking-class-name">{{ trim($cl->nombre . ' ' . $cl->tamanio) }}</span>
                                            <small class="tracking-class-qty">
                                                Ped: {{ $cl->pedido ?? 0 }} · Prog: {{ $cl->piezas ?? 0 }}
                                            </small>
                                        </td>

                                        @foreach ($stageColumns as $stageKey => $stageTitle)
                                            @php
                                                $stage = $trackingByClass[$cl->id][$stageKey] ?? $defaultStage;
                                            @endphp
                                            <td class="text-center tracking-stage-cell" title="{{ $stage['title'] ?? '' }}">
                                                <span class="tracking-check-badge tracking-stage--{{ $stage['status'] }}"
                                                    aria-label="{{ $stage['title'] ?? $stageTitle }}">
                                                    {{ $stage['icon'] }}
                                                </span>
                                                @if (!empty($stage['sub']))
                                                    <small class="tracking-stage-sub">{{ $stage['sub'] }}</small>
                                                @endif
                                                <small class="tracking-stage-label">{{ ['done' => 'Listo', 'progress' => 'En proceso', 'attention' => 'Revisar', 'pending' => 'Pendiente', 'na' => 'N/A'][$stage['status']] ?? 'Pendiente' }}</small>
                                                @if ($stageKey === 'machining' && !empty($stage['operations']))
                                                    <button type="button" class="btns blue tracking-process-button no-print"
                                                        onclick="document.getElementById('tracking-processes-{{ $cl->id }}').showModal()">Ver procesos</button>
                                                    <dialog id="tracking-processes-{{ $cl->id }}" class="glass-panel priority-documents-dialog tracking-process-dialog no-print">
                                                        <header>
                                                            <h2>OT {{ $wo->id }} · {{ trim($cl->nombre . ' ' . $cl->tamanio) }}</h2>
                                                            <form method="dialog"><button class="btns blue" autofocus>Cerrar</button></form>
                                                        </header>
                                                        <p>Avance de OT en Progreso. Cantidades en piezas/juegos según la clase; las bajas reducen la cantidad disponible del siguiente proceso.</p>
                                                        <div class="tracking-process-scroll">
                                                            <table>
                                                                <thead><tr><th>Proceso</th><th>Buenas</th><th>Bajas</th><th>Disponibles</th><th>Estado</th></tr></thead>
                                                                <tbody>
                                                                    @foreach ($stage['operations'] as $operation)
                                                                        <tr>
                                                                            <td>{{ $operation['name'] }}</td>
                                                                            <td>{{ $operation['good'] }}</td><td>{{ $operation['bad'] }}</td><td>{{ $operation['available'] }}</td>
                                                                            <td>{{ $operation['hasDuplicates'] ? 'Duplicados: revisar' : (['done' => 'Cubierto', 'progress' => 'En proceso', 'attention' => 'Con bajas', 'pending' => 'Pendiente'][$operation['status']]) }}</td>
                                                                        </tr>
                                                                    @endforeach
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                        <a class="btns blue" href="{{ route('showPiecesInProgress', ['ot_id' => $wo->id]) }}">Abrir OT en Progreso</a>
                                                    </dialog>
                                                @endif
                                            </td>
                                        @endforeach

                                        @if ($loop->first)
                                            <td rowspan="{{ $classRowSpan }}" class="text-center font-large font-bold cell-semana">
                                                @if ($woWeekDisplay)
                                                    <span class="week-num-val">{{ $woWeekDisplay['week'] }}</span>
                                                    @if ($woWeekDisplay['showYear'])
                                                        <span class="week-year-badge">{{ $woWeekDisplay['year'] }}</span>
                                                    @endif
                                                @else
                                                    <span class="tracking-no-week">—</span>
                                                @endif
                                            </td>
                                            <td rowspan="{{ $classRowSpan }}" class="text-center no-print tracking-actions-cell">
                                                <div class="tracking-actions-stack">
                                                    <button type="button" class="btns blue priority-documents-button tracking-action-btn"
                                                        data-priority-documents="{{ $wo->id }}"
                                                        data-label="OT {{ $wo->id }} — {{ $wo->moldura->nombre ?? $wo->nombre_producto }}"
                                                        title="Consultar archivos y reportes de esta OT">
                                                        Ver archivos
                                                    </button>
                                                    <a class="btns tracking-action-btn"
                                                        href="{{ route('showPiecesInProgress', ['ot_id' => $wo->id]) }}"
                                                        title="Abrir detalle de fabricación en OT en Progreso">
                                                        OT en Progreso
                                                    </a>
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            @endif
                        @endforeach
                    @endforeach
                @endif
            </tbody>
        </table>
    </div>
    @if ($trackingPagination->hasPages())
        <nav class="tracking-pagination no-print" aria-label="Páginas de seguimiento">
            <span class="tracking-pagination-summary">
                <strong>{{ $trackingPagination->total() }} OT</strong>
                Mostrando {{ $trackingPagination->firstItem() }}–{{ $trackingPagination->lastItem() }}
            </span>
            <div class="tracking-pagination-controls">
                @if ($trackingPagination->previousPageUrl())
                    <a class="btns blue" rel="prev" href="{{ $trackingPagination->previousPageUrl() }}">‹ Anterior</a>
                @else
                    <button type="button" class="btns blue" disabled>‹ Anterior</button>
                @endif
                @foreach (range(max(1, $trackingPagination->currentPage() - 1), min($trackingPagination->lastPage(), $trackingPagination->currentPage() + 1)) as $pageNumber)
                    @if ($pageNumber === $trackingPagination->currentPage())
                        <span class="tracking-pagination-current" aria-current="page" aria-label="Página {{ $pageNumber }}">{{ $pageNumber }}</span>
                    @else
                        <a class="tracking-pagination-page" href="{{ $trackingPagination->url($pageNumber) }}" aria-label="Ir a página {{ $pageNumber }}">{{ $pageNumber }}</a>
                    @endif
                @endforeach
                @if ($trackingPagination->nextPageUrl())
                    <a class="btns blue" rel="next" href="{{ $trackingPagination->nextPageUrl() }}">Siguiente ›</a>
                @else
                    <button type="button" class="btns blue" disabled>Siguiente ›</button>
                @endif
            </div>
        </nav>
    @endif

</div>

<aside class="tracking-legend-drawer no-print" id="tracking-guide">
    <button type="button" class="tracking-legend-toggle" id="tracking-legend-toggle"
        aria-expanded="false" aria-controls="tracking-legend-panel" title="Abrir leyenda de estados">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7v1"/>
        </svg>
        <span>Leyenda de estados</span>
        <span class="tracking-legend-click">Clic aquí</span>
    </button>
    <section class="tracking-legend-panel" id="tracking-legend-panel" aria-labelledby="tracking-legend-heading" hidden>
        <header>
            <h2 id="tracking-legend-heading">Avance por clase</h2>
            <button type="button" class="btns blue" id="tracking-legend-close">Cerrar</button>
        </header>
        <ul class="tracking-legend-items" aria-label="Estados del seguimiento">
            <li><i class="tracking-check-badge tracking-stage--done" aria-hidden="true">✓</i><span><strong>Listo</strong>El criterio de esta etapa está registrado como completo.</span></li>
            <li><i class="tracking-check-badge tracking-stage--progress" aria-hidden="true">◐</i><span><strong>En proceso</strong>Hay avance o documentos; falta completar la etapa.</span></li>
            <li><i class="tracking-check-badge tracking-stage--attention" aria-hidden="true">!</i><span><strong>Atención</strong>Existen bajas, duplicados o registros que requieren revisión.</span></li>
            <li><i class="tracking-check-badge tracking-stage--pending" aria-hidden="true">○</i><span><strong>Pendiente</strong>No hay avance registrado para esta etapa.</span></li>
            <li><i class="tracking-check-badge tracking-stage--na" aria-hidden="true">—</i><span><strong>No aplica</strong>La etapa no corresponde a esta clase.</span></li>
        </ul>
        <p class="tracking-legend-hint">Pasa el cursor sobre cualquier estado de la tabla para ver su detalle. En Maquinados, usa Ver procesos para consultar las cantidades.</p>
    </section>
</aside>

@include('wo_views.partials.priorities.documents')

<script>
    window.togglePrioritySection = function(sectionKey) {
        if (!sectionKey) return;
        var table = document.getElementById('prioritiesTable');
        if (!table) return;
        var divider = table.querySelector('tbody tr.week-section-divider[data-section="' + sectionKey + '"]');
        if (!divider) return;

        var isExpanded = divider.getAttribute('data-expanded') === 'true';
        var nextExpanded = !isExpanded;

        divider.setAttribute('data-expanded', nextExpanded ? 'true' : 'false');
        divider.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
        divider.setAttribute('title', nextExpanded ? 'Clic para contraer sección' : 'Clic para desplegar sección');
        divider.classList.toggle('is-collapsed', !nextExpanded);

        table.querySelectorAll('tbody tr.pm-table-row[data-section="' + sectionKey + '"]').forEach(function(row) {
            row.classList.toggle('is-section-collapsed', !nextExpanded);
        });
    };

    window.toggleActionsDropdown = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        var container = document.getElementById('actionsDropdownContainer');
        var trigger = document.getElementById('btnActionsTrigger');
        if (!container) return;

        var nextOpen = !container.classList.contains('is-open');
        container.classList.toggle('is-open', nextOpen);
        if (trigger) {
            trigger.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
        }
    };

    document.addEventListener('click', function(e) {
        var container = document.getElementById('actionsDropdownContainer');
        var trigger = document.getElementById('btnActionsTrigger');
        if (container && !container.contains(e.target)) {
            container.classList.remove('is-open');
            if (trigger) {
                trigger.setAttribute('aria-expanded', 'false');
            }
        }
    });

    (() => {
        const drawer = document.getElementById('tracking-guide');
        const toggle = document.getElementById('tracking-legend-toggle');
        const panel = document.getElementById('tracking-legend-panel');
        const close = document.getElementById('tracking-legend-close');
        const setOpen = (open) => {
            panel.hidden = !open;
            toggle.setAttribute('aria-expanded', String(open));
            toggle.title = open ? 'Cerrar leyenda de estados' : 'Abrir leyenda de estados';
            toggle.querySelector('.tracking-legend-click').textContent = open ? 'Cerrar' : 'Clic aquí';
        };
        toggle.addEventListener('click', () => setOpen(panel.hidden));
        close.addEventListener('click', () => { setOpen(false); toggle.focus(); });
        document.addEventListener('click', (event) => {
            if (!panel.hidden && !drawer.contains(event.target)) setOpen(false);
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !panel.hidden) {
                setOpen(false);
                toggle.focus();
            }
        });
    })();
</script>
@endsection
