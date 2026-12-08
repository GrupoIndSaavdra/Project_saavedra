@extends('layouts.appMenu')

@section('background-body', 'background-image:url("' . asset("images/fondos/fondoLogin.jpg") . '")')

@section('content')
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Organigrama — Grupo Industrial Saavedra</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/users_views/organigrama.css', 'resources/js/users_views/organigrama.js'])
</head>

@php
    $directores = $orgTree['directores'] ?? collect();
    $gerentes = $orgTree['gerentes'] ?? collect();
    $areas = $orgTree['areas'] ?? [];
@endphp

<div class="org-master-wrapper">

    {{-- ── Encabezado Principal ── --}}
    <div class="org-top-header">
        <div class="org-brand">
            <div class="org-header-icon-circle">
                <img src="{{ file_exists(public_path('images/Color_Icons/Vistas/Organigrama.png')) ? asset('images/Color_Icons/Vistas/Organigrama.png') : asset('images/Color_Icons/Generales/organigrama.png') }}" alt="Organigrama" class="org-header-icon">
            </div>
            <div class="org-brand-titles">
                <h1>ORGANIGRAMA</h1>
                <span>Grupo Industrial Saavedra &bull; Estructura Jerárquica por 5 Niveles (Personal Activo)</span>
            </div>
        </div>

        <div class="org-header-controls">
            <button type="button" id="btn-export-pdf" class="btn-header-action btn-action-pdf" title="Descargar organigrama en PDF">
                <img src="{{ asset('images/Color_Icons/Generales/pdf-transparent.png') }}" alt="PDF" class="org-btn-icon">
                <span>Descargar PDF</span>
            </button>
            <a href="{{ route('users.organigrama.inactivos') }}" class="btn-header-action btn-action-inactivos" title="Ver personal inactivo en otra vista">
                <img src="{{ asset('images/Color_Icons/Generales/inactivar.png') }}" alt="Inactivos" class="org-btn-icon">
                <span>Inactivos ({{ $inactiveCount ?? 0 }})</span>
            </a>
            <a href="{{ route('users') }}" class="btn-header-action btn-action-table" title="Ver tabla de usuarios activos">
                <img src="{{ asset('images/Color_Icons/Usuarios/usuario.png') }}" alt="Tabla" class="org-btn-icon">
                <span>Tabla de Usuarios</span>
            </a>
            <a href="{{ route('createUser') }}" class="btn-header-action btn-action-create" title="Registrar nuevo usuario">
                <img src="{{ asset('images/Color_Icons/Generales/anadir.png') }}" alt="Registrar" class="org-btn-icon">
                <span>Registrar Personal</span>
            </a>
        </div>
    </div>

    {{-- ── Barra de KPIs Resumen ── --}}
    <div class="org-kpi-bar">
        <div class="org-kpi-pill pill-active">
            <div class="kpi-header-content">
                <div class="kpi-icon-circle kpi-circle-active">
                    <img src="{{ asset('images/Color_Icons/Generales/activar.png') }}" alt="Activos" class="kpi-icon">
                </div>
                <span class="kpi-title">Personal Activo Visible</span>
            </div>
            <span class="kpi-num" id="kpi-active-val">{{ $activeCount ?? $activeUsers->count() }}</span>
        </div>

        <div class="org-kpi-pill pill-total">
            <div class="kpi-header-content">
                <div class="kpi-icon-circle kpi-circle-total">
                    <img src="{{ asset('images/Color_Icons/Generales/organigrama.png') }}" alt="Departamentos" class="kpi-icon">
                </div>
                <span class="kpi-title">Departamentos Activos</span>
            </div>
            <span class="kpi-num" id="kpi-areas-val">{{ count($areas) }}</span>
        </div>

        <a href="{{ route('users.organigrama.inactivos') }}" class="org-kpi-pill pill-inactive org-kpi-link-inactive" title="Abrir vista separada de empleados inactivos">
            <div class="kpi-header-content">
                <div class="kpi-icon-circle kpi-circle-inactive">
                    <img src="{{ asset('images/Color_Icons/Generales/inactivar.png') }}" alt="Inactivos" class="kpi-icon">
                </div>
                <div>
                    <span class="kpi-title" style="display:block;">Personal Inactivo (Otra Vista)</span>
                    <span class="kpi-sub-link">Ver separados del organigrama &rarr;</span>
                </div>
            </div>
            <span class="kpi-num" id="kpi-inactive-val">{{ $inactiveCount ?? 0 }}</span>
        </a>
    </div>

    {{-- ── Leyenda Compacta de los 5 Niveles Jerárquicos ── --}}
    <div class="org-level-legend" aria-label="Niveles jerárquicos del organigrama">
        <span class="legend-chip legend-n1">N1 · Directores</span>
        <span class="legend-chip legend-n2">N2 · Gerentes de Planta</span>
        <span class="legend-chip legend-n3">N3 · Encargados de Área</span>
        <span class="legend-chip legend-n4">N4 · Empleados / Operadores</span>
        <span class="legend-chip legend-n5">N5 · Becarios</span>
    </div>

    {{-- ── Barra de Herramientas, Filtros y Zoom ── --}}
    <div class="org-toolbar-bar">
        <div class="filter-group">
            <span class="filter-lbl">Planta:</span>
            <div class="btn-toggle-group">
                <button type="button" class="btn-toggle planta-filter-btn active" data-planta="todas">Todas</button>
                <button type="button" class="btn-toggle planta-filter-btn" data-planta="TECÁMAC">Tecámac</button>
                <button type="button" class="btn-toggle planta-filter-btn" data-planta="CDMX">CDMX</button>
            </div>
        </div>

        <div class="filter-group">
            <span class="filter-lbl">Turno:</span>
            <select id="org-turno-filter" class="select-filter-org">
                <option value="todos">Todos los turnos</option>
                <option value="MATUTINO">Matutino</option>
                <option value="VESPERTINO">Vespertino</option>
                <option value="NOCTURNO">Nocturno</option>
                <option value="MIXTO">Mixto</option>
            </select>
        </div>

        <div class="search-box-org">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
            </svg>
            <input type="text" id="org-search-input" placeholder="Buscar por nombre, puesto o matrícula…">
        </div>

        <div class="org-collapse-controls">
            <button type="button" class="btn-toggle" id="btn-org-expand-all" title="Expandir todas las áreas y puestos">Expandir todo</button>
            <button type="button" class="btn-toggle active" id="btn-org-summary" title="Contraer puestos y mostrar resumen por área">Resumen</button>
            <button type="button" class="btn-toggle" id="btn-org-density" title="Alternar entre vista detallada y vista compacta">Vista compacta</button>
        </div>

        <div class="zoom-controls">
            <button type="button" class="btn-zoom btn-zoom-fit active" id="btn-zoom-fit" title="Ajustar automáticamente al tamaño y zoom de la ventana">
                <svg class="zoom-btn-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"></circle>
                    <circle cx="12" cy="12" r="4"></circle>
                    <line x1="12" y1="2" x2="12" y2="5"></line>
                    <line x1="12" y1="19" x2="12" y2="22"></line>
                    <line x1="2" y1="12" x2="5" y2="12"></line>
                    <line x1="19" y1="12" x2="22" y2="12"></line>
                </svg>
                <span>Auto-ajustar</span>
            </button>
            <button type="button" class="btn-zoom" id="btn-zoom-out" title="Alejar (Zoom Out)">−</button>
            <button type="button" class="btn-zoom" id="btn-zoom-reset" title="Restablecer 100%" style="font-size: 0.75rem; width: auto; padding: 0 8px;">100%</button>
            <button type="button" class="btn-zoom" id="btn-zoom-in" title="Acercar (Zoom In)">+</button>
        </div>
    </div>

    {{-- ── LIENZO DEL ORGANIGRAMA EN ÁRBOL JERÁRQUICO DE 5 NIVELES ── --}}
    <div class="org-canvas-container" id="org-canvas">
        <div id="org-empty-filter-msg" class="org-empty-filter-box" style="display: none;">
            <div class="empty-filter-icon">📍</div>
            <h3 class="empty-filter-title" id="empty-filter-title">No hay personal registrado en esta ubicación</h3>
            <p class="empty-filter-subtitle" id="empty-filter-details">Actualmente no se encuentran colaboradores activos asignados a los filtros seleccionados.</p>
            <button type="button" class="btn-reset-filters-org" id="btn-reset-empty-filters">Mostrar Todas las Plantas</button>
        </div>

        <div class="org-zoom-stage" id="org-zoom-stage">
            <div class="org-tree-root" id="org-tree-root">

                @if($activeUsers->isEmpty())
                    <div style="text-align: center; padding: 60px 20px; color: #64748b;">
                        <div style="font-size: 3rem; margin-bottom: 10px;">📋</div>
                        <h3 style="font-size: 1.3rem; font-weight: 800; color: var(--gis-blue);">No hay personal activo asignado todavía</h3>
                        <p style="font-size: 0.9rem; margin-top: 6px;">Administra el personal desde la <a href="{{ route('users') }}" style="color: #0284c7; font-weight: 700;">Tabla de Usuarios</a>.</p>
                    </div>
                @else
                    <div class="tree-branch">
                        <ul>
                            <li>
                                {{-- ── NIVEL 1: DIRECTORES ── --}}
                                <div class="org-tier-block org-tier-directores" id="org-tier-directores">
                                    <div class="org-tier-badge tier-1">NIVEL 1 &middot; DIRECTORES</div>
                                    <div class="org-level-row">
                                        @forelse($directores as $dir)
                                            @include('users_views.partials.org_node', [
                                                'user' => $dir,
                                                'nivel' => 1,
                                                'isDirector' => true,
                                                'isSupervisor' => false,
                                                'areaLabel' => 'DIRECCIÓN',
                                            ])
                                        @empty
                                            <div class="org-node org-node-director org-node-placeholder">
                                                <div class="org-avatar-wrapper">
                                                    <div class="org-avatar-circle">
                                                        <img src="{{ asset('images/Color_Icons/Usuarios/gerente.png') }}" alt="Dirección" class="org-avatar-img">
                                                    </div>
                                                </div>
                                                <div class="org-name">DIRECCIÓN GENERAL</div>
                                                <div class="org-role">SIN TITULAR ASIGNADO</div>
                                            </div>
                                        @endforelse
                                    </div>
                                </div>

                                {{-- Conector vertical hacia Nivel 2 --}}
                                <div class="org-tier-connector" aria-hidden="true"></div>

                                {{-- ── NIVEL 2: GERENTES DE PLANTA ── --}}
                                <div class="org-tier-block org-tier-gerentes" id="org-tier-gerentes">
                                    <div class="org-tier-badge tier-2">NIVEL 2 &middot; GERENTES DE PLANTA</div>
                                    <div class="org-level-row">
                                        @forelse($gerentes as $ger)
                                            @include('users_views.partials.org_node', [
                                                'user' => $ger,
                                                'nivel' => 2,
                                                'isDirector' => false,
                                                'isSupervisor' => false,
                                                'areaLabel' => 'GERENCIA DE PLANTA',
                                            ])
                                        @empty
                                            <a href="{{ route('users') }}" class="org-gerente-placeholder" title="Asignar Gerente de Planta en Tabla de Usuarios">
                                                <span class="gerente-ph-title">GERENCIA DE PLANTA</span>
                                                <span class="gerente-ph-sub">Sin gerente asignado &bull; Asignar con perfil Master</span>
                                            </a>
                                        @endforelse
                                    </div>
                                </div>

                                {{-- ── NIVELES 3, 4 Y 5 POR DEPARTAMENTO ── --}}
                                @if(!empty($areas))
                                    <ul>
                                        @foreach($areas as $areaKey => $area)
                                            @php
                                                $encargados = $area['encargados'];
                                                $empleadosByPuesto = $area['empleadosByPuesto'];
                                                $becarios = $area['becarios'];
                                                $hasChildrenBelowEncargado = $empleadosByPuesto->isNotEmpty() || $becarios->isNotEmpty();
                                            @endphp
                                            <li class="org-area-branch {{ $hasChildrenBelowEncargado ? 'has-children' : '' }}" data-area-key="{{ $areaKey }}">
                                                {{-- NIVEL 3: DEPARTAMENTO Y ENCARGADOS DEL ÁREA --}}
                                                <div class="org-nivel3-box">
                                                    <div
                                                        class="area-branch-title {{ $hasChildrenBelowEncargado ? 'org-collapsible-trigger' : '' }}"
                                                        @if($hasChildrenBelowEncargado) role="button" tabindex="0" aria-expanded="true" title="Haz clic para desplegar o contraer este departamento" @endif
                                                    >
                                                        <span class="org-branch-label">NIVEL 3 &middot; {{ mb_strtoupper($area['label'], 'UTF-8') }}</span>
                                                        <span class="org-count-badge org-count-total" title="Colaboradores activos visibles">{{ $area['total'] }}</span>
                                                        @if($hasChildrenBelowEncargado)
                                                            <i class="org-chevron" aria-hidden="true">▾</i>
                                                        @endif
                                                    </div>

                                                    <div class="org-encargados-row">
                                                        @forelse($encargados as $encargado)
                                                            @include('users_views.partials.org_node', [
                                                                'user' => $encargado,
                                                                'nivel' => 3,
                                                                'isDirector' => false,
                                                                'isSupervisor' => true,
                                                                'areaLabel' => $area['label'],
                                                            ])
                                                        @empty
                                                            <div class="org-encargado-vacante">
                                                                <span class="vacante-title">SIN ENCARGADO DE ÁREA</span>
                                                                <span class="vacante-sub">Nivel 3 &middot; {{ mb_strtoupper($area['label'], 'UTF-8') }}</span>
                                                            </div>
                                                        @endforelse
                                                    </div>
                                                </div>

                                                {{-- NIVEL 4: EMPLEADOS / OPERADORES DEL DEPARTAMENTO --}}
                                                @if($empleadosByPuesto->isNotEmpty())
                                                    @php $wrapLevel4ForBecarios = $becarios->isNotEmpty(); @endphp
                                                    @if($wrapLevel4ForBecarios)
                                                        <div class="org-nivel4-connector" aria-hidden="true"></div>
                                                        <div class="org-nivel4-block">
                                                    @endif
                                                    <ul class="org-empleados-ul">
                                                        @foreach($empleadosByPuesto as $puestoName => $membersInPuesto)
                                                            @php
                                                                $cnt = $membersInPuesto->count();
                                                                $gridClass = $cnt >= 2 ? 'nodes-grid-2col' : '';
                                                            @endphp
                                                            <li class="org-role-li">
                                                                <div class="org-nivel4-card-box org-role-group is-group-collapsed">
                                                                    <div
                                                                        class="sub-role-branch-title org-collapsible-trigger"
                                                                        role="button"
                                                                        tabindex="0"
                                                                        aria-expanded="false"
                                                                        title="Haz clic para desplegar o contraer este puesto"
                                                                    >
                                                                        <span class="org-branch-label">NIVEL 4 &middot; {{ mb_strtoupper($puestoName, 'UTF-8') }}</span>
                                                                        <span class="org-count-badge org-count-total" title="Colaboradores visibles">{{ $cnt }}</span>
                                                                        <i class="org-chevron" aria-hidden="true">▾</i>
                                                                    </div>
                                                                    <div class="puesto-nodes-column {{ $gridClass }}">
                                                                        @foreach($membersInPuesto as $member)
                                                                            @include('users_views.partials.org_node', [
                                                                                'user' => $member,
                                                                                'nivel' => 4,
                                                                                'isDirector' => false,
                                                                                'isSupervisor' => false,
                                                                                'areaLabel' => $area['label'],
                                                                            ])
                                                                        @endforeach
                                                                    </div>
                                                                </div>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                    @if($wrapLevel4ForBecarios)
                                                        </div>
                                                    @endif
                                                @endif

                                                {{-- NIVEL 5: BECARIOS DEL DEPARTAMENTO (SIEMPRE DEBAJO DE NIVEL 4) --}}
                                                @if($becarios->isNotEmpty())
                                                    @php
                                                        $becCnt = $becarios->count();
                                                        $becGridClass = $becCnt >= 2 ? 'nodes-grid-2col' : '';
                                                    @endphp
                                                    <div class="org-becarios-tier">
                                                        <div class="org-becario-connector" aria-hidden="true"></div>
                                                        <div class="org-nivel5-box org-role-group is-group-collapsed">
                                                            <div
                                                                class="sub-role-branch-title is-becario-branch org-collapsible-trigger"
                                                                role="button"
                                                                tabindex="0"
                                                                aria-expanded="false"
                                                                title="Haz clic para desplegar o contraer becarios del área"
                                                            >
                                                                <span class="org-branch-label">NIVEL 5 &middot; BECARIOS</span>
                                                                <span class="org-count-badge org-count-total" title="Becarios visibles">{{ $becCnt }}</span>
                                                                <i class="org-chevron" aria-hidden="true">▾</i>
                                                            </div>
                                                            <div class="puesto-nodes-column {{ $becGridClass }}">
                                                                @foreach($becarios as $becario)
                                                                    @include('users_views.partials.org_node', [
                                                                        'user' => $becario,
                                                                        'nivel' => 5,
                                                                        'isDirector' => false,
                                                                        'isSupervisor' => false,
                                                                        'areaLabel' => $area['label'],
                                                                    ])
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </li>
                        </ul>
                    </div>
                @endif

            </div>
        </div>
    </div>

</div>
@endsection
