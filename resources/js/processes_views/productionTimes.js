document.addEventListener('DOMContentLoaded', () => {
    const cfg = window.tiemposConfig || {};
    const routes = cfg.routes || {};
    const icons = cfg.icons || {};
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // ── Estado global ─────────────────────────────────────────────────────
    let workOrders = Array.isArray(cfg.initialWorkOrders) ? [...cfg.initialWorkOrders] : [];
    let currentClassPayload = null;
    let otDraft = {}; // proceso_key => int

    let templateCatalog = cfg.templateCatalog || { tables_ready: false, families: [] };
    let currentTplFamily = '';
    let currentTplViewSize = 'ALL'; // 'ALL' | 'Chico' | 'Mediano' | 'Grande' | 'Unico'
    let tplMatrixDraft = {}; // { [size]: { [proceso_key]: int } }

    let logsLoaded = false;
    let logsPage = 1;
    let pendingSaveMode = null; // 'ot' | 'template'

    // ── Referencias DOM ───────────────────────────────────────────────────
    const headerIcon = document.getElementById('tp-header-icon');
    const tabBtns = document.querySelectorAll('.cat-tab-btn');
    const tabPanels = {
        ot: document.getElementById('panel-tab-ot'),
        plantillas: document.getElementById('panel-tab-plantillas'),
        bitacora: document.getElementById('panel-tab-bitacora'),
    };
    const tabCountOt = document.getElementById('tab-count-ot');
    const tabCountTpl = document.getElementById('tab-count-tpl');
    const tabCountLogs = document.getElementById('tab-count-logs');

    // Pestaña 1: O.T. / Clase
    const otSearch = document.getElementById('ot-search');
    const otSelect = document.getElementById('ot-select');
    const claseSelect = document.getElementById('clase-select');
    const otProcFilter = document.getElementById('ot-proc-filter');
    const btnOtLimpiar = document.getElementById('btn-ot-limpiar');
    const otEmptyState = document.getElementById('ot-empty-state');
    const otEditorContainer = document.getElementById('ot-editor-container');
    const otActiveOpsBanner = document.getElementById('ot-active-ops-banner');
    const otActiveOpsList = document.getElementById('ot-active-ops-list');
    const otTimesTbody = document.getElementById('ot-times-tbody');
    const otProcCountBadge = document.getElementById('ot-proc-count-badge');
    const otDirtyBadge = document.getElementById('ot-dirty-badge');
    const btnOtRestore = document.getElementById('btn-ot-restore');
    const btnOtSave = document.getElementById('btn-ot-save');

    // Resumen clase
    const sumOtId = document.getElementById('sum-ot-id');
    const sumMoldura = document.getElementById('sum-moldura');
    const sumClase = document.getElementById('sum-clase');
    const sumTamanio = document.getElementById('sum-tamanio');
    const sumPedido = document.getElementById('sum-pedido');
    const sumTermino = document.getElementById('sum-termino');
    const otTableTitle = document.getElementById('ot-table-title');

    // Pestaña 2: Plantilla Maestra (Matriz 3 Tamaños)
    const tplFamilySelect = document.getElementById('tpl-family-select');
    const tplSizeSelect = document.getElementById('tpl-size-select');
    const tplSearch = document.getElementById('tpl-search');
    const btnTplLimpiar = document.getElementById('btn-tpl-limpiar');
    const tplTableTitle = document.getElementById('tpl-table-title');
    const tplCountBadge = document.getElementById('tpl-count-badge');
    const tplDirtyBadge = document.getElementById('tpl-dirty-badge');
    const btnTplRestore = document.getElementById('btn-tpl-restore');
    const btnTplSave = document.getElementById('btn-tpl-save');
    const tplTimesThead = document.getElementById('tpl-times-thead');
    const tplTimesTbody = document.getElementById('tpl-times-tbody');

    // Pestaña 3: Bitácora
    const logSearch = document.getElementById('log-search');
    const logScopeFilter = document.getElementById('log-scope-filter');
    const btnLogRefresh = document.getElementById('btn-log-refresh');
    const logResultsBadge = document.getElementById('log-results-badge');
    const logTbody = document.getElementById('log-tbody');
    const logPagination = document.getElementById('log-pagination');
    const btnLogPrev = document.getElementById('btn-log-prev');
    const btnLogNext = document.getElementById('btn-log-next');
    const logPageInfo = document.getElementById('log-page-info');

    // Modal confirmación
    const modalSave = document.getElementById('modal-confirm-save');
    const formConfirmSave = document.getElementById('form-confirm-save');
    const modalSaveTitle = document.getElementById('modal-save-title');
    const modalSaveContext = document.getElementById('modal-save-context');
    const modalDiffCount = document.getElementById('modal-diff-count');
    const modalDiffList = document.getElementById('modal-diff-list');
    const reasonCategorySelect = document.getElementById('save-reason-category');
    const reasonDetailInput = document.getElementById('save-reason-detail');
    const detailReqStar = document.getElementById('save-detail-req');
    const btnConfirmSubmit = document.getElementById('btn-confirm-save-submit');

    // ── Utilidades ────────────────────────────────────────────────────────
    const toast = (msg, type = 'info') => {
        if (typeof window.gisToast === 'function') {
            window.gisToast(msg, type);
        } else {
            alert(msg);
        }
    };

    const escapeHtml = (str) => String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const calcMeta = (minutes, shiftMinutes) => {
        const m = parseInt(minutes, 10);
        if (!Number.isFinite(m) || m <= 0) return '—';
        return String(Math.round(shiftMinutes / m));
    };

    const formatJuegos = (val) => {
        if (val === '—') return '—';
        return `${val} ${val === '1' ? 'juego' : 'juegos'}`;
    };

    const formatDiffPill = (beforeVal, afterVal) => {
        const delta = afterVal - beforeVal;
        if (delta === 0) {
            return '<span class="tp-diff-pill tp-diff-neutral">Sin cambio</span>';
        }
        const cls = delta > 0 ? 'tp-diff-up' : 'tp-diff-down';
        const sign = delta > 0 ? '+' : '';
        return `<span class="tp-diff-pill ${cls}">${sign}${delta} min</span>`;
    };

    const apiRequest = async (url, method = 'GET', body = null) => {
        const headers = {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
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
        return { ok: res.ok, status: res.status, data };
    };

    const hasUnsavedOtChanges = () => getOtChanges().length > 0;
    const hasUnsavedTplChanges = () => getTemplateChanges().length > 0;

    window.addEventListener('beforeunload', (e) => {
        if (hasUnsavedOtChanges() || hasUnsavedTplChanges()) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // ── Navegación de Pestañas ────────────────────────────────────────────
    tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.tab;
            tabBtns.forEach((b) => {
                const isActive = b.dataset.tab === target;
                b.classList.toggle('active', isActive);
                b.setAttribute('aria-selected', isActive ? 'true' : 'false');
            });
            Object.entries(tabPanels).forEach(([key, panel]) => {
                if (panel) panel.classList.toggle('active', key === target);
            });
            if (headerIcon && icons[target]) {
                headerIcon.src = icons[target];
            }
            if (target === 'bitacora' && !logsLoaded) {
                loadLogs(1);
            }
        });
    });

    // ══════════════════════════════════════════════════════════════════════
    // PESTAÑA 1: TIEMPOS POR O.T. / CLASE (SOLO ACTIVAS RECIENTES)
    // ══════════════════════════════════════════════════════════════════════
    function populateWorkOrderSelect(preserveId = '') {
        const prev = preserveId || otSelect.value;
        otSelect.innerHTML = '<option value="">Selecciona una O.T. activa...</option>';

        workOrders.forEach((wo) => {
            const opt = document.createElement('option');
            opt.value = wo.id;
            const clsCount = Array.isArray(wo.clases) ? wo.clases.length : 0;
            opt.textContent = `OT ${wo.id} — ${wo.moldura} (${clsCount} ${clsCount === 1 ? 'clase' : 'clases'})`;
            otSelect.appendChild(opt);
        });

        if (tabCountOt) tabCountOt.textContent = String(workOrders.length);

        if (prev && workOrders.some((w) => String(w.id) === String(prev))) {
            otSelect.value = prev;
        }
    }

    function populateClassSelect(woId, preserveClassId = '') {
        claseSelect.innerHTML = '';
        const wo = workOrders.find((w) => String(w.id) === String(woId));

        if (!wo || !Array.isArray(wo.clases) || wo.clases.length === 0) {
            claseSelect.innerHTML = '<option value="">Primero selecciona una O.T.</option>';
            claseSelect.disabled = true;
            return;
        }

        const defOpt = document.createElement('option');
        defOpt.value = '';
        defOpt.textContent = 'Selecciona una clase activa...';
        claseSelect.appendChild(defOpt);

        wo.clases.forEach((c) => {
            const opt = document.createElement('option');
            opt.value = String(c.id);
            const activeBadge = c.active_operators > 0 ? ` • ${c.active_operators} en máq.` : '';
            opt.textContent = `${c.nombre} (${c.tamanio} • Pedido: ${c.pedido}${activeBadge})`;
            claseSelect.appendChild(opt);
        });

        claseSelect.disabled = false;
        if (preserveClassId && wo.clases.some((c) => String(c.id) === String(preserveClassId))) {
            claseSelect.value = String(preserveClassId);
        }
    }

    async function fetchWorkOrders(searchTerm = '') {
        const url = new URL(routes.workOrders, window.location.origin);
        if (searchTerm.trim() !== '') {
            url.searchParams.set('search', searchTerm.trim());
        }
        const prevOt = otSelect.value;
        const prevClass = claseSelect.value;

        const { ok, data } = await apiRequest(url.toString(), 'GET');
        if (!ok || !data.success) {
            toast(data.message || 'No se pudieron consultar las OTs activas.', 'error');
            return;
        }
        workOrders = Array.isArray(data.work_orders) ? data.work_orders : [];
        populateWorkOrderSelect(prevOt);
        if (otSelect.value) {
            populateClassSelect(otSelect.value, prevClass);
        } else {
            populateClassSelect('');
        }
    }

    let otSearchTimer = null;
    otSearch?.addEventListener('input', () => {
        clearTimeout(otSearchTimer);
        otSearchTimer = setTimeout(() => {
            fetchWorkOrders(otSearch.value);
        }, 280);
    });

    otSelect?.addEventListener('change', () => {
        currentClassPayload = null;
        otDraft = {};
        otEditorContainer.style.display = 'none';
        otEmptyState.style.display = 'flex';
        otProcFilter.disabled = true;
        otProcFilter.value = 'all';
        populateClassSelect(otSelect.value);
    });

    claseSelect?.addEventListener('change', () => {
        const claseId = claseSelect.value;
        if (!claseId) {
            currentClassPayload = null;
            otDraft = {};
            otEditorContainer.style.display = 'none';
            otEmptyState.style.display = 'flex';
            otProcFilter.disabled = true;
            return;
        }
        loadClassTimes(claseId);
    });

    otProcFilter?.addEventListener('change', () => {
        renderOtTable();
    });

    btnOtLimpiar?.addEventListener('click', () => {
        otSearch.value = '';
        otSelect.value = '';
        claseSelect.innerHTML = '<option value="">Primero selecciona una O.T.</option>';
        claseSelect.disabled = true;
        otProcFilter.value = 'all';
        otProcFilter.disabled = true;
        currentClassPayload = null;
        otDraft = {};
        otEditorContainer.style.display = 'none';
        otEmptyState.style.display = 'flex';
        fetchWorkOrders('');
    });

    async function loadClassTimes(claseId) {
        otEmptyState.style.display = 'none';
        otEditorContainer.style.display = 'flex';
        otTimesTbody.innerHTML = `
            <tr>
                <td colspan="8" class="tp-loading-row">
                    <img src="${escapeHtml(icons.loading || '')}" alt="" width="34" height="34" class="tp-loading-spinner">
                    Cargando tiempos de producción de la clase...
                </td>
            </tr>
        `;
        btnOtSave.disabled = true;
        btnOtRestore.disabled = true;

        const { ok, data } = await apiRequest(`${routes.classShowBase}/${claseId}`, 'GET');
        if (!ok || !data.success) {
            toast(data.message || 'No se pudieron cargar los tiempos de la clase.', 'error');
            otEditorContainer.style.display = 'none';
            otEmptyState.style.display = 'flex';
            return;
        }

        currentClassPayload = data.data;
        otDraft = {};
        (currentClassPayload.items || []).forEach((item) => {
            otDraft[item.proceso_key] = Number(item.tiempo_actual ?? 0);
        });

        otProcFilter.disabled = false;
        renderClassSummary();
        renderOtTable();
    }

    function renderClassSummary() {
        if (!currentClassPayload) return;
        const { ot, clase, active_operators: activeOps } = currentClassPayload;

        sumOtId.textContent = `OT ${ot.id}`;
        sumMoldura.textContent = ot.moldura || '—';
        sumClase.textContent = clase.base_type && clase.base_type !== clase.nombre
            ? `${clase.nombre} (${clase.base_type})`
            : clase.nombre;
        sumTamanio.textContent = clase.tamanio || 'Chico';
        sumPedido.textContent = `${clase.pedido} pzas`;
        sumTermino.textContent = clase.fecha_termino || 'Sin calcular';
        otTableTitle.textContent = `Tiempos — OT ${ot.id} · ${clase.nombre}`;

        if (Array.isArray(activeOps) && activeOps.length > 0) {
            otActiveOpsBanner.style.display = 'flex';
            otActiveOpsList.innerHTML = activeOps.map((op) => `
                <span class="tp-op-pill">
                    ${escapeHtml(op.operador)} (${escapeHtml(op.matricula)}) · ${escapeHtml(op.maquina)} · ${escapeHtml(op.proceso)} (${op.t_estandar} min)
                </span>
            `).join('');
        } else {
            otActiveOpsBanner.style.display = 'none';
            otActiveOpsList.innerHTML = '';
        }
    }

    function getOtChanges() {
        if (!currentClassPayload || !Array.isArray(currentClassPayload.items)) return [];
        const list = [];
        currentClassPayload.items.forEach((item) => {
            const cur = Number(item.tiempo_actual ?? 0);
            const draftVal = Number(otDraft[item.proceso_key] ?? cur);
            if (Number.isFinite(draftVal) && draftVal !== cur) {
                list.push({
                    proceso_key: item.proceso_key,
                    label: item.label,
                    antes: cur,
                    despues: draftVal,
                    activo_en_ot: Boolean(item.activo_en_ot),
                });
            }
        });
        return list;
    }

    function updateOtActionState() {
        const changes = getOtChanges();
        const hasInvalid = validateOtDraft().length > 0;
        if (changes.length > 0) {
            otDirtyBadge.style.display = 'inline-flex';
            otDirtyBadge.textContent = `${changes.length} Sin guardar`;
        } else {
            otDirtyBadge.style.display = 'none';
        }
        btnOtSave.disabled = changes.length === 0 || hasInvalid;
        btnOtRestore.disabled = !currentClassPayload || (currentClassPayload.items || []).length === 0;
    }

    function validateOtDraft() {
        if (!currentClassPayload) return [];
        const errors = [];
        (currentClassPayload.items || []).forEach((item) => {
            const raw = otDraft[item.proceso_key];
            const minAllowed = item.activo_en_ot ? 1 : 0;
            if (!Number.isInteger(raw) || raw < minAllowed || raw > 1440) {
                errors.push({
                    key: item.proceso_key,
                    message: item.activo_en_ot
                        ? `"${item.label}" está activo en la O.T. y requiere entre 1 y 1440 min.`
                        : `"${item.label}" debe estar entre 0 y 1440 min.`,
                });
            }
        });
        return errors;
    }

    function renderOtTable() {
        if (!currentClassPayload) return;
        const filterMode = otProcFilter.value || 'all';
        const items = (currentClassPayload.items || []).filter((item) => {
            if (filterMode === 'active') return item.activo_en_ot;
            if (filterMode === 'diff') {
                const draftVal = Number(otDraft[item.proceso_key] ?? item.tiempo_actual);
                return draftVal !== Number(item.tiempo_estandar);
            }
            return true;
        });

        otProcCountBadge.textContent = `${items.length} ${items.length === 1 ? 'Proceso' : 'Procesos'}`;

        if (items.length === 0) {
            otTimesTbody.innerHTML = `
                <tr>
                    <td colspan="8" class="tp-loading-row">No hay procesos que coincidan con el filtro seleccionado.</td>
                </tr>
            `;
            updateOtActionState();
            return;
        }

        otTimesTbody.innerHTML = items.map((item) => {
            const cur = Number(item.tiempo_actual ?? 0);
            const std = Number(item.tiempo_estandar ?? 0);
            const val = Number(otDraft[item.proceso_key] ?? cur);
            const minAllowed = item.activo_en_ot ? 1 : 0;
            const isDirty = val !== cur;
            const isInvalid = !Number.isInteger(val) || val < minAllowed || val > 1440;

            const statusHtml = item.activo_en_ot
                ? `<span class="tp-status-badge tp-status-active">Activo (${item.maquinas} máq.)</span>`
                : `<span class="tp-status-badge tp-status-inactive">Inactivo en O.T.</span>`;

            const opBadge = item.operadores_en_maquina > 0
                ? `<span class="tp-status-badge tp-status-machining">En máquina</span>`
                : '';

            const meta420 = isInvalid ? '—' : calcMeta(val, 420);
            const meta660 = isInvalid ? '—' : calcMeta(val, 660);

            return `
                <tr class="${isDirty ? 'tp-row-dirty' : ''}" data-key="${escapeHtml(item.proceso_key)}">
                    <td data-label="Proceso">
                        <span class="tp-proc-name">${escapeHtml(item.label)}</span>
                        <span class="tp-proc-sub">${escapeHtml(item.proceso_key)}</span>
                    </td>
                    <td data-label="Estado en O.T.">${statusHtml}${opBadge}</td>
                    <td data-label="Estándar (min)">${std} min</td>
                    <td data-label="Actual (min)"><strong>${cur} min</strong></td>
                    <td data-label="Nuevo Tiempo (min)">
                        <div class="tp-stepper">
                            <button type="button" class="tp-step-btn" data-step="-1" data-scope="ot" data-key="${escapeHtml(item.proceso_key)}" aria-label="Restar 1 minuto">−</button>
                            <input
                                type="number"
                                name="ot_time_${escapeHtml(item.proceso_key)}"
                                class="tp-time-input ${isDirty ? 'is-dirty' : ''} ${isInvalid ? 'is-invalid' : ''}"
                                data-scope="ot"
                                data-key="${escapeHtml(item.proceso_key)}"
                                min="${minAllowed}"
                                max="1440"
                                step="1"
                                aria-label="Nuevo tiempo para ${escapeHtml(item.label)}"
                                value="${Number.isFinite(val) ? val : ''}"
                            >
                            <button type="button" class="tp-step-btn" data-step="1" data-scope="ot" data-key="${escapeHtml(item.proceso_key)}" aria-label="Sumar 1 minuto">+</button>
                        </div>
                    </td>
                    <td data-label="Diferencia" class="tp-cell-diff">${formatDiffPill(cur, val)}</td>
                    <td data-label="Meta 8h (420)" class="tp-cell-meta420"><span class="tp-meta-val">${formatJuegos(meta420)}</span></td>
                    <td data-label="Meta 12h (660)" class="tp-cell-meta660"><span class="tp-meta-val-ext">${formatJuegos(meta660)}</span></td>
                </tr>
            `;
        }).join('');

        updateOtActionState();
    }

    btnOtRestore?.addEventListener('click', () => {
        if (!currentClassPayload) return;
        let restored = 0;
        (currentClassPayload.items || []).forEach((item) => {
            const target = item.activo_en_ot ? Math.max(1, Number(item.tiempo_estandar || 1)) : Number(item.tiempo_estandar || 0);
            if (otDraft[item.proceso_key] !== target) {
                otDraft[item.proceso_key] = target;
                restored++;
            }
        });
        if (restored === 0) {
            toast('Todos los procesos ya coinciden con el estándar vigente.', 'info');
            return;
        }
        renderOtTable();
        toast(`Se cargaron ${restored} tiempo(s) desde la plantilla estándar. Haz clic en "Guardar cambios" para confirmar.`, 'info');
    });

    btnOtSave?.addEventListener('click', () => {
        const errors = validateOtDraft();
        if (errors.length > 0) {
            toast(errors[0].message, 'error');
            return;
        }
        const changes = getOtChanges();
        if (changes.length === 0) {
            toast('No hay cambios pendientes para guardar.', 'info');
            return;
        }
        openSaveModal('ot', changes);
    });

    // ══════════════════════════════════════════════════════════════════════
    // PESTAÑA 2: PLANTILLA MAESTRA — MATRIZ 3 TAMAÑOS (CHICO/MEDIANO/GRANDE)
    // ══════════════════════════════════════════════════════════════════════
    function getActiveFamilyObj() {
        return (templateCatalog.families || []).find((f) => f.tipo_base === currentTplFamily) || null;
    }

    function initTemplateSelectors() {
        const families = templateCatalog.families || [];
        tplFamilySelect.innerHTML = '';

        families.forEach((fam) => {
            const opt = document.createElement('option');
            opt.value = fam.tipo_base;
            opt.textContent = fam.has_sizes ? `${fam.tipo_base} (Chico / Mediano / Grande)` : `${fam.tipo_base} (Estándar único)`;
            tplFamilySelect.appendChild(opt);
        });

        if (tabCountTpl) tabCountTpl.textContent = String(families.length);

        if (families.length > 0) {
            currentTplFamily = currentTplFamily && families.some((f) => f.tipo_base === currentTplFamily)
                ? currentTplFamily
                : families[0].tipo_base;
            tplFamilySelect.value = currentTplFamily;
            populateTemplateSizes();
        }
    }

    function populateTemplateSizes() {
        const fam = getActiveFamilyObj();
        tplSizeSelect.innerHTML = '';
        if (!fam) return;

        if (fam.has_sizes) {
            const allOpt = document.createElement('option');
            allOpt.value = 'ALL';
            allOpt.textContent = 'Todos (Chico · Mediano · Grande)';
            tplSizeSelect.appendChild(allOpt);

            fam.sizes.forEach((sz) => {
                const opt = document.createElement('option');
                opt.value = sz;
                opt.textContent = `Solo ${sz}`;
                tplSizeSelect.appendChild(opt);
            });
            tplSizeSelect.disabled = false;
            currentTplViewSize = (currentTplViewSize === 'ALL' || fam.sizes.includes(currentTplViewSize))
                ? currentTplViewSize
                : 'ALL';
        } else {
            const opt = document.createElement('option');
            opt.value = 'Unico';
            opt.textContent = 'Tamaño Único';
            tplSizeSelect.appendChild(opt);
            tplSizeSelect.disabled = true;
            currentTplViewSize = 'Unico';
        }

        tplSizeSelect.value = currentTplViewSize;
        loadFamilyMatrixDraft();
        renderTemplateTable();
    }

    function loadFamilyMatrixDraft() {
        tplMatrixDraft = {};
        const fam = getActiveFamilyObj();
        if (!fam || !fam.templates) return;

        fam.sizes.forEach((sz) => {
            tplMatrixDraft[sz] = {};
            const tpl = fam.templates[sz];
            (tpl?.items || []).forEach((item) => {
                tplMatrixDraft[sz][item.proceso_key] = Number(item.tiempo_minutos ?? 0);
            });
        });
    }

    function getVisibleSizes() {
        const fam = getActiveFamilyObj();
        if (!fam) return [];
        if (!fam.has_sizes) return ['Unico'];
        return currentTplViewSize === 'ALL' ? fam.sizes : [currentTplViewSize];
    }

    function getTemplateChanges() {
        const fam = getActiveFamilyObj();
        if (!fam || !fam.templates) return [];
        const list = [];

        fam.sizes.forEach((sz) => {
            const tpl = fam.templates[sz];
            (tpl?.items || []).forEach((item) => {
                const cur = Number(item.tiempo_minutos ?? 0);
                const draftVal = Number(tplMatrixDraft[sz]?.[item.proceso_key] ?? cur);
                if (Number.isFinite(draftVal) && draftVal !== cur) {
                    const sizeSuffix = sz === 'Unico' ? '' : ` [${sz}]`;
                    list.push({
                        tamanio: sz,
                        proceso_key: item.proceso_key,
                        label: `${item.label}${sizeSuffix}`,
                        antes: cur,
                        despues: draftVal,
                    });
                }
            });
        });
        return list;
    }

    function validateTemplateDraft() {
        const fam = getActiveFamilyObj();
        if (!fam || !fam.templates) return [];
        const errors = [];

        fam.sizes.forEach((sz) => {
            const tpl = fam.templates[sz];
            (tpl?.items || []).forEach((item) => {
                const raw = tplMatrixDraft[sz]?.[item.proceso_key];
                if (!Number.isInteger(raw) || raw < 0 || raw > 1440) {
                    const sizeTag = sz === 'Unico' ? '' : ` (${sz})`;
                    errors.push({
                        key: `${sz}|${item.proceso_key}`,
                        message: `El tiempo estándar de "${item.label}"${sizeTag} debe ser un entero entre 0 y 1440 min.`,
                    });
                }
            });
        });
        return errors;
    }

    function updateTemplateActionState() {
        const changes = getTemplateChanges();
        const hasInvalid = validateTemplateDraft().length > 0;
        if (changes.length > 0) {
            tplDirtyBadge.style.display = 'inline-flex';
            tplDirtyBadge.textContent = `${changes.length} Sin guardar`;
        } else {
            tplDirtyBadge.style.display = 'none';
        }
        btnTplSave.disabled = !cfg.tablesReady || changes.length === 0 || hasInvalid;
    }

    function renderTemplateTable() {
        const fam = getActiveFamilyObj();
        if (!fam) {
            tplTimesTbody.innerHTML = '<tr><td colspan="4" class="tp-loading-row">Selecciona una familia de clase.</td></tr>';
            return;
        }

        const visibleSizes = getVisibleSizes();
        const viewLabel = !fam.has_sizes
            ? 'Estándar Único'
            : (currentTplViewSize === 'ALL' ? 'Chico · Mediano · Grande' : `Solo ${currentTplViewSize}`);
        tplTableTitle.textContent = `Plantilla Maestra — ${fam.tipo_base} (${viewLabel})`;

        // Encabezado dinámico según los tamaños visibles
        tplTimesThead.innerHTML = `
            <tr>
                <th class="tp-col-proc">Proceso</th>
                ${visibleSizes.map((sz) => {
                    const title = sz === 'Unico' ? 'Estándar (min · Meta 420 / 660)' : `${sz} (min · Meta 420 / 660)`;
                    return `<th class="tp-col-size-group">${escapeHtml(title)}</th>`;
                }).join('')}
            </tr>
        `;

        // Usar la lista de procesos del primer tamaño de la familia
        const refItems = fam.templates[fam.sizes[0]]?.items || [];
        const q = (tplSearch.value || '').trim().toLowerCase();
        const filteredProcs = refItems.filter((item) => {
            if (!q) return true;
            return item.label.toLowerCase().includes(q) || item.proceso_key.toLowerCase().includes(q);
        });

        tplCountBadge.textContent = `${filteredProcs.length} ${filteredProcs.length === 1 ? 'Proceso' : 'Procesos'}`;

        if (filteredProcs.length === 0) {
            tplTimesTbody.innerHTML = `<tr><td colspan="${visibleSizes.length + 1}" class="tp-loading-row">No se encontraron procesos con ese filtro.</td></tr>`;
            updateTemplateActionState();
            return;
        }

        // Indexar por tamaño y clave para lookup rápido
        const itemMap = {};
        fam.sizes.forEach((sz) => {
            itemMap[sz] = {};
            (fam.templates[sz]?.items || []).forEach((it) => {
                itemMap[sz][it.proceso_key] = it;
            });
        });

        tplTimesTbody.innerHTML = filteredProcs.map((proc) => {
            let rowDirty = false;
            const cellsHtml = visibleSizes.map((sz) => {
                const it = itemMap[sz]?.[proc.proceso_key];
                const cur = Number(it?.tiempo_minutos ?? 0);
                const val = Number(tplMatrixDraft[sz]?.[proc.proceso_key] ?? cur);
                const isDirty = val !== cur;
                const isInvalid = !Number.isInteger(val) || val < 0 || val > 1440;
                if (isDirty) rowDirty = true;

                const meta420 = isInvalid ? '—' : calcMeta(val, 420);
                const meta660 = isInvalid ? '—' : calcMeta(val, 660);
                const dataLabel = sz === 'Unico' ? 'Estándar (min)' : sz;
                const hintText = isDirty ? `Antes: ${cur} min` : (val === 0 ? 'No aplica (0)' : `Actual: ${cur} min`);

                return `
                    <td data-label="${escapeHtml(dataLabel)}" data-size="${escapeHtml(sz)}" data-key="${escapeHtml(proc.proceso_key)}">
                        <div class="tp-matrix-cell">
                            <div class="tp-stepper">
                                <button type="button" class="tp-step-btn" data-step="-1" data-scope="template" data-size="${escapeHtml(sz)}" data-key="${escapeHtml(proc.proceso_key)}" aria-label="Restar 1 minuto">−</button>
                                <input
                                    type="number"
                                    name="tpl_time_${escapeHtml(sz)}_${escapeHtml(proc.proceso_key)}"
                                    class="tp-time-input ${isDirty ? 'is-dirty' : ''} ${isInvalid ? 'is-invalid' : ''}"
                                    data-scope="template"
                                    data-size="${escapeHtml(sz)}"
                                    data-key="${escapeHtml(proc.proceso_key)}"
                                    min="0"
                                    max="1440"
                                    step="1"
                                    aria-label="Estándar ${escapeHtml(sz)} para ${escapeHtml(proc.label)}"
                                    value="${Number.isFinite(val) ? val : ''}"
                                >
                                <button type="button" class="tp-step-btn" data-step="1" data-scope="template" data-size="${escapeHtml(sz)}" data-key="${escapeHtml(proc.proceso_key)}" aria-label="Sumar 1 minuto">+</button>
                            </div>
                            <div class="tp-matrix-metas">
                                <span class="tp-meta-chip tp-meta-420">420: <strong>${formatJuegos(meta420)}</strong></span>
                                <span class="tp-meta-chip tp-meta-660">660: <strong>${formatJuegos(meta660)}</strong></span>
                            </div>
                            <span class="tp-matrix-base-hint ${isDirty ? 'is-changed' : ''}">${escapeHtml(hintText)}</span>
                        </div>
                    </td>
                `;
            }).join('');

            return `
                <tr class="${rowDirty ? 'tp-row-dirty' : ''}" data-key="${escapeHtml(proc.proceso_key)}">
                    <td data-label="Proceso">
                        <span class="tp-proc-name">${escapeHtml(proc.label)}</span>
                        <span class="tp-proc-sub">${escapeHtml(proc.proceso_key)}</span>
                    </td>
                    ${cellsHtml}
                </tr>
            `;
        }).join('');

        updateTemplateActionState();
    }

    tplFamilySelect?.addEventListener('change', () => {
        currentTplFamily = tplFamilySelect.value;
        populateTemplateSizes();
    });

    tplSizeSelect?.addEventListener('change', () => {
        currentTplViewSize = tplSizeSelect.value;
        renderTemplateTable();
    });

    tplSearch?.addEventListener('input', () => {
        renderTemplateTable();
    });

    btnTplLimpiar?.addEventListener('click', () => {
        tplSearch.value = '';
        const fam = getActiveFamilyObj();
        if (fam && fam.has_sizes) {
            currentTplViewSize = 'ALL';
            tplSizeSelect.value = 'ALL';
        }
        renderTemplateTable();
    });

    btnTplRestore?.addEventListener('click', () => {
        const fam = getActiveFamilyObj();
        if (!fam) return;
        const sizesToRestore = getVisibleSizes();
        let restored = 0;

        sizesToRestore.forEach((sz) => {
            const tpl = fam.templates[sz];
            (tpl?.items || []).forEach((item) => {
                const defVal = Number(item.default_minutos ?? 0);
                if (tplMatrixDraft[sz][item.proceso_key] !== defVal) {
                    tplMatrixDraft[sz][item.proceso_key] = defVal;
                    restored++;
                }
            });
        });

        if (restored === 0) {
            toast('La plantilla ya coincide con los valores base del sistema.', 'info');
            return;
        }
        renderTemplateTable();
        toast(`Se cargaron ${restored} valor(es) base. Haz clic en "Guardar plantilla" para confirmar.`, 'info');
    });

    btnTplSave?.addEventListener('click', () => {
        const errors = validateTemplateDraft();
        if (errors.length > 0) {
            toast(errors[0].message, 'error');
            return;
        }
        const changes = getTemplateChanges();
        if (changes.length === 0) {
            toast('No hay cambios pendientes en la plantilla.', 'info');
            return;
        }
        openSaveModal('template', changes);
    });

    // ── Delegación de inputs y botones - / + para ambas tablas ────────────
    document.addEventListener('input', (e) => {
        const input = e.target.closest('.tp-time-input');
        if (!input) return;
        const scope = input.dataset.scope;
        const key = input.dataset.key;
        const size = input.dataset.size || '';
        const parsed = input.value === '' ? NaN : Number(input.value);

        if (scope === 'ot') {
            otDraft[key] = parsed;
            syncOtRowDom(input.closest('tr'), key, parsed);
            updateOtActionState();
        } else if (scope === 'template') {
            if (!tplMatrixDraft[size]) tplMatrixDraft[size] = {};
            tplMatrixDraft[size][key] = parsed;
            syncTemplateCellDom(input.closest('td'), size, key, parsed);
            updateTemplateActionState();
        }
    });

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.tp-step-btn');
        if (!btn) return;
        const scope = btn.dataset.scope;
        const key = btn.dataset.key;
        const size = btn.dataset.size || '';
        const step = parseInt(btn.dataset.step, 10) || 0;
        const container = btn.closest('.tp-stepper');
        const input = container?.querySelector('.tp-time-input');
        if (!input) return;

        const minAllowed = parseInt(input.min, 10) || 0;
        const currentNum = parseInt(input.value, 10);
        const nextVal = Math.min(1440, Math.max(minAllowed, (Number.isFinite(currentNum) ? currentNum : 0) + step));
        input.value = String(nextVal);

        if (scope === 'ot') {
            otDraft[key] = nextVal;
            syncOtRowDom(btn.closest('tr'), key, nextVal);
            updateOtActionState();
        } else {
            if (!tplMatrixDraft[size]) tplMatrixDraft[size] = {};
            tplMatrixDraft[size][key] = nextVal;
            syncTemplateCellDom(btn.closest('td'), size, key, nextVal);
            updateTemplateActionState();
        }
    });

    function syncOtRowDom(row, key, val) {
        if (!row || !currentClassPayload) return;
        const item = (currentClassPayload.items || []).find((i) => i.proceso_key === key);
        const baseVal = Number(item?.tiempo_actual ?? 0);
        const minAllowed = item?.activo_en_ot ? 1 : 0;

        const isInvalid = !Number.isInteger(val) || val < minAllowed || val > 1440;
        const isDirty = !isInvalid && val !== baseVal;
        const input = row.querySelector('.tp-time-input');
        if (input) {
            input.classList.toggle('is-dirty', isDirty);
            input.classList.toggle('is-invalid', isInvalid);
        }
        row.classList.toggle('tp-row-dirty', isDirty);

        const diffCell = row.querySelector('.tp-cell-diff');
        if (diffCell) {
            diffCell.innerHTML = isInvalid
                ? '<span class="tp-diff-pill tp-diff-up">Valor inválido</span>'
                : formatDiffPill(baseVal, val);
        }

        const meta420Cell = row.querySelector('.tp-cell-meta420');
        const meta660Cell = row.querySelector('.tp-cell-meta660');
        const m420 = isInvalid ? '—' : calcMeta(val, 420);
        const m660 = isInvalid ? '—' : calcMeta(val, 660);
        if (meta420Cell) meta420Cell.innerHTML = `<span class="tp-meta-val">${formatJuegos(m420)}</span>`;
        if (meta660Cell) meta660Cell.innerHTML = `<span class="tp-meta-val-ext">${formatJuegos(m660)}</span>`;
    }

    function syncTemplateCellDom(cell, size, key, val) {
        if (!cell) return;
        const fam = getActiveFamilyObj();
        const item = (fam?.templates?.[size]?.items || []).find((i) => i.proceso_key === key);
        const baseVal = Number(item?.tiempo_minutos ?? 0);

        const isInvalid = !Number.isInteger(val) || val < 0 || val > 1440;
        const isDirty = !isInvalid && val !== baseVal;
        const input = cell.querySelector('.tp-time-input');
        if (input) {
            input.classList.toggle('is-dirty', isDirty);
            input.classList.toggle('is-invalid', isInvalid);
        }

        const m420 = isInvalid ? '—' : calcMeta(val, 420);
        const m660 = isInvalid ? '—' : calcMeta(val, 660);
        const chip420 = cell.querySelector('.tp-meta-420 strong');
        const chip660 = cell.querySelector('.tp-meta-660 strong');
        if (chip420) chip420.textContent = formatJuegos(m420);
        if (chip660) chip660.textContent = formatJuegos(m660);

        const hint = cell.querySelector('.tp-matrix-base-hint');
        if (hint) {
            hint.classList.toggle('is-changed', isDirty);
            hint.textContent = isInvalid
                ? 'Valor inválido (0–1440)'
                : (isDirty ? `Antes: ${baseVal} min` : (val === 0 ? 'No aplica (0)' : `Actual: ${baseVal} min`));
        }

        const row = cell.closest('tr');
        if (row) {
            const anyDirtyInRow = Array.from(row.querySelectorAll('.tp-time-input')).some((inp) => inp.classList.contains('is-dirty'));
            row.classList.toggle('tp-row-dirty', anyDirtyInRow);
        }
    }

    // ══════════════════════════════════════════════════════════════════════
    // MODAL DE CONFIRMACIÓN (ANTES -> DESPUÉS + MOTIVO)
    // ══════════════════════════════════════════════════════════════════════
    function openSaveModal(mode, changes) {
        pendingSaveMode = mode;

        if (mode === 'ot' && currentClassPayload) {
            modalSaveTitle.textContent = 'Confirmar Tiempos de O.T.';
            modalSaveContext.textContent = `OT ${currentClassPayload.ot.id} · ${currentClassPayload.clase.nombre} (${currentClassPayload.clase.tamanio})`;
        } else {
            const touchedSizes = Array.from(new Set(changes.map((c) => c.tamanio === 'Unico' ? 'Estándar Único' : c.tamanio)));
            modalSaveTitle.textContent = 'Confirmar Plantilla Maestra';
            modalSaveContext.textContent = `Plantilla Estándar · ${currentTplFamily} (${touchedSizes.join(', ')}) — Aplica a futuras OTs`;
        }

        modalDiffCount.textContent = String(changes.length);
        modalDiffList.innerHTML = changes.map((c) => `
            <div class="tp-diff-row">
                <strong>${escapeHtml(c.label)}</strong>
                <span>${c.antes} min → <strong>${c.despues} min</strong> ${formatDiffPill(c.antes, c.despues)}</span>
            </div>
        `).join('');

        reasonCategorySelect.value = '';
        reasonDetailInput.value = '';
        detailReqStar.style.display = 'none';
        reasonDetailInput.required = false;

        modalSave.style.display = 'flex';
        modalSave.setAttribute('aria-hidden', 'false');
    }

    function closeSaveModal() {
        if (document.activeElement && modalSave && modalSave.contains(document.activeElement)) {
            document.activeElement.blur();
        }
        modalSave.style.display = 'none';
        modalSave.setAttribute('aria-hidden', 'true');
        pendingSaveMode = null;
    }

    document.querySelectorAll('[data-close="modal-confirm-save"]').forEach((btn) => {
        btn.addEventListener('click', closeSaveModal);
    });

    modalSave?.addEventListener('click', (e) => {
        if (e.target === modalSave) closeSaveModal();
    });

    reasonCategorySelect?.addEventListener('change', () => {
        const isOtro = reasonCategorySelect.value === 'otro';
        detailReqStar.style.display = isOtro ? 'inline' : 'none';
        reasonDetailInput.required = isOtro;
    });

    formConfirmSave?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!pendingSaveMode) return;

        const reasonCategory = reasonCategorySelect.value;
        const reasonDetail = reasonDetailInput.value.trim();

        if (!reasonCategory) {
            toast('Selecciona un motivo para registrar la modificación en bitácora.', 'warning');
            return;
        }
        if (reasonCategory === 'otro' && reasonDetail.length < 5) {
            toast('Describe el motivo con al menos 5 caracteres.', 'warning');
            return;
        }

        btnConfirmSubmit.disabled = true;

        try {
            if (pendingSaveMode === 'ot' && currentClassPayload) {
                const payload = {
                    times: otDraft,
                    reason_category: reasonCategory,
                    reason_detail: reasonDetail || null,
                    updated_token: currentClassPayload.clase.updated_token || '',
                };
                const { ok, status, data } = await apiRequest(
                    `${routes.classSaveBase}/${currentClassPayload.clase.id}`,
                    'POST',
                    payload
                );

                if (status === 409) {
                    closeSaveModal();
                    toast(data.message || 'Conflicto de edición simultánea. Recargando datos...', 'warning');
                    await loadClassTimes(currentClassPayload.clase.id);
                    return;
                }

                if (!ok || !data.success) {
                    toast(data.message || 'No se pudieron guardar los tiempos.', 'error');
                    return;
                }

                currentClassPayload = data.data;
                otDraft = {};
                (currentClassPayload.items || []).forEach((item) => {
                    otDraft[item.proceso_key] = Number(item.tiempo_actual ?? 0);
                });
                renderClassSummary();
                renderOtTable();
                closeSaveModal();
                toast(data.message || 'Tiempos actualizados correctamente.', 'success');
                logsLoaded = false;
                if (tabCountLogs) tabCountLogs.textContent = String((parseInt(tabCountLogs.textContent, 10) || 0) + 1);
            } else if (pendingSaveMode === 'template') {
                const payload = {
                    tipo_base: currentTplFamily,
                    times_by_size: tplMatrixDraft,
                    reason_category: reasonCategory,
                    reason_detail: reasonDetail || null,
                };
                const { ok, data } = await apiRequest(routes.templatesSave, 'POST', payload);

                if (!ok || !data.success) {
                    toast(data.message || 'No se pudo actualizar la plantilla estándar.', 'error');
                    return;
                }

                if (data.catalog) {
                    templateCatalog = data.catalog;
                }
                loadFamilyMatrixDraft();
                renderTemplateTable();
                closeSaveModal();
                toast(data.message || 'Plantilla estándar actualizada correctamente.', 'success');
                logsLoaded = false;
                if (tabCountLogs) tabCountLogs.textContent = String((parseInt(tabCountLogs.textContent, 10) || 0) + 1);
            }
        } finally {
            btnConfirmSubmit.disabled = false;
        }
    });

    // ══════════════════════════════════════════════════════════════════════
    // PESTAÑA 3: BITÁCORA DE CAMBIOS
    // ══════════════════════════════════════════════════════════════════════
    async function loadLogs(page = 1) {
        logsPage = page;
        logTbody.innerHTML = `
            <tr>
                <td colspan="6" class="tp-loading-row">
                    <img src="${escapeHtml(icons.loading || '')}" alt="" width="34" height="34" class="tp-loading-spinner">
                    Cargando bitácora de modificaciones...
                </td>
            </tr>
        `;

        const url = new URL(routes.logs, window.location.origin);
        url.searchParams.set('page', String(page));
        url.searchParams.set('scope', logScopeFilter.value || 'all');
        if (logSearch.value.trim() !== '') {
            url.searchParams.set('search', logSearch.value.trim());
        }

        const { ok, data } = await apiRequest(url.toString(), 'GET');
        if (!ok || !data.success) {
            logTbody.innerHTML = '<tr><td colspan="6" class="tp-loading-row">No se pudo cargar la bitácora.</td></tr>';
            return;
        }

        logsLoaded = true;
        const rows = Array.isArray(data.logs) ? data.logs : [];
        const meta = data.meta || { current_page: 1, last_page: 1, total: 0 };

        logResultsBadge.textContent = `${meta.total} ${meta.total === 1 ? 'Registro' : 'Registros'}`;
        if (tabCountLogs && (logScopeFilter.value === 'all' && logSearch.value.trim() === '')) {
            tabCountLogs.textContent = String(meta.total);
        }

        if (rows.length === 0) {
            logTbody.innerHTML = '<tr><td colspan="6" class="tp-loading-row">Aún no hay modificaciones registradas con los filtros actuales.</td></tr>';
            logPagination.style.display = 'none';
            return;
        }

        logTbody.innerHTML = rows.map((row) => {
            const scopeClass = row.scope === 'plantilla_maestra' ? 'tp-scope-tpl' : 'tp-scope-ot';
            const targetText = row.scope === 'plantilla_maestra'
                ? `${row.clase_nombre} (${row.tamanio === 'Unico' ? 'Único' : row.tamanio})`
                : `OT ${row.id_ot} · ${row.clase_nombre} (${row.tamanio})`;

            const changesHtml = (row.changes || []).map((c) => `
                <span class="tp-log-pill">${escapeHtml(c.label)}: ${c.antes}→${c.despues} min</span>
            `).join('');

            const detailHtml = row.reason_detail
                ? `<div class="tp-proc-sub">${escapeHtml(row.reason_detail)}</div>`
                : '';

            return `
                <tr>
                    <td data-label="Fecha / Hora"><strong>${escapeHtml(row.created_at)}</strong></td>
                    <td data-label="Alcance"><span class="tp-scope-badge ${scopeClass}">${escapeHtml(row.scope_label)}</span></td>
                    <td data-label="O.T. / Clase"><strong>${escapeHtml(targetText)}</strong></td>
                    <td data-label="Responsable">
                        <div>${escapeHtml(row.modified_by_name)}</div>
                        <span class="tp-proc-sub">${escapeHtml(row.modified_by_matricula)}</span>
                    </td>
                    <td data-label="Motivo">
                        <div><strong>${escapeHtml(row.reason_label)}</strong></div>
                        ${detailHtml}
                    </td>
                    <td data-label="Cambios Realizados">
                        <div class="tp-log-changes">${changesHtml || '—'}</div>
                    </td>
                </tr>
            `;
        }).join('');

        if (meta.last_page > 1) {
            logPagination.style.display = 'flex';
            logPageInfo.textContent = `Página ${meta.current_page} de ${meta.last_page}`;
            btnLogPrev.disabled = meta.current_page <= 1;
            btnLogNext.disabled = meta.current_page >= meta.last_page;
        } else {
            logPagination.style.display = 'none';
        }
    }

    let logSearchTimer = null;
    logSearch?.addEventListener('input', () => {
        clearTimeout(logSearchTimer);
        logSearchTimer = setTimeout(() => loadLogs(1), 280);
    });
    logScopeFilter?.addEventListener('change', () => loadLogs(1));
    btnLogRefresh?.addEventListener('click', () => loadLogs(1));
    btnLogPrev?.addEventListener('click', () => { if (logsPage > 1) loadLogs(logsPage - 1); });
    btnLogNext?.addEventListener('click', () => { if (logsPage < 9999) loadLogs(logsPage + 1); });

    // ── Inicialización ────────────────────────────────────────────────────
    populateWorkOrderSelect();
    initTemplateSelectors();
});
