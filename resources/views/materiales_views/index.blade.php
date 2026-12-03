@extends('layouts.appMenu')

@section('head')
<title>Catálogo de Materiales (F-ING-TDM)</title>
<link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
@vite(['resources/css/materiales_views/materiales.css', 'resources/js/materiales_views/materiales.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="mat-wrapper">
    <!-- Encabezado principal -->
    <div class="glass-panel mat-header-panel">
        <div class="mat-header-info">
            <div class="mat-title-row">
                <img src="{{ icon('vista_catalogo_materiales') }}" alt="Catálogo de Materiales" class="mat-header-icon">
                <div>
                    <h1>Catálogo de Materiales</h1>
                    <p class="mat-subtitle">
                        Administración de materiales y grados oficiales para Órdenes de Trabajo.
                        <span class="mat-doc-badge">Código: F-ING-TDM</span>
                    </p>
                </div>
            </div>
        </div>
        <div class="mat-header-actions">
            <button type="button" class="btns" id="btn-nuevo-material" {{ !$tableReady ? 'disabled' : '' }}>
                + Nuevo Material
            </button>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if(!$tableReady)
        <div class="glass-panel mat-alert-missing">
            <strong>Tabla pendiente de creación:</strong> La tabla <code>materiales</code> aún no existe en la base de datos. Ejecute el script SQL o <code>php artisan migrate</code> para habilitar la administración.
        </div>
    @endif

    <!-- Barra de filtros GIS -->
    <div class="filters-bar mat-filters-bar">
        <div class="filter-group mat-search-group">
            <label for="mat-search">Buscar</label>
            <input type="text" id="mat-search" class="filter-input" placeholder="Grado, aleación o descripción...">
        </div>

        <div class="filter-group">
            <label for="mat-filter-uso">Uso</label>
            <select id="mat-filter-uso" class="filter-select">
                <option value="">Todos</option>
                @foreach($usoOptions as $usoOpt)
                    <option value="{{ $usoOpt }}">{{ $usoOpt }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-group">
            <label for="mat-filter-compra">Compra</label>
            <select id="mat-filter-compra" class="filter-select">
                <option value="">Todas</option>
                @foreach($compraOptions as $compraOpt)
                    <option value="{{ $compraOpt }}">{{ $compraOpt }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-group">
            <label for="mat-filter-estado">Estado</label>
            <select id="mat-filter-estado" class="filter-select">
                <option value="all">Todos</option>
                <option value="active" selected>Activos</option>
                <option value="inactive">Inactivos</option>
            </select>
        </div>

        <button type="button" class="btns blue mat-btn-compact" id="btn-limpiar-filtros">
            Limpiar
        </button>
    </div>

    <!-- Tarjeta de tabla GIS -->
    <div class="glass-panel mat-table-card">
        <div class="table-card-header">
            <h2>Tabla de Materiales</h2>
            <div class="mat-header-badges">
                <span class="table-results-badge" id="mat-active-badge">0 Activos</span>
                <span class="table-results-badge" id="mat-results-badge">0 Resultados</span>
            </div>
        </div>

        <div class="mat-table-scroll">
            <table class="gis-table" id="mat-table">
                <thead>
                    <tr>
                        <th>Material / Grado</th>
                        <th>Descripción</th>
                        <th>Uso</th>
                        <th>Compra</th>
                        <th class="mat-text-center">Estado</th>
                        <th class="mat-text-center">Registros en O.T.</th>
                        <th class="mat-text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="mat-tbody">
                    <tr>
                        <td colspan="7" class="mat-empty-cell">Cargando catálogo de materiales...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Alta / Edición de Material -->
<div class="modal-overlay mat-modal-overlay" id="mat-modal-overlay" hidden aria-hidden="true">
    <div class="mat-modal-card" role="dialog" aria-modal="true" aria-labelledby="mat-modal-title">
        <div class="mat-modal-header">
            <h2 id="mat-modal-title">Nuevo Material</h2>
            <button type="button" class="mat-modal-close" id="btn-close-modal" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="mat-form" novalidate>
            @csrf
            <input type="hidden" id="mat-id" value="">

            <div class="mat-modal-body">
                <div class="mat-usage-warning" id="mat-usage-warning" hidden>
                    <strong>Trazabilidad histórica:</strong> Este material está referenciado en <span id="mat-usage-warning-count">0</span> clase(s) de O.T. Modificar su nombre solo aplicará a nuevas Órdenes de Trabajo; las O.T. anteriores conservarán su registro intacto.
                </div>

                <div class="mat-form-group">
                    <label for="mat-nombre">Material / Grado <span class="mat-required">*</span></label>
                    <input type="text" id="mat-nombre" name="nombre" maxlength="80" required placeholder="Ej. HG - SS10, INOX 304, 4140">
                </div>

                <div class="mat-form-group">
                    <label for="mat-descripcion">Descripción</label>
                    <input type="text" id="mat-descripcion" name="descripcion" maxlength="255" placeholder="Ej. H.G. CLASE 30">
                </div>

                <div class="mat-form-row">
                    <div class="mat-form-group">
                        <label for="mat-uso">Uso</label>
                        <input type="text" id="mat-uso" name="uso" list="mat-uso-datalist" maxlength="100" placeholder="Ej. MOLDURA Y EQUIPO">
                        <datalist id="mat-uso-datalist">
                            @foreach($usoOptions as $usoOpt)
                                <option value="{{ $usoOpt }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    <div class="mat-form-group">
                        <label for="mat-compra">Compra</label>
                        <select id="mat-compra" name="compra">
                            <option value="">-- Seleccione --</option>
                            @foreach($compraOptions as $compraOpt)
                                <option value="{{ $compraOpt }}">{{ $compraOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            <div class="mat-modal-footer">
                <button type="button" class="btns blue mat-btn-compact" id="btn-cancel-modal">Cancelar</button>
                <button type="submit" class="btns mat-btn-compact" id="btn-submit-modal">Guardar Material</button>
            </div>
        </form>
    </div>
</div>

<!-- Overlay de carga -->
<div class="mat-loading-overlay" id="mat-loading-overlay" hidden>
    <div class="mat-loading-box">
        <img src="{{ icon('loading') }}" alt="Procesando...">
        <span>Procesando solicitud...</span>
    </div>
</div>

<script>
    window.materialesData = @json($materialesData);
    window.materialesRoutes = {
        store: @json(route('materiales.store')),
        updateTemplate: @json(route('materiales.update', ['id' => 999999])),
        toggleTemplate: @json(route('materiales.toggle', ['id' => 999999]))
    };
</script>
@endsection
