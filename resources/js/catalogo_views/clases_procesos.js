document.addEventListener('DOMContentLoaded', () => {
    let clases = Array.isArray(window.catalogoClasesInitial) ? [...window.catalogoClasesInitial] : [];
    let procesos = Array.isArray(window.catalogoProcesosInitial) ? [...window.catalogoProcesosInitial] : [];
    const routes = window.catalogoRoutes || {};
    const icons = window.catalogoIcons || {};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Elementos de pestañas y botones de cabecera
    const tabBtns = document.querySelectorAll('.cat-tab-btn');
    const headerIcon = document.getElementById('cat-header-icon');
    const btnNuevaClase = document.getElementById('btn-nueva-clase');
    const btnNuevoProceso = document.getElementById('btn-nuevo-proceso');
    const tabCountClases = document.getElementById('tab-count-clases');
    const tabCountProcesos = document.getElementById('tab-count-procesos');

    // Filtros Clases
    const clSearch = document.getElementById('cl-search');
    const clFilterProcs = document.getElementById('cl-filter-procesos');
    const clFilterEstado = document.getElementById('cl-filter-estado');
    const btnClLimpiar = document.getElementById('btn-cl-limpiar');
    const clTbody = document.getElementById('cl-tbody');
    const clActiveBadge = document.getElementById('cl-active-badge');
    const clResultsBadge = document.getElementById('cl-results-badge');

    // Filtros Procesos
    const prSearch = document.getElementById('pr-search');
    const prFilterTipo = document.getElementById('pr-filter-tipo');
    const prFilterEstado = document.getElementById('pr-filter-estado');
    const btnPrLimpiar = document.getElementById('btn-pr-limpiar');
    const prTbody = document.getElementById('pr-tbody');
    const prActiveBadge = document.getElementById('pr-active-badge');
    const prResultsBadge = document.getElementById('pr-results-badge');

    // Modales
    const modalClase = document.getElementById('modal-clase');
    const formClase = document.getElementById('form-clase');
    const modalClaseTitle = document.getElementById('modal-clase-title');
    const claseIdInput = document.getElementById('clase-id');
    const claseOrdenInput = document.getElementById('clase-orden');
    const claseNombreInput = document.getElementById('clase-nombre');
    const claseNombreLockNote = document.getElementById('clase-nombre-lock-note');
    const claseUsageCount = document.getElementById('clase-usage-count');
    const btnSaveClase = document.getElementById('btn-save-clase');
    const clasePrefijoInput = document.getElementById('clase-prefijo');
    const claseTipoBaseSelect = document.getElementById('clase-tipo-base');
    const claseSoldaduraInput = document.getElementById('clase-soldadura');
    const claseChecklist = document.getElementById('clase-procesos-checklist');

    const modalProceso = document.getElementById('modal-proceso');
    const formProceso = document.getElementById('form-proceso');
    const modalProcesoTitle = document.getElementById('modal-proceso-title');
    const procesoIdInput = document.getElementById('proceso-id');
    const procesoNombreInput = document.getElementById('proceso-nombre');
    const procesoNombreLockNote = document.getElementById('proceso-nombre-lock-note');
    const btnSaveProceso = document.getElementById('btn-save-proceso');
    const procesoOrdenInput = document.getElementById('proceso-orden');
    const procesoCustomInfo = document.getElementById('proceso-custom-info');

    const toast = (msg, type = 'info') => {
        if (typeof window.gisToast === 'function') {
            window.gisToast(msg, type);
        } else {
            alert(msg);
        }
    };

    const confirmAction = async (opts) => {
        if (typeof window.gisConfirm === 'function') {
            return await window.gisConfirm(opts);
        }
        return confirm(opts.text || opts.title || '¿Confirmar acción?');
    };

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const apiRequest = async (url, method, body = null) => {
        const headers = {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        };
        if (body !== null) {
            headers['Content-Type'] = 'application/json';
        }
        const res = await fetch(url, {
            method,
            headers,
            body: body !== null ? JSON.stringify(body) : null,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || data.success === false) {
            throw new Error(data.message || 'No se pudo completar la operación.');
        }
        return data;
    };

    // --- Tooltip flotante inteligente (sin recortes por scroll/borde) ---
    const floatingTooltip = document.createElement('div');
    floatingTooltip.className = 'cat-floating-tooltip';
    floatingTooltip.setAttribute('role', 'tooltip');
    floatingTooltip.setAttribute('aria-hidden', 'true');
    document.body.appendChild(floatingTooltip);

    let tooltipHideTimer = null;
    let activeTooltipTarget = null;

    const positionTooltip = (target) => {
        if (!target) return;
        const rect = target.getBoundingClientRect();
        const tipRect = floatingTooltip.getBoundingClientRect();
        const pad = 10;
        let top = rect.top - tipRect.height - 9;
        let placement = 'top';
        if (top < pad) {
            top = rect.bottom + 9;
            placement = 'bottom';
        }
        let left = rect.left + (rect.width / 2) - (tipRect.width / 2);
        left = Math.max(pad, Math.min(window.innerWidth - tipRect.width - pad, left));

        floatingTooltip.dataset.placement = placement;
        floatingTooltip.style.top = `${Math.round(top)}px`;
        floatingTooltip.style.left = `${Math.round(left)}px`;
    };

    const showTooltip = (target, autoHideMs = 0) => {
        const text = target?.getAttribute('data-tooltip');
        if (!text) return;
        if (tooltipHideTimer) {
            clearTimeout(tooltipHideTimer);
            tooltipHideTimer = null;
        }
        activeTooltipTarget = target;
        floatingTooltip.textContent = text;
        floatingTooltip.classList.add('is-visible');
        floatingTooltip.setAttribute('aria-hidden', 'false');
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
        floatingTooltip.classList.remove('is-visible');
        floatingTooltip.setAttribute('aria-hidden', 'true');
    };

    document.addEventListener('mouseover', (e) => {
        const el = e.target.closest('.cat-action-icon-btn[data-tooltip]');
        if (el) {
            showTooltip(el);
        }
    });

    document.addEventListener('mouseout', (e) => {
        const el = e.target.closest('.cat-action-icon-btn[data-tooltip]');
        if (el && (!e.relatedTarget || !el.contains(e.relatedTarget))) {
            hideTooltip();
        }
    });

    document.addEventListener('focusin', (e) => {
        const el = e.target.closest('.cat-action-icon-btn[data-tooltip]');
        if (el) showTooltip(el);
    });

    document.addEventListener('focusout', (e) => {
        if (e.target.closest('.cat-action-icon-btn[data-tooltip]')) {
            hideTooltip();
        }
    });

    document.addEventListener('click', (e) => {
        const disabledEl = e.target.closest('.cat-action-delete-disabled[data-tooltip]');
        if (disabledEl) {
            e.preventDefault();
            showTooltip(disabledEl, 3200);
            return;
        }
        if (activeTooltipTarget && !e.target.closest('.cat-action-icon-btn[data-tooltip]')) {
            hideTooltip();
        }
    });

    window.addEventListener('scroll', hideTooltip, true);
    window.addEventListener('resize', hideTooltip);

    // --- Navegación de pestañas ---
    tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.tab;
            hideTooltip();
            tabBtns.forEach((b) => {
                const isActive = b.dataset.tab === target;
                b.classList.toggle('active', isActive);
                b.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            document.querySelectorAll('.cat-tab-panel').forEach((p) => {
                p.classList.toggle('active', p.id === `panel-tab-${target}`);
            });
            if (headerIcon) {
                if (target === 'procesos' && icons.tabProcesos) {
                    headerIcon.src = icons.tabProcesos;
                    headerIcon.alt = 'Catálogo de Procesos';
                } else if (icons.tabClases) {
                    headerIcon.src = icons.tabClases;
                    headerIcon.alt = 'Catálogo de Clases';
                }
            }
            if (btnNuevaClase) btnNuevaClase.style.display = target === 'clases' ? '' : 'none';
            if (btnNuevoProceso) btnNuevoProceso.style.display = target === 'procesos' ? '' : 'none';
        });
    });

    // --- Render de Clases ---
    const renderClases = () => {
        if (!clTbody) return;
        const term = (clSearch?.value || '').trim().toLowerCase();
        const procFilter = clFilterProcs?.value || 'all';
        const stateFilter = clFilterEstado?.value || 'active';

        const activeTotal = clases.filter((c) => c.activo).length;
        if (tabCountClases) tabCountClases.textContent = String(clases.length);
        if (clActiveBadge) clActiveBadge.textContent = `${activeTotal} Activas`;

        const filtered = clases.filter((c) => {
            if (stateFilter === 'active' && !c.activo) return false;
            if (stateFilter === 'inactive' && c.activo) return false;

            const activeProcs = (c.procesos || []).filter((p) => p.activo);
            if (procFilter === 'with' && activeProcs.length === 0) return false;
            if (procFilter === 'without' && activeProcs.length > 0) return false;

            if (term) {
                const procText = (c.procesos || []).map((p) => p.nombre_display).join(' ').toLowerCase();
                const hay = `${c.orden} ${c.etiqueta_oficial} ${c.nombre} ${c.prefijo} ${procText}`.toLowerCase();
                if (!hay.includes(term)) return false;
            }
            return true;
        });

        if (clResultsBadge) clResultsBadge.textContent = `${filtered.length} Resultados`;

        if (filtered.length === 0) {
            clTbody.innerHTML = '<tr><td colspan="7" class="cat-empty-row">No se encontraron clases con los filtros actuales.</td></tr>';
            return;
        }

        clTbody.innerHTML = filtered.map((c) => {
            const procs = c.procesos || [];
            const procsHtml = procs.length === 0
                ? '<span class="cat-badge-no-proc">Sin procesos</span>'
                : `<div class="cat-proc-pills">${procs.map((p) => `<span class="cat-proc-pill ${p.activo ? '' : 'is-inactive'}">${escapeHtml(p.nombre_display)}</span>`).join('')}</div>`;

            const metaTags = [];
            if (c.requiere_soldadura) metaTags.push('<span class="cat-mini-tag welding">Soldadura</span>');
            if (c.tipo_base) metaTags.push(`<span class="cat-mini-tag">${escapeHtml(c.tipo_base)}</span>`);

            const toggleTitle = c.activo ? 'Desactivar clase' : 'Reactivar clase';
            const toggleClass = c.activo ? 'cat-action-inactivate' : 'cat-action-activate';
            const toggleIcon = c.activo ? icons.inactivate : icons.activate;
            const linksLabel = c.links_count === 1
                ? '1 registro en O.T.'
                : `${c.links_count} registros en O.T.`;
            const deleteDisabledTip = `La clase no se puede eliminar ya que está asociada a ${linksLabel}.`;
            const deleteBtnHtml = c.can_delete
                ? `<button type="button" class="cat-action-icon-btn cat-action-delete" data-action="delete-clase" data-id="${c.id}" data-tooltip="Eliminar clase" aria-label="Eliminar clase"><img src="${icons.delete}" alt="Eliminar"></button>`
                : `<span class="cat-action-icon-btn cat-action-delete-disabled" role="button" tabindex="0" aria-disabled="true" data-tooltip="${escapeHtml(deleteDisabledTip)}" aria-label="${escapeHtml(deleteDisabledTip)}"><img src="${icons.deleteDisabled || icons.delete}" alt="Eliminación bloqueada"></span>`;

            return `
                <tr>
                    <td data-label="#"><span class="cat-order-pill">${c.orden}</span></td>
                    <td data-label="Nombre de Clase">
                        <div class="cat-name-cell">
                            <span class="cat-name-main">${escapeHtml(c.nombre)}</span>
                            ${metaTags.length ? `<div class="cat-name-meta">${metaTags.join('')}</div>` : ''}
                        </div>
                    </td>
                    <td data-label="Prefijo"><strong>${escapeHtml(c.prefijo || '—')}</strong></td>
                    <td data-label="Procesos de Plantilla">${procsHtml}</td>
                    <td data-label="Vínculos OT"><span class="cat-links-pill ${c.links_count > 0 ? 'has-links' : ''}">${c.links_count}</span></td>
                    <td data-label="Estado"><span class="cat-status-badge ${c.activo ? 'active' : 'inactive'}">${c.activo ? 'Activa' : 'Inactiva'}</span></td>
                    <td data-label="Acciones">
                        <div class="cat-actions-cell">
                            <button type="button" class="cat-action-icon-btn cat-action-edit" data-action="edit-clase" data-id="${c.id}" data-tooltip="Editar clase" aria-label="Editar clase"><img src="${icons.edit}" alt="Editar"></button>
                            <button type="button" class="cat-action-icon-btn ${toggleClass}" data-action="toggle-clase" data-id="${c.id}" data-tooltip="${toggleTitle}" aria-label="${toggleTitle}"><img src="${toggleIcon}" alt="${toggleTitle}"></button>
                            ${deleteBtnHtml}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    };

    // --- Render de Procesos ---
    const renderProcesos = () => {
        if (!prTbody) return;
        const term = (prSearch?.value || '').trim().toLowerCase();
        const tipoFilter = prFilterTipo?.value || 'all';
        const stateFilter = prFilterEstado?.value || 'active';

        const activeTotal = procesos.filter((p) => p.activo).length;
        if (tabCountProcesos) tabCountProcesos.textContent = String(procesos.length);
        if (prActiveBadge) prActiveBadge.textContent = `${activeTotal} Activos`;

        const filtered = procesos.filter((p) => {
            if (stateFilter === 'active' && !p.activo) return false;
            if (stateFilter === 'inactive' && p.activo) return false;
            if (tipoFilter === 'native' && !p.es_nativo) return false;
            if (tipoFilter === 'custom' && p.es_nativo) return false;

            if (term) {
                const hay = `${p.orden_secuencia} ${p.nombre_display} ${p.clave_columna}`.toLowerCase();
                if (!hay.includes(term)) return false;
            }
            return true;
        });

        if (prResultsBadge) prResultsBadge.textContent = `${filtered.length} Resultados`;

        if (filtered.length === 0) {
            prTbody.innerHTML = '<tr><td colspan="7" class="cat-empty-row">No se encontraron procesos con los filtros actuales.</td></tr>';
            return;
        }

        prTbody.innerHTML = filtered.map((p) => {
            const tipoTag = p.es_nativo
                ? '<span class="cat-mini-tag native">Nativo</span>'
                : '<span class="cat-mini-tag custom">Personalizado</span>';

            const toggleTitle = p.activo ? 'Desactivar proceso' : 'Reactivar proceso';
            const toggleClass = p.activo ? 'cat-action-inactivate' : 'cat-action-activate';
            const toggleIcon = p.activo ? icons.inactivate : icons.activate;
            const buildProcesoDisabledTip = () => {
                const otUses = Math.max(0, (Number(p.links_count) || 0) - (Number(p.clases_count) || 0));
                const assocs = [];
                if (p.clases_count > 0) {
                    assocs.push(p.clases_count === 1 ? '1 clase de plantilla' : `${p.clases_count} clases de plantilla`);
                }
                if (otUses > 0) {
                    assocs.push(otUses === 1 ? '1 registro en O.T.' : `${otUses} registros en O.T.`);
                }
                if (p.es_nativo) {
                    return assocs.length > 0
                        ? `El proceso no se puede eliminar ya que es nativo del sistema y está asociado a ${assocs.join(' y ')}.`
                        : 'El proceso no se puede eliminar ya que es un proceso nativo del sistema.';
                }
                return `El proceso no se puede eliminar ya que está asociado a ${assocs.join(' y ') || 'registros activos'}.`;
            };
            const procDeleteDisabledTip = p.can_delete ? '' : buildProcesoDisabledTip();
            const deleteBtnHtml = p.can_delete
                ? `<button type="button" class="cat-action-icon-btn cat-action-delete" data-action="delete-proceso" data-id="${p.id}" data-tooltip="Eliminar proceso" aria-label="Eliminar proceso"><img src="${icons.delete}" alt="Eliminar"></button>`
                : `<span class="cat-action-icon-btn cat-action-delete-disabled" role="button" tabindex="0" aria-disabled="true" data-tooltip="${escapeHtml(procDeleteDisabledTip)}" aria-label="${escapeHtml(procDeleteDisabledTip)}"><img src="${icons.deleteDisabled || icons.delete}" alt="Eliminación bloqueada"></span>`;

            return `
                <tr>
                    <td data-label="Orden"><span class="cat-order-pill">${p.orden_secuencia}</span></td>
                    <td data-label="Nombre del Proceso"><strong>${escapeHtml(p.nombre_display)}</strong></td>
                    <td data-label="Clave Técnica"><code>${escapeHtml(p.clave_columna)}</code></td>
                    <td data-label="Tipo">${tipoTag}</td>
                    <td data-label="Clases / Uso"><span class="cat-links-pill ${p.links_count > 0 ? 'has-links' : ''}">${p.clases_count} / ${p.links_count}</span></td>
                    <td data-label="Estado"><span class="cat-status-badge ${p.activo ? 'active' : 'inactive'}">${p.activo ? 'Activo' : 'Inactivo'}</span></td>
                    <td data-label="Acciones">
                        <div class="cat-actions-cell">
                            <button type="button" class="cat-action-icon-btn cat-action-edit" data-action="edit-proceso" data-id="${p.id}" data-tooltip="Editar proceso" aria-label="Editar proceso"><img src="${icons.edit}" alt="Editar"></button>
                            <button type="button" class="cat-action-icon-btn ${toggleClass}" data-action="toggle-proceso" data-id="${p.id}" data-tooltip="${toggleTitle}" aria-label="${toggleTitle}"><img src="${toggleIcon}" alt="${toggleTitle}"></button>
                            ${deleteBtnHtml}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    };

    // --- Modal helpers ---
    const syncBodyModalState = () => {
        const anyOpen = [modalClase, modalProceso].some((m) => m && m.style.display === 'flex');
        document.body.classList.toggle('cat-modal-open', anyOpen);
    };

    const closeModal = (id) => {
        const el = document.getElementById(id);
        if (el) {
            el.style.display = 'none';
            el.setAttribute('aria-hidden', 'true');
        }
        syncBodyModalState();
    };

    document.querySelectorAll('[data-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeModal(btn.dataset.close));
    });

    [modalClase, modalProceso].forEach((overlay) => {
        overlay?.addEventListener('click', (e) => {
            if (e.target === overlay) closeModal(overlay.id);
        });
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (modalClase?.style.display === 'flex') closeModal('modal-clase');
            if (modalProceso?.style.display === 'flex') closeModal('modal-proceso');
        }
    });

    const renderChecklistProcesos = (selectedIds = []) => {
        if (!claseChecklist) return;
        const selectedSet = new Set(selectedIds.map((x) => Number(x)));
        const list = procesos.filter((p) => p.activo || selectedSet.has(Number(p.id)));

        claseChecklist.innerHTML = list.map((p) => {
            const checked = selectedSet.has(Number(p.id)) ? 'checked' : '';
            const customClass = p.es_nativo ? '' : 'is-custom';
            const suffix = p.activo ? '' : ' (Inactivo)';
            return `
                <label class="cat-check-item ${customClass}">
                    <input type="checkbox" name="procesos[]" value="${p.id}" ${checked}>
                    <span>${escapeHtml(p.nombre_display)}${suffix}</span>
                </label>
            `;
        }).join('');
    };

    const openClaseModal = (claseObj = null) => {
        if (!modalClase) return;
        if (claseObj) {
            modalClaseTitle.textContent = `Modificar Clase #${claseObj.orden}`;
            if (btnSaveClase) btnSaveClase.textContent = 'Guardar Cambios';
            claseIdInput.value = String(claseObj.id);
            const lockedName = claseObj.links_count > 0;
            if (claseOrdenInput) {
                claseOrdenInput.value = String(claseObj.orden);
                claseOrdenInput.disabled = lockedName;
            }
            claseNombreInput.value = claseObj.nombre;
            claseNombreInput.disabled = lockedName;
            if (claseUsageCount) claseUsageCount.textContent = String(claseObj.links_count || 0);
            if (claseNombreLockNote) claseNombreLockNote.style.display = lockedName ? 'block' : 'none';
            clasePrefijoInput.value = claseObj.prefijo || '';
            claseTipoBaseSelect.value = claseObj.tipo_base || '';
            claseSoldaduraInput.checked = Boolean(claseObj.requiere_soldadura);
            renderChecklistProcesos((claseObj.procesos || []).map((p) => p.id));
        } else {
            const maxOrd = clases.reduce((m, c) => Math.max(m, Number(c.orden) || 0), 0);
            modalClaseTitle.textContent = 'Nueva Clase';
            if (btnSaveClase) btnSaveClase.textContent = 'Guardar Clase';
            claseIdInput.value = '';
            if (claseOrdenInput) {
                claseOrdenInput.value = String(maxOrd + 1);
                claseOrdenInput.disabled = false;
            }
            claseNombreInput.value = '';
            claseNombreInput.disabled = false;
            if (claseNombreLockNote) claseNombreLockNote.style.display = 'none';
            clasePrefijoInput.value = '';
            claseTipoBaseSelect.value = '';
            claseSoldaduraInput.checked = false;
            renderChecklistProcesos([]);
        }
        modalClase.style.display = 'flex';
        modalClase.setAttribute('aria-hidden', 'false');
        syncBodyModalState();
    };

    const openProcesoModal = (procObj = null) => {
        if (!modalProceso) return;
        if (procObj) {
            modalProcesoTitle.textContent = 'Modificar Proceso';
            if (btnSaveProceso) btnSaveProceso.textContent = 'Guardar Cambios';
            procesoIdInput.value = String(procObj.id);
            procesoNombreInput.value = procObj.nombre_display;
            const lockedName = Boolean(procObj.es_nativo) || procObj.links_count > 0;
            procesoNombreInput.disabled = lockedName;
            if (procesoNombreLockNote) procesoNombreLockNote.style.display = lockedName ? 'block' : 'none';
            procesoOrdenInput.value = String(procObj.orden_secuencia);
            if (procesoCustomInfo) procesoCustomInfo.style.display = procObj.es_nativo ? 'none' : 'block';
        } else {
            const maxOrd = procesos.reduce((m, p) => Math.max(m, Number(p.orden_secuencia) || 0), 0);
            modalProcesoTitle.textContent = 'Nuevo Proceso';
            if (btnSaveProceso) btnSaveProceso.textContent = 'Guardar Proceso';
            procesoIdInput.value = '';
            procesoNombreInput.value = '';
            procesoNombreInput.disabled = false;
            if (procesoNombreLockNote) procesoNombreLockNote.style.display = 'none';
            procesoOrdenInput.value = String(maxOrd + 1);
            if (procesoCustomInfo) procesoCustomInfo.style.display = 'block';
        }
        modalProceso.style.display = 'flex';
        modalProceso.setAttribute('aria-hidden', 'false');
        syncBodyModalState();
    };

    btnNuevaClase?.addEventListener('click', () => openClaseModal(null));
    btnNuevoProceso?.addEventListener('click', () => openProcesoModal(null));

    document.getElementById('btn-tpl-select-all')?.addEventListener('click', () => {
        claseChecklist?.querySelectorAll('input[type="checkbox"]').forEach((cb) => { cb.checked = true; });
    });
    document.getElementById('btn-tpl-clear')?.addEventListener('click', () => {
        claseChecklist?.querySelectorAll('input[type="checkbox"]').forEach((cb) => { cb.checked = false; });
    });

    // --- Submit Clase ---
    formClase?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = claseIdInput.value.trim();
        const selectedProcesos = Array.from(claseChecklist.querySelectorAll('input[type="checkbox"]:checked'))
            .map((cb) => Number(cb.value));

        const payload = {
            orden: claseOrdenInput ? Number(claseOrdenInput.value) : null,
            nombre: claseNombreInput.value.trim(),
            prefijo: clasePrefijoInput.value.trim(),
            tipo_base: claseTipoBaseSelect.value,
            requiere_soldadura: claseSoldaduraInput.checked,
            procesos: selectedProcesos,
        };

        try {
            const url = id ? `${routes.updateClaseBase}/${id}` : routes.storeClase;
            const method = id ? 'PUT' : 'POST';
            const data = await apiRequest(url, method, payload);
            if (Array.isArray(data.clases)) clases = data.clases;
            if (Array.isArray(data.procesos)) procesos = data.procesos;
            renderClases();
            renderProcesos();
            closeModal('modal-clase');
            toast(data.message, 'success');
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    // --- Submit Proceso ---
    formProceso?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const id = procesoIdInput.value.trim();
        const payload = {
            nombre_display: procesoNombreInput.value.trim(),
            orden_secuencia: Number(procesoOrdenInput.value),
        };

        try {
            const url = id ? `${routes.updateProcesoBase}/${id}` : routes.storeProceso;
            const method = id ? 'PUT' : 'POST';
            const data = await apiRequest(url, method, payload);
            if (Array.isArray(data.clases)) clases = data.clases;
            if (Array.isArray(data.procesos)) procesos = data.procesos;
            renderClases();
            renderProcesos();
            closeModal('modal-proceso');
            toast(data.message, 'success');
        } catch (err) {
            toast(err.message, 'error');
        }
    });

    // --- Event delegation: acciones en tablas ---
    clTbody?.addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const action = btn.dataset.action;
        const item = clases.find((c) => Number(c.id) === id);
        if (!item) return;

        if (action === 'edit-clase') {
            openClaseModal(item);
            return;
        }

        if (action === 'toggle-clase') {
            const ok = await confirmAction({
                title: item.activo ? `Desactivar "${item.etiqueta_oficial}"` : `Reactivar "${item.etiqueta_oficial}"`,
                text: item.activo
                    ? 'La clase dejará de aparecer al crear nuevas Órdenes de Trabajo, pero conservará intacto todo su historial.'
                    : 'La clase volverá a estar disponible al crear nuevas Órdenes de Trabajo.',
                confirmText: item.activo ? 'Desactivar' : 'Reactivar',
                cancelText: 'Cancelar',
            });
            if (!ok) return;

            try {
                const data = await apiRequest(`${routes.updateClaseBase}/${id}/toggle`, 'PATCH');
                if (Array.isArray(data.clases)) clases = data.clases;
                renderClases();
                toast(data.message, 'success');
            } catch (err) {
                toast(err.message, 'error');
            }
            return;
        }

        if (action === 'delete-clase') {
            const ok = await confirmAction({
                title: `Eliminar "${item.etiqueta_oficial}"`,
                text: 'Esta clase no tiene vínculos en Órdenes de Trabajo. Se eliminará definitivamente del catálogo.',
                confirmText: 'Eliminar',
                cancelText: 'Cancelar',
            });
            if (!ok) return;

            try {
                const data = await apiRequest(`${routes.updateClaseBase}/${id}`, 'DELETE');
                if (Array.isArray(data.clases)) clases = data.clases;
                if (Array.isArray(data.procesos)) procesos = data.procesos;
                renderClases();
                renderProcesos();
                toast(data.message, 'success');
            } catch (err) {
                toast(err.message, 'error');
            }
        }
    });

    prTbody?.addEventListener('click', async (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const action = btn.dataset.action;
        const item = procesos.find((p) => Number(p.id) === id);
        if (!item) return;

        if (action === 'edit-proceso') {
            openProcesoModal(item);
            return;
        }

        if (action === 'toggle-proceso') {
            const ok = await confirmAction({
                title: item.activo ? `Desactivar "${item.nombre_display}"` : `Reactivar "${item.nombre_display}"`,
                text: item.activo
                    ? 'El proceso dejará de ofrecerse en nuevas configuraciones, manteniendo intacto su historial.'
                    : 'El proceso volverá a estar disponible en el catálogo.',
                confirmText: item.activo ? 'Desactivar' : 'Reactivar',
                cancelText: 'Cancelar',
            });
            if (!ok) return;

            try {
                const data = await apiRequest(`${routes.updateProcesoBase}/${id}/toggle`, 'PATCH');
                if (Array.isArray(data.clases)) clases = data.clases;
                if (Array.isArray(data.procesos)) procesos = data.procesos;
                renderClases();
                renderProcesos();
                toast(data.message, 'success');
            } catch (err) {
                toast(err.message, 'error');
            }
            return;
        }

        if (action === 'delete-proceso') {
            const ok = await confirmAction({
                title: `Eliminar "${item.nombre_display}"`,
                text: 'Este proceso personalizado no tiene vínculos. Se eliminará definitivamente.',
                confirmText: 'Eliminar',
                cancelText: 'Cancelar',
            });
            if (!ok) return;

            try {
                const data = await apiRequest(`${routes.updateProcesoBase}/${id}`, 'DELETE');
                if (Array.isArray(data.procesos)) procesos = data.procesos;
                renderProcesos();
                toast(data.message, 'success');
            } catch (err) {
                toast(err.message, 'error');
            }
        }
    });

    // --- Listeners de filtros ---
    clSearch?.addEventListener('input', renderClases);
    clFilterProcs?.addEventListener('change', renderClases);
    clFilterEstado?.addEventListener('change', renderClases);
    btnClLimpiar?.addEventListener('click', () => {
        if (clSearch) clSearch.value = '';
        if (clFilterProcs) clFilterProcs.value = 'all';
        if (clFilterEstado) clFilterEstado.value = 'active';
        renderClases();
    });

    prSearch?.addEventListener('input', renderProcesos);
    prFilterTipo?.addEventListener('change', renderProcesos);
    prFilterEstado?.addEventListener('change', renderProcesos);
    btnPrLimpiar?.addEventListener('click', () => {
        if (prSearch) prSearch.value = '';
        if (prFilterTipo) prFilterTipo.value = 'all';
        if (prFilterEstado) prFilterEstado.value = 'active';
        renderProcesos();
    });

    renderClases();
    renderProcesos();
});
