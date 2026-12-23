@extends('layouts.appMenu')

@section('head')
    <title>Inicio — Sistemas</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    @vite(['resources/css/sistemas/dashboard.css', 'resources/js/sistemas/dashboard.js'])
@endsection

@section('background-body', 'background-image:url("' . asset($backgroundImage) . '")')

@section('content')
    <main class="sis-shell is-skeleton-loading" id="sistemasDashboard">

        {{-- ═══ FILA 1: Hero de Bienvenida + Tarjeta Independiente de Estado Global ═══ --}}
        <div class="sis-top-row">
            <section class="sis-hero glass-panel-blue">
                <div class="sis-hero-left">
                    <div class="sis-badge-row">
                        <span class="sis-pill-status" id="sisCurrentNodePill">
                            <span class="sis-pill-dot" id="sisLiveDot"></span>
                            <span id="sisCurrentNodeText">{{ strtoupper($sistemasMeta['node_label']) }} · {{ $sistemasMeta['host'] }}</span>
                        </span>
                        <span class="sis-pill-info" id="sisLastUpdated">
                            <span class="sk-inline sk-w-140"></span>
                        </span>
                    </div>
                    <h1 class="sis-hero-title">
                        <span id="sisGreeting">Bienvenido</span>, {{ $sistemasMeta['user_name'] ?: 'Sistemas' }}
                    </h1>
                    <p class="sis-hero-subtitle">
                        Panel de inicio de Sistemas — Monitoreo en vivo de almacenamiento local, cPanel y tiempos de respuesta del portal.
                    </p>
                </div>

                <div class="sis-hero-actions">
                    <div class="sis-range-switch" role="group" aria-label="Ventana de tiempo de métricas">
                        <button type="button" class="sis-range-btn" data-range="1h" title="Mostrar peticiones de la última hora">1h</button>
                        <button type="button" class="sis-range-btn is-active" data-range="24h" title="Mostrar peticiones de las últimas 24 horas">24h</button>
                        <button type="button" class="sis-range-btn" data-range="72h" title="Mostrar peticiones de los últimos 3 días">72h</button>
                    </div>

                    <label class="sis-auto-chip" title="Actualizar automáticamente cada 60 segundos">
                        <input type="checkbox" id="sisAutoRefresh" checked>
                        <span>Auto 60s</span>
                    </label>

                    <button type="button" id="sisBtnRefresh" class="btns sis-hero-btn" title="Actualizar métricas ahora">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="23 4 23 10 17 10"></polyline>
                            <polyline points="1 20 1 14 7 14"></polyline>
                            <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                        </svg>
                        <span id="sisBtnRefreshLabel">Actualizar</span>
                    </button>
                </div>
            </section>

            {{-- Tarjeta Independiente Derecha: Salud del Sistema + Reloj --}}
            <aside class="sis-overall-card glass-panel-blue" id="sisOverallStatus" data-tier="none" aria-label="Estado general del sistema">
                <div class="sis-overall-top">
                    <span class="sis-overall-label">Estado del Sistema</span>
                    <span class="sis-overall-clock" id="sisClock">--:--</span>
                </div>
                <div class="sis-overall-value-row">
                    <strong class="sis-overall-value" id="sisOverallText">
                        <span class="sk-line sk-h-lg sk-w-120"></span>
                    </strong>
                    <span class="sis-overall-tag" id="sisOverallTag">
                        <span class="sk-inline sk-w-54"></span>
                    </span>
                </div>
                <div class="sis-overall-bar">
                    <div class="sis-overall-fill" id="sisOverallBar" style="width: 0%;"></div>
                </div>
                <div class="sis-overall-foot">
                    <span id="sisDate">—</span>
                    <span id="sisOverallFoot"><span class="sk-inline sk-w-100"></span></span>
                </div>
            </aside>
        </div>

        {{-- ═══ FILA 2: Tarjetas de Servidores Seleccionables (Cristal Azul Oscuro + Borde Neón) ═══ --}}
        <section class="sis-servers-grid" aria-label="Espacio en disco de servidores (clic para ver sus tiempos de respuesta)">
            <article class="sis-node-card is-selectable" id="cardLocalServer" data-tier="none" data-source="local" role="button" tabindex="0" aria-pressed="false">
                <header class="sis-node-header">
                    <div class="sis-node-id">
                        <span class="sis-node-icon sis-node-icon--blue" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="2" y="2" width="20" height="8" rx="2"></rect>
                                <rect x="2" y="14" width="20" height="8" rx="2"></rect>
                                <line x1="6" y1="6" x2="6.01" y2="6"></line>
                                <line x1="6" y1="18" x2="6.01" y2="18"></line>
                            </svg>
                        </span>
                        <div class="sis-node-titles">
                            <h2 class="sis-node-title">Servidor Local · Planta Tecámac</h2>
                            <span class="sis-node-sub" id="localSubtitle"><span class="sk-inline sk-w-160"></span></span>
                        </div>
                    </div>
                    <div class="sis-node-badges">
                        <span class="sis-select-pill" id="localSelectPill">Clic para ver métricas</span>
                        <span class="sis-mini-badge sis-mini-badge--cyan" id="localPingBadge" hidden></span>
                        <span class="sis-mini-badge" id="localSourceBadge"><span class="sk-inline sk-w-70"></span></span>
                    </div>
                </header>

                <div class="sis-node-body" id="localStorageBody">
                    <div class="sis-sk-node">
                        <div class="sk-box sk-h-56"></div>
                        <div class="sis-sk-metrics">
                            <div class="sk-box sk-h-42"></div>
                            <div class="sk-box sk-h-42"></div>
                            <div class="sk-box sk-h-42"></div>
                        </div>
                        <div class="sis-sk-pills">
                            <span class="sk-pill"></span>
                            <span class="sk-pill"></span>
                            <span class="sk-pill"></span>
                        </div>
                    </div>
                </div>
            </article>

            <article class="sis-node-card is-selectable" id="cardCpanelServer" data-tier="none" data-source="cpanel" role="button" tabindex="0" aria-pressed="false">
                <header class="sis-node-header">
                    <div class="sis-node-id">
                        <span class="sis-node-icon sis-node-icon--green" aria-hidden="true">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"></path>
                            </svg>
                        </span>
                        <div class="sis-node-titles">
                            <h2 class="sis-node-title">Servidor cPanel · Neubox</h2>
                            <span class="sis-node-sub" id="cpanelSubtitle"><span class="sk-inline sk-w-160"></span></span>
                        </div>
                    </div>
                    <div class="sis-node-badges">
                        <span class="sis-select-pill" id="cpanelSelectPill">Clic para ver métricas</span>
                        <span class="sis-mini-badge sis-mini-badge--cyan" id="cpanelPingBadge" hidden></span>
                        <span class="sis-mini-badge" id="cpanelSourceBadge"><span class="sk-inline sk-w-70"></span></span>
                    </div>
                </header>

                <div class="sis-node-body" id="cpanelStorageBody">
                    <div class="sis-sk-node">
                        <div class="sk-box sk-h-56"></div>
                        <div class="sis-sk-metrics">
                            <div class="sk-box sk-h-42"></div>
                            <div class="sk-box sk-h-42"></div>
                            <div class="sk-box sk-h-42"></div>
                        </div>
                        <div class="sis-sk-pills">
                            <span class="sk-pill"></span>
                            <span class="sk-pill"></span>
                            <span class="sk-pill"></span>
                        </div>
                    </div>
                </div>
            </article>
        </section>

        {{-- ═══ BARRA DE ORIGEN ACTIVO (Deja 100% claro de qué servidor son las métricas de abajo) ═══ --}}
        <section class="sis-source-bar glass-panel-blue" aria-label="Origen de métricas de rendimiento">
            <div class="sis-source-info">
                <span class="sis-source-kicker">TIEMPOS DE RESPUESTA DE:</span>
                <strong class="sis-source-active-name" id="perfSourceLabel">
                    <span class="sk-inline sk-w-160"></span>
                </strong>
                <span class="sis-mini-badge sis-mini-badge--cyan" id="perfSourceMeta">
                    <span class="sk-inline sk-w-70"></span>
                </span>
            </div>

            <div class="sis-source-switch" role="group" aria-label="Cambiar servidor de métricas">
                <button type="button" class="sis-source-btn" data-source-btn="local">Servidor Local</button>
                <button type="button" class="sis-source-btn" data-source-btn="cpanel">Servidor cPanel</button>
            </div>
        </section>

        {{-- ═══ FILA 3: Strip de 3 KPIs de Rendimiento repartidos en todo el ancho ═══ --}}
        <section class="sis-kpi-grid" aria-label="Indicadores de tiempos de respuesta">
            <div class="sis-kpi-card">
                <div class="sis-kpi-top">
                    <span class="sis-kpi-label">Respuesta Promedio</span>
                    <span class="sis-kpi-icon sis-kpi-icon--blue" aria-hidden="true">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"></circle>
                            <polyline points="12 6 12 12 16 14"></polyline>
                        </svg>
                    </span>
                </div>
                <strong class="sis-kpi-value" id="kpiAvgMs"><span class="sk-light sk-h-28 sk-w-110"></span></strong>
                <span class="sis-kpi-foot" id="kpiAvgStatus"><span class="sk-light sk-h-13 sk-w-180"></span></span>
            </div>

            <div class="sis-kpi-card">
                <div class="sis-kpi-top">
                    <span class="sis-kpi-label">Percentil 95 / Pico</span>
                    <span class="sis-kpi-icon sis-kpi-icon--amber" aria-hidden="true">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
                        </svg>
                    </span>
                </div>
                <strong class="sis-kpi-value" id="kpiP95Ms"><span class="sk-light sk-h-28 sk-w-110"></span></strong>
                <span class="sis-kpi-foot" id="kpiMaxMinMs"><span class="sk-light sk-h-13 sk-w-160"></span></span>
            </div>

            <div class="sis-kpi-card">
                <div class="sis-kpi-top">
                    <span class="sis-kpi-label">Peticiones y Latencia</span>
                    <span class="sis-kpi-icon sis-kpi-icon--green" aria-hidden="true">
                        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                            <polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                    </span>
                </div>
                <strong class="sis-kpi-value" id="kpiTotalReq"><span class="sk-light sk-h-28 sk-w-90"></span></strong>
                <div class="sis-dist-pills" id="kpiDistPills">
                    <span class="sk-light sk-h-18 sk-w-70"></span>
                    <span class="sk-light sk-h-18 sk-w-80"></span>
                    <span class="sk-light sk-h-18 sk-w-70"></span>
                </div>
            </div>
        </section>

        {{-- ═══ FILA 4: Gráfica de Tendencia + Tablas de Diagnóstico (2 columnas fluidas) ═══ --}}
        <section class="sis-analytics-grid" aria-label="Análisis detallado de tiempos de respuesta">
            {{-- Columna Izquierda: Gráfica Temporal --}}
            <article class="sis-dark-panel sis-chart-panel">
                <header class="sis-panel-header">
                    <div>
                        <h2 class="sis-panel-title">Tendencia de Respuesta</h2>
                        <span class="sis-panel-sub">Fuente: <code>view_performance_logs</code> · Promedio (barras) y pico (punto)</span>
                    </div>
                    <div class="sis-chart-legend">
                        <span class="sis-legend-item"><i class="dot tier-complete"></i> &lt;300ms</span>
                        <span class="sis-legend-item"><i class="dot tier-mid"></i> 300–800ms</span>
                        <span class="sis-legend-item"><i class="dot tier-low"></i> &gt;800ms</span>
                    </div>
                </header>

                <div class="sis-chart-stage" id="perfChartStage">
                    <div class="sis-sk-chart" aria-hidden="true">
                        <span style="height: 45%"></span>
                        <span style="height: 70%"></span>
                        <span style="height: 55%"></span>
                        <span style="height: 88%"></span>
                        <span style="height: 62%"></span>
                        <span style="height: 78%"></span>
                        <span style="height: 40%"></span>
                        <span style="height: 66%"></span>
                        <span style="height: 52%"></span>
                    </div>
                </div>
                <div class="sis-chart-tooltip" id="perfChartTooltip" hidden></div>
            </article>

            {{-- Columna Derecha: Tablas (Top Rutas Lentas / Peticiones Recientes) --}}
            <article class="sis-dark-panel sis-table-panel">
                <header class="sis-panel-header sis-panel-header--wrap">
                    <div class="sis-tabs-switch" role="tablist">
                        <button type="button" class="sis-tab-btn is-active" role="tab" aria-selected="true" data-tab="slow">
                            Rutas más lentas
                        </button>
                        <button type="button" class="sis-tab-btn" role="tab" aria-selected="false" data-tab="recent">
                            Peticiones recientes
                        </button>
                    </div>

                    <div class="sis-panel-actions">
                        <span class="sis-count-pill" id="perfTotalBadge"><span class="sk-inline sk-w-70"></span></span>
                        <button type="button" class="btns danger sis-btn-sm" id="sisBtnPrune"
                            title="Eliminar registros con más de 3 días de antigüedad">
                            Depurar &gt;3d
                        </button>
                    </div>
                </header>

                <div class="sis-table-filters" id="recentFilters" hidden>
                    <input type="text" id="sisSearchInput" class="sis-search-input"
                        placeholder="Filtrar por ruta, URL o matrícula..." autocomplete="off">
                    <label class="sis-slow-toggle">
                        <input type="checkbox" id="sisOnlySlowCheck">
                        <span>Solo lentas (&gt;500 ms)</span>
                    </label>
                </div>

                <div class="sis-tab-panel" id="tabPanelSlow">
                    <div class="sis-table-scroll">
                        <table class="sis-dark-table">
                            <thead>
                                <tr>
                                    <th>Ruta / Endpoint</th>
                                    <th>Vista</th>
                                    <th>Hits</th>
                                    <th>Prom.</th>
                                    <th>Máx.</th>
                                    <th>Estado</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyTopSlow">
                                @for ($i = 0; $i < 6; $i++)
                                    <tr class="sis-sk-row">
                                        <td><span class="sk-line sk-w-140"></span></td>
                                        <td><span class="sk-line sk-w-100"></span></td>
                                        <td><span class="sk-line sk-w-40"></span></td>
                                        <td><span class="sk-line sk-w-54"></span></td>
                                        <td><span class="sk-line sk-w-54"></span></td>
                                        <td><span class="sk-line sk-w-60"></span></td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="sis-tab-panel" id="tabPanelRecent" hidden>
                    <div class="sis-table-scroll">
                        <table class="sis-dark-table">
                            <thead>
                                <tr>
                                    <th>Hora</th>
                                    <th>Mét.</th>
                                    <th>Ruta / URL</th>
                                    <th>Tiempo</th>
                                    <th>HTTP</th>
                                    <th>Usuario</th>
                                </tr>
                            </thead>
                            <tbody id="tbodyRecent">
                                @for ($i = 0; $i < 6; $i++)
                                    <tr class="sis-sk-row">
                                        <td><span class="sk-line sk-w-70"></span></td>
                                        <td><span class="sk-line sk-w-40"></span></td>
                                        <td><span class="sk-line sk-w-140"></span></td>
                                        <td><span class="sk-line sk-w-54"></span></td>
                                        <td><span class="sk-line sk-w-40"></span></td>
                                        <td><span class="sk-line sk-w-70"></span></td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                </div>
            </article>
        </section>

    </main>

    <script>
        window.routes = Object.assign(window.routes || {}, {
            sistemasMetrics: @json(route('sistemas.monitoring.metrics')),
            sistemasPrune: @json(route('sistemas.monitoring.prune')),
        });
    </script>
@endsection
