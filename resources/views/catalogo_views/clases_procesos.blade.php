@extends('layouts.appMenu')

@section('head')
<title>Catálogo de Clases y Procesos</title>
<link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
@vite(['resources/css/catalogo_views/clases_procesos.css', 'resources/js/catalogo_views/clases_procesos.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="cat-wrapper">
    <!-- Encabezado principal -->
    <div class="glass-panel cat-header-panel">
        <div class="cat-header-info">
            <div class="cat-title-row">
                <img src="{{ icon('vista_crear_modificar_ot') }}" alt="Catálogo de Clases y Procesos" class="cat-header-icon">
                <div>
                    <h1>Catálogo de Clases y Procesos</h1>
                    <p class="cat-subtitle">
                        Administración centralizada de clases, plantillas de procesos y procesos de producción (Master / Ingeniería / Programación / Sistemas).
                    </p>
                </div>
            </div>
        </div>
        <div class="cat-header-actions">
            <button type="button" class="btns" id="btn-nueva-clase" {{ !$tablesReady ? 'disabled' : '' }}>
                + Nueva Clase
            </button>
            <button type="button" class="btns blue" id="btn-nuevo-proceso" {{ !$tablesReady ? 'disabled' : '' }} style="display: none;">
                + Nuevo Proceso
            </button>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if(!$tablesReady)
        <div class="glass-panel cat-alert-missing">
            <strong>Tablas pendientes de creación:</strong> Ejecute <code>php artisan migrate</code> y <code>php artisan db:seed --class=CatalogoClasesProcesosSeeder</code> para habilitar este módulo.
        </div>
    @endif

    <!-- Selector de Pestañas -->
    <div class="cat-tabs-bar">
        <button type="button" class="cat-tab-btn active" data-tab="clases">
            <span>Catálogo de Clases</span>
            <span class="cat-tab-count" id="tab-count-clases">0</span>
        </button>
        <button type="button" class="cat-tab-btn" data-tab="procesos">
            <span>Catálogo de Procesos</span>
            <span class="cat-tab-count" id="tab-count-procesos">0</span>
        </button>
    </div>

    <!-- PESTAÑA 1: CLASES -->
    <section id="panel-tab-clases" class="cat-tab-panel active">
        <div class="filters-bar cat-filters-bar">
            <div class="filter-group cat-search-group">
                <label for="cl-search">Buscar clase</label>
                <input type="text" id="cl-search" class="filter-input" placeholder="Número, nombre, prefijo o proceso...">
            </div>

            <div class="filter-group">
                <label for="cl-filter-procesos">Plantilla</label>
                <select id="cl-filter-procesos" class="filter-select">
                    <option value="all">Todas</option>
                    <option value="with">Con procesos</option>
                    <option value="without">Sin procesos</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="cl-filter-estado">Estado</label>
                <select id="cl-filter-estado" class="filter-select">
                    <option value="all">Todas</option>
                    <option value="active" selected>Activas</option>
                    <option value="inactive">Inactivas</option>
                </select>
            </div>

            <button type="button" class="btns blue cat-btn-compact" id="btn-cl-limpiar">
                Limpiar
            </button>
        </div>

        <div class="glass-panel cat-table-card">
            <div class="table-card-header">
                <h2>Clases Registradas (Numeración Oficial de Planta)</h2>
                <div class="cat-header-badges">
                    <span class="table-results-badge" id="cl-active-badge">0 Activas</span>
                    <span class="table-results-badge" id="cl-results-badge">0 Resultados</span>
                </div>
            </div>

            <div class="cat-table-scroll">
                <table class="gis-table" id="cl-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">#</th>
                            <th>Nombre de Clase</th>
                            <th style="width: 90px;">Prefijo</th>
                            <th>Procesos de Plantilla</th>
                            <th style="width: 110px;">Vínculos OT</th>
                            <th style="width: 105px;">Estado</th>
                            <th style="width: 165px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="cl-tbody"></tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- PESTAÑA 2: PROCESOS -->
    <section id="panel-tab-procesos" class="cat-tab-panel">
        <div class="filters-bar cat-filters-bar">
            <div class="filter-group cat-search-group">
                <label for="pr-search">Buscar proceso</label>
                <input type="text" id="pr-search" class="filter-input" placeholder="Nombre o clave técnica...">
            </div>

            <div class="filter-group">
                <label for="pr-filter-tipo">Tipo</label>
                <select id="pr-filter-tipo" class="filter-select">
                    <option value="all">Todos</option>
                    <option value="native">Nativos (con tabla propia)</option>
                    <option value="custom">Personalizados (captura simple)</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="pr-filter-estado">Estado</label>
                <select id="pr-filter-estado" class="filter-select">
                    <option value="all">Todos</option>
                    <option value="active" selected>Activos</option>
                    <option value="inactive">Inactivos</option>
                </select>
            </div>

            <button type="button" class="btns blue cat-btn-compact" id="btn-pr-limpiar">
                Limpiar
            </button>
        </div>

        <div class="glass-panel cat-table-card">
            <div class="table-card-header">
                <h2>Procesos de Producción</h2>
                <div class="cat-header-badges">
                    <span class="table-results-badge" id="pr-active-badge">0 Activos</span>
                    <span class="table-results-badge" id="pr-results-badge">0 Resultados</span>
                </div>
            </div>

            <div class="cat-table-scroll">
                <table class="gis-table" id="pr-table">
                    <thead>
                        <tr>
                            <th style="width: 80px;">Orden</th>
                            <th>Nombre del Proceso</th>
                            <th>Clave Técnica</th>
                            <th style="width: 150px;">Tipo</th>
                            <th style="width: 110px;">Clases / Uso</th>
                            <th style="width: 105px;">Estado</th>
                            <th style="width: 165px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="pr-tbody"></tbody>
                </table>
            </div>
        </div>
    </section>
</div>

<!-- MODAL: CREAR / EDITAR CLASE -->
<div class="overlay-bg cat-modal-overlay" id="modal-clase" style="display: none;">
    <div class="glass-panel cat-modal-box">
        <div class="cat-modal-header">
            <h3 id="modal-clase-title">Nueva Clase</h3>
            <button type="button" class="cat-modal-close" data-close="modal-clase">&times;</button>
        </div>
        <form id="form-clase">
            @csrf
            <input type="hidden" id="clase-id" value="">

            <div class="cat-form-grid">
                <div class="cat-field">
                    <label for="clase-orden">Número / Código *</label>
                    <input type="number" id="clase-orden" name="orden" required min="1" max="999" placeholder="Ej. 19">
                    <small class="cat-help-text">Puedes usar un código reservado libre (19–29, 39, 45–49 o 57+).</small>
                </div>

                <div class="cat-field">
                    <label for="clase-prefijo">Prefijo de Código</label>
                    <input type="text" id="clase-prefijo" name="prefijo" maxlength="20" placeholder="Ej. MP">
                </div>

                <div class="cat-field cat-field-wide">
                    <label for="clase-nombre">Nombre de la Clase *</label>
                    <input type="text" id="clase-nombre" name="nombre" required maxlength="120" placeholder="Ej. MOLDE DE PRENSA">
                    <small class="cat-help-text" id="clase-nombre-lock-note" style="display: none;">
                        Esta clase ya tiene OTs vinculadas; su número y nombre están bloqueados para preservar la auditoría.
                    </small>
                </div>

                <div class="cat-field cat-field-wide">
                    <label for="clase-tipo-base">Perfil Técnico Especial</label>
                    <select id="clase-tipo-base" name="tipo_base">
                        @foreach($baseTypeOptions as $val => $label)
                            <option value="{{ $val }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="cat-field cat-field-checkbox">
                    <label class="cat-inline-check">
                        <input type="checkbox" id="clase-soldadura" name="requiere_soldadura" value="1">
                        <span>Requiere captura de tipo de soldadura en O.T.</span>
                    </label>
                </div>
            </div>

            <div class="cat-template-section">
                <div class="cat-template-header">
                    <label>Plantilla de Procesos de Maquinado</label>
                    <div class="cat-template-actions">
                        <button type="button" class="cat-link-btn" id="btn-tpl-select-all">Marcar todos</button>
                        <button type="button" class="cat-link-btn" id="btn-tpl-clear">Limpiar</button>
                    </div>
                </div>
                <p class="cat-help-text">
                    Los procesos marcados aquí se asignarán automáticamente en Programación y aparecerán al Operador cuando esta clase se agregue a una O.T.
                </p>
                <div class="cat-procesos-checklist" id="clase-procesos-checklist"></div>
            </div>

            <div class="cat-modal-footer">
                <button type="button" class="btns danger" data-close="modal-clase">Cancelar</button>
                <button type="submit" class="btns" id="btn-save-clase">Guardar Clase</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: CREAR / EDITAR PROCESO -->
<div class="overlay-bg cat-modal-overlay" id="modal-proceso" style="display: none;">
    <div class="glass-panel cat-modal-box cat-modal-sm">
        <div class="cat-modal-header">
            <h3 id="modal-proceso-title">Nuevo Proceso</h3>
            <button type="button" class="cat-modal-close" data-close="modal-proceso">&times;</button>
        </div>
        <form id="form-proceso">
            @csrf
            <input type="hidden" id="proceso-id" value="">

            <div class="cat-form-grid">
                <div class="cat-field cat-field-wide">
                    <label for="proceso-nombre">Nombre del Proceso *</label>
                    <input type="text" id="proceso-nombre" name="nombre_display" required maxlength="120" placeholder="Ej. Pulido Final">
                    <small class="cat-help-text" id="proceso-nombre-lock-note" style="display: none;">
                        Proceso nativo o con historial: el nombre está bloqueado por trazabilidad. Puedes ajustar su orden de secuencia.
                    </small>
                </div>

                <div class="cat-field">
                    <label for="proceso-orden">Orden de Secuencia *</label>
                    <input type="number" id="proceso-orden" name="orden_secuencia" required min="1" max="999" value="25">
                </div>
            </div>

            <div class="cat-info-banner" id="proceso-custom-info">
                Los procesos creados desde aquí operan con <strong>captura simple (Cumple Sí/No y observaciones)</strong> en la vista del operador, sin afectar la estructura de las tablas nativas.
            </div>

            <div class="cat-modal-footer">
                <button type="button" class="btns danger" data-close="modal-proceso">Cancelar</button>
                <button type="submit" class="btns" id="btn-save-proceso">Guardar Proceso</button>
            </div>
        </form>
    </div>
</div>

<script>
    window.catalogoClasesInitial = @json($clasesData);
    window.catalogoProcesosInitial = @json($procesosData);
    window.catalogoRoutes = {
        storeClase: @json(route('catalogo.clases.store')),
        updateClaseBase: @json(url('/catalogo-clases-procesos/clases')),
        storeProceso: @json(route('catalogo.procesos.store')),
        updateProcesoBase: @json(url('/catalogo-clases-procesos/procesos')),
    };
    window.catalogoIcons = {
        edit: @json(icon('editar_user')),
        activate: @json(icon('activar')),
        inactivate: @json(icon('inactivar')),
        delete: @json(icon('eliminar')),
    };
</script>
@endsection
