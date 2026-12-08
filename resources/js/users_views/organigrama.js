document.addEventListener("DOMContentLoaded", function () {
    const searchInput = document.getElementById("org-search-input");
    const plantaBtns = document.querySelectorAll(".planta-filter-btn");
    const turnoSelect = document.getElementById("org-turno-filter");
    const userCards = document.querySelectorAll(".org-node:not(.org-node-placeholder)");

    const canvas = document.getElementById("org-canvas");
    const zoomStage = document.getElementById("org-zoom-stage");
    const treeRoot = document.getElementById("org-tree-root");
    const emptyFilterMsg = document.getElementById("org-empty-filter-msg");
    const emptyTitleEl = document.getElementById("empty-filter-title");
    const emptyDetailsEl = document.getElementById("empty-filter-details");
    const btnResetEmpty = document.getElementById("btn-reset-empty-filters");

    const btnZoomIn = document.getElementById("btn-zoom-in");
    const btnZoomOut = document.getElementById("btn-zoom-out");
    const btnZoomReset = document.getElementById("btn-zoom-reset");
    const btnZoomFit = document.getElementById("btn-zoom-fit");
    const btnExportPdf = document.getElementById("btn-export-pdf");

    const masterWrapper = document.querySelector(".org-master-wrapper");
    const btnExpandAll = document.getElementById("btn-org-expand-all");
    const btnSummary = document.getElementById("btn-org-summary");
    const btnDensity = document.getElementById("btn-org-density");

    const tierDirectores = document.getElementById("org-tier-directores");
    const tierGerentes = document.getElementById("org-tier-gerentes");
    const areaBranches = Array.from(document.querySelectorAll("li.org-area-branch.has-children"));
    const roleGroups = Array.from(document.querySelectorAll(".org-role-group"));
    const branchTitles = Array.from(document.querySelectorAll(".area-branch-title, .sub-role-branch-title"));
    const areaTitleEls = Array.from(document.querySelectorAll(".area-branch-title"));
    const subRoleCols = Array.from(document.querySelectorAll(".puesto-nodes-column"));
    const kpiActiveEl = document.getElementById("kpi-active-val");
    const kpiAreasEl = document.getElementById("kpi-areas-val");

    let currentPlanta = "todas";
    let currentTurno = "todos";
    let searchQuery = "";
    let currentZoom = 1;
    let isAutoFit = true;
    let hadActiveFilter = false;
    let searchDebounceTimer = null;
    let fitRafId = null;
    let autoFitDebounceTimer = null;

    // ── Despliegue / Contracción de Áreas y Puestos ──────────
    function syncAriaStates() {
        areaBranches.forEach((li) => {
            const trigger = li.querySelector(".area-branch-title");
            if (trigger) {
                trigger.setAttribute("aria-expanded", li.classList.contains("is-area-collapsed") ? "false" : "true");
            }
        });
        roleGroups.forEach((group) => {
            const trigger = group.querySelector(":scope > .sub-role-branch-title");
            if (trigger) {
                trigger.setAttribute("aria-expanded", group.classList.contains("is-group-collapsed") ? "false" : "true");
            }
        });

        const allExpanded = roleGroups.every((g) => !g.classList.contains("is-group-collapsed"))
            && areaBranches.every((a) => !a.classList.contains("is-area-collapsed"));
        const isSummary = roleGroups.length > 0
            && roleGroups.every((g) => g.classList.contains("is-group-collapsed"))
            && areaBranches.every((a) => !a.classList.contains("is-area-collapsed"));

        if (btnExpandAll) btnExpandAll.classList.toggle("active", allExpanded);
        if (btnSummary) btnSummary.classList.toggle("active", isSummary);
    }

    function setCollapsed(collapseGroups, collapseAreas) {
        roleGroups.forEach((group) => {
            group.classList.toggle("is-group-collapsed", collapseGroups);
        });
        areaBranches.forEach((li) => {
            li.classList.toggle("is-area-collapsed", collapseAreas);
        });
        syncAriaStates();
    }

    function updateBranchCounts() {
        branchTitles.forEach((titleEl) => {
            const container = titleEl.closest(".org-role-group, li.org-area-branch");
            if (!container) return;
            const scope = container.classList.contains("org-role-group")
                ? (container.querySelector(":scope > .puesto-nodes-column") || container)
                : container;
            const visibleNodes = scope.querySelectorAll(".org-node:not(.org-node-placeholder):not(.node-filtered-out)");

            const totalBadge = titleEl.querySelector(".org-count-total");
            if (totalBadge) {
                totalBadge.textContent = visibleNodes.length;
            }
        });
    }

    // Delegación de eventos para clic y teclado sobre títulos de área y puesto
    if (treeRoot) {
        treeRoot.addEventListener("click", (e) => {
            const trigger = e.target.closest(".org-collapsible-trigger");
            if (!trigger) return;

            if (trigger.classList.contains("sub-role-branch-title")) {
                const group = trigger.closest(".org-role-group");
                if (group) group.classList.toggle("is-group-collapsed");
            } else if (trigger.classList.contains("area-branch-title")) {
                const li = trigger.closest("li.org-area-branch");
                if (li) li.classList.toggle("is-area-collapsed");
            }

            syncAriaStates();
            if (isAutoFit) fitToScreen();
            else updateStageSize();
        });

        treeRoot.addEventListener("keydown", (e) => {
            if ((e.key === "Enter" || e.key === " ") && e.target.classList.contains("org-collapsible-trigger")) {
                e.preventDefault();
                e.target.click();
            }
        });
    }

    if (btnExpandAll) {
        btnExpandAll.addEventListener("click", () => {
            setCollapsed(false, false);
            if (isAutoFit) fitToScreen();
            else updateStageSize();
        });
    }

    if (btnSummary) {
        btnSummary.addEventListener("click", () => {
            setCollapsed(true, false);
            if (isAutoFit) fitToScreen();
            else updateStageSize();
        });
    }

    if (btnDensity && masterWrapper) {
        btnDensity.addEventListener("click", () => {
            const isCompact = masterWrapper.classList.toggle("org-compact-mode");
            btnDensity.classList.toggle("active", isCompact);
            btnDensity.textContent = isCompact ? "Vista detallada" : "Vista compacta";
            if (isAutoFit) fitToScreen();
            else updateStageSize();
        });
    }

    // ── Filtros (Solo personal activo) ───────────────────────
    function filterUsers() {
        let visibleCount = 0;

        const trimmedQuery = searchQuery.trim().toLowerCase();
        const hasFilter = currentPlanta !== "todas"
            || currentTurno !== "todos"
            || trimmedQuery !== "";

        userCards.forEach((card) => {
            const cardPlanta = (card.dataset.planta || "").trim().toUpperCase();
            const cardTurno = (card.dataset.turno || "").trim().toUpperCase();
            const cardText = (card.dataset.search || "").toLowerCase();

            let matchPlanta = true;
            if (currentPlanta !== "todas") {
                const targetPlanta = currentPlanta.trim().toUpperCase();
                matchPlanta = cardPlanta === targetPlanta;
            }

            let matchTurno = true;
            if (currentTurno !== "todos") {
                matchTurno = cardTurno === currentTurno.trim().toUpperCase();
            }

            let matchSearch = true;
            if (trimmedQuery !== "") {
                matchSearch = cardText.includes(trimmedQuery);
            }

            const isMatch = matchPlanta && matchTurno && matchSearch;

            if (isMatch) {
                card.style.display = "flex";
                card.style.opacity = "1";
                card.style.filter = "none";
                card.classList.remove("node-filtered-out");
                card.classList.toggle("node-found", trimmedQuery !== "");
                visibleCount++;
            } else {
                card.style.display = "none";
                card.classList.add("node-filtered-out");
                card.classList.remove("node-found");
            }
        });

        // Visibilidad de bloques superiores (Nivel 1 y Nivel 2) cuando hay filtro
        if (tierDirectores) {
            const visDir = tierDirectores.querySelectorAll(".org-node:not(.org-node-placeholder):not(.node-filtered-out)").length;
            const hasPlaceholder = tierDirectores.querySelector(".org-node-placeholder") !== null;
            tierDirectores.style.display = (visDir > 0 || (!hasFilter && hasPlaceholder)) ? "" : "none";
        }
        if (tierGerentes) {
            const visGer = tierGerentes.querySelectorAll(".org-node:not(.org-node-placeholder):not(.node-filtered-out)").length;
            const hasGerPlaceholder = tierGerentes.querySelector(".org-gerente-placeholder") !== null;
            tierGerentes.style.display = (visGer > 0 || (!hasFilter && hasGerPlaceholder)) ? "" : "none";
        }

        // Ocultar sub-ramas de puestos y becarios si no tienen miembros visibles
        subRoleCols.forEach((col) => {
            const parentGroup = col.closest(".org-role-group");
            if (!parentGroup) return;
            const visibleChildren = col.querySelectorAll(".org-node:not(.node-filtered-out)");
            const isVisible = visibleChildren.length > 0;
            const wrapper = parentGroup.closest("li.org-role-li, .org-becarios-tier") || parentGroup;
            wrapper.style.display = isVisible ? "" : "none";
        });

        // Ocultar bloques Nivel 4 vacíos y su conector superior
        document.querySelectorAll(".org-nivel4-block").forEach((block) => {
            const hasVisible = block.querySelectorAll(".org-node:not(.node-filtered-out)").length > 0;
            block.style.display = hasVisible ? "" : "none";
            const conn = block.previousElementSibling;
            if (conn && conn.classList.contains("org-nivel4-connector")) {
                conn.style.display = hasVisible ? "" : "none";
            }
        });

        // Ocultar ramas de departamento si no tienen colaboradores visibles
        let visibleAreasCount = 0;
        areaTitleEls.forEach((titleEl) => {
            const areaLi = titleEl.closest("li.org-area-branch");
            if (!areaLi) return;
            const visibleNodesInArea = areaLi.querySelectorAll(".org-node:not(.org-node-placeholder):not(.node-filtered-out)");
            const showArea = visibleNodesInArea.length > 0;
            areaLi.style.display = showArea ? "" : "none";
            if (showArea) visibleAreasCount++;
        });

        // Auto-expandir cuando hay búsqueda/filtros activos y restaurar resumen al limpiar
        if (hasFilter) {
            setCollapsed(false, false);
        } else if (hadActiveFilter) {
            setCollapsed(true, false);
        }
        hadActiveFilter = hasFilter;

        // Estado vacío cuando ningún colaborador activo coincide
        if (visibleCount === 0) {
            if (zoomStage) zoomStage.style.display = "none";
            if (emptyFilterMsg) {
                emptyFilterMsg.style.display = "block";
                if (currentPlanta !== "todas") {
                    if (emptyTitleEl) emptyTitleEl.textContent = `No hay personal activo en Planta ${currentPlanta}`;
                    if (emptyDetailsEl) emptyDetailsEl.textContent = `Actualmente no se encuentran colaboradores activos asignados a "${currentPlanta}".`;
                } else if (trimmedQuery !== "") {
                    if (emptyTitleEl) emptyTitleEl.textContent = `Sin resultados para "${searchQuery}"`;
                    if (emptyDetailsEl) emptyDetailsEl.textContent = "Intenta con otro término de búsqueda o limpia los filtros.";
                } else {
                    if (emptyTitleEl) emptyTitleEl.textContent = "No hay personal activo que coincida con los filtros";
                    if (emptyDetailsEl) emptyDetailsEl.textContent = "No se encontraron colaboradores activos para la combinación de filtros aplicada.";
                }
            }
        } else {
            if (zoomStage) zoomStage.style.display = "block";
            if (treeRoot) treeRoot.style.display = "inline-block";
            if (emptyFilterMsg) emptyFilterMsg.style.display = "none";
        }

        if (kpiActiveEl) kpiActiveEl.textContent = visibleCount;
        if (kpiAreasEl) kpiAreasEl.textContent = visibleAreasCount;

        updateBranchCounts();
        if (visibleCount > 0) {
            if (isAutoFit) fitToScreen();
            else updateStageSize();

            if (trimmedQuery !== "") {
                const firstFound = document.querySelector(".org-node:not(.node-filtered-out).node-found");
                if (firstFound) {
                    setTimeout(() => {
                        firstFound.scrollIntoView({ behavior: "smooth", block: "center", inline: "center" });
                    }, 90);
                }
            }
        }
    }

    plantaBtns.forEach((btn) => {
        btn.addEventListener("click", function () {
            plantaBtns.forEach((b) => b.classList.remove("active"));
            this.classList.add("active");
            currentPlanta = this.dataset.planta || "todas";
            filterUsers();
        });
    });

    if (turnoSelect) {
        turnoSelect.addEventListener("change", function () {
            currentTurno = this.value;
            filterUsers();
        });
    }

    if (searchInput) {
        searchInput.addEventListener("input", function () {
            searchQuery = this.value;
            if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
            searchDebounceTimer = setTimeout(filterUsers, 220);
        });
    }

    if (btnResetEmpty) {
        btnResetEmpty.addEventListener("click", function () {
            plantaBtns.forEach((b) => {
                if (b.dataset.planta === "todas") b.classList.add("active");
                else b.classList.remove("active");
            });
            currentPlanta = "todas";

            if (turnoSelect) {
                turnoSelect.value = "todos";
                currentTurno = "todos";
            }
            if (searchInput) {
                searchInput.value = "";
                searchQuery = "";
            }
            filterUsers();
        });
    }

    // ── Zoom, Pan y Ajuste Automático al Tamaño/Zoom de Ventana ──
    function syncAutoFitButtonState() {
        if (btnZoomFit) {
            btnZoomFit.classList.toggle("active", isAutoFit);
        }
    }

    function updateStageSize() {
        if (!treeRoot || !zoomStage) return;
        const naturalWidth = Math.max(treeRoot.scrollWidth, treeRoot.offsetWidth, 1);
        const naturalHeight = Math.max(treeRoot.scrollHeight, treeRoot.offsetHeight, 1);
        zoomStage.style.width = `${Math.ceil(naturalWidth * currentZoom)}px`;
        zoomStage.style.height = `${Math.ceil(naturalHeight * currentZoom)}px`;
    }

    function setZoom(scale, keepCenter = true, manual = false) {
        if (manual) {
            isAutoFit = false;
            syncAutoFitButtonState();
        }
        currentZoom = Math.min(Math.max(0.20, scale), 2.0);

        let relativeCenterX = 0.5;
        let relativeCenterY = 0.5;
        if (canvas && keepCenter) {
            relativeCenterX = (canvas.scrollLeft + canvas.clientWidth / 2) / (canvas.scrollWidth || 1);
            relativeCenterY = (canvas.scrollTop + canvas.clientHeight / 2) / (canvas.scrollHeight || 1);
        }

        if (treeRoot) {
            treeRoot.style.zoom = "";
            treeRoot.style.transform = `scale(${currentZoom})`;
            treeRoot.style.transformOrigin = "top left";
        }
        updateStageSize();

        if (btnZoomReset) {
            btnZoomReset.textContent = `${Math.round(currentZoom * 100)}%`;
        }

        if (canvas && keepCenter) {
            requestAnimationFrame(() => {
                canvas.scrollLeft = (relativeCenterX * canvas.scrollWidth) - (canvas.clientWidth / 2);
                canvas.scrollTop = (relativeCenterY * canvas.scrollHeight) - (canvas.clientHeight / 2);
            });
        }
    }

    function fitToScreen(allowRefit = true) {
        if (!canvas || !treeRoot) return;
        if (fitRafId) cancelAnimationFrame(fitRafId);

        fitRafId = requestAnimationFrame(() => {
            fitRafId = null;
            const availableWidth = Math.max(canvas.clientWidth - 32, 240);

            // scrollWidth/offsetWidth miden el tamaño natural sin escalar por transform
            const naturalWidth = Math.max(treeRoot.scrollWidth, treeRoot.offsetWidth, 1);

            // Priorizar 100% ajuste al ancho disponible, permitiendo crecimiento vertical libre
            const scaleW = availableWidth / naturalWidth;
            const optimalZoom = Math.min(Math.max(0.28, scaleW), 1.35);

            setZoom(optimalZoom, false, false);

            requestAnimationFrame(() => {
                // Si apareció barra de scroll vertical, clientWidth se redujo ~12px; reajustar una vez
                if (allowRefit && zoomStage && zoomStage.offsetWidth > canvas.clientWidth - 24) {
                    fitToScreen(false);
                    return;
                }
                canvas.scrollLeft = Math.max(0, (canvas.scrollWidth - canvas.clientWidth) / 2);
                canvas.scrollTop = 0;
            });
        });
    }

    function scheduleAutoFit() {
        if (!isAutoFit) return;
        if (autoFitDebounceTimer) clearTimeout(autoFitDebounceTimer);
        autoFitDebounceTimer = setTimeout(fitToScreen, 80);
    }

    if (btnZoomIn) {
        btnZoomIn.addEventListener("click", () => setZoom(currentZoom + 0.1, true, true));
    }
    if (btnZoomOut) {
        btnZoomOut.addEventListener("click", () => setZoom(currentZoom - 0.1, true, true));
    }
    if (btnZoomReset) {
        btnZoomReset.addEventListener("click", () => {
            setZoom(1, false, true);
            requestAnimationFrame(() => {
                if (canvas) {
                    canvas.scrollLeft = Math.max(0, (canvas.scrollWidth - canvas.clientWidth) / 2);
                    canvas.scrollTop = 0;
                }
            });
        });
    }
    if (btnZoomFit) {
        btnZoomFit.addEventListener("click", () => {
            isAutoFit = true;
            syncAutoFitButtonState();
            fitToScreen();
        });
    }

    // Observadores de tamaño y zoom real del navegador (ResizeObserver + visualViewport + DPR)
    if (canvas && typeof ResizeObserver !== "undefined") {
        const ro = new ResizeObserver(() => {
            scheduleAutoFit();
        });
        ro.observe(canvas);
    }

    if (window.visualViewport) {
        window.visualViewport.addEventListener("resize", scheduleAutoFit);
    }

    let dprMediaQuery = null;
    function watchDevicePixelRatio() {
        if (dprMediaQuery && dprMediaQuery.removeEventListener) {
            dprMediaQuery.removeEventListener("change", onDprChange);
        }
        dprMediaQuery = window.matchMedia(`(resolution: ${window.devicePixelRatio}dppx)`);
        if (dprMediaQuery.addEventListener) {
            dprMediaQuery.addEventListener("change", onDprChange, { once: true });
        }
    }
    function onDprChange() {
        watchDevicePixelRatio();
        scheduleAutoFit();
    }
    watchDevicePixelRatio();

    window.addEventListener("resize", scheduleAutoFit);

    // ── Exportar PDF en Alta Resolución ──────────────────────
    async function exportToPdf() {
        if (!treeRoot || !btnExportPdf) return;

        const originalBtnText = btnExportPdf.innerHTML;
        btnExportPdf.innerHTML = "⏳ Generando PDF...";
        btnExportPdf.disabled = true;

        const previousZoom = currentZoom;
        const previousAutoFit = isAutoFit;
        const previousScrollLeft = canvas ? canvas.scrollLeft : 0;
        const previousScrollTop = canvas ? canvas.scrollTop : 0;

        try {
            const exportContainer = document.createElement("div");
            exportContainer.style.position = "absolute";
            exportContainer.style.left = "-99999px";
            exportContainer.style.top = "0";
            exportContainer.style.background = "#ffffff";
            exportContainer.style.padding = "30px 40px 40px";
            exportContainer.style.width = "max-content";
            exportContainer.style.boxSizing = "border-box";
            exportContainer.style.fontFamily = "'Poppins', Arial, sans-serif";

            const headerOriginal = document.querySelector(".org-top-header");
            if (headerOriginal) {
                const headerClone = headerOriginal.cloneNode(true);
                const controlsInClone = headerClone.querySelector(".org-header-controls");
                if (controlsInClone) controlsInClone.remove();
                headerClone.style.borderBottom = "4px solid #033966";
                headerClone.style.paddingBottom = "15px";
                headerClone.style.marginBottom = "25px";
                exportContainer.appendChild(headerClone);
            }

            const treeClone = treeRoot.cloneNode(true);
            treeClone.style.position = "static";
            treeClone.style.zoom = "1";
            treeClone.style.transform = "none";
            treeClone.style.width = "max-content";
            treeClone.style.display = "block";
            exportContainer.appendChild(treeClone);

            document.body.appendChild(exportContainer);

            const [{ default: html2canvas }, { jsPDF }] = await Promise.all([
                import("html2canvas"),
                import("jspdf"),
            ]);

            await new Promise((resolve) => setTimeout(resolve, 350));

            const renderedCanvas = await html2canvas(exportContainer, {
                scale: 2,
                useCORS: true,
                allowTaint: true,
                backgroundColor: "#ffffff",
                logging: false,
            });

            document.body.removeChild(exportContainer);

            const imgData = renderedCanvas.toDataURL("image/jpeg", 0.95);
            const imgWidth = renderedCanvas.width;
            const imgHeight = renderedCanvas.height;

            const pdf = new jsPDF({
                orientation: imgWidth > imgHeight ? "landscape" : "portrait",
                unit: "px",
                format: [imgWidth / 2, imgHeight / 2],
            });

            pdf.addImage(imgData, "JPEG", 0, 0, imgWidth / 2, imgHeight / 2);
            pdf.save("Organigrama_Grupo_Industrial_Saavedra.pdf");
        } catch (error) {
            console.error("Error al exportar PDF:", error);
            if (window.gisToast) {
                window.gisToast("No se pudo generar el PDF directo. Abriendo diálogo de impresión...", "warning");
            }
            window.print();
        } finally {
            isAutoFit = previousAutoFit;
            syncAutoFitButtonState();
            setZoom(previousZoom, false, false);
            if (canvas) {
                canvas.scrollLeft = previousScrollLeft;
                canvas.scrollTop = previousScrollTop;
            }
            btnExportPdf.innerHTML = originalBtnText;
            btnExportPdf.disabled = false;
        }
    }

    if (btnExportPdf) {
        btnExportPdf.addEventListener("click", exportToPdf);
    }

    // ── Drag to Pan Canvas optimizado (60 FPS) ───────────────
    if (canvas) {
        let isDown = false;
        let startX = 0;
        let startY = 0;
        let startScrollLeft = 0;
        let startScrollTop = 0;
        let pendingScrollLeft = 0;
        let pendingScrollTop = 0;
        let dragRafId = null;
        let wheelRafId = null;
        let pendingZoomDelta = 0;

        function applyPendingPan() {
            dragRafId = null;
            canvas.scrollLeft = pendingScrollLeft;
            canvas.scrollTop = pendingScrollTop;
        }

        function stopDragging() {
            if (!isDown) return;
            isDown = false;
            canvas.classList.remove("is-dragging");
            if (dragRafId) {
                cancelAnimationFrame(dragRafId);
                dragRafId = null;
            }
        }

        canvas.addEventListener("mousedown", (e) => {
            if (
                e.button !== 0 ||
                e.target.closest(".org-node") ||
                e.target.closest(".org-collapsible-trigger") ||
                e.target.closest(".org-empty-filter-box") ||
                e.target.closest(".org-gerente-placeholder") ||
                e.target.closest("button") ||
                e.target.closest("a") ||
                e.target.closest("input") ||
                e.target.closest("select")
            ) return;
            isDown = true;
            canvas.classList.add("is-dragging");
            startX = e.clientX;
            startY = e.clientY;
            startScrollLeft = canvas.scrollLeft;
            startScrollTop = canvas.scrollTop;
        });

        window.addEventListener("mouseup", stopDragging);
        window.addEventListener("blur", stopDragging);

        canvas.addEventListener("mousemove", (e) => {
            if (!isDown) return;
            e.preventDefault();
            pendingScrollLeft = startScrollLeft - (e.clientX - startX) * 1.35;
            pendingScrollTop = startScrollTop - (e.clientY - startY) * 1.35;
            if (!dragRafId) {
                dragRafId = requestAnimationFrame(applyPendingPan);
            }
        });

        canvas.addEventListener("wheel", (e) => {
            if (!e.ctrlKey) return;
            e.preventDefault();
            pendingZoomDelta += e.deltaY < 0 ? 0.08 : -0.08;
            if (!wheelRafId) {
                wheelRafId = requestAnimationFrame(() => {
                    wheelRafId = null;
                    const delta = pendingZoomDelta;
                    pendingZoomDelta = 0;
                    setZoom(currentZoom + delta, true, true);
                });
            }
        }, { passive: false });
    }

    // Estado inicial en Resumen (puestos y becarios contraídos, áreas visibles con contadores)
    setCollapsed(true, false);
    updateBranchCounts();
    syncAutoFitButtonState();
    setTimeout(fitToScreen, 100);
});
