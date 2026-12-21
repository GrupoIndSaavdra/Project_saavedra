document.addEventListener("DOMContentLoaded", () => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute("content") || "";

    let formatos = Array.isArray(window.formatosInitialData) ? [...window.formatosInitialData] : [];
    let editingFormato = null;
    let selectedFile = null;
    let restoreTemplateRequested = false;
    let currentPreviewFormato = null;
    let currentPreviewBlobUrl = null;
    let currentPrintBlobUrl = null;

    // Estado del modal de llenado / generación
    let fillingFormato = null;
    let fillState = null; // { folio, filas: [...] } ó { activeVale: 0, vales: [4] }

    // Controles de filtro
    const searchInput = document.getElementById("fmt-search");
    const filterCategoria = document.getElementById("fmt-filter-categoria");
    const filterTipo = document.getElementById("fmt-filter-tipo");
    const filterEstado = document.getElementById("fmt-filter-estado");
    const btnLimpiarFiltros = document.getElementById("btn-limpiar-filtros");
    const btnNuevoFormato = document.getElementById("btn-nuevo-formato");

    // Contenedores de catálogo
    const gridEl = document.getElementById("fmt-grid");
    const activeBadgeEl = document.getElementById("fmt-active-badge");
    const resultsBadgeEl = document.getElementById("fmt-results-badge");

    // Modal Alta/Edición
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

    // Archivo PDF en modal
    const archivoLabel = document.getElementById("fmt-archivo-label");
    const archivoRequired = document.getElementById("fmt-archivo-required");
    const archivoHint = document.getElementById("fmt-archivo-hint");
    const currentFileBox = document.getElementById("fmt-current-file-box");
    const currentFileName = document.getElementById("fmt-current-file-name");
    const currentFileMeta = document.getElementById("fmt-current-file-meta");
    const btnPreviewCurrentPdf = document.getElementById("btn-preview-current-pdf");
    const btnRestoreTemplate = document.getElementById("btn-restore-template");
    const dropzone = document.getElementById("fmt-dropzone");
    const inputArchivo = document.getElementById("fmt-archivo");
    const dropzoneText = document.getElementById("fmt-dropzone-text");
    const dropzoneSub = document.getElementById("fmt-dropzone-sub");
    const btnClearSelectedFile = document.getElementById("btn-clear-selected-file");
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

    async function confirmDeleteWithWord(formato) {
        if (typeof window.Swal !== "undefined") {
            const res = await window.Swal.fire({
                title: "Eliminar formato",
                html: `<p style="margin:0 0 10px;color:#475569;font-size:0.95rem;line-height:1.5;">Vas a eliminar <strong>${escapeHtml(formato.nombre)}</strong>${formato.codigo ? ` (${escapeHtml(formato.codigo)})` : ""} del catálogo.</p>
                       <p style="margin:0 0 8px;color:#9c0303;font-size:0.88rem;font-weight:700;">Para confirmar, escribe <code>ELIMINAR</code> en mayúsculas:</p>`,
                input: "text",
                inputPlaceholder: "ELIMINAR",
                inputAttributes: {
                    autocomplete: "off",
                    autocapitalize: "characters",
                    spellcheck: "false",
                    "aria-label": "Escribe ELIMINAR en mayúsculas",
                },
                showCancelButton: true,
                confirmButtonText: "Eliminar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#9c0303",
                cancelButtonColor: "#030041",
                reverseButtons: true,
                backdrop: "rgba(0, 10, 25, 0.85)",
                customClass: { popup: "swal2-gis-popup" },
                preConfirm: (val) => {
                    if (String(val ?? "").trim() !== "ELIMINAR") {
                        window.Swal.showValidationMessage("Debes escribir ELIMINAR en mayúsculas exactamente para continuar.");
                        return false;
                    }
                    return true;
                },
            });
            return Boolean(res && res.isConfirmed === true);
        }

        const typed = window.prompt(`Para eliminar "${formato.nombre}", escribe ELIMINAR en mayúsculas:`);
        return String(typed ?? "").trim() === "ELIMINAR";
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
        const tipo = filterTipo?.value || "";
        const estado = filterEstado?.value || "active";

        return formatos.filter((f) => {
            if (estado === "active" && !f.activo) return false;
            if (estado === "inactive" && f.activo) return false;
            if (cat && (f.categoria || "") !== cat) return false;
            if (tipo && (f.tipo_origen || "") !== tipo) return false;

            if (q) {
                const camposText = (f.campos || []).map((c) => `${c.etiqueta} ${c.valor}`).join(" ");
                const haystack = `${f.nombre || ""} ${f.codigo || ""} ${f.categoria || ""} ${f.descripcion || ""} ${f.archivo_nombre || ""} ${camposText}`.toLowerCase();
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
        const iconPdf = window.getIcon ? window.getIcon("pdf") : "";
        const iconEditar = window.getIcon ? window.getIcon("editar") : "";
        const iconEditarInfo = window.getIcon ? window.getIcon("editar_info") : iconEditar;
        const iconDescargar = window.getIcon ? window.getIcon("descarga_pdf") : "";
        const iconActivar = window.getIcon ? window.getIcon("activar") : "";
        const iconInactivar = window.getIcon ? window.getIcon("inactivar") : "";
        const iconEliminar = window.getIcon ? window.getIcon("eliminar") : "";

        gridEl.innerHTML = filtered.map((f) => {
            const isEditableTemplate = f.has_native_template && !f.uses_uploaded_pdf;
            const isFillable = isEditableTemplate && Boolean(f.plantilla_key);
            const tipoLabel = isEditableTemplate ? "Plantilla Rellenable" : "PDF Subido";
            const tipoClass = isEditableTemplate ? "is-template" : "is-file";

            let bodyDetailHtml = "";
            if (isEditableTemplate && Array.isArray(f.campos) && f.campos.length > 0) {
                const pills = f.campos.map((c) => {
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
                bodyDetailHtml = `<div class="fmt-fields-summary">${pills}</div>`;
            } else if (f.uses_uploaded_pdf) {
                bodyDetailHtml = `
                    <div class="fmt-file-pill">
                        ${iconPdf ? `<img src="${escapeHtml(iconPdf)}" alt="PDF">` : ""}
                        <div style="min-width:0;">
                            <div class="fmt-file-pill-name">${escapeHtml(f.archivo_nombre || "Documento.pdf")}</div>
                            ${f.archivo_size_label ? `<div class="fmt-file-pill-size">${escapeHtml(f.archivo_size_label)}</div>` : ""}
                        </div>
                    </div>
                `;
            }

            const toggleIcon = f.activo ? iconInactivar : iconActivar;
            const toggleTitle = f.activo ? "Desactivar formato" : "Reactivar formato";

            const primaryButtonsHtml = isFillable
                ? `
                    <button type="button" class="btns fmt-action-btn" data-action="fill" data-id="${f.id}">
                        ${iconEditarInfo ? `<img src="${escapeHtml(iconEditarInfo)}" alt="">` : ""}
                        <span>Llenar Formato</span>
                    </button>
                    <button type="button" class="btns blue fmt-action-btn" data-action="preview" data-id="${f.id}">
                        ${iconPdfView ? `<img src="${escapeHtml(iconPdfView)}" alt="">` : ""}
                        <span>Ver en Blanco</span>
                    </button>
                `
                : `
                    <button type="button" class="btns fmt-action-btn" data-action="print" data-id="${f.id}">
                        ${iconImprimir ? `<img src="${escapeHtml(iconImprimir)}" alt="">` : ""}
                        <span>Imprimir</span>
                    </button>
                    <button type="button" class="btns blue fmt-action-btn" data-action="preview" data-id="${f.id}">
                        ${iconPdfView ? `<img src="${escapeHtml(iconPdfView)}" alt="">` : ""}
                        <span>Ver PDF</span>
                    </button>
                `;

            const extraPrintBlankBtn = isFillable
                ? `
                    <button type="button" class="fmt-icon-btn" data-action="print" data-id="${f.id}" title="Imprimir formato en blanco">
                        ${iconImprimir ? `<img src="${escapeHtml(iconImprimir)}" alt="Imprimir en blanco">` : "⎙"}
                    </button>
                `
                : "";

            return `
                <article class="fmt-card ${f.activo ? "" : "is-inactive"}" data-id="${f.id}">
                    <div class="fmt-card-top">
                        <div class="fmt-card-badges">
                            ${f.codigo ? `<span class="fmt-code-chip">${escapeHtml(f.codigo)}</span>` : ""}
                            <span class="fmt-cat-chip">${escapeHtml(f.categoria || "General")}</span>
                            <span class="fmt-type-chip ${tipoClass}">${tipoLabel}</span>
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
                            ${primaryButtonsHtml}
                        </div>
                        <div class="fmt-card-actions-secondary">
                            ${extraPrintBlankBtn}
                            <button type="button" class="fmt-icon-btn" data-action="download" data-id="${f.id}" title="Descargar PDF en blanco">
                                ${iconDescargar ? `<img src="${escapeHtml(iconDescargar)}" alt="Descargar">` : "↓"}
                            </button>
                            <button type="button" class="fmt-icon-btn" data-action="edit" data-id="${f.id}" title="${isEditableTemplate ? "Editar encabezado / fechas oficiales" : "Editar o reemplazar PDF"}">
                                ${iconEditar ? `<img src="${escapeHtml(iconEditar)}" alt="Editar">` : "✎"}
                            </button>
                            <button type="button" class="fmt-icon-btn" data-action="toggle" data-id="${f.id}" title="${toggleTitle}">
                                ${toggleIcon ? `<img src="${escapeHtml(toggleIcon)}" alt="${toggleTitle}">` : "⇄"}
                            </button>
                            <button type="button" class="fmt-icon-btn is-danger" data-action="delete" data-id="${f.id}" title="Eliminar formato">
                                ${iconEliminar ? `<img src="${escapeHtml(iconEliminar)}" alt="Eliminar">` : "✕"}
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

    // ── Modal Hacer / Llenar Formato ──────────────────────────────────────────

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
        return {
            cantidad: "",
            descripcion: "",
            codigo: "",
            a_cambio: "",
            estado_herramienta: "",
        };
    }

    function createEmptyVale(withToday = false) {
        return {
            fecha: withToday ? todayShortDate() : "",
            ot: "",
            operacion: "",
            folio: "",
            maquina: "",
            areas: {
                maquinados_tec: false,
                maquinados_mex: false,
                acabados_mex: false,
            },
            partidas: [
                createEmptyValePartida(),
                createEmptyValePartida(),
                createEmptyValePartida(),
            ],
            observaciones: "",
            solicitante: "",
            supervisor: "",
        };
    }

    function valeHasAnyData(v) {
        if (!v) return false;
        const fields = [v.fecha, v.ot, v.operacion, v.folio, v.maquina, v.observaciones, v.solicitante, v.supervisor];
        if (fields.some((val) => String(val || "").trim() !== "")) return true;
        if (v.areas && (v.areas.maquinados_tec || v.areas.maquinados_mex || v.areas.acabados_mex)) return true;
        if (Array.isArray(v.partidas)) {
            return v.partidas.some((p) =>
                [p.cantidad, p.descripcion, p.codigo, p.a_cambio, p.estado_herramienta]
                    .some((val) => String(val || "").trim() !== "")
            );
        }
        return false;
    }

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

        if (fillingFormato.plantilla_key === "requisicion_interna") {
            renderRequisicionFillForm();
        } else if (fillingFormato.plantilla_key === "vale_consumo") {
            renderValeFillForm();
        }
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
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-req-clear">
                        Limpiar Datos
                    </button>
                </div>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha</th>
                            <th>Cantidad</th>
                            <th>Uds</th>
                            <th>Descripción</th>
                            <th>Prioridad</th>
                            <th>Área Solicitante</th>
                            <th>Nombre Solicitante</th>
                            <th>Autoriza</th>
                            <th>Recibe Proveedor</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody id="fmt-req-tbody">${rowsHtml}</tbody>
                </table>
            </div>
        `;
    }

    function renderValeFillForm() {
        const activeIdx = fillState.activeVale || 0;
        const v = fillState.vales[activeIdx];
        const tabsHtml = fillState.vales.map((valeItem, idx) => `
            <button type="button" class="fmt-vale-tab ${idx === activeIdx ? "is-active" : ""} ${valeHasAnyData(valeItem) ? "has-data" : ""}" data-vale-tab="${idx}">
                <span class="fmt-vale-dot"></span>
                <span>Vale ${idx + 1}</span>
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
                <td><input type="text" data-vale-partida="estado_herramienta" value="${escapeHtml(p.estado_herramienta)}" placeholder="Ej. Nueva, Desgastada, Quebrada" maxlength="80" style="min-width:165px;"></td>
                <td style="text-align:center; width:38px;">
                    <button type="button" class="fmt-row-del-btn" data-vale-del-partida="${idx}" title="Quitar partida">×</button>
                </td>
            </tr>
        `).join("");

        fillFormContainer.innerHTML = `
            <div class="fmt-vale-tabs-bar">
                <div class="fmt-vale-tabs">${tabsHtml}</div>
                <div class="fmt-fill-toolbar-actions">
                    <button type="button" class="btns blue fmt-mini-btn" id="btn-vale-copy-all" title="Copia los datos del Vale 1 a los 4 vales de la hoja">
                        Duplicar Vale 1 en los 4
                    </button>
                    <button type="button" class="btns danger fmt-mini-btn" id="btn-vale-clear-current">
                        Limpiar Vale ${activeIdx + 1}
                    </button>
                </div>
            </div>

            <div class="fmt-vale-grid-header">
                <div class="fmt-form-group">
                    <label for="fmt-vale-fecha">Fecha</label>
                    <input type="text" id="fmt-vale-fecha" data-vale-field="fecha" value="${escapeHtml(v.fecha)}" maxlength="30" placeholder="dd/mm/aaaa">
                </div>
                <div class="fmt-form-group">
                    <label for="fmt-vale-ot">O.T.</label>
                    <input type="text" id="fmt-vale-ot" data-vale-field="ot" value="${escapeHtml(v.ot)}" maxlength="40" placeholder="Ej. 8945">
                </div>
                <div class="fmt-form-group">
                    <label for="fmt-vale-operacion">Operación</label>
                    <input type="text" id="fmt-vale-operacion" data-vale-field="operacion" value="${escapeHtml(v.operacion)}" maxlength="60" placeholder="Ej. Desbaste">
                </div>
                <div class="fmt-form-group">
                    <label for="fmt-vale-folio">Folio</label>
                    <input type="text" id="fmt-vale-folio" data-vale-field="folio" value="${escapeHtml(v.folio)}" maxlength="40" placeholder="Ej. 001">
                </div>
                <div class="fmt-form-group">
                    <label for="fmt-vale-maquina">Máquina</label>
                    <input type="text" id="fmt-vale-maquina" data-vale-field="maquina" value="${escapeHtml(v.maquina)}" maxlength="60" placeholder="Ej. CNC-04">
                </div>
            </div>

            <div class="fmt-vale-areas-row">
                <span style="font-size:0.8rem; font-weight:800; color:var(--gis-blue);">Área:</span>
                <label class="fmt-vale-area-check">
                    <input type="checkbox" data-vale-area="maquinados_tec" ${v.areas.maquinados_tec ? "checked" : ""}>
                    <span>Maquinados TEC</span>
                </label>
                <label class="fmt-vale-area-check">
                    <input type="checkbox" data-vale-area="maquinados_mex" ${v.areas.maquinados_mex ? "checked" : ""}>
                    <span>Maquinados Mex</span>
                </label>
                <label class="fmt-vale-area-check">
                    <input type="checkbox" data-vale-area="acabados_mex" ${v.areas.acabados_mex ? "checked" : ""}>
                    <span>Acabados Mex</span>
                </label>
            </div>

            <div class="fmt-fill-toolbar">
                <strong style="font-size:0.85rem; color:var(--gis-blue);">Partidas del Vale ${activeIdx + 1}</strong>
                <button type="button" class="btns blue fmt-mini-btn" id="btn-vale-add-partida" ${v.partidas.length >= 7 ? "disabled" : ""}>
                    + Agregar Partida (${v.partidas.length}/7)
                </button>
            </div>

            <div class="fmt-fill-table-wrap">
                <table class="fmt-fill-table is-vale">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Cantidad</th>
                            <th>Descripción</th>
                            <th>Código</th>
                            <th>A Cambio S/N</th>
                            <th>Estado de la Herramienta</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>${partidasHtml}</tbody>
                </table>
            </div>

            <div class="fmt-form-group">
                <label for="fmt-vale-obs">Observaciones</label>
                <textarea id="fmt-vale-obs" data-vale-field="observaciones" rows="2" maxlength="240" placeholder="Observaciones adicionales del vale...">${escapeHtml(v.observaciones)}</textarea>
            </div>

            <div class="fmt-vale-signs-row">
                <div class="fmt-form-group">
                    <label for="fmt-vale-solicitante">Solicitante (Nombre)</label>
                    <input type="text" id="fmt-vale-solicitante" data-vale-field="solicitante" value="${escapeHtml(v.solicitante)}" maxlength="80" placeholder="Nombre del solicitante">
                </div>
                <div class="fmt-form-group">
                    <label for="fmt-vale-supervisor">Supervisor (Nombre)</label>
                    <input type="text" id="fmt-vale-supervisor" data-vale-field="supervisor" value="${escapeHtml(v.supervisor)}" maxlength="80" placeholder="Nombre del supervisor">
                </div>
            </div>
        `;
    }

    function openFillModal(formato) {
        if (!formato || !formato.plantilla_key || !fillOverlay) return;
        fillingFormato = formato;

        if (formato.plantilla_key === "requisicion_interna") {
            const folioBase = (formato.campos || []).find((c) => c.clave === "folio")?.valor || "";
            fillState = {
                folio: folioBase,
                filas: [
                    createEmptyReqRow(true),
                    createEmptyReqRow(false),
                    createEmptyReqRow(false),
                ],
            };
        } else if (formato.plantilla_key === "vale_consumo") {
            fillState = {
                activeVale: 0,
                vales: [
                    createEmptyVale(true),
                    createEmptyVale(false),
                    createEmptyVale(false),
                    createEmptyVale(false),
                ],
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
        if (fillingFormato.plantilla_key === "requisicion_interna") {
            return {
                folio: fillState.folio || "",
                filas: fillState.filas || [],
            };
        }
        if (fillingFormato.plantilla_key === "vale_consumo") {
            return {
                vales: fillState.vales || [],
            };
        }
        return {};
    }

    function getFillSummaryText() {
        if (!fillingFormato || !fillState) return "";
        if (fillingFormato.plantilla_key === "requisicion_interna") {
            const filledCount = (fillState.filas || []).filter((r) =>
                Object.values(r).some((val) => String(val || "").trim() !== "")
            ).length;
            const folioTxt = (fillState.folio || "").trim() ? `Folio "${fillState.folio.trim()}"` : "Folio en blanco";
            return `Se generará e imprimirá "${fillingFormato.nombre}" (${folioTxt}, ${filledCount} fila(s) con datos y el resto en blanco).`;
        }
        if (fillingFormato.plantilla_key === "vale_consumo") {
            const filledVales = (fillState.vales || []).filter((v) => valeHasAnyData(v)).length;
            return `Se generará e imprimirá la hoja de "${fillingFormato.nombre}" con ${filledVales} de 4 vale(s) llenados (los restantes saldrán en blanco).`;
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

    // ── Modal Alta / Edición ──────────────────────────────────────────────────

    function resetSelectedFileUI() {
        selectedFile = null;
        if (inputArchivo) inputArchivo.value = "";
        if (dropzone) dropzone.classList.remove("has-file", "is-dragover");
        if (dropzoneText) {
            dropzoneText.innerHTML = editingFormato
                ? "Haz clic aquí o arrastra un nuevo <strong>.PDF</strong> para reemplazar"
                : "Haz clic aquí o arrastra tu archivo <strong>.PDF</strong>";
        }
        if (dropzoneSub) {
            dropzoneSub.textContent = "Máximo 15 MB · Formato PDF únicamente";
        }
        if (btnClearSelectedFile) btnClearSelectedFile.hidden = true;
    }

    function applySelectedFile(file) {
        if (!file) return;
        const isPdf = file.type === "application/pdf" || file.name.toLowerCase().endsWith(".pdf");
        if (!isPdf) {
            notify("Solo se permiten archivos en formato PDF (.pdf).", "warning");
            resetSelectedFileUI();
            return;
        }
        if (file.size > 15 * 1024 * 1024) {
            notify("El archivo PDF supera el límite permitido de 15 MB.", "warning");
            resetSelectedFileUI();
            return;
        }

        selectedFile = file;
        restoreTemplateRequested = false;
        if (dropzone) dropzone.classList.add("has-file");
        if (dropzoneText) {
            dropzoneText.innerHTML = `Archivo listo: <strong>${escapeHtml(file.name)}</strong>`;
        }
        if (dropzoneSub) {
            const sizeLabel = file.size >= 1048576
                ? `${(file.size / 1048576).toFixed(2)} MB`
                : `${Math.max(1, Math.round(file.size / 1024))} KB`;
            dropzoneSub.textContent = `PDF válido (${sizeLabel})`;
        }
        if (btnClearSelectedFile) btnClearSelectedFile.hidden = false;
    }

    function openCreateModal() {
        editingFormato = null;
        restoreTemplateRequested = false;

        if (modalTitle) modalTitle.textContent = "Nuevo Formato PDF";
        if (inputId) inputId.value = "";
        if (inputNombre) inputNombre.value = "";
        if (inputCodigo) inputCodigo.value = "";
        if (codigoGroup) codigoGroup.hidden = false;
        if (inputCategoria) inputCategoria.value = "Almacén";
        if (inputDescripcion) inputDescripcion.value = "";

        if (dynamicFieldsBox) dynamicFieldsBox.hidden = true;
        if (dynamicFieldsGrid) dynamicFieldsGrid.innerHTML = "";

        if (currentFileBox) currentFileBox.hidden = true;
        if (archivoLabel) archivoLabel.firstChild.textContent = "Archivo PDF ";
        if (archivoRequired) archivoRequired.hidden = false;
        if (archivoHint) archivoHint.textContent = "(Obligatorio · Solo .pdf · Máx. 15 MB)";

        if (btnSaveFormato) {
            btnSaveFormato.textContent = "Guardar Formato";
            btnSaveFormato.classList.remove("blue");
        }
        if (btnSaveAndPrint) btnSaveAndPrint.hidden = true;

        resetSelectedFileUI();

        modalOverlay.hidden = false;
        modalOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalLock();
        setTimeout(() => inputNombre?.focus(), 60);
    }

    function openEditModal(formato) {
        if (!formato) return;
        editingFormato = formato;
        restoreTemplateRequested = false;

        const hasFields = Array.isArray(formato.campos) && formato.campos.length > 0;
        const hasCodigoField = hasFields && formato.campos.some((c) => c.clave === "codigo");

        if (modalTitle) modalTitle.textContent = hasFields ? `Editar Encabezado — ${formato.codigo || formato.nombre}` : "Editar Formato";
        if (inputId) inputId.value = String(formato.id);
        if (inputNombre) inputNombre.value = formato.nombre || "";
        if (inputCodigo) inputCodigo.value = formato.codigo || "";
        if (codigoGroup) codigoGroup.hidden = hasCodigoField && !formato.uses_uploaded_pdf;
        if (inputCategoria) inputCategoria.value = formato.categoria || "General";
        if (inputDescripcion) inputDescripcion.value = formato.descripcion || "";

        if (hasFields && !formato.uses_uploaded_pdf) {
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

        if (archivoRequired) archivoRequired.hidden = true;
        if (formato.uses_uploaded_pdf) {
            if (currentFileBox) currentFileBox.hidden = false;
            if (currentFileName) currentFileName.textContent = formato.archivo_nombre || "Documento.pdf";
            if (currentFileMeta) {
                currentFileMeta.textContent = formato.archivo_size_label
                    ? `Archivo actual · ${formato.archivo_size_label}`
                    : "Archivo PDF actualmente activo";
            }
            if (btnRestoreTemplate) btnRestoreTemplate.hidden = !formato.has_native_template;
            if (archivoHint) archivoHint.textContent = "(Opcional · Sube un nuevo .pdf para reemplazar el actual)";
        } else if (formato.has_native_template) {
            if (currentFileBox) currentFileBox.hidden = true;
            if (btnRestoreTemplate) btnRestoreTemplate.hidden = true;
            if (archivoHint) archivoHint.textContent = "(Opcional · Solo si deseas sustituir la plantilla editable por un .pdf fijo)";
        } else {
            if (currentFileBox) currentFileBox.hidden = true;
            if (btnRestoreTemplate) btnRestoreTemplate.hidden = true;
            if (archivoHint) archivoHint.textContent = "(Opcional · Solo .pdf · Máx. 15 MB)";
        }

        if (btnSaveFormato) {
            btnSaveFormato.textContent = "Guardar Cambios";
            btnSaveFormato.classList.add("blue");
        }
        if (btnSaveAndPrint) btnSaveAndPrint.hidden = false;

        resetSelectedFileUI();

        modalOverlay.hidden = false;
        modalOverlay.setAttribute("aria-hidden", "false");
        syncBodyModalLock();
    }

    function closeEditModal() {
        if (!modalOverlay) return;
        modalOverlay.hidden = true;
        modalOverlay.setAttribute("aria-hidden", "true");
        editingFormato = null;
        restoreTemplateRequested = false;
        resetSelectedFileUI();
        syncBodyModalLock();
    }

    async function submitFormato(printAfterSave = false) {
        const nombre = (inputNombre?.value || "").trim();
        if (!nombre) {
            notify("El nombre del formato es obligatorio.", "warning");
            inputNombre?.focus();
            return;
        }

        const isEdit = Boolean(editingFormato);
        if (!isEdit && !selectedFile) {
            notify("Debes seleccionar un archivo PDF (.pdf) para el nuevo formato.", "warning");
            return;
        }

        const formData = new FormData();
        formData.append("nombre", nombre);
        formData.append("codigo", (inputCodigo?.value || "").trim());
        formData.append("categoria", (inputCategoria?.value || "").trim() || "General");
        formData.append("descripcion", (inputDescripcion?.value || "").trim());

        if (isEdit && !dynamicFieldsBox.hidden) {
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

        if (selectedFile) {
            formData.append("archivo", selectedFile);
        }
        if (restoreTemplateRequested) {
            formData.append("restaurar_plantilla", "1");
        }

        if (isEdit) {
            const confirmed = await confirmAction({
                title: printAfterSave ? "Confirmar guardado e impresión" : "Confirmar edición del encabezado",
                text: `¿Deseas guardar los cambios realizados en "${nombre}"? Los nuevos datos se aplicarán en las próximas impresiones de este formato.`,
                confirmText: printAfterSave ? "Guardar e Imprimir" : "Confirmar y Guardar",
                cancelText: "Revisar cambios",
                isDanger: false,
            });
            if (!confirmed) return;
        }

        const url = isEdit
            ? routeWithId("formatos.update", editingFormato.id)
            : window.routes["formatos.store"];

        setLoading(true, isEdit ? "Guardando cambios..." : "Subiendo formato PDF...");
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
            if (isEdit) {
                const idx = formatos.findIndex((f) => f.id === savedFormato.id);
                if (idx >= 0) formatos[idx] = savedFormato;
                if (fillingFormato && fillingFormato.id === savedFormato.id) {
                    fillingFormato = savedFormato;
                    if (fillCode && savedFormato.codigo) fillCode.textContent = savedFormato.codigo;
                    renderFillHeaderChips(savedFormato);
                }
            } else {
                formatos.push(savedFormato);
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

    async function handleDeleteFormato(formato) {
        const confirmed = await confirmDeleteWithWord(formato);
        if (!confirmed) return;

        setLoading(true, "Eliminando formato...");
        try {
            const res = await fetch(routeWithId("formatos.destroy", formato.id), {
                method: "DELETE",
                headers: {
                    "X-CSRF-TOKEN": csrfToken,
                    "Accept": "application/json",
                    "X-Requested-With": "XMLHttpRequest",
                },
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                throw new Error(data.message || "No se pudo eliminar el formato.");
            }
            formatos = formatos.filter((f) => f.id !== formato.id);
            renderCards();
            notify(data.message || "Formato eliminado.", "success");
        } catch (err) {
            notify(err.message || "Error al eliminar el formato.", "error");
        } finally {
            setLoading(false);
        }
    }

    // ── Event Listeners ───────────────────────────────────────────────────────

    [searchInput, filterCategoria, filterTipo, filterEstado].forEach((el) => {
        if (!el) return;
        el.addEventListener(el.tagName === "INPUT" ? "input" : "change", renderCards);
    });

    btnLimpiarFiltros?.addEventListener("click", () => {
        if (searchInput) searchInput.value = "";
        if (filterCategoria) filterCategoria.value = "";
        if (filterTipo) filterTipo.value = "";
        if (filterEstado) filterEstado.value = "active";
        renderCards();
    });

    btnNuevoFormato?.addEventListener("click", openCreateModal);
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

    btnPreviewCurrentPdf?.addEventListener("click", () => {
        if (editingFormato) openPreviewModal(editingFormato);
    });

    btnRestoreTemplate?.addEventListener("click", async () => {
        if (!editingFormato) return;
        const confirmed = await confirmAction({
            title: "Restaurar plantilla editable",
            text: "Al guardar, se quitará el PDF fijo subido y volverá a utilizarse la plantilla oficial editable del sistema.",
            confirmText: "Restaurar",
            isDanger: false,
        });
        if (!confirmed) return;
        restoreTemplateRequested = true;
        selectedFile = null;
        if (currentFileBox) currentFileBox.hidden = true;
        notify("La plantilla oficial se restaurará al guardar cambios.", "info");
    });

    // Dropzone
    dropzone?.addEventListener("click", (e) => {
        if (e.target === btnClearSelectedFile) return;
        inputArchivo?.click();
    });

    dropzone?.addEventListener("dragover", (e) => {
        e.preventDefault();
        dropzone.classList.add("is-dragover");
    });

    dropzone?.addEventListener("dragleave", () => {
        dropzone.classList.remove("is-dragover");
    });

    dropzone?.addEventListener("drop", (e) => {
        e.preventDefault();
        dropzone.classList.remove("is-dragover");
        const file = e.dataTransfer?.files?.[0];
        if (file) applySelectedFile(file);
    });

    inputArchivo?.addEventListener("change", () => {
        const file = inputArchivo.files?.[0];
        if (file) applySelectedFile(file);
    });

    btnClearSelectedFile?.addEventListener("click", (e) => {
        e.stopPropagation();
        resetSelectedFileUI();
    });

    // Delegación de eventos en tarjetas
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
        else if (action === "delete") handleDeleteFormato(formato);
    });

    // Delegación de eventos dentro del Modal de Llenado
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

    fillFormContainer?.addEventListener("input", (e) => {
        if (!fillingFormato || !fillState) return;
        const target = e.target;

        if (fillingFormato.plantilla_key === "requisicion_interna") {
            if (target.id === "fmt-req-folio") {
                fillState.folio = target.value;
                return;
            }
            if (target.dataset.reqField) {
                const tr = target.closest("tr[data-row-idx]");
                if (!tr) return;
                const idx = Number(tr.dataset.rowIdx);
                if (fillState.filas[idx]) {
                    fillState.filas[idx][target.dataset.reqField] = target.value;
                }
            }
        } else if (fillingFormato.plantilla_key === "vale_consumo") {
            const v = fillState.vales[fillState.activeVale];
            if (!v) return;
            if (target.dataset.valeField) {
                v[target.dataset.valeField] = target.value;
                updateValeTabDots();
                return;
            }
            if (target.dataset.valePartida) {
                const tr = target.closest("tr[data-partida-idx]");
                if (!tr) return;
                const idx = Number(tr.dataset.partidaIdx);
                if (v.partidas[idx]) {
                    v.partidas[idx][target.dataset.valePartida] = target.value;
                    updateValeTabDots();
                }
            }
        }
    });

    fillFormContainer?.addEventListener("change", (e) => {
        if (!fillingFormato || !fillState) return;
        const target = e.target;

        if (fillingFormato.plantilla_key === "requisicion_interna" && target.dataset.reqField) {
            const tr = target.closest("tr[data-row-idx]");
            if (!tr) return;
            const idx = Number(tr.dataset.rowIdx);
            if (fillState.filas[idx]) {
                fillState.filas[idx][target.dataset.reqField] = target.value;
            }
        } else if (fillingFormato.plantilla_key === "vale_consumo") {
            const v = fillState.vales[fillState.activeVale];
            if (!v) return;
            if (target.dataset.valeArea) {
                v.areas[target.dataset.valeArea] = Boolean(target.checked);
                updateValeTabDots();
            } else if (target.dataset.valePartida) {
                const tr = target.closest("tr[data-partida-idx]");
                if (!tr) return;
                const idx = Number(tr.dataset.partidaIdx);
                if (v.partidas[idx]) {
                    v.partidas[idx][target.dataset.valePartida] = target.value;
                    updateValeTabDots();
                }
            }
        }
    });

    function updateValeTabDots() {
        if (!fillState || !Array.isArray(fillState.vales)) return;
        fillFormContainer.querySelectorAll(".fmt-vale-tab[data-vale-tab]").forEach((btn) => {
            const idx = Number(btn.dataset.valeTab);
            btn.classList.toggle("has-data", valeHasAnyData(fillState.vales[idx]));
        });
    }

    fillFormContainer?.addEventListener("click", (e) => {
        if (!fillingFormato || !fillState) return;

        // Botones Requisición Interna
        if (e.target.closest("#btn-req-add-row")) {
            if (fillState.filas.length < 18) {
                fillState.filas.push(createEmptyReqRow(false));
                renderFillForm();
            }
            return;
        }
        if (e.target.closest("#btn-req-clear")) {
            fillState.folio = "";
            fillState.filas = [createEmptyReqRow(true), createEmptyReqRow(false), createEmptyReqRow(false)];
            renderFillForm();
            notify("Datos de la requisición limpiados.", "info");
            return;
        }
        const delReqBtn = e.target.closest("[data-req-del]");
        if (delReqBtn) {
            const idx = Number(delReqBtn.dataset.reqDel);
            if (fillState.filas.length > 1) {
                fillState.filas.splice(idx, 1);
            } else {
                fillState.filas[0] = createEmptyReqRow(false);
            }
            renderFillForm();
            return;
        }

        // Botones Vale de Consumo
        const tabBtn = e.target.closest("[data-vale-tab]");
        if (tabBtn) {
            fillState.activeVale = Number(tabBtn.dataset.valeTab);
            renderFillForm();
            return;
        }
        if (e.target.closest("#btn-vale-copy-all")) {
            const base = JSON.parse(JSON.stringify(fillState.vales[0]));
            fillState.vales = [0, 1, 2, 3].map(() => JSON.parse(JSON.stringify(base)));
            renderFillForm();
            notify("Se copiaron los datos del Vale 1 a los 4 vales de la hoja.", "success");
            return;
        }
        if (e.target.closest("#btn-vale-clear-current")) {
            const idx = fillState.activeVale || 0;
            fillState.vales[idx] = createEmptyVale(false);
            renderFillForm();
            notify(`Vale ${idx + 1} limpiado.`, "info");
            return;
        }
        if (e.target.closest("#btn-vale-add-partida")) {
            const v = fillState.vales[fillState.activeVale];
            if (v && v.partidas.length < 7) {
                v.partidas.push(createEmptyValePartida());
                renderFillForm();
            }
            return;
        }
        const delPartidaBtn = e.target.closest("[data-vale-del-partida]");
        if (delPartidaBtn) {
            const v = fillState.vales[fillState.activeVale];
            const idx = Number(delPartidaBtn.dataset.valeDelPartida);
            if (v) {
                if (v.partidas.length > 1) {
                    v.partidas.splice(idx, 1);
                } else {
                    v.partidas[0] = createEmptyValePartida();
                }
                renderFillForm();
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
            if (previewOverlay && !previewOverlay.hidden) {
                closePreviewModal();
            } else if (modalOverlay && !modalOverlay.hidden) {
                closeEditModal();
            } else if (fillOverlay && !fillOverlay.hidden) {
                closeFillModal();
            }
        }
    });

    refreshCategoriaSelects();
    renderCards();
});
