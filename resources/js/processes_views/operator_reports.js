/**
 * Modificación de Reportes de Operadores y Control de Contingencias de Fechas
 * Diseño unificado con Catálogo de Materiales y Catálogo de Clases y Procesos
 * Acceso: Master (1), Supervisor (3), Sistemas (10)
 */

document.addEventListener("DOMContentLoaded", () => {
    const cfg = window.operatorReportsConfig || {};
    const routes = cfg.routes || {};
    const icons = cfg.icons || {};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";
    const loadingOverlay = document.getElementById("oprep-loading-overlay");
    const headerIcon = document.getElementById("oprep-header-icon");

    const state = {
        activeTab: "reports",
        reportsPage: 1,
        historyPage: 1,
        historyLoaded: false,
        allOperators: Array.isArray(cfg.operators) ? cfg.operators : [],
        reportsCache: new Map(),
    };

    const setLoading = (show) => {
        if (loadingOverlay) loadingOverlay.hidden = !show;
    };

    const toast = (msg, type = "info") => {
        if (typeof window.gisToast === "function") {
            window.gisToast(msg, type);
        } else if (typeof window.toastpremium === "function") {
            window.toastpremium(msg, type);
        } else {
            alert(msg);
        }
    };

    const escapeHtml = (str) => {
        if (str === null || str === undefined) return "";
        return String(str)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    };

    // ─────────────────────────────────────────────────────────────────────────
    // Tooltip flotante inteligente (exacto a Catálogo de Clases y Procesos)
    // ─────────────────────────────────────────────────────────────────────────
    const floatingTooltip = document.createElement("div");
    floatingTooltip.className = "oprep-floating-tooltip";
    floatingTooltip.setAttribute("role", "tooltip");
    floatingTooltip.setAttribute("aria-hidden", "true");
    document.body.appendChild(floatingTooltip);

    let tooltipHideTimer = null;
    let activeTooltipTarget = null;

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

    const showTooltip = (target, autoHideMs = 0) => {
        const text = target?.getAttribute("data-tooltip");
        if (!text) return;
        if (tooltipHideTimer) {
            clearTimeout(tooltipHideTimer);
            tooltipHideTimer = null;
        }
        activeTooltipTarget = target;
        floatingTooltip.textContent = text;
        floatingTooltip.classList.add("is-visible");
        floatingTooltip.setAttribute("aria-hidden", "false");
        positionTooltip(target);

        if (autoHideMs > 0) {
            tooltipHideTimer = setTimeout(() => hideTooltip(), autoHideMs);
        }
    };

    const hideTooltip = () => {
        if (tooltipHideTimer) {
            clearTimeout(tooltipHideTimer);
            tooltipHideTimer = null;
        }
        activeTooltipTarget = null;
        floatingTooltip.classList.remove("is-visible");
        floatingTooltip.setAttribute("aria-hidden", "true");
    };

    document.addEventListener("mouseover", (e) => {
        const el = e.target.closest(".oprep-action-icon-btn[data-tooltip]");
        if (el) showTooltip(el);
    });

    document.addEventListener("mouseout", (e) => {
        const el = e.target.closest(".oprep-action-icon-btn[data-tooltip]");
        if (el && (!e.relatedTarget || !el.contains(e.relatedTarget))) {
            hideTooltip();
        }
    });

    document.addEventListener("focusin", (e) => {
        const el = e.target.closest(".oprep-action-icon-btn[data-tooltip]");
        if (el) showTooltip(el);
    });

    document.addEventListener("focusout", (e) => {
        if (e.target.closest(".oprep-action-icon-btn[data-tooltip]")) hideTooltip();
    });

    document.addEventListener("click", (e) => {
        const disabledEl = e.target.closest(".oprep-action-delete-disabled[data-tooltip]");
        if (disabledEl) {
            e.preventDefault();
            showTooltip(disabledEl, 3200);
            return;
        }
        if (activeTooltipTarget && !e.target.closest(".oprep-action-icon-btn[data-tooltip]")) {
            hideTooltip();
        }
    });

    window.addEventListener("scroll", hideTooltip, true);
    window.addEventListener("resize", hideTooltip);

    // ─────────────────────────────────────────────────────────────────────────
    // Modales (Estilo Catálogo de Materiales, con hidden + freeze body)
    // ─────────────────────────────────────────────────────────────────────────
    const syncBodyModalClass = () => {
        const anyOpen = Array.from(document.querySelectorAll(".oprep-modal-overlay")).some((el) => !el.hidden);
        document.body.classList.toggle("oprep-modal-open", anyOpen);
    };

    const openModal = (id) => {
        hideTooltip();
        const el = document.getElementById(id);
        if (!el) return;
        el.hidden = false;
        el.setAttribute("aria-hidden", "false");
        syncBodyModalClass();
    };

    const closeModal = (id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.hidden = true;
        el.setAttribute("aria-hidden", "true");
        syncBodyModalClass();
    };

    document.querySelectorAll("[data-close-modal]").forEach((btn) => {
        btn.addEventListener("click", () => closeModal(btn.dataset.closeModal));
    });
    document.querySelectorAll(".oprep-modal-overlay").forEach((overlay) => {
        overlay.addEventListener("click", (e) => {
            if (e.target === overlay) closeModal(overlay.id);
        });
    });
    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            document.querySelectorAll(".oprep-modal-overlay").forEach((ov) => {
                if (!ov.hidden) closeModal(ov.id);
            });
        }
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Navegación por Pestañas (Con cambio de ícono de cabecera)
    // ─────────────────────────────────────────────────────────────────────────
    document.querySelectorAll(".oprep-tab-btn").forEach((tabBtn) => {
        tabBtn.addEventListener("click", () => {
            const target = tabBtn.dataset.tab;
            state.activeTab = target;
            hideTooltip();

            document.querySelectorAll(".oprep-tab-btn").forEach((b) => {
                const active = b.dataset.tab === target;
                b.classList.toggle("active", active);
                b.setAttribute("aria-selected", active ? "true" : "false");
            });
            document.querySelectorAll(".oprep-tab-panel").forEach((panel) => {
                panel.classList.toggle("active", panel.id === `tab-${target}`);
            });

            if (headerIcon) {
                if (target === "history" && icons.tabHistory) {
                    headerIcon.src = icons.tabHistory;
                } else if (target === "contingencies" && icons.tabContingencies) {
                    headerIcon.src = icons.tabContingencies;
                } else if (icons.tabReports) {
                    headerIcon.src = icons.tabReports;
                }
            }

            if (target === "history" && !state.historyLoaded) {
                loadHistory(1);
            } else if (target === "contingencies") {
                loadContingencies();
            }
        });
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Listado de Reportes de Operadores
    // ─────────────────────────────────────────────────────────────────────────
    async function loadReports(page = 1) {
        state.reportsPage = page;
        const tbody = document.getElementById("reportsTableBody");
        const badge = document.getElementById("reportsResultsBadge");
        if (tbody) {
            tbody.innerHTML = `<tr><td colspan="9" class="oprep-empty-cell">Consultando reportes...</td></tr>`;
        }

        const params = new URLSearchParams({
            page: String(page),
            per_page: "25",
            search: document.getElementById("fRepSearch")?.value.trim() || "",
            ot: document.getElementById("fRepOt")?.value.trim() || "",
            fecha_inicio: document.getElementById("fRepStart")?.value || "",
            fecha_fin: document.getElementById("fRepEnd")?.value || "",
            proceso: document.getElementById("fRepProcess")?.value || "Todos",
            maquina: document.getElementById("fRepMachine")?.value || "Todas",
            estado_filtro: document.getElementById("fRepEstado")?.value || "all",
        });

        try {
            const res = await fetch(`${routes.list}?${params.toString()}`, {
                headers: { Accept: "application/json" },
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || "Error al cargar reportes");
            }

            const rows = json.data || [];
            const pag = json.pagination || { current_page: 1, last_page: 1, total: 0 };

            if (badge) badge.textContent = `${pag.total} Resultados`;
            const tabBadge = document.getElementById("badgeReportsCount");
            if (tabBadge) tabBadge.textContent = String(pag.total);

            state.reportsCache.clear();
            rows.forEach((r) => state.reportsCache.set(r.id, r));

            if (!rows.length) {
                tbody.innerHTML = `<tr><td colspan="9" class="oprep-empty-cell">No se encontraron reportes con los filtros seleccionados.</td></tr>`;
            } else {
                tbody.innerHTML = rows.map((r) => {
                    const badges = [];
                    badges.push(r.is_active
                        ? `<span class="oprep-badge is-active">Activo</span>`
                        : `<span class="oprep-badge is-closed">Cerrado</span>`
                    );
                    if (r.modifications_count > 0) {
                        badges.push(`<span class="oprep-badge is-modified" title="Última edición: ${escapeHtml(r.last_modified_at || "")} por ${escapeHtml(r.last_modified_by || "")}">Modificado (${r.modifications_count})</span>`);
                    }
                    if (r.is_backdated) {
                        badges.push(`<span class="oprep-badge is-backdated">Extemporáneo</span>`);
                    }

                    // Botón Editar (ícono oficial)
                    const editBtnHtml = `<button type="button" class="oprep-action-icon-btn oprep-action-edit" data-action="edit" data-id="${r.id}" data-tooltip="Editar reporte" aria-label="Editar reporte"><img src="${icons.edit}" alt="Editar"></button>`;

                    // Botón Historial (solo si tiene cambios o es extemporáneo)
                    const historyBtnHtml = (r.modifications_count > 0 || r.is_backdated)
                        ? `<button type="button" class="oprep-action-icon-btn oprep-action-history" data-action="history" data-id="${r.id}" data-tooltip="Ver historial de auditoría" aria-label="Ver historial"><img src="${icons.history}" alt="Historial"></button>`
                        : "";

                    // Regla exacta de Catálogo de Clases y Procesos para botón Eliminar:
                    // Si es vacío (0 piezas) -> ícono rojo activo; si tiene piezas -> ícono shadow deshabilitado con tooltip explicativo.
                    const piezasLabel = r.resultado === 1 ? "1 pieza registrada" : `${r.resultado} piezas registradas`;
                    const deleteDisabledTip = `El reporte no se puede eliminar ya que cuenta con ${piezasLabel}.`;
                    const deleteBtnHtml = r.can_delete_hint
                        ? `<button type="button" class="oprep-action-icon-btn oprep-action-delete" data-action="delete" data-id="${r.id}" data-tooltip="Eliminar reporte vacío" aria-label="Eliminar reporte vacío"><img src="${icons.delete}" alt="Eliminar"></button>`
                        : `<span class="oprep-action-icon-btn oprep-action-delete-disabled" role="button" tabindex="0" aria-disabled="true" data-tooltip="${escapeHtml(deleteDisabledTip)}" aria-label="${escapeHtml(deleteDisabledTip)}"><img src="${icons.deleteDisabled || icons.delete}" alt="Eliminación bloqueada"></span>`;

                    return `
                        <tr>
                            <td class="oprep-text-center"><strong>${escapeHtml(r.fecha_display)}</strong></td>
                            <td>
                                <div class="oprep-cell-stack">
                                    <span class="oprep-cell-main">${escapeHtml(r.turno_label)}</span>
                                    <span class="oprep-cell-sub">${escapeHtml(r.h_inicio)} – ${escapeHtml(r.h_termino)}</span>
                                </div>
                            </td>
                            <td>
                                <div class="oprep-cell-stack">
                                    <span class="oprep-cell-main">${escapeHtml(r.operador_nombre)}</span>
                                    <span class="oprep-cell-sub">Matrícula: ${escapeHtml(r.id_usuario)}</span>
                                </div>
                            </td>
                            <td>
                                <div class="oprep-cell-stack">
                                    <span class="oprep-cell-main">OT ${escapeHtml(r.id_ot)}</span>
                                    <span class="oprep-cell-sub">${escapeHtml(r.clase || r.moldura || "---")}</span>
                                </div>
                            </td>
                            <td>${escapeHtml(r.proceso)}</td>
                            <td class="oprep-text-center"><strong>${escapeHtml(r.maquina_display)}</strong></td>
                            <td class="oprep-text-center">
                                <span class="oprep-cell-main">${r.resultado} / ${r.meta}</span>
                            </td>
                            <td class="oprep-text-center"><div class="oprep-badges-wrap">${badges.join("")}</div></td>
                            <td class="oprep-text-center">
                                <div class="oprep-actions-group">
                                    ${editBtnHtml}
                                    ${historyBtnHtml}
                                    ${deleteBtnHtml}
                                </div>
                            </td>
                        </tr>
                    `;
                }).join("");
            }

            renderPagination("reportsPagination", pag, loadReports);
        } catch (err) {
            if (tbody) {
                tbody.innerHTML = `<tr><td colspan="9" class="oprep-empty-cell">Error: ${escapeHtml(err.message)}</td></tr>`;
            }
            toast(err.message, "error");
        }
    }

    function renderPagination(containerId, pag, onPageChange) {
        const container = document.getElementById(containerId);
        if (!container) return;
        if (!pag || pag.last_page <= 1) {
            container.innerHTML = pag && pag.total > 0
                ? `<span>Mostrando ${pag.total} registro(s)</span>`
                : "";
            return;
        }

        container.innerHTML = `
            <span>Página ${pag.current_page} de ${pag.last_page} (${pag.total} registros)</span>
            <div class="oprep-pagination-btns">
                <button type="button" class="btns blue oprep-btn-compact" data-page="${pag.current_page - 1}" ${pag.current_page <= 1 ? "disabled" : ""}>Anterior</button>
                <button type="button" class="btns blue oprep-btn-compact" data-page="${pag.current_page + 1}" ${pag.current_page >= pag.last_page ? "disabled" : ""}>Siguiente</button>
            </div>
        `;
        container.querySelectorAll("button[data-page]").forEach((btn) => {
            btn.addEventListener("click", () => {
                const targetPage = parseInt(btn.dataset.page, 10);
                if (targetPage >= 1 && targetPage <= pag.last_page) {
                    onPageChange(targetPage);
                }
            });
        });
    }

    // Delegación de eventos en tabla de reportes
    document.getElementById("reportsTableBody")?.addEventListener("click", (e) => {
        const btn = e.target.closest("button[data-action]");
        if (!btn) return;
        const metaId = parseInt(btn.dataset.id, 10);
        const action = btn.dataset.action;

        if (action === "edit") openEditModal(metaId);
        else if (action === "delete") openDeleteModal(metaId);
        else if (action === "history") openReportHistoryModal(metaId);
    });

    // Filtros de reportes
    document.getElementById("btnSearchReports")?.addEventListener("click", () => loadReports(1));
    document.getElementById("btnClearReports")?.addEventListener("click", () => {
        ["fRepSearch", "fRepOt", "fRepStart", "fRepEnd"].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = "";
        });
        const p = document.getElementById("fRepProcess");
        const m = document.getElementById("fRepMachine");
        const e = document.getElementById("fRepEstado");
        if (p) p.value = "Todos";
        if (m) m.value = "Todas";
        if (e) e.value = "all";
        loadReports(1);
    });

    ["fRepSearch", "fRepOt"].forEach((id) => {
        document.getElementById(id)?.addEventListener("keydown", (e) => {
            if (e.key === "Enter") {
                e.preventDefault();
                loadReports(1);
            }
        });
    });

    ["fRepStart", "fRepEnd", "fRepProcess", "fRepMachine", "fRepEstado"].forEach((id) => {
        document.getElementById(id)?.addEventListener("change", () => loadReports(1));
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Modal de Edición de Reporte
    // ─────────────────────────────────────────────────────────────────────────
    const editOperatorFilter = document.getElementById("editOperatorFilter");
    const editOperadorSelect = document.getElementById("editOperador");

    function populateOperatorSelect(filterText = "", selectedMatricula = "") {
        if (!editOperadorSelect) return;
        const term = filterText.trim().toLowerCase();
        const filtered = state.allOperators.filter((op) => {
            if (!term) return true;
            return `${op.matricula} ${op.nombre}`.toLowerCase().includes(term);
        });

        if (selectedMatricula && !filtered.some((op) => op.matricula === selectedMatricula)) {
            const existing = state.allOperators.find((op) => op.matricula === selectedMatricula);
            filtered.unshift(existing || { matricula: selectedMatricula, nombre: selectedMatricula });
        }

        editOperadorSelect.innerHTML = filtered
            .map((op) => `<option value="${escapeHtml(op.matricula)}" ${op.matricula === selectedMatricula ? "selected" : ""}>${escapeHtml(op.matricula)} — ${escapeHtml(op.nombre)}</option>`)
            .join("");
    }

    editOperatorFilter?.addEventListener("input", () => {
        populateOperatorSelect(editOperatorFilter.value, editOperadorSelect?.value || "");
    });

    document.querySelectorAll(".oprep-shift-presets .oprep-preset-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            const startEl = document.getElementById("editHoraInicio");
            const endEl = document.getElementById("editHoraTermino");
            if (startEl) startEl.value = btn.dataset.start;
            if (endEl) endEl.value = btn.dataset.end;
            document.querySelectorAll(".oprep-shift-presets .oprep-preset-btn").forEach((b) => b.classList.toggle("is-selected", b === btn));
        });
    });

    document.querySelectorAll("#editCategoryPills .oprep-cat-pill").forEach((pill) => {
        pill.addEventListener("click", () => {
            const hiddenCat = document.getElementById("editReasonCategory");
            if (hiddenCat) hiddenCat.value = pill.dataset.category;
            document.querySelectorAll("#editCategoryPills .oprep-cat-pill").forEach((p) => p.classList.toggle("is-selected", p === pill));
        });
    });

    async function openEditModal(metaId) {
        setLoading(true);
        try {
            const res = await fetch(`${routes.detailBase}/${metaId}/detail`, {
                headers: { Accept: "application/json" },
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || "No se pudo cargar el reporte");

            const r = json.report;
            document.getElementById("editMetaId").value = r.id;
            document.getElementById("editModalTitle").textContent = `Editar Reporte #${r.id}`;
            document.getElementById("editModalSubtitle").textContent = `OT ${r.id_ot} · ${r.clase || "Sin clase"} · ${r.proceso}`;

            const banner = document.getElementById("editIntegrityBanner");
            if (r.has_pieces) {
                banner.className = "oprep-usage-warning";
                banner.innerHTML = `<strong>Trazabilidad histórica:</strong> Este reporte ya cuenta con <strong>${r.pieces_count} pieza(s) registrada(s)</strong> (avance: ${r.resultado}). <strong>O.T., Clase y Proceso</strong> están protegidos; puedes corregir Fecha, Turno/Horario, Máquina y reasignar Operador.`;
            } else {
                banner.className = "oprep-usage-warning is-empty";
                banner.innerHTML = `<strong>Reporte sin piezas capturadas (0 piezas):</strong> Puedes corregir Fecha, Turno/Horario, Máquina, Operador y Proceso de forma segura.`;
            }

            document.getElementById("editFecha").value = r.fecha || "";
            document.getElementById("editHoraInicio").value = r.h_inicio || "";
            document.getElementById("editHoraTermino").value = r.h_termino || "";
            document.getElementById("editMaquina").value = r.maquina || "";
            if (editOperatorFilter) editOperatorFilter.value = "";
            populateOperatorSelect("", r.id_usuario);

            const procSelect = document.getElementById("editProceso");
            const procHint = document.getElementById("editProcessLockHint");
            if (procSelect) {
                if (!Array.from(procSelect.options).some((o) => o.value === r.proceso)) {
                    const opt = document.createElement("option");
                    opt.value = r.proceso;
                    opt.textContent = r.proceso;
                    procSelect.appendChild(opt);
                }
                procSelect.value = r.proceso;
                procSelect.disabled = r.has_pieces;
            }
            if (procHint) {
                procHint.textContent = r.has_pieces ? "(Bloqueado: contiene piezas)" : "(Editable)";
            }

            document.querySelectorAll(".oprep-shift-presets .oprep-preset-btn").forEach((b) => {
                b.classList.toggle("is-selected", b.dataset.start === r.h_inicio && b.dataset.end === r.h_termino);
            });
            document.getElementById("editReasonCategory").value = "error_fecha";
            document.querySelectorAll("#editCategoryPills .oprep-cat-pill").forEach((p) => {
                p.classList.toggle("is-selected", p.dataset.category === "error_fecha");
            });
            document.getElementById("editReasonDetail").value = "";

            openModal("modalEditReport");
        } catch (err) {
            toast(err.message, "error");
        } finally {
            setLoading(false);
        }
    }

    document.getElementById("formEditReport")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const metaId = document.getElementById("editMetaId").value;
        const category = document.getElementById("editReasonCategory").value;
        const detail = document.getElementById("editReasonDetail").value.trim();

        if (!category) {
            toast("Selecciona una categoría de motivo.", "warning");
            return;
        }
        if (detail.length < 10) {
            toast("La descripción del motivo debe tener al menos 10 caracteres.", "warning");
            return;
        }

        const btn = document.getElementById("btnSubmitEditReport");
        if (btn) btn.disabled = true;
        setLoading(true);

        try {
            const payload = {
                fecha: document.getElementById("editFecha").value,
                h_inicio: document.getElementById("editHoraInicio").value,
                h_termino: document.getElementById("editHoraTermino").value,
                maquina: document.getElementById("editMaquina").value.trim(),
                id_usuario: document.getElementById("editOperador").value,
                proceso: document.getElementById("editProceso").disabled ? null : document.getElementById("editProceso").value,
                reason_category: category,
                reason_detail: detail,
            };

            const res = await fetch(`${routes.detailBase}/${metaId}`, {
                method: "PUT",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                throw new Error(firstErr || json.message || "No se pudo guardar la modificación.");
            }

            toast(json.message || "Reporte actualizado.", "success");
            closeModal("modalEditReport");
            loadReports(state.reportsPage);
            if (state.historyLoaded) loadHistory(1);
        } catch (err) {
            toast(err.message, "error");
        } finally {
            if (btn) btn.disabled = false;
            setLoading(false);
        }
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Modal de Eliminación de Reporte Vacío (0 piezas)
    // ─────────────────────────────────────────────────────────────────────────
    function openDeleteModal(metaId) {
        const r = state.reportsCache.get(metaId);
        if (!r) return;

        document.getElementById("deleteMetaId").value = r.id;
        document.getElementById("deleteModalSubtitle").textContent = `Reporte #${r.id} · OT ${r.id_ot}`;
        document.getElementById("deleteSummaryBox").innerHTML = `
            Se eliminará permanentemente el reporte vacío <strong>#${r.id}</strong>:<br>
            <strong>Operador:</strong> ${escapeHtml(r.operador_nombre)} (${escapeHtml(r.id_usuario)})<br>
            <strong>Fecha / Turno:</strong> ${escapeHtml(r.fecha_display)} · ${escapeHtml(r.h_inicio)} – ${escapeHtml(r.h_termino)}<br>
            <strong>O.T. / Proceso / Máquina:</strong> OT ${escapeHtml(r.id_ot)} · ${escapeHtml(r.proceso)} · Máq. ${escapeHtml(r.maquina_display)}<br>
            <small>Se conservará un respaldo completo en la bitácora de auditoría.</small>
        `;
        document.getElementById("deleteReasonCategory").value = "reporte_duplicado";
        document.getElementById("deleteReasonDetail").value = "";
        openModal("modalDeleteReport");
    }

    document.getElementById("formDeleteReport")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const metaId = document.getElementById("deleteMetaId").value;
        const detail = document.getElementById("deleteReasonDetail").value.trim();

        if (detail.length < 10) {
            toast("Describe el motivo de eliminación (mínimo 10 caracteres).", "warning");
            return;
        }

        const btn = document.getElementById("btnSubmitDeleteReport");
        if (btn) btn.disabled = true;
        setLoading(true);

        try {
            const res = await fetch(`${routes.detailBase}/${metaId}`, {
                method: "DELETE",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({
                    reason_category: document.getElementById("deleteReasonCategory").value,
                    reason_detail: detail,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                throw new Error(firstErr || json.message || "No se pudo eliminar el reporte.");
            }

            toast(json.message || "Reporte vacío eliminado.", "success");
            closeModal("modalDeleteReport");
            loadReports(state.reportsPage);
            if (state.historyLoaded) loadHistory(1);
        } catch (err) {
            toast(err.message, "error");
        } finally {
            if (btn) btn.disabled = false;
            setLoading(false);
        }
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Renderizado de Tarjetas de Auditoría (Modal Individual + Pestaña Global)
    // ─────────────────────────────────────────────────────────────────────────
    function renderAuditCard(item) {
        const typeBadge = item.action_type === "deleted"
            ? `<span class="oprep-badge is-deleted">Eliminado</span>`
            : item.action_type === "backdated_created"
                ? `<span class="oprep-badge is-backdated">Extemporáneo (Contingencia)</span>`
                : `<span class="oprep-badge is-modified">Modificado</span>`;

        const cardModClass = item.action_type === "deleted"
            ? "is-deleted"
            : item.action_type === "backdated_created"
                ? "is-backdated"
                : "";

        let bodyDiffHtml = "";
        if (item.action_type === "updated" && Array.isArray(item.diffs) && item.diffs.length) {
            bodyDiffHtml = `
                <div class="oprep-diffs-grid">
                    ${item.diffs.map((d) => `
                        <span class="oprep-diff-pill">
                            <span class="oprep-diff-field">${escapeHtml(d.field)}:</span>
                            <span class="oprep-diff-old">${escapeHtml(d.old)}</span>
                            <span class="oprep-diff-arrow">→</span>
                            <span class="oprep-diff-new">${escapeHtml(d.new)}</span>
                        </span>
                    `).join("")}
                </div>
            `;
        } else if (item.action_type === "deleted" && item.old_values) {
            const ov = item.old_values;
            bodyDiffHtml = `
                <div class="oprep-diffs-grid">
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Fecha:</span> ${escapeHtml(ov.fecha || "---")}</span>
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Turno:</span> ${escapeHtml(ov.h_inicio || "")} – ${escapeHtml(ov.h_termino || "")}</span>
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Máquina:</span> ${escapeHtml(String(ov.maquina || "---").replace(/_/g, " y "))}</span>
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Operador:</span> ${escapeHtml(ov.id_usuario || "---")}</span>
                </div>
            `;
        } else if (item.action_type === "backdated_created" && item.new_values) {
            const nv = item.new_values;
            bodyDiffHtml = `
                <div class="oprep-diffs-grid">
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Fecha capturada:</span> <strong>${escapeHtml(nv.fecha || "---")}</strong></span>
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Turno:</span> ${escapeHtml(nv.h_inicio || "")} – ${escapeHtml(nv.h_termino || "")}</span>
                    <span class="oprep-diff-pill"><span class="oprep-diff-field">Máquina:</span> ${escapeHtml(String(nv.maquina || "---").replace(/_/g, " y "))}</span>
                </div>
            `;
        }

        return `
            <div class="oprep-history-card ${cardModClass}">
                <div class="oprep-history-top">
                    <div class="oprep-history-meta">
                        ${typeBadge}
                        <span>Reporte #${item.meta_id}</span>
                        <span>· OT ${escapeHtml(item.ot)}</span>
                        <span>· ${escapeHtml(item.proceso)}</span>
                        <span>· Operador: ${escapeHtml(item.operator_matricula)}</span>
                    </div>
                    <div class="oprep-cell-sub">
                        ${escapeHtml(item.created_at_display)} · Por: <strong>${escapeHtml(item.modified_by_name)} (${escapeHtml(item.modified_by_matricula)})</strong>
                    </div>
                </div>
                ${bodyDiffHtml}
                <div class="oprep-reason-quote">
                    <strong>${escapeHtml(item.reason_category_label)}:</strong> ${escapeHtml(item.reason_detail)}
                </div>
            </div>
        `;
    }

    async function openReportHistoryModal(metaId) {
        const container = document.getElementById("reportHistoryContent");
        document.getElementById("historyModalTitle").textContent = `Historial del Reporte #${metaId}`;
        document.getElementById("historyModalSubtitle").textContent = "Cargando trazabilidad...";
        if (container) container.innerHTML = `<div class="oprep-empty-cell">Consultando historial...</div>`;
        openModal("modalReportHistory");

        try {
            const res = await fetch(`${routes.detailBase}/${metaId}/detail`, {
                headers: { Accept: "application/json" },
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || "Error al cargar historial");

            const r = json.report;
            document.getElementById("historyModalSubtitle").textContent = `OT ${r.id_ot} · ${r.proceso} · Operador ${r.id_usuario} (${r.operador_nombre})`;

            const hist = json.history || [];
            if (!hist.length) {
                container.innerHTML = `<div class="oprep-empty-cell">Este reporte no tiene modificaciones registradas.</div>`;
            } else {
                container.innerHTML = hist.map(renderAuditCard).join("");
            }
        } catch (err) {
            if (container) container.innerHTML = `<div class="oprep-empty-cell">Error: ${escapeHtml(err.message)}</div>`;
        }
    }

    async function loadHistory(page = 1) {
        state.historyPage = page;
        state.historyLoaded = true;
        const container = document.getElementById("historyListContainer");
        const badge = document.getElementById("historyResultsBadge");
        if (container) container.innerHTML = `<div class="oprep-empty-cell">Consultando bitácora...</div>`;

        const params = new URLSearchParams({
            page: String(page),
            per_page: "20",
            search: document.getElementById("fHistSearch")?.value.trim() || "",
            ot: document.getElementById("fHistOt")?.value.trim() || "",
            action_type: document.getElementById("fHistAction")?.value || "all",
            reason_category: document.getElementById("fHistCategory")?.value || "all",
            fecha_inicio: document.getElementById("fHistStart")?.value || "",
            fecha_fin: document.getElementById("fHistEnd")?.value || "",
        });

        try {
            const res = await fetch(`${routes.history}?${params.toString()}`, {
                headers: { Accept: "application/json" },
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || "Error al cargar historial");

            const rows = json.data || [];
            const pag = json.pagination || { current_page: 1, last_page: 1, total: 0 };

            if (badge) badge.textContent = `${pag.total} Eventos`;
            const tabBadge = document.getElementById("badgeHistoryCount");
            if (tabBadge) tabBadge.textContent = String(pag.total);

            if (!rows.length) {
                container.innerHTML = `<div class="oprep-empty-cell">No hay eventos de auditoría con los filtros seleccionados.</div>`;
            } else {
                container.innerHTML = rows.map(renderAuditCard).join("");
            }
            renderPagination("historyPagination", pag, loadHistory);
        } catch (err) {
            if (container) container.innerHTML = `<div class="oprep-empty-cell">Error: ${escapeHtml(err.message)}</div>`;
        }
    }

    document.getElementById("btnSearchHistory")?.addEventListener("click", () => loadHistory(1));
    document.getElementById("btnClearHistory")?.addEventListener("click", () => {
        ["fHistSearch", "fHistOt", "fHistStart", "fHistEnd"].forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.value = "";
        });
        const a = document.getElementById("fHistAction");
        const c = document.getElementById("fHistCategory");
        if (a) a.value = "all";
        if (c) c.value = "all";
        loadHistory(1);
    });

    // ─────────────────────────────────────────────────────────────────────────
    // 6. Control de Ventanas de Contingencia (Fechas Anteriores)
    // ─────────────────────────────────────────────────────────────────────────
    async function loadContingencies() {
        try {
            const res = await fetch(routes.contingenciesList, {
                headers: { Accept: "application/json" },
            });
            const json = await res.json();
            if (!res.ok || !json.success) return;

            const active = json.active || [];
            const history = json.history || [];

            const tabBadge = document.getElementById("badgeContingenciesCount");
            if (tabBadge) tabBadge.textContent = String(active.length);

            const statusContent = document.getElementById("contingencyStatusContent");
            if (statusContent) {
                if (!active.length) {
                    statusContent.innerHTML = `
                        <span class="oprep-status-pill is-locked">
                            <span class="oprep-status-dot"></span>
                            <span>BLOQUEO ACTIVO — Operadores solo pueden registrar fecha de HOY (y ayer en Turno Noche 00:00–06:30)</span>
                        </span>
                    `;
                } else {
                    statusContent.innerHTML = active.map((c) => {
                        const scopeText = c.scope === "global"
                            ? "Toda la planta"
                            : `Operadores (${(c.allowed_matriculas || []).join(", ")})`;
                        return `
                            <div class="oprep-active-window-row">
                                <div class="oprep-active-window-info">
                                    <span class="oprep-status-pill is-active-cont">
                                        <span class="oprep-status-dot"></span>
                                        <span>CONTINGENCIA ACTIVA (${c.remaining_minutes} min restantes)</span>
                                    </span>
                                    <span><strong>Desde:</strong> ${escapeHtml(c.min_allowed_date_display)}</span>
                                    <span><strong>Hasta:</strong> ${escapeHtml(c.expires_at_display)}</span>
                                    <span><strong>Alcance:</strong> ${escapeHtml(scopeText)}</span>
                                    <span><strong>Motivo:</strong> ${escapeHtml(c.reason)}</span>
                                </div>
                                <button type="button" class="btns danger oprep-btn-compact" data-revoke-id="${c.id}">Desactivar ahora</button>
                            </div>
                        `;
                    }).join("");
                }
            }

            const activeGrid = document.getElementById("activeContingenciesGrid");
            if (activeGrid) {
                if (!active.length) {
                    activeGrid.innerHTML = `<div class="oprep-empty-cell" style="grid-column: 1 / -1;">No hay ventanas de contingencia activas. Los operadores están restringidos a la fecha actual del servidor.</div>`;
                } else {
                    activeGrid.innerHTML = active.map((c) => {
                        const scopeText = c.scope === "global"
                            ? "Toda la planta"
                            : `Operadores: ${(c.allowed_matriculas || []).join(", ")}`;
                        return `
                            <div class="oprep-cont-card">
                                <div class="oprep-history-top">
                                    <span class="oprep-badge is-backdated">Activa · ${c.remaining_minutes} min restantes</span>
                                    <button type="button" class="btns danger oprep-btn-compact" data-revoke-id="${c.id}">Desactivar</button>
                                </div>
                                <div><strong>Fechas permitidas:</strong> ${escapeHtml(c.min_allowed_date_display)} a Hoy</div>
                                <div><strong>Alcance:</strong> ${escapeHtml(scopeText)}</div>
                                <div><strong>Vence:</strong> ${escapeHtml(c.expires_at_display)} · <strong>Reportes creados:</strong> ${c.reports_created_count}</div>
                                <div class="oprep-cell-sub">Autorizó: ${escapeHtml(c.enabled_by_name)} (${escapeHtml(c.enabled_by_matricula)})</div>
                                <div class="oprep-reason-quote">${escapeHtml(c.reason)}</div>
                            </div>
                        `;
                    }).join("");
                }
            }

            const histBody = document.getElementById("contingenciesHistoryBody");
            if (histBody) {
                if (!history.length) {
                    histBody.innerHTML = `<tr><td colspan="8" class="oprep-empty-cell">Sin historial de contingencias previas.</td></tr>`;
                } else {
                    histBody.innerHTML = history.map((c) => {
                        const stBadge = c.status === "revoked"
                            ? `<span class="oprep-badge is-deleted">Desactivada</span>`
                            : `<span class="oprep-badge is-closed">Expirada</span>`;
                        const scopeText = c.scope === "global"
                            ? "Toda la planta"
                            : (c.allowed_matriculas || []).join(", ");
                        return `
                            <tr>
                                <td class="oprep-text-center">#${c.id}</td>
                                <td class="oprep-text-center">${stBadge}</td>
                                <td>${escapeHtml(c.enabled_by_name)}<br><span class="oprep-cell-sub">${escapeHtml(c.enabled_by_matricula)}</span></td>
                                <td>${escapeHtml(scopeText)}</td>
                                <td class="oprep-text-center">${escapeHtml(c.min_allowed_date_display)}</td>
                                <td>${escapeHtml(c.created_at_display)} → ${escapeHtml(c.revoked_at_display || c.expires_at_display)}</td>
                                <td class="oprep-text-center"><strong>${c.reports_created_count}</strong></td>
                                <td>${escapeHtml(c.reason)}</td>
                            </tr>
                        `;
                    }).join("");
                }
            }
        } catch (err) {
            console.error(err);
        }
    }

    document.addEventListener("click", async (e) => {
        const revokeBtn = e.target.closest("button[data-revoke-id]");
        if (!revokeBtn) return;
        const id = revokeBtn.dataset.revokeId;

        const confirmed = typeof window.gisConfirm === "function"
            ? await window.gisConfirm({
                title: "Desactivar contingencia de fechas",
                text: "Al desactivarla, los operadores volverán a quedar restringidos a la fecha actual del servidor de inmediato.",
                confirmButtonText: "Desactivar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#9c0303",
            })
            : { isConfirmed: confirm("¿Desactivar esta ventana de contingencia ahora?") };

        if (!confirmed.isConfirmed) return;

        setLoading(true);
        try {
            const res = await fetch(`${routes.contingenciesBase}/${id}/revoke`, {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || "Error al desactivar");
            toast(json.message || "Contingencia desactivada.", "success");
            loadContingencies();
        } catch (err) {
            toast(err.message, "error");
        } finally {
            setLoading(false);
        }
    });

    function setMinDateDaysBack(days) {
        const base = cfg.serverToday ? new Date(`${cfg.serverToday}T12:00:00`) : new Date();
        base.setDate(base.getDate() - days);
        const iso = `${base.getFullYear()}-${String(base.getMonth() + 1).padStart(2, "0")}-${String(base.getDate()).padStart(2, "0")}`;
        const input = document.getElementById("contMinDate");
        if (input) input.value = iso;
    }

    function openContingencyModal() {
        document.getElementById("contDurationMinutes").value = "60";
        document.querySelectorAll("#contingencyDurationPills .oprep-preset-btn").forEach((b) => {
            b.classList.toggle("is-selected", b.dataset.minutes === "60");
        });
        setMinDateDaysBack(1);
        document.getElementById("contScope").value = "global";
        document.getElementById("contOperatorsWrapper").style.display = "none";
        document.getElementById("contReason").value = "";
        document.querySelectorAll("#contOpChecklist input[type='checkbox']").forEach((cb) => {
            cb.checked = false;
        });
        openModal("modalContingency");
    }

    document.getElementById("btnOpenContingencyModal")?.addEventListener("click", openContingencyModal);
    document.getElementById("btnOpenContingencyModal2")?.addEventListener("click", openContingencyModal);

    document.querySelectorAll("#contingencyDurationPills .oprep-preset-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            document.getElementById("contDurationMinutes").value = btn.dataset.minutes;
            document.querySelectorAll("#contingencyDurationPills .oprep-preset-btn").forEach((b) => {
                b.classList.toggle("is-selected", b === btn);
            });
        });
    });

    document.querySelectorAll(".oprep-quick-dates .oprep-mini-btn").forEach((btn) => {
        btn.addEventListener("click", () => {
            setMinDateDaysBack(parseInt(btn.dataset.daysBack, 10));
        });
    });

    document.getElementById("contScope")?.addEventListener("change", (e) => {
        document.getElementById("contOperatorsWrapper").style.display = e.target.value === "operators" ? "flex" : "none";
    });

    document.getElementById("contOpSearch")?.addEventListener("input", (e) => {
        const q = e.target.value.trim().toLowerCase();
        document.querySelectorAll("#contOpChecklist .oprep-op-check-item").forEach((item) => {
            const hay = item.dataset.search || "";
            item.style.display = !q || hay.includes(q) ? "flex" : "none";
        });
    });

    document.getElementById("formContingency")?.addEventListener("submit", async (e) => {
        e.preventDefault();
        const scope = document.getElementById("contScope").value;
        const reason = document.getElementById("contReason").value.trim();
        const matriculas = Array.from(document.querySelectorAll("#contOpChecklist input[type='checkbox']:checked")).map((cb) => cb.value);

        if (scope === "operators" && !matriculas.length) {
            toast("Selecciona al menos un operador autorizado.", "warning");
            return;
        }
        if (reason.length < 10) {
            toast("Indica el motivo de la contingencia (mínimo 10 caracteres).", "warning");
            return;
        }

        const btn = document.getElementById("btnSubmitContingency");
        if (btn) btn.disabled = true;
        setLoading(true);

        try {
            const res = await fetch(routes.contingenciesStore, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                },
                body: JSON.stringify({
                    duration_minutes: parseInt(document.getElementById("contDurationMinutes").value, 10),
                    min_allowed_date: document.getElementById("contMinDate").value,
                    scope,
                    allowed_matriculas: scope === "operators" ? matriculas : [],
                    reason,
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                const firstErr = json.errors ? Object.values(json.errors).flat()[0] : null;
                throw new Error(firstErr || json.message || "No se pudo activar la contingencia.");
            }

            toast(json.message || "Ventana de contingencia activada.", "success");
            closeModal("modalContingency");
            loadContingencies();
        } catch (err) {
            toast(err.message, "error");
        } finally {
            if (btn) btn.disabled = false;
            setLoading(false);
        }
    });

    // Carga inicial
    loadReports(1);
    loadContingencies();
});
