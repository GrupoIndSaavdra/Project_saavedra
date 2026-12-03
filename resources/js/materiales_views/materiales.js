document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
    const routes = window.materialesRoutes || {};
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

    // Elementos del modal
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
                const haystack = `${item.nombre || ""} ${item.descripcion || ""} ${item.uso || ""} ${item.compra || ""}`.toLowerCase();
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
                    <td colspan="7" class="mat-empty-cell">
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

                const toggleBtnClass = mat.activo ? "btns danger mat-row-btn" : "btns mat-row-btn";
                const toggleLabel = mat.activo ? "Desactivar" : "Reactivar";
                const usageCount = Number(mat.usage_count || 0);

                return `
                    <tr class="${mat.activo ? "" : "mat-row-inactive"}" data-id="${mat.id}">
                        <td class="mat-name-cell">${escapeHtml(mat.nombre)}</td>
                        <td class="mat-desc-cell">${escapeHtml(mat.descripcion || "-")}</td>
                        <td>${escapeHtml(mat.uso || "-")}</td>
                        <td>${compraBadge}</td>
                        <td class="mat-text-center">${statusBadge}</td>
                        <td class="mat-text-center">
                            <span class="mat-usage-pill" title="Clases de O.T. registradas con este material">${usageCount}</span>
                        </td>
                        <td class="mat-text-center">
                            <div class="mat-actions-group">
                                <button type="button" class="btns blue mat-row-btn btn-mat-edit" data-id="${mat.id}">
                                    Editar
                                </button>
                                <button type="button" class="${toggleBtnClass} btn-mat-toggle" data-id="${mat.id}">
                                    ${toggleLabel}
                                </button>
                            </div>
                        </td>
                    </tr>
                `;
            })
            .join("");
    };

    const openModal = (material = null) => {
        if (!modalOverlay || !form) return;
        form.reset();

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
        } else {
            modalTitle.textContent = "Nuevo Material";
            btnSubmitModal.textContent = "Guardar Material";
            inputId.value = "";
            if (usageWarning) usageWarning.hidden = true;
        }

        modalOverlay.hidden = false;
        modalOverlay.setAttribute("aria-hidden", "false");
        document.body.classList.add("mat-modal-open");
        requestAnimationFrame(() => {
            inputNombre?.focus({ preventScroll: true });
        });
    };

    const closeModal = () => {
        if (!modalOverlay) return;
        modalOverlay.hidden = true;
        modalOverlay.setAttribute("aria-hidden", "true");
        document.body.classList.remove("mat-modal-open");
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

    // Eventos de modal
    btnNuevo?.addEventListener("click", () => openModal(null));
    btnCloseModal?.addEventListener("click", closeModal);
    btnCancelModal?.addEventListener("click", closeModal);

    modalOverlay?.addEventListener("click", (e) => {
        if (e.target === modalOverlay) closeModal();
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape" && modalOverlay && !modalOverlay.hidden) {
            closeModal();
        }
    });

    // Envío de Alta / Modificación
    form?.addEventListener("submit", async (e) => {
        e.preventDefault();

        const nombre = (inputNombre?.value || "").trim();
        const descripcion = (inputDescripcion?.value || "").trim();
        const uso = (inputUso?.value || "").trim();
        const compra = (selectCompra?.value || "").trim();
        const editId = (inputId?.value || "").trim();

        if (!nombre) {
            window.gisToast?.("El nombre o grado del material es obligatorio.", "warning");
            inputNombre?.focus();
            return;
        }

        const isEdit = editId !== "";
        const url = isEdit ? buildRouteWithId(routes.updateTemplate, editId) : routes.store;
        const method = isEdit ? "PUT" : "POST";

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

        setLoading(true);
        btnSubmitModal.disabled = true;

        try {
            const response = await fetch(url, {
                method,
                headers: {
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({ nombre, descripcion, uso, compra }),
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

    // Delegación de eventos en la tabla (Editar / Desactivar / Reactivar)
    tbody?.addEventListener("click", async (e) => {
        const editBtn = e.target.closest(".btn-mat-edit");
        if (editBtn) {
            const id = editBtn.dataset.id;
            const mat = materiales.find((m) => String(m.id) === String(id));
            if (mat) openModal(mat);
            return;
        }

        const toggleBtn = e.target.closest(".btn-mat-toggle");
        if (toggleBtn) {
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
