/**
 * r_interno_salidas.js
 * Módulo JavaScript para la vista "Salida de Molduras" — Calidad Fundición
 * Grupo Industrial Saavedra
 *
 * Responsabilidades:
 *  1. Autoguardado de celdas del grid (debounce 1500ms)
 *  2. Autoguardado de observaciones (debounce 2000ms)
 *  3. Actualización del encabezado (consignación + fecha)
 *  4. Selector dinámico OT → Clases (en la vista index)
 *  5. Panel de log de auditoría (carga bajo demanda)
 */

(function () {
    'use strict';

    // ─── CONSTANTES ──────────────────────────────────────────────────
    const DEBOUNCE_CELDA   = 500;  // ms de espera por celda individual antes de guardar
    const DEBOUNCE_OBS     = 700;  // ms de espera antes de guardar observaciones
    const DEBOUNCE_HEADER  = 600;  // ms para guardar el encabezado

    // Timers independientes por celda (evita que escribir en otra celda cancele el guardado anterior)
    const pendingCellTimers = new Map();
    const pendingCellInputs = new Map();
    let pendingObsTimer = null;
    let pendingHeaderTimer = null;

    // ─── RESPALDO TEMPORAL DE SESIÓN (sobrevive recargas F5 hasta salir de la vista) ───
    const DRAFT_PREFIX = 'ri_salidas_draft_';
    let isLeavingView = false;

    function getNavigationType() {
        try {
            const entries = performance.getEntriesByType('navigation');
            if (entries && entries.length > 0 && entries[0].type) {
                return entries[0].type;
            }
            if (performance.navigation && performance.navigation.type === 1) {
                return 'reload';
            }
        } catch (_) {
            // Ignorar si la API no está disponible
        }
        return 'navigate';
    }

    function getDraftKey() {
        const rep = window.riReporte;
        if (!rep || !rep.id) return null;
        const uid = rep.userId ?? 'anon';
        return `${DRAFT_PREFIX}u${uid}_r${rep.id}`;
    }

    function readDraft() {
        const key = getDraftKey();
        if (!key) return { cells: {}, observaciones: undefined, header: {}, ui: null };
        try {
            const raw = sessionStorage.getItem(key);
            if (!raw) return { cells: {}, observaciones: undefined, header: {}, ui: null };
            const parsed = JSON.parse(raw);
            return {
                cells: parsed.cells || {},
                observaciones: parsed.observaciones,
                header: parsed.header || {},
                ui: parsed.ui || null,
            };
        } catch (_) {
            return { cells: {}, observaciones: undefined, header: {}, ui: null };
        }
    }

    function writeDraft(draft) {
        const key = getDraftKey();
        if (!key) return;
        try {
            const hasCells = draft.cells && Object.keys(draft.cells).length > 0;
            const hasObs = draft.observaciones !== undefined;
            const hasHeader = draft.header && Object.keys(draft.header).length > 0;
            const hasUi = Boolean(draft.ui);
            if (!hasCells && !hasObs && !hasHeader && !hasUi) {
                sessionStorage.removeItem(key);
            } else {
                sessionStorage.setItem(key, JSON.stringify(draft));
            }
        } catch (_) {
            // Ignorar si sessionStorage no está disponible
        }
    }

    function clearCurrentDraft() {
        const key = getDraftKey();
        if (!key) return;
        try {
            sessionStorage.removeItem(key);
        } catch (_) {
            // Ignorar
        }
    }

    function saveCellDraft(num, campo, valor) {
        const draft = readDraft();
        draft.cells[`${num}:${campo}`] = { num: parseInt(num, 10), campo, valor };
        writeDraft(draft);
    }

    function clearCellDraft(num, campo) {
        const draft = readDraft();
        delete draft.cells[`${num}:${campo}`];
        writeDraft(draft);
    }

    function saveObsDraft(valor) {
        const draft = readDraft();
        draft.observaciones = valor;
        writeDraft(draft);
    }

    function clearObsDraft() {
        const draft = readDraft();
        draft.observaciones = undefined;
        writeDraft(draft);
    }

    function saveHeaderDraft(campo, valor) {
        const draft = readDraft();
        draft.header[campo] = valor;
        writeDraft(draft);
    }

    function clearHeaderDraft(campo) {
        const draft = readDraft();
        delete draft.header[campo];
        writeDraft(draft);
    }

    /** Guarda el estado visual de edición (rangos, scroll y campo enfocado) para recargas */
    function saveUiProgress() {
        if (!window.riReporte?.id || isLeavingView) return;

        const desdeInput = document.getElementById('ri-range-desde');
        const hastaInput = document.getElementById('ri-range-hasta');
        const tableWrap  = document.querySelector('.ri-table-wrapper-unique');
        const activeEl   = document.activeElement;

        let activeId = null;
        let selStart = null;
        let selEnd   = null;
        if (
            activeEl &&
            activeEl.id &&
            (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA') &&
            activeEl.closest('.rd-sheet-container')
        ) {
            activeId = activeEl.id;
            try {
                if (typeof activeEl.selectionStart === 'number') {
                    selStart = activeEl.selectionStart;
                    selEnd   = activeEl.selectionEnd;
                }
            } catch (_) {
                // Algunos inputs numéricos no soportan selectionStart
            }
        }

        const draft = readDraft();
        draft.ui = {
            rangeDesde: desdeInput ? desdeInput.value : '',
            rangeHasta: hastaInput ? hastaInput.value : '',
            scrollY: window.scrollY || document.documentElement.scrollTop || 0,
            tableScrollLeft: tableWrap ? tableWrap.scrollLeft : 0,
            activeId,
            selStart,
            selEnd,
        };
        writeDraft(draft);
    }

    function clearAllSessionDrafts() {
        try {
            const toRemove = [];
            for (let i = 0; i < sessionStorage.length; i++) {
                const k = sessionStorage.key(i);
                if (k && k.startsWith(DRAFT_PREFIX)) {
                    toRemove.push(k);
                }
            }
            toRemove.forEach((k) => sessionStorage.removeItem(k));
        } catch (_) {
            // Ignorar
        }
    }

    /** Envía cualquier guardado con debounce pendiente (síncrono con keepalive o async) */
    function flushPendingSaves(keepalive = true) {
        const promises = [];

        pendingCellTimers.forEach((timerId, cellKey) => {
            clearTimeout(timerId);
            const input = pendingCellInputs.get(cellKey);
            if (input) {
                promises.push(guardarCelda(input, { keepalive }));
            }
        });
        pendingCellTimers.clear();
        pendingCellInputs.clear();

        if (pendingObsTimer) {
            clearTimeout(pendingObsTimer);
            pendingObsTimer = null;
            const textarea = document.getElementById('campo-observaciones');
            if (textarea) {
                promises.push(guardarObservaciones(textarea, { keepalive }));
            }
        }

        if (pendingHeaderTimer) {
            clearTimeout(pendingHeaderTimer);
            pendingHeaderTimer = null;
            const inputFecha = document.getElementById('campo-fecha-inicio');
            if (inputFecha && inputFecha.value) {
                promises.push(guardarHeader('fecha_inicio', inputFecha.value, { keepalive }));
            }
        }

        return promises;
    }

    /** Marca salida explícita de esta vista: envía pendientes al servidor y limpia borrador local */
    function markLeavingView() {
        isLeavingView = true;
        flushPendingSaves(true);
        clearCurrentDraft();
    }

    /**
     * Gestiona el ciclo de vida del respaldo temporal:
     * - Mantiene el progreso completo al recargar (F5 / Ctrl+R).
     * - Limpia el borrador local al salir de la vista, cambiar de reporte o cerrar sesión.
     */
    function initSessionDraftLifecycle() {
        const currentKey = getDraftKey();

        // Si estamos fuera de la vista de edición (ej. en el selector index), limpiar borradores previos
        if (!currentKey) {
            clearAllSessionDrafts();
            return;
        }

        // Limpiar borradores de otros usuarios o de otros reportes/vistas distintas a la actual
        try {
            const foreignKeys = [];
            for (let i = 0; i < sessionStorage.length; i++) {
                const k = sessionStorage.key(i);
                if (k && k.startsWith(DRAFT_PREFIX) && k !== currentKey) {
                    foreignKeys.push(k);
                }
            }
            foreignKeys.forEach((k) => sessionStorage.removeItem(k));
        } catch (_) {
            // Ignorar
        }

        // Si se llegó navegando desde otra vista (no por recarga F5), descartar el borrador previo
        const navType = getNavigationType();
        if (navType !== 'reload') {
            clearCurrentDraft();
        }

        // Al hacer clic en cualquier enlace que saque al usuario de esta vista, limpiar borrador local
        document.addEventListener('click', function (e) {
            const logoutLink = e.target.closest('a.btn-close-session, a[href*="logout"]');
            if (logoutLink) {
                isLeavingView = true;
                flushPendingSaves(true);
                clearAllSessionDrafts();
                return;
            }

            const link = e.target.closest('a[href]');
            if (!link) return;
            if (link.target === '_blank' || link.hasAttribute('download')) return;

            const rawHref = (link.getAttribute('href') || '').trim();
            if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:')) return;

            try {
                const targetUrl = new URL(link.href, window.location.origin);
                // Ignorar descargas de PDF que no sacan al usuario de la vista
                if (targetUrl.pathname.includes('/pdf/') && targetUrl.pathname.endsWith('/download')) {
                    return;
                }
                if (targetUrl.origin !== window.location.origin || targetUrl.pathname !== window.location.pathname) {
                    markLeavingView();
                }
            } catch (_) {
                // Ignorar URLs no válidas
            }
        }, true);

        // Antes de recargar o cerrar pestaña: vaciar pendientes y respaldar estado de edición
        const handlePageExit = () => {
            flushPendingSaves(true);
            if (isLeavingView) {
                clearCurrentDraft();
            } else {
                saveUiProgress();
            }
        };

        window.addEventListener('pagehide', handlePageExit);
        window.addEventListener('beforeunload', handlePageExit);
    }

    /**
     * Habilita o deshabilita los campos editables de una pieza (90°, LP y Descripción)
     * según si tiene estado seleccionado (✔ o ✘).
     */
    function actualizarInputsPieza(num, isSelected) {
        const disableInputs = !isSelected;
        const input90   = document.getElementById(`pieza-${num}-90`);
        const inputLp   = document.getElementById(`pieza-${num}-lp`);
        const inputDesc = document.getElementById(`pieza-${num}-desc`);

        if (input90) input90.disabled = disableInputs;
        if (inputLp) inputLp.disabled = disableInputs;
        if (inputDesc) inputDesc.disabled = disableInputs;
    }

    /**
     * Restaura cualquier cambio pendiente en sessionStorage (por recarga F5 o micro-corte)
     * y lo sincroniza automáticamente con el servidor.
     */
    function restaurarBorradorSesion() {
        const draft = readDraft();
        const cellEntries = Object.values(draft.cells || {});
        let restoredAny = false;

        // 1. Primero restaurar checkboxes (valor_simple) para habilitar 90°/LP/Descripción
        cellEntries
            .filter((entry) => entry.campo === 'valor_simple')
            .forEach((entry) => {
                const cbA = document.querySelector(`.ri-checkbox-aprobado[data-num="${entry.num}"]`);
                const cbR = document.querySelector(`.ri-checkbox-rechazado[data-num="${entry.num}"]`);
                const cbAj = document.querySelector(`.ri-checkbox-ajuste[data-num="${entry.num}"]`);
                const isA = entry.valor === '1';
                const isR = entry.valor === '0';
                const isAj = entry.valor === '2';
                if (cbA) cbA.checked = isA;
                if (cbR) cbR.checked = isR;
                if (cbAj) cbAj.checked = isAj;

                const header = document.getElementById(`molde-num-${entry.num}`);
                if (header) {
                    header.classList.remove('ri-badge-num--red', 'ri-badge-num--green', 'ri-badge-num--yellow', 'ri-badge-num--gray');
                    header.classList.add(isA ? 'ri-badge-num--green' : (isR ? 'ri-badge-num--red' : (isAj ? 'ri-badge-num--yellow' : 'ri-badge-num--gray')));
                }
                actualizarInputsPieza(entry.num, isA || isR || isAj);

                const targetCb = isAj ? cbAj : (isR ? cbR : cbA);
                if (targetCb) {
                    guardarCelda(targetCb);
                    restoredAny = true;
                }
            });

        // 2. Restaurar inputs de texto/número (valor_90, valor_lp, descripcion)
        cellEntries
            .filter((entry) => entry.campo !== 'valor_simple')
            .forEach((entry) => {
                const suffix = entry.campo === 'valor_90' ? '90' : (entry.campo === 'valor_lp' ? 'lp' : 'desc');
                const input = document.getElementById(`pieza-${entry.num}-${suffix}`);
                if (!input) return;

                input.value = entry.valor ?? '';
                const cbA = document.querySelector(`.ri-checkbox-aprobado[data-num="${entry.num}"]`);
                const cbR = document.querySelector(`.ri-checkbox-rechazado[data-num="${entry.num}"]`);
                const cbAj = document.querySelector(`.ri-checkbox-ajuste[data-num="${entry.num}"]`);
                if ((cbA && cbA.checked) || (cbR && cbR.checked) || (cbAj && cbAj.checked)) {
                    input.disabled = false;
                }
                guardarCelda(input);
                restoredAny = true;
            });

        // 3. Restaurar observaciones si había borrador pendiente
        if (draft.observaciones !== undefined) {
            const textarea = document.getElementById('campo-observaciones');
            if (textarea) {
                textarea.value = draft.observaciones ?? '';
                const counterEl = document.getElementById('obs-chars-used');
                if (counterEl) counterEl.textContent = textarea.value.length;
                guardarObservaciones(textarea);
                restoredAny = true;
            }
        }

        // 4. Restaurar encabezado si había borrador pendiente
        if (draft.header && draft.header.fecha_inicio) {
            const inputFecha = document.getElementById('campo-fecha-inicio');
            if (inputFecha) {
                inputFecha.value = draft.header.fecha_inicio;
                guardarHeader('fecha_inicio', inputFecha.value);
                restoredAny = true;
            }
        }

        // 5. Restaurar progreso visual de edición tras recarga (rangos, scroll y foco)
        if (draft.ui) {
            const ui = draft.ui;
            const desdeInput = document.getElementById('ri-range-desde');
            const hastaInput = document.getElementById('ri-range-hasta');

            if (desdeInput && ui.rangeDesde !== undefined) {
                desdeInput.value = ui.rangeDesde;
            }
            if (hastaInput && ui.rangeHasta !== undefined) {
                hastaInput.value = ui.rangeHasta;
            }

            requestAnimationFrame(() => {
                const tableWrap = document.querySelector('.ri-table-wrapper-unique');
                if (tableWrap && typeof ui.tableScrollLeft === 'number' && ui.tableScrollLeft > 0) {
                    tableWrap.scrollLeft = ui.tableScrollLeft;
                }
                if (typeof ui.scrollY === 'number' && ui.scrollY > 0) {
                    window.scrollTo({ top: ui.scrollY, behavior: 'auto' });
                }
                if (ui.activeId) {
                    const targetEl = document.getElementById(ui.activeId);
                    if (targetEl && !targetEl.disabled) {
                        targetEl.focus({ preventScroll: true });
                        try {
                            if (typeof ui.selStart === 'number' && typeof targetEl.setSelectionRange === 'function') {
                                targetEl.setSelectionRange(ui.selStart, ui.selEnd ?? ui.selStart);
                            }
                        } catch (_) {
                            // Ignorar en inputs numéricos
                        }
                    }
                }
            });

            // Limpiar ui del borrador una vez restaurado (se volverá a guardar si recarga de nuevo)
            const freshDraft = readDraft();
            freshDraft.ui = null;
            writeDraft(freshDraft);
            restoredAny = true;
        }

        if (restoredAny) {
            actualizarEstadoBotonesAccion();
        }
    }

    // ─── HELPERS ─────────────────────────────────────────────────────

    /**
     * Función debounce: retrasa la ejecución hasta que pase el tiempo indicado
     * sin nuevas llamadas. Útil para no saturar el servidor con cada pulsación.
     */
    function debounce(fn, delay) {
        let timer;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    /** CSRF token para las peticiones POST */
    function getCsrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    }

    let saveStatusTimer = null;

    /**
     * Actualiza el indicador de guardado global (#save-indicator).
     * @param {'idle'|'dirty'|'saving'|'saved'|'error'} estado
     */
    function setSaveIndicator(estado) {
        const indicator = document.getElementById('save-indicator');
        const text      = document.getElementById('save-status-text');
        if (!indicator || !text) return;

        if (saveStatusTimer) {
            clearTimeout(saveStatusTimer);
            saveStatusTimer = null;
        }

        indicator.className = 'ri-save-indicator';

        const estados = {
            idle:   { cls: 'ri-save-indicator--idle',   txt: 'Listo' },
            dirty:  { cls: 'ri-save-indicator--saving', txt: 'Hay cambios sin guardar...' },
            saving: { cls: 'ri-save-indicator--saving', txt: 'Hay cambios sin guardar...' },
            saved:  { cls: 'ri-save-indicator--saved',  txt: 'Cambios guardados correctamente' },
            error:  { cls: 'ri-save-indicator--error',  txt: 'Error al guardar cambios' },
        };

        const cfg = estados[estado] ?? estados.idle;
        if (cfg.cls) indicator.classList.add(cfg.cls);
        text.textContent = cfg.txt;

        // Auto-volver a "Listo" después de 3.5s si fue exitoso
        if (estado === 'saved') {
            saveStatusTimer = setTimeout(() => setSaveIndicator('idle'), 3500);
        }

        // Habilitar el botón de PDF dinámicamente si se detectan cambios
        if (estado === 'dirty' || estado === 'saving' || estado === 'saved') {
            const btnPdf = document.getElementById('btn-generate-pdf');
            if (btnPdf) {
                btnPdf.onclick = window.generateReportPdf;
                btnPdf.style.opacity = '1';
                btnPdf.style.cursor = 'pointer';
            }
        }
    }

    /**
     * Marca visualmente el input de la celda con el estado de guardado.
     * @param {HTMLInputElement} input
     * @param {'saving'|'saved'|'error'|null} estado
     */
    function setInputEstado(input, estado) {
        if (!input || input.type === 'checkbox') return;
        
        input.classList.remove('ri-celda__input--saving', 'ri-celda__input--saved', 'ri-celda__input--error');
        if (estado) {
            input.classList.add(`ri-celda__input--${estado}`);
        }
    }

    // ─── 1. AUTOGUARDADO DE CELDAS ───────────────────────────────────

    /**
     * Envía una petición AJAX para guardar una celda individual.
     * Registra automáticamente en el log de auditoría (lo hace el servidor).
     */
    async function guardarCelda(input, options = {}) {
        const reporteId   = input.dataset.reporteId;
        const numeroPieza = input.dataset.num;
        const campo       = input.dataset.campo;

        let valor;
        if (input.type === 'checkbox') {
            valor = input.checked ? input.value : null;
        } else {
            valor = input.value.trim() || null;
        }

        if (!reporteId || !numeroPieza || !campo) return;

        const cellKey = `${numeroPieza}:${campo}`;
        if (pendingCellTimers.has(cellKey)) {
            clearTimeout(pendingCellTimers.get(cellKey));
            pendingCellTimers.delete(cellKey);
            pendingCellInputs.delete(cellKey);
        }

        saveCellDraft(numeroPieza, campo, valor);
        setInputEstado(input, 'saving');
        setSaveIndicator('saving');

        try {
            const response = await fetch(window.routes['calidad.r_interno_salidas.autosave'], {
                method: 'POST',
                keepalive: Boolean(options.keepalive),
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    reporte_id:   parseInt(reporteId),
                    numero_pieza: parseInt(numeroPieza),
                    campo:        campo,
                    valor:        valor,
                }),
            });

            if (!response.ok) {
                const err = await response.json().catch(() => ({}));
                throw new Error(err.error || `Error HTTP ${response.status}`);
            }

            // Limpiar del borrador solo si el valor actual sigue siendo el que se guardó
            const valorActual = input.type === 'checkbox'
                ? (input.checked ? input.value : null)
                : (input.value.trim() || null);
            if (valorActual === valor) {
                clearCellDraft(numeroPieza, campo);
            }

            setInputEstado(input, 'saved');
            setSaveIndicator('saved');

            // Restaurar estilo normal después de 2.5s
            setTimeout(() => setInputEstado(input, null), 2500);

        } catch (error) {
            console.error('[RInternoSalidas][guardarCelda]', error);
            setInputEstado(input, 'error');
            setSaveIndicator('error');
        }
    }

    /** Programa el autoguardado independiente para una celda específica */
    function programarGuardadoCelda(input) {
        const numeroPieza = input.dataset.num;
        const campo       = input.dataset.campo;
        if (!numeroPieza || !campo) return;

        const cellKey = `${numeroPieza}:${campo}`;
        const valor   = input.value.trim() || null;

        saveCellDraft(numeroPieza, campo, valor);

        if (pendingCellTimers.has(cellKey)) {
            clearTimeout(pendingCellTimers.get(cellKey));
        }
        pendingCellInputs.set(cellKey, input);
        const timerId = setTimeout(() => {
            pendingCellTimers.delete(cellKey);
            pendingCellInputs.delete(cellKey);
            guardarCelda(input);
        }, DEBOUNCE_CELDA);
        pendingCellTimers.set(cellKey, timerId);
    }

    /**
     * Inicializa los listeners de autoguardado en todos los inputs del grid.
     * Usa delegación de eventos en el contenedor para soportar inputs dinámicos.
     */
    function initAutoguardadoCeldas() {
        // Delegación sobre el body para capturar grids de ambos formatos (inputs de texto/número)
        document.addEventListener('input', function (e) {
            const input = e.target.closest('.ri-input-autosave');
            if (!input || input.type === 'checkbox') return;

            setSaveIndicator('dirty');
            setInputEstado(input, 'saving');
            programarGuardadoCelda(input);
        });

        // Guardado inmediato al salir del campo (evita esperar debounce si el usuario cambia rápido o recarga)
        document.addEventListener('focusout', function (e) {
            const input = e.target.closest('.ri-input-autosave');
            if (!input || input.type === 'checkbox') return;

            const cellKey = `${input.dataset.num}:${input.dataset.campo}`;
            if (pendingCellTimers.has(cellKey)) {
                guardarCelda(input);
            }
        });

        // Delegación para checkboxes
        document.addEventListener('change', function (e) {
            const input = e.target.closest('.ri-input-autosave');
            if (!input || input.type !== 'checkbox') return;

            setSaveIndicator('dirty');
            setInputEstado(input, 'saving');

            // ── Lógica de exclusión mutua para ✔, ✘ y ⚠ (Necesita ajuste) ──
            const num = input.dataset.num || input.getAttribute('data-num');
            const isAprobado = input.classList.contains('ri-checkbox-aprobado');
            const isRechazado = input.classList.contains('ri-checkbox-rechazado');
            const isAjuste = input.classList.contains('ri-checkbox-ajuste');

            const cbAprobado = document.querySelector(`.ri-checkbox-aprobado[data-num="${num}"]`);
            const cbRechazado = document.querySelector(`.ri-checkbox-rechazado[data-num="${num}"]`);
            const cbAjuste = document.querySelector(`.ri-checkbox-ajuste[data-num="${num}"]`);

            if (input.checked) {
                // Desmarcar los otros checkboxes de esta pieza
                if (isAprobado) {
                    if (cbRechazado) cbRechazado.checked = false;
                    if (cbAjuste) cbAjuste.checked = false;
                } else if (isRechazado) {
                    if (cbAprobado) cbAprobado.checked = false;
                    if (cbAjuste) cbAjuste.checked = false;
                } else if (isAjuste) {
                    if (cbAprobado) cbAprobado.checked = false;
                    if (cbRechazado) cbRechazado.checked = false;
                }
            }

            guardarCelda(input);

            // ── Lógica UI especial para los Checkboxes (Moldes / Bombillos) ──
            const checkedA = cbAprobado ? cbAprobado.checked : false;
            const checkedR = cbRechazado ? cbRechazado.checked : false;
            const checkedAj = cbAjuste ? cbAjuste.checked : false;

            const header = document.getElementById(`molde-num-${num}`);

            if (header) {
                header.classList.remove('ri-badge-num--red', 'ri-badge-num--green', 'ri-badge-num--yellow', 'ri-badge-num--gray');
                if (checkedA) {
                    header.classList.add('ri-badge-num--green');
                } else if (checkedR) {
                    header.classList.add('ri-badge-num--red');
                } else if (checkedAj) {
                    header.classList.add('ri-badge-num--yellow');
                } else {
                    header.classList.add('ri-badge-num--gray');
                }
            }

            // Habilitar 90°, LP y Descripción cuando hay un estado seleccionado (✔, ✘ o ⚠)
            actualizarInputsPieza(num, checkedA || checkedR || checkedAj);

            actualizarEstadoBotonesAccion();
        });
    }

    // ─── 2. AUTOGUARDADO DE OBSERVACIONES ───────────────────────────

    async function guardarObservaciones(textarea, options = {}) {
        const reporteId    = textarea.dataset.reporteId;
        const observaciones = textarea.value;

        if (pendingObsTimer) {
            clearTimeout(pendingObsTimer);
            pendingObsTimer = null;
        }

        saveObsDraft(observaciones);
        const statusEl = document.getElementById('obs-status');

        if (statusEl) statusEl.textContent = 'Guardando...';
        setSaveIndicator('saving');

        try {
            const response = await fetch(window.routes['calidad.r_interno_salidas.observaciones'], {
                method: 'POST',
                keepalive: Boolean(options.keepalive),
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    reporte_id:    parseInt(reporteId),
                    observaciones: observaciones || null,
                }),
            });

            if (!response.ok) throw new Error(`Error HTTP ${response.status}`);

            if (textarea.value === observaciones) {
                clearObsDraft();
            }

            if (statusEl) {
                statusEl.textContent = '✓ Observaciones guardadas';
                setTimeout(() => { statusEl.textContent = ''; }, 3000);
            }
            setSaveIndicator('saved');

        } catch (error) {
            console.error('[RInternoSalidas][guardarObservaciones]', error);
            if (statusEl) statusEl.textContent = '✗ Error al guardar';
            setSaveIndicator('error');
        }
    }

    function initObservaciones() {
        const textarea = document.getElementById('campo-observaciones');
        if (!textarea) return;

        const counterEl = document.getElementById('obs-chars-used');

        // Contador de caracteres y autoguardado con respaldo de sesión
        textarea.addEventListener('input', function () {
            if (counterEl) counterEl.textContent = this.value.length;
            saveObsDraft(this.value);
            setSaveIndicator('dirty');
            if (pendingObsTimer) clearTimeout(pendingObsTimer);
            pendingObsTimer = setTimeout(() => {
                pendingObsTimer = null;
                guardarObservaciones(this);
            }, DEBOUNCE_OBS);
        });

        textarea.addEventListener('blur', function () {
            if (pendingObsTimer) {
                guardarObservaciones(this);
            }
        });
    }

    // ─── 3. ACTUALIZACIÓN DE ENCABEZADO ─────────────────────────────

    async function guardarHeader(campo, valor, options = {}) {
        const reporte = window.riReporte;
        if (!reporte) return;

        if (pendingHeaderTimer) {
            clearTimeout(pendingHeaderTimer);
            pendingHeaderTimer = null;
        }

        saveHeaderDraft(campo, valor);

        try {
            const body = { reporte_id: reporte.id };
            body[campo] = valor;

            const response = await fetch(window.routes['calidad.r_interno_salidas.updateHeader'], {
                method: 'POST',
                keepalive: Boolean(options.keepalive),
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept':       'application/json',
                },
                body: JSON.stringify(body),
            });

            if (!response.ok) throw new Error(`Error HTTP ${response.status}`);

            const data = await response.json();
            clearHeaderDraft(campo);

            // Si cambió la consignación, actualizar el display de total
            if (campo === 'cantidad_consignacion' && data.total_piezas !== undefined) {
                const totalEl      = document.getElementById('display-total-piezas');
                const consigEl     = document.getElementById('display-consignacion');
                if (totalEl) totalEl.textContent = data.total_piezas;
                if (consigEl) consigEl.textContent = valor;

                setSaveIndicator('saved');

                // Mostrar aviso de recarga si el total de piezas cambió
                if (data.total_piezas !== reporte.totalPiezas) {
                    mostrarAlerta(
                        'Consignación actualizada',
                        'El total de piezas cambió a ' + data.total_piezas + '. Recarga la página para ver el grid actualizado.',
                        'info'
                    );
                }
            } else {
                setSaveIndicator('saved');
            }

        } catch (error) {
            console.error('[RInternoSalidas][guardarHeader]', error);
            setSaveIndicator('error');
        }
    }

    function initHeader() {
        // Input de fecha de inicio
        const inputFecha = document.getElementById('campo-fecha-inicio');
        if (inputFecha) {
            inputFecha.addEventListener('change', function () {
                saveHeaderDraft('fecha_inicio', this.value);
                setSaveIndicator('dirty');
                if (pendingHeaderTimer) clearTimeout(pendingHeaderTimer);
                pendingHeaderTimer = setTimeout(() => {
                    pendingHeaderTimer = null;
                    guardarHeader('fecha_inicio', this.value);
                }, DEBOUNCE_HEADER);
            });
        }
    }

    // ─── 4. SELECTOR DINÁMICO OT → CLASES (vista index) ─────────────

    function initSelectorOT() {
        const selectOT    = document.getElementById('select-ot');
        const selectClase = document.getElementById('select-clase');
        const grupoClase  = document.getElementById('grupo-clase');
        const formAbrir   = document.getElementById('form-abrir-reporte');

        if (!selectOT || !selectClase) return;

        if (formAbrir) {
            formAbrir.addEventListener('submit', function (e) {
                e.preventDefault();
            });
        }

        const otClases = window.riOtClases ?? {};

        // Al seleccionar una OT, evaluar clases y redirigir o mostrar selector al lado
        selectOT.addEventListener('change', function () {
            const otId = this.value;
            selectClase.innerHTML = '<option value="">— Selecciona una clase —</option>';

            if (!otId) {
                if (grupoClase) grupoClase.style.display = 'none';
                return;
            }

            const clases = otClases[otId] ?? [];

            // Si solo hay una clase, auto-seleccionar y abrir directamente
            if (clases.length === 1) {
                const url = window.routes['calidad.r_interno_salidas.show']
                    .replace('%3Aot', encodeURIComponent(otId))
                    .replace(':ot', encodeURIComponent(otId))
                    .replace('%3Aclase', encodeURIComponent(clases[0]))
                    .replace(':clase', encodeURIComponent(clases[0]));
                window.location.href = url;
                return;
            }

            // Si hay múltiples clases, poblar y mostrar selector al lado
            clases.forEach(clase => {
                const opt = document.createElement('option');
                opt.value       = clase;
                opt.textContent = clase;
                selectClase.appendChild(opt);
            });

            if (grupoClase) {
                grupoClase.style.display = clases.length ? 'flex' : 'none';
            }
        });

        // Al seleccionar una clase, abrir el reporte inmediatamente
        selectClase.addEventListener('change', function () {
            const otId  = selectOT.value;
            const clase = this.value;

            if (otId && clase) {
                const url = window.routes['calidad.r_interno_salidas.show']
                    .replace('%3Aot', encodeURIComponent(otId))
                    .replace(':ot', encodeURIComponent(otId))
                    .replace('%3Aclase', encodeURIComponent(clase))
                    .replace(':clase', encodeURIComponent(clase));
                window.location.href = url;
            }
        });
    }

    // ─── 5. PANEL DE LOG DE AUDITORÍA Y FILTROS ──────────────────────

    function formatCampoLog(campo) {
        if (!campo) return '—';
        if (campo === 'observaciones') return '<span class="log-tag log-tag--header">Observaciones Generales</span>';
        if (campo === 'cantidad_consignacion') return '<span class="log-tag log-tag--header">Encabezado — Consignación</span>';
        if (campo === 'fecha_inicio') return '<span class="log-tag log-tag--header">Encabezado — Fecha Inicio</span>';
        if (campo === 'seleccion_ot_clase') return '<span class="log-tag log-tag--header">Acceso / Carga de Información</span>';

        const match = campo.match(/^pieza_(\d+)_(.+)$/);
        if (match) {
            const num = match[1];
            const tipo = match[2];
            let labelTipo = tipo;
            if (tipo === 'valor_simple') labelTipo = 'Liberación (Casilla ✔)';
            else if (tipo === 'valor_90') labelTipo = 'Cota 90°';
            else if (tipo === 'valor_lp') labelTipo = 'Cota LP';
            else if (tipo === 'descripcion') labelTipo = 'Motivo / Descripción';

            return `<span class="log-tag log-tag--pieza">Pieza N° <strong>${num}</strong> &mdash; ${labelTipo}</span>`;
        }

        return `<code>${escHtml(campo)}</code>`;
    }

    function formatValorLog(campo, valor) {
        if (valor === null || valor === undefined || valor === '' || valor === '—') {
            return '<span class="log-val-empty">— Vacío —</span>';
        }
        if (campo && campo.includes('valor_simple')) {
            if (valor === '1') {
                return '<span class="log-badge-val log-badge-val--ok">✔ Liberada</span>';
            } else if (valor === '2') {
                return '<span class="log-badge-val log-badge-val--ajuste" style="background:#fef9c3;color:#a16207;border:1px solid #facc15;padding:2px 6px;border-radius:4px;font-weight:700;">⚠ Necesita ajuste</span>';
            } else {
                return '<span class="log-badge-val log-badge-val--no">✘ No liberada</span>';
            }
        }
        return escHtml(valor);
    }

    function initLogPanel() {
        const btnToggle  = document.getElementById('btn-toggle-log');
        const logBody    = document.getElementById('log-body');
        const logLoading = document.getElementById('log-loading');
        const logContent = document.getElementById('log-content');
        const logEmpty   = document.getElementById('log-empty');
        const logTbody   = document.getElementById('log-tbody');

        if (!btnToggle || !logBody) return;

        const reporteId = document.getElementById('reporte-id-log')?.value;
        let logCargado  = false;
        let allLogs     = [];

        function renderLogs(logsToRender) {
            if (!logTbody) return;
            logTbody.innerHTML = '';

            if (!logsToRender || logsToRender.length === 0) {
                if (logEmpty) {
                    logEmpty.classList.remove('hidden');
                    logEmpty.textContent = 'Sin ediciones registradas que coincidan con los filtros.';
                }
                return;
            }

            if (logEmpty) logEmpty.classList.add('hidden');

            logsToRender.forEach((log) => {
                const idxOriginal = allLogs.indexOf(log);
                const tr = document.createElement('tr');
                tr.className = 'fade-in';
                tr.innerHTML = `
                    <td style="text-align: center; font-weight: 700;">${allLogs.length - idxOriginal}</td>
                    <td><span class="log-tag log-tag--ot">OT ${escHtml(log.ot_id)} &mdash; ${escHtml(log.clase)}</span></td>
                    <td><span class="log-badge-accion">${escHtml(log.accion)}</span></td>
                    <td>${formatCampoLog(log.campo)}</td>
                    <td>${formatValorLog(log.campo, log.valor_anterior)}</td>
                    <td>${formatValorLog(log.campo, log.valor_nuevo)}</td>
                    <td><strong style="color: #334155;">${escHtml(log.usuario)}</strong></td>
                    <td style="text-align: center; font-size: 0.82rem; color: #555;">${escHtml(log.fecha)}</td>
                `;
                logTbody.appendChild(tr);
            });
        }

        function filterLogs() {
            const userVal   = document.getElementById('filter-log-usuario')?.value.toLowerCase() || '';
            const desdeVal  = document.getElementById('filter-log-desde')?.value || '';
            const hastaVal  = document.getElementById('filter-log-hasta')?.value || '';
            const searchVal = document.getElementById('filter-log-search')?.value.toLowerCase().trim() || '';

            const filtered = allLogs.filter(log => {
                if (userVal && (log.usuario || '').toLowerCase() !== userVal) {
                    return false;
                }
                const logDate = log.fecha_iso || '';
                if (desdeVal && logDate < desdeVal) return false;
                if (hastaVal && logDate > hastaVal) return false;

                if (searchVal) {
                    const haystack = [
                        log.ot_id,
                        log.clase,
                        log.accion,
                        log.campo,
                        log.valor_anterior,
                        log.valor_nuevo,
                        log.usuario,
                        log.fecha
                    ].join(' ').toLowerCase();
                    if (!haystack.includes(searchVal)) return false;
                }

                return true;
            });

            renderLogs(filtered);
        }

        function populateUsersDropdown(logs) {
            const userSelect = document.getElementById('filter-log-usuario');
            if (!userSelect) return;
            const currentSelected = userSelect.value;
            userSelect.innerHTML = '<option value="">Todos los usuarios</option>';

            const usersSet = new Set();
            logs.forEach(l => {
                if (l.usuario) usersSet.add(l.usuario);
            });

            Array.from(usersSet).sort().forEach(user => {
                const opt = document.createElement('option');
                opt.value = user.toLowerCase();
                opt.textContent = user;
                if (user.toLowerCase() === currentSelected) opt.selected = true;
                userSelect.appendChild(opt);
            });
        }

        // Listeners para la barra de filtros
        document.getElementById('filter-log-usuario')?.addEventListener('change', filterLogs);
        document.getElementById('filter-log-desde')?.addEventListener('change', filterLogs);
        document.getElementById('filter-log-hasta')?.addEventListener('change', filterLogs);
        document.getElementById('filter-log-search')?.addEventListener('input', filterLogs);
        document.getElementById('btn-reset-log-filter')?.addEventListener('click', function () {
            const uSelect = document.getElementById('filter-log-usuario');
            const dFrom   = document.getElementById('filter-log-desde');
            const dTo     = document.getElementById('filter-log-hasta');
            const sInput  = document.getElementById('filter-log-search');

            if (uSelect) uSelect.value = '';
            if (dFrom) dFrom.value = '';
            if (dTo) dTo.value = '';
            if (sInput) sInput.value = '';

            renderLogs(allLogs);
        });

        btnToggle.addEventListener('click', async function () {
            const isOpen = !logBody.classList.contains('hidden');

            if (isOpen) {
                logBody.classList.add('hidden');
                btnToggle.classList.remove('ri-log-toggle--open');
                btnToggle.setAttribute('aria-expanded', 'false');
                return;
            }

            logBody.classList.remove('hidden');
            btnToggle.classList.add('ri-log-toggle--open');
            btnToggle.setAttribute('aria-expanded', 'true');

            if (logCargado || !reporteId) return;

            logLoading?.classList.remove('hidden');
            logContent?.classList.add('hidden');

            try {
                const url = window.routes['calidad.r_interno_salidas.log']
                    .replace('%3Aid', reporteId)
                    .replace(':id', reporteId);

                const response = await fetch(url, {
                    headers: { 'Accept': 'application/json' }
                });

                if (!response.ok) throw new Error(`HTTP ${response.status}`);

                const data = await response.json();
                logCargado = true;
                allLogs = data.logs || [];

                logLoading?.classList.add('hidden');
                logContent?.classList.remove('hidden');

                populateUsersDropdown(allLogs);
                renderLogs(allLogs);

            } catch (error) {
                console.error('[RInternoSalidas][getLog]', error);
                logLoading?.classList.add('hidden');
                logContent?.classList.remove('hidden');
                if (logEmpty) {
                    logEmpty.textContent = '⚠️ Error al cargar el historial.';
                    logEmpty.classList.remove('hidden');
                }
            }
        });
    }

    // ─── HELPER: Escape HTML ─────────────────────────────────────────

    function escHtml(str) {
        if (str === null || str === undefined) return '—';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // ─── FUNCIÓN GLOBAL: Alertas SweetAlert2 ─────────────────────────

    function mostrarAlerta(titulo, texto, icono) {
        if (icono === 'success') {
            if (typeof window.gisToast === 'function') {
                window.gisToast(texto || titulo, 'success');
                return;
            }
        }
        if (window.gisAlert) {
            window.gisAlert({
                title: titulo,
                text: texto,
                confirmButtonColor: icono === 'error' ? '#ef4444' : '#033966',
                confirmButtonText: 'Entendido'
            });
            return;
        }
        if (typeof window.gisToast === 'function') {
            window.gisToast(`${titulo}: ${texto}`, icono);
            return;
        }
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: titulo,
                text: texto,
                confirmButtonColor: icono === 'error' ? '#ef4444' : '#033966',
                confirmButtonText: 'Entendido',
                customClass: { popup: 'swal2-gis-popup' }
            });
        }
    }

    // ─── 6. SELECTORES DE OT Y CLASE (ENCABEZADO) ────────────────────

    function initHeaderOTSelector() {
        const selectOt    = document.getElementById('header-select-ot');
        const selectClase = document.getElementById('header-select-clase');
        const container   = document.getElementById('header-clase-container');

        if (selectClase) {
            selectClase.addEventListener('change', function () {
                if (this.value) {
                    markLeavingView();
                    window.location.href = this.value;
                }
            });
        }

        if (selectOt) {
            selectOt.addEventListener('change', function () {
                const otId = this.value;
                if (!otId) return;

                const otClasesMap = window.riOtClases || {};
                const clases = otClasesMap[otId] || [];
                const routePattern = window.routes?.['calidad.r_interno_salidas.show'];

                if (!routePattern) return;

                function buildShowUrl(targetOt, targetClase) {
                    return routePattern
                        .replace('%3Aot', encodeURIComponent(targetOt))
                        .replace(':ot', encodeURIComponent(targetOt))
                        .replace('%3Aclase', encodeURIComponent(targetClase))
                        .replace(':clase', encodeURIComponent(targetClase));
                }

                if (clases.length === 1) {
                    markLeavingView();
                    window.location.href = buildShowUrl(otId, clases[0]);
                } else if (clases.length > 1) {
                    if (selectClase && container) {
                        selectClase.innerHTML = '';
                        clases.forEach(clase => {
                            const opt = document.createElement('option');
                            opt.value = buildShowUrl(otId, clase);
                            opt.textContent = clase;
                            selectClase.appendChild(opt);
                        });
                        container.style.display = 'inline-flex';
                        markLeavingView();
                        window.location.href = selectClase.options[0].value;
                    } else {
                        markLeavingView();
                        window.location.href = buildShowUrl(otId, clases[0]);
                    }
                }
            });
        }
    }

    // ─── 7. ACCIONES MASIVAS Y POR RANGO DE PIEZAS ──────────────────

    async function ejecutarUpdateMasivo(desde, hasta, valor) {
        const reporte = window.riReporte;
        if (!reporte || !reporte.id) return;

        const routeUrl = window.routes?.['calidad.r_interno_salidas.bulk'];
        if (!routeUrl) {
            console.error('[RInternoSalidas][ejecutarUpdateMasivo] Ruta de bulk update no configurada');
            return;
        }

        setSaveIndicator('saving');

        // Respaldar rango en borrador antes de enviar por si ocurre una recarga en vuelo
        const dDraft = Math.min(desde, hasta);
        const hDraft = Math.max(desde, hasta);
        const valorDraft = valor === 'null' ? null : (valor === '1' ? '1' : (valor === '2' ? '2' : '0'));
        for (let num = dDraft; num <= hDraft; num++) {
            saveCellDraft(num, 'valor_simple', valorDraft);
        }

        try {
            const response = await fetch(routeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept':       'application/json',
                },
                body: JSON.stringify({
                    reporte_id: parseInt(reporte.id),
                    desde:      parseInt(desde),
                    hasta:      parseInt(hasta),
                    valor:      valorDraft,
                }),
            });

            if (!response.ok) {
                const errData = await response.json().catch(() => ({}));
                throw new Error(errData.error || `Error HTTP ${response.status}`);
            }

            const data = await response.json();

            // Limpiar los campos de rango automáticamente
            const desdeInput = document.getElementById('ri-range-desde');
            const hastaInput = document.getElementById('ri-range-hasta');
            if (desdeInput) desdeInput.value = '';
            if (hastaInput) hastaInput.value = '';

            // Actualizar la interfaz para cada pieza en el rango
            const d = Math.min(desde, hasta);
            const h = Math.max(desde, hasta);
            const isAprobado = (valor === '1');
            const isRechazado = (valor === '0');
            const isAjuste = (valor === '2');
            const isNinguno = (valor === 'null');

            for (let num = d; num <= h; num++) {
                const cbAprobado = document.querySelector(`.ri-checkbox-aprobado[data-num="${num}"]`);
                if (cbAprobado) cbAprobado.checked = isAprobado;
                
                const cbRechazado = document.querySelector(`.ri-checkbox-rechazado[data-num="${num}"]`);
                if (cbRechazado) cbRechazado.checked = isRechazado;

                const cbAjuste = document.querySelector(`.ri-checkbox-ajuste[data-num="${num}"]`);
                if (cbAjuste) cbAjuste.checked = isAjuste;

                const badge = document.getElementById(`molde-num-${num}`);
                if (badge) {
                    badge.classList.remove('ri-badge-num--red', 'ri-badge-num--green', 'ri-badge-num--yellow', 'ri-badge-num--gray');
                    if (isAprobado) badge.classList.add('ri-badge-num--green');
                    else if (isRechazado) badge.classList.add('ri-badge-num--red');
                    else if (isAjuste) badge.classList.add('ri-badge-num--yellow');
                    else badge.classList.add('ri-badge-num--gray');
                }

                actualizarInputsPieza(num, !isNinguno);
                clearCellDraft(num, 'valor_simple');
            }

            setSaveIndicator('saved');
            actualizarEstadoBotonesAccion();

        } catch (error) {
            console.error('[RInternoSalidas][ejecutarUpdateMasivo]', error);
            setSaveIndicator('error');
        }
    }

    function actualizarEstadoBotonesAccion() {
        const totalPiezas = window.riReporte?.totalPiezas || 0;
        if (totalPiezas === 0) return;

        // Contar estados
        const cbsAprobados = document.querySelectorAll('.ri-checkbox-aprobado');
        const cbsRechazados = document.querySelectorAll('.ri-checkbox-rechazado');
        const cbsAjustes = document.querySelectorAll('.ri-checkbox-ajuste');
        
        let checkedAprobado = 0;
        cbsAprobados.forEach(cb => { if (cb.checked) checkedAprobado++; });
        let checkedRechazado = 0;
        cbsRechazados.forEach(cb => { if (cb.checked) checkedRechazado++; });
        let checkedAjuste = 0;
        cbsAjustes.forEach(cb => { if (cb.checked) checkedAjuste++; });

        const checkedNinguno = totalPiezas - (checkedAprobado + checkedRechazado + checkedAjuste);

        // Actualizar contador en vivo de piezas enviadas (liberadas ✔ + con ajuste ⚠) en el encabezado
        const totalEnviadas = checkedAprobado + checkedAjuste;
        const enviadasEl = document.getElementById('display-piezas-enviadas');
        const enviadasUnitEl = document.getElementById('display-piezas-enviadas-unit');
        if (enviadasEl) enviadasEl.textContent = totalEnviadas;
        if (enviadasUnitEl) enviadasUnitEl.textContent = totalEnviadas === 1 ? 'pieza' : 'piezas';

        // Botones globales
        const btnAll = document.getElementById('btn-select-all');
        const btnDeselect = document.getElementById('btn-deselect-all');
        const btnAjusteAll = document.getElementById('btn-ajuste-all');
        const btnNoneAll = document.getElementById('btn-none-all');

        function setBtnDisabled(btn, disabled) {
            if (!btn) return;
            btn.disabled = disabled;
            if (disabled) {
                btn.style.opacity = '0.4';
                btn.style.cursor = 'not-allowed';
            } else {
                btn.style.opacity = '1';
                btn.style.cursor = 'pointer';
            }
        }

        // Si ya seleccionó "Seleccionar todo", deshabilitar ese botón
        setBtnDisabled(btnAll, checkedAprobado === totalPiezas);
        // Si ya seleccionó "Desmarcar todo", deshabilitar ese botón
        setBtnDisabled(btnDeselect, checkedRechazado === totalPiezas);
        // Si ya seleccionó "Ajuste todo", deshabilitar ese botón
        setBtnDisabled(btnAjusteAll, checkedAjuste === totalPiezas);
        // Si ya seleccionó "Ninguno todo", deshabilitar ese botón
        setBtnDisabled(btnNoneAll, checkedNinguno === totalPiezas);

        // Rango de piezas
        const btnMark = document.getElementById('btn-apply-range-mark');
        const btnUnmark = document.getElementById('btn-apply-range-unmark');
        const btnAjusteRange = document.getElementById('btn-apply-range-ajuste');
        const btnNoneRange = document.getElementById('btn-apply-range-none');

        const desdeInput = document.getElementById('ri-range-desde');
        const hastaInput = document.getElementById('ri-range-hasta');
        const val1 = parseInt(desdeInput?.value);
        const val2 = parseInt(hastaInput?.value);

        const isRangeValid = (!isNaN(val1) && val1 >= 1 && val1 <= totalPiezas && 
                              !isNaN(val2) && val2 >= 1 && val2 <= totalPiezas &&
                              val1 <= val2);

        if (!isRangeValid) {
            setBtnDisabled(btnMark, true);
            setBtnDisabled(btnUnmark, true);
            setBtnDisabled(btnAjusteRange, true);
            setBtnDisabled(btnNoneRange, true);
        } else {
            const desde = Math.min(val1, val2);
            const hasta = Math.max(val1, val2);
            const rangeTotal = (hasta - desde) + 1;
            
            let rangeAprobado = 0;
            let rangeRechazado = 0;
            let rangeAjuste = 0;

            for (let num = desde; num <= hasta; num++) {
                const cbAprobado = document.querySelector(`.ri-checkbox-aprobado[data-num="${num}"]`);
                if (cbAprobado && cbAprobado.checked) rangeAprobado++;

                const cbRechazado = document.querySelector(`.ri-checkbox-rechazado[data-num="${num}"]`);
                if (cbRechazado && cbRechazado.checked) rangeRechazado++;

                const cbAjuste = document.querySelector(`.ri-checkbox-ajuste[data-num="${num}"]`);
                if (cbAjuste && cbAjuste.checked) rangeAjuste++;
            }

            const rangeNinguno = rangeTotal - (rangeAprobado + rangeRechazado + rangeAjuste);

            setBtnDisabled(btnMark, rangeAprobado === rangeTotal);
            setBtnDisabled(btnUnmark, rangeRechazado === rangeTotal);
            setBtnDisabled(btnAjusteRange, rangeAjuste === rangeTotal);
            setBtnDisabled(btnNoneRange, rangeNinguno === rangeTotal);
        }
    }

    function initBulkActions() {
        const btnMark   = document.getElementById('btn-apply-range-mark');
        const btnUnmark = document.getElementById('btn-apply-range-unmark');
        const btnAjusteRange = document.getElementById('btn-apply-range-ajuste');
        const btnNoneRange = document.getElementById('btn-apply-range-none');
        const btnAll    = document.getElementById('btn-select-all');
        const btnDeselect = document.getElementById('btn-deselect-all');
        const btnAjusteAll = document.getElementById('btn-ajuste-all');
        const btnNoneAll = document.getElementById('btn-none-all');

        const totalPiezas = window.riReporte?.totalPiezas || 0;

        function validarYObtenerRango() {
            const desdeInput = document.getElementById('ri-range-desde');
            const hastaInput = document.getElementById('ri-range-hasta');

            const val1 = parseInt(desdeInput?.value);
            const val2 = parseInt(hastaInput?.value);

            if (isNaN(val1) || isNaN(val2) || val1 < 1 || val2 < 1 || val1 > val2) {
                if (isNaN(val1) && desdeInput) desdeInput.focus();
                else if (isNaN(val2) && hastaInput) hastaInput.focus();
                return null;
            }

            const desde = val1;
            const hasta = val2;

            if (desde > totalPiezas) {
                return null;
            }

            const hastaAjustado = Math.min(hasta, totalPiezas);
            return { desde, hasta: hastaAjustado };
        }

        if (btnMark) {
            btnMark.addEventListener('click', function () {
                const rango = validarYObtenerRango();
                if (rango) {
                    ejecutarUpdateMasivo(rango.desde, rango.hasta, '1');
                }
            });
        }

        if (btnUnmark) {
            btnUnmark.addEventListener('click', function () {
                const rango = validarYObtenerRango();
                if (rango) {
                    ejecutarUpdateMasivo(rango.desde, rango.hasta, '0');
                }
            });
        }

        if (btnAjusteRange) {
            btnAjusteRange.addEventListener('click', function () {
                const rango = validarYObtenerRango();
                if (rango) {
                    ejecutarUpdateMasivo(rango.desde, rango.hasta, '2');
                }
            });
        }

        if (btnNoneRange) {
            btnNoneRange.addEventListener('click', function () {
                const rango = validarYObtenerRango();
                if (rango) {
                    ejecutarUpdateMasivo(rango.desde, rango.hasta, 'null');
                }
            });
        }

        if (btnAll) {
            btnAll.addEventListener('click', function () {
                if (totalPiezas <= 0) return;
                ejecutarUpdateMasivo(1, totalPiezas, '1');
            });
        }

        if (btnDeselect) {
            btnDeselect.addEventListener('click', function () {
                if (totalPiezas <= 0) return;
                ejecutarUpdateMasivo(1, totalPiezas, '0');
            });
        }

        if (btnAjusteAll) {
            btnAjusteAll.addEventListener('click', function () {
                if (totalPiezas <= 0) return;
                ejecutarUpdateMasivo(1, totalPiezas, '2');
            });
        }

        if (btnNoneAll) {
            btnNoneAll.addEventListener('click', function () {
                if (totalPiezas <= 0) return;
                ejecutarUpdateMasivo(1, totalPiezas, 'null');
            });
        }

        const desdeInput = document.getElementById('ri-range-desde');
        const hastaInput = document.getElementById('ri-range-hasta');
        if (desdeInput) desdeInput.addEventListener('input', actualizarEstadoBotonesAccion);
        if (hastaInput) hastaInput.addEventListener('input', actualizarEstadoBotonesAccion);

        // Evaluar estado inicial al cargar los botones
        actualizarEstadoBotonesAccion();
    }

    // ─── LÓGICA DE PDF, ENVÍO Y DESBLOQUEO ───────────────────────────

    window.openSendReportModal = function() {
        if (!window.riReporte || !window.routes['calidad.r_interno_salidas.send']) return;
        const btn = document.getElementById('btn-send-report');
        if (btn && btn.classList.contains('disabled')) return;

        let confirmBtn;

        Swal.fire({
            title: '¿Enviar reporte de salidas?',
            html: '<div style="text-align: left; font-size: 0.95rem; line-height: 1.5; color: #334155;"><p style="margin-bottom: 8px;">Se enviará el reporte por correo electrónico a los destinatarios y se bloqueará permanentemente para futuras ediciones.</p><p style="font-weight: 700; color: #b91c1c; font-size: 0.88rem; margin: 0;">Esta acción solo se puede realizar una vez. El botón se habilitará en <span id="swal-countdown">5</span> segundos.</p></div>',
            showCancelButton: true,
            confirmButtonText: 'Enviar reporte',
            cancelButtonText: 'Cancelar',
            allowOutsideClick: false,
            customClass: {
                popup: 'swal2-gis-popup',
                confirmButton: 'ri-swal-btn ri-swal-btn-confirm',
                cancelButton: 'ri-swal-btn ri-swal-btn-cancel'
            },
            buttonsStyling: false,
            didOpen: () => {
                confirmBtn = Swal.getConfirmButton();
                confirmBtn.disabled = true;
                
                let timeLeft = 5;
                const countdownEl = document.getElementById('swal-countdown');
                const timer = setInterval(() => {
                    timeLeft--;
                    if (countdownEl) countdownEl.textContent = timeLeft;
                    if (timeLeft <= 0) {
                        clearInterval(timer);
                        confirmBtn.disabled = false;
                        if (countdownEl) countdownEl.parentElement.innerHTML = '¡Puede enviar el reporte!';
                    }
                }, 1000);
            }
        }).then((result) => {
            if (result.isConfirmed) {
                enviarReporteBack();
            }
        });
    };

    async function enviarReporteBack() {
        Swal.fire({
            title: 'Enviando reporte...',
            html: '<p style="color: #64748b; font-size: 0.95rem; margin-top: 6px;">Por favor espere, se está generando el PDF y enviando el correo.</p>',
            allowOutsideClick: false,
            customClass: {
                popup: 'swal2-gis-popup',
            },
            didOpen: () => Swal.showLoading()
        });

        try {
            const res = await fetch(window.routes['calidad.r_interno_salidas.send'].replace(':id', window.riReporte.id), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'Accept': 'application/json'
                }
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.error || 'Error al enviar el reporte');

            if (typeof window.gisToast === 'function') {
                window.gisToast('Reporte de salidas enviado correctamente.', 'success');
                setTimeout(() => window.location.reload(), 1500);
            } else if (window.gisAlert) {
                window.gisAlert({
                    title: 'Reporte Enviado',
                    text: 'El reporte se ha enviado correctamente a los destinatarios.',
                    confirmButtonColor: '#16a34a',
                    confirmButtonText: 'Entendido'
                }).then(() => {
                    window.location.reload();
                });
            } else {
                Swal.fire({
                    title: 'Reporte Enviado',
                    text: 'El reporte se ha enviado correctamente a los destinatarios.',
                    confirmButtonColor: '#16a34a',
                    confirmButtonText: 'Entendido',
                    customClass: { popup: 'swal2-gis-popup' }
                }).then(() => {
                    window.location.reload();
                });
            }
        } catch (error) {
            if (window.gisAlert) {
                window.gisAlert({
                    title: 'Error al enviar reporte',
                    text: error.message,
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Entendido'
                });
            } else {
                Swal.fire({
                    title: 'Error al enviar reporte',
                    text: error.message,
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Entendido',
                    customClass: { popup: 'swal2-gis-popup' }
                });
            }
        }
    }

    window.generateReportPdf = async function() {
        if (!window.riReporte || !window.routes['calidad.r_interno_salidas.pdf']) return;
        
        const cbsAprobados = document.querySelectorAll('.ri-checkbox-aprobado:checked');
        const cbsRechazados = document.querySelectorAll('.ri-checkbox-rechazado:checked');
        const cbsAjustes = document.querySelectorAll('.ri-checkbox-ajuste:checked');
        
        if (cbsAprobados.length === 0 && cbsRechazados.length === 0 && cbsAjustes.length === 0) {
            if (window.gisAlert) {
                window.gisAlert({
                    title: 'Reporte Vacío',
                    text: 'Debe evaluar (Liberar, Rechazar o marcar Ajuste) al menos una pieza antes de generar el reporte en PDF.',
                    confirmButtonColor: '#033966',
                    confirmButtonText: 'Entendido'
                });
            } else {
                Swal.fire({
                    title: 'Reporte Vacío',
                    text: 'Debe evaluar (Liberar, Rechazar o marcar Ajuste) al menos una pieza antes de generar el reporte en PDF.',
                    confirmButtonColor: '#033966',
                    confirmButtonText: 'Entendido',
                    customClass: { popup: 'swal2-gis-popup' }
                });
            }
            return;
        }

        Swal.fire({
            title: 'Generando formato PDF...',
            html: '<p style="color: #64748b; font-size: 0.95rem; margin-top: 6px;">Por favor espere mientras procesamos su documento oficial.</p>',
            allowOutsideClick: false,
            customClass: { popup: 'swal2-gis-popup' },
            didOpen: () => Swal.showLoading()
        });

        // Asegurar que cualquier edición pendiente en debounce se guarde antes de generar el PDF
        const pendingPromises = flushPendingSaves(false);
        if (pendingPromises.length > 0) {
            await Promise.allSettled(pendingPromises);
        }

        const url = window.routes['calidad.r_interno_salidas.pdf'].replace(':id', window.riReporte.id);
        
        fetch(url, {
            method: 'GET',
            headers: {
                'Accept': 'application/json'
            }
        })
        .then(response => {
            if (!response.ok) throw new Error('Error al generar el PDF');
            return response.json();
        })
        .then(data => {
            if (data.success && data.pdf_id) {
                // Iniciar la descarga usando la nueva ruta
                let downloadUrl = `/calidad/r-interno-salidas/${window.riReporte.id}/pdf/${data.pdf_id}/download`;
                const a = document.createElement('a');
                a.href = downloadUrl;
                a.target = '_blank';
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);

                if (typeof window.gisToast === 'function') {
                    window.gisToast(data.message || 'PDF generado correctamente.', 'success');
                } else if (typeof toastpremium === 'function') {
                    toastpremium(data.message || 'PDF generado correctamente.', 'success');
                }
                setTimeout(() => {
                    window.location.reload();
                }, 1500);
            } else {
                throw new Error('Respuesta inválida del servidor');
            }
        })
        .catch(error => {
            console.error(error);
            if (window.gisAlert) {
                window.gisAlert({
                    title: 'Error al generar documento PDF',
                    text: 'No se pudo generar el formato PDF. Intente de nuevo.',
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Entendido'
                });
            } else {
                Swal.fire({
                    title: 'Error al generar documento PDF',
                    text: 'No se pudo generar el formato PDF. Intente de nuevo.',
                    confirmButtonColor: '#ef4444',
                    confirmButtonText: 'Entendido',
                    customClass: { popup: 'swal2-gis-popup' }
                });
            }
        });
    };

    window.openMasterUnlockModal = function() {
        if (!window.riReporte || !window.routes['calidad.r_interno_salidas.unlock']) return;

        Swal.fire({
            title: 'Desbloqueo de Reporte Master',
            html: document.getElementById('template-master-unlock').innerHTML,
            showCancelButton: true,
            confirmButtonText: 'Desbloquear',
            cancelButtonText: 'Cancelar',
            customClass: {
                popup: 'swal2-gis-popup',
                confirmButton: 'ri-swal-btn ri-swal-btn-confirm',
                cancelButton: 'ri-swal-btn ri-swal-btn-cancel'
            },
            buttonsStyling: false,
            preConfirm: () => {
                const pass = Swal.getPopup().querySelector('#swal-master-password').value;
                if (!pass) {
                    Swal.showValidationMessage('Debe ingresar la contraseña');
                }
                return { password: pass };
            }
        }).then(async (result) => {
            if (result.isConfirmed) {
                try {
                    Swal.fire({
                        title: 'Verificando autorización...',
                        allowOutsideClick: false,
                        customClass: { popup: 'swal2-gis-popup' },
                        didOpen: () => Swal.showLoading()
                    });
                    const res = await fetch(window.routes['calidad.r_interno_salidas.unlock'].replace(':id', window.riReporte.id), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ password: result.value.password })
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.error || 'Contraseña incorrecta o error de servidor');

                    if (typeof window.gisToast === 'function') {
                        window.gisToast('El reporte se ha desbloqueado correctamente.', 'success');
                    }
                    setTimeout(() => {
                        window.location.reload();
                    }, 1200);
                } catch (error) {
                    if (window.gisAlert) {
                        window.gisAlert({
                            title: 'Error de Autorización',
                            text: error.message,
                            confirmButtonColor: '#ef4444',
                            confirmButtonText: 'Entendido'
                        });
                    } else {
                        Swal.fire({
                            title: 'Error de Autorización',
                            text: error.message,
                            confirmButtonColor: '#ef4444',
                            confirmButtonText: 'Entendido',
                            customClass: { popup: 'swal2-gis-popup' }
                        });
                    }
                }
            }
        });
    };

    // ─── HISTORIAL DE VERSIONES PDF (ÚLTIMA + VER MÁS) ───────────────

    function initPdfVersionsToggle() {
        const btn = document.getElementById('btn-toggle-older-pdfs');
        if (!btn) return;

        const olderRows = document.querySelectorAll('#pdf-versions-tbody tr.pdf-version-older');
        const olderCount = parseInt(btn.dataset.olderCount || olderRows.length, 10);
        const chevronEl = btn.querySelector('.ri-older-tab-chevron');
        const textEl = btn.querySelector('.ri-older-tab-text');

        btn.addEventListener('click', function () {
            const isExpanded = btn.getAttribute('aria-expanded') === 'true';
            const nextExpanded = !isExpanded;

            olderRows.forEach((row) => {
                row.style.display = nextExpanded ? '' : 'none';
            });

            btn.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
            if (chevronEl) chevronEl.textContent = nextExpanded ? '▴' : '▾';

            const label = olderCount === 1 ? 'versión anterior' : 'versiones anteriores';
            const nextLabel = nextExpanded ? 'Ver menos' : `Ver más (${olderCount} ${label})`;
            if (textEl) textEl.textContent = nextLabel;
            else btn.textContent = nextLabel;
        });
    }

    // ─── INICIALIZACIÓN PRINCIPAL ────────────────────────────────────

    document.addEventListener('DOMContentLoaded', function () {
        initSessionDraftLifecycle(); // Respaldo por sesión (sobrevive F5, se limpia al cerrar sesión)
        initAutoguardadoCeldas();    // Grid de piezas
        initObservaciones();         // Textarea observaciones
        initHeader();                // Campos del encabezado
        initSelectorOT();            // Selector OT → Clases (index)
        initLogPanel();              // Panel de historial
        initHeaderOTSelector();      // Selector de OT en encabezado
        initBulkActions();           // Acciones masivas por rango
        initPdfVersionsToggle();     // Mostrar última versión PDF + botón Ver más
        restaurarBorradorSesion();   // Restaurar y sincronizar cualquier cambio pendiente tras F5
        actualizarEstadoBotonesAccion(); // Sincronizar contadores tras restaurar borrador
    });

})();
