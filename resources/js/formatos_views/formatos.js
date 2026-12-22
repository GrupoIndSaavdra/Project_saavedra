document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

    let formatos = Array.isArray(window.formatosInitialData) ? [...window.formatosInitialData] : [];
    let editingFormato = null;
    let currentPreviewFormato = null;
    let currentPreviewBlobUrl = null;
    let currentPrintBlobUrl = null;

    // Estado del modal de llenado / generación
    let fillingFormato = null;
    let fillState = null;

    // Controles de filtro
    const searchInput = document.getElementById("fmt-search");
    const filterCategoria = document.getElementById("fmt-filter-categoria");
    const filterEstado = document.getElementById("fmt-filter-estado");
    const btnLimpiarFiltros = document.getElementById("btn-limpiar-filtros");

    // Contenedores de catálogo
    const gridEl = document.getElementById("fmt-grid");
    const activeBadgeEl = document.getElementById("fmt-active-badge");
    const resultsBadgeEl = document.getElementById("fmt-results-badge");

    // Modal Editar Encabezado
    const modalOverlay = document.getElementById("fmt-modal-overlay");
    const modalTitle = document.getElementById("fmt-modal-title");
    const btnCloseModal = document.getElementById("btn-close-modal");
    const btnCancelModal = document.getElementById("btn-cancel-modal");
    const formEl = document.getElementById("fmt-form");
    const inputId = document.getElementById("fmt-id");
    const inputNombre = document.getElementById("fmt-nombre");
    const inputCodigo = document.getElementById("fmt-codigo");
    const codigoGroup = document.getElementById("fmt-codigo-group");
    const inputCategoria = document.getElementById("fmt-categoria");
    const inputDescripcion = document.getElementById("fmt-descripcion");
    const dynamicFieldsBox = document.getElementById("fmt-dynamic-fields-box");
    const dynamicFieldsGrid = document.getElementById("fmt-dynamic-fields-grid");
    const btnSaveFormato = document.getElementById("btn-save-formato");
    const btnSaveAndPrint = document.getElementById("btn-save-and-print");

    // Modal Hacer / Llenar Formato
    const fillOverlay = document.getElementById("fmt-fill-overlay");
    const fillTitle = document.getElementById("fmt-fill-title");
    const fillCode = document.getElementById("fmt-fill-code");
    const fillHeaderChips = document.getElementById("fmt-fill-header-chips");
    const fillFormContainer = document.getElementById("fmt-fill-form-container");
    const btnCloseFill = document.getElementById("btn-close-fill");
    const btnCancelFill = document.getElementById("btn-cancel-fill");
    const btnFillEditHeader = document.getElementById("btn-fill-edit-header");
    const btnFillPreview = document.getElementById("btn-fill-preview");
    const btnFillDownload = document.getElementById("btn-fill-download");
    const btnFillConfirmPrint = document.getElementById("btn-fill-confirm-print");

    // Modal Visor PDF
    const previewOverlay = document.getElementById("fmt-preview-overlay");
    const previewTitle = document.getElementById("fmt-preview-title");
    const previewCode = document.getElementById("fmt-preview-code");
    const previewIframe = document.getElementById("fmt-preview-iframe");
    const previewLoader = document.getElementById("fmt-preview-loader");
    const btnClosePreview = document.getElementById("btn-close-preview");
    const btnPreviewPrint = document.getElementById("btn-preview-print");
    const btnPreviewDownload = document.getElementById("btn-preview-download");
    const btnPreviewNewtab = document.getElementById("btn-preview-newtab");

    // Impresión directa y loading
    const printIframe = document.getElementById("fmt-print-iframe");
    const loadingOverlay = document.getElementById("fmt-loading-overlay");
    const loadingText = document.getElementById("fmt-loading-text");

    function routeWithId(routeKey, id) {
        const template = window.routes?.[routeKey] || "";
        return template.replace("__ID__", String(id));
    }

    function escapeHtml(str) {
        return String(str ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#39;");
    }

    function todayShortDate() {
        const d = new Date();
        const dd = String(d.getDate()).padStart(2, "0");
        const mm = String(d.getMonth() + 1).padStart(2, "0");
        const yyyy = d.getFullYear();
        return `${dd}/${mm}/${yyyy}`;
    }

    function syncBodyModalLock() {
        const anyOpen =
            (modalOverlay && !modalOverlay.hidden) ||
            (fillOverlay && !fillOverlay.hidden) ||
            (previewOverlay && !previewOverlay.hidden);
        document.body.classList.toggle("fmt-modal-open", Boolean(anyOpen));
    }

    function setLoading(show, text = "Procesando...") {
        if (!loadingOverlay) return;
        if (loadingText) loadingText.textContent = text;
        loadingOverlay.hidden = !show;
    }

    function notify(message, type = "info") {
        if (typeof window.gisToast === "function") {
            window.gisToast(message, type);
        } else if (typeof window.Swal !== "undefined") {
            window.Swal.fire({
                toast: true,
                position: "top-end",
                icon: type,
                title: message,
                showConfirmButton: false,
                timer: 3200,
            });
        } else {
            alert(message);
        }
    }

    async function confirmAction({ title, text, confirmText, cancelText = "Cancelar", isDanger = false }) {
        if (typeof window.gisConfirm === "function") {
            const res = await window.gisConfirm({
                title,
                text,
                confirmButtonText: confirmText,
                cancelButtonText: cancelText,
                confirmButtonColor: isDanger ? "#9c0303" : "#0a8504",
            });
            return Boolean(res && res.isConfirmed === true);
        }
        return window.confirm(`${title}\n\n${text}`);
    }

    function refreshCategoriaSelects() {
        const existing = new Set(Array.isArray(window.formatosCategorias) ? window.formatosCategorias : []);
        formatos.forEach((f) => {
            if (f.categoria) existing.add(f.categoria);
        });
        const sorted = Array.from(existing).sort((a, b) => a.localeCompare(b, "es"));

        if (filterCategoria) {
            const currentVal = filterCategoria.value;
            filterCategoria.innerHTML = `<option value="">Todas</option>` +
                sorted.map((cat) => `<option value="${escapeHtml(cat)}">${escapeHtml(cat)}</option>`).join("");
            if (sorted.includes(currentVal)) filterCategoria.value = currentVal;
        }

        const datalist = document.getElementById("fmt-categoria-datalist");
        if (datalist) {
            datalist.innerHTML = sorted.map((cat) => `<option value="${escapeHtml(cat)}"></option>`).join("");
        }
    }

    function getFilteredFormatos() {
        const q = (searchInput?.value || "").trim().toLowerCase();
        const cat = filterCategoria?.value || "";
        const estado = filterEstado?.value || "active";

        return formatos.filter((f) => {
            if (estado === "active" && !f.activo) return false;
            if (estado === "inactive" && f.activo) return false;
            if (cat && (f.categoria || "") !== cat) return false;

            if (q) {
                const camposText = (f.campos || []).map((c) => `${c.etiqueta} ${c.valor}`).join(" ");
                const haystack = `${f.nombre || ""} ${f.codigo || ""} ${f.categoria || ""} ${f.descripcion || ""} ${camposText}`.toLowerCase();
                if (!haystack.includes(q)) return false;
            }
            return true;
        });
    }

    function renderCards() {
        if (!gridEl) return;

        const totalActivos = formatos.filter((f) => f.activo).length;
        const filtered = getFilteredFormatos();

        if (activeBadgeEl) {
            activeBadgeEl.textContent = `${totalActivos} ${totalActivos === 1 ? "Activo" : "Activos"}`;
        }
        if (resultsBadgeEl) {
            resultsBadgeEl.textContent = `${filtered.length} ${filtered.length === 1 ? "Resultado" : "Resultados"}`;
        }

        if (!filtered.length) {
            const emptyIcon = window.getIcon ? window.getIcon("sin_archivos") : "";
            gridEl.innerHTML = `
                <div class="fmt-empty-state">
                    ${emptyIcon ? `<img src="${escapeHtml(emptyIcon)}" alt="Sin formatos">` : ""}
                    <div>No se encontraron formatos con los filtros actuales.</div>
                </div>
            `;
            return;
        }

        const iconImprimir = window.getIcon ? window.getIcon("imprimir") : "";
        const iconPdfView = window.getIcon ? window.getIcon("pdf_view") : "";
        const iconEditar = window.getIcon ? window.getIcon("editar") : "";
        const iconEditarInfo = window.getIcon ? window.getIcon("editar_info") : iconEditar;
        const iconDescargar = window.getIcon ? window.getIcon("descarga_pdf") : "";
        const iconActivar = window.getIcon ? window.getIcon("activar") : "";
        const iconInactivar = window.getIcon ? window.getIcon("inactivar") : "";

        gridEl.innerHTML = filtered.map((f) => {
            const pills = (f.campos || []).map((c) => {
                const hasVal = String(c.valor ?? "").trim() !== "";
                return `
                    <div class="fmt-field-pill">
                        <span class="fmt-field-pill-label">${escapeHtml(c.etiqueta)}</span>
                        <span class="fmt-field-pill-value ${hasVal ? "" : "is-empty"}">
                            ${hasVal ? escapeHtml(c.valor) : "En blanco"}
                        </span>
                    </div>
                `;
            }).join("");

            const bodyDetailHtml = pills ? `<div class="fmt-fields-summary">${pills}</div>` : "";
            const toggleIcon = f.activo ? iconInactivar : iconActivar;
            const toggleTitle = f.activo ? "Desactivar formato" : "Reactivar formato";

            return `
                <article class="fmt-card ${f.activo ? "" : "is-inactive"}" data-id="${f.id}">
                    <div class="fmt-card-top">
                        <div class="fmt-card-badges">
                            ${f.codigo ? `<span class="fmt-code-chip">${escapeHtml(f.codigo)}</span>` : ""}
                            <span class="fmt-cat-chip">${escapeHtml(f.categoria || "General")}</span>
                            <span class="fmt-type-chip is-template">Plantilla Oficial</span>
                            ${!f.activo ? `<span class="fmt-status-chip inactive">Inactivo</span>` : ""}
                        </div>
                    </div>

                    <h3 class="fmt-card-title">${escapeHtml(f.nombre)}</h3>
                    ${f.descripcion ? `<p class="fmt-card-desc">${escapeHtml(f.descripcion)}</p>` : ""}

                    ${bodyDetailHtml}

                    <div class="fmt-card-meta-foot">
                        Última actualización: ${escapeHtml(f.updated_at_label || "-")}
                    </div>

                    <div class="fmt-card-actions">
                        <div class="fmt-card-actions-primary">
                            <button type="button" class="btns fmt-action-btn" data-action="fill" data-id="${f.id}">
                                ${iconEditarInfo ? `<img src="${escapeHtml(iconEditarInfo)}" alt="">` : ""}
                                <span>Llenar Formato</span>
                            </button>
                            <button type="button" class="btns blue fmt-action-btn" data-action="preview" data-id="${f.id}">
                                ${iconPdfView ? `<img src="${escapeHtml(iconPdfView)}" alt="">` : ""}
                                <span>Ver en Blanco</span>
                            </button>
                        </div>
                        <div class="fmt-card-actions-secondary">
                            <button type="button" class="fmt-icon-btn" data-action="print" data-id="${f.id}" title="Imprimir formato en blanco">
                                ${iconImprimir ? `<img src="${escapeHtml(iconImprimir)}" alt="Imprimir en blanco">` : "⎙"}
                            </button>
                            <button type="button" class="fmt-icon-btn" data-action="download" data-id="${f.id}" title="Descargar PDF en blanco">
                                ${iconDescargar ? `<img src="${escapeHtml(iconDescargar)}" alt="Descargar">` : "↓"}
                            </button>
                            <button type="button" class="fmt-icon-btn" data-action="edit" data-id="${f.id}" title="Editar encabezado / fechas oficiales">
                                ${iconEditar ? `<img src="${escapeHtml(iconEditar)}" alt="Editar">` : "✎"}
                            </button>
                            <button type="button" class="fmt-icon-btn" data-action="toggle" data-id="${f.id}" title="${toggleTitle}">
                                ${toggleIcon ? `<img src="${escapeHtml(toggleIcon)}" alt="${toggleTitle}">` : "⇄"}
                            </button>
                        </div>
                    </div>
                </article>
            `;
        }).join("");
    }

    // ── Impresión directa y Visor de PDF ──────────────────────────────────────

    function printPdfUrl(url, label, fallbackOpenPreview = null) {
        if (!url) return;
        if (!printIframe) {
            window.open(url, "_blank", "noopener");
            return;
        }

        setLoading(true, `Preparando impresión de "${label}"...`);

        const fallbackTimer = setTimeout(() => {
            setLoading(false);
        }, 8000);

        printIframe.onload = () => {
            clearTimeout(fallbackTimer);
            setLoading(false);
            try {
                printIframe.contentWindow.focus();
                printIframe.contentWindow.print();
            } catch (_) {
                if (typeof fallbackOpenPreview === "function") {
                    fallbackOpenPreview();
                }
                notify("Usa el botón de imprimir del visor PDF para completar la impresión.", "info");
            }
        };

        printIframe.onerror = () => {
            clearTimeout(fallbackTimer);
            setLoading(false);
            notify("No se pudo cargar el PDF para impresión directa.", "error");
        };

        printIframe.src = url;
    }

    function printFormato(formato) {
        if (!formato || !formato.pdf_url) return;
        const freshUrl = `${formato.pdf_url}${formato.pdf_url.includes("?") ? "&" : "?"}t=${Date.now()}`;
        printPdfUrl(freshUrl, formato.nombre, () => openPreviewModal(formato));
    }

    function openPreviewModal(formato, customUrl = null, customDownloadFilename = null) {
        if (!formato || !previewOverlay) return;
        currentPreviewFormato = formato;

        if (currentPreviewBlobUrl && currentPreviewBlobUrl !== customUrl) {
            URL.revokeObjectURL(currentPreviewBlobUrl);
            currentPreviewBlobUrl = null;
        }
        if (customUrl && customUrl.startsWith("blob:")) {
            currentPreviewBlobUrl = customUrl;
        }

        if (previewTitle) {
            previewTitle.textContent = customUrl ? `${formato.nombre} (Rellenado)` : formato.nombre;
        }
        if (previewCode) {
            if (formato.codigo) {
                previewCode.textContent = formato.codigo;
                previewCode.hidden = false;
            } else {
                previewCode.hidden = true;
            }
        }

        const targetUrl = customUrl || `${formato.pdf_url}${formato.pdf_url.includes("?") ? "&" : "?"}t=${Date.now()}`;

        if (btnPreviewDownload) {
            btnPreviewDownload.href = customUrl || formato.download_url;
            if (customDownloadFilename) {
                btnPreviewDownload.setAttribute("download", customDownloadFilename);
            } else {
                btnPreviewDownload.removeAttribute("download");
            }
        }
        if (btnPreviewNewtab) btnPreviewNewtab.href = targetUrl;

        if (previewLoader) previewLoader.hidden = false;
        if (previewIframe) {
            previewIframe.onload = () => {
                if (previewLoader) previewLoader.hidden = true;
            };
            previewIframe.src = targetUrl;
        }

        previewOverlay.hidden = false;
        previewOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalLock();
    }

    function closePreviewModal() {
        if (!previewOverlay) return;
        previewOverlay.hidden = true;
        previewOverlay.setAttribute("aria-hidden", "true");
        if (previewIframe) previewIframe.src = "about:blank";
        if (currentPreviewBlobUrl) {
            URL.revokeObjectURL(currentPreviewBlobUrl);
            currentPreviewBlobUrl = null;
        }
        currentPreviewFormato = null;
        syncBodyModalLock();
    }

    // ── Constructores de Estado Vacío por Plantilla ───────────────────────────

    function createEmptyReqRow(withToday = false) {
        return {
            fecha: withToday ? todayShortDate() : "",
            cantidad: "",
            uds: "",
            descripcion: "",
            prioridad: "",
            area_solicitante: "",
            nombre_solicitante: "",
            autoriza: "",
            recibe_proveedor: "",
        };
    }

    function createEmptyValePartida() {
        return { cantidad: "", descripcion: "", codigo: "", a_cambio: "", estado_herramienta: "" };
    }

    function createEmptyVale(withToday = false) {
        return {
            fecha: withToday ? todayShortDate() : "",
            ot: "",
            operacion: "",
            folio: "",
            maquina: "",
            areas: { maquinados_tec: false, maquinados_mex: false, acabados_mex: false },
            partidas: [createEmptyValePartida(), createEmptyValePartida(), createEmptyValePartida()],
            observaciones: "",
            solicitante: "",
            supervisor: "",
        };
    }

    function createEmptySalidaRow() {
        return { cantidad: "", unidad: "", pieza: "", proveedor: "", moldura: "", ot: "", observaciones: "" };
    }

    function createEmptyCteRow() {
        return { trabajador: "", hora_entrada: "", hora_salida: "", horas_extras: "", motivo: "", no_maqs: "" };
    }

    function createEmptyCteBlock(withToday = false) {
        return {
            fecha: withToday ? todayShortDate() : "",
            no_semana: "",
            total_horas: "",
            totalManual: false,
            filas: Array.from({ length: 9 }, () => createEmptyCteRow()),
            firmas: { jefe_area: "", supervisor: "", gerencia: "" },
        };
    }

    function createEmptyRechazoRow() {
        return { cant_recibida: "", cant_rechazada: "", pieza: "", motivo: "", reposicion: "", operacion: "" };
    }

    function createEmptyRechazoBlock(withToday = false) {
        return {
            proveedor: "",
            folio: "",
            factura: "",
            ot: "",
            fecha: withToday ? todayShortDate() : "",
            moldura: "",
            filas: [createEmptyRechazoRow(), createEmptyRechazoRow(), createEmptyRechazoRow()],
            firmas: { valida: "", autorizo: "", recibio: "", entrega: "" },
        };
    }

    function createEmptyReparacionRow() {
        return {
            no_pieza: "",
            peso_pieza: "",
            peso_juego: "",
            temperatura: "",
            tiempo_total: "",
            tipo_soldadura: "",
            parte_reparada: "",
            observaciones: "",
        };
    }

    function createEmptyReparacionBlock(withToday = false) {
        return {
            fecha: withToday ? todayShortDate() : "",
            moldura: "",
            ot: "",
            operador: "",
            tipos: { corona: false, molde: false, bombillo: false, obturador: false, fondo: false },
            otro_especifique: "",
            filas: [createEmptyReparacionRow(), createEmptyReparacionRow(), createEmptyReparacionRow()],
            autoriza: "",
        };
    }

    // ── Detectores de Contenido por Bloque ────────────────────────────────────

    function hasAnyText(arr) {
        return arr.some((val) => String(val || "").trim() !== "");
    }

    function valeHasAnyData(v) {
        if (!v) return false;
        if (hasAnyText([v.fecha, v.ot, v.operacion, v.folio, v.maquina, v.observaciones, v.solicitante, v.supervisor])) return true;
        if (v.areas && (v.areas.maquinados_tec || v.areas.maquinados_mex || v.areas.acabados_mex)) return true;
        return (v.partidas || []).some((p) => hasAnyText(Object.values(p)));
    }

    function cteBlockHasData(b) {
        if (!b) return false;
        if (hasAnyText([b.fecha, b.no_semana, b.total_horas, b.firmas?.jefe_area, b.firmas?.supervisor, b.firmas?.gerencia])) return true;
        return (b.filas || []).some((r) => hasAnyText(Object.values(r)));
    }

    function rechazoBlockHasData(b) {
        if (!b) return false;
        if (hasAnyText([b.proveedor, b.folio, b.factura, b.ot, b.fecha, b.moldura, ...Object.values(b.firmas || {})])) return true;
        return (b.filas || []).some((r) => hasAnyText(Object.values(r)));
    }

    function reparacionBlockHasData(b) {
        if (!b) return false;
        if (hasAnyText([b.fecha, b.moldura, b.ot, b.operador, b.otro_especifique, b.autoriza])) return true;
        if (b.tipos && Object.values(b.tipos).some(Boolean)) return true;
        return (b.filas || []).some((r) => hasAnyText(Object.values(r)));
    }

    // ── Modal Hacer / Llenar Formato ──────────────────────────────────────────

    function renderFillHeaderChips(formato) {
        if (!fillHeaderChips || !formato) return;
        const campos = Array.isArray(formato.campos) ? formato.campos : [];
        fillHeaderChips.innerHTML = campos.map((c) => {
            const val = String(c.valor ?? "").trim() || "En blanco";
            return `<span class="fmt-fill-meta-chip"><strong>${escapeHtml(c.etiqueta)}:</strong> ${escapeHtml(val)}</span>`;
        }).join("");
    }

    function renderFillForm() {
        if (!fillingFormato || !fillFormContainer || !fillState) return;
        const key = fillingFormato.plantilla_key;
        if (key === "requisicion_interna") renderRequisicionFillForm();
        else if (key === "vale_consumo") renderValeFillForm();
        else if (key === "salida_material") renderSalidaMaterialFillForm();
        else if (key === "control_tiempo_extra") renderCteFillForm();
        else if (key === "rechazo_material") renderRechazoFillForm();
        else if (key === "reporte_diario_reparaciones") renderReparacionesFillForm();
    }

    function renderRequisicionFillForm() {
        const rows = fillState.filas || [];
        const rowsHtml = rows.map((row, idx) => `
            <tr data-row-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-req-field="fecha" value="${escapeHtml(row.fecha)}" placeholder="dd/mm/aaaa" maxlength="25" style="min-width:86px;"></td>
                <td><input type="text" data-req-field="cantidad" value="${escapeHtml(row.cantidad)}" placeholder="Ej. 5" maxlength="20" style="min-width:62px;"></td>
                <td><input type="text" data-req-field="uds" value="${escapeHtml(row.uds)}" placeholder="PZA" maxlength="20" style="min-width:58px;"></td>
                <td><input type="text" data-req-field="descripcion" value="${escapeHtml(row.descripcion)}" placeholder="Descripción del insumo o herramienta..." maxlength="180" style="min-width:210px;"></td>
                <td>
                    <select data-req-field="prioridad" style="min-width:74px;">
                        <option value="" ${row.prioridad === "" ? "selected" : ""}>—</option>
                        <option value="URG" ${row.prioridad === "URG" ? "selected" : ""}>URG</option>
                        <option value="ORD" ${row.prioridad === "ORD" ? "selected" : ""}>ORD</option>
                    </select>
                </td>
                <td><input type="text" data-req-field="area_solicitante" value="${escapeHtml(row.area_solicitante)}" placeholder="Área" maxlength="60" style="min-width:105px;"></td>
                <td><input type="text" data-req-field="nombre_solicitante" value="${escapeHtml(row.nombre_solicitante)}" placeholder="Solicitante" maxlength="80" style="min-width:125px;"></td>
                <td><input type="text" data-req-field="autoriza" value="${escapeHtml(row.autoriza)}" placeholder="Autoriza" maxlength="80" style="min-width:110px;"></td>
                <td><input type="text" data-req-field="recibe_proveedor" value="${escapeHtml(row.recibe_proveedor)}" placeholder="Opcional" maxlength="80" style="min-width:105px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-req-del="${idx}" title="Quitar fila">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-fill-toolbar">
                <div class="fmt-form-group" style="min-width:220px; max-width:300px; flex:1;">
                    <label for="fmt-req-folio">Folio de esta Requisición <span class="fmt-optional-tag">(Opcional)</span></label>
                    <input type="text" id="fmt-req-folio" value="${escapeHtml(fillState.folio || "")}" maxlength="60" placeholder="Dejar vacío para llenar a mano">
                </div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-req-add-row" ${rows.length >= 18 ? "disabled" : ""}>
                        + Agregar Fila (${rows.length}/18)
                    </button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-req-clear">Limpiar Datos</button>
                </div>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead>
                        <tr>
                            <th>#</th><th>Fecha</th><th>Cantidad</th><th>Uds</th><th>Descripción</th>
                            <th>Prioridad</th><th>Área Solicitante</th><th>Nombre Solicitante</th>
                            <th>Autoriza</th><th>Recibe Proveedor</th><th></th>
                        </tr>
                    </thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>
        `;
    }

    function renderValeFillForm() {
        const activeIdx = fillState.activeVale || 0;
        const v = fillState.vales[activeIdx];
        const tabsHtml = fillState.vales.map((valeItem, idx) => `
            <button type="button" class="fmt-vale-tab ${idx === activeIdx ? "is-active" : ""} ${valeHasAnyData(valeItem) ? "has-data" : ""}" data-vale-tab="${idx}">
                <span class="fmt-vale-dot"></span><span>Vale ${idx + 1}</span>
            </button>
        `).join("");

        const partidasHtml = v.partidas.map((p, idx) => `
            <tr data-partida-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-vale-partida="cantidad" value="${escapeHtml(p.cantidad)}" placeholder="Ej. 2" maxlength="20" style="min-width:70px;"></td>
                <td><input type="text" data-vale-partida="descripcion" value="${escapeHtml(p.descripcion)}" placeholder="Descripción de herramienta / material..." maxlength="140" style="min-width:230px;"></td>
                <td><input type="text" data-vale-partida="codigo" value="${escapeHtml(p.codigo)}" placeholder="Código" maxlength="40" style="min-width:95px;"></td>
                <td>
                    <select data-vale-partida="a_cambio" style="min-width:74px;">
                        <option value="" ${p.a_cambio === "" ? "selected" : ""}>—</option>
                        <option value="S" ${p.a_cambio === "S" ? "selected" : ""}>Sí (S)</option>
                        <option value="N" ${p.a_cambio === "N" ? "selected" : ""}>No (N)</option>
                    </select>
                </td>
                <td><input type="text" data-vale-partida="estado_herramienta" value="${escapeHtml(p.estado_herramienta)}" placeholder="Ej. Nueva, Desgastada" maxlength="80" style="min-width:165px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-vale-del-partida="${idx}" title="Quitar partida">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-vale-tabs-bar">
                <div class="fmt-vale-tabs">${tabsHtml}</div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-vale-copy-all">Duplicar Vale 1 en los 4</button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-vale-clear-current">Limpiar Vale ${activeIdx + 1}</button>
                </div>
            </div>

            <div class="fmt-vale-grid-header">
                <div class="fmt-form-group"><label>Fecha</label><input type="text" data-vale-field="fecha" value="${escapeHtml(v.fecha)}" maxlength="30" placeholder="dd/mm/aaaa"></div>
                <div class="fmt-form-group"><label>O.T.</label><input type="text" data-vale-field="ot" value="${escapeHtml(v.ot)}" maxlength="40" placeholder="Ej. 8945"></div>
                <div class="fmt-form-group"><label>Operación</label><input type="text" data-vale-field="operacion" value="${escapeHtml(v.operacion)}" maxlength="60" placeholder="Ej. Desbaste"></div>
                <div class="fmt-form-group"><label>Folio</label><input type="text" data-vale-field="folio" value="${escapeHtml(v.folio)}" maxlength="40" placeholder="Ej. 001"></div>
                <div class="fmt-form-group"><label>Máquina</label><input type="text" data-vale-field="maquina" value="${escapeHtml(v.maquina)}" maxlength="60" placeholder="Ej. CNC-04"></div>
            </div>

            <div class="fmt-vale-areas-row">
                <span style="font-size:0.8rem; font-weight:800; color:var(--gis-blue);">Área:</span>
                <label class="fmt-vale-area-check"><input type="checkbox" data-vale-area="maquinados_tec" ${v.areas.maquinados_tec ? "checked" : ""}><span>Maquinados TEC</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-vale-area="maquinados_mex" ${v.areas.maquinados_mex ? "checked" : ""}><span>Maquinados Mex</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-vale-area="acabados_mex" ${v.areas.acabados_mex ? "checked" : ""}><span>Acabados Mex</span></label>
            </div>

            <div class="fmt-fill-toolbar">
                <strong style="font-size:0.85rem; color:var(--gis-blue);">Partidas del Vale ${activeIdx + 1}</strong>
                <button type="button" class="btns blue fmt-mini-btn" id="btn-vale-add-partida" ${v.partidas.length >= 7 ? "disabled" : ""}>+ Agregar Partida (${v.partidas.length}/7)</button>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table is-vale">
                    <thead><tr><th>#</th><th>Cantidad</th><th>Descripción</th><th>Código</th><th>A Cambio S/N</th><th>Estado de la Herramienta</th><th></th></tr></thead>
                    <tbody>${partidasHtml}</tbody>
                </table>
            </div>

            <div class="fmt-form-group">
                <label>Observaciones</label>
                <textarea data-vale-field="observaciones" rows="2" maxlength="240" placeholder="Observaciones adicionales...">${escapeHtml(v.observaciones)}</textarea>
            </div>

            <div class="fmt-vale-signs-row">
                <div class="fmt-form-group"><label>Solicitante (Nombre)</label><input type="text" data-vale-field="solicitante" value="${escapeHtml(v.solicitante)}" maxlength="80" placeholder="Nombre del solicitante"></div>
                <div class="fmt-form-group"><label>Supervisor (Nombre)</label><input type="text" data-vale-field="supervisor" value="${escapeHtml(v.supervisor)}" maxlength="80" placeholder="Nombre del supervisor"></div>
            </div>
        `;
    }

    function renderSalidaMaterialFillForm() {
        const rows = fillState.filas || [];
        const rowsHtml = rows.map((r, idx) => `
            <tr data-row-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-sal-row="cantidad" value="${escapeHtml(r.cantidad)}" placeholder="Ej. 4" maxlength="20" style="min-width:65px;"></td>
                <td><input type="text" data-sal-row="unidad" value="${escapeHtml(r.unidad)}" placeholder="PZA" maxlength="20" style="min-width:65px;"></td>
                <td><input type="text" data-sal-row="pieza" value="${escapeHtml(r.pieza)}" placeholder="Ej. Molde" maxlength="50" style="min-width:105px;"></td>
                <td><input type="text" data-sal-row="proveedor" value="${escapeHtml(r.proveedor)}" placeholder="Proveedor" maxlength="80" style="min-width:120px;"></td>
                <td><input type="text" data-sal-row="moldura" value="${escapeHtml(r.moldura)}" placeholder="Nombre de la moldura..." maxlength="120" style="min-width:180px;"></td>
                <td><input type="text" data-sal-row="ot" value="${escapeHtml(r.ot)}" placeholder="Ej. 8945" maxlength="30" style="min-width:75px;"></td>
                <td><input type="text" data-sal-row="observaciones" value="${escapeHtml(r.observaciones)}" placeholder="Observaciones..." maxlength="140" style="min-width:160px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-sal-del="${idx}" title="Quitar fila">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-fill-toolbar">
                <div class="fmt-form-row" style="flex:1; max-width:520px;">
                    <div class="fmt-form-group"><label>Fecha</label><input type="text" data-sal-field="fecha" value="${escapeHtml(fillState.fecha)}" maxlength="30" placeholder="dd/mm/aaaa"></div>
                    <div class="fmt-form-group"><label>Folio</label><input type="text" data-sal-field="folio" value="${escapeHtml(fillState.folio)}" maxlength="40" placeholder="Opcional"></div>
                </div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-sal-add-row" ${rows.length >= 7 ? "disabled" : ""}>+ Agregar Fila (${rows.length}/7)</button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-sal-clear">Limpiar Datos</button>
                </div>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead><tr><th>#</th><th>Cantidad</th><th>Unidad</th><th>Pieza</th><th>Proveedor</th><th>Moldura</th><th>OT</th><th>Observaciones</th><th></th></tr></thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>

            <div class="fmt-grid-4">
                <div class="fmt-form-group"><label>C. Calidad (Nombre)</label><input type="text" data-sal-firma="c_calidad" value="${escapeHtml(fillState.firmas.c_calidad)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Envía (Nombre)</label><input type="text" data-sal-firma="envia" value="${escapeHtml(fillState.firmas.envia)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Transporta (Nombre)</label><input type="text" data-sal-firma="transporta" value="${escapeHtml(fillState.firmas.transporta)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Recibe (Nombre)</label><input type="text" data-sal-firma="recibe" value="${escapeHtml(fillState.firmas.recibe)}" maxlength="60" placeholder="Opcional"></div>
            </div>
        `;
    }

    function renderCteFillForm() {
        const activeIdx = fillState.activeBlock || 0;
        const blk = fillState.formatos[activeIdx];
        const tabsHtml = fillState.formatos.map((item, idx) => `
            <button type="button" class="fmt-vale-tab ${idx === activeIdx ? "is-active" : ""} ${cteBlockHasData(item) ? "has-data" : ""}" data-block-tab="${idx}">
                <span class="fmt-vale-dot"></span><span>Formato ${idx + 1}</span>
            </button>
        `).join("");

        const rowsHtml = blk.filas.map((r, idx) => `
            <tr data-row-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-cte-row="trabajador" value="${escapeHtml(r.trabajador)}" placeholder="Nombre del trabajador" maxlength="80" style="min-width:170px;"></td>
                <td><input type="text" data-cte-row="hora_entrada" value="${escapeHtml(r.hora_entrada)}" placeholder="Ej. 18:00" maxlength="20" style="min-width:78px;"></td>
                <td><input type="text" data-cte-row="hora_salida" value="${escapeHtml(r.hora_salida)}" placeholder="Ej. 20:00" maxlength="20" style="min-width:78px;"></td>
                <td><input type="text" data-cte-row="horas_extras" value="${escapeHtml(r.horas_extras)}" placeholder="Ej. 2" maxlength="15" style="min-width:68px;"></td>
                <td><input type="text" data-cte-row="motivo" value="${escapeHtml(r.motivo)}" placeholder="Máquina, operación y OT asignada..." maxlength="160" style="min-width:220px;"></td>
                <td><input type="text" data-cte-row="no_maqs" value="${escapeHtml(r.no_maqs)}" placeholder="Ej. 1" maxlength="20" style="min-width:68px;"></td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-vale-tabs-bar">
                <div class="fmt-vale-tabs">${tabsHtml}</div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-cte-copy-all">Duplicar Formato 1 en ambos</button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-cte-clear-current">Limpiar Formato ${activeIdx + 1}</button>
                </div>
            </div>

            <div class="fmt-form-row" style="max-width:480px;">
                <div class="fmt-form-group"><label>Fecha</label><input type="text" data-cte-field="fecha" value="${escapeHtml(blk.fecha)}" maxlength="30" placeholder="Ej. 21/Dic/2026"></div>
                <div class="fmt-form-group"><label>No. de Semana</label><input type="text" data-cte-field="no_semana" value="${escapeHtml(blk.no_semana)}" maxlength="15" placeholder="Ej. 51"></div>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead><tr><th>No.</th><th>Nombre del Trabajador</th><th>Hora Entrada</th><th>Hora Salida</th><th>Horas Extras</th><th>Motivo del Tiempo Extra</th><th>No. Maqs.</th></tr></thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>

            <div class="fmt-total-bar">
                <label for="fmt-cte-total">TOTAL DE HORAS EXTRAS:</label>
                <input type="text" id="fmt-cte-total" data-cte-field="total_horas" value="${escapeHtml(blk.total_horas)}" maxlength="15" placeholder="Auto">
            </div>

            <div class="fmt-grid-3">
                <div class="fmt-form-group"><label>Jefe de Área (Nombre)</label><input type="text" data-cte-firma="jefe_area" value="${escapeHtml(blk.firmas.jefe_area)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Supervisor (Nombre)</label><input type="text" data-cte-firma="supervisor" value="${escapeHtml(blk.firmas.supervisor)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Gerencia Administrativa (Nombre)</label><input type="text" data-cte-firma="gerencia" value="${escapeHtml(blk.firmas.gerencia)}" maxlength="60" placeholder="Opcional"></div>
            </div>
        `;
    }

    function renderRechazoFillForm() {
        const activeIdx = fillState.activeBlock || 0;
        const blk = fillState.formatos[activeIdx];
        const tabsHtml = fillState.formatos.map((item, idx) => `
            <button type="button" class="fmt-vale-tab ${idx === activeIdx ? "is-active" : ""} ${rechazoBlockHasData(item) ? "has-data" : ""}" data-block-tab="${idx}">
                <span class="fmt-vale-dot"></span><span>Formato ${idx + 1}</span>
            </button>
        `).join("");

        const rowsHtml = blk.filas.map((r, idx) => `
            <tr data-row-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-rm-row="cant_recibida" value="${escapeHtml(r.cant_recibida)}" placeholder="Ej. 10" maxlength="20" style="min-width:75px;"></td>
                <td><input type="text" data-rm-row="cant_rechazada" value="${escapeHtml(r.cant_rechazada)}" placeholder="Ej. 2" maxlength="20" style="min-width:75px;"></td>
                <td><input type="text" data-rm-row="pieza" value="${escapeHtml(r.pieza)}" placeholder="Pieza" maxlength="50" style="min-width:105px;"></td>
                <td><input type="text" data-rm-row="motivo" value="${escapeHtml(r.motivo)}" placeholder="Motivo del rechazo..." maxlength="150" style="min-width:220px;"></td>
                <td>
                    <select data-rm-row="reposicion" style="min-width:78px;">
                        <option value="" ${r.reposicion === "" ? "selected" : ""}>—</option>
                        <option value="Sí" ${r.reposicion === "Sí" ? "selected" : ""}>Sí</option>
                        <option value="No" ${r.reposicion === "No" ? "selected" : ""}>No</option>
                    </select>
                </td>
                <td><input type="text" data-rm-row="operacion" value="${escapeHtml(r.operacion)}" placeholder="Operación" maxlength="90" style="min-width:145px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-rm-del="${idx}" title="Quitar fila">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-vale-tabs-bar">
                <div class="fmt-vale-tabs">${tabsHtml}</div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-rm-copy-all">Duplicar Formato 1 en ambos</button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-rm-clear-current">Limpiar Formato ${activeIdx + 1}</button>
                </div>
            </div>

            <div class="fmt-grid-3">
                <div class="fmt-form-group"><label>Proveedor</label><input type="text" data-rm-field="proveedor" value="${escapeHtml(blk.proveedor)}" maxlength="100" placeholder="Nombre del proveedor"></div>
                <div class="fmt-form-group"><label>Folio</label><input type="text" data-rm-field="folio" value="${escapeHtml(blk.folio)}" maxlength="40" placeholder="Folio"></div>
                <div class="fmt-form-group"><label>No. Factura o Remisión</label><input type="text" data-rm-field="factura" value="${escapeHtml(blk.factura)}" maxlength="60" placeholder="Factura / Remisión"></div>
                <div class="fmt-form-group"><label>Orden de Trabajo</label><input type="text" data-rm-field="ot" value="${escapeHtml(blk.ot)}" maxlength="40" placeholder="Ej. 8945"></div>
                <div class="fmt-form-group"><label>Fecha</label><input type="text" data-rm-field="fecha" value="${escapeHtml(blk.fecha)}" maxlength="30" placeholder="dd/mm/aaaa"></div>
                <div class="fmt-form-group"><label>Moldura</label><input type="text" data-rm-field="moldura" value="${escapeHtml(blk.moldura)}" maxlength="120" placeholder="Nombre de la moldura"></div>
            </div>

            <div class="fmt-fill-toolbar">
                <strong style="font-size:0.85rem; color:var(--gis-blue);">Partidas del Formato ${activeIdx + 1}</strong>
                <button type="button" class="btns blue fmt-mini-btn" id="btn-rm-add-row" ${blk.filas.length >= 6 ? "disabled" : ""}>+ Agregar Fila (${blk.filas.length}/6)</button>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead><tr><th>#</th><th>Cant. Recibida</th><th>Cant. Rechazada</th><th>Pieza</th><th>Motivo de Rechazo</th><th>Reposición</th><th>Operación del Rechazo</th><th></th></tr></thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>

            <div class="fmt-grid-4">
                <div class="fmt-form-group"><label>Valida (Calidad)</label><input type="text" data-rm-firma="valida" value="${escapeHtml(blk.firmas.valida)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Autorizó (Supervisor)</label><input type="text" data-rm-firma="autorizo" value="${escapeHtml(blk.firmas.autorizo)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Recibió (Proveedor)</label><input type="text" data-rm-firma="recibio" value="${escapeHtml(blk.firmas.recibio)}" maxlength="60" placeholder="Opcional"></div>
                <div class="fmt-form-group"><label>Entrega (Almacén)</label><input type="text" data-rm-firma="entrega" value="${escapeHtml(blk.firmas.entrega)}" maxlength="60" placeholder="Opcional"></div>
            </div>
        `;
    }

    function renderReparacionesFillForm() {
        const activeIdx = fillState.activeBlock || 0;
        const blk = fillState.reportes[activeIdx];
        const tabsHtml = fillState.reportes.map((item, idx) => `
            <button type="button" class="fmt-vale-tab ${idx === activeIdx ? "is-active" : ""} ${reparacionBlockHasData(item) ? "has-data" : ""}" data-block-tab="${idx}">
                <span class="fmt-vale-dot"></span><span>Reporte ${idx + 1}</span>
            </button>
        `).join("");

        const rowsHtml = blk.filas.map((r, idx) => `
            <tr data-row-idx="${idx}">
                <td class="fmt-fill-row-num">${idx + 1}</td>
                <td><input type="text" data-rep-row="no_pieza" value="${escapeHtml(r.no_pieza)}" placeholder="Ej. 1" maxlength="25" style="min-width:64px;"></td>
                <td><input type="text" data-rep-row="peso_pieza" value="${escapeHtml(r.peso_pieza)}" placeholder="kg" maxlength="25" style="min-width:68px;"></td>
                <td><input type="text" data-rep-row="peso_juego" value="${escapeHtml(r.peso_juego)}" placeholder="kg" maxlength="25" style="min-width:68px;"></td>
                <td><input type="text" data-rep-row="temperatura" value="${escapeHtml(r.temperatura)}" placeholder="°C" maxlength="30" style="min-width:80px;"></td>
                <td><input type="text" data-rep-row="tiempo_total" value="${escapeHtml(r.tiempo_total)}" placeholder="min/hr" maxlength="25" style="min-width:74px;"></td>
                <td><input type="text" data-rep-row="tipo_soldadura" value="${escapeHtml(r.tipo_soldadura)}" placeholder="Soldadura" maxlength="50" style="min-width:110px;"></td>
                <td><input type="text" data-rep-row="parte_reparada" value="${escapeHtml(r.parte_reparada)}" placeholder="Zona reparada" maxlength="90" style="min-width:155px;"></td>
                <td><input type="text" data-rep-row="observaciones" value="${escapeHtml(r.observaciones)}" placeholder="Observaciones" maxlength="120" style="min-width:160px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-rep-del="${idx}" title="Quitar fila">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-vale-tabs-bar">
                <div class="fmt-vale-tabs">${tabsHtml}</div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-rep-copy-all">Duplicar Reporte 1 en ambos</button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-rep-clear-current">Limpiar Reporte ${activeIdx + 1}</button>
                </div>
            </div>

            <div class="fmt-grid-4">
                <div class="fmt-form-group"><label>Fecha</label><input type="text" data-rep-field="fecha" value="${escapeHtml(blk.fecha)}" maxlength="30" placeholder="dd/mm/aaaa"></div>
                <div class="fmt-form-group"><label>Nombre de Moldura</label><input type="text" data-rep-field="moldura" value="${escapeHtml(blk.moldura)}" maxlength="100" placeholder="Moldura"></div>
                <div class="fmt-form-group"><label>Orden de Trabajo</label><input type="text" data-rep-field="ot" value="${escapeHtml(blk.ot)}" maxlength="40" placeholder="Ej. 8945"></div>
                <div class="fmt-form-group"><label>Nombre del Operador</label><input type="text" data-rep-field="operador" value="${escapeHtml(blk.operador)}" maxlength="90" placeholder="Operador"></div>
            </div>

            <div class="fmt-vale-areas-row">
                <span style="font-size:0.8rem; font-weight:800; color:var(--gis-blue);">Tipo:</span>
                <label class="fmt-vale-area-check"><input type="checkbox" data-rep-tipo="corona" ${blk.tipos.corona ? "checked" : ""}><span>Corona</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-rep-tipo="molde" ${blk.tipos.molde ? "checked" : ""}><span>Molde</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-rep-tipo="bombillo" ${blk.tipos.bombillo ? "checked" : ""}><span>Bombillo</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-rep-tipo="obturador" ${blk.tipos.obturador ? "checked" : ""}><span>Obturador</span></label>
                <label class="fmt-vale-area-check"><input type="checkbox" data-rep-tipo="fondo" ${blk.tipos.fondo ? "checked" : ""}><span>Fondo</span></label>
                <input type="text" data-rep-field="otro_especifique" value="${escapeHtml(blk.otro_especifique)}" maxlength="60" placeholder="Otro (especifique)..." style="flex:1; min-width:160px; padding:0.38rem 0.6rem; border:1px solid #cbd5e1; border-radius:8px; font-size:0.82rem;">
            </div>

            <div class="fmt-fill-toolbar">
                <strong style="font-size:0.85rem; color:var(--gis-blue);">Registros del Reporte ${activeIdx + 1}</strong>
                <button type="button" class="btns blue fmt-mini-btn" id="btn-rep-add-row" ${blk.filas.length >= 5 ? "disabled" : ""}>+ Agregar Fila (${blk.filas.length}/5)</button>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead><tr><th>#</th><th># Pieza</th><th>Peso x Pza</th><th>Peso x Jgo</th><th>Temp. Precal.</th><th>Tiempo Total</th><th>Tipo Soldadura</th><th>Parte Reparada</th><th>Observaciones</th><th></th></tr></thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>

            <div class="fmt-form-group" style="max-width:380px;">
                <label>Nombre y firma quién autoriza</label>
                <input type="text" data-rep-field="autoriza" value="${escapeHtml(blk.autoriza)}" maxlength="80" placeholder="Nombre de quien autoriza (opcional)">
            </div>
        `;
    }

    function openFillModal(formato) {
        if (!formato || !formato.plantilla_key || !fillOverlay) return;
        fillingFormato = formato;
        const key = formato.plantilla_key;

        if (key === "requisicion_interna") {
            const folioBase = (formato.campos || []).find((c) => c.clave === "folio")?.valor || "";
            fillState = {
                folio: folioBase,
                filas: [createEmptyReqRow(true), createEmptyReqRow(false), createEmptyReqRow(false)],
            };
        } else if (key === "vale_consumo") {
            fillState = {
                activeVale: 0,
                vales: [createEmptyVale(true), createEmptyVale(false), createEmptyVale(false), createEmptyVale(false)],
            };
        } else if (key === "salida_material") {
            fillState = {
                fecha: todayShortDate(),
                folio: "",
                filas: [createEmptySalidaRow(), createEmptySalidaRow(), createEmptySalidaRow()],
                firmas: { c_calidad: "", envia: "", transporta: "", recibe: "" },
            };
        } else if (key === "control_tiempo_extra") {
            fillState = {
                activeBlock: 0,
                formatos: [createEmptyCteBlock(true), createEmptyCteBlock(false)],
            };
        } else if (key === "rechazo_material") {
            fillState = {
                activeBlock: 0,
                formatos: [createEmptyRechazoBlock(true), createEmptyRechazoBlock(false)],
            };
        } else if (key === "reporte_diario_reparaciones") {
            fillState = {
                activeBlock: 0,
                reportes: [createEmptyReparacionBlock(true), createEmptyReparacionBlock(false)],
            };
        }

        if (fillTitle) fillTitle.textContent = `Llenar Formato — ${formato.nombre}`;
        if (fillCode) {
            if (formato.codigo) {
                fillCode.textContent = formato.codigo;
                fillCode.hidden = false;
            } else {
                fillCode.hidden = true;
            }
        }

        renderFillHeaderChips(formato);
        renderFillForm();

        fillOverlay.hidden = false;
        fillOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalLock();
    }

    function closeFillModal() {
        if (!fillOverlay) return;
        fillOverlay.hidden = true;
        fillOverlay.setAttribute("aria-hidden", "true");
        fillingFormato = null;
        fillState = null;
        if (fillFormContainer) fillFormContainer.innerHTML = "";
        syncBodyModalLock();
    }

    function buildFillPayload() {
        if (!fillingFormato || !fillState) return {};
        const key = fillingFormato.plantilla_key;
        if (key === "requisicion_interna") return { folio: fillState.folio || "", filas: fillState.filas || [] };
        if (key === "vale_consumo") return { vales: fillState.vales || [] };
        if (key === "salida_material") return { fecha: fillState.fecha, folio: fillState.folio, filas: fillState.filas, firmas: fillState.firmas };
        if (key === "control_tiempo_extra") return { formatos: fillState.formatos };
        if (key === "rechazo_material") return { formatos: fillState.formatos };
        if (key === "reporte_diario_reparaciones") return { reportes: fillState.reportes };
        return {};
    }

    function getFillSummaryText() {
        if (!fillingFormato || !fillState) return "";
        const key = fillingFormato.plantilla_key;
        if (key === "requisicion_interna") {
            const count = (fillState.filas || []).filter((r) => hasAnyText(Object.values(r))).length;
            const folioTxt = (fillState.folio || "").trim() ? `Folio "${fillState.folio.trim()}"` : "Folio en blanco";
            return `Se generará e imprimirá "${fillingFormato.nombre}" (${folioTxt}, ${count} fila(s) capturadas).`;
        }
        if (key === "vale_consumo") {
            const count = (fillState.vales || []).filter((v) => valeHasAnyData(v)).length;
            return `Se generará e imprimirá "${fillingFormato.nombre}" con ${count} de 4 vale(s) llenados.`;
        }
        if (key === "salida_material") {
            const count = (fillState.filas || []).filter((r) => hasAnyText(Object.values(r))).length;
            return `Se generará e imprimirá "${fillingFormato.nombre}" con ${count} partida(s) capturadas.`;
        }
        if (key === "control_tiempo_extra") {
            const count = (fillState.formatos || []).filter((b) => cteBlockHasData(b)).length;
            return `Se generará e imprimirá "${fillingFormato.nombre}" con ${count} de 2 formato(s) llenados.`;
        }
        if (key === "rechazo_material") {
            const count = (fillState.formatos || []).filter((b) => rechazoBlockHasData(b)).length;
            return `Se generará e imprimirá "${fillingFormato.nombre}" con ${count} de 2 formato(s) llenados.`;
        }
        if (key === "reporte_diario_reparaciones") {
            const count = (fillState.reportes || []).filter((b) => reparacionBlockHasData(b)).length;
            return `Se generará e imprimirá "${fillingFormato.nombre}" con ${count} de 2 reporte(s) llenados.`;
        }
        return `Se generará e imprimirá "${fillingFormato.nombre}".`;
    }

    async function requestFilledPdf(mode = "preview") {
        if (!fillingFormato) return;

        if (mode === "imprimir") {
            const confirmed = await confirmAction({
                title: "Confirmar impresión del formato",
                text: `${getFillSummaryText()} ¿Confirmas que los datos son correctos para imprimir?`,
                confirmText: "Confirmar e Imprimir",
                cancelText: "Revisar datos",
                isDanger: false,
            });
            if (!confirmed) return;
        }

        const loadingMessages = {
            preview: "Generando vista previa del formato...",
            download: "Generando archivo PDF...",
            imprimir: "Generando formato confirmado para impresión...",
        };
        setLoading(true, loadingMessages[mode] || "Generando PDF...");

        try {
            const url = routeWithId("formatos.generar", fillingFormato.id);
            const res = await fetch(url, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/pdf, application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify({
                    accion: mode,
                    download: mode === "download",
                    datos: buildFillPayload(),
                }),
            });

            const contentType = res.headers.get("content-type") || "";
            if (!res.ok || !contentType.includes("application/pdf")) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(errData.message || "No se pudo generar el PDF con los datos capturados.");
            }

            const blob = await res.blob();
            const blobUrl = URL.createObjectURL(blob);
            const safeName = `${(fillingFormato.codigo || "formato").replace(/[^a-zA-Z0-9_-]/g, "_")}_${Date.now()}.pdf`;

            if (mode === "download") {
                const a = document.createElement("a");
                a.href = blobUrl;
                a.download = safeName;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(blobUrl), 15000);
                notify("PDF generado y descargado correctamente.", "success");
            } else if (mode === "preview") {
                openPreviewModal(fillingFormato, blobUrl, safeName);
            } else if (mode === "imprimir") {
                if (currentPrintBlobUrl) {
                    URL.revokeObjectURL(currentPrintBlobUrl);
                }
                currentPrintBlobUrl = blobUrl;
                notify("Formato confirmado. Enviando a impresión...", "success");
                printPdfUrl(blobUrl, fillingFormato.nombre, () => openPreviewModal(fillingFormato, blobUrl, safeName));
                return;
            }
        } catch (err) {
            notify(err.message || "Error al generar el formato PDF.", "error");
        } finally {
            if (mode !== "imprimir") {
                setLoading(false);
            }
        }
    }

    // ── Modal Editar Encabezado ───────────────────────────────────────────────

    function openEditModal(formato) {
        if (!formato) return;
        editingFormato = formato;

        const hasFields = Array.isArray(formato.campos) && formato.campos.length > 0;
        const hasCodigoField = hasFields && formato.campos.some((c) => c.clave === "codigo");

        if (modalTitle) modalTitle.textContent = `Editar Encabezado — ${formato.codigo || formato.nombre}`;
        if (inputId) inputId.value = String(formato.id);
        if (inputNombre) inputNombre.value = formato.nombre || "";
        if (inputCodigo) inputCodigo.value = formato.codigo || "";
        if (codigoGroup) codigoGroup.hidden = hasCodigoField;
        if (inputCategoria) inputCategoria.value = formato.categoria || "General";
        if (inputDescripcion) inputDescripcion.value = formato.descripcion || "";

        if (hasFields) {
            dynamicFieldsGrid.innerHTML = formato.campos.map((campo) => `
                <div class="fmt-form-group">
                    <label for="fmt-campo-${escapeHtml(campo.clave)}">
                        ${escapeHtml(campo.etiqueta)}
                        ${campo.requerido ? `<span class="fmt-required">*</span>` : `<span class="fmt-optional-tag">(Opcional)</span>`}
                    </label>
                    <input
                        type="${campo.tipo_input === "number" ? "number" : "text"}"
                        id="fmt-campo-${escapeHtml(campo.clave)}"
                        data-campo-clave="${escapeHtml(campo.clave)}"
                        data-campo-label="${escapeHtml(campo.etiqueta)}"
                        data-campo-required="${campo.requerido ? "1" : "0"}"
                        value="${escapeHtml(campo.valor ?? "")}"
                        placeholder="${escapeHtml(campo.placeholder || "")}"
                        maxlength="255"
                        ${campo.requerido ? "required" : ""}
                    >
                </div>
            `).join("");
            dynamicFieldsBox.hidden = false;
        } else {
            dynamicFieldsGrid.innerHTML = "";
            dynamicFieldsBox.hidden = true;
        }

        modalOverlay.hidden = false;
        modalOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalLock();
    }

    function closeEditModal() {
        if (!modalOverlay) return;
        modalOverlay.hidden = true;
        modalOverlay.setAttribute("aria-hidden", "true");
        editingFormato = null;
        syncBodyModalLock();
    }

    async function submitFormato(printAfterSave = false) {
        if (!editingFormato) return;

        const nombre = (inputNombre?.value || "").trim();
        if (!nombre) {
            notify("El nombre del formato es obligatorio.", "warning");
            inputNombre?.focus();
            return;
        }

        const formData = new FormData();
        formData.append("nombre", nombre);
        formData.append("codigo", (inputCodigo?.value || "").trim());
        formData.append("categoria", (inputCategoria?.value || "").trim() || "General");
        formData.append("descripcion", (inputDescripcion?.value || "").trim());

        if (!dynamicFieldsBox.hidden) {
            const dynamicInputs = dynamicFieldsGrid.querySelectorAll("input[data-campo-clave]");
            for (const inp of dynamicInputs) {
                const clave = inp.dataset.campoClave;
                const label = inp.dataset.campoLabel || clave;
                const isReq = inp.dataset.campoRequired === "1";
                const val = (inp.value || "").trim();

                if (isReq && val === "") {
                    notify(`El campo "${label}" es obligatorio.`, "warning");
                    inp.focus();
                    return;
                }
                formData.append(`campos[${clave}]`, val);
            }
        }

        const confirmed = await confirmAction({
            title: printAfterSave ? "Confirmar guardado e impresión" : "Confirmar edición del encabezado",
            text: `¿Deseas guardar los cambios realizados en "${nombre}"? Los nuevos datos se aplicarán en las próximas impresiones de este formato.`,
            confirmText: printAfterSave ? "Guardar e Imprimir" : "Confirmar y Guardar",
            cancelText: "Revisar cambios",
            isDanger: false,
        });
        if (!confirmed) return;

        const url = routeWithId("formatos.update", editingFormato.id);

        setLoading(true, "Guardando cambios...");
        if (btnSaveFormato) btnSaveFormato.disabled = true;
        if (btnSaveAndPrint) btnSaveAndPrint.disabled = true;

        try {
            const res = await fetch(url, {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: formData,
            });

            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                throw new Error(data.message || "No se pudo guardar el formato.");
            }

            const savedFormato = data.formato;
            const idx = formatos.findIndex((f) => f.id === savedFormato.id);
            if (idx >= 0) formatos[idx] = savedFormato;

            if (fillingFormato && fillingFormato.id === savedFormato.id) {
                fillingFormato = savedFormato;
                if (fillCode && savedFormato.codigo) fillCode.textContent = savedFormato.codigo;
                renderFillHeaderChips(savedFormato);
            }

            refreshCategoriaSelects();
            renderCards();
            closeEditModal();
            notify(data.message || "Formato guardado correctamente.", "success");

            if (printAfterSave && savedFormato) {
                printFormato(savedFormato);
            }
        } catch (err) {
            notify(err.message || "Error al procesar la solicitud.", "error");
        } finally {
            setLoading(false);
            if (btnSaveFormato) btnSaveFormato.disabled = false;
            if (btnSaveAndPrint) btnSaveAndPrint.disabled = false;
        }
    }

    async function handleToggleStatus(formato) {
        const verb = formato.activo ? "Desactivar" : "Reactivar";
        const confirmed = await confirmAction({
            title: `${verb} formato`,
            text: formato.activo
                ? `El formato "${formato.nombre}" dejará de mostrarse en los formatos activos (podrás reactivarlo cuando lo necesites).`
                : `El formato "${formato.nombre}" volverá a estar disponible para impresión.`,
            confirmText: verb,
            isDanger: formato.activo,
        });
        if (!confirmed) return;

        setLoading(true, `${verb === "Desactivar" ? "Desactivando" : "Reactivando"} formato...`);
        try {
            const res = await fetch(routeWithId("formatos.toggle", formato.id), {
                method: "PATCH",
                headers: {
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                throw new Error(data.message || "No se pudo cambiar el estado del formato.");
            }
            const idx = formatos.findIndex((f) => f.id === data.formato.id);
            if (idx >= 0) formatos[idx] = data.formato;
            renderCards();
            notify(data.message, "success");
        } catch (err) {
            notify(err.message || "Error al cambiar el estado.", "error");
        } finally {
            setLoading(false);
        }
    }

    // ── Event Listeners ───────────────────────────────────────────────────────

    [searchInput, filterCategoria, filterEstado].forEach((el) => {
        if (!el) return;
        el.addEventListener(el.tagName === "INPUT" ? "input" : "change", renderCards);
    });

    btnLimpiarFiltros?.addEventListener("click", () => {
        if (searchInput) searchInput.value = "";
        if (filterCategoria) filterCategoria.value = "";
        if (filterEstado) filterEstado.value = "active";
        renderCards();
    });

    btnCloseModal?.addEventListener("click", closeEditModal);
    btnCancelModal?.addEventListener("click", closeEditModal);
    modalOverlay?.addEventListener("click", (e) => {
        if (e.target === modalOverlay) closeEditModal();
    });

    formEl?.addEventListener("submit", (e) => {
        e.preventDefault();
        submitFormato(false);
    });

    btnSaveAndPrint?.addEventListener("click", () => {
        submitFormato(true);
    });

    // Delegación en tarjetas
    gridEl?.addEventListener("click", (e) => {
        const btn = e.target.closest("[data-action]");
        if (!btn) return;
        const id = Number(btn.dataset.id);
        const action = btn.dataset.action;
        const formato = formatos.find((f) => f.id === id);
        if (!formato) return;

        if (action === "fill") openFillModal(formato);
        else if (action === "print") printFormato(formato);
        else if (action === "preview") openPreviewModal(formato);
        else if (action === "download") window.location.href = formato.download_url;
        else if (action === "edit") openEditModal(formato);
        else if (action === "toggle") handleToggleStatus(formato);
    });

    // Modal Llenado
    btnCloseFill?.addEventListener("click", closeFillModal);
    btnCancelFill?.addEventListener("click", closeFillModal);
    fillOverlay?.addEventListener("click", (e) => {
        if (e.target === fillOverlay) closeFillModal();
    });
    btnFillEditHeader?.addEventListener("click", () => {
        if (fillingFormato) openEditModal(fillingFormato);
    });
    btnFillPreview?.addEventListener("click", () => requestFilledPdf("preview"));
    btnFillDownload?.addEventListener("click", () => requestFilledPdf("download"));
    btnFillConfirmPrint?.addEventListener("click", () => requestFilledPdf("imprimir"));

    function updateMultiBlockDots() {
        if (!fillingFormato || !fillState) return;
        const key = fillingFormato.plantilla_key;
        if (key === "vale_consumo") {
            fillFormContainer.querySelectorAll(".fmt-vale-tab[data-vale-tab]").forEach((btn) => {
                btn.classList.toggle("has-data", valeHasAnyData(fillState.vales[Number(btn.dataset.valeTab)]));
            });
        } else if (key === "control_tiempo_extra") {
            fillFormContainer.querySelectorAll(".fmt-vale-tab[data-block-tab]").forEach((btn) => {
                btn.classList.toggle("has-data", cteBlockHasData(fillState.formatos[Number(btn.dataset.blockTab)]));
            });
        } else if (key === "rechazo_material") {
            fillFormContainer.querySelectorAll(".fmt-vale-tab[data-block-tab]").forEach((btn) => {
                btn.classList.toggle("has-data", rechazoBlockHasData(fillState.formatos[Number(btn.dataset.blockTab)]));
            });
        } else if (key === "reporte_diario_reparaciones") {
            fillFormContainer.querySelectorAll(".fmt-vale-tab[data-block-tab]").forEach((btn) => {
                btn.classList.toggle("has-data", reparacionBlockHasData(fillState.reportes[Number(btn.dataset.blockTab)]));
            });
        }
    }

    function autoSumCteHoras(blk) {
        if (!blk || blk.totalManual) return;
        let sum = 0;
        let hasNum = false;
        (blk.filas || []).forEach((r) => {
            const num = parseFloat(String(r.horas_extras || "").replace(",", "."));
            if (!Number.isNaN(num)) {
                sum += num;
                hasNum = true;
            }
        });
        blk.total_horas = hasNum ? String(Number(sum.toFixed(2))) : "";
        const totalEl = document.getElementById("fmt-cte-total");
        if (totalEl) totalEl.value = blk.total_horas;
    }

    fillFormContainer?.addEventListener("input", (e) => {
        if (!fillingFormato || !fillState) return;
        const target = e.target;
        const key = fillingFormato.plantilla_key;

        if (key === "requisicion_interna") {
            if (target.id === "fmt-req-folio") { fillState.folio = target.value; return; }
            if (target.dataset.reqField) {
                const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
                if (fillState.filas[idx]) fillState.filas[idx][target.dataset.reqField] = target.value;
            }
        } else if (key === "vale_consumo") {
            const v = fillState.vales[fillState.activeVale];
            if (!v) return;
            if (target.dataset.valeField) { v[target.dataset.valeField] = target.value; updateMultiBlockDots(); return; }
            if (target.dataset.valePartida) {
                const idx = Number(target.closest("tr[data-partida-idx]")?.dataset.partidaIdx);
                if (v.partidas[idx]) { v.partidas[idx][target.dataset.valePartida] = target.value; updateMultiBlockDots(); }
            }
        } else if (key === "salida_material") {
            if (target.dataset.salField) { fillState[target.dataset.salField] = target.value; return; }
            if (target.dataset.salFirma) { fillState.firmas[target.dataset.salFirma] = target.value; return; }
            if (target.dataset.salRow) {
                const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
                if (fillState.filas[idx]) fillState.filas[idx][target.dataset.salRow] = target.value;
            }
        } else if (key === "control_tiempo_extra") {
            const blk = fillState.formatos[fillState.activeBlock];
            if (!blk) return;
            if (target.dataset.cteField) {
                blk[target.dataset.cteField] = target.value;
                if (target.dataset.cteField === "total_horas") blk.totalManual = target.value.trim() !== "";
                updateMultiBlockDots();
                return;
            }
            if (target.dataset.cteFirma) { blk.firmas[target.dataset.cteFirma] = target.value; updateMultiBlockDots(); return; }
            if (target.dataset.cteRow) {
                const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
                if (blk.filas[idx]) {
                    blk.filas[idx][target.dataset.cteRow] = target.value;
                    if (target.dataset.cteRow === "horas_extras") autoSumCteHoras(blk);
                    updateMultiBlockDots();
                }
            }
        } else if (key === "rechazo_material") {
            const blk = fillState.formatos[fillState.activeBlock];
            if (!blk) return;
            if (target.dataset.rmField) { blk[target.dataset.rmField] = target.value; updateMultiBlockDots(); return; }
            if (target.dataset.rmFirma) { blk.firmas[target.dataset.rmFirma] = target.value; updateMultiBlockDots(); return; }
            if (target.dataset.rmRow) {
                const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
                if (blk.filas[idx]) { blk.filas[idx][target.dataset.rmRow] = target.value; updateMultiBlockDots(); }
            }
        } else if (key === "reporte_diario_reparaciones") {
            const blk = fillState.reportes[fillState.activeBlock];
            if (!blk) return;
            if (target.dataset.repField) { blk[target.dataset.repField] = target.value; updateMultiBlockDots(); return; }
            if (target.dataset.repRow) {
                const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
                if (blk.filas[idx]) { blk.filas[idx][target.dataset.repRow] = target.value; updateMultiBlockDots(); }
            }
        }
    });

    fillFormContainer?.addEventListener("change", (e) => {
        if (!fillingFormato || !fillState) return;
        const target = e.target;
        const key = fillingFormato.plantilla_key;

        if (key === "requisicion_interna" && target.dataset.reqField) {
            const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
            if (fillState.filas[idx]) fillState.filas[idx][target.dataset.reqField] = target.value;
        } else if (key === "vale_consumo") {
            const v = fillState.vales[fillState.activeVale];
            if (!v) return;
            if (target.dataset.valeArea) { v.areas[target.dataset.valeArea] = Boolean(target.checked); updateMultiBlockDots(); }
            else if (target.dataset.valePartida) {
                const idx = Number(target.closest("tr[data-partida-idx]")?.dataset.partidaIdx);
                if (v.partidas[idx]) { v.partidas[idx][target.dataset.valePartida] = target.value; updateMultiBlockDots(); }
            }
        } else if (key === "rechazo_material" && target.dataset.rmRow) {
            const blk = fillState.formatos[fillState.activeBlock];
            const idx = Number(target.closest("tr[data-row-idx]")?.dataset.rowIdx);
            if (blk?.filas[idx]) { blk.filas[idx][target.dataset.rmRow] = target.value; updateMultiBlockDots(); }
        } else if (key === "reporte_diario_reparaciones" && target.dataset.repTipo) {
            const blk = fillState.reportes[fillState.activeBlock];
            if (blk) { blk.tipos[target.dataset.repTipo] = Boolean(target.checked); updateMultiBlockDots(); }
        }
    });

    fillFormContainer?.addEventListener("click", (e) => {
        if (!fillingFormato || !fillState) return;
        const key = fillingFormato.plantilla_key;

        // Pestañas genéricas 2-por-hoja (CTE, Rechazo, Reparaciones)
        const blockTab = e.target.closest("[data-block-tab]");
        if (blockTab) {
            fillState.activeBlock = Number(blockTab.dataset.blockTab);
            renderFillForm();
            return;
        }

        // Requisición Interna
        if (key === "requisicion_interna") {
            if (e.target.closest("#btn-req-add-row") && fillState.filas.length < 18) {
                fillState.filas.push(createEmptyReqRow(false)); renderFillForm(); return;
            }
            if (e.target.closest("#btn-req-clear")) {
                fillState.folio = "";
                fillState.filas = [createEmptyReqRow(true), createEmptyReqRow(false), createEmptyReqRow(false)];
                renderFillForm(); notify("Datos de la requisición limpiados.", "info"); return;
            }
            const del = e.target.closest("[data-req-del]");
            if (del) {
                const idx = Number(del.dataset.reqDel);
                if (fillState.filas.length > 1) fillState.filas.splice(idx, 1);
                else fillState.filas[0] = createEmptyReqRow(false);
                renderFillForm(); return;
            }
        }

        // Vale de Consumo
        if (key === "vale_consumo") {
            const tabBtn = e.target.closest("[data-vale-tab]");
            if (tabBtn) { fillState.activeVale = Number(tabBtn.dataset.valeTab); renderFillForm(); return; }
            if (e.target.closest("#btn-vale-copy-all")) {
                const base = JSON.parse(JSON.stringify(fillState.vales[0]));
                fillState.vales = [0, 1, 2, 3].map(() => JSON.parse(JSON.stringify(base)));
                renderFillForm(); notify("Se copiaron los datos del Vale 1 a los 4 vales.", "success"); return;
            }
            if (e.target.closest("#btn-vale-clear-current")) {
                const idx = fillState.activeVale || 0;
                fillState.vales[idx] = createEmptyVale(false);
                renderFillForm(); notify(`Vale ${idx + 1} limpiado.`, "info"); return;
            }
            if (e.target.closest("#btn-vale-add-partida")) {
                const v = fillState.vales[fillState.activeVale];
                if (v && v.partidas.length < 7) { v.partidas.push(createEmptyValePartida()); renderFillForm(); }
                return;
            }
            const del = e.target.closest("[data-vale-del-partida]");
            if (del) {
                const v = fillState.vales[fillState.activeVale];
                const idx = Number(del.dataset.valeDelPartida);
                if (v) {
                    if (v.partidas.length > 1) v.partidas.splice(idx, 1);
                    else v.partidas[0] = createEmptyValePartida();
                    renderFillForm();
                }
                return;
            }
        }

        // Salida de Material
        if (key === "salida_material") {
            if (e.target.closest("#btn-sal-add-row") && fillState.filas.length < 7) {
                fillState.filas.push(createEmptySalidaRow()); renderFillForm(); return;
            }
            if (e.target.closest("#btn-sal-clear")) {
                fillState.fecha = todayShortDate();
                fillState.folio = "";
                fillState.filas = [createEmptySalidaRow(), createEmptySalidaRow(), createEmptySalidaRow()];
                fillState.firmas = { c_calidad: "", envia: "", transporta: "", recibe: "" };
                renderFillForm(); notify("Datos limpiados.", "info"); return;
            }
            const del = e.target.closest("[data-sal-del]");
            if (del) {
                const idx = Number(del.dataset.salDel);
                if (fillState.filas.length > 1) fillState.filas.splice(idx, 1);
                else fillState.filas[0] = createEmptySalidaRow();
                renderFillForm(); return;
            }
        }

        // Control de Tiempo Extra
        if (key === "control_tiempo_extra") {
            if (e.target.closest("#btn-cte-copy-all")) {
                fillState.formatos[1] = JSON.parse(JSON.stringify(fillState.formatos[0]));
                renderFillForm(); notify("Se duplicó el Formato 1 en ambos bloques.", "success"); return;
            }
            if (e.target.closest("#btn-cte-clear-current")) {
                const idx = fillState.activeBlock || 0;
                fillState.formatos[idx] = createEmptyCteBlock(false);
                renderFillForm(); notify(`Formato ${idx + 1} limpiado.`, "info"); return;
            }
        }

        // Rechazo de Material
        if (key === "rechazo_material") {
            if (e.target.closest("#btn-rm-copy-all")) {
                fillState.formatos[1] = JSON.parse(JSON.stringify(fillState.formatos[0]));
                renderFillForm(); notify("Se duplicó el Formato 1 en ambos bloques.", "success"); return;
            }
            if (e.target.closest("#btn-rm-clear-current")) {
                const idx = fillState.activeBlock || 0;
                fillState.formatos[idx] = createEmptyRechazoBlock(false);
                renderFillForm(); notify(`Formato ${idx + 1} limpiado.`, "info"); return;
            }
            if (e.target.closest("#btn-rm-add-row")) {
                const blk = fillState.formatos[fillState.activeBlock];
                if (blk && blk.filas.length < 6) { blk.filas.push(createEmptyRechazoRow()); renderFillForm(); }
                return;
            }
            const del = e.target.closest("[data-rm-del]");
            if (del) {
                const blk = fillState.formatos[fillState.activeBlock];
                const idx = Number(del.dataset.rmDel);
                if (blk) {
                    if (blk.filas.length > 1) blk.filas.splice(idx, 1);
                    else blk.filas[0] = createEmptyRechazoRow();
                    renderFillForm();
                }
                return;
            }
        }

        // Reporte Diario de Reparaciones
        if (key === "reporte_diario_reparaciones") {
            if (e.target.closest("#btn-rep-copy-all")) {
                fillState.reportes[1] = JSON.parse(JSON.stringify(fillState.reportes[0]));
                renderFillForm(); notify("Se duplicó el Reporte 1 en ambos bloques.", "success"); return;
            }
            if (e.target.closest("#btn-rep-clear-current")) {
                const idx = fillState.activeBlock || 0;
                fillState.reportes[idx] = createEmptyReparacionBlock(false);
                renderFillForm(); notify(`Reporte ${idx + 1} limpiado.`, "info"); return;
            }
            if (e.target.closest("#btn-rep-add-row")) {
                const blk = fillState.reportes[fillState.activeBlock];
                if (blk && blk.filas.length < 5) { blk.filas.push(createEmptyReparacionRow()); renderFillForm(); }
                return;
            }
            const del = e.target.closest("[data-rep-del]");
            if (del) {
                const blk = fillState.reportes[fillState.activeBlock];
                const idx = Number(del.dataset.repDel);
                if (blk) {
                    if (blk.filas.length > 1) blk.filas.splice(idx, 1);
                    else blk.filas[0] = createEmptyReparacionRow();
                    renderFillForm();
                }
            }
        }
    });

    // Visor PDF
    btnClosePreview?.addEventListener("click", closePreviewModal);
    previewOverlay?.addEventListener("click", (e) => {
        if (e.target === previewOverlay) closePreviewModal();
    });
    btnPreviewPrint?.addEventListener("click", () => {
        if (!currentPreviewFormato) return;
        try {
            previewIframe.contentWindow.focus();
            previewIframe.contentWindow.print();
        } catch (_) {
            printFormato(currentPreviewFormato);
        }
    });

    document.addEventListener("keydown", (e) => {
        if (e.key === "Escape") {
            if (previewOverlay && !previewOverlay.hidden) closePreviewModal();
            else if (modalOverlay && !modalOverlay.hidden) closeEditModal();
            else if (fillOverlay && !fillOverlay.hidden) closeFillModal();
        }
    });

    refreshCategoriaSelects();
    renderCards();
});
