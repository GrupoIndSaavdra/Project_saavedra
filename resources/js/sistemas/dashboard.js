document.addEventListener('DOMContentLoaded', () => {
    const dashboard = document.getElementById('sistemasDashboard');
    if (!dashboard) return;

    // Retirar cualquier overlay de círculo de carga global que hubiera quedado al navegar
    document.querySelectorAll('.div-opacity').forEach((el) => {
        if (el.querySelector('.loading, .img-loading')) el.remove();
    });

    const state = {
        range: '24h',
        source: 'auto',
        autoRefresh: true,
        timerId: null,
        isLoading: false,
        activeTab: 'slow',
        recentRequests: [],
    };

    // Referencias DOM
    const elGreeting = document.getElementById('sisGreeting');
    const elClock = document.getElementById('sisClock');
    const elDate = document.getElementById('sisDate');
    const elLiveDot = document.getElementById('sisLiveDot');
    const elLastUpdated = document.getElementById('sisLastUpdated');
    const elCurrentNodeText = document.getElementById('sisCurrentNodeText');
    const elOverallCard = document.getElementById('sisOverallStatus');
    const elOverallText = document.getElementById('sisOverallText');
    const elOverallTag = document.getElementById('sisOverallTag');
    const elOverallBar = document.getElementById('sisOverallBar');
    const elOverallFoot = document.getElementById('sisOverallFoot');

    const elBtnRefresh = document.getElementById('sisBtnRefresh');
    const elBtnRefreshLabel = document.getElementById('sisBtnRefreshLabel');
    const elAutoRefresh = document.getElementById('sisAutoRefresh');
    const elBtnPrune = document.getElementById('sisBtnPrune');
    const rangeButtons = Array.from(document.querySelectorAll('.sis-range-btn'));
    const tabButtons = Array.from(document.querySelectorAll('.sis-tab-btn'));

    const elCardLocal = document.getElementById('cardLocalServer');
    const elLocalSelectPill = document.getElementById('localSelectPill');
    const elLocalSubtitle = document.getElementById('localSubtitle');
    const elLocalBadge = document.getElementById('localSourceBadge');
    const elLocalPing = document.getElementById('localPingBadge');
    const elLocalBody = document.getElementById('localStorageBody');

    const elCardCpanel = document.getElementById('cardCpanelServer');
    const elCpanelSelectPill = document.getElementById('cpanelSelectPill');
    const elCpanelSubtitle = document.getElementById('cpanelSubtitle');
    const elCpanelBadge = document.getElementById('cpanelSourceBadge');
    const elCpanelPing = document.getElementById('cpanelPingBadge');
    const elCpanelBody = document.getElementById('cpanelStorageBody');

    const elPerfSourceLabel = document.getElementById('perfSourceLabel');
    const elPerfSourceMeta = document.getElementById('perfSourceMeta');
    const sourceButtons = Array.from(document.querySelectorAll('[data-source-btn]'));

    const elPerfTotalBadge = document.getElementById('perfTotalBadge');
    const elKpiAvgMs = document.getElementById('kpiAvgMs');
    const elKpiAvgStatus = document.getElementById('kpiAvgStatus');
    const elKpiP95Ms = document.getElementById('kpiP95Ms');
    const elKpiMaxMinMs = document.getElementById('kpiMaxMinMs');
    const elKpiTotalReq = document.getElementById('kpiTotalReq');
    const elKpiDistPills = document.getElementById('kpiDistPills');
    const elChartStage = document.getElementById('perfChartStage');
    const elChartTooltip = document.getElementById('perfChartTooltip');

    const elTabPanelSlow = document.getElementById('tabPanelSlow');
    const elTabPanelRecent = document.getElementById('tabPanelRecent');
    const elRecentFilters = document.getElementById('recentFilters');
    const elTbodyTopSlow = document.getElementById('tbodyTopSlow');
    const elTbodyRecent = document.getElementById('tbodyRecent');
    const elSearchInput = document.getElementById('sisSearchInput');
    const elOnlySlowCheck = document.getElementById('sisOnlySlowCheck');

    // Plantillas de Skeleton para carga inicial y recargas explícitas
    const NODE_SKELETON_HTML = `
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
    `;

    const CHART_SKELETON_HTML = `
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
    `;

    function buildTableSkeleton(widths) {
        const row = `<tr class="sis-sk-row">${widths.map((w) => `<td><span class="sk-line sk-w-${w}"></span></td>`).join('')}</tr>`;
        return row.repeat(6);
    }

    function showPerformanceSkeletons() {
        if (elPerfSourceLabel) elPerfSourceLabel.innerHTML = '<span class="sk-inline sk-w-160"></span>';
        if (elPerfSourceMeta) elPerfSourceMeta.innerHTML = '<span class="sk-inline sk-w-70"></span>';

        if (elKpiAvgMs) {
            elKpiAvgMs.className = 'sis-kpi-value';
            elKpiAvgMs.innerHTML = '<span class="sk-light sk-h-28 sk-w-110"></span>';
        }
        if (elKpiAvgStatus) elKpiAvgStatus.innerHTML = '<span class="sk-light sk-h-13 sk-w-180"></span>';
        if (elKpiP95Ms) elKpiP95Ms.innerHTML = '<span class="sk-light sk-h-28 sk-w-110"></span>';
        if (elKpiMaxMinMs) elKpiMaxMinMs.innerHTML = '<span class="sk-light sk-h-13 sk-w-160"></span>';
        if (elKpiTotalReq) elKpiTotalReq.innerHTML = '<span class="sk-light sk-h-28 sk-w-90"></span>';
        if (elKpiDistPills) {
            elKpiDistPills.innerHTML = `
                <span class="sk-light sk-h-18 sk-w-70"></span>
                <span class="sk-light sk-h-18 sk-w-80"></span>
                <span class="sk-light sk-h-18 sk-w-70"></span>
            `;
        }

        if (elPerfTotalBadge) elPerfTotalBadge.innerHTML = '<span class="sk-inline sk-w-70"></span>';
        if (elChartStage) elChartStage.innerHTML = CHART_SKELETON_HTML;
        if (elTbodyTopSlow) elTbodyTopSlow.innerHTML = buildTableSkeleton([140, 100, 40, 54, 54, 60]);
        if (elTbodyRecent) elTbodyRecent.innerHTML = buildTableSkeleton([70, 40, 140, 54, 40, 70]);
    }

    function showPageSkeletons() {
        dashboard.classList.add('is-skeleton-loading');
        if (elLastUpdated) elLastUpdated.innerHTML = '<span class="sk-inline sk-w-140"></span>';

        if (elOverallCard) elOverallCard.setAttribute('data-tier', 'none');
        if (elOverallText) elOverallText.innerHTML = '<span class="sk-line sk-h-lg sk-w-120"></span>';
        if (elOverallTag) elOverallTag.innerHTML = '<span class="sk-inline sk-w-54"></span>';
        if (elOverallBar) elOverallBar.style.width = '0%';
        if (elOverallFoot) elOverallFoot.innerHTML = '<span class="sk-inline sk-w-100"></span>';

        if (elCardLocal) elCardLocal.setAttribute('data-tier', 'none');
        if (elLocalSubtitle) elLocalSubtitle.innerHTML = '<span class="sk-inline sk-w-160"></span>';
        if (elLocalBadge) {
            elLocalBadge.className = 'sis-mini-badge';
            elLocalBadge.innerHTML = '<span class="sk-inline sk-w-70"></span>';
        }
        if (elLocalPing) elLocalPing.hidden = true;
        if (elLocalBody) elLocalBody.innerHTML = NODE_SKELETON_HTML;

        if (elCardCpanel) elCardCpanel.setAttribute('data-tier', 'none');
        if (elCpanelSubtitle) elCpanelSubtitle.innerHTML = '<span class="sk-inline sk-w-160"></span>';
        if (elCpanelBadge) {
            elCpanelBadge.className = 'sis-mini-badge';
            elCpanelBadge.innerHTML = '<span class="sk-inline sk-w-70"></span>';
        }
        if (elCpanelPing) elCpanelPing.hidden = true;
        if (elCpanelBody) elCpanelBody.innerHTML = NODE_SKELETON_HTML;

        showPerformanceSkeletons();
    }

    function updateSelectedSourceUI(activeSource) {
        const isLocal = activeSource === 'local';

        if (elCardLocal) {
            elCardLocal.classList.toggle('is-selected', isLocal);
            elCardLocal.setAttribute('aria-pressed', isLocal ? 'true' : 'false');
        }
        if (elCardCpanel) {
            elCardCpanel.classList.toggle('is-selected', !isLocal);
            elCardCpanel.setAttribute('aria-pressed', !isLocal ? 'true' : 'false');
        }
        if (elLocalSelectPill) {
            elLocalSelectPill.textContent = isLocal ? '✓ Viendo métricas' : 'Clic para ver métricas';
        }
        if (elCpanelSelectPill) {
            elCpanelSelectPill.textContent = !isLocal ? '✓ Viendo métricas' : 'Clic para ver métricas';
        }

        sourceButtons.forEach((btn) => {
            btn.classList.toggle('is-active', btn.getAttribute('data-source-btn') === activeSource);
        });
    }

    function tickClock() {
        const now = new Date();
        const h = now.getHours();
        if (elGreeting) {
            elGreeting.textContent = h < 12 ? 'Buenos días' : (h < 19 ? 'Buenas tardes' : 'Buenas noches');
        }
        if (elClock) {
            elClock.textContent = now.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
        }
        if (elDate) {
            elDate.textContent = now.toLocaleDateString('es-MX', {
                weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
            });
        }
    }
    tickClock();
    setInterval(tickClock, 15000);

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatMs(val) {
        const num = Number(val || 0);
        if (num >= 1000) return `${(num / 1000).toFixed(2)} s`;
        return `${num.toFixed(1)} ms`;
    }

    function statusLabel(status) {
        if (status === 'critical') return 'Lento';
        if (status === 'warning') return 'Moderado';
        return 'Óptimo';
    }

    function statusToTier(status) {
        if (status === 'critical') return 'low';
        if (status === 'warning') return 'mid';
        if (status === 'ok') return 'complete';
        return 'none';
    }

    function setLoadingState(loading, skeletonMode = 'none') {
        state.isLoading = loading;
        if (elBtnRefresh) elBtnRefresh.disabled = loading;
        if (elBtnRefreshLabel) elBtnRefreshLabel.textContent = loading ? 'Actualizando...' : 'Actualizar';
        if (elLiveDot) {
            elLiveDot.classList.toggle('is-loading', loading);
            if (loading) elLiveDot.classList.remove('is-error');
        }
        if (loading && skeletonMode === 'full') {
            showPageSkeletons();
        } else if (loading && skeletonMode === 'perf') {
            showPerformanceSkeletons();
        } else if (!loading) {
            dashboard.classList.remove('is-skeleton-loading');
        }
    }

    function renderOverallCard(data) {
        const local = data.local_server || {};
        const cpanel = data.cpanel || {};
        const summary = (data.performance && data.performance.summary) || {};
        const total = Number(summary.total_requests || 0);
        const errors = Number(summary.error_count || 0);

        const rank = { ok: 0, warning: 1, critical: 2 };
        const statuses = [];
        if (local.available) statuses.push(local.status || 'ok');
        if (cpanel.available) statuses.push(cpanel.status || 'ok');
        if (total > 0) statuses.push(summary.status || 'ok');

        let overall = 'ok';
        statuses.forEach((s) => {
            if ((rank[s] ?? 0) > rank[overall]) overall = s;
        });

        const tier = statuses.length === 0 ? 'high' : statusToTier(overall);
        const textMap = { ok: 'Óptimo', warning: 'Atención', critical: 'Crítico' };
        const tagMap = { ok: 'SALUDABLE', warning: 'MODERADO', critical: 'REVISAR' };
        const barPct = overall === 'ok' ? 100 : (overall === 'warning' ? 68 : 34);

        if (elOverallCard) elOverallCard.setAttribute('data-tier', tier);
        if (elOverallText) elOverallText.textContent = statuses.length === 0 ? 'En espera' : textMap[overall];
        if (elOverallTag) elOverallTag.textContent = statuses.length === 0 ? 'DEV' : tagMap[overall];
        if (elOverallBar) elOverallBar.style.width = `${barPct}%`;
        if (elOverallFoot) {
            elOverallFoot.textContent = total > 0
                ? `${total.toLocaleString('es-MX')} pet. · ${errors} err HTTP`
                : 'Sin tráfico reciente';
        }
    }

    function renderStorageCard(disk, elCard, elBody, elSubtitle, elBadge, elPing = null) {
        if (elPing) {
            if (disk && disk.ping_ms !== undefined && disk.ping_ms !== null) {
                elPing.textContent = `Ping ${Number(disk.ping_ms).toFixed(0)} ms`;
                elPing.hidden = false;
            } else {
                elPing.hidden = true;
            }
        }

        if (!disk || !disk.available) {
            if (elCard) elCard.setAttribute('data-tier', 'mid');
            elBadge.textContent = (disk && disk.source_label) || 'Sin conexión';
            elBadge.className = 'sis-mini-badge sis-mini-badge--warn';
            elSubtitle.textContent = 'Sin datos de disco del servidor';

            const errText = (disk && disk.error) || 'No fue posible consultar el espacio en disco.';
            const hintHtml = disk && disk.uapi_hint
                ? `<div class="sis-node-hint">${escapeHtml(disk.uapi_hint)}</div>`
                : '';

            elBody.innerHTML = `
                <div class="sis-node-error">
                    <strong>Pendiente de conexión</strong>
                    <p>${escapeHtml(errText)}</p>
                </div>
                ${hintHtml}
            `;
            return;
        }

        const percent = Math.min(100, Math.max(0, Number(disk.used_percent || 0)));
        const status = disk.status || 'ok';
        const isUnlimited = Boolean(disk.unlimited);
        const tier = isUnlimited ? 'high' : statusToTier(status);
        const tagText = isUnlimited ? 'ILIMITADO' : (status === 'critical' ? 'CRÍTICO' : (status === 'warning' ? 'ALERTA' : 'ÓPTIMO'));

        if (elCard) elCard.setAttribute('data-tier', tier);

        elBadge.textContent = disk.source_label || 'Activo';
        elBadge.className = 'sis-mini-badge ' + (
            disk.is_stale || disk.source === 'sync_api_fallback' || disk.source === 'cpanel_fs_fallback'
                ? 'sis-mini-badge--warn'
                : 'sis-mini-badge--ok'
        );

        const hostPart = disk.hostname || '';
        const drivePart = disk.drive ? `Unidad ${disk.drive}` : '';
        const osPart = disk.os || '';
        elSubtitle.textContent = [hostPart, drivePart, osPart].filter(Boolean).join(' · ') || 'Almacenamiento activo';

        const breakdownEntries = disk.breakdown ? Object.values(disk.breakdown) : [];
        const breakdownHtml = breakdownEntries.length > 0
            ? `<div class="sis-breakdown-pills">
                ${breakdownEntries.map((item) => `
                    <span class="sis-breakdown-pill" title="${escapeHtml(item.label)}">
                        <span class="pill-dot"></span>
                        <span>${escapeHtml(item.label)}:</span>
                        <strong>${escapeHtml(item.value)}</strong>
                    </span>
                `).join('')}
               </div>`
            : '';

        const hintHtml = disk.uapi_hint
            ? `<div class="sis-node-hint">${escapeHtml(disk.uapi_hint)}</div>`
            : '';

        elBody.innerHTML = `
            <div class="sis-progress-hero">
                <div class="sis-progress-head">
                    <span class="sis-progress-pct">${isUnlimited ? escapeHtml(disk.used_human) : `${percent.toFixed(1)}%`}</span>
                    <span class="sis-progress-tag">${tagText}</span>
                </div>
                <div class="sis-progress-track">
                    <div class="sis-progress-fill" style="width: ${isUnlimited ? 35 : percent}%;"></div>
                </div>
            </div>

            <div class="sis-card-metrics">
                <div class="sis-metric-box">
                    <span class="sis-metric-lbl">Usado</span>
                    <span class="sis-metric-val">${escapeHtml(disk.used_human)}</span>
                </div>
                <div class="sis-metric-box">
                    <span class="sis-metric-lbl">Disponible</span>
                    <span class="sis-metric-val sis-metric-val--green">${escapeHtml(disk.free_human)}</span>
                </div>
                <div class="sis-metric-box">
                    <span class="sis-metric-lbl">Capacidad</span>
                    <span class="sis-metric-val">${escapeHtml(disk.total_human)}</span>
                </div>
            </div>

            ${breakdownHtml}
            ${hintHtml}
        `;
    }

    function renderPerformance(perf) {
        const summary = perf.summary || {};
        const total = Number(summary.total_requests || 0);
        const avgMs = Number(summary.avg_ms || 0);
        const p95Ms = Number(summary.p95_ms || 0);
        const minMs = Number(summary.min_ms || 0);
        const maxMs = Number(summary.max_ms || 0);
        const status = summary.status || 'ok';
        const isAvailable = perf.available !== false;

        if (elPerfSourceLabel) {
            const label = perf.source_label || 'Servidor';
            const host = perf.source_host ? ` (${perf.source_host})` : '';
            elPerfSourceLabel.textContent = `${label}${host}`;
        }
        if (elPerfSourceMeta) {
            elPerfSourceMeta.textContent = perf.source_mode || 'En vivo';
            elPerfSourceMeta.className = 'sis-mini-badge ' + (isAvailable ? 'sis-mini-badge--cyan' : 'sis-mini-badge--warn');
        }

        if (elBtnPrune) {
            const canPrune = Boolean(perf.can_prune);
            elBtnPrune.hidden = !canPrune;
        }

        elPerfTotalBadge.textContent = `${total.toLocaleString('es-MX')} Peticiones`;

        if (!isAvailable) {
            elKpiAvgMs.textContent = 'Sin datos';
            elKpiAvgMs.className = 'sis-kpi-value';
            elKpiAvgStatus.textContent = perf.error || 'Sin reporte de rendimiento disponible para este servidor';
            elKpiP95Ms.textContent = '—';
            elKpiMaxMinMs.textContent = 'Mín: — · Máx: —';
            elKpiTotalReq.textContent = '0';
            elKpiDistPills.innerHTML = '';
            elChartStage.innerHTML = `<div class="sis-chart-empty">${escapeHtml(perf.error || 'Sin datos de rendimiento para este servidor.')}</div>`;
            elTbodyTopSlow.innerHTML = `<tr><td colspan="6" class="sis-empty-cell">${escapeHtml(perf.error || 'Sin rutas disponibles.')}</td></tr>`;
            state.recentRequests = [];
            renderRecentTable();
            return;
        }

        elKpiAvgMs.textContent = total > 0 ? formatMs(avgMs) : 'Sin datos';
        elKpiAvgMs.className = `sis-kpi-value status-${status}`;
        elKpiAvgStatus.textContent = total > 0
            ? `Estado: ${statusLabel(status)} · Errores HTTP: ${Number(summary.error_count || 0)}`
            : 'Sin registros en esta ventana';

        elKpiP95Ms.textContent = total > 0 ? formatMs(p95Ms) : '—';
        elKpiMaxMinMs.textContent = total > 0
            ? `Mín: ${formatMs(minMs)} · Máx: ${formatMs(maxMs)}`
            : 'Mín: — · Máx: —';

        elKpiTotalReq.textContent = total.toLocaleString('es-MX');
        elKpiDistPills.innerHTML = `
            <span class="sis-dist-pill ok">&lt;300ms: ${Number(summary.fast_count || 0).toLocaleString('es-MX')}</span>
            <span class="sis-dist-pill warn">300-800ms: ${Number(summary.moderate_count || 0).toLocaleString('es-MX')}</span>
            <span class="sis-dist-pill crit">&gt;800ms: ${Number(summary.slow_count || 0).toLocaleString('es-MX')}</span>
        `;

        renderChart(perf.series || []);
        renderTopSlowTable(perf.top_slow_routes || []);

        state.recentRequests = perf.recent_requests || [];
        renderRecentTable();
    }

    function renderChart(series) {
        if (!Array.isArray(series) || series.length === 0) {
            elChartStage.innerHTML = '<div class="sis-chart-empty">No hay mediciones registradas en <code>view_performance_logs</code> para esta ventana.</div>';
            return;
        }

        const width = Math.max(480, series.length * 46);
        const height = 235;
        const pad = { top: 18, right: 16, bottom: 32, left: 52 };
        const plotW = width - pad.left - pad.right;
        const plotH = height - pad.top - pad.bottom;

        const maxVal = Math.max(
            400,
            ...series.map((s) => Math.max(Number(s.avg_ms || 0), Number(s.max_ms || 0) * 0.55))
        );
        const yScale = (v) => pad.top + plotH - (Math.min(v, maxVal) / maxVal) * plotH;

        const yTicks = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
            const val = Math.round(maxVal * ratio);
            const y = yScale(val);
            return `
                <line x1="${pad.left}" y1="${y}" x2="${width - pad.right}" y2="${y}"
                      stroke="rgba(148, 163, 184, 0.16)" stroke-dasharray="3 3" />
                <text x="${pad.left - 8}" y="${y + 4}" text-anchor="end" fill="#94a3b8" font-size="10.5" font-weight="600">${val}ms</text>
            `;
        }).join('');

        const refLines = [
            { val: 300, color: '#39f28b' },
            { val: 800, color: '#ff5252' },
        ]
            .filter((r) => r.val <= maxVal)
            .map((r) => {
                const y = yScale(r.val);
                return `<line x1="${pad.left}" y1="${y}" x2="${width - pad.right}" y2="${y}"
                              stroke="${r.color}" stroke-opacity="0.45" stroke-width="1.3" stroke-dasharray="5 4" />`;
            })
            .join('');

        const slotW = plotW / series.length;
        const barW = Math.min(32, Math.max(10, slotW * 0.58));
        const labelStep = series.length > 10 ? Math.ceil(series.length / 8) : 1;

        const barsHtml = series.map((pt, idx) => {
            const avg = Number(pt.avg_ms || 0);
            const max = Number(pt.max_ms || 0);
            const cx = pad.left + idx * slotW + slotW / 2;
            const x = cx - barW / 2;
            const y = yScale(avg);
            const barH = Math.max(4, pad.top + plotH - y);
            const fill = avg > 800 ? '#ff5252' : (avg >= 300 ? '#ffb72b' : '#39f28b');
            const peakY = yScale(Math.min(max, maxVal));

            const xLabel = idx % labelStep === 0
                ? `<text x="${cx}" y="${height - 10}" text-anchor="middle" fill="#cbd5e1" font-size="10.5" font-weight="600">${escapeHtml(pt.label)}</text>`
                : '';

            return `
                <g class="sis-chart-bar"
                   data-label="${escapeHtml(pt.label)}"
                   data-avg="${avg.toFixed(1)}"
                   data-max="${max.toFixed(1)}"
                   data-hits="${Number(pt.hits || 0)}">
                    <rect x="${x}" y="${y}" width="${barW}" height="${barH}" rx="4" fill="${fill}" fill-opacity="0.88" />
                    <circle cx="${cx}" cy="${peakY}" r="3.6" fill="#38d9ff" stroke="#061428" stroke-width="1.5" />
                    ${xLabel}
                </g>
            `;
        }).join('');

        elChartStage.innerHTML = `
            <svg class="sis-chart-svg" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" role="img" aria-label="Tendencia de tiempos de respuesta">
                ${yTicks}
                ${refLines}
                ${barsHtml}
            </svg>
        `;

        const panel = elChartStage.closest('.sis-chart-panel');
        elChartStage.querySelectorAll('.sis-chart-bar').forEach((bar) => {
            bar.addEventListener('mouseenter', (ev) => {
                elChartTooltip.innerHTML = `
                    <strong>${escapeHtml(bar.getAttribute('data-label'))}</strong><br>
                    Promedio: <strong>${escapeHtml(bar.getAttribute('data-avg'))} ms</strong><br>
                    Pico máx: <strong>${escapeHtml(bar.getAttribute('data-max'))} ms</strong><br>
                    Peticiones: ${escapeHtml(bar.getAttribute('data-hits'))}
                `;
                elChartTooltip.hidden = false;
                positionTooltip(ev, panel);
            });
            bar.addEventListener('mousemove', (ev) => positionTooltip(ev, panel));
            bar.addEventListener('mouseleave', () => { elChartTooltip.hidden = true; });
        });
    }

    function positionTooltip(ev, container) {
        if (!container || !elChartTooltip) return;
        const rect = container.getBoundingClientRect();
        const x = Math.min(rect.width - 175, Math.max(12, ev.clientX - rect.left + 12));
        const y = Math.max(10, ev.clientY - rect.top - 78);
        elChartTooltip.style.left = `${x}px`;
        elChartTooltip.style.top = `${y}px`;
    }

    function renderTopSlowTable(rows) {
        if (!Array.isArray(rows) || rows.length === 0) {
            elTbodyTopSlow.innerHTML = '<tr><td colspan="6" class="sis-empty-cell">No hay rutas registradas en esta ventana.</td></tr>';
            return;
        }

        elTbodyTopSlow.innerHTML = rows.map((row) => `
            <tr>
                <td class="sis-route-cell" title="${escapeHtml(row.route)}">
                    ${escapeHtml(row.route)}
                    ${row.url && row.url !== row.route ? `<span class="sis-route-sub">${escapeHtml(row.url)}</span>` : ''}
                </td>
                <td>${escapeHtml(row.vista)}</td>
                <td><strong>${Number(row.hits || 0).toLocaleString('es-MX')}</strong></td>
                <td><strong>${formatMs(row.avg_ms)}</strong></td>
                <td>${formatMs(row.max_ms)}</td>
                <td><span class="sis-status-pill status-${escapeHtml(row.status)}">${statusLabel(row.status)}</span></td>
            </tr>
        `).join('');
    }

    function renderRecentTable() {
        const query = (elSearchInput?.value || '').trim().toLowerCase();
        const onlySlow = Boolean(elOnlySlowCheck?.checked);

        const filtered = state.recentRequests.filter((row) => {
            if (onlySlow && Number(row.tiempo_ms || 0) <= 500) return false;
            if (query !== '') {
                const haystack = `${row.ruta} ${row.url} ${row.vista} ${row.matricula}`.toLowerCase();
                return haystack.includes(query);
            }
            return true;
        });

        if (filtered.length === 0) {
            elTbodyRecent.innerHTML = '<tr><td colspan="6" class="sis-empty-cell">No hay peticiones que coincidan con el filtro.</td></tr>';
            return;
        }

        elTbodyRecent.innerHTML = filtered.map((row) => `
            <tr>
                <td>${escapeHtml(row.created_at)}</td>
                <td><span class="sis-method-badge">${escapeHtml(row.metodo)}</span></td>
                <td class="sis-route-cell" title="${escapeHtml(row.url)}">
                    ${escapeHtml(row.ruta)}
                    ${row.url && row.url !== row.ruta ? `<span class="sis-route-sub">${escapeHtml(row.url)}</span>` : ''}
                </td>
                <td><span class="sis-status-pill status-${escapeHtml(row.status)}">${formatMs(row.tiempo_ms)}</span></td>
                <td>${escapeHtml(row.status_code)}</td>
                <td>${escapeHtml(row.matricula)}</td>
            </tr>
        `).join('');
    }

    async function fetchMetrics(force = false, silent = false, skeletonMode = 'none') {
        if (state.isLoading) return;
        setLoadingState(true, skeletonMode);

        try {
            const url = new URL(window.routes.sistemasMetrics, window.location.origin);
            url.searchParams.set('range', state.range);
            url.searchParams.set('source', state.source);
            if (force) url.searchParams.set('force', '1');

            const resp = await fetch(url.toString(), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            if (!json.success || !json.data) throw new Error(json.message || 'Respuesta inválida');

            const data = json.data;
            if (data.selected_source) {
                state.source = data.selected_source;
                updateSelectedSourceUI(state.source);
            }
            if (elLastUpdated) {
                elLastUpdated.textContent = `Actualizado: ${data.generated_at_human || 'ahora'}`;
            }
            if (elCurrentNodeText && data.current_node) {
                elCurrentNodeText.textContent = `${String(data.current_node.label || '').toUpperCase()} · ${data.current_node.host}`;
            }

            renderOverallCard(data);
            renderStorageCard(data.local_server, elCardLocal, elLocalBody, elLocalSubtitle, elLocalBadge, elLocalPing);
            renderStorageCard(data.cpanel, elCardCpanel, elCpanelBody, elCpanelSubtitle, elCpanelBadge, elCpanelPing);
            renderPerformance(data.performance || {});

            if (force && !silent && typeof window.gisToast === 'function') {
                window.gisToast('Métricas actualizadas.', 'success');
            }
        } catch (err) {
            if (elLiveDot) elLiveDot.classList.add('is-error');
            if (!silent && typeof window.gisToast === 'function') {
                window.gisToast('No se pudieron actualizar las métricas del sistema.', 'error');
            }
        } finally {
            setLoadingState(false, 'none');
        }
    }

    function selectSource(nextSource) {
        if (!nextSource || nextSource === state.source || state.isLoading) return;
        state.source = nextSource;
        updateSelectedSourceUI(nextSource);
        fetchMetrics(false, true, 'perf');
    }

    function scheduleAutoRefresh() {
        if (state.timerId) {
            clearInterval(state.timerId);
            state.timerId = null;
        }
        if (state.autoRefresh) {
            state.timerId = setInterval(() => {
                if (document.visibilityState === 'visible') {
                    fetchMetrics(false, true, 'none');
                }
            }, 60000);
        }
    }

    [elCardLocal, elCardCpanel].forEach((card) => {
        if (!card) return;
        const src = card.getAttribute('data-source');
        card.addEventListener('click', () => selectSource(src));
        card.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter' || ev.key === ' ') {
                ev.preventDefault();
                selectSource(src);
            }
        });
    });

    sourceButtons.forEach((btn) => {
        btn.addEventListener('click', () => selectSource(btn.getAttribute('data-source-btn')));
    });

    rangeButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const nextRange = btn.getAttribute('data-range');
            if (!nextRange || nextRange === state.range) return;
            state.range = nextRange;
            rangeButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
            fetchMetrics(false, true, 'perf');
        });
    });

    tabButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.getAttribute('data-tab');
            if (!target) return;
            state.activeTab = target;
            tabButtons.forEach((b) => {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            elTabPanelSlow.hidden = target !== 'slow';
            elTabPanelRecent.hidden = target !== 'recent';
            elRecentFilters.hidden = target !== 'recent';
        });
    });

    if (elSearchInput) elSearchInput.addEventListener('input', renderRecentTable);
    if (elOnlySlowCheck) elOnlySlowCheck.addEventListener('change', renderRecentTable);
    if (elBtnRefresh) elBtnRefresh.addEventListener('click', () => fetchMetrics(true, false, 'full'));

    if (elAutoRefresh) {
        elAutoRefresh.addEventListener('change', () => {
            state.autoRefresh = elAutoRefresh.checked;
            scheduleAutoRefresh();
        });
    }

    if (elBtnPrune) {
        elBtnPrune.addEventListener('click', async () => {
            let isConfirmed = false;
            if (typeof window.gisConfirm === 'function') {
                const result = await window.gisConfirm({
                    title: '¿Depurar tiempos de respuesta?',
                    text: 'Se eliminarán los registros de view_performance_logs con más de 3 días de antigüedad para optimizar la base de datos.',
                    confirmButtonText: 'Depurar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#9c0303',
                });
                isConfirmed = Boolean(result && result.isConfirmed === true);
            } else {
                isConfirmed = window.confirm('¿Eliminar registros de view_performance_logs con más de 3 días?');
            }

            if (!isConfirmed) return;

            elBtnPrune.disabled = true;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const resp = await fetch(window.routes.sistemasPrune, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({}),
                });
                const json = await resp.json();
                if (resp.ok && json.success) {
                    if (typeof window.gisToast === 'function') {
                        window.gisToast(json.message || 'Depuración completada.', 'success');
                    }
                    fetchMetrics(true, true, 'perf');
                } else if (typeof window.gisToast === 'function') {
                    window.gisToast(json.message || 'Error al depurar registros.', 'error');
                }
            } catch (e) {
                if (typeof window.gisToast === 'function') {
                    window.gisToast('Error de conexión al depurar registros.', 'error');
                }
            } finally {
                elBtnPrune.disabled = false;
            }
        });
    }

    // Carga inicial mostrando skeletons (ya presentes en el HTML)
    fetchMetrics(false, true, 'none');
    scheduleAutoRefresh();
});
