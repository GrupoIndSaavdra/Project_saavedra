// ═══════════════════════════════════════════════════════════════════════════
// VISTA BETA: ÓRDENES DE TRABAJO EN PROGRESO (SOLO LECTURA)
// Arquitectura: Carga en 2 niveles (Listado Global Ligero + Detalle Lazy Cache)
// ═══════════════════════════════════════════════════════════════════════════

document.addEventListener("DOMContentLoaded", () => {
    const routes = window.routes || {};
    const cfg = window.betaConfig || {};
    const icons = cfg.icons || {};

    const TIER_LABELS = {
        none: "Sin iniciar",
        low: "Inicio / Atención",
        mid: "En proceso",
        high: "Por concluir",
        complete: "Completada",
    };

    const state = {
        status: "in_progress", // 'in_progress' | 'completed'
        lists: {
            in_progress: null,
            completed: null,
        },
        meta: {
            in_progress: { hasMoreHistory: false, totalMatching: 0, showingCount: 0 },
            completed: { hasMoreHistory: false, totalMatching: 0, showingCount: 0 },
        },
        detailsCache: new Map(), // key: `${otId}::${status}`
        filteredItems: [],
        filters: {
            search: "",
            clase: "",
            tier: "",
            sort: "priority",
            kpi: "all", // 'all' | 'almost_done' | 'attention'
            viewMode: "grid", // 'grid' | 'list'
        },
        activeDetail: {
            open: false,
            otId: null,
            selectedClassIndex: 0,
            data: null,
        },
        searchServerTimer: null,
    };

    // ── Referencias DOM ─────────────────────────────────────────────────────
    const els = {
        syncTimestamp: document.getElementById("betaSyncTimestamp"),
        btnRefresh: document.getElementById("btnBetaRefresh"),

        // KPIs
        kpiCards: document.querySelectorAll(".beta-kpi-card[data-kpi-filter]"),
        kpiTotalLabel: document.getElementById("kpiTotalLabel"),
        kpiTotalValue: document.getElementById("kpiTotalValue"),
        kpiTotalFoot: document.getElementById("kpiTotalFoot"),
        kpiAvgValue: document.getElementById("kpiAvgValue"),
        kpiAvgBar: document.getElementById("kpiAvgBar"),
        kpiAlmostValue: document.getElementById("kpiAlmostValue"),
        kpiAttentionValue: document.getElementById("kpiAttentionValue"),

        // Controles
        switchBtns: document.querySelectorAll(".beta-switch-btn[data-status]"),
        badgeInProgress: document.getElementById("badgeCountInProgress"),
        badgeCompleted: document.getElementById("badgeCountCompleted"),
        searchInput: document.getElementById("betaSearchInput"),
        searchClear: document.getElementById("betaSearchClear"),
        viewBtns: document.querySelectorAll(".beta-view-btn[data-view]"),
        filterClass: document.getElementById("betaFilterClass"),
        filterTierGroup: document.getElementById("betaFilterTierGroup"),
        filterTier: document.getElementById("betaFilterTier"),
        sortBy: document.getElementById("betaSortBy"),
        resultsCounter: document.getElementById("betaResultsCounter"),
        btnResetFilters: document.getElementById("btnResetFilters"),

        // Historial completadas
        historyNote: document.getElementById("betaCompletedHistoryNote"),
        historyText: document.getElementById("betaCompletedHistoryText"),
        btnLoadAllCompleted: document.getElementById("btnLoadAllCompleted"),

        // Grid y Empty
        cardsContainer: document.getElementById("betaCardsContainer"),
        emptyState: document.getElementById("betaEmptyState"),
        emptyTitle: document.getElementById("betaEmptyTitle"),
        emptyDesc: document.getElementById("betaEmptyDesc"),
        btnEmptyReset: document.getElementById("btnEmptyReset"),

        // Expediente Detalle
        detailOverlay: document.getElementById("betaDetailOverlay"),
        detailPriorityBadge: document.getElementById("detailPriorityBadge"),
        detailClientChip: document.getElementById("detailClientChip"),
        detailPositionChip: document.getElementById("detailPositionChip"),
        detailOtTitle: document.getElementById("detailOtTitle"),
        detailOverallPill: document.getElementById("detailOverallPill"),
        detailOverallValue: document.getElementById("detailOverallValue"),
        btnDetailPrev: document.getElementById("btnDetailPrev"),
        btnDetailNext: document.getElementById("btnDetailNext"),
        btnDetailClose: document.getElementById("btnDetailClose"),
        detailClassTabs: document.getElementById("detailClassTabs"),
        detailBody: document.getElementById("detailBodyContent"),

        // Sub-modal bajas
        badOverlay: document.getElementById("betaBadPiecesOverlay"),
        badTitle: document.getElementById("badPiecesModalTitle"),
        badTableContainer: document.getElementById("badPiecesTableContainer"),
        btnBadClose: document.getElementById("btnBadPiecesClose"),
    };

    // ── Utilidades ──────────────────────────────────────────────────────────
    function esc(str) {
        if (str === null || str === undefined) return "";
        return String(str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function fmtPct(val) {
        const num = Number(val || 0);
        if (Number.isInteger(num)) return `${num}%`;
        return `${num.toFixed(1)}%`;
    }

    function notify(msg, type = "info") {
        if (typeof window.gisToast === "function") {
            window.gisToast(msg, type);
        }
    }

    function getPriorityIconUrl(rank) {
        const pIcons = icons.prioridad || {};
        if (rank >= 1 && rank <= 5 && pIcons[rank]) {
            return pIcons[rank];
        }
        return pIcons.plata || "";
    }

    function renderSkeletons(count = 8) {
        // Skeleton en indicadores superiores y contador (cero spinners ni texto "Cargando...")
        if (els.kpiAvgValue) els.kpiAvgValue.innerHTML = `<span class="sk-inline sk-inline--avg"></span>`;
        if (els.kpiAvgBar) els.kpiAvgBar.style.width = "0%";
        if (els.kpiTotalValue) els.kpiTotalValue.innerHTML = `<span class="sk-inline sk-inline--kpi"></span>`;
        if (els.kpiAlmostValue) els.kpiAlmostValue.innerHTML = `<span class="sk-inline sk-inline--kpi"></span>`;
        if (els.kpiAttentionValue) els.kpiAttentionValue.innerHTML = `<span class="sk-inline sk-inline--kpi"></span>`;
        if (els.resultsCounter) els.resultsCounter.innerHTML = `<span class="sk-inline sk-inline--badge"></span>`;
        if (els.syncTimestamp) els.syncTimestamp.innerHTML = `<span class="sk-inline sk-inline--sync"></span>`;

        const isList = state.filters.viewMode === "list";
        els.cardsContainer.classList.toggle("is-list-mode", isList);

        const frag = document.createDocumentFragment();
        for (let i = 0; i < count; i++) {
            const card = document.createElement("div");
            card.className = "beta-ot-card beta-skeleton-card";
            card.innerHTML = isList
                ? `
                    <div class="beta-card-header"><div class="sk-line sk-w-75 sk-h-lg"></div></div>
                    <div class="sk-bar" style="height:44px;"></div>
                    <div class="sk-pills"><span class="sk-pill"></span><span class="sk-pill"></span></div>
                    <div class="sk-bar" style="height:42px;"></div>
                    <div class="sk-line sk-w-60" style="justify-self:end;"></div>
                `
                : `
                    <div class="sk-line sk-w-40"></div>
                    <div class="sk-line sk-w-75 sk-h-lg"></div>
                    <div class="sk-bar"></div>
                    <div class="sk-pills"><span class="sk-pill"></span><span class="sk-pill"></span></div>
                    <div class="sk-line sk-w-60"></div>
                `;
            frag.appendChild(card);
        }
        els.cardsContainer.innerHTML = "";
        els.cardsContainer.appendChild(frag);
        els.emptyState.hidden = true;
    }

    // ── Carga Nivel 1: Listado de OTs ───────────────────────────────────────
    async function loadList(status, { force = false, search = "", all = false } = {}) {
        if (!force && !search && !all && Array.isArray(state.lists[status])) {
            populateClassFilterOptions(state.lists[status]);
            updateKPIs(state.lists[status]);
            applyFiltersAndRender();
            return;
        }

        renderSkeletons(status === "completed" ? 6 : 8);
        els.historyNote.hidden = true;

        try {
            const params = new URLSearchParams({ status });
            if (search) params.set("q", search);
            if (all) params.set("all", "1");

            const url = `${routes.betaPiecesList}?${params.toString()}`;
            const response = await fetch(url, {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data = await response.json();
            if (!data.success) {
                throw new Error(data.message || "Error al obtener el listado.");
            }

            if (data.counts) {
                els.badgeInProgress.textContent = data.counts.in_progress ?? 0;
                els.badgeCompleted.textContent = data.counts.completed ?? 0;
            }

            const items = Array.isArray(data.items) ? data.items : [];
            if (!search) {
                state.lists[status] = items;
            }
            state.meta[status] = {
                hasMoreHistory: Boolean(data.hasMoreHistory),
                totalMatching: Number(data.totalMatching || items.length),
                showingCount: Number(data.showingCount || items.length),
            };

            const now = new Date();
            els.syncTimestamp.textContent = `Actualizado ${now.toLocaleTimeString("es-MX", { hour: "2-digit", minute: "2-digit", second: "2-digit" })}`;

            populateClassFilterOptions(items);
            updateKPIs(items);
            applyFiltersAndRender(search ? items : null);
        } catch (err) {
            console.error("Error cargando listado Beta:", err);
            els.cardsContainer.innerHTML = "";
            els.emptyTitle.textContent = "Error al cargar las Órdenes de Trabajo";
            els.emptyDesc.textContent = "No fue posible consultar el servidor. Intenta presionar Actualizar.";
            els.emptyState.hidden = false;
            notify("No fue posible cargar las OTs en este momento.", "error");
        }
    }

    function populateClassFilterOptions(items) {
        const currentVal = els.filterClass.value;
        const classSet = new Set();
        items.forEach((ot) => {
            (ot.classes || []).forEach((cls) => {
                if (cls.name) classSet.add(cls.name);
            });
        });

        const sorted = Array.from(classSet).sort((a, b) => a.localeCompare(b, "es"));
        els.filterClass.innerHTML = `<option value="">Todas las clases</option>`;
        sorted.forEach((name) => {
            const opt = document.createElement("option");
            opt.value = name;
            opt.textContent = name;
            els.filterClass.appendChild(opt);
        });

        if (sorted.includes(currentVal)) {
            els.filterClass.value = currentVal;
        } else {
            state.filters.clase = "";
        }
    }

    function isAttentionOt(ot) {
        return Number(ot.overallProgress || 0) < 40 || Number(ot.totalBad || 0) > 0;
    }

    function updateKPIs(items) {
        const total = items.length;
        const isCompleted = state.status === "completed";

        els.kpiTotalLabel.textContent = isCompleted ? "OTs Completadas" : "OTs en Progreso";
        els.kpiTotalValue.textContent = total;
        els.kpiTotalFoot.textContent = isCompleted
            ? `Mostrando ${total} de ${state.meta.completed.totalMatching || total} finalizadas`
            : "Todas cargadas sin paginación";

        const avg = total > 0
            ? Math.round((items.reduce((acc, it) => acc + Number(it.overallProgress || 0), 0) / total) * 10) / 10
            : 0;
        els.kpiAvgValue.textContent = fmtPct(avg);
        els.kpiAvgBar.style.width = `${Math.min(100, Math.max(0, avg))}%`;

        const almostDone = items.filter((it) => Number(it.overallProgress || 0) >= 80).length;
        const attention = items.filter((it) => isAttentionOt(it)).length;

        els.kpiAlmostValue.textContent = almostDone;
        els.kpiAttentionValue.textContent = attention;
    }

    function applyFiltersAndRender(overrideSource = null) {
        const source = overrideSource || state.lists[state.status] || [];
        const q = state.filters.search.toLowerCase().trim();
        const claseFilter = state.filters.clase;
        const tierFilter = state.filters.tier;
        const kpiFilter = state.filters.kpi;

        let filtered = source.filter((ot) => {
            if (kpiFilter === "almost_done" && Number(ot.overallProgress || 0) < 80) {
                return false;
            }
            if (kpiFilter === "attention" && !isAttentionOt(ot)) {
                return false;
            }
            if (tierFilter && ot.tier !== tierFilter) {
                return false;
            }
            if (claseFilter) {
                const hasClass = (ot.classes || []).some((c) => c.name === claseFilter);
                if (!hasClass) return false;
            }
            if (q) {
                const hay = [
                    ot.id,
                    ot.molding,
                    ot.cliente || "",
                    ...(ot.classes || []).map((c) => c.name),
                ]
                    .join(" ")
                    .toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        // Ordenamiento
        const sort = state.filters.sort;
        filtered = [...filtered].sort((a, b) => {
            if (sort === "progress_desc") return b.overallProgress - a.overallProgress || a.rank - b.rank;
            if (sort === "progress_asc") return a.overallProgress - b.overallProgress || a.rank - b.rank;
            if (sort === "ot_desc") return Number(b.id) - Number(a.id) || String(b.id).localeCompare(String(a.id));
            if (sort === "ot_asc") return Number(a.id) - Number(b.id) || String(a.id).localeCompare(String(b.id));
            if (sort === "end_date") {
                const da = a.nearestEndDateIso || "9999-12-31";
                const db = b.nearestEndDateIso || "9999-12-31";
                return da.localeCompare(db) || a.rank - b.rank;
            }
            return a.rank - b.rank;
        });

        state.filteredItems = filtered;

        // Actualizar contador y botón limpiar filtros
        const hasActiveFilter = Boolean(q || claseFilter || tierFilter || kpiFilter !== "all");
        els.btnResetFilters.hidden = !hasActiveFilter;
        els.resultsCounter.textContent = `${filtered.length} ${filtered.length === 1 ? "OT visible" : "OTs visibles"}`;

        // Banner de historial si estamos en Completadas y hay más registros
        const compMeta = state.meta.completed;
        if (state.status === "completed" && compMeta.hasMoreHistory && !q) {
            els.historyText.textContent = `Mostrando las ${compMeta.showingCount} OTs completadas más recientes de ${compMeta.totalMatching}. Usa el buscador para localizar una OT histórica específica.`;
            els.historyNote.hidden = false;
        } else {
            els.historyNote.hidden = true;
        }

        renderCards(filtered);
    }

    function renderCards(items) {
        els.cardsContainer.classList.toggle("is-list-mode", state.filters.viewMode === "list");

        if (!items.length) {
            els.cardsContainer.innerHTML = "";
            els.emptyTitle.textContent = state.status === "completed"
                ? "Sin OTs completadas que coincidan"
                : "Sin OTs en progreso que coincidan";
            els.emptyDesc.textContent = "Ajusta los filtros o limpia el campo de búsqueda para ver todas las órdenes.";
            els.emptyState.hidden = false;
            return;
        }

        els.emptyState.hidden = true;
        const frag = document.createDocumentFragment();

        items.forEach((ot) => {
            const card = document.createElement("article");
            card.className = "beta-ot-card";
            card.dataset.otId = ot.id;
            card.dataset.tier = ot.tier;
            card.tabIndex = 0;
            card.setAttribute("role", "button");
            card.setAttribute("aria-label", `Abrir detalle de Orden de Trabajo ${ot.id}, avance ${fmtPct(ot.overallProgress)}`);

            const isTop = state.status === "in_progress" && ot.rank <= 5;
            const priorityHtml = state.status === "in_progress"
                ? `<div class="beta-priority-chip ${isTop ? "beta-priority-chip--top" : ""}" title="Posición de prioridad #${ot.rank}">
                        ${getPriorityIconUrl(ot.rank) ? `<img src="${esc(getPriorityIconUrl(ot.rank))}" alt="P${ot.rank}">` : ""}
                        <span>#${ot.rank}</span>
                   </div>`
                : `<div class="beta-priority-chip" title="Orden finalizada"><span>✓</span></div>`;

            const classPillsHtml = (ot.classes || [])
                .map((cls, idx) => `
                    <button type="button" class="beta-class-pill" data-tier="${esc(cls.tier)}" data-open-ot="${esc(ot.id)}" data-class-index="${idx}" title="Ver detalle directo de ${esc(cls.name)} (${fmtPct(cls.progress)})">
                        <span class="pill-dot dot tier-${esc(cls.tier)}"></span>
                        <span>${esc(cls.name)}</span>
                        <span class="pill-pct">${fmtPct(cls.progress)}</span>
                    </button>
                `)
                .join("");

            const badges = [];
            if (ot.totalBad > 0) {
                badges.push(`<span class="beta-mini-badge beta-mini-badge--bad">⚠ ${esc(ot.totalBad)} ${ot.totalBad === 1 ? "baja" : "bajas"}</span>`);
            }
            if (ot.hasPTA) {
                badges.push(`<span class="beta-mini-badge beta-mini-badge--pta">PTA</span>`);
            }
            if (ot.nearestEndDate) {
                badges.push(
                    ot.isOverdue
                        ? `<span class="beta-mini-badge beta-mini-badge--overdue">Vencida · ${esc(ot.nearestEndDate)}</span>`
                        : `<span class="beta-mini-badge beta-mini-badge--date">Término · ${esc(ot.nearestEndDate)}</span>`
                );
            }

            card.innerHTML = `
                <div class="beta-card-header">
                    <div class="beta-card-id-group">
                        ${priorityHtml}
                        <div class="beta-card-ot-meta">
                            <span class="beta-card-ot-num">OT ${esc(ot.id)}</span>
                            <span class="beta-card-molding" title="${esc(ot.molding)}">${esc(ot.molding)}</span>
                            ${ot.cliente ? `<span class="beta-card-client">${esc(ot.cliente)}</span>` : ""}
                        </div>
                    </div>
                </div>

                <div class="beta-progress-hero">
                    <div class="beta-progress-header">
                        <span class="beta-progress-pct tier-${esc(ot.tier)}">${fmtPct(ot.overallProgress)}</span>
                        <span class="beta-progress-tag tier-${esc(ot.tier)}">${esc(TIER_LABELS[ot.tier] || "En proceso")}</span>
                    </div>
                    <div class="beta-progress-track">
                        <div class="beta-progress-fill tier-${esc(ot.tier)}" style="width: ${Math.min(100, Math.max(0, ot.overallProgress))}%"></div>
                    </div>
                </div>

                <div class="beta-class-pills">${classPillsHtml}</div>

                <div class="beta-card-metrics">
                    <div class="beta-metric-box">
                        <span class="beta-metric-lbl">Pedido / Consig.</span>
                        <span class="beta-metric-val">${esc(ot.totalOrder)} / ${esc(ot.totalPieces)}</span>
                    </div>
                    <div class="beta-metric-box">
                        <span class="beta-metric-lbl">Entregadas</span>
                        <span class="beta-metric-val beta-metric-val--green">${esc(ot.totalDelivered)}</span>
                    </div>
                    <div class="beta-metric-box">
                        <span class="beta-metric-lbl">Completadas</span>
                        <span class="beta-metric-val">${esc(ot.totalCompleted)}</span>
                    </div>
                </div>

                <div class="beta-card-footer">
                    <div class="beta-card-badges">${badges.join("")}</div>
                    <span class="beta-card-cta">Ver detalle →</span>
                </div>
            `;

            frag.appendChild(card);
        });

        els.cardsContainer.innerHTML = "";
        els.cardsContainer.appendChild(frag);
    }

    // ── Navegación a Vista Dedicada de Expediente de OT ─────────────────────
    async function openOtDetail(otId, initialClassIndex = 0) {
        if (routes.betaPiecesShow) {
            const targetUrl = routes.betaPiecesShow.replace("__OT_ID__", encodeURIComponent(otId))
                + `?status=${encodeURIComponent(state.status)}&clase=${encodeURIComponent(initialClassIndex)}`;
            window.location.href = targetUrl;
            return;
        }

        state.activeDetail.open = true;
        state.activeDetail.otId = String(otId);
        state.activeDetail.selectedClassIndex = initialClassIndex;

        els.detailOverlay.hidden = false;
        document.body.style.overflow = "hidden";

        const summary = state.filteredItems.find((x) => String(x.id) === String(otId))
            || (state.lists[state.status] || []).find((x) => String(x.id) === String(otId));

        updateDetailHeaderMeta(summary, null);
        updatePrevNextButtons();

        const cacheKey = `${otId}::${state.status}`;
        if (state.detailsCache.has(cacheKey)) {
            const cached = state.detailsCache.get(cacheKey);
            state.activeDetail.data = cached;
            renderDetailContent(cached, initialClassIndex);
            return;
        }

        els.detailClassTabs.innerHTML = "";
        els.detailBody.innerHTML = `
            <div class="beta-ot-card beta-skeleton-card" style="min-height: 180px;">
                <div class="sk-line sk-w-40"></div>
                <div class="sk-line sk-w-75 sk-h-lg"></div>
                <div class="sk-bar"></div>
                <div class="sk-pills"><span class="sk-pill"></span><span class="sk-pill"></span></div>
            </div>
        `;

        try {
            const url = routes.betaPiecesDetail.replace("__OT_ID__", encodeURIComponent(otId))
                + `?status=${encodeURIComponent(state.status)}`;
            const response = await fetch(url, {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });

            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const data = await response.json();
            if (!data.success) throw new Error(data.message || "Error al consultar detalle");

            state.detailsCache.set(cacheKey, data);

            // Solo renderizar si el usuario sigue viendo esta misma OT
            if (state.activeDetail.open && String(state.activeDetail.otId) === String(otId)) {
                state.activeDetail.data = data;
                updateDetailHeaderMeta(summary, data.ot);
                renderDetailContent(data, initialClassIndex);
            }
        } catch (err) {
            console.error("Error cargando detalle OT:", err);
            els.detailBody.innerHTML = `
                <div class="beta-detail-loader">
                    <span>No fue posible cargar el detalle de la OT ${esc(otId)}.</span>
                </div>
            `;
            notify("Error al cargar el expediente de la OT.", "error");
        }
    }

    function updateDetailHeaderMeta(summary, otDetail) {
        const otId = otDetail?.id || summary?.id || state.activeDetail.otId || "";
        const molding = otDetail?.molding || summary?.molding || "";
        const cliente = otDetail?.cliente || summary?.cliente || "";
        const overall = otDetail?.overallProgress ?? summary?.overallProgress ?? 0;

        els.detailOtTitle.textContent = `OT ${otId} — ${molding}`;
        els.detailOverallValue.textContent = fmtPct(overall);

        if (cliente) {
            els.detailClientChip.textContent = cliente;
            els.detailClientChip.hidden = false;
        } else {
            els.detailClientChip.hidden = true;
        }

        if (summary && state.status === "in_progress") {
            const iconUrl = getPriorityIconUrl(summary.rank);
            els.detailPriorityBadge.innerHTML = `
                ${iconUrl ? `<img src="${esc(iconUrl)}" alt="Prioridad ${summary.rank}">` : ""}
                <span>#${summary.rank}</span>
            `;
        } else {
            els.detailPriorityBadge.innerHTML = `<span>✓</span>`;
        }

        const idx = state.filteredItems.findIndex((x) => String(x.id) === String(otId));
        els.detailPositionChip.textContent = idx >= 0
            ? `OT ${idx + 1} de ${state.filteredItems.length}`
            : "";
    }

    function updatePrevNextButtons() {
        const idx = state.filteredItems.findIndex((x) => String(x.id) === String(state.activeDetail.otId));
        els.btnDetailPrev.disabled = idx <= 0;
        els.btnDetailNext.disabled = idx < 0 || idx >= state.filteredItems.length - 1;
    }

    function renderDetailContent(data, selectedIdx = 0) {
        const classes = Array.isArray(data.classes) ? data.classes : [];
        if (!classes.length) {
            els.detailClassTabs.innerHTML = "";
            els.detailBody.innerHTML = `
                <div class="beta-detail-loader">
                    <span>Esta Orden de Trabajo no tiene clases registradas con procesos visibles.</span>
                </div>
            `;
            return;
        }

        const safeIdx = Math.max(0, Math.min(selectedIdx, classes.length - 1));
        state.activeDetail.selectedClassIndex = safeIdx;

        // Renderizar pestañas de clases
        els.detailClassTabs.innerHTML = classes
            .map((cls, idx) => `
                <button type="button" class="beta-class-tab ${idx === safeIdx ? "is-active" : ""}" data-tab-index="${idx}" role="tab" aria-selected="${idx === safeIdx}">
                    <span class="dot tier-${esc(cls.tier)}"></span>
                    <span>${esc(cls.name)}</span>
                    <span class="tab-pct">${fmtPct(cls.progress)}</span>
                </button>
            `)
            .join("");

        renderSelectedClassPanel(classes[safeIdx]);
    }

    function renderSelectedClassPanel(cls) {
        const summaryBarHtml = `
            <div class="beta-detail-summary-bar">
                <div class="beta-detail-box">
                    <span class="beta-detail-box-title">Información de la Clase · ${esc(cls.name)}</span>
                    <div class="beta-dates-row">
                        <div><span>Inicio:</span> <strong>${esc(cls.startDate || "-")}</strong></div>
                        <div><span>Término:</span> <strong>${esc(cls.endDate || "-")}</strong></div>
                    </div>
                    <div class="beta-progress-track" style="margin-top: 4px; background: rgba(255,255,255,0.12);">
                        <div class="beta-progress-fill tier-${esc(cls.tier)}" style="width: ${Math.min(100, Math.max(0, cls.progress))}%"></div>
                    </div>
                </div>

                <div class="beta-detail-box">
                    <span class="beta-detail-box-title">Recepción de Material</span>
                    <div class="beta-reception-grid">
                        <div class="beta-rec-item">
                            <span>Pedido</span>
                            <strong>${esc(cls.order)}</strong>
                        </div>
                        <div class="beta-rec-item">
                            <span>+ Consig.</span>
                            <strong>${esc(cls.pieces)}</strong>
                        </div>
                        <div class="beta-rec-item">
                            <span>Entregadas</span>
                            <strong class="text-emerald">${esc(cls.entregadas)}</strong>
                        </div>
                        <div class="beta-rec-item">
                            <span>Completadas</span>
                            <strong class="text-sky">${esc(cls.completedPieces)}</strong>
                        </div>
                    </div>
                </div>

                <div class="beta-finish-readonly-box">
                    <button type="button" class="btns blue" disabled title="Deshabilitado en propuesta Beta de solo lectura">
                        Finalizar pedido
                    </button>
                    <small>Deshabilitado en Beta (solo lectura)</small>
                </div>
            </div>
        `;

        const checklistsHtml = cls.checklists && cls.checklists.visible
            ? renderCompactChecklists(cls.checklists)
            : "";

        const processesHtml = renderProcessesGrid(cls);

        els.detailBody.innerHTML = summaryBarHtml + checklistsHtml + processesHtml;
        els.detailBody.scrollTop = 0;
    }

    function renderCompactChecklists(chk) {
        const cards = [];

        // 1) Fundición / Levantamiento
        if (chk.fundicion && chk.fundicion.pasos) {
            const fases = Object.values(chk.fundicion.pasos);
            const doneCount = fases.filter((f) => String(f.estado).toLowerCase() === "completado").length;
            const badgeRepro = chk.fundicion.isBadgeVisible ? ` · ${chk.fundicion.badgeText}` : "";
            const stepsHtml = fases
                .map((fase) => {
                    const st = String(fase.estado || "").toLowerCase();
                    const dotClass = st === "completado" ? "done" : (st === "revisando" || st === "en espera" ? "working" : "pending");
                    const subHtml = Array.isArray(fase.subPasos) && fase.subPasos.length
                        ? `<div class="beta-chk-substeps">${fase.subPasos.map((sp) => `<div>• ${esc(sp.label)} <em>(${esc(sp.estado)})</em></div>`).join("")}</div>`
                        : "";
                    return `
                        <div>
                            <div class="beta-chk-step">
                                <span class="beta-chk-dot ${dotClass}"></span>
                                <span><strong>${esc(fase.label)}</strong> — ${esc(fase.estado)}</span>
                            </div>
                            ${subHtml}
                        </div>
                    `;
                })
                .join("");

            cards.push(`
                <div class="beta-chk-accordion" data-accordion>
                    <button type="button" class="beta-chk-trigger" data-accordion-trigger>
                        <div class="beta-chk-head-left">
                            <span class="beta-chk-name">Levantamiento / Fundición</span>
                            <span class="beta-chk-summary">${doneCount}/${fases.length} fases completadas${esc(badgeRepro)}</span>
                        </div>
                        <span class="beta-chk-caret">▼</span>
                    </button>
                    <div class="beta-chk-content" hidden>${stepsHtml}</div>
                </div>
            `);
        } else {
            cards.push(`
                <div class="beta-chk-accordion">
                    <button type="button" class="beta-chk-trigger" disabled>
                        <div class="beta-chk-head-left">
                            <span class="beta-chk-name">Levantamiento / Fundición</span>
                            <span class="beta-chk-summary" style="color:#94a3b8;">No aplica / Sin registro</span>
                        </div>
                    </button>
                </div>
            `);
        }

        // 2) Tratamiento Térmico (oculto si el servidor retornó null por perfil 5)
        if (chk.termico) {
            const t = chk.termico;
            cards.push(`
                <div class="beta-chk-accordion" data-accordion>
                    <button type="button" class="beta-chk-trigger" data-accordion-trigger>
                        <div class="beta-chk-head-left">
                            <span class="beta-chk-name">Tratamiento Térmico</span>
                            <span class="beta-chk-summary">${esc(t.tratadas)} / ${esc(t.pieces)} pzas (${fmtPct(t.percent)})</span>
                        </div>
                        <span class="beta-chk-caret">▼</span>
                    </button>
                    <div class="beta-chk-content" hidden>
                        <div class="beta-chk-step">
                            <span class="beta-chk-dot ${t.percent >= 100 ? "done" : (t.tratadas > 0 ? "working" : "pending")}"></span>
                            <span>Piezas con tratamiento térmico registrado: <strong>${esc(t.tratadas)}</strong> de <strong>${esc(t.pieces)}</strong></span>
                        </div>
                        <div class="beta-termico-bar-wrap">
                            <div class="beta-termico-bar-fill" style="width:${Math.min(100, t.percent)}%"></div>
                        </div>
                    </div>
                </div>
            `);
        }

        // 3) Planeación (Dibujos y Cotas)
        if (chk.planeacion && Object.keys(chk.planeacion).length > 0) {
            const pasos = Object.values(chk.planeacion);
            const doneCount = pasos.filter((p) => p.estado === "completado" || p.estado === "no_aplica").length;
            const stepsHtml = pasos
                .map((p) => {
                    const dotClass = p.estado === "completado" || p.estado === "no_aplica"
                        ? "done"
                        : (p.estado === "pendiente" ? "working" : "pending");
                    return `
                        <div class="beta-chk-step">
                            <span class="beta-chk-dot ${dotClass}"></span>
                            <span>${esc(p.label)}</span>
                        </div>
                    `;
                })
                .join("");

            cards.push(`
                <div class="beta-chk-accordion" data-accordion>
                    <button type="button" class="beta-chk-trigger" data-accordion-trigger>
                        <div class="beta-chk-head-left">
                            <span class="beta-chk-name">Planeación (Dibujos y Cotas)</span>
                            <span class="beta-chk-summary">${doneCount}/${pasos.length} etapas listas</span>
                        </div>
                        <span class="beta-chk-caret">▼</span>
                    </button>
                    <div class="beta-chk-content" hidden>${stepsHtml}</div>
                </div>
            `);
        } else {
            cards.push(`
                <div class="beta-chk-accordion">
                    <button type="button" class="beta-chk-trigger" disabled>
                        <div class="beta-chk-head-left">
                            <span class="beta-chk-name">Planeación (Dibujos y Cotas)</span>
                            <span class="beta-chk-summary" style="color:#94a3b8;">${state.status === "completed" ? "Orden finalizada" : "Sin datos"}</span>
                        </div>
                    </button>
                </div>
            `);
        }

        return `<div class="beta-checklists-strip">${cards.join("")}</div>`;
    }

    function renderProcessesGrid(cls) {
        const processes = Array.isArray(cls.processes) ? cls.processes : [];

        const procCardsHtml = processes
            .map((proc, idx) => {
                const isInactive = proc.good === 0 && proc.bad === 0;
                const isComplete = proc.goodPercent >= 100;
                const statusClass = isComplete ? "is-complete" : (proc.goodPercent > 0 ? "is-working" : (isInactive ? "is-inactive" : ""));
                const goodFillClass = proc.goodPercent >= 100 ? "good" : (proc.goodPercent >= 50 ? "good" : "good-mid");

                let cotasIcon = icons.sinCotas || "";
                let cotasTitle = "Falta registrar cotas";
                if (!proc.requiresCotas) {
                    cotasIcon = icons.aprobado || "";
                    cotasTitle = "No requiere cotas";
                } else if (proc.hasCotas) {
                    cotasIcon = icons.conCotas || "";
                    cotasTitle = "Cotas registradas correctamente";
                }

                const goodLabel = proc.good === 1 ? `${proc.goodPercent}% • 1 pieza` : `${proc.goodPercent}% • ${proc.good} piezas`;
                const badLabel = proc.bad === 1 ? `${proc.badPercent}% • 1 baja` : `${proc.badPercent}% • ${proc.bad} bajas`;

                return `
                    <div class="beta-proc-card ${statusClass}" data-proc-index="${idx}" title="Clic para ver detalle de bajas / piezas malas">
                        <div class="beta-proc-top">
                            <span class="beta-proc-step">${String(proc.step).padStart(2, "0")}</span>
                            ${cotasIcon ? `<img src="${esc(cotasIcon)}" alt="${esc(cotasTitle)}" title="${esc(cotasTitle)}" class="beta-proc-cotas">` : ""}
                        </div>
                        <div class="beta-proc-name">${esc(proc.name)}</div>
                        <div class="beta-proc-limit">Total disponible: <strong>${esc(proc.limitPieces)}</strong></div>

                        <div class="beta-proc-bar-wrap">
                            <div class="beta-proc-bar-fill ${goodFillClass}" style="width:${Math.min(100, proc.goodPercent)}%"></div>
                            <span class="beta-proc-bar-text">${esc(goodLabel)}</span>
                        </div>

                        <div class="beta-proc-bar-wrap">
                            <div class="beta-proc-bar-fill bad" style="width:${Math.min(100, proc.badPercent)}%"></div>
                            <span class="beta-proc-bar-text">${esc(badLabel)}</span>
                        </div>

                        ${proc.endDate ? `<div class="beta-proc-end">Último cierre: ${esc(proc.endDate)}</div>` : ""}
                    </div>
                `;
            })
            .join("");

        // Card PTA si aplica y tiene piezas registradas
        let ptaCardHtml = "";
        if (cls.pta && cls.pta.hasData) {
            const p = cls.pta;
            const total = p.totalJuegos || 1;
            const libPct = Math.min(100, Math.round((p.liberadas * 1000) / total) / 10);
            const sinPct = Math.min(100, Math.round((p.sinLiberar * 1000) / total) / 10);

            ptaCardHtml = `
                <div class="beta-proc-card beta-proc-card--pta" title="Resultados Soldadura PTA (Solo lectura)">
                    <div class="beta-proc-top">
                        <span class="beta-proc-step">PTA</span>
                        ${icons.aprobado ? `<img src="${esc(icons.aprobado)}" alt="PTA" class="beta-proc-cotas">` : ""}
                    </div>
                    <div class="beta-proc-name">Resultados Soldadura PTA</div>
                    <div class="beta-proc-limit">Terminadas: <strong>${esc(p.terminadas)}</strong> de ${esc(p.totalJuegos)} juegos</div>

                    <div class="beta-proc-bar-wrap">
                        <div class="beta-proc-bar-fill good" style="width:${libPct}%"></div>
                        <span class="beta-proc-bar-text">${libPct}% • ${esc(p.liberadas)} liberadas</span>
                    </div>

                    <div class="beta-proc-bar-wrap">
                        <div class="beta-proc-bar-fill pta-pending" style="width:${sinPct}%"></div>
                        <span class="beta-proc-bar-text">${sinPct}% • ${esc(p.sinLiberar)} sin liberar</span>
                    </div>
                </div>
            `;
        }

        return `
            <section>
                <div class="beta-processes-heading" style="margin-bottom: 10px;">
                    <h3>Secuencia de Procesos (${processes.length})</h3>
                    <span class="beta-processes-hint">Haz clic en cualquier proceso para inspeccionar piezas malas / bajas</span>
                </div>
                <div class="beta-processes-grid">
                    ${procCardsHtml}
                    ${ptaCardHtml}
                </div>
            </section>
        `;
    }

    // ── Sub-modal de Piezas Malas ───────────────────────────────────────────
    function openBadPiecesModal(proc) {
        els.badTitle.textContent = `Proceso: ${proc.name}`;
        const badPieces = Array.isArray(proc.badPieces) ? proc.badPieces : [];
        const isOpEquipo = proc.name === "Operacion Equipo";
        const headers = isOpEquipo
            ? ["Pieza", "Número de juego", "Operador", "Proceso", "Operación", "Error"]
            : ["Pieza", "Número de juego", "Operador", "Proceso", "Error"];

        let rowsHtml = "";
        if (!badPieces.length) {
            rowsHtml = `<tr><td colspan="${headers.length}" style="text-align:center; padding: 20px; color:#64748b;">No hay piezas malas registradas para este proceso.</td></tr>`;
        } else if (proc.name.includes("Soldadura PTA")) {
            const groups = {};
            badPieces.forEach((p) => {
                const k = p.setNumber || p.piece;
                if (!groups[k]) {
                    groups[k] = {
                        pieces: [],
                        setNumber: p.setNumber,
                        operator: p.operator,
                        process: p.process,
                        error: p.error,
                    };
                }
                groups[k].pieces.push(p.piece);
            });
            rowsHtml = Object.values(groups)
                .map((g) => `
                    <tr>
                        <td>${esc(g.pieces.join(", "))}</td>
                        <td>${esc(g.setNumber)}</td>
                        <td>${esc(g.operator)}</td>
                        <td>${esc(g.process)}</td>
                        <td>${esc(g.error)}</td>
                    </tr>
                `)
                .join("");
        } else {
            rowsHtml = badPieces
                .map((p) => `
                    <tr>
                        <td>${esc(p.piece)}</td>
                        <td>${esc(p.setNumber)}</td>
                        <td>${esc(p.operator)}</td>
                        <td>${esc(p.process)}</td>
                        ${isOpEquipo ? `<td>${esc(p.operation)}</td>` : ""}
                        <td>${esc(p.error)}</td>
                    </tr>
                `)
                .join("");
        }

        els.badTableContainer.innerHTML = `
            <table class="gis-table" style="width:100%;">
                <thead>
                    <tr>${headers.map((h) => `<th>${esc(h)}</th>`).join("")}</tr>
                </thead>
                <tbody>${rowsHtml}</tbody>
            </table>
        `;

        els.badOverlay.hidden = false;
    }

    function closeBadPiecesModal() {
        els.badOverlay.hidden = true;
    }

    function closeOtDetail() {
        state.activeDetail.open = false;
        els.detailOverlay.hidden = true;
        closeBadPiecesModal();
        document.body.style.overflow = "";
    }

    function navigateDetail(delta) {
        const idx = state.filteredItems.findIndex((x) => String(x.id) === String(state.activeDetail.otId));
        const nextIdx = idx + delta;
        if (nextIdx >= 0 && nextIdx < state.filteredItems.length) {
            openOtDetail(state.filteredItems[nextIdx].id, 0);
        }
    }

    // ── Event Listeners ─────────────────────────────────────────────────────

    // Switch En Progreso / Completadas
    els.switchBtns.forEach((btn) => {
        btn.addEventListener("click", () => {
            const nextStatus = btn.dataset.status;
            if (nextStatus === state.status) return;

            state.status = nextStatus;
            state.filters.kpi = "all";
            state.filters.tier = "";
            state.filters.sort = "priority";
            els.filterTier.value = "";
            els.sortBy.value = "priority";
            els.filterTierGroup.hidden = nextStatus === "completed";

            els.switchBtns.forEach((b) => {
                const active = b.dataset.status === nextStatus;
                b.classList.toggle("is-active", active);
                b.setAttribute("aria-selected", active ? "true" : "false");
            });

            els.kpiCards.forEach((k) => k.classList.toggle("is-active", k.dataset.kpiFilter === "all"));

            loadList(nextStatus);
        });
    });

    // KPIs Clicables con ordenamiento contextual inteligente
    const KPI_DEFAULT_SORT = {
        all: "priority",
        almost_done: "progress_desc",
        attention: "progress_asc",
    };

    els.kpiCards.forEach((card) => {
        card.addEventListener("click", () => {
            const filterKey = card.dataset.kpiFilter;
            const nextKpi = state.filters.kpi === filterKey ? "all" : filterKey;
            state.filters.kpi = nextKpi;

            const nextSort = KPI_DEFAULT_SORT[nextKpi] || "priority";
            state.filters.sort = nextSort;
            els.sortBy.value = nextSort;

            els.kpiCards.forEach((k) => k.classList.toggle("is-active", k.dataset.kpiFilter === state.filters.kpi));
            applyFiltersAndRender();
        });
    });

    // Buscador
    els.searchInput.addEventListener("input", () => {
        const val = els.searchInput.value;
        state.filters.search = val;
        els.searchClear.hidden = !val;

        if (state.status === "completed" && state.meta.completed.hasMoreHistory) {
            clearTimeout(state.searchServerTimer);
            state.searchServerTimer = setTimeout(() => {
                if (val.trim().length >= 2) {
                    loadList("completed", { force: true, search: val.trim() });
                } else if (val.trim() === "") {
                    applyFiltersAndRender();
                }
            }, 320);
        } else {
            applyFiltersAndRender();
        }
    });

    els.searchClear.addEventListener("click", () => {
        els.searchInput.value = "";
        state.filters.search = "";
        els.searchClear.hidden = true;
        applyFiltersAndRender();
        els.searchInput.focus();
    });

    // Filtros Selects
    els.filterClass.addEventListener("change", () => {
        state.filters.clase = els.filterClass.value;
        applyFiltersAndRender();
    });

    els.filterTier.addEventListener("change", () => {
        state.filters.tier = els.filterTier.value;
        applyFiltersAndRender();
    });

    els.sortBy.addEventListener("change", () => {
        state.filters.sort = els.sortBy.value;
        applyFiltersAndRender();
    });

    // Toggle Tarjetas / Lista
    els.viewBtns.forEach((btn) => {
        btn.addEventListener("click", () => {
            state.filters.viewMode = btn.dataset.view;
            els.viewBtns.forEach((b) => b.classList.toggle("is-active", b.dataset.view === state.filters.viewMode));
            els.cardsContainer.classList.toggle("is-list-mode", state.filters.viewMode === "list");
        });
    });

    // Restablecer filtros
    function resetAllFilters() {
        els.searchInput.value = "";
        els.searchClear.hidden = true;
        els.filterClass.value = "";
        els.filterTier.value = "";
        els.sortBy.value = "priority";
        state.filters.search = "";
        state.filters.clase = "";
        state.filters.tier = "";
        state.filters.sort = "priority";
        state.filters.kpi = "all";
        els.kpiCards.forEach((k) => k.classList.toggle("is-active", k.dataset.kpiFilter === "all"));
        applyFiltersAndRender();
    }

    els.btnResetFilters.addEventListener("click", resetAllFilters);
    els.btnEmptyReset.addEventListener("click", resetAllFilters);

    // Cargar más historial en Completadas
    els.btnLoadAllCompleted.addEventListener("click", () => {
        loadList("completed", { force: true, all: true });
    });

    // Actualizar datos
    els.btnRefresh.addEventListener("click", async () => {
        state.detailsCache.clear();
        await loadList(state.status, { force: true });
        notify("Datos actualizados correctamente.", "success");
    });

    // Event Delegation en el Grid de Tarjetas
    els.cardsContainer.addEventListener("click", (e) => {
        const classPill = e.target.closest(".beta-class-pill[data-open-ot]");
        if (classPill) {
            e.stopPropagation();
            openOtDetail(classPill.dataset.openOt, Number(classPill.dataset.classIndex || 0));
            return;
        }
        const card = e.target.closest(".beta-ot-card[data-ot-id]");
        if (card) {
            openOtDetail(card.dataset.otId, 0);
        }
    });

    els.cardsContainer.addEventListener("keydown", (e) => {
        if (e.key === "Enter" || e.key === " ") {
            const card = e.target.closest(".beta-ot-card[data-ot-id]");
            if (card) {
                e.preventDefault();
                openOtDetail(card.dataset.otId, 0);
            }
        }
    });

    // Event Delegation en Tabs y Cuerpo del Expediente
    els.detailClassTabs.addEventListener("click", (e) => {
        const tab = e.target.closest(".beta-class-tab[data-tab-index]");
        if (!tab || !state.activeDetail.data) return;
        renderDetailContent(state.activeDetail.data, Number(tab.dataset.tabIndex || 0));
    });

    els.detailBody.addEventListener("click", (e) => {
        // Acordeón de Checklists
        const accTrigger = e.target.closest("[data-accordion-trigger]");
        if (accTrigger) {
            const acc = accTrigger.closest("[data-accordion]");
            const content = acc?.querySelector(".beta-chk-content");
            if (acc && content) {
                const opening = content.hidden;
                content.hidden = !opening;
                acc.classList.toggle("is-open", opening);
            }
            return;
        }

        // Clic en tarjeta de proceso -> abrir sub-modal de piezas malas
        const procCard = e.target.closest(".beta-proc-card[data-proc-index]");
        if (procCard && state.activeDetail.data) {
            const cls = state.activeDetail.data.classes?.[state.activeDetail.selectedClassIndex];
            const proc = cls?.processes?.[Number(procCard.dataset.procIndex)];
            if (proc) {
                openBadPiecesModal(proc);
            }
        }
    });

    // Controles del Expediente y Sub-modal
    els.btnDetailClose.addEventListener("click", closeOtDetail);
    els.btnDetailPrev.addEventListener("click", () => navigateDetail(-1));
    els.btnDetailNext.addEventListener("click", () => navigateDetail(1));
    els.detailOverlay.addEventListener("click", (e) => {
        if (e.target === els.detailOverlay) closeOtDetail();
    });

    els.btnBadClose.addEventListener("click", closeBadPiecesModal);
    els.badOverlay.addEventListener("click", (e) => {
        if (e.target === els.badOverlay) closeBadPiecesModal();
    });

    document.addEventListener("keydown", (e) => {
        if (!els.badOverlay.hidden) {
            if (e.key === "Escape") closeBadPiecesModal();
            return;
        }
        if (state.activeDetail.open) {
            if (e.key === "Escape") closeOtDetail();
            else if (e.key === "ArrowLeft") navigateDetail(-1);
            else if (e.key === "ArrowRight") navigateDetail(1);
        }
    });

    // ── Carga inicial automática (respetando ?status=completed al volver) ───
    const urlStatus = new URLSearchParams(window.location.search).get("status");
    if (urlStatus === "completed") {
        state.status = "completed";
        els.filterTierGroup.hidden = true;
        els.switchBtns.forEach((b) => {
            const active = b.dataset.status === "completed";
            b.classList.toggle("is-active", active);
            b.setAttribute("aria-selected", active ? "true" : "false");
        });
    }
    loadList(state.status);
});
