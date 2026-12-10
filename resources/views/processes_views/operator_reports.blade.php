@extends('layouts.appMenu')

@section('head')
    <title>Modificación de Reportes de Operadores</title>
    <link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
    @vite(['resources/css/processes_views/operator_reports.css', 'resources/js/processes_views/operator_reports.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="oprep-wrapper">
    {{-- Encabezado principal (Diseño Catálogo de Materiales / Clases y Procesos) --}}
    <div class="glass-panel oprep-header-panel">
        <div class="oprep-header-info">
            <div class="oprep-title-row">
                <img src="{{ icon('vista_reporte_piezas') }}" alt="Modificación de Reportes" class="oprep-header-icon" id="oprep-header-icon">
                <div>
                    <h1>Modificación de Reportes de Operadores</h1>
                    <p class="oprep-subtitle">
                        Control de fechas de captura, correcciones auditadas y ventanas temporales de contingencia.
                        <span class="oprep-doc-badge">Master · Supervisor · Sistemas</span>
                    </p>
                </div>
            </div>
        </div>
        <div class="oprep-header-actions">
            <button type="button" class="btns" id="btnOpenContingencyModal" {{ ! $tablesReady ? 'disabled' : '' }}>
                + Habilitar Fechas Anteriores
            </button>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if (! $tablesReady)
        <div class="glass-panel oprep-alert-missing">
            <strong>Tablas de auditoría pendientes:</strong> Ejecute <code>php artisan migrate</code> para habilitar el historial de modificaciones y las ventanas de contingencia.
        </div>
    @endif

    {{-- Banner en vivo de estado de Contingencia --}}
    <div class="glass-panel oprep-contingency-bar" id="contingencyStatusBar">
        <div class="oprep-contingency-status-main" id="contingencyStatusContent">
            <span class="oprep-status-pill is-locked">
                <span class="oprep-status-dot"></span>
                <span>BLOQUEO ACTIVO — Operadores solo pueden registrar fecha de HOY (y ayer en Turno Noche 00:00–06:30)</span>
            </span>
        </div>
    </div>

    {{-- Pestañas estilo Catálogo de Clases y Procesos --}}
    <div class="oprep-tabs-bar" role="tablist">
        <button type="button" class="oprep-tab-btn active" data-tab="reports" role="tab" aria-selected="true">
            <span class="oprep-tab-icon-wrap">
                <img src="{{ icon('vista_reporte_piezas') }}" alt="Reportes" class="oprep-tab-icon">
            </span>
            <span>Reportes de Operadores</span>
            <span class="oprep-tab-count" id="badgeReportsCount">0</span>
        </button>

        <button type="button" class="oprep-tab-btn" data-tab="history" role="tab" aria-selected="false">
            <span class="oprep-tab-icon-wrap">
                <img src="{{ icon('vista_logs') }}" alt="Historial" class="oprep-tab-icon">
            </span>
            <span>Historial de Modificaciones</span>
            <span class="oprep-tab-count" id="badgeHistoryCount">0</span>
        </button>

        <button type="button" class="oprep-tab-btn" data-tab="contingencies" role="tab" aria-selected="false">
            <span class="oprep-tab-icon-wrap">
                <img src="{{ icon('calendario') }}" alt="Contingencias" class="oprep-tab-icon">
            </span>
            <span>Ventanas de Contingencia</span>
            <span class="oprep-tab-count" id="badgeContingenciesCount">{{ $activeContingenciesCount }}</span>
        </button>
    </div>

    {{-- =====================================================================
         PESTAÑA 1: REPORTES DE OPERADORES
         ===================================================================== --}}
    <section class="oprep-tab-panel active" id="tab-reports">
        <div class="filters-bar oprep-filters-bar">
            <div class="filter-group oprep-search-group">
                <label for="fRepSearch">Buscar Operador</label>
                <input type="text" id="fRepSearch" class="filter-input" placeholder="Matrícula o nombre del operador...">
            </div>

            <div class="filter-group oprep-fg-sm">
                <label for="fRepOt">O.T.</label>
                <input type="text" id="fRepOt" class="filter-input" placeholder="Ej. 6830">
            </div>

            <div class="filter-group oprep-fg-date">
                <label for="fRepStart">Desde</label>
                <input type="date" id="fRepStart" class="filter-input" min="{{ $minEditableDate }}" max="{{ $serverToday }}">
            </div>

            <div class="filter-group oprep-fg-date">
                <label for="fRepEnd">Hasta</label>
                <input type="date" id="fRepEnd" class="filter-input" min="{{ $minEditableDate }}" max="{{ $serverToday }}">
            </div>

            <div class="filter-group">
                <label for="fRepProcess">Proceso</label>
                <select id="fRepProcess" class="filter-select">
                    <option value="Todos">Todos</option>
                    @foreach ($processes as $proc)
                        <option value="{{ $proc }}">{{ $proc }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filter-group oprep-fg-sm">
                <label for="fRepMachine">Máquina</label>
                <select id="fRepMachine" class="filter-select">
                    <option value="Todas">Todas</option>
                    @foreach ($machines as $mach)
                        <option value="{{ $mach }}">{{ str_replace('_', ' y ', $mach) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filter-group oprep-fg-sm">
                <label for="fRepEstado">Filtro Rápido</label>
                <select id="fRepEstado" class="filter-select">
                    <option value="all">Todos</option>
                    <option value="active">Activos en máquina</option>
                    <option value="modified">Modificados</option>
                    <option value="backdated">Extemporáneos</option>
                    <option value="empty">Vacíos (0 pzas)</option>
                </select>
            </div>

            <button type="button" class="btns oprep-btn-compact" id="btnSearchReports">Buscar</button>
            <button type="button" class="btns blue oprep-btn-compact oprep-btn-clear" id="btnClearReports">Limpiar</button>
        </div>

        <div class="glass-panel oprep-table-card">
            <div class="table-card-header">
                <h2>Tabla de Reportes de Operadores</h2>
                <div class="oprep-header-badges">
                    <span class="table-results-badge">Solo O.T. en proceso · Últimos {{ $maxEditableDays }} días</span>
                    <span class="table-results-badge" id="reportsResultsBadge">Cargando...</span>
                </div>
            </div>

            <div class="oprep-table-scroll">
                <table class="gis-table" id="oprep-table">
                    <thead>
                        <tr>
                            <th class="oprep-text-center">Fecha</th>
                            <th>Turno</th>
                            <th>Operador</th>
                            <th>O.T.</th>
                            <th>Proceso</th>
                            <th class="oprep-text-center">Máquina</th>
                            <th class="oprep-text-center">Avance</th>
                            <th class="oprep-text-center">Estado</th>
                            <th class="oprep-text-center">Acciones</th>
                        </tr>
                    </thead>
                    <tbody id="reportsTableBody">
                        <tr>
                            <td colspan="9" class="oprep-empty-cell">Cargando reportes de operadores...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="oprep-pagination" id="reportsPagination"></div>
        </div>
    </section>

    {{-- =====================================================================
         PESTAÑA 2: HISTORIAL DE MODIFICACIONES (AUDITORÍA)
         ===================================================================== --}}
    <section class="oprep-tab-panel" id="tab-history">
        <div class="filters-bar oprep-filters-bar">
            <div class="filter-group oprep-search-group">
                <label for="fHistSearch">Buscar</label>
                <input type="text" id="fHistSearch" class="filter-input" placeholder="Responsable, operador, #Meta o motivo...">
            </div>

            <div class="filter-group oprep-fg-sm">
                <label for="fHistOt">O.T.</label>
                <input type="text" id="fHistOt" class="filter-input" placeholder="Ej. 6830">
            </div>

            <div class="filter-group">
                <label for="fHistAction">Tipo de Evento</label>
                <select id="fHistAction" class="filter-select">
                    <option value="all">Todos</option>
                    <option value="updated">Modificaciones</option>
                    <option value="deleted">Eliminaciones (Vacíos)</option>
                    <option value="backdated_created">Extemporáneos</option>
                </select>
            </div>

            <div class="filter-group">
                <label for="fHistCategory">Motivo</label>
                <select id="fHistCategory" class="filter-select">
                    <option value="all">Todas las categorías</option>
                    @foreach ($reasonCategories as $catKey => $catLabel)
                        <option value="{{ $catKey }}">{{ $catLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div class="filter-group oprep-fg-date">
                <label for="fHistStart">Desde</label>
                <input type="date" id="fHistStart" class="filter-input" max="{{ $serverToday }}">
            </div>

            <div class="filter-group oprep-fg-date">
                <label for="fHistEnd">Hasta</label>
                <input type="date" id="fHistEnd" class="filter-input" max="{{ $serverToday }}">
            </div>

            <button type="button" class="btns oprep-btn-compact" id="btnSearchHistory">Filtrar</button>
            <button type="button" class="btns blue oprep-btn-compact oprep-btn-clear" id="btnClearHistory">Limpiar</button>
        </div>

        <div class="glass-panel oprep-table-card">
            <div class="table-card-header">
                <h2>Bitácora de Auditoría de Reportes</h2>
                <div class="oprep-header-badges">
                    <span class="table-results-badge" id="historyResultsBadge">0 Eventos</span>
                </div>
            </div>
            <div class="oprep-history-body">
                <div class="oprep-history-list" id="historyListContainer">
                    <div class="oprep-empty-cell">Selecciona esta pestaña para consultar el historial.</div>
                </div>
                <div class="oprep-pagination" id="historyPagination"></div>
            </div>
        </div>
    </section>

    {{-- =====================================================================
         PESTAÑA 3: VENTANAS DE CONTINGENCIA
         ===================================================================== --}}
    <section class="oprep-tab-panel" id="tab-contingencies">
        <div class="glass-panel oprep-table-card">
            <div class="table-card-header">
                <h2>Ventanas de Contingencia (Activas e Histórico)</h2>
                <button type="button" class="btns oprep-btn-compact" id="btnOpenContingencyModal2" {{ ! $tablesReady ? 'disabled' : '' }}>
                    + Nueva Contingencia
                </button>
            </div>
            <div class="oprep-contingencies-body">
                <h3 class="oprep-subsec-title">Activas actualmente</h3>
                <div id="activeContingenciesGrid" class="oprep-contingency-cards"></div>

                <h3 class="oprep-subsec-title" style="margin-top: 1.35rem;">Historial reciente (Expiradas / Desactivadas)</h3>
                <div class="oprep-table-scroll">
                    <table class="gis-table">
                        <thead>
                            <tr>
                                <th class="oprep-text-center">#</th>
                                <th class="oprep-text-center">Estado</th>
                                <th>Autorizó</th>
                                <th>Alcance</th>
                                <th class="oprep-text-center">Fecha Mínima</th>
                                <th>Vigencia</th>
                                <th class="oprep-text-center">Reportes</th>
                                <th>Motivo</th>
                            </tr>
                        </thead>
                        <tbody id="contingenciesHistoryBody">
                            <tr><td colspan="8" class="oprep-empty-cell">Sin historial de contingencias previas.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
</div>

{{-- =====================================================================
     MODAL 1: EDITAR REPORTE (Diseño oficial Catálogo de Materiales)
     ===================================================================== --}}
<div class="modal-overlay oprep-modal-overlay" id="modalEditReport" hidden aria-hidden="true">
    <div class="oprep-modal-card oprep-modal-lg" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">
        <div class="oprep-modal-header">
            <div class="oprep-modal-title-wrap">
                <h2 id="editModalTitle">Editar Reporte</h2>
                <span id="editModalSubtitle" class="oprep-modal-subtitle"></span>
            </div>
            <button type="button" class="oprep-modal-close" data-close-modal="modalEditReport" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="formEditReport" class="oprep-modal-form" novalidate>
            @csrf
            <input type="hidden" id="editMetaId">

            <div class="oprep-modal-body">
                <div class="oprep-usage-warning" id="editIntegrityBanner"></div>

                <div class="oprep-form-row">
                    <div class="oprep-form-group">
                        <label for="editFecha">Fecha del Reporte <span class="oprep-required">*</span></label>
                        <input type="date" id="editFecha" max="{{ $serverToday }}" required>
                    </div>

                    <div class="oprep-form-group">
                        <label for="editMaquina">Máquina <span class="oprep-required">*</span></label>
                        <input type="text" id="editMaquina" list="machinesDatalist" placeholder="Ej. 1, 2 o 1_2" required>
                        <datalist id="machinesDatalist">
                            @foreach ($machines as $mach)
                                <option value="{{ $mach }}">{{ str_replace('_', ' y ', $mach) }}</option>
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <div class="oprep-form-group">
                    <label>Turnos Rápidos</label>
                    <div class="oprep-shift-presets">
                        <button type="button" class="oprep-preset-btn" data-start="06:00" data-end="14:00">Mañana (06:00 – 14:00)</button>
                        <button type="button" class="oprep-preset-btn" data-start="13:45" data-end="21:45">Mixto L-V (13:45 – 21:45)</button>
                        <button type="button" class="oprep-preset-btn" data-start="13:45" data-end="18:45">Mixto Sáb (13:45 – 18:45)</button>
                        <button type="button" class="oprep-preset-btn" data-start="22:00" data-end="06:00">Noche (22:00 – 06:00)</button>
                    </div>
                </div>

                <div class="oprep-form-row">
                    <div class="oprep-form-group">
                        <label for="editHoraInicio">Hora Inicio <span class="oprep-required">*</span></label>
                        <input type="time" id="editHoraInicio" required>
                    </div>

                    <div class="oprep-form-group">
                        <label for="editHoraTermino">Hora Término <span class="oprep-required">*</span></label>
                        <input type="time" id="editHoraTermino" required>
                    </div>
                </div>

                <div class="oprep-form-group">
                    <label for="editOperatorFilter">Reasignar Operador (Matrícula o Nombre) <span class="oprep-required">*</span></label>
                    <div class="oprep-operator-picker">
                        <input type="text" id="editOperatorFilter" placeholder="Filtrar operador...">
                        <select id="editOperador" required>
                            @foreach ($operators as $op)
                                <option value="{{ $op['matricula'] }}">{{ $op['matricula'] }} — {{ $op['nombre'] }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="oprep-form-group" id="editProcessFieldWrapper">
                    <label for="editProceso">Proceso <span id="editProcessLockHint" class="oprep-optional-tag"></span></label>
                    <select id="editProceso">
                        @foreach ($processes as $proc)
                            <option value="{{ $proc }}">{{ $proc }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="oprep-audit-box">
                    <div class="oprep-audit-box-title">Justificación Obligatoria (Auditoría)</div>
                    <div class="oprep-category-pills" id="editCategoryPills">
                        @foreach ($reasonCategories as $catKey => $catLabel)
                            <button type="button" class="oprep-cat-pill" data-category="{{ $catKey }}">{{ $catLabel }}</button>
                        @endforeach
                    </div>
                    <input type="hidden" id="editReasonCategory" required>
                    <div class="oprep-form-group" style="margin-top: 0.7rem;">
                        <label for="editReasonDetail">Descripción del motivo <span class="oprep-required">*</span> <span class="oprep-optional-tag">(mín. 10 caracteres)</span></label>
                        <textarea id="editReasonDetail" rows="3" minlength="10" maxlength="1000" placeholder="Ej. El operador seleccionó fecha equivocada o capturó en sesión de otro compañero..." required></textarea>
                    </div>
                </div>
            </div>

            <div class="oprep-modal-footer">
                <button type="button" class="btns blue oprep-btn-compact" data-close-modal="modalEditReport">Cancelar</button>
                <button type="submit" class="btns oprep-btn-compact" id="btnSubmitEditReport">Guardar Modificación</button>
            </div>
        </form>
    </div>
</div>

{{-- =====================================================================
     MODAL 2: ELIMINAR REPORTE VACÍO (0 PIEZAS)
     ===================================================================== --}}
<div class="modal-overlay oprep-modal-overlay" id="modalDeleteReport" hidden aria-hidden="true">
    <div class="oprep-modal-card oprep-modal-sm" role="dialog" aria-modal="true" aria-labelledby="deleteModalTitle">
        <div class="oprep-modal-header">
            <div class="oprep-modal-title-wrap">
                <h2 id="deleteModalTitle">Eliminar Reporte Vacío</h2>
                <span id="deleteModalSubtitle" class="oprep-modal-subtitle"></span>
            </div>
            <button type="button" class="oprep-modal-close" data-close-modal="modalDeleteReport" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="formDeleteReport" class="oprep-modal-form" novalidate>
            @csrf
            <input type="hidden" id="deleteMetaId">

            <div class="oprep-modal-body">
                <div class="oprep-delete-warning" id="deleteSummaryBox"></div>

                <div class="oprep-form-group">
                    <label for="deleteReasonCategory">Categoría de Motivo <span class="oprep-required">*</span></label>
                    <select id="deleteReasonCategory" required>
                        <option value="reporte_duplicado">Reporte vacío o duplicado</option>
                        <option value="error_ot_proceso">Error de O.T., clase o proceso</option>
                        <option value="error_fecha">Error de fecha</option>
                        <option value="sesion_equivocada">Sesión de operador equivocada</option>
                        <option value="otro">Otro motivo</option>
                    </select>
                </div>

                <div class="oprep-form-group">
                    <label for="deleteReasonDetail">Descripción obligatoria <span class="oprep-required">*</span> <span class="oprep-optional-tag">(mín. 10 caracteres)</span></label>
                    <textarea id="deleteReasonDetail" rows="3" minlength="10" maxlength="1000" placeholder="Ej. El operador abrió el reporte en la OT equivocada antes de capturar piezas..." required></textarea>
                </div>
            </div>

            <div class="oprep-modal-footer">
                <button type="button" class="btns blue oprep-btn-compact" data-close-modal="modalDeleteReport">Cancelar</button>
                <button type="submit" class="btns danger oprep-btn-compact" id="btnSubmitDeleteReport">Eliminar Reporte</button>
            </div>
        </form>
    </div>
</div>

{{-- =====================================================================
     MODAL 3: HISTORIAL INDIVIDUAL DE UN REPORTE
     ===================================================================== --}}
<div class="modal-overlay oprep-modal-overlay" id="modalReportHistory" hidden aria-hidden="true">
    <div class="oprep-modal-card oprep-modal-lg" role="dialog" aria-modal="true" aria-labelledby="historyModalTitle">
        <div class="oprep-modal-header">
            <div class="oprep-modal-title-wrap">
                <h2 id="historyModalTitle">Historial del Reporte</h2>
                <span id="historyModalSubtitle" class="oprep-modal-subtitle"></span>
            </div>
            <button type="button" class="oprep-modal-close" data-close-modal="modalReportHistory" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <div class="oprep-modal-body">
            <div id="reportHistoryContent" class="oprep-history-list"></div>
        </div>

        <div class="oprep-modal-footer">
            <button type="button" class="btns blue oprep-btn-compact" data-close-modal="modalReportHistory">Entendido</button>
        </div>
    </div>
</div>

{{-- =====================================================================
     MODAL 4: HABILITAR CONTINGENCIA DE FECHAS ANTERIORES
     ===================================================================== --}}
<div class="modal-overlay oprep-modal-overlay" id="modalContingency" hidden aria-hidden="true">
    <div class="oprep-modal-card oprep-modal-lg" role="dialog" aria-modal="true" aria-labelledby="contingencyModalTitle">
        <div class="oprep-modal-header">
            <div class="oprep-modal-title-wrap">
                <h2 id="contingencyModalTitle">Habilitar Fechas Anteriores (Contingencia)</h2>
                <span class="oprep-modal-subtitle">La ventana expira automáticamente al concluir el tiempo seleccionado y queda auditada.</span>
            </div>
            <button type="button" class="oprep-modal-close" data-close-modal="modalContingency" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="formContingency" class="oprep-modal-form" novalidate>
            @csrf
            <div class="oprep-modal-body">
                <div class="oprep-form-group">
                    <label>Duración Automática <span class="oprep-required">*</span></label>
                    <div class="oprep-duration-pills" id="contingencyDurationPills">
                        <button type="button" class="oprep-preset-btn" data-minutes="30">30 minutos</button>
                        <button type="button" class="oprep-preset-btn is-selected" data-minutes="60">1 hora</button>
                        <button type="button" class="oprep-preset-btn" data-minutes="120">2 horas</button>
                        <button type="button" class="oprep-preset-btn" data-minutes="240">4 horas</button>
                        <button type="button" class="oprep-preset-btn" data-minutes="480">8 horas (Turno)</button>
                    </div>
                    <input type="hidden" id="contDurationMinutes" value="60">
                </div>

                <div class="oprep-form-row">
                    <div class="oprep-form-group">
                        <label for="contMinDate">Fecha Mínima Permitida <span class="oprep-required">*</span></label>
                        <input type="date" id="contMinDate" max="{{ $serverToday }}" required>
                        <div class="oprep-quick-dates">
                            <button type="button" class="oprep-mini-btn" data-days-back="1">Ayer</button>
                            <button type="button" class="oprep-mini-btn" data-days-back="3">Hace 3 días</button>
                            <button type="button" class="oprep-mini-btn" data-days-back="7">Hace 7 días</button>
                        </div>
                    </div>

                    <div class="oprep-form-group">
                        <label for="contScope">Alcance <span class="oprep-required">*</span></label>
                        <select id="contScope" required>
                            <option value="global">Toda la planta (Todos los operadores)</option>
                            <option value="operators">Solo operadores específicos (matrícula)</option>
                        </select>
                    </div>
                </div>

                <div class="oprep-form-group" id="contOperatorsWrapper" style="display: none;">
                    <label for="contOpSearch">Operadores Autorizados</label>
                    <input type="text" id="contOpSearch" placeholder="Filtrar operador por matrícula o nombre...">
                    <div class="oprep-op-checklist" id="contOpChecklist">
                        @foreach ($operators as $op)
                            <label class="oprep-op-check-item" data-search="{{ strtolower($op['matricula'] . ' ' . $op['nombre']) }}">
                                <input type="checkbox" value="{{ $op['matricula'] }}">
                                <span><strong>{{ $op['matricula'] }}</strong> — {{ $op['nombre'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="oprep-form-group">
                    <label for="contReason">Motivo de la Contingencia <span class="oprep-required">*</span> <span class="oprep-optional-tag">(mín. 10 caracteres)</span></label>
                    <textarea id="contReason" rows="3" minlength="10" maxlength="500" placeholder="Ej. Falla de internet o energía en planta, se requiere capturar reportes rezagados." required></textarea>
                </div>
            </div>

            <div class="oprep-modal-footer">
                <button type="button" class="btns blue oprep-btn-compact" data-close-modal="modalContingency">Cancelar</button>
                <button type="submit" class="btns oprep-btn-compact" id="btnSubmitContingency">Activar Contingencia</button>
            </div>
        </form>
    </div>
</div>

{{-- Overlay de carga (Igual que Catálogo de Materiales) --}}
<div class="oprep-loading-overlay" id="oprep-loading-overlay" hidden>
    <div class="oprep-loading-box">
        <img src="{{ icon('loading') }}" alt="Procesando...">
        <span>Procesando solicitud...</span>
    </div>
</div>

<script>
    window.operatorReportsConfig = {
        serverToday: @json($serverToday),
        operators: @json($operators),
        icons: {
            edit: @json(icon('editar_user')),
            delete: @json(icon('eliminar')),
            deleteDisabled: @json(icon('eliminar_shadow')),
            history: @json(icon('ojito')),
            tabReports: @json(icon('vista_reporte_piezas')),
            tabHistory: @json(icon('vista_logs')),
            tabContingencies: @json(icon('calendario')),
        },
        routes: {
            list: @json(route('operatorReports.list')),
            detailBase: @json(url('/operator-reports')),
            history: @json(route('operatorReports.history')),
            contingenciesList: @json(route('operatorReports.contingencies.list')),
            contingenciesStore: @json(route('operatorReports.contingencies.store')),
            contingenciesBase: @json(url('/operator-reports/contingencies')),
        }
    };
</script>
@endsection
