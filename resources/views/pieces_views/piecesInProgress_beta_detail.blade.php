@extends('layouts.appMenu')

@section('head')
    <title>OT {{ $otId }} — Progreso de OT</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    <script>
        window.routes = window.routes || {};
        window.routes.betaIndex = @json(route('showPiecesInProgress'));
        window.routes.betaDetailApi = @json(route('piecesInProgress.beta.detail', ['otId' => $otId]));
        window.routes.betaDocumentsApi = @json(route('master.priorities.documents', ['ot' => $otId]));
        window.routes.finishOrderBase = @json(url('/finishOrder'));
        window.routes.ptaResultsBase = @json(url('admin/pta/results'));
        window.betaDetailConfig = {
            otId: @json($otId),
            molding: @json($molding),
            cliente: @json($cliente),
            status: @json($status),
            initialClassIndex: {{ (int) $initialClassIndex }},
            priorityRank: @json($priorityRank),
            totalInQueue: {{ (int) $totalInQueue }},
            userProfile: @json($userProfile),
            icons: {
                aprobado: @json(asset('images/Color_Icons/Generales/Aprobado.png')),
                conCotas: @json(asset('images/Color_Icons/Generales/icono_cotas.png')),
                sinCotas: @json(asset('images/Color_Icons/Generales/icono_sin_cotas.png')),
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
    @vite(['resources/css/pieces_views/piecesInProgress_beta_detail.css', 'resources/js/pieces_views/piecesInProgress_beta_detail.js'])
@endsection

@section('background-body', 'background-image:url("' . asset('images/fondos/fondoLogin.jpg') . '")')

@section('content')
    <main class="bdet-shell" id="bdetShell">
        {{-- Fila Superior: Cabecera de la OT + Tarjeta Separada de Avance General --}}
        <div class="bdet-top-row">
            <section class="bdet-hero glass-panel-blue" id="bdetHeroCard" data-tier="none">
                <div class="bdet-hero-top-actions">
                    <a href="{{ route('showPiecesInProgress') }}?status={{ $status }}" class="bdet-back-btn">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        <span>Volver a Órdenes de Trabajo</span>
                    </a>

                    <div class="bdet-top-right-controls">
                        <div class="bdet-queue-nav">
                            @if ($prevOtId)
                                <a href="{{ route('piecesInProgress.beta.show', ['otId' => $prevOtId]) }}?status={{ $status }}" class="bdet-nav-link" title="Ir a OT anterior ({{ $prevOtId }})">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="15 18 9 12 15 6"></polyline></svg>
                                    <span>OT {{ $prevOtId }}</span>
                                </a>
                            @else
                                <span class="bdet-nav-link is-disabled">← Inicio</span>
                            @endif

                            @if ($priorityRank && $totalInQueue > 0)
                                <span class="bdet-queue-pos">{{ $priorityRank }} / {{ $totalInQueue }}</span>
                            @endif

                            @if ($nextOtId)
                                <a href="{{ route('piecesInProgress.beta.show', ['otId' => $nextOtId]) }}?status={{ $status }}" class="bdet-nav-link" title="Ir a OT siguiente ({{ $nextOtId }})">
                                    <span>OT {{ $nextOtId }}</span>
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </a>
                            @else
                                <span class="bdet-nav-link is-disabled">Final →</span>
                            @endif
                        </div>

                        <button type="button" id="btnBdetJumpDocs" class="btns blue bdet-sm-btn" title="Ir a la sección de archivos y planos">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                            <span id="btnBdetDocsLabel">Archivos</span>
                        </button>

                        <button type="button" id="btnBdetRefresh" class="btns bdet-sm-btn" title="Recargar datos y documentos">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
                            <span>Actualizar</span>
                        </button>
                    </div>
                </div>

                <div class="bdet-hero-main">
                    <div class="bdet-priority-box" id="bdetPriorityBadge">
                        @if ($status === 'in_progress' && $priorityRank)
                            @php
                                $pIconFile = match ((int) $priorityRank) {
                                    1 => 'uno.png',
                                    2 => 'dos.png',
                                    3 => 'tres.png',
                                    4 => 'cuatro.png',
                                    5 => 'cinco.png',
                                    default => 'plata.png',
                                };
                            @endphp
                            <img src="{{ asset('images/Color_Icons/Generales/' . $pIconFile) }}" alt="Prioridad {{ $priorityRank }}">
                            <span>#{{ $priorityRank }}</span>
                        @else
                            <span>✓</span>
                        @endif
                    </div>

                    <div class="bdet-hero-titles">
                        <div class="bdet-badges-line">
                            <span class="bdet-pill-beta"><i class="bdet-pill-dot"></i> SEGUIMIENTO EN TIEMPO REAL</span>
                            @if ($cliente)
                                <span class="bdet-chip-client">{{ $cliente }}</span>
                            @endif
                            <span class="bdet-chip-status">{{ $status === 'completed' ? 'Orden Completada' : 'Orden En Progreso' }}</span>
                        </div>
                        <h1 class="bdet-title">OT {{ $otId }} <span class="bdet-title-sep">—</span> <span class="bdet-title-molding">{{ $molding }}</span></h1>
                    </div>
                </div>
            </section>

            {{-- Tarjeta Independiente Derecha: Avance General OT --}}
            <aside class="bdet-overall-card glass-panel-blue" id="bdetOverallCard" data-tier="none">
                <div class="bdet-overall-top">
                    <span class="bdet-overall-label">Avance General OT</span>
                    <span class="bdet-overall-tag" id="bdetOverallTag">Calculando...</span>
                </div>
                <div class="bdet-overall-pct" id="bdetOverallPct">--%</div>
                <div class="bdet-progress-track">
                    <div class="bdet-progress-fill" id="bdetOverallBar" style="width: 0%;"></div>
                </div>
                <div class="bdet-overall-foot" id="bdetOverallFoot">Consultando clases y procesos...</div>
            </aside>
        </div>

        {{-- Barra de Pestañas por Clase con Navegación (Flechas + Selector Rápido + Scroll Rueda) --}}
        <div class="bdet-tabs-shell glass-panel-blue" id="bdetTabsShell">
            <button type="button" id="btnTabsScrollLeft" class="bdet-tabs-arrow" title="Desplazar clases a la izquierda" aria-label="Clases anteriores" disabled>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
            </button>

            <div class="bdet-tabs-viewport" id="bdetTabsViewport">
                <nav class="bdet-tabs-bar" id="bdetClassTabs" role="tablist" aria-label="Clases de la Orden de Trabajo">
                    @for ($i = 0; $i < 5; $i++)
                        <div class="bdet-sk-tab"></div>
                    @endfor
                </nav>
            </div>

            <button type="button" id="btnTabsScrollRight" class="bdet-tabs-arrow" title="Desplazar clases a la derecha" aria-label="Siguientes clases" disabled>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </button>

            <div class="bdet-tabs-quick-wrap" id="bdetTabsQuickWrap" hidden>
                <select id="bdetClassQuickSelect" class="bdet-tabs-quick-select" aria-label="Ir directamente a una clase" title="Saltar directamente a cualquier clase"></select>
            </div>
        </div>

        {{-- Contenedor Principal de la Clase Activa (Skeleton inicial idéntico al listado) --}}
        <section id="bdetClassPanel" class="bdet-class-panel" aria-live="polite">
            <div class="bdet-summary-grid">
                <div class="bdet-panel-card bdet-sk-card">
                    <div class="bdet-sk-line bdet-sk-w-40"></div>
                    <div class="bdet-sk-line bdet-sk-w-75 bdet-sk-h-lg"></div>
                    <div class="bdet-sk-bar"></div>
                    <div class="bdet-sk-line bdet-sk-w-60"></div>
                </div>
                <div class="bdet-panel-card bdet-sk-card">
                    <div class="bdet-sk-line bdet-sk-w-35"></div>
                    <div class="bdet-sk-rec-grid">
                        <div class="bdet-sk-box"></div>
                        <div class="bdet-sk-box"></div>
                        <div class="bdet-sk-box"></div>
                        <div class="bdet-sk-box"></div>
                    </div>
                </div>
                <div class="bdet-panel-card bdet-sk-card" style="min-width: 170px;">
                    <div class="bdet-sk-bar" style="height: 40px;"></div>
                    <div class="bdet-sk-line bdet-sk-w-75"></div>
                </div>
            </div>

            <div class="bdet-checklists-grid">
                @for ($i = 0; $i < 3; $i++)
                    <div class="bdet-panel-card bdet-sk-card">
                        <div class="bdet-sk-line bdet-sk-w-60 bdet-sk-h-md"></div>
                        <div class="bdet-sk-line bdet-sk-w-40"></div>
                        <div class="bdet-sk-bar"></div>
                        <div class="bdet-sk-bar"></div>
                    </div>
                @endfor
            </div>

            <div class="bdet-processes-grid">
                @for ($i = 0; $i < 8; $i++)
                    <div class="bdet-proc-card bdet-sk-card">
                        <div class="bdet-sk-line bdet-sk-w-35"></div>
                        <div class="bdet-sk-line bdet-sk-w-75 bdet-sk-h-md"></div>
                        <div class="bdet-sk-line bdet-sk-w-50"></div>
                        <div class="bdet-sk-bar"></div>
                        <div class="bdet-sk-bar"></div>
                    </div>
                @endfor
            </div>
        </section>

        {{-- Sección Completa de Documentación y Archivos de la OT / Clase --}}
        <section id="bdetDocumentsSection" class="bdet-docs-section glass-panel-blue" aria-label="Documentación y archivos de la orden">
            <div class="bdet-docs-header">
                <div class="bdet-docs-title-group">
                    <div class="bdet-docs-eyebrow">EXPEDIENTE DOCUMENTAL</div>
                    <h2 class="bdet-docs-title">
                        Documentación y Archivos
                        <span class="bdet-docs-count" id="bdetDocsTotalBadge">Cargando...</span>
                    </h2>
                </div>

                <div class="bdet-docs-controls">
                    <label class="bdet-docs-class-toggle">
                        <input type="checkbox" id="bdetDocsOnlyActiveClass" checked>
                        <span id="bdetDocsOnlyClassLabel">Priorizar archivos de la clase actual</span>
                    </label>
                    <div class="bdet-docs-search-wrap">
                        <input type="text" id="bdetDocsSearch" class="bdet-docs-search" placeholder="Filtrar archivo por nombre o tipo..." autocomplete="off">
                    </div>
                </div>
            </div>

            {{-- Pills de Categorías --}}
            <div class="bdet-docs-categories" id="bdetDocsCategories">
                @for ($i = 0; $i < 5; $i++)
                    <div class="bdet-sk-pill"></div>
                @endfor
            </div>

            {{-- Grid de Archivos (Skeleton inicial) --}}
            <div class="bdet-docs-grid" id="bdetDocsGrid">
                @for ($i = 0; $i < 6; $i++)
                    <div class="bdet-file-card bdet-sk-card">
                        <div class="bdet-sk-line bdet-sk-w-75 bdet-sk-h-md"></div>
                        <div class="bdet-sk-line bdet-sk-w-50"></div>
                        <div class="bdet-sk-bar" style="height: 30px;"></div>
                    </div>
                @endfor
            </div>
        </section>
    </main>

    {{-- Visor Integrado de PDFs e Imágenes (Solo lectura) --}}
    <div id="bdetPreviewOverlay" class="bdet-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="bdetPreviewTitle" hidden>
        <div class="bdet-preview-modal">
            <header class="bdet-preview-header">
                <div class="bdet-preview-meta">
                    <span class="bdet-preview-cat" id="bdetPreviewCat">Documento</span>
                    <h3 id="bdetPreviewTitle" class="bdet-preview-title">Vista previa</h3>
                </div>
                <div class="bdet-preview-actions">
                    <a id="bdetPreviewExternal" href="#" target="_blank" rel="noopener noreferrer" class="btns blue bdet-sm-btn">
                        Abrir en pestaña ↗
                    </a>
                    <button type="button" id="btnBdetPreviewClose" class="bdet-close-btn" title="Cerrar vista previa (Esc)">✕</button>
                </div>
            </header>
            <div class="bdet-preview-body" id="bdetPreviewBody"></div>
        </div>
    </div>

    {{-- Sub-modal de Piezas Malas / Bajas por Proceso --}}
    <div id="bdetBadOverlay" class="bdet-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="bdetBadTitle" hidden>
        <div class="bdet-bad-modal">
            <header class="bdet-bad-header">
                <div>
                    <span class="bdet-preview-cat">Detalle de Bajas / Rechazos</span>
                    <h3 id="bdetBadTitle" class="bdet-preview-title">Proceso</h3>
                </div>
                <button type="button" id="btnBdetBadClose" class="bdet-close-btn" title="Cerrar (Esc)">✕</button>
            </header>
            <div class="bdet-bad-body" id="bdetBadTableWrap"></div>
        </div>
    </div>
@endsection
