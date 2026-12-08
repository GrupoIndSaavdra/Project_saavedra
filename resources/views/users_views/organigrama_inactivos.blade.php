@extends('layouts.appMenu')

@section('background-body', 'background-image:url("' . asset("images/fondos/fondoLogin.jpg") . '")')

@section('content')
<head>
    <meta charset="UTF-8">
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Personal Inactivo — Grupo Industrial Saavedra</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/users_views/organigrama.css'])
</head>

@php
    $dirInactivos = $orgInactiveTree['directores'] ?? collect();
    $gerInactivos = $orgInactiveTree['gerentes'] ?? collect();
    $areasInactivas = $orgInactiveTree['areas'] ?? [];
@endphp

<div class="org-master-wrapper">

    {{-- ── Encabezado Principal ── --}}
    <div class="org-top-header">
        <div class="org-brand">
            <div class="org-header-icon-circle" style="background: #b91c1c;">
                <img src="{{ asset('images/Color_Icons/Generales/inactivar.png') }}" alt="Personal Inactivo" class="org-header-icon">
            </div>
            <div class="org-brand-titles">
                <h1>PERSONAL INACTIVO</h1>
                <span>Grupo Industrial Saavedra &bull; Colaboradores dados de baja separados del organigrama activo</span>
            </div>
        </div>

        <div class="org-header-controls">
            <a href="{{ route('users.organigrama') }}" class="btn-header-action btn-action-table" title="Volver al organigrama de personal activo">
                <img src="{{ asset('images/Color_Icons/Generales/organigrama.png') }}" alt="Organigrama Activo" class="org-btn-icon">
                <span>Organigrama Activo</span>
            </a>
            <a href="{{ route('users.inactivos') }}" class="btn-header-action btn-action-pdf" title="Ver tabla de personal inactivo">
                <img src="{{ asset('images/Color_Icons/Usuarios/usuario.png') }}" alt="Tabla Inactivos" class="org-btn-icon">
                <span>Tabla Inactivos</span>
            </a>
            <a href="{{ route('users') }}" class="btn-header-action btn-action-create" title="Ver tabla de personal activo">
                <img src="{{ asset('images/Color_Icons/Generales/activar.png') }}" alt="Tabla Activos" class="org-btn-icon">
                <span>Tabla Activos</span>
            </a>
        </div>
    </div>

    {{-- ── Barra de KPIs ── --}}
    <div class="org-kpi-bar">
        <div class="org-kpi-pill pill-inactive">
            <div class="kpi-header-content">
                <div class="kpi-icon-circle kpi-circle-inactive">
                    <img src="{{ asset('images/Color_Icons/Generales/inactivar.png') }}" alt="Inactivos" class="kpi-icon">
                </div>
                <span class="kpi-title">Personal Inactivo Visible</span>
            </div>
            <span class="kpi-num" id="inactivos-visible-count">{{ $inactiveCount ?? $inactiveUsers->count() }}</span>
        </div>

        <a href="{{ route('users.organigrama') }}" class="org-kpi-pill pill-active org-kpi-link-active" title="Ir al Organigrama Activo">
            <div class="kpi-header-content">
                <div class="kpi-icon-circle kpi-circle-active">
                    <img src="{{ asset('images/Color_Icons/Generales/activar.png') }}" alt="Activos" class="kpi-icon">
                </div>
                <div>
                    <span class="kpi-title" style="display:block;">Personal Activo</span>
                    <span class="kpi-sub-link" style="color:#15803d;">Ver organigrama activo &rarr;</span>
                </div>
            </div>
            <span class="kpi-num" id="activos-total-count">{{ $activeCount ?? 0 }}</span>
        </a>
    </div>

    {{-- ── Barra de Filtros ── --}}
    <div class="org-toolbar-bar">
        <div class="filter-group">
            <span class="filter-lbl">Planta:</span>
            <div class="btn-toggle-group">
                <button type="button" class="btn-toggle inact-planta-btn active" data-planta="todas">Todas</button>
                <button type="button" class="btn-toggle inact-planta-btn" data-planta="TECÁMAC">Tecámac</button>
                <button type="button" class="btn-toggle inact-planta-btn" data-planta="CDMX">CDMX</button>
            </div>
        </div>

        <div class="filter-group">
            <span class="filter-lbl">Departamento:</span>
            <select id="inact-area-filter" class="select-filter-org">
                <option value="todas">Todos los departamentos</option>
                @if($dirInactivos->isNotEmpty())
                    <option value="DIRECCIÓN">Dirección</option>
                @endif
                @if($gerInactivos->isNotEmpty())
                    <option value="GERENCIA DE PLANTA">Gerencia de Planta</option>
                @endif
                @foreach($areasInactivas as $a)
                    <option value="{{ mb_strtoupper($a['label'], 'UTF-8') }}">{{ $a['label'] }}</option>
                @endforeach
            </select>
        </div>

        <div class="search-box-org">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
            </svg>
            <input type="text" id="inact-search-input" placeholder="Buscar por nombre, puesto o matrícula…">
        </div>
    </div>

    {{-- ── Listado Visual de Inactivos Agrupado por Departamento y Nivel ── --}}
    <div class="org-inactivos-board" id="org-inactivos-board">
        @if($inactiveUsers->isEmpty())
            <div class="org-empty-filter-box">
                <div class="empty-filter-icon">✅</div>
                <h3 class="empty-filter-title">Sin empleados inactivos</h3>
                <p class="empty-filter-subtitle">Todo el personal registrado se encuentra activo actualmente.</p>
                <a href="{{ route('users.organigrama') }}" class="btn-reset-filters-org" style="text-decoration:none;">Volver al Organigrama Activo</a>
            </div>
        @else
            <div id="inact-empty-msg" class="org-empty-filter-box" style="display: none;">
                <div class="empty-filter-icon">🔍</div>
                <h3 class="empty-filter-title">Sin coincidencias</h3>
                <p class="empty-filter-subtitle">No hay personal inactivo que coincida con los filtros aplicados.</p>
            </div>

            @if($dirInactivos->isNotEmpty() || $gerInactivos->isNotEmpty())
                <section class="inact-dept-section" data-dept="{{ $dirInactivos->isNotEmpty() ? 'DIRECCIÓN' : 'GERENCIA DE PLANTA' }}">
                    <div class="inact-dept-header">
                        <h2>DIRECCIÓN Y GERENCIA DE PLANTA</h2>
                        <span class="inact-dept-count">{{ $dirInactivos->count() + $gerInactivos->count() }}</span>
                    </div>
                    <div class="inact-cards-grid">
                        @foreach($dirInactivos as $u)
                            @include('users_views.partials.org_node', ['user' => $u, 'nivel' => 1, 'areaLabel' => 'DIRECCIÓN', 'showReactivateBtn' => true])
                        @endforeach
                        @foreach($gerInactivos as $u)
                            @include('users_views.partials.org_node', ['user' => $u, 'nivel' => 2, 'areaLabel' => 'GERENCIA DE PLANTA', 'showReactivateBtn' => true])
                        @endforeach
                    </div>
                </section>
            @endif

            @foreach($areasInactivas as $area)
                @php
                    $deptUpper = mb_strtoupper($area['label'], 'UTF-8');
                    $deptUsers = collect()
                        ->concat($area['encargados']->map(fn($u) => ['user' => $u, 'nivel' => 3]))
                        ->concat($area['empleadosByPuesto']->flatten()->map(fn($u) => ['user' => $u, 'nivel' => 4]))
                        ->concat($area['becarios']->map(fn($u) => ['user' => $u, 'nivel' => 5]));
                @endphp
                <section class="inact-dept-section" data-dept="{{ $deptUpper }}">
                    <div class="inact-dept-header">
                        <h2>{{ $deptUpper }}</h2>
                        <span class="inact-dept-count">{{ $deptUsers->count() }}</span>
                    </div>
                    <div class="inact-cards-grid">
                        @foreach($deptUsers as $entry)
                            @include('users_views.partials.org_node', [
                                'user' => $entry['user'],
                                'nivel' => $entry['nivel'],
                                'areaLabel' => $area['label'],
                                'showReactivateBtn' => true,
                            ])
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const plantaBtns = document.querySelectorAll('.inact-planta-btn');
    const areaSelect = document.getElementById('inact-area-filter');
    const searchInput = document.getElementById('inact-search-input');
    const sections = Array.from(document.querySelectorAll('.inact-dept-section'));
    const cards = Array.from(document.querySelectorAll('.org-inactivos-board .org-node'));
    const visibleBadge = document.getElementById('inactivos-visible-count');
    const activosBadge = document.getElementById('activos-total-count');
    const emptyMsg = document.getElementById('inact-empty-msg');

    let currentPlanta = 'todas';
    let currentArea = 'todas';
    let searchQuery = '';

    function applyFilters() {
        let totalVisible = 0;
        const q = searchQuery.trim().toLowerCase();

        cards.forEach(card => {
            if (card.dataset.removed === '1') {
                card.style.display = 'none';
                return;
            }
            const planta = (card.dataset.planta || '').trim().toUpperCase();
            const area = (card.dataset.area || '').trim().toUpperCase();
            const text = (card.dataset.search || '').toLowerCase();

            const matchPlanta = currentPlanta === 'todas' || planta === currentPlanta.toUpperCase();
            const matchArea = currentArea === 'todas' || area === currentArea.toUpperCase();
            const matchSearch = !q || text.includes(q);

            const ok = matchPlanta && matchArea && matchSearch;
            card.style.display = ok ? 'flex' : 'none';
            if (ok) totalVisible++;
        });

        sections.forEach(sec => {
            const visibleInSec = Array.from(sec.querySelectorAll('.org-node')).filter(c => c.style.display !== 'none');
            sec.style.display = visibleInSec.length > 0 ? '' : 'none';
            const badge = sec.querySelector('.inact-dept-count');
            if (badge) badge.textContent = visibleInSec.length;
        });

        if (visibleBadge) visibleBadge.textContent = totalVisible;
        if (emptyMsg) emptyMsg.style.display = totalVisible === 0 ? 'block' : 'none';
    }

    plantaBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            plantaBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentPlanta = this.dataset.planta || 'todas';
            applyFilters();
        });
    });

    if (areaSelect) {
        areaSelect.addEventListener('change', function () {
            currentArea = this.value || 'todas';
            applyFilters();
        });
    }

    if (searchInput) {
        let t;
        searchInput.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(() => {
                searchQuery = this.value;
                applyFilters();
            }, 150);
        });
    }

    // Reactivación rápida con confirmación corporativa
    document.addEventListener('click', async function (e) {
        const btn = e.target.closest('.btn-org-reactivate');
        if (!btn || btn.disabled) return;

        const userName = btn.dataset.userName || 'este colaborador';
        const actionUrl = btn.dataset.action;

        const confirmed = await (window.gisConfirm ? window.gisConfirm({
            title: 'Reactivar colaborador',
            text: `¿Deseas reactivar a ${userName} para que vuelva al organigrama activo?`,
            confirmButtonText: 'Reactivar',
            confirmButtonColor: '#16a34a'
        }) : Promise.resolve({ isConfirmed: confirm(`¿Reactivar a ${userName}?`) }));

        if (!confirmed || !confirmed.isConfirmed) return;

        btn.disabled = true;
        btn.textContent = 'Reactivando…';

        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(actionUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await res.json();
            if (res.ok && data.success) {
                if (window.gisToast) window.gisToast(data.message || 'Usuario reactivado.', 'success');
                const card = btn.closest('.org-node');
                if (card) {
                    card.dataset.removed = '1';
                    card.style.opacity = '0';
                    card.style.transform = 'scale(0.92)';
                    setTimeout(() => {
                        card.remove();
                        applyFilters();
                    }, 200);
                }
                if (activosBadge) {
                    activosBadge.textContent = (parseInt(activosBadge.textContent, 10) || 0) + 1;
                }
            } else {
                if (window.gisToast) window.gisToast(data.message || 'No se pudo reactivar.', 'error');
                btn.disabled = false;
                btn.textContent = 'Reactivar Personal';
            }
        } catch (err) {
            console.error(err);
            if (window.gisToast) window.gisToast('Error de red al reactivar usuario.', 'error');
            btn.disabled = false;
            btn.textContent = 'Reactivar Personal';
        }
    });
});
</script>
@endsection

