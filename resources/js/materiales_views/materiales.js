document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
    const routes = window.materialesRoutes || {};
    const icons = window.materialesIcons || {};
    let materiales = Array.isArray(window.materialesData) ? [...window.materialesData] : [];

    // Elementos de filtros y tabla
    const searchInput = document.getElementById("mat-search");
    const filterUso = document.getElementById("mat-filter-uso");
    const filterCompra = document.getElementById("mat-filter-compra");
    const filterEstado = document.getElementById("mat-filter-estado");
    const btnLimpiar = document.getElementById("btn-limpiar-filtros");
    const tbody = document.getElementById("mat-tbody");
    const activeBadge = document.getElementById("mat-active-badge");
    const resultsBadge = document.getElementById("mat-results-badge");

    // Elementos del modal Alta / Edición
    const btnNuevo = document.getElementById("btn-nuevo-material");
    const modalOverlay = document.getElementById("mat-modal-overlay");
    const modalTitle = document.getElementById("mat-modal-title");
    const btnCloseModal = document.getElementById("btn-close-modal");
    const btnCancelModal = document.getElementById("btn-cancel-modal");
    const btnSubmitModal = document.getElementById("btn-submit-modal");
    const form = document.getElementById("mat-form");

    const inputId = document.getElementById("mat-id");
    const inputNombre = document.getElementById("mat-nombre");
    const inputDescripcion = document.getElementById("mat-descripcion");
    const inputUso = document.getElementById("mat-uso");
    const selectCompra = document.getElementById("mat-compra");
    const usoDatalist = document.getElementById("mat-uso-datalist");
    const usageWarning = document.getElementById("mat-usage-warning");
    const usageWarningCount = document.getElementById("mat-usage-warning-count");
    const loadingOverlay = document.getElementById("mat-loading-overlay");

    // Elementos de archivo de composición química en modal
    const inputComposicion = document.getElementById("mat-composicion");
    const inputEliminarComposicion = document.getElementById("mat-eliminar-composicion");
    const currentFileBox = document.getElementById("mat-current-file-box");
    const currentFileIcon = document.getElementById("mat-current-file-icon");
    const currentFileName = document.getElementById("mat-current-file-name");
    const btnPreviewCurrentFile = document.getElementById("btn-preview-current-file");
    const btnRemoveCurrentFile = document.getElementById("btn-remove-current-file");

    // Elementos del modal Visor
    const viewerOverlay = document.getElementById("mat-viewer-overlay");
    const viewerTitle = document.getElementById("mat-viewer-title");
    const viewerSubtitle = document.getElementById("mat-viewer-subtitle");
    const btnViewerDownload = document.getElementById("btn-viewer-download");
    const btnCloseViewer = document.getElementById("btn-close-viewer");
    const viewerLoading = document.getElementById("mat-viewer-loading");
    const viewerPdf = document.getElementById("mat-viewer-pdf");
    const viewerImgWrap = document.getElementById("mat-viewer-img-wrap");
    const viewerImg = document.getElementById("mat-viewer-img");

    let currentEditingMaterial = null;

    const MAX_FILE_BYTES = 10 * 1024 * 1024; // 10 MB
    const ALLOWED_EXTENSIONS = ["pdf", "jpg", "jpeg", "png", "webp"];

    const escapeHtml = (value) => {
        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    };

    const setLoading = (visible) => {
        if (!loadingOverlay) return;
        loadingOverlay.hidden = !visible;
    };

    const syncBodyModalState = () => {
        const anyOpen = (modalOverlay && !modalOverlay.hidden) || (viewerOverlay && !viewerOverlay.hidden);
        document.body.classList.toggle("mat-modal-open", Boolean(anyOpen));
    };

    // ── Tooltip flotante inteligente (mismo patrón que Catálogo de Clases) ───
    const floatingTooltip = document.createElement("div");
    floatingTooltip.className = "mat-floating-tooltip";
    floatingTooltip.setAttribute("role", "tooltip");
    floatingTooltip.setAttribute("aria-hidden", "true");
    document.body.appendChild(floatingTooltip);

    const positionTooltip = (target) => {
        if (!target) return;
        const rect = target.getBoundingClientRect();
        const tipRect = floatingTooltip.getBoundingClientRect();
        const pad = 10;
        let top = rect.top - tipRect.height - 9;
        let placement = "top";
        if (top < pad) {
            top = rect.bottom + 9;
            placement = "bottom";
        }
        let left = rect.left + (rect.width / 2) - (tipRect.width / 2);
        left = Math.max(pad, Math.min(window.innerWidth - tipRect.width - pad, left));

        floatingTooltip.dataset.placement = placement;
        floatingTooltip.style.top = `${Math.round(top)}px`;
        floatingTooltip.style.left = `${Math.round(left)}px`;
    };

    const showTooltip = (target) => {
        const text = target?.getAttribute("data-tooltip");
        if (!text) return;
        floatingTooltip.textContent = text;
        floatingTooltip.classList.add("is-visible");
        floatingTooltip.setAttribute("aria-hidden", "false");
        positionTooltip(target);
    };

    const hideTooltip = () => {
        floatingTooltip.classList.remove("is-visible");
        floatingTooltip.setAttribute("aria-hidden", "true");
    };

    document.addEventListener("mouseover", (e) => {
        const el = e.target.closest(".mat-action-icon-btn[data-tooltip]");
        if (el) showTooltip(el);
    });

    document.addEventListener("mouseout", (e) => {
        const el = e.target.closest(".mat-action-icon-btn[data-tooltip]");
        if (el && (!e.relatedTarget || !el.contains(e.relatedTarget))) {
            hideTooltip();
        }
    });

    document.addEventListener("focusin", (e) => {
        const el = e.target.closest(".mat-action-icon-btn[data-tooltip]");
        if (el) showTooltip(el);
    });

    document.addEventListener("focusout", (e) => {
        if (e.target.closest(".mat-action-icon-btn[data-tooltip]")) {
            hideTooltip();
        }
    });

    window.addEventListener("scroll", hideTooltip, true);
    window.addEventListener("resize", hideTooltip);

    const syncGlobalCatalog = () => {
        window.materialesData = materiales;
        window.MaterialesCatalog = materiales
            .filter((m) => Boolean(m.activo))
            .map((m) => m.nombre);
    };

    const buildRouteWithId = (template, id) => {
        return String(template || "").replace("999999", String(id));
    };

    const getCompraBadgeClass = (compra) => {
        const norm = String(compra || "").trim().toUpperCase();
        if (norm === "INTERNO") return "mat-badge-interno";
        if (norm === "EXTERNO") return "mat-badge-externo";
        if (norm.includes("INTERNO") && norm.includes("EXTERNO")) return "mat-badge-mixto";
        return "mat-badge-neutral";
    };

    const ensureSelectOption = (selectEl, value) => {
        if (!selectEl || !value) return;
        const exists = Array.from(selectEl.options).some((opt) => opt.value === value);
        if (!exists) {
            const opt = document.createElement("option");
            opt.value = value;
            opt.textContent = value;
            selectEl.appendChild(opt);
        }
    };

    const refreshDynamicFilterOptions = () => {
        const usos = Array.from(
            new Set(materiales.map((m) => (m.uso || "").trim()).filter(Boolean))
        ).sort((a, b) => a.localeCompare(b, "es"));

        usos.forEach((uso) => {
            ensureSelectOption(filterUso, uso);
            if (usoDatalist && !Array.from(usoDatalist.options).some((o) => o.value === uso)) {
                const opt = document.createElement("option");
                opt.value = uso;
                usoDatalist.appendChild(opt);
            }
        });

        const compras = Array.from(
            new Set(materiales.map((m) => (m.compra || "").trim()).filter(Boolean))
        );
        compras.forEach((compra) => {
            ensureSelectOption(filterCompra, compra);
            ensureSelectOption(selectCompra, compra);
        });
    };

    const getFilteredMaterials = () => {
        const query = (searchInput?.value || "").trim().toLowerCase();
        const usoVal = (filterUso?.value || "").trim();
        const compraVal = (filterCompra?.value || "").trim();
        const estadoVal = filterEstado?.value || "all";

        return materiales.filter((item) => {
            if (estadoVal === "active" && !item.activo) return false;
            if (estadoVal === "inactive" && item.activo) return false;
            if (usoVal && (item.uso || "") !== usoVal) return false;
            if (compraVal && (item.compra || "") !== compraVal) return false;

            if (query) {
                const haystack = `${item.nombre || ""} ${item.descripcion || ""} ${item.uso || ""} ${item.compra || ""} ${item.composicion_nombre || ""}`.toLowerCase();
                if (!haystack.includes(query)) return false;
            }
            return true;
        });
    };

    const renderTable = () => {
        if (!tbody) return;

        const filtered = getFilteredMaterials();
        const totalActive = materiales.filter((m) => Boolean(m.activo)).length;

        if (activeBadge) {
            activeBadge.textContent = `${totalActive} Activo${totalActive === 1 ? "" : "s"}`;
        }
        if (resultsBadge) {
            resultsBadge.textContent = `${filtered.length} Resultado${filtered.length === 1 ? "" : "s"}`;
        }

        if (filtered.length === 0) {
            tbody.innerHTML = `
                <tr>
                    <td colspan="8" class="mat-empty-cell">
                        No se encontraron materiales con los filtros seleccionados.
                    </td>
                </tr>
            `;
            return;
        }

        tbody.innerHTML = filtered
            .map((mat) => {
                const statusBadge = mat.activo
                    ? `<span class="mat-badge mat-badge-active">Activo</span>`
                    : `<span class="mat-badge mat-badge-inactive">Inactivo</span>`;

                const compraText = mat.compra ? escapeHtml(mat.compra) : "-";
                const compraBadge = mat.compra
                    ? `<span class="mat-badge ${getCompraBadgeClass(mat.compra)}">${compraText}</span>`
                    : `<span class="mat-badge mat-badge-neutral">-</span>`;

                let composicionCell = `<span class="mat-badge mat-badge-neutral">Sin archivo</span>`;
                if (mat.has_composicion) {
                    const isPdf = mat.composicion_tipo === "pdf";
                    const iconSrc = isPdf ? (icons.pdf || "") : (icons.image || "");
                    const btnLabel = isPdf ? "Ver PDF" : "Ver Imagen";
                    const tooltip = escapeHtml(mat.composicion_nombre || btnLabel);
                    const iconHtml = iconSrc
                        ? `<img src="${escapeHtml(iconSrc)}" alt="" class="mat-file-mini-icon">`
                        : "";
                    composicionCell = `
                        <button type="button" class="btns blue mat-row-btn mat-file-btn btn-mat-view" data-id="${mat.id}" title="${tooltip}">
                            ${iconHtml}
                            <span>${btnLabel}</span>
                        </button>
                    `;
                }

                const toggleClass = mat.activo ? "mat-action-inactivate" : "mat-action-activate";
                const toggleTooltip = mat.activo ? "Desactivar material" : "Reactivar material";
                const toggleIcon = mat.activo ? (icons.inactivate || "") : (icons.activate || "");
                const editIcon = icons.edit || "";
                const usageCount = Number(mat.usage_count || 0);

                return `
                    <tr class="${mat.activo ? "" : "mat-row-inactive"}" data-id="${mat.id}">
                        <td class="mat-name-cell">${escapeHtml(mat.nombre)}</td>
                        <td class="mat-desc-cell">${escapeHtml(mat.descripcion || "-")}</td>
                        <td>${escapeHtml(mat.uso || "-")}</td>
                        <td>${compraBadge}</td>
                        <td class="mat-text-center">${composicionCell}</td>
                        <td class="mat-text-center">${statusBadge}</td>
                        <td class="mat-text-center">
                            <span class="mat-usage-pill" title="Clases de O.T. registradas con este material">${usageCount}</span>
                        </td>
                        <td class="mat-text-center">
                            <div class="mat-actions-group">
                                <button type="button" class="mat-action-icon-btn mat-action-edit btn-mat-edit" data-id="${mat.id}" data-tooltip="Editar material" aria-label="Editar material">
                                    <img src="${escapeHtml(editIcon)}" alt="Editar">
                                </button>
                                <button type="button" class="mat-action-icon-btn ${toggleClass} btn-mat-toggle" data-id="${mat.id}" data-tooltip="${toggleTooltip}" aria-label="${toggleTooltip}">
                                    <img src="${escapeHtml(toggleIcon)}" alt="${toggleTooltip}">
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join("");
    };

    const setRemoveFileState = (marked) => {
        if (!inputEliminarComposicion || !currentFileBox || !btnRemoveCurrentFile) return;
        inputEliminarComposicion.value = marked ? "1" : "0";
        currentFileBox.classList.toggle("is-marked-delete", marked);
        btnRemoveCurrentFile.textContent = marked ? "Conservar" : "Quitar";
        btnRemoveCurrentFile.classList.toggle("danger", !marked);
        btnRemoveCurrentFile.classList.toggle("blue", marked);
    };

    const openModal = (material = null) => {
        if (!modalOverlay || !form) return;
        hideTooltip();
        form.reset();
        currentEditingMaterial = material;
        setRemoveFileState(false);

        if (material) {
            modalTitle.textContent = "Modificar Material";
            btnSubmitModal.textContent = "Guardar Cambios";
            inputId.value = String(material.id);
            inputNombre.value = material.nombre || "";
            inputDescripcion.value = material.descripcion || "";
            inputUso.value = material.uso || "";
            ensureSelectOption(selectCompra, material.compra || "");
            selectCompra.value = material.compra || "";

            const usage = Number(material.usage_count || 0);
            if (usageWarning && usageWarningCount) {
                usageWarning.hidden = usage <= 0;
                usageWarningCount.textContent = String(usage);
            }

            if (currentFileBox && material.has_composicion) {
                currentFileBox.hidden = false;
                if (currentFileName) {
                    currentFileName.textContent = material.composicion_nombre || "Archivo adjunto";
                    currentFileName.title = material.composicion_nombre || "";
                }
                if (currentFileIcon) {
                    currentFileIcon.src = material.composicion_tipo === "pdf"
                        ? (icons.pdf || currentFileIcon.src)
                        : (icons.image || currentFileIcon.src);
                }
            } else if (currentFileBox) {
                currentFileBox.hidden = true;
            }
        } else {
            modalTitle.textContent = "Nuevo Material";
            btnSubmitModal.textContent = "Guardar Material";
            inputId.value = "";
            if (usageWarning) usageWarning.hidden = true;
            if (currentFileBox) currentFileBox.hidden = true;
        }

        modalOverlay.hidden = false;
        modalOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalState();
        requestAnimationFrame(() => {
            inputNombre?.focus({ preventScroll: true });
        });
    };

    const closeModal = () => {
        if (!modalOverlay) return;
        modalOverlay.hidden = true;
        modalOverlay.setAttribute("aria-hidden", "true");
        currentEditingMaterial = null;
        syncBodyModalState();
    };

    // ── Modal Visor de Composición Química (PDF / Imagen) ─────────────────────
    const openViewer = (material) => {
        if (!viewerOverlay || !material || !material.has_composicion) return;

        const baseUrl = material.composicion_url || buildRouteWithId(routes.composicionTemplate, material.id);
        const cacheBustedUrl = `${baseUrl}${baseUrl.includes("?") ? "&" : "?"}t=${Date.now()}`;
        const downloadUrl = `${baseUrl}${baseUrl.includes("?") ? "&" : "?"}download=1`;

        if (viewerTitle) viewerTitle.textContent = `Composición Química — ${material.nombre}`;
        if (viewerSubtitle) viewerSubtitle.textContent = material.composicion_nombre || "";
        if (btnViewerDownload) {
            btnViewerDownload.href = downloadUrl;
            btnViewerDownload.setAttribute("download", material.composicion_nombre || "composicion");
        }

        if (viewerPdf) {
            viewerPdf.hidden = true;
            viewerPdf.src = "about:blank";
        }
        if (viewerImgWrap) viewerImgWrap.hidden = true;
        if (viewerImg) viewerImg.src = "";
        if (viewerLoading) viewerLoading.hidden = false;

        viewerOverlay.hidden = false;
        viewerOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalState();

        if (material.composicion_tipo === "pdf") {
            if (viewerPdf) {
                viewerPdf.onload = () => {
                    if (viewerLoading) viewerLoading.hidden = true;
                };
                viewerPdf.src = cacheBustedUrl;
                viewerPdf.hidden = false;
            }
        } else {
            if (viewerImg && viewerImgWrap) {
                viewerImg.onload = () => {
                    if (viewerLoading) viewerLoading.hidden = true;
                };
                viewerImg.onerror = () => {
                    if (viewerLoading) viewerLoading.hidden = true;
                    window.gisToast?.("No se pudo cargar la imagen de composición química.", "error");
                };
                viewerImg.src = cacheBustedUrl;
                viewerImgWrap.hidden = false;
            }
        }
    };

    const closeViewer = () => {
        if (!viewerOverlay) return;
        viewerOverlay.hidden = true;
        viewerOverlay.setAttribute("aria-hidden", "true");
        if (viewerPdf) {
            viewerPdf.onload = null;
            viewerPdf.src = "about:blank";
            viewerPdf.hidden = true;
        }
        if (viewerImg) {
            viewerImg.onload = null;
            viewerImg.onerror = null;
            viewerImg.src = "";
        }
        if (viewerImgWrap) viewerImgWrap.hidden = true;
        if (viewerLoading) viewerLoading.hidden = true;
        syncBodyModalState();
    };

    // Eventos de filtros (con debounce en búsqueda para fluidez)
    let searchTimer = null;
    searchInput?.addEventListener("input", () => {
        if (searchTimer) clearTimeout(searchTimer);
        searchTimer = setTimeout(renderTable, 120);
    });
    filterUso?.addEventListener("change", renderTable);
    filterCompra?.addEventListener("change", renderTable);
    filterEstado?.addEventListener("change", renderTable);

    btnLimpiar?.addEventListener("click", () => {
        if (searchInput) searchInput.value = "";
        if (filterUso) filterUso.value = "";
        if (filterCompra) filterCompra.value = "";
        if (filterEstado) filterEstado.value = "active";
        renderTable();
    });

    // Eventos de archivo en modal Alta / Edición
    btnPreviewCurrentFile?.addEventListener("click", () => {
        if (currentEditingMaterial && currentEditingMaterial.has_composicion) {
            openViewer(currentEditingMaterial);
        }
    });

    btnRemoveCurrentFile?.addEventListener("click", () => {
        const currentlyMarked = inputEliminarComposicion?.value === "1";
        setRemoveFileState(!currentlyMarked);
        if (!currentlyMarked && inputComposicion) {
            inputComposicion.value = "";
        }
    });

    inputComposicion?.addEventListener("change", () => {
        const file = inputComposicion.files?.[0];
        if (!file) return;

        const ext = (file.name.split(".").pop() || "").toLowerCase();
        if (!ALLOWED_EXTENSIONS.includes(ext)) {
            window.gisToast?.("Solo se permiten archivos PDF, JPG, JPEG, PNG o WEBP.", "warning");
            inputComposicion.value = "";
            return;
        }
        if (file.size > MAX_FILE_BYTES) {
            window.gisToast?.("El archivo supera el límite máximo permitido de 10 MB.", "warning");
            inputComposicion.value = "";
            return;
        }
        // Si seleccionó archivo nuevo, cancelar marca de eliminación
        setRemoveFileState(false);
    });

    // Eventos de modales
    btnNuevo?.addEventListener("click", () => openModal(null));
    btnCloseModal?.addEventListener("click", closeModal);
    btnCancelModal?.addEventListener("click", closeModal);
    btnCloseViewer?.addEventListener("click", closeViewer);

    modalOverlay?.addEventListener("click", (e) => {
        if (e.target === modalOverlay) closeModal();
    });

    viewerOverlay?.addEventListener("click", (e) => {
        if (e.target === viewerOverlay) closeViewer();
    });

    document.addEventListener("keydown", (e) => {
        if (e.key !== "Escape") return;
        if (viewerOverlay && !viewerOverlay.hidden) {
            closeViewer();
            return;
        }
        if (modalOverlay && !modalOverlay.hidden) {
            closeModal();
        }
    });

    // Envío de Alta / Modificación con FormData (soporta archivo opcional PDF/Imagen)
    form?.addEventListener("submit", async (e) => {
        e.preventDefault();

        const nombre = (inputNombre?.value || "").trim();
        const descripcion = (inputDescripcion?.value || "").trim();
        const uso = (inputUso?.value || "").trim();
        const compra = (selectCompra?.value || "").trim();
        const editId = (inputId?.value || "").trim();
        const selectedFile = inputComposicion?.files?.[0] || null;
        const eliminarComposicion = inputEliminarComposicion?.value === "1";

        if (!nombre) {
            window.gisToast?.("El nombre o grado del material es obligatorio.", "warning");
            inputNombre?.focus();
            return;
        }

        if (selectedFile) {
            const ext = (selectedFile.name.split(".").pop() || "").toLowerCase();
            if (!ALLOWED_EXTENSIONS.includes(ext)) {
                window.gisToast?.("Solo se permiten archivos PDF, JPG, JPEG, PNG o WEBP.", "warning");
                return;
            }
            if (selectedFile.size > MAX_FILE_BYTES) {
                window.gisToast?.("El archivo supera el límite máximo permitido de 10 MB.", "warning");
                return;
            }
        }

        const isEdit = editId !== "";
        const url = isEdit ? buildRouteWithId(routes.updateTemplate, editId) : routes.store;

        // Confirmación de fricción positiva si se renombra un material ya usado en O.T.s
        if (isEdit) {
            const original = materiales.find((m) => String(m.id) === editId);
            if (original && Number(original.usage_count || 0) > 0 && original.nombre !== nombre) {
                const confirmRename = await window.gisConfirm({
                    title: "¿Cambiar nombre de material usado en O.T.?",
                    text: `"${original.nombre}" aparece en ${original.usage_count} clase(s) registradas. El cambio a "${nombre}" solo aplicará para nuevas O.T.; las históricas conservarán su registro intacto.`,
                    confirmButtonText: "Guardar cambios",
                    confirmButtonColor: "#0a8504",
                    cancelButtonText: "Cancelar",
                });
                if (!confirmRename || !confirmRename.isConfirmed) return;
            }
        }

        const formData = new FormData();
        formData.append("nombre", nombre);
        formData.append("descripcion", descripcion);
        formData.append("uso", uso);
        formData.append("compra", compra);
        if (isEdit) {
            formData.append("_method", "PUT");
            if (eliminarComposicion && !selectedFile) {
                formData.append("eliminar_composicion", "1");
            }
        }
        if (selectedFile) {
            formData.append("composicion_archivo", selectedFile);
        }

        setLoading(true);
        btnSubmitModal.disabled = true;

        try {
            const response = await fetch(url, {
                method: "POST",
                headers: {
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: formData,
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.success) {
                window.gisToast?.(data.message || "No se pudo guardar el material.", "error");
                return;
            }

            if (isEdit) {
                const idx = materiales.findIndex((m) => String(m.id) === String(data.material.id));
                if (idx !== -1) {
                    materiales[idx] = data.material;
                }
            } else {
                materiales.push(data.material);
            }

            syncGlobalCatalog();
            refreshDynamicFilterOptions();
            renderTable();
            closeModal();
            window.gisToast?.(data.message || "Material guardado correctamente.", "success");
        } catch (error) {
            console.error("Error al guardar material:", error);
            window.gisToast?.("Error de conexión al guardar el material.", "error");
        } finally {
            setLoading(false);
            btnSubmitModal.disabled = false;
        }
    });

    // Delegación de eventos en la tabla (Ver Composición / Editar / Desactivar / Reactivar)
    tbody?.addEventListener("click", async (e) => {
        const viewBtn = e.target.closest(".btn-mat-view");
        if (viewBtn) {
            const id = viewBtn.dataset.id;
            const mat = materiales.find((m) => String(m.id) === String(id));
            if (mat) openViewer(mat);
            return;
        }

        const editBtn = e.target.closest(".btn-mat-edit");
        if (editBtn) {
            const id = editBtn.dataset.id;
            const mat = materiales.find((m) => String(m.id) === String(id));
            if (mat) openModal(mat);
            return;
        }

        const toggleBtn = e.target.closest(".btn-mat-toggle");
        if (toggleBtn) {
            hideTooltip();
            const id = toggleBtn.dataset.id;
            const mat = materiales.find((m) => String(m.id) === String(id));
            if (!mat) return;

            const isDeactivating = Boolean(mat.activo);
            const confirmResult = await window.gisConfirm({
                title: isDeactivating ? "¿Desactivar material?" : "¿Reactivar material?",
                text: isDeactivating
                    ? `"${mat.nombre}" dejará de aparecer al crear nuevas Órdenes de Trabajo. Las O.T. históricas conservarán su registro intacto.`
                    : `"${mat.nombre}" volverá a estar disponible en el selector de materiales para nuevas Órdenes de Trabajo.`,
                confirmButtonText: isDeactivating ? "Desactivar" : "Reactivar",
                confirmButtonColor: isDeactivating ? "#9c0303" : "#0a8504",
                cancelButtonText: "Cancelar",
            });

            if (!confirmResult || !confirmResult.isConfirmed) return;

            setLoading(true);
            try {
                const url = buildRouteWithId(routes.toggleTemplate, mat.id);
                const response = await fetch(url, {
                    method: "PATCH",
                    headers: {
                        "Accept": "application/json",
                        "X-CSRF-TOKEN": csrfToken,
                    },
                });

                const data = await response.json().catch(() => ({}));
                if (!response.ok || !data.success) {
                    window.gisToast?.(data.message || "No se pudo actualizar el estado del material.", "error");
                    return;
                }

                const idx = materiales.findIndex((m) => String(m.id) === String(data.material.id));
                if (idx !== -1) {
                    materiales[idx] = data.material;
                }

                syncGlobalCatalog();
                renderTable();
                window.gisToast?.(data.message || "Estado actualizado.", "success");
            } catch (error) {
                console.error("Error al cambiar estado del material:", error);
                window.gisToast?.("Error de conexión al cambiar estado del material.", "error");
            } finally {
                setLoading(false);
            }
        }
    });

    // Render inicial
    syncGlobalCatalog();
    refreshDynamicFilterOptions();
    renderTable();
});
