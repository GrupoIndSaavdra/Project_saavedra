@extends('layouts.appMenu')

@section('head')
    <title>Progreso de OT — Propuesta Beta</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    <script>
        window.routes = window.routes || {};
        window.routes.betaPiecesList = @json(route('piecesInProgress.beta.list'));
        window.routes.betaPiecesShow = @json(route('piecesInProgress.beta.show', ['otId' => '__OT_ID__']));
        window.routes.betaPiecesDetail = @json(route('piecesInProgress.beta.detail', ['otId' => '__OT_ID__']));
        window.routes.classicPiecesInProgress = @json(route('showPiecesInProgress'));
        window.betaConfig = {
            userProfile: @json($userProfile ?? ''),
            initialCounts: {
                in_progress: {{ (int) ($inProgressCount ?? 0) }},
                completed: {{ (int) ($completedCount ?? 0) }}
            },
            icons: {
                aprobado: @json(asset('images/Color_Icons/Generales/Aprobado.png')),
                conCotas: @json(asset('images/Color_Icons/Generales/icono_cotas.png')),
                sinCotas: @json(asset('images/Color_Icons/Generales/icono_sin_cotas.png')),
                cerrar: @json(asset('images/Color_Icons/Generales/cerrar.png')),
                prioridad: {
                    1: @json(asset('images/Color_Icons/Generales/uno.png')),
                    2: @json(asset('images/Color_Icons/Generales/dos.png')),
                    3: @json(asset('images/Color_Icons/Generales/tres.png')),
                    4: @json(asset('images/Color_Icons/Generales/cuatro.png')),
                    5: @json(asset('images/Color_Icons/Generales/cinco.png')),
                    plata: @json(asset('images/Color_Icons/Generales/plata.png'))
                }
            }
        };
    </script>
    @vite(['resources/css/pieces_views/piecesInProgress_beta.css', 'resources/js/pieces_views/piecesInProgress_beta.js'])
@endsection

@section('background-body', 'background-image:url("' . asset('images/fondos/fondoLogin.jpg') . '")')

@section('content')
    <main class="beta-ot-shell" id="betaOtShell">
        {{-- Fila Superior: Cabecera Ejecutiva + Tarjeta Independiente de Avance Promedio Global --}}
        <div class="beta-top-row">
            <section class="beta-hero glass-panel-blue">
                <div class="beta-hero-left">
                    <div class="beta-badge-row">
                        <span class="beta-pill-status">
                            <span class="beta-pill-dot"></span>
                            PROPUESTA BETA · SOLO LECTURA
                        </span>
                        <span class="beta-pill-info" id="betaSyncTimestamp"><span class="sk-inline sk-inline--sync"></span></span>
                    </div>
                    <h1 class="beta-hero-title">Órdenes de Trabajo en Progreso</h1>
                    <p class="beta-hero-subtitle">
                        Vista panorámica de todas las órdenes activas con avance general por colores y expediente detallado bajo demanda.
                    </p>
                </div>
                <div class="beta-hero-actions">
                    <button type="button" id="btnBetaRefresh" class="btns beta-hero-btn" title="Actualizar datos desde la base de datos">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span>Actualizar</span>
                    </button>
                </div>
            </section>

            {{-- Tarjeta Informativa Separada: Avance Promedio Global (mismo estilo azul) --}}
            <aside class="beta-hero-avg-card glass-panel-blue" id="kpiCardAvg" aria-label="Avance promedio global">
                <div class="beta-hero-avg-top">
                    <span class="beta-hero-avg-label">Avance Promedio Global</span>
                    <span class="beta-hero-avg-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>
                    </span>
                </div>
                <div class="beta-hero-avg-value-row">
                    <span class="beta-hero-avg-value" id="kpiAvgValue"><span class="sk-inline sk-inline--avg"></span></span>
                    <span class="beta-hero-avg-tag">Indicador global</span>
                </div>
                <div class="beta-hero-avg-bar">
                    <div class="beta-hero-avg-fill" id="kpiAvgBar" style="width: 0%;"></div>
                </div>
                <div class="beta-hero-avg-foot" id="kpiAvgFoot">Promedio ponderado por clases</div>
            </aside>
        </div>

        {{-- Strip de 3 Tarjetas de Filtro Rápido (100% interactivas) --}}
        <section class="beta-kpi-grid" aria-label="Filtros rápidos de órdenes de trabajo">
            <button type="button" class="beta-kpi-card is-active" data-kpi-filter="all" id="kpiCardAll">
                <div class="beta-kpi-top">
                    <div class="beta-kpi-title-wrap">
                        <span class="beta-kpi-label" id="kpiTotalLabel">OTs en Progreso</span>
                        <span class="beta-kpi-active-pill">✓ Filtro activo</span>
                    </div>
                    <span class="beta-kpi-icon beta-kpi-icon--blue">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>
                    </span>
                </div>
                <div class="beta-kpi-value" id="kpiTotalValue">{{ (int) ($inProgressCount ?? 0) }}</div>
                <div class="beta-kpi-foot" id="kpiTotalFoot">Todas cargadas sin paginación</div>
            </button>

            <button type="button" class="beta-kpi-card" data-kpi-filter="almost_done" id="kpiCardAlmost">
                <div class="beta-kpi-top">
                    <div class="beta-kpi-title-wrap">
                        <span class="beta-kpi-label">Por Concluir (≥ 80%)</span>
                        <span class="beta-kpi-active-pill">✓ Filtro activo</span>
                    </div>
                    <span class="beta-kpi-icon beta-kpi-icon--green">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                    </span>
                </div>
                <div class="beta-kpi-value" id="kpiAlmostValue"><span class="sk-inline sk-inline--kpi"></span></div>
                <div class="beta-kpi-foot">Clic para filtrar próximas a cierre</div>
            </button>

            <button type="button" class="beta-kpi-card" data-kpi-filter="attention" id="kpiCardAttention">
                <div class="beta-kpi-top">
                    <div class="beta-kpi-title-wrap">
                        <span class="beta-kpi-label">Atención (&lt; 40% / Bajas)</span>
                        <span class="beta-kpi-active-pill">✓ Filtro activo</span>
                    </div>
                    <span class="beta-kpi-icon beta-kpi-icon--red">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                    </span>
                </div>
                <div class="beta-kpi-value" id="kpiAttentionValue"><span class="sk-inline sk-inline--kpi"></span></div>
                <div class="beta-kpi-foot">Sin iniciar, avance bajo o con bajas</div>
            </button>
        </section>

        {{-- Barra de Control y Filtros GIS --}}
        <section class="beta-controls-bar glass-panel" aria-label="Filtros y búsqueda de órdenes de trabajo">
            <div class="beta-controls-row-top">
                {{-- Switch Segmentado: En Progreso vs Completadas --}}
                <div class="beta-status-switch" role="tablist" aria-label="Estado de Órdenes de Trabajo">
                    <button type="button" class="beta-switch-btn is-active" data-status="in_progress" role="tab" aria-selected="true" id="tabInProgress">
                        <span>En Progreso</span>
                        <span class="beta-switch-count" id="badgeCountInProgress">{{ (int) ($inProgressCount ?? 0) }}</span>
                    </button>
                    <button type="button" class="beta-switch-btn" data-status="completed" role="tab" aria-selected="false" id="tabCompleted">
                        <span>Completadas</span>
                        <span class="beta-switch-count" id="badgeCountCompleted">{{ (int) ($completedCount ?? 0) }}</span>
                    </button>
                </div>

                {{-- Buscador instantáneo --}}
                <div class="beta-search-wrap">
                    <svg class="beta-search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="11" cy="11" r="8"></circle>
                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                    </svg>
                    <input type="text" id="betaSearchInput" class="beta-search-input"
                        placeholder="Buscar por N° OT, moldura, cliente o clase..." autocomplete="off" spellcheck="false">
                    <button type="button" id="betaSearchClear" class="beta-search-clear" title="Limpiar búsqueda" hidden>✕</button>
                </div>

                {{-- Toggle de Densidad (Tarjetas vs Lista) --}}
                <div class="beta-view-toggle" role="group" aria-label="Modo de visualización">
                    <button type="button" class="beta-view-btn is-active" data-view="grid" title="Vista Tarjetas (Grid)">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>
                        <span>Tarjetas</span>
                    </button>
                    <button type="button" class="beta-view-btn" data-view="list" title="Vista Lista Compacta">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                        <span>Lista</span>
                    </button>
                </div>
            </div>

            <div class="beta-controls-row-bottom">
                <div class="beta-filter-pills">
                    <div class="beta-select-group">
                        <label for="betaFilterClass">Clase</label>
                        <select id="betaFilterClass" class="beta-select">
                            <option value="">Todas las clases</option>
                        </select>
                    </div>

                    <div class="beta-select-group" id="betaFilterTierGroup">
                        <label for="betaFilterTier">Nivel de avance</label>
                        <select id="betaFilterTier" class="beta-select">
                            <option value="">Todos los niveles</option>
                            <option value="none">Sin iniciar (0%)</option>
                            <option value="low">Inicio / Atención (1% – 39%)</option>
                            <option value="mid">En proceso (40% – 79%)</option>
                            <option value="high">Por concluir (80% – 99%)</option>
                            <option value="complete">Al 100% / Completadas</option>
                        </select>
                    </div>

                    <div class="beta-select-group">
                        <label for="betaSortBy">Ordenar por</label>
                        <select id="betaSortBy" class="beta-select">
                            <option value="priority">Prioridad oficial</option>
                            <option value="progress_desc">Mayor avance (%)</option>
                            <option value="progress_asc">Menor avance (%)</option>
                            <option value="end_date">Fecha de término más próxima</option>
                            <option value="ot_desc">N° de OT (reciente primero)</option>
                            <option value="ot_asc">N° de OT (ascendente)</option>
                        </select>
                    </div>
                </div>

                <div class="beta-results-meta">
                    <span class="table-results-badge" id="betaResultsCounter"><span class="sk-inline sk-inline--badge"></span></span>
                    <button type="button" id="btnResetFilters" class="beta-reset-link" hidden>Limpiar filtros</button>
                </div>
            </div>

            {{-- Leyenda Semántica de Colores --}}
            <div class="beta-legend-strip">
                <span class="beta-legend-title">Escala de avance:</span>
                <span class="beta-legend-item"><i class="dot tier-none"></i> 0% Sin iniciar</span>
                <span class="beta-legend-item"><i class="dot tier-low"></i> 1–39% Inicio</span>
                <span class="beta-legend-item"><i class="dot tier-mid"></i> 40–79% En proceso</span>
                <span class="beta-legend-item"><i class="dot tier-high"></i> 80–99% Por concluir</span>
                <span class="beta-legend-item"><i class="dot tier-complete"></i> 100% Lista</span>
            </div>
        </section>

        {{-- Aviso opcional cuando en "Completadas" hay más historial disponible --}}
        <div id="betaCompletedHistoryNote" class="beta-history-banner glass-panel" hidden>
            <span id="betaCompletedHistoryText"></span>
            <button type="button" id="btnLoadAllCompleted" class="btns blue beta-btn-sm">Mostrar más historial</button>
        </div>

        {{-- Contenedor Dinámico de Tarjetas / Lista de OTs --}}
        <section id="betaCardsContainer" class="beta-cards-grid" aria-live="polite">
            {{-- Skeleton inicial mientras llega el JSON --}}
            @for ($i = 0; $i < 8; $i++)
                <div class="beta-ot-card beta-skeleton-card">
                    <div class="sk-line sk-w-40"></div>
                    <div class="sk-line sk-w-75 sk-h-lg"></div>
                    <div class="sk-bar"></div>
                    <div class="sk-pills">
                        <span class="sk-pill"></span>
                        <span class="sk-pill"></span>
                    </div>
                    <div class="sk-line sk-w-60"></div>
                </div>
            @endfor
        </section>

        {{-- Estado Vacío --}}
        <section id="betaEmptyState" class="beta-empty-state glass-panel" hidden>
            <div class="beta-empty-icon">
                <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
            </div>
            <h2 id="betaEmptyTitle">No se encontraron Órdenes de Trabajo</h2>
            <p id="betaEmptyDesc">Prueba ajustando los filtros activos o limpiando el término de búsqueda.</p>
            <button type="button" id="btnEmptyReset" class="btns blue">Restablecer filtros</button>
        </section>
    </main>

    {{-- Expediente Detallado de OT (Modal-Drawer Amplio bajo demanda) --}}
    <div id="betaDetailOverlay" class="beta-detail-overlay" role="dialog" aria-modal="true" aria-labelledby="detailOtTitle" hidden>
        <div class="beta-detail-drawer" id="betaDetailDrawer">
            {{-- Header fijo del Expediente --}}
            <header class="beta-detail-header">
                <div class="beta-detail-header-left">
                    <div class="beta-detail-priority" id="detailPriorityBadge"></div>
                    <div class="beta-detail-titles">
                        <div class="beta-detail-eyebrow">
                            <span class="beta-detail-readonly-tag">SOLO LECTURA · BETA</span>
                            <span id="detailClientChip" class="beta-detail-client-chip" hidden></span>
                            <span id="detailPositionChip" class="beta-detail-pos-chip"></span>
                        </div>
                        <h2 id="detailOtTitle" class="beta-detail-ot-title">Orden de Trabajo</h2>
                    </div>
                </div>

                <div class="beta-detail-header-right">
                    <div class="beta-detail-overall-pill" id="detailOverallPill">
                        <span class="overall-label">Avance OT</span>
                        <strong id="detailOverallValue">0%</strong>
                    </div>
                    <div class="beta-detail-nav-arrows">
                        <button type="button" id="btnDetailPrev" class="beta-icon-btn" title="OT Anterior (Flecha Izquierda)">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </button>
                        <button type="button" id="btnDetailNext" class="beta-icon-btn" title="OT Siguiente (Flecha Derecha)">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                    <button type="button" id="btnDetailClose" class="beta-icon-btn beta-icon-btn--close" title="Cerrar expediente (Esc)">✕</button>
                </div>
            </header>

            {{-- Pestañas de Clases --}}
            <nav class="beta-detail-tabs" id="detailClassTabs" role="tablist" aria-label="Clases de la Orden de Trabajo"></nav>

            {{-- Cuerpo scrollable del Expediente --}}
            <div class="beta-detail-body" id="detailBodyContent">
                {{-- Poblado dinámicamente vía JS --}}
            </div>
        </div>
    </div>

    {{-- Sub-modal de Piezas Malas / Bajas por Proceso --}}
    <div id="betaBadPiecesOverlay" class="beta-submodal-overlay" role="dialog" aria-modal="true" aria-labelledby="badPiecesModalTitle" hidden>
        <div class="beta-submodal-card glass-panel">
            <div class="beta-submodal-header">
                <div>
                    <span class="beta-submodal-eyebrow">Detalle de Bajas / Rechazos</span>
                    <h3 id="badPiecesModalTitle" class="beta-submodal-title">Proceso</h3>
                </div>
                <button type="button" id="btnBadPiecesClose" class="beta-icon-btn beta-icon-btn--close" title="Cerrar">✕</button>
            </div>
            <div class="beta-submodal-body" id="badPiecesTableContainer"></div>
        </div>
    </div>
@endsection
