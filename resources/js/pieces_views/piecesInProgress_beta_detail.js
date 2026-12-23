// ═══════════════════════════════════════════════════════════════════════════
// VISTA DEDICADA BETA: EXPEDIENTE DE ORDEN DE TRABAJO (SOLO LECTURA)
// Carga en paralelo procesos/checklists + documentación real con vista previa
// ═══════════════════════════════════════════════════════════════════════════

document.addEventListener("DOMContentLoaded", () => {
    const routes = window.routes || {};
    const cfg = window.betaDetailConfig || {};
    const icons = cfg.icons || {};

    const TIER_LABELS = {
        none: "Sin iniciar",
        low: "Inicio / Atención",
        mid: "En proceso",
        high: "Por concluir",
        complete: "Completada",
    };

    const DOC_GROUP_MAP = {
        maquinados: "maquinados",
        fundicion: "fundicion",
        preordenes: "fundicion",
        liberacion_modelo: "fundicion",
        rechazo_modelo: "fundicion",
        scar: "calidad",
        extras_fundicion: "fundicion",
        ayudas_fundicion: "fundicion",
        tratamientos_termicos: "almacen",
        remisiones: "almacen",
        certificados_fundicion: "almacen",
        r_interno_salidas: "calidad",
        volumetricos: "calidad",
        dimensionales: "calidad",
        piezas: "calidad",
        pta: "calidad",
        orden_trabajo: "otros",
        programas_cnc: "otros",
        programas_pta: "otros",
    };

    const DOC_GROUP_LABELS = {
        all: "Todos",
        maquinados: "Dibujos Maquinados",
        fundicion: "Fundición / Preórdenes",
        calidad: "Calidad / Reportes",
        almacen: "Térmico / Almacén",
        otros: "OT y Programas",
    };

    const INLINE_PREVIEW_EXTS = new Set(["pdf", "jpg", "jpeg", "png", "gif", "webp"]);

    const state = {
        detailData: null,
        selectedClassIndex: Number(cfg.initialClassIndex || 0),
        docsLoaded: false,
        allFiles: [], // flattened list of files with sectionKey, sectionTitle, groupKey
        docsFilter: {
            category: "all",
            onlyActiveClass: true,
            search: "",
        },
        openAccordions: {
            fundicion: true,
            termico: true,
            planeacion: true,
        },
    };

    const els = {
        heroCard: document.getElementById("bdetHeroCard"),
        overallCard: document.getElementById("bdetOverallCard"),
        overallTag: document.getElementById("bdetOverallTag"),
        overallPct: document.getElementById("bdetOverallPct"),
        overallBar: document.getElementById("bdetOverallBar"),
        overallFoot: document.getElementById("bdetOverallFoot"),
        tabsViewport: document.getElementById("bdetTabsViewport"),
        classTabs: document.getElementById("bdetClassTabs"),
        btnTabsLeft: document.getElementById("btnTabsScrollLeft"),
        btnTabsRight: document.getElementById("btnTabsScrollRight"),
        tabsQuickWrap: document.getElementById("bdetTabsQuickWrap"),
        classQuickSelect: document.getElementById("bdetClassQuickSelect"),
        classPanel: document.getElementById("bdetClassPanel"),

        btnJumpDocs: document.getElementById("btnBdetJumpDocs"),
        btnDocsLabel: document.getElementById("btnBdetDocsLabel"),
        btnRefresh: document.getElementById("btnBdetRefresh"),

        docsSection: document.getElementById("bdetDocumentsSection"),
        docsTotalBadge: document.getElementById("bdetDocsTotalBadge"),
        docsOnlyActiveClass: document.getElementById("bdetDocsOnlyActiveClass"),
        docsOnlyClassLabel: document.getElementById("bdetDocsOnlyClassLabel"),
        docsSearch: document.getElementById("bdetDocsSearch"),
        docsCategories: document.getElementById("bdetDocsCategories"),
        docsGrid: document.getElementById("bdetDocsGrid"),

        previewOverlay: document.getElementById("bdetPreviewOverlay"),
        previewCat: document.getElementById("bdetPreviewCat"),
        previewTitle: document.getElementById("bdetPreviewTitle"),
        previewExternal: document.getElementById("bdetPreviewExternal"),
        previewBody: document.getElementById("bdetPreviewBody"),
        btnPreviewClose: document.getElementById("btnBdetPreviewClose"),

        badOverlay: document.getElementById("bdetBadOverlay"),
        badTitle: document.getElementById("bdetBadTitle"),
        badTableWrap: document.getElementById("bdetBadTableWrap"),
        btnBadClose: document.getElementById("btnBdetBadClose"),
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
        const n = Number(val || 0);
        return Number.isInteger(n) ? `${n}%` : `${n.toFixed(1)}%`;
    }

    function notify(msg, type = "info") {
        if (typeof window.gisToast === "function") {
            window.gisToast(msg, type);
        }
    }

    function normalizeText(str) {
        return String(str || "")
            .normalize("NFD")
            .replace(/[\u0300-\u036f]/g, "")
            .replace(/^\d+\s*-\s*/, "")
            .replace(/\s+/g, " ")
            .trim()
            .toLowerCase();
    }

    function getFileExtension(name) {
        const clean = String(name || "").split("?")[0];
        const parts = clean.split(".");
        return parts.length > 1 ? parts.pop().toLowerCase() : "file";
    }

    function fileMatchesClass(file, activeClassName) {
        if (!activeClassName) return { exact: false, general: true };
        const fileClsRaw = String(file.class || "").trim();
        const fileNorm = normalizeText(fileClsRaw);
        const targetNorm = normalizeText(activeClassName);

        if (!fileNorm || fileNorm === "general" || fileNorm.includes("todas las clases")) {
            return { exact: false, general: true };
        }
        if (fileNorm === targetNorm || fileNorm.includes(targetNorm) || targetNorm.includes(fileNorm)) {
            return { exact: true, general: false };
        }
        return { exact: false, general: false };
    }

    function getActiveClass() {
        const classes = state.detailData?.classes || [];
        if (!classes.length) return null;
        const idx = Math.max(0, Math.min(state.selectedClassIndex, classes.length - 1));
        return classes[idx];
    }

    function getFilesForSections(sectionKeys, activeClassName) {
        const keySet = new Set(sectionKeys);
        const exact = [];
        const general = [];

        state.allFiles.forEach((f) => {
            if (!keySet.has(f.sectionKey) || !f.available || !f.url) return;
            const m = fileMatchesClass(f, activeClassName);
            if (m.exact) exact.push(f);
            else if (m.general) general.push(f);
        });

        return [...exact, ...general];
    }

    // ── Skeletons de Carga (sin spinners) ───────────────────────────────────
    function renderDetailSkeletons() {
        els.classTabs.innerHTML = Array.from({ length: 5 }, () => `<div class="bdet-sk-tab"></div>`).join("");
        if (els.tabsQuickWrap) els.tabsQuickWrap.hidden = true;

        const chkSk = Array.from({ length: 3 }, () => `
            <div class="bdet-panel-card bdet-sk-card">
                <div class="bdet-sk-line bdet-sk-w-60 bdet-sk-h-md"></div>
                <div class="bdet-sk-line bdet-sk-w-40"></div>
                <div class="bdet-sk-bar"></div>
                <div class="bdet-sk-bar"></div>
            </div>
        `).join("");

        const procSk = Array.from({ length: 8 }, () => `
            <div class="bdet-proc-card bdet-sk-card">
                <div class="bdet-sk-line bdet-sk-w-35"></div>
                <div class="bdet-sk-line bdet-sk-w-75 bdet-sk-h-md"></div>
                <div class="bdet-sk-line bdet-sk-w-50"></div>
                <div class="bdet-sk-bar"></div>
                <div class="bdet-sk-bar"></div>
            </div>
        `).join("");

        els.classPanel.innerHTML = `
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
            <div class="bdet-checklists-grid">${chkSk}</div>
            <div class="bdet-processes-grid">${procSk}</div>
        `;
    }

    function renderDocsSkeletons() {
        els.docsTotalBadge.textContent = "Cargando...";
        els.docsCategories.innerHTML = Array.from({ length: 5 }, () => `<div class="bdet-sk-pill"></div>`).join("");
        els.docsGrid.innerHTML = Array.from({ length: 6 }, () => `
            <div class="bdet-file-card bdet-sk-card">
                <div class="bdet-sk-line bdet-sk-w-75 bdet-sk-h-md"></div>
                <div class="bdet-sk-line bdet-sk-w-50"></div>
                <div class="bdet-sk-bar" style="height: 30px;"></div>
            </div>
        `).join("");
    }

    // ── Carga en Paralelo: Detalle OT + Documentos ──────────────────────────
    async function loadAllData(showToastOnDone = false) {
        if (showToastOnDone) {
            state.docsLoaded = false;
            renderDetailSkeletons();
            renderDocsSkeletons();
        }
        const detailPromise = loadOtDetail();
        const docsPromise = loadOtDocuments();
        await Promise.all([detailPromise, docsPromise]);
        if (showToastOnDone) {
            notify("Expediente y documentos actualizados.", "success");
        }
    }

    async function loadOtDetail() {
        try {
            const url = `${routes.betaDetailApi}?status=${encodeURIComponent(cfg.status || "in_progress")}`;
            const res = await fetch(url, {
                headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const data = await res.json();
            if (!data.success) throw new Error(data.message || "Error al cargar detalle");

            state.detailData = data;
            renderOverallCard(data);
            renderClassTabs(data.classes || []);
            renderActiveClassPanel();
            if (state.docsLoaded) {
                renderDocumentsSection();
            }
        } catch (err) {
            console.error("Error cargando detalle OT:", err);
            els.classPanel.innerHTML = `
                <div class="bdet-loader-box glass-panel-blue">
                    <span>No fue posible cargar el detalle de la OT ${esc(cfg.otId)}. Intenta presionar Actualizar.</span>
                </div>
            `;
            notify("Error al cargar el expediente de la OT.", "error");
        }
    }

    async function loadOtDocuments() {
        try {
            const res = await fetch(routes.betaDocumentsApi, {
                headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            const data = await res.json();
            const sections = Array.isArray(data.sections) ? data.sections : [];

            const flattened = [];
            let uid = 1;
            sections.forEach((sec) => {
                const files = Array.isArray(sec.files) ? sec.files : [];
                files.forEach((f) => {
                    if (!f.url || f.available === false) return;
                    const ext = getFileExtension(f.name);
                    flattened.push({
                        uid: uid++,
                        sectionKey: sec.key,
                        sectionTitle: sec.title,
                        groupKey: DOC_GROUP_MAP[sec.key] || "otros",
                        name: f.name || "Documento",
                        class: f.class || "General",
                        detail: f.detail || "",
                        url: f.url,
                        ext,
                        canPreview: INLINE_PREVIEW_EXTS.has(ext) || sec.key === "orden_trabajo" || sec.key === "piezas" || sec.key === "pta",
                        available: f.available !== false,
                    });
                });
            });

            state.allFiles = flattened;
            state.docsLoaded = true;

            els.btnDocsLabel.textContent = `Archivos (${flattened.length})`;
            els.docsTotalBadge.textContent = `${flattened.length} ${flattened.length === 1 ? "archivo disponible" : "archivos disponibles"}`;

            // Re-renderizar panel activo para inyectar los archivos dentro de los checklists
            if (state.detailData) {
                renderActiveClassPanel();
            }
            renderDocumentsSection();
        } catch (err) {
            console.error("Error cargando documentos OT:", err);
            state.docsLoaded = true;
            state.allFiles = [];
            els.docsTotalBadge.textContent = "Sin conexión documental";
            els.docsGrid.innerHTML = `<div class="bdet-docs-empty">No fue posible consultar los documentos de esta OT en este momento.</div>`;
        }
    }

    // ── Renderizado de Cabecera y Pestañas ──────────────────────────────────
    function renderOverallCard(data) {
        const ot = data.ot || {};
        const classes = data.classes || [];
        const tier = ot.tier || "none";

        els.overallCard.dataset.tier = tier;
        els.heroCard.dataset.tier = tier;
        els.overallPct.textContent = fmtPct(ot.overallProgress);
        els.overallTag.textContent = TIER_LABELS[tier] || "En proceso";
        els.overallBar.style.width = `${Math.min(100, Math.max(0, Number(ot.overallProgress || 0)))}%`;
        els.overallFoot.textContent = `${classes.length} ${classes.length === 1 ? "clase activa" : "clases activas"} en esta orden`;
    }

    function updateTabsScrollUI() {
        const bar = els.classTabs;
        if (!bar || !els.tabsViewport) return;
        const maxScroll = Math.max(0, bar.scrollWidth - bar.clientWidth);
        const left = bar.scrollLeft;
        const canLeft = left > 4;
        const canRight = left < maxScroll - 4;

        els.tabsViewport.classList.toggle("has-left", canLeft);
        els.tabsViewport.classList.toggle("has-right", canRight);
        if (els.btnTabsLeft) els.btnTabsLeft.disabled = !canLeft;
        if (els.btnTabsRight) els.btnTabsRight.disabled = !canRight;
    }

    function selectClassByIndex(newIndex) {
        const classes = state.detailData?.classes || [];
        if (!classes.length) return;
        const safeIdx = Math.max(0, Math.min(newIndex, classes.length - 1));
        state.selectedClassIndex = safeIdx;
        renderClassTabs(classes);
        renderActiveClassPanel();
        if (state.docsLoaded) {
            renderDocumentsSection();
        }
        try {
            const u = new URL(window.location.href);
            u.searchParams.set("clase", String(safeIdx));
            window.history.replaceState({}, "", u.toString());
        } catch (_) { /* noop */ }
    }

    function renderClassTabs(classes) {
        if (!classes.length) {
            els.classTabs.innerHTML = `<span class="bdet-tabs-loading">Sin clases registradas para este estado.</span>`;
            if (els.tabsQuickWrap) els.tabsQuickWrap.hidden = true;
            updateTabsScrollUI();
            return;
        }

        const safeIdx = Math.max(0, Math.min(state.selectedClassIndex, classes.length - 1));
        state.selectedClassIndex = safeIdx;

        els.classTabs.innerHTML = classes
            .map((cls, idx) => `
                <button type="button" class="bdet-class-tab ${idx === safeIdx ? "is-active" : ""}" data-tab-idx="${idx}" data-tier="${esc(cls.tier)}" role="tab" aria-selected="${idx === safeIdx}">
                    <span class="bdet-tab-dot"></span>
                    <span>${esc(cls.name)}</span>
                    <span class="bdet-tab-pct">${fmtPct(cls.progress)}</span>
                </button>
            `)
            .join("");

        // Selector rápido desplegable para saltar directo entre clases cuando hay varias
        if (els.tabsQuickWrap && els.classQuickSelect) {
            if (classes.length > 1) {
                els.classQuickSelect.innerHTML = classes
                    .map((cls, idx) => `<option value="${idx}" ${idx === safeIdx ? "selected" : ""}>${esc(cls.name)} (${fmtPct(cls.progress)})</option>`)
                    .join("");
                els.tabsQuickWrap.hidden = false;
            } else {
                els.tabsQuickWrap.hidden = true;
            }
        }

        // Centrar la pestaña activa y recalcular flechas de navegación
        requestAnimationFrame(() => {
            const activeTab = els.classTabs.querySelector(".bdet-class-tab.is-active");
            if (activeTab && typeof activeTab.scrollIntoView === "function") {
                activeTab.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "center" });
            }
            updateTabsScrollUI();
            setTimeout(updateTabsScrollUI, 260);
        });
    }

    // ── Renderizado del Panel de la Clase Seleccionada ──────────────────────
    function renderActiveClassPanel() {
        const cls = getActiveClass();
        if (!cls) {
            els.classPanel.innerHTML = `
                <div class="bdet-loader-box glass-panel-blue">
                    <span>Esta Orden de Trabajo no tiene clases visibles para mostrar.</span>
                </div>
            `;
            return;
        }

        els.docsOnlyClassLabel.textContent = `Mostrar solo archivos de "${cls.name}" (y generales de la OT)`;

        const summaryHtml = `
            <div class="bdet-summary-grid">
                <div class="bdet-panel-card bdet-panel-card--accent" data-tier="${esc(cls.tier)}">
                    <span class="bdet-panel-eyebrow">Información de la Clase</span>
                    <div class="bdet-class-head-row">
                        <span class="bdet-class-name-lg">${esc(cls.name)}</span>
                        <span class="bdet-class-pct-lg">${fmtPct(cls.progress)}</span>
                    </div>
                    <div class="bdet-progress-track">
                        <div class="bdet-progress-fill" style="width:${Math.min(100, Math.max(0, cls.progress))}%"></div>
                    </div>
                    <div class="bdet-dates-grid">
                        <span>Inicio: <strong>${esc(cls.startDate || "-")}</strong></span>
                        <span>Término: <strong>${esc(cls.endDate || "-")}</strong></span>
                    </div>
                </div>

                <div class="bdet-panel-card">
                    <span class="bdet-panel-eyebrow">Recepción de Material</span>
                    <div class="bdet-reception-grid">
                        <div class="bdet-rec-box">
                            <span>Pedido</span>
                            <strong>${esc(cls.order)}</strong>
                        </div>
                        <div class="bdet-rec-box">
                            <span>+ Consig.</span>
                            <strong>${esc(cls.pieces)}</strong>
                        </div>
                        <div class="bdet-rec-box">
                            <span>Entregadas</span>
                            <strong class="is-green">${esc(cls.entregadas)}</strong>
                        </div>
                        <div class="bdet-rec-box">
                            <span>Completadas</span>
                            <strong class="is-cyan">${esc(cls.completedPieces)}</strong>
                        </div>
                    </div>
                </div>

                <div class="bdet-readonly-finish">
                    ${cls.finalizada
                        ? `<span class="bdet-finished-pill">✓ Pedido finalizado</span>`
                        : `<button type="button" class="btns" data-finish-class="${esc(cls.name)}" title="Finalizar pedido de ${esc(cls.name)}">
                               Finalizar pedido
                           </button>
                           <small>Valida piezas completas antes de cerrar</small>`
                    }
                </div>
            </div>
        `;

        const checklistsHtml = cls.checklists && cls.checklists.visible
            ? renderChecklistsWithFiles(cls)
            : "";

        const processesHtml = renderProcessesSection(cls);

        els.classPanel.innerHTML = summaryHtml + checklistsHtml + processesHtml;
    }

    function renderInlineFileChips(files, emptyLabel = "") {
        if (!state.docsLoaded) {
            return `
                <div class="bdet-chk-inline-files">
                    <div class="bdet-sk-line bdet-sk-w-50"></div>
                    <div class="bdet-sk-bar" style="height: 32px;"></div>
                </div>
            `;
        }
        if (!files.length) {
            return emptyLabel
                ? `<div class="bdet-chk-inline-files"><span class="bdet-chk-inline-title" style="color:#94a3b8;">${esc(emptyLabel)}</span></div>`
                : "";
        }

        const chips = files
            .slice(0, 6)
            .map((f) => `
                <button type="button" class="bdet-inline-file-chip" data-open-file="${f.uid}" title="${esc(f.name)} — ${esc(f.sectionTitle)}">
                    <div class="bdet-inline-file-left">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#7ee8ff" stroke-width="2.2" style="flex-shrink:0;"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                        <div style="min-width:0;">
                            <div class="bdet-inline-file-name">${esc(f.name)}</div>
                            <span class="bdet-inline-file-cat">${esc(f.sectionTitle)}</span>
                        </div>
                    </div>
                    <span class="bdet-inline-file-cta">${f.canPreview ? "Ver →" : "Abrir ↗"}</span>
                </button>
            `)
            .join("");

        const moreNote = files.length > 6
            ? `<button type="button" class="bdet-inline-file-chip" data-jump-docs="1" style="justify-content:center; color:#7ee8ff; font-weight:800;">Ver los ${files.length} archivos en Documentación ↓</button>`
            : "";

        return `
            <div class="bdet-chk-inline-files">
                <span class="bdet-chk-inline-title">Archivos disponibles (${files.length})</span>
                <div class="bdet-inline-file-list">
                    ${chips}
                    ${moreNote}
                </div>
            </div>
        `;
    }

    function renderChecklistsWithFiles(cls) {
        const chk = cls.checklists;
        const fundicionFiles = getFilesForSections(
            ["fundicion", "preordenes", "liberacion_modelo", "rechazo_modelo", "scar", "extras_fundicion", "ayudas_fundicion"],
            cls.name
        );
        const termicoFiles = getFilesForSections(["tratamientos_termicos"], cls.name);
        const planeacionFiles = getFilesForSections(["maquinados"], cls.name);

        const cards = [];

        // 1) Levantamiento / Fundición
        if (chk.fundicion && chk.fundicion.pasos) {
            const fases = Object.values(chk.fundicion.pasos);
            const doneCount = fases.filter((f) => String(f.estado).toLowerCase() === "completado").length;
            const allDone = doneCount === fases.length && fases.length > 0;
            const badgeRepro = chk.fundicion.isBadgeVisible ? ` · ${chk.fundicion.badgeText}` : "";
            const isOpen = state.openAccordions.fundicion;

            const stepsHtml = fases
                .map((fase) => {
                    const st = String(fase.estado || "").toLowerCase();
                    const clsSt = st === "completado" ? "done" : (st === "revisando" || st === "en espera" ? "working" : "pending");
                    const subHtml = Array.isArray(fase.subPasos) && fase.subPasos.length
                        ? `<div class="bdet-substeps-list">${fase.subPasos.map((sp) => {
                            const spSt = String(sp.estado || "").toLowerCase();
                            const spCls = spSt === "completado" ? "done" : (spSt === "revisando" || spSt === "en espera" ? "working" : "");
                            const det = sp.detalle ? ` — ${esc(sp.detalle)}` : "";
                            return `<div class="bdet-substep-item"><span>• ${esc(sp.label)}${det}</span><span class="bdet-substep-state ${spCls}">${esc(sp.estado)}</span></div>`;
                        }).join("")}</div>`
                        : "";
                    return `
                        <div>
                            <div class="bdet-chk-step-row ${clsSt}">
                                <div class="bdet-chk-step-left">
                                    <span class="bdet-step-dot ${clsSt}"></span>
                                    <span>${esc(fase.label)}</span>
                                </div>
                                <span class="bdet-step-pill ${clsSt}">${esc(fase.estado)}</span>
                            </div>
                            ${subHtml}
                        </div>
                    `;
                })
                .join("");

            cards.push(`
                <div class="bdet-chk-card ${allDone ? "is-complete" : "is-working"} ${isOpen ? "is-open" : ""}" data-chk-key="fundicion">
                    <button type="button" class="bdet-chk-head" data-chk-toggle="fundicion">
                        <div class="bdet-chk-head-info">
                            <span class="bdet-chk-title">Levantamiento / Fundición</span>
                            <span class="bdet-chk-subtitle">${doneCount}/${fases.length} fases completadas${esc(badgeRepro)}</span>
                        </div>
                        <div class="bdet-chk-head-right">
                            ${fundicionFiles.length ? `<span class="bdet-chk-files-badge">${fundicionFiles.length} arch.</span>` : ""}
                            <span class="bdet-chk-caret">▼</span>
                        </div>
                    </button>
                    <div class="bdet-chk-body" ${isOpen ? "" : "hidden"}>
                        <div class="bdet-chk-steps">${stepsHtml}</div>
                        ${renderInlineFileChips(fundicionFiles)}
                    </div>
                </div>
            `);
        } else {
            const isOpen = state.openAccordions.fundicion && fundicionFiles.length > 0;
            cards.push(`
                <div class="bdet-chk-card ${isOpen ? "is-open" : ""}" data-chk-key="fundicion">
                    <button type="button" class="bdet-chk-head" data-chk-toggle="fundicion">
                        <div class="bdet-chk-head-info">
                            <span class="bdet-chk-title">Levantamiento / Fundición</span>
                            <span class="bdet-chk-subtitle" style="color:#94a3b8;">No aplica / Sin registro de levantamiento</span>
                        </div>
                        <div class="bdet-chk-head-right">
                            ${fundicionFiles.length ? `<span class="bdet-chk-files-badge">${fundicionFiles.length} arch.</span>` : ""}
                            ${fundicionFiles.length ? `<span class="bdet-chk-caret">▼</span>` : ""}
                        </div>
                    </button>
                    ${fundicionFiles.length ? `<div class="bdet-chk-body" ${isOpen ? "" : "hidden"}>${renderInlineFileChips(fundicionFiles)}</div>` : ""}
                </div>
            `);
        }

        // 2) Tratamiento Térmico
        if (chk.termico) {
            const t = chk.termico;
            const isOpen = state.openAccordions.termico;
            const stateCls = t.percent >= 100 ? "is-complete" : (t.tratadas > 0 ? "is-working" : "");
            cards.push(`
                <div class="bdet-chk-card ${stateCls} ${isOpen ? "is-open" : ""}" data-chk-key="termico">
                    <button type="button" class="bdet-chk-head" data-chk-toggle="termico">
                        <div class="bdet-chk-head-info">
                            <span class="bdet-chk-title">Tratamiento Térmico</span>
                            <span class="bdet-chk-subtitle">${esc(t.tratadas)} / ${esc(t.pieces)} pzas (${fmtPct(t.percent)})</span>
                        </div>
                        <div class="bdet-chk-head-right">
                            ${termicoFiles.length ? `<span class="bdet-chk-files-badge">${termicoFiles.length} arch.</span>` : ""}
                            <span class="bdet-chk-caret">▼</span>
                        </div>
                    </button>
                    <div class="bdet-chk-body" ${isOpen ? "" : "hidden"}>
                        <div class="bdet-chk-step-row ${t.percent >= 100 ? "done" : (t.tratadas > 0 ? "working" : "pending")}">
                            <div class="bdet-chk-step-left">
                                <span class="bdet-step-dot ${t.percent >= 100 ? "done" : (t.tratadas > 0 ? "working" : "pending")}"></span>
                                <span>Piezas tratadas: <strong>${esc(t.tratadas)}</strong> de ${esc(t.pieces)}</span>
                            </div>
                            <span class="bdet-step-pill ${t.percent >= 100 ? "done" : (t.tratadas > 0 ? "working" : "pending")}">${fmtPct(t.percent)}</span>
                        </div>
                        <div class="bdet-termico-bar">
                            <div class="bdet-termico-fill" style="width:${Math.min(100, t.percent)}%"></div>
                        </div>
                        ${renderInlineFileChips(termicoFiles, "Sin certificados de tratamiento térmico subidos")}
                    </div>
                </div>
            `);
        }

        // 3) Planeación (Dibujos y Cotas)
        if (chk.planeacion && Object.keys(chk.planeacion).length > 0) {
            const pasos = Object.values(chk.planeacion);
            const doneCount = pasos.filter((p) => p.estado === "completado" || p.estado === "no_aplica").length;
            const allDone = doneCount === pasos.length;
            const isOpen = state.openAccordions.planeacion;

            const stepsHtml = pasos
                .map((p) => {
                    const clsSt = (p.estado === "completado" || p.estado === "no_aplica")
                        ? "done"
                        : (p.estado === "pendiente" ? "working" : "pending");
                    const pillTxt = p.estado === "completado" ? "Completado" : (p.estado === "no_aplica" ? "N/A" : (p.estado === "pendiente" ? "Pendiente" : "Inactivo"));
                    return `
                        <div class="bdet-chk-step-row ${clsSt}">
                            <div class="bdet-chk-step-left">
                                <span class="bdet-step-dot ${clsSt}"></span>
                                <span>${esc(p.label)}</span>
                            </div>
                            <span class="bdet-step-pill ${clsSt}">${esc(pillTxt)}</span>
                        </div>
                    `;
                })
                .join("");

            cards.push(`
                <div class="bdet-chk-card ${allDone ? "is-complete" : "is-working"} ${isOpen ? "is-open" : ""}" data-chk-key="planeacion">
                    <button type="button" class="bdet-chk-head" data-chk-toggle="planeacion">
                        <div class="bdet-chk-head-info">
                            <span class="bdet-chk-title">Planeación (Dibujos y Cotas)</span>
                            <span class="bdet-chk-subtitle">${doneCount}/${pasos.length} etapas listas</span>
                        </div>
                        <div class="bdet-chk-head-right">
                            ${planeacionFiles.length ? `<span class="bdet-chk-files-badge">${planeacionFiles.length} planos</span>` : ""}
                            <span class="bdet-chk-caret">▼</span>
                        </div>
                    </button>
                    <div class="bdet-chk-body" ${isOpen ? "" : "hidden"}>
                        <div class="bdet-chk-steps">${stepsHtml}</div>
                        ${renderInlineFileChips(planeacionFiles, "Sin dibujos de maquinados subidos para esta clase")}
                    </div>
                </div>
            `);
        } else {
            const isOpen = state.openAccordions.planeacion && planeacionFiles.length > 0;
            cards.push(`
                <div class="bdet-chk-card ${isOpen ? "is-open" : ""}" data-chk-key="planeacion">
                    <button type="button" class="bdet-chk-head" data-chk-toggle="planeacion">
                        <div class="bdet-chk-head-info">
                            <span class="bdet-chk-title">Planeación (Dibujos y Cotas)</span>
                            <span class="bdet-chk-subtitle" style="color:#94a3b8;">${cfg.status === "completed" ? "Orden finalizada" : "Sin datos de planeación"}</span>
                        </div>
                        <div class="bdet-chk-head-right">
                            ${planeacionFiles.length ? `<span class="bdet-chk-files-badge">${planeacionFiles.length} planos</span>` : ""}
                            ${planeacionFiles.length ? `<span class="bdet-chk-caret">▼</span>` : ""}
                        </div>
                    </button>
                    ${planeacionFiles.length ? `<div class="bdet-chk-body" ${isOpen ? "" : "hidden"}>${renderInlineFileChips(planeacionFiles)}</div>` : ""}
                </div>
            `);
        }

        return `<div class="bdet-checklists-grid">${cards.join("")}</div>`;
    }

    function renderProcessesSection(cls) {
        const processes = Array.isArray(cls.processes) ? cls.processes : [];

        const procCardsHtml = processes
            .map((proc, idx) => {
                const isInactive = proc.good === 0 && proc.bad === 0;
                const isComplete = proc.goodPercent >= 100;
                const statusClass = isComplete ? "is-complete" : (proc.goodPercent > 0 ? "is-working" : (isInactive ? "is-inactive" : ""));
                const goodFillClass = proc.goodPercent >= 50 ? "good" : "good-mid";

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
                    <article class="bdet-proc-card ${statusClass}" data-proc-idx="${idx}" title="Clic para inspeccionar bajas / piezas malas">
                        <div class="bdet-proc-top">
                            <span class="bdet-proc-step">${String(proc.step).padStart(2, "0")}</span>
                            ${cotasIcon ? `<img src="${esc(cotasIcon)}" alt="${esc(cotasTitle)}" title="${esc(cotasTitle)}" class="bdet-proc-cotas">` : ""}
                        </div>
                        <div class="bdet-proc-name">${esc(proc.name)}</div>
                        <div class="bdet-proc-limit">Total disponible: <strong>${esc(proc.limitPieces)}</strong></div>

                        <div class="bdet-proc-bar">
                            <div class="bdet-proc-fill ${goodFillClass}" style="width:${Math.min(100, proc.goodPercent)}%"></div>
                            <span class="bdet-proc-bar-lbl">${esc(goodLabel)}</span>
                        </div>

                        <div class="bdet-proc-bar">
                            <div class="bdet-proc-fill bad" style="width:${Math.min(100, proc.badPercent)}%"></div>
                            <span class="bdet-proc-bar-lbl">${esc(badLabel)}</span>
                        </div>

                        ${proc.endDate ? `<div class="bdet-proc-end">Último cierre: ${esc(proc.endDate)}</div>` : ""}
                    </article>
                `;
            })
            .join("");

        let ptaHtml = "";
        if (cls.pta && cls.pta.hasData) {
            const p = cls.pta;
            const total = p.totalJuegos || 1;
            const libPct = Math.min(100, Math.round((p.liberadas * 1000) / total) / 10);
            const sinPct = Math.min(100, Math.round((p.sinLiberar * 1000) / total) / 10);
            const ptaUrl = `${routes.ptaResultsBase || (window.baseUrl + "/admin/pta/results")}/${encodeURIComponent(cfg.otId)}?clase_id=${encodeURIComponent(cls.id)}`;
            ptaHtml = `
                <article class="bdet-proc-card bdet-proc-card--pta" data-pta-url="${esc(ptaUrl)}" title="Clic para abrir resultados detallados de Soldadura PTA">
                    <div class="bdet-proc-top">
                        <span class="bdet-proc-step">PTA</span>
                        ${icons.aprobado ? `<img src="${esc(icons.aprobado)}" alt="PTA" class="bdet-proc-cotas">` : ""}
                    </div>
                    <div class="bdet-proc-name">Resultados Soldadura PTA</div>
                    <div class="bdet-proc-limit">Terminadas: <strong>${esc(p.terminadas)}</strong> de ${esc(p.totalJuegos)} juegos</div>
                    <div class="bdet-proc-bar">
                        <div class="bdet-proc-fill good" style="width:${libPct}%"></div>
                        <span class="bdet-proc-bar-lbl">${libPct}% • ${esc(p.liberadas)} liberadas</span>
                    </div>
                    <div class="bdet-proc-bar">
                        <div class="bdet-proc-fill pta-pending" style="width:${sinPct}%"></div>
                        <span class="bdet-proc-bar-lbl">${sinPct}% • ${esc(p.sinLiberar)} sin liberar</span>
                    </div>
                </article>
            `;
        }

        return `
            <div style="display:flex; flex-direction:column; gap:10px;">
                <div class="bdet-section-header">
                    <h2>Secuencia de Procesos (${processes.length})</h2>
                    <span class="bdet-section-hint">Haz clic en cualquier proceso para ver detalle de bajas / piezas malas</span>
                </div>
                <div class="bdet-processes-grid">
                    ${procCardsHtml}
                    ${ptaHtml}
                </div>
            </div>
        `;
    }

    // ── Sección Completa de Documentación y Archivos ────────────────────────
    function renderDocumentsSection() {
        const activeCls = getActiveClass();
        const activeClassName = activeCls?.name || "";
        const q = state.docsFilter.search.toLowerCase().trim();

        // Filtrar base por clase si el checkbox está activo
        const baseFiles = state.allFiles.filter((f) => {
            if (!state.docsFilter.onlyActiveClass || !activeClassName) return true;
            const m = fileMatchesClass(f, activeClassName);
            return m.exact || m.general;
        });

        // Contar por categoría
        const counts = { all: baseFiles.length, maquinados: 0, fundicion: 0, calidad: 0, almacen: 0, otros: 0 };
        baseFiles.forEach((f) => {
            counts[f.groupKey] = (counts[f.groupKey] || 0) + 1;
        });

        els.docsCategories.innerHTML = Object.entries(DOC_GROUP_LABELS)
            .map(([key, label]) => `
                <button type="button" class="bdet-doc-cat-btn ${state.docsFilter.category === key ? "is-active" : ""}" data-doc-cat="${key}">
                    <span>${esc(label)}</span>
                    <span class="bdet-doc-cat-cnt">${counts[key] || 0}</span>
                </button>
            `)
            .join("");

        let visible = baseFiles.filter((f) => {
            if (state.docsFilter.category !== "all" && f.groupKey !== state.docsFilter.category) return false;
            if (q) {
                const hay = `${f.name} ${f.sectionTitle} ${f.class} ${f.detail}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        // Ordenar poniendo primero los archivos que coinciden exactamente con la clase actual
        visible = [...visible].sort((a, b) => {
            const ma = fileMatchesClass(a, activeClassName).exact ? 0 : 1;
            const mb = fileMatchesClass(b, activeClassName).exact ? 0 : 1;
            return ma - mb || a.sectionTitle.localeCompare(b.sectionTitle, "es") || a.name.localeCompare(b.name, "es");
        });

        if (!visible.length) {
            els.docsGrid.innerHTML = `
                <div class="bdet-docs-empty">
                    No se encontraron archivos con los filtros actuales. ${state.docsFilter.onlyActiveClass ? "Prueba desactivar el filtro de clase actual para ver toda la documentación de la OT." : ""}
                </div>
            `;
            return;
        }

        els.docsGrid.innerHTML = visible
            .map((f) => {
                const m = fileMatchesClass(f, activeClassName);
                const extClass = ["jpg", "jpeg", "png", "gif", "webp"].includes(f.ext)
                    ? "is-img"
                    : (f.ext === "dwg" || f.ext === "nc" ? "is-cad" : "");

                return `
                    <article class="bdet-file-card ${m.exact ? "is-class-match" : ""}">
                        <div class="bdet-file-top">
                            <span class="bdet-file-ext ${extClass}">${esc(f.ext.slice(0, 4))}</span>
                            <div class="bdet-file-meta">
                                <span class="bdet-file-name" title="${esc(f.name)}">${esc(f.name)}</span>
                                <div class="bdet-file-tags">
                                    <span class="bdet-file-tag is-section">${esc(f.sectionTitle)}</span>
                                    <span class="bdet-file-tag ${m.exact ? "is-match" : ""}">${esc(f.class)}</span>
                                </div>
                            </div>
                        </div>
                        <div class="bdet-file-actions">
                            ${f.canPreview
                                ? `<button type="button" class="bdet-file-btn" data-open-file="${f.uid}">Vista previa</button>`
                                : `<a href="${esc(f.url)}" target="_blank" rel="noopener noreferrer" class="bdet-file-btn">Descargar / Abrir</a>`
                            }
                            <a href="${esc(f.url)}" target="_blank" rel="noopener noreferrer" class="bdet-file-btn bdet-file-btn--ghost" title="Abrir en nueva pestaña">↗</a>
                        </div>
                    </article>
                `;
            })
            .join("");
    }

    // ── Visor Integrado de PDFs e Imágenes ──────────────────────────────────
    function openFilePreview(uid) {
        const file = state.allFiles.find((f) => f.uid === Number(uid));
        if (!file) return;

        if (!file.canPreview) {
            window.open(file.url, "_blank", "noopener,noreferrer");
            return;
        }

        els.previewCat.textContent = `${file.sectionTitle} · ${file.class}`;
        els.previewTitle.textContent = file.name;
        els.previewExternal.href = file.url;

        const isImg = ["jpg", "jpeg", "png", "gif", "webp"].includes(file.ext);
        if (isImg) {
            els.previewBody.innerHTML = `<img src="${esc(file.url)}" alt="${esc(file.name)}" class="bdet-preview-img">`;
        } else {
            els.previewBody.innerHTML = `<iframe src="${esc(file.url)}" title="${esc(file.name)}" class="bdet-preview-iframe"></iframe>`;
        }

        els.previewOverlay.hidden = false;
        document.body.style.overflow = "hidden";
    }

    function closeFilePreview() {
        els.previewOverlay.hidden = true;
        els.previewBody.innerHTML = "";
        if (els.badOverlay.hidden) {
            document.body.style.overflow = "";
        }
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
                    groups[k] = { pieces: [], setNumber: p.setNumber, operator: p.operator, process: p.process, error: p.error };
                }
                groups[k].pieces.push(p.piece);
            });
            rowsHtml = Object.values(groups)
                .map((g) => `<tr><td>${esc(g.pieces.join(", "))}</td><td>${esc(g.setNumber)}</td><td>${esc(g.operator)}</td><td>${esc(g.process)}</td><td>${esc(g.error)}</td></tr>`)
                .join("");
        } else {
            rowsHtml = badPieces
                .map((p) => `<tr><td>${esc(p.piece)}</td><td>${esc(p.setNumber)}</td><td>${esc(p.operator)}</td><td>${esc(p.process)}</td>${isOpEquipo ? `<td>${esc(p.operation)}</td>` : ""}<td>${esc(p.error)}</td></tr>`)
                .join("");
        }

        els.badTableWrap.innerHTML = `
            <table class="gis-table" style="width:100%;">
                <thead><tr>${headers.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead>
                <tbody>${rowsHtml}</tbody>
            </table>
        `;

        els.badOverlay.hidden = false;
        document.body.style.overflow = "hidden";
    }

    function closeBadModal() {
        els.badOverlay.hidden = true;
        if (els.previewOverlay.hidden) {
            document.body.style.overflow = "";
        }
    }

    // ── Event Listeners ─────────────────────────────────────────────────────
    els.classTabs.addEventListener("click", (e) => {
        const tab = e.target.closest(".bdet-class-tab[data-tab-idx]");
        if (!tab || !state.detailData) return;
        selectClassByIndex(Number(tab.dataset.tabIdx || 0));
    });

    // Navegación fluida en barra de clases: flechas, rueda del mouse y selector rápido
    if (els.btnTabsLeft) {
        els.btnTabsLeft.addEventListener("click", () => {
            els.classTabs.scrollBy({ left: -280, behavior: "smooth" });
        });
    }
    if (els.btnTabsRight) {
        els.btnTabsRight.addEventListener("click", () => {
            els.classTabs.scrollBy({ left: 280, behavior: "smooth" });
        });
    }
    els.classTabs.addEventListener("scroll", updateTabsScrollUI, { passive: true });
    els.classTabs.addEventListener("wheel", (e) => {
        if (Math.abs(e.deltaY) > Math.abs(e.deltaX) && els.classTabs.scrollWidth > els.classTabs.clientWidth) {
            e.preventDefault();
            els.classTabs.scrollLeft += e.deltaY;
        }
    }, { passive: false });
    window.addEventListener("resize", updateTabsScrollUI);

    if (els.classQuickSelect) {
        els.classQuickSelect.addEventListener("change", () => {
            selectClassByIndex(Number(els.classQuickSelect.value || 0));
        });
    }

    // ── Finalizar Pedido (Acción Oficial con Fricción Positiva) ─────────────
    async function handleFinishOrder(btn, className) {
        if (!btn || btn.dataset.loading === "true") return;

        if (typeof window.gisConfirm === "function") {
            const confirmResult = await window.gisConfirm({
                title: `¿Finalizar pedido de ${className}?`,
                text: "La clase se marcará como terminada y se retirará del progreso de producción. Solo se finalizará si todas las piezas requeridas están completas en todos sus procesos.",
                confirmButtonText: "Finalizar pedido",
                confirmButtonColor: "#033966",
                cancelButtonText: "Cancelar",
            });
            if (!confirmResult.isConfirmed) return;
        }

        btn.dataset.loading = "true";
        const originalText = btn.textContent;
        btn.textContent = "Procesando...";
        btn.disabled = true;

        try {
            const base = routes.finishOrderBase || `${window.baseUrl || ""}/finishOrder`;
            const url = `${base}/${encodeURIComponent(cfg.otId)}/${encodeURIComponent(className)}`;
            const response = await fetch(url, {
                headers: {
                    Accept: "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });

            const data = await response.json().catch(() => ({}));
            const isError = !response.ok || data.status === "error" || (Array.isArray(data) && data[0] === "error");
            const mensaje = data.message
                || (Array.isArray(data) ? data[1] : null)
                || (isError ? "No se pudo finalizar el pedido debido a un error en el servidor." : "Se ha finalizado el pedido correctamente.");

            if (typeof window.gisAlert === "function") {
                await window.gisAlert({
                    title: isError ? "Completar piezas requeridas" : "Pedido finalizado",
                    text: mensaje,
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#033966",
                });
            }

            if (!isError) {
                const remainingClasses = (state.detailData?.classes || []).filter((c) => c.name !== className && !c.finalizada);
                if (remainingClasses.length === 0 && routes.betaIndex) {
                    window.location.href = routes.betaIndex;
                } else {
                    await loadAllData(false);
                }
            }
        } catch (err) {
            console.error("Error al finalizar pedido:", err);
            if (typeof window.gisAlert === "function") {
                await window.gisAlert({
                    title: "Error de comunicación",
                    text: "No fue posible conectar con el servidor para finalizar el pedido.",
                    confirmButtonText: "Entendido",
                    confirmButtonColor: "#033966",
                });
            }
        } finally {
            btn.textContent = originalText;
            btn.disabled = false;
            delete btn.dataset.loading;
        }
    }

    els.classPanel.addEventListener("click", (e) => {
        const finishBtn = e.target.closest("[data-finish-class]");
        if (finishBtn) {
            handleFinishOrder(finishBtn, finishBtn.dataset.finishClass);
            return;
        }

        const ptaCard = e.target.closest(".bdet-proc-card--pta[data-pta-url]");
        if (ptaCard) {
            window.location.href = ptaCard.dataset.ptaUrl;
            return;
        }

        const fileBtn = e.target.closest("[data-open-file]");
        if (fileBtn) {
            openFilePreview(fileBtn.dataset.openFile);
            return;
        }

        const jumpDocs = e.target.closest("[data-jump-docs]");
        if (jumpDocs) {
            els.docsSection.scrollIntoView({ behavior: "smooth", block: "start" });
            return;
        }

        const chkToggle = e.target.closest("[data-chk-toggle]");
        if (chkToggle) {
            const key = chkToggle.dataset.chkToggle;
            const card = chkToggle.closest(".bdet-chk-card");
            const body = card?.querySelector(".bdet-chk-body");
            if (card && body) {
                const opening = body.hidden;
                body.hidden = !opening;
                card.classList.toggle("is-open", opening);
                state.openAccordions[key] = opening;
            }
            return;
        }

        const procCard = e.target.closest(".bdet-proc-card[data-proc-idx]");
        if (procCard) {
            const cls = getActiveClass();
            const proc = cls?.processes?.[Number(procCard.dataset.procIdx)];
            if (proc) openBadPiecesModal(proc);
        }
    });

    els.docsCategories.addEventListener("click", (e) => {
        const btn = e.target.closest(".bdet-doc-cat-btn[data-doc-cat]");
        if (!btn) return;
        state.docsFilter.category = btn.dataset.docCat;
        renderDocumentsSection();
    });

    els.docsGrid.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-open-file]");
        if (btn) openFilePreview(btn.dataset.openFile);
    });

    els.docsOnlyActiveClass.addEventListener("change", () => {
        state.docsFilter.onlyActiveClass = els.docsOnlyActiveClass.checked;
        renderDocumentsSection();
    });

    els.docsSearch.addEventListener("input", () => {
        state.docsFilter.search = els.docsSearch.value;
        renderDocumentsSection();
    });

    els.btnJumpDocs.addEventListener("click", () => {
        els.docsSection.scrollIntoView({ behavior: "smooth", block: "start" });
    });

    els.btnRefresh.addEventListener("click", () => loadAllData(true));

    els.btnPreviewClose.addEventListener("click", closeFilePreview);
    els.previewOverlay.addEventListener("click", (e) => {
        if (e.target === els.previewOverlay) closeFilePreview();
    });

    els.btnBadClose.addEventListener("click", closeBadModal);
    els.badOverlay.addEventListener("click", (e) => {
        if (e.target === els.badOverlay) closeBadModal();
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            if (!els.previewOverlay.hidden) closeFilePreview();
            else if (!els.badOverlay.hidden) closeBadModal();
        }
    });

    // Arranque inicial en paralelo
    loadAllData(false);
});
