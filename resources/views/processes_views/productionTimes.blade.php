@extends('layouts.appMenu')

@section('head')
<title>Catálogo de Tiempos</title>
<link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
@vite(['resources/css/processes_views/productionTimes.css', 'resources/js/processes_views/productionTimes.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="cat-wrapper tp-wrapper">
    <!-- Encabezado principal (Estilo oficial de Catálogos GIS) -->
    <div class="glass-panel cat-header-panel tp-header-panel">
        <div class="cat-header-info">
            <div class="cat-title-row">
                <img id="tp-header-icon" src="{{ icon('hora') }}" alt="Catálogo de Tiempos" width="68" height="68" class="cat-header-icon tp-header-icon">
                <div>
                    <h1>Catálogo de Tiempos</h1>
                    <p class="cat-subtitle">
                        Gestión centralizada de tiempos estándar por O.T. activa (últimos {{ $maxOtAgeDays }} días) y plantillas maestras de producción. Solo aplica a nuevos reportes.
                    </p>
                </div>
            </div>
        </div>
        <div class="cat-header-actions tp-header-actions">
            <div class="tp-shield-pill" title="Las metas e historial de operadores ya iniciados nunca se modifican">
                <img src="{{ icon('aprobado') }}" alt="" width="28" height="28" class="tp-pill-icon" aria-hidden="true">
                <span>Reportes iniciados protegidos</span>
            </div>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if(!$tablesReady)
        <div class="glass-panel cat-alert-missing">
            <img src="{{ icon('alerta') }}" alt="" width="36" height="36" class="tp-alert-icon" aria-hidden="true">
            <div>
                <strong>Tablas pendientes de migración:</strong> Ejecute <code>php artisan migrate</code> para habilitar las plantillas maestras editables y la bitácora de auditoría. La edición de OTs activas sigue disponible con valores de respaldo.
            </div>
        </div>
    @endif

    <!-- Selector de Pestañas -->
    <div class="cat-tabs-bar tp-tabs-bar" role="tablist" aria-label="Apartados del Catálogo de Tiempos">
        <button type="button" class="cat-tab-btn active" data-tab="ot" role="tab" aria-selected="true">
            <span class="cat-tab-icon-wrap tp-tab-icon-wrap">
                <img src="{{ icon('vista_catalogo_clases') }}" alt="" width="30" height="30" class="cat-tab-icon" aria-hidden="true">
            </span>
            <span class="cat-tab-label">Tiempos por O.T. / Clase</span>
            <span class="cat-tab-count" id="tab-count-ot">{{ count($initialWorkOrders) }}</span>
        </button>

        <button type="button" class="cat-tab-btn" data-tab="plantillas" role="tab" aria-selected="false">
            <span class="cat-tab-icon-wrap tp-tab-icon-wrap">
                <img src="{{ icon('vista_catalogo_procesos') }}" alt="" width="30" height="30" class="cat-tab-icon" aria-hidden="true">
            </span>
            <span class="cat-tab-label">Plantilla Maestra (Estándares)</span>
            <span class="cat-tab-count" id="tab-count-tpl">{{ count($templateCatalog['families'] ?? []) }}</span>
        </button>

        <button type="button" class="cat-tab-btn" data-tab="bitacora" role="tab" aria-selected="false">
            <span class="cat-tab-icon-wrap tp-tab-icon-wrap">
                <img src="{{ icon('vista_logs') }}" alt="" width="30" height="30" class="cat-tab-icon" aria-hidden="true">
            </span>
            <span class="cat-tab-label">Bitácora de Cambios</span>
            <span class="cat-tab-count" id="tab-count-logs">{{ $logsCount }}</span>
        </button>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════ -->
    <!-- PESTAÑA 1: TIEMPOS POR O.T. / CLASE (SOLO ACTIVAS RECIENTES)      -->
    <!-- ══════════════════════════════════════════════════════════════════ -->
    <section id="panel-tab-ot" class="cat-tab-panel active">
        <div class="filters-bar cat-filters-bar tp-filters-grid">
            <div class="filter-group cat-search-group">
                <label for="ot-search">Buscar O.T. activa</label>
                <input type="text" id="ot-search" class="filter-input" placeholder="Número de O.T., moldura, cliente o clase...">
            </div>

            <div class="filter-group tp-filter-wide">
                <label for="ot-select">Orden de Trabajo Activa</label>
                <select id="ot-select" class="filter-select">
                    <option value="">Selecciona una O.T. activa...</option>
                </select>
            </div>

            <div class="filter-group tp-filter-wide">
                <label for="clase-select">Clase Activa</label>
                <select id="clase-select" class="filter-select" disabled>
                    <option value="">Primero selecciona una O.T.</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="ot-proc-filter">Mostrar procesos</label>
                <select id="ot-proc-filter" class="filter-select" disabled>
                    <option value="all">Todos los procesos</option>
                    <option value="active">Solo activos en O.T.</option>
                    <option value="diff">Diferentes al estándar</option>
                </select>
            </div>

            <button type="button" class="btns blue cat-btn-compact tp-filter-clear-btn" id="btn-ot-limpiar">
                Limpiar
            </button>
        </div>

        <!-- Estado vacío / Instrucción inicial -->
        <div class="glass-panel tp-empty-card" id="ot-empty-state">
            <img src="{{ icon('hora') }}" alt="" width="72" height="72" class="tp-empty-icon" aria-hidden="true">
            <h3>Selecciona una Orden de Trabajo y Clase activa</h3>
            <p>
                Solo se muestran Órdenes de Trabajo con clases en curso de los últimos <strong>{{ $maxOtAgeDays }} días</strong>.
                Las OTs completadas, desactivadas o antiguas están bloqueadas automáticamente para proteger el historial.
            </p>
        </div>

        <!-- Panel de detalle y edición de la clase seleccionada -->
        <div id="ot-editor-container" class="tp-editor-stack" style="display: none;">
            <!-- Tarjeta resumen de la clase -->
            <div class="glass-panel tp-summary-strip" id="ot-class-summary">
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Orden de Trabajo</span>
                    <strong class="tp-chip-value" id="sum-ot-id">—</strong>
                </div>
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Moldura</span>
                    <strong class="tp-chip-value" id="sum-moldura">—</strong>
                </div>
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Clase / Familia</span>
                    <strong class="tp-chip-value" id="sum-clase">—</strong>
                </div>
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Tamaño</span>
                    <strong class="tp-chip-value" id="sum-tamanio">—</strong>
                </div>
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Pedido</span>
                    <strong class="tp-chip-value" id="sum-pedido">—</strong>
                </div>
                <div class="tp-summary-chip">
                    <span class="tp-chip-label">Término Est.</span>
                    <strong class="tp-chip-value" id="sum-termino">—</strong>
                </div>
            </div>

            <!-- Banner informativo si hay operadores actualmente en máquina -->
            <div class="glass-panel tp-operators-banner" id="ot-active-ops-banner" style="display: none;">
                <img src="{{ icon('alerta') }}" alt="Aviso" width="42" height="42" class="tp-banner-icon">
                <div class="tp-banner-content">
                    <strong>Operadores trabajando esta clase en este momento</strong>
                    <p id="ot-active-ops-text">
                        Sus reportes ya iniciados conservarán intacto su tiempo estándar original. Cualquier modificación aplicará únicamente a los próximos reportes que se inicien.
                    </p>
                    <div class="tp-active-ops-pills" id="ot-active-ops-list"></div>
                </div>
            </div>

            <!-- Tabla editable de tiempos de la clase -->
            <div class="glass-panel cat-table-card">
                <div class="table-card-header tp-table-header">
                    <div class="tp-header-left">
                        <h2 id="ot-table-title">Tiempos de Producción por Proceso</h2>
                        <div class="cat-header-badges">
                            <span class="table-results-badge" id="ot-proc-count-badge">0 Procesos</span>
                            <span class="table-results-badge tp-badge-dirty" id="ot-dirty-badge" style="display: none;">0 Sin guardar</span>
                        </div>
                    </div>
                    <div class="tp-table-actions">
                        <button type="button" class="btns blue tp-action-btn" id="btn-ot-restore" disabled>
                            <img src="{{ icon('reiniciar') }}" alt="" width="24" height="24" class="tp-btn-icon" aria-hidden="true">
                            <span>Restaurar a estándar</span>
                        </button>
                        <button type="button" class="btns tp-action-btn" id="btn-ot-save" disabled>
                            <img src="{{ icon('guardado') }}" alt="" width="24" height="24" class="tp-btn-icon" aria-hidden="true">
                            <span>Guardar cambios</span>
                        </button>
                    </div>
                </div>

                <div class="cat-table-scroll">
                    <table class="gis-table tp-table" id="ot-times-table">
                        <thead>
                            <tr>
                                <th class="tp-col-proc">Proceso</th>
                                <th class="tp-col-status">Estado en O.T.</th>
                                <th class="tp-col-std">Estándar (min)</th>
                                <th class="tp-col-cur">Actual (min)</th>
                                <th class="tp-col-input">Nuevo Tiempo (min)</th>
                                <th class="tp-col-diff">Diferencia</th>
                                <th class="tp-col-meta">Meta 8h (420)</th>
                                <th class="tp-col-meta">Meta 12h (660)</th>
                            </tr>
                        </thead>
                        <tbody id="ot-times-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <!-- ══════════════════════════════════════════════════════════════════ -->
    <!-- PESTAÑA 2: PLANTILLA MAESTRA (TIEMPOS ESTÁNDAR PARA FUTURAS OTs)  -->
    <!-- ══════════════════════════════════════════════════════════════════ -->
    <section id="panel-tab-plantillas" class="cat-tab-panel">
        <div class="filters-bar cat-filters-bar tp-filters-grid">
            <div class="filter-group tp-filter-wide">
                <label for="tpl-family-select">Familia de Clase</label>
                <select id="tpl-family-select" class="filter-select"></select>
            </div>

            <div class="filter-group">
                <label for="tpl-size-select">Tamaño</label>
                <select id="tpl-size-select" class="filter-select"></select>
            </div>

            <div class="filter-group cat-search-group">
                <label for="tpl-search">Filtrar proceso</label>
                <input type="text" id="tpl-search" class="filter-input" placeholder="Buscar proceso por nombre...">
            </div>

            <button type="button" class="btns blue cat-btn-compact tp-filter-clear-btn" id="btn-tpl-limpiar">
                Limpiar
            </button>
        </div>

        <div class="glass-panel tp-info-banner">
            <img src="{{ icon('vista_catalogo_procesos') }}" alt="" width="42" height="42" class="tp-banner-icon" aria-hidden="true">
            <div class="tp-banner-content">
                <strong>Plantilla Maestra por Tamaño de Molde (Aplica solo a Futuras OTs)</strong>
                <p>
                    Edita los tiempos estándar de <strong>Chico</strong>, <strong>Mediano</strong> y <strong>Grande</strong> en una sola vista.
                    Nunca modifican OTs ya creadas ni reportes iniciados.
                </p>
                <div class="tp-size-guide">
                    <span class="tp-size-guide-chip tp-size-chico"><strong>Chico:</strong> Alto 4"–7" · Diám. 4"–5"</span>
                    <span class="tp-size-guide-chip tp-size-mediano"><strong>Mediano:</strong> Alto 7"–10" · Diám. 5"–6"</span>
                    <span class="tp-size-guide-chip tp-size-grande"><strong>Grande:</strong> Alto 10"–13" · Diám. 6"–8"</span>
                </div>
            </div>
        </div>

        <div class="glass-panel cat-table-card">
            <div class="table-card-header tp-table-header">
                <div class="tp-header-left">
                    <h2 id="tpl-table-title">Estándares de Plantilla</h2>
                    <div class="cat-header-badges">
                        <span class="table-results-badge" id="tpl-count-badge">0 Procesos</span>
                        <span class="table-results-badge tp-badge-dirty" id="tpl-dirty-badge" style="display: none;">0 Sin guardar</span>
                    </div>
                </div>
                <div class="tp-table-actions">
                    <button type="button" class="btns blue tp-action-btn" id="btn-tpl-restore" {{ !$tablesReady ? 'disabled' : '' }}>
                        <img src="{{ icon('reiniciar') }}" alt="" width="24" height="24" class="tp-btn-icon" aria-hidden="true">
                        <span>Restaurar valores base</span>
                    </button>
                    <button type="button" class="btns tp-action-btn" id="btn-tpl-save" disabled>
                        <img src="{{ icon('guardado') }}" alt="" width="24" height="24" class="tp-btn-icon" aria-hidden="true">
                        <span>Guardar plantilla</span>
                    </button>
                </div>
            </div>

            <div class="cat-table-scroll">
                <table class="gis-table tp-table tp-matrix-table" id="tpl-times-table">
                    <thead id="tpl-times-thead">
                        <tr>
                            <th class="tp-col-proc">Proceso</th>
                            <th class="tp-col-size-group">Chico (min · Meta 420 / 660)</th>
                            <th class="tp-col-size-group">Mediano (min · Meta 420 / 660)</th>
                            <th class="tp-col-size-group">Grande (min · Meta 420 / 660)</th>
                        </tr>
                    </thead>
                    <tbody id="tpl-times-tbody"></tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- ══════════════════════════════════════════════════════════════════ -->
    <!-- PESTAÑA 3: BITÁCORA DE AUDITORÍA                                  -->
    <!-- ══════════════════════════════════════════════════════════════════ -->
    <section id="panel-tab-bitacora" class="cat-tab-panel">
        <div class="filters-bar cat-filters-bar tp-filters-grid">
            <div class="filter-group cat-search-group">
                <label for="log-search">Buscar en bitácora</label>
                <input type="text" id="log-search" class="filter-input" placeholder="O.T., clase, matrícula, usuario o motivo...">
            </div>

            <div class="filter-group">
                <label for="log-scope-filter">Alcance</label>
                <select id="log-scope-filter" class="filter-select">
                    <option value="all">Todos los cambios</option>
                    <option value="ot_clase">Tiempos por O.T. / Clase</option>
                    <option value="plantilla_maestra">Plantilla Maestra</option>
                </select>
            </div>

            <button type="button" class="btns blue cat-btn-compact tp-filter-clear-btn" id="btn-log-refresh">
                Actualizar
            </button>
        </div>

        <div class="glass-panel cat-table-card">
            <div class="table-card-header">
                <h2>Historial de Modificaciones de Tiempos</h2>
                <div class="cat-header-badges">
                    <span class="table-results-badge" id="log-results-badge">0 Registros</span>
                </div>
            </div>

            <div class="cat-table-scroll">
                <table class="gis-table tp-table" id="log-table">
                    <thead>
                        <tr>
                            <th class="tp-log-col-date">Fecha / Hora</th>
                            <th class="tp-log-col-scope">Alcance</th>
                            <th class="tp-log-col-target">O.T. / Clase</th>
                            <th class="tp-log-col-user">Responsable</th>
                            <th class="tp-log-col-reason">Motivo</th>
                            <th class="tp-log-col-changes">Cambios Realizados</th>
                        </tr>
                    </thead>
                    <tbody id="log-tbody"></tbody>
                </table>
            </div>

            <div class="tp-pagination" id="log-pagination" style="display: none;">
                <button type="button" class="btns blue cat-btn-compact" id="btn-log-prev">Anterior</button>
                <span id="log-page-info">Página 1 de 1</span>
                <button type="button" class="btns blue cat-btn-compact" id="btn-log-next">Siguiente</button>
            </div>
        </div>
    </section>
</div>

<!-- MODAL DE CONFIRMACIÓN CON DIFF ANTES -> DESPUÉS Y MOTIVO OBLIGATORIO -->
<div class="modal-overlay cat-modal-overlay" id="modal-confirm-save" style="display: none;" aria-hidden="true">
    <div class="cat-modal-box tp-modal-box" role="dialog" aria-modal="true" aria-labelledby="modal-save-title">
        <div class="cat-modal-header">
            <div class="tp-modal-title-wrap">
                <img src="{{ icon('guardado') }}" alt="" width="34" height="34" class="tp-modal-header-icon" aria-hidden="true">
                <h2 id="modal-save-title">Confirmar Modificación de Tiempos</h2>
            </div>
            <button type="button" class="cat-modal-close" data-close="modal-confirm-save" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar" width="24" height="24">
            </button>
        </div>

        <form id="form-confirm-save" class="cat-modal-form">
            <div class="cat-modal-body">
                <div class="tp-modal-context" id="modal-save-context"></div>

                <div class="tp-modal-shield-note">
                    <img src="{{ icon('aprobado') }}" alt="" width="26" height="26" class="tp-note-icon" aria-hidden="true">
                    <span>Los reportes ya iniciados e históricos permanecerán intactos. Este cambio aplicará únicamente a reportes nuevos.</span>
                </div>

                <div class="tp-diff-box">
                    <div class="tp-diff-header">Resumen de cambios a guardar (<span id="modal-diff-count">0</span>)</div>
                    <div class="tp-diff-list" id="modal-diff-list"></div>
                </div>

                <div class="cat-form-grid tp-reason-grid">
                    <div class="cat-field cat-field-wide">
                        <label for="save-reason-category">Motivo de la modificación <span class="cat-required">*</span></label>
                        <select id="save-reason-category" required>
                            <option value="">Selecciona un motivo...</option>
                            @foreach($reasonCategories as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="cat-field cat-field-wide">
                        <label for="save-reason-detail">Detalle u observación <span id="save-detail-req" class="cat-required" style="display: none;">*</span></label>
                        <textarea id="save-reason-detail" rows="3" maxlength="500" placeholder="Opcional (obligatorio si seleccionas 'Otro motivo'). Ej. Ajuste por cambio de inserto cerámico en torno CNC..."></textarea>
                    </div>
                </div>
            </div>

            <div class="cat-modal-footer">
                <button type="button" class="btns blue cat-btn-compact" data-close="modal-confirm-save">Cancelar</button>
                <button type="submit" class="btns cat-btn-compact tp-action-btn" id="btn-confirm-save-submit">
                    <img src="{{ icon('guardado') }}" alt="" width="24" height="24" class="tp-btn-icon" aria-hidden="true">
                    <span>Confirmar y Guardar</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    window.tiemposConfig = {
        tablesReady: @json($tablesReady),
        maxOtAgeDays: @json($maxOtAgeDays),
        initialWorkOrders: @json($initialWorkOrders),
        templateCatalog: @json($templateCatalog),
        routes: {
            workOrders: @json(route('times.work_orders')),
            classShowBase: @json(url('/tiemposProduccion/api/class')),
            classSaveBase: @json(url('/tiemposProduccion/api/class')),
            templatesIndex: @json(route('times.templates.index')),
            templatesSave: @json(route('times.templates.save')),
            logs: @json(route('times.logs')),
        },
        icons: {
            ot: @json(icon('hora')),
            plantillas: @json(icon('vista_catalogo_procesos')),
            bitacora: @json(icon('vista_logs')),
            alerta: @json(icon('alerta')),
            aprobado: @json(icon('aprobado')),
            loading: @json(icon('loading')),
        },
    };
</script>
@endsection
