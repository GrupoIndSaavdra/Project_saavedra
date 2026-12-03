document.addEventListener("DOMContentLoaded", function () {
    const btnCreate = document.getElementById("btn-mode-create");
    const btnModify = document.getElementById("btn-mode-modify");
    const formCreate = document.getElementById("form-create-master-wo");
    const formUpdate = document.getElementById("form-update-master-wo");

    let isSubmittingForm = false;

    if (formCreate) {
        formCreate.addEventListener("submit", function () {
            isSubmittingForm = true;
        });
    }
    if (formUpdate) {
        formUpdate.addEventListener("submit", function () {
            isSubmittingForm = true;
        });
    }

    function hasUnsavedChanges() {
        const saveModContainer = document.getElementById("save_modifications_container");
        return Boolean(saveModContainer && saveModContainer.style.display === "flex");
    }

    if (btnCreate && btnModify) {
        btnCreate.addEventListener("click", function () {
            if (formUpdate && formUpdate.style.display !== "none" && hasUnsavedChanges()) {
                (window.gisConfirm ? window.gisConfirm({
                    title: "¿Descartar modificaciones?",
                    text: "Existen datos modificados en la Orden de Trabajo. Al continuar se perderán definitivamente.",
                    confirmButtonText: "Descartar cambios",
                    confirmButtonColor: "#b30404"
                }) : Promise.resolve({ isConfirmed: true })).then(res => {
                    if (res.isConfirmed) {
                        btnCreate.classList.add("active");
                        btnModify.classList.remove("active");
                        formCreate.style.display = "block";
                        formUpdate.style.display = "none";
                    }
                });
                return;
            }
            btnCreate.classList.add("active");
            btnModify.classList.remove("active");
            formCreate.style.display = "block";
            formUpdate.style.display = "none";
        });

        btnModify.addEventListener("click", function () {
            btnModify.classList.add("active");
            btnCreate.classList.remove("active");
            formUpdate.style.display = "block";
            formCreate.style.display = "none";
        });
    }

    function validateCreateWOForm() {
        if (!formCreate) return;
        const btnSubmit = formCreate.querySelector(".btn-save-master");
        if (!btnSubmit) return;

        const workOrder = document.getElementById("workOrder");
        const moldingSelected = document.getElementById("moldingSelected");
        const fechaCompra = document.getElementById("fecha_compra");
        const ordenCompra = document.getElementById("orden_compra");
        const cliente = document.getElementById("cliente");
        const fechaEntregaCliente = document.getElementById("fecha_entrega_cliente");

        const isValid = Boolean(
            workOrder && workOrder.value.trim() !== "" &&
            moldingSelected && moldingSelected.value !== "" &&
            fechaCompra && fechaCompra.value.trim() !== "" &&
            ordenCompra && ordenCompra.value.trim() !== "" &&
            cliente && cliente.value !== "" && cliente.value !== "__nuevo__" &&
            fechaEntregaCliente && fechaEntregaCliente.value.trim() !== ""
        );

        btnSubmit.disabled = !isValid;
    }

    if (formCreate) {
        formCreate.addEventListener("input", validateCreateWOForm);
        formCreate.addEventListener("change", validateCreateWOForm);
        const createInputs = formCreate.querySelectorAll("input, select");
        createInputs.forEach(el => {
            el.addEventListener("input", validateCreateWOForm);
            el.addEventListener("change", validateCreateWOForm);
        });
        validateCreateWOForm();
    }

    // Input sanitization & formatting for OT inputs
    const otInputs = [document.getElementById("workOrder")];
    otInputs.forEach(input => {
        if (input) {
            input.addEventListener("input", function () {
                this.value = this.value.replace(/[^0-9]/g, "").slice(0, 5);
                validateCreateWOForm();
            });
        }
    });

    const ocInputs = [document.getElementById("orden_compra"), document.getElementById("mod_orden_compra")];
    ocInputs.forEach(input => {
        if (input) {
            input.addEventListener("input", function () {
                let val = this.value.toUpperCase();
                val = val.replace(/\s+/g, "");
                val = val.replace(/[^A-Z0-9-]/g, "");
                this.value = val.slice(0, 25);
                validateCreateWOForm();
            });
        }
    });

    // Manejar selección de OT en modo Modificar
    const woSelect = document.getElementById("workOrderSelect");
    let previousWoSelectValue = woSelect ? woSelect.value : "";

    if (woSelect) {
        const placeholder = Array.from(woSelect.options).find(o => o.value === "");
        const dataOptions = Array.from(woSelect.options).filter(o => o.value !== "");
        dataOptions.sort((a, b) => parseInt(a.value, 10) - parseInt(b.value, 10));
        woSelect.innerHTML = "";
        if (placeholder) woSelect.appendChild(placeholder);
        dataOptions.forEach(opt => woSelect.appendChild(opt));
    }

    const btnSaveModify = document.getElementById("btn-save-modify");
    const saveModContainer = document.getElementById("save_modifications_container");
    const btnPdfModify = document.getElementById("btn-pdf-modify");
    const btnAddNewClass = document.getElementById("btn-add-new-class");
    const btnCancelNewClass = document.getElementById("btn-cancel-new-class");
    let initialValues = null;

    function checkChanges() {
        if (!initialValues) return;
        let hasChanged = false;

        const fields = {
            fecha_compra: document.getElementById("mod_fecha_compra"),
            orden_compra: document.getElementById("mod_orden_compra"),
            cliente: document.getElementById("mod_cliente"),
            material: document.getElementById("mod_material"),
            fecha_entrega_cliente: document.getElementById("mod_fecha_entrega_cliente")
        };

        for (let key in fields) {
            if (fields[key]) {
                const currentVal = fields[key].value.trim();
                const initVal = (initialValues[key] ?? "").trim();
                if (currentVal !== initVal) {
                    hasChanged = true;
                    break;
                }
            }
        }

        if (!hasChanged && initialValues.class_orders) {
            for (let clId in initialValues.class_orders) {
                const classInput = document.querySelector(`input[name="class_orders[${clId}]"]`);
                if (classInput && !classInput.disabled) {
                    const currentQty = String(classInput.value).trim();
                    const initQty = String(initialValues.class_orders[clId]).trim();
                    if (currentQty !== initQty) {
                        hasChanged = true;
                        break;
                    }
                }
            }
        }

        if (!hasChanged && initialValues.class_materials) {
            for (let clId in initialValues.class_materials) {
                const matSelect = document.querySelector(`select[name="class_materials[${clId}]"]`);
                if (matSelect && !matSelect.disabled) {
                    const currentMat = String(matSelect.value).trim();
                    const initMat = String(initialValues.class_materials[clId] ?? "").trim();
                    if (currentMat !== initMat) {
                        hasChanged = true;
                        break;
                    }
                }
            }
        }

        if (!hasChanged && initialValues.class_proveedores) {
            for (let clId in initialValues.class_proveedores) {
                const provSelect = document.querySelector(`select[name="class_proveedores[${clId}]"]`);
                if (provSelect && !provSelect.disabled) {
                    const currentProv = String(provSelect.value).trim();
                    const initProv = String(initialValues.class_proveedores[clId] ?? "").trim();
                    if (currentProv !== initProv) {
                        hasChanged = true;
                        break;
                    }
                }
            }
        }

        // Si hay filas nuevas de clases agregadas manualmente, también consideramos modificaciones
        const newClassRows = document.querySelectorAll("select[name^='new_classes']");
        if (!hasChanged && newClassRows.length > 0) {
            hasChanged = true;
        }

        // Cambiar dinámicamente el texto del botón según si es clase nueva o modificación
        if (btnSaveModify) {
            if (newClassRows.length > 0) {
                btnSaveModify.textContent = "Guardar Clase Nueva";
            } else {
                btnSaveModify.textContent = "Guardar Modificaciones de la Clase";
            }
        }

        // Controlar visibilidad del contenedor del botón Guardar Modificaciones
        if (saveModContainer) {
            saveModContainer.style.display = hasChanged ? "flex" : "none";
        }

        // Bloquear o desbloquear Generar PDF y Agregar Clase si hay cambios no guardados
        if (btnAddNewClass) {
            btnAddNewClass.disabled = hasChanged;
            btnAddNewClass.style.pointerEvents = hasChanged ? "none" : "auto";
            btnAddNewClass.style.opacity = hasChanged ? "0.5" : "1";
        }
        if (btnPdfModify) {
            btnPdfModify.style.pointerEvents = hasChanged ? "none" : "auto";
            btnPdfModify.style.opacity = hasChanged ? "0.5" : "1";
        }
    }

    const CLASS_OPTIONS = window.FundicionCatalog || [];

    const DEFAULT_MATERIAL_OPTIONS = [
        "HG - SS10", "HG - SS10CR", "HG - SS20", "HG - 50V", "HG - DUCTIL 654512",
        "SSMF - MINOX", "DAMERON", "DAMERON - SSMF", "1018", "4140",
        "INOX 304", "INOX 316", "INOX 416", "ALUMINIO"
    ];

    const MATERIAL_OPTIONS = (Array.isArray(window.MaterialesCatalog) && window.MaterialesCatalog.length > 0)
        ? window.MaterialesCatalog
        : DEFAULT_MATERIAL_OPTIONS;

    const FOUNDRY_PROVIDERS = [
        "SS Metal Foundry, S. de R. L. de C. V.",
        "SOCIEDAD COOPERATIVA DE PRODUCCIÓN JACARANDAS",
        "EXTERNO",
        "Sin proveedor"
    ];

    if (woSelect && window.workOrdersData) {
        const populateFields = () => {
            const woId = woSelect.value;
            if (!woId) return;

            previousWoSelectValue = woId;

            const wo = window.workOrdersData.find(w => w.id == woId);
            if (wo) {
                const actionsContainer = document.getElementById("actions_container");
                if (actionsContainer) actionsContainer.style.display = "flex";

                const pdfBtn = document.getElementById("btn-pdf-modify");
                if (pdfBtn) {
                    pdfBtn.href = `/generatePDFWO/${wo.id}?type=master`;
                    if (wo.clases && wo.clases.length > 0) {
                        pdfBtn.style.display = "inline-flex";
                    } else {
                        pdfBtn.style.display = "none";
                    }
                }

                // Resetear botón de Agregar Nueva Clase si estaba oculto
                if (btnAddNewClass) {
                    btnAddNewClass.style.display = "inline-flex";
                    btnAddNewClass.disabled = false;
                    btnAddNewClass.style.pointerEvents = "auto";
                    btnAddNewClass.style.opacity = "1";
                }
                if (btnCancelNewClass) btnCancelNewClass.style.display = "none";
                if (saveModContainer) saveModContainer.style.display = "none";

                // Limpiar inputs ocultos de clases eliminadas de la OT anterior
                document.querySelectorAll("input[name='deleted_classes[]']").forEach(el => el.remove());
                
                formUpdate.querySelector("#mod_molding").value = wo.moldura?.nombre || "Sin Moldura";
                formUpdate.querySelector("#mod_fecha_compra").value = wo.fecha_compra || "";
                document.getElementById("mod_orden_compra").value = wo.orden_compra ?? "";
                
                const clienteSelect = document.getElementById("mod_cliente");
                if (clienteSelect) {
                    const clientVal = wo.cliente ?? "";
                    if (clientVal && !Array.from(clienteSelect.options).some(o => o.value === clientVal)) {
                        const opt = document.createElement("option");
                        opt.value = clientVal;
                        opt.textContent = clientVal;
                        const optNuevo = clienteSelect.querySelector("option[value='__nuevo__']");
                        if (optNuevo) {
                            clienteSelect.insertBefore(opt, optNuevo);
                        } else {
                            clienteSelect.appendChild(opt);
                        }
                    }
                    clienteSelect.value = clientVal;
                    clienteSelect.dataset.lastValidValue = clientVal;
                }

                const matSelect = document.getElementById("mod_material");
                if (matSelect) {
                    const woMatVal = wo.material ?? "";
                    if (woMatVal && !Array.from(matSelect.options).some(o => o.value === woMatVal)) {
                        const opt = document.createElement("option");
                        opt.value = woMatVal;
                        opt.textContent = `${woMatVal} (Histórico)`;
                        matSelect.appendChild(opt);
                    }
                    matSelect.value = woMatVal;
                }

                document.getElementById("mod_fecha_entrega_cliente").value = wo.fecha_entrega_cliente ?? "";

                // Guardar estado inicial para detectar cambios
                initialValues = {
                    fecha_compra: wo.fecha_compra ?? "",
                    orden_compra: wo.orden_compra ?? "",
                    cliente: wo.cliente ?? "",
                    material: wo.material ?? "",
                    fecha_entrega_cliente: wo.fecha_entrega_cliente ?? "",
                    class_orders: {},
                    class_materials: {},
                    class_proveedores: {}
                };

                // Llenar tabla de clases
                const container = document.getElementById("mod_classes_container");
                const tbody = document.getElementById("mod_classes_tbody");
                if (container && tbody) {
                    tbody.innerHTML = "";
                    if (wo.clases && wo.clases.length > 0) {
                        container.style.display = "block";
                        wo.clases.forEach(cl => {
                            initialValues.class_orders[cl.id] = String(cl.pedido ?? 0);
                            initialValues.class_materials[cl.id] = cl.material ?? "";
                            initialValues.class_proveedores[cl.id] = cl.proveedor ?? "";
                            
                            let matOptionsHtml = `<option value="" ${!cl.material ? 'selected' : ''}>-- Seleccione Material --</option>`;
                            MATERIAL_OPTIONS.forEach(mat => {
                                matOptionsHtml += `<option value="${mat}" ${cl.material === mat ? 'selected' : ''}>${mat}</option>`;
                            });
                            if (cl.material && !MATERIAL_OPTIONS.includes(cl.material)) {
                                matOptionsHtml += `<option value="${cl.material}" selected>${cl.material} (Histórico)</option>`;
                            }

                            let provOptionsHtml = `<option value="" ${(!cl.proveedor || cl.proveedor === '') ? 'selected' : ''}>-- Sin Proveedor / Opcional --</option>`;
                            FOUNDRY_PROVIDERS.forEach(prov => {
                                provOptionsHtml += `<option value="${prov}" ${cl.proveedor === prov ? 'selected' : ''}>${prov}</option>`;
                            });
                            if (cl.proveedor && !FOUNDRY_PROVIDERS.includes(cl.proveedor)) {
                                provOptionsHtml += `<option value="${cl.proveedor}" selected>${cl.proveedor}</option>`;
                            }

                            const tr = document.createElement("tr");
                            tr.innerHTML = `
                                <td><strong class="existing-class-name">${cl.nombre}</strong></td>
                                <td>
                                    <select name="class_materials[${cl.id}]" class="form-control class-mat-select" style="width: 100%;">
                                        ${matOptionsHtml}
                                    </select>
                                </td>
                                <td>
                                    <select name="class_proveedores[${cl.id}]" class="form-control class-prov-select" style="width: 100%;">
                                        ${provOptionsHtml}
                                    </select>
                                </td>
                                <td>
                                    <input type="number" name="class_orders[${cl.id}]" value="${cl.pedido ?? 0}" min="0" required class="form-control class-qty-input">
                                </td>
                                <td>
                                    <button type="button" class="btn-remove-existing-class btn-action-delete" data-class-id="${cl.id}">Eliminar</button>
                                </td>
                            `;
                            tbody.appendChild(tr);
                            
                            const btnRemoveExisting = tr.querySelector(".btn-remove-existing-class");
                            if (btnRemoveExisting) {
                                btnRemoveExisting.addEventListener("click", async function() {
                                    const res = await (window.gisConfirm ? window.gisConfirm({
                                        title: "¿Eliminar clase?",
                                        text: "Se eliminará esta clase de la Orden de Trabajo junto con sus procesos y registros asociados.",
                                        confirmButtonText: "Eliminar",
                                        confirmButtonColor: "#b30404"
                                    }) : Promise.resolve({ isConfirmed: true }));
                                    if (res.isConfirmed) {
                                        isSubmittingForm = true;
                                        const hiddenDelete = document.createElement("input");
                                        hiddenDelete.type = "hidden";
                                        hiddenDelete.name = "deleted_classes[]";
                                        hiddenDelete.value = cl.id;
                                        formUpdate.appendChild(hiddenDelete);
                                        formUpdate.submit();
                                    }
                                });
                            }
                        });
                    } else {
                        container.style.display = "block";
                        tbody.innerHTML = `
                        <tr>
                            <td colspan="5" style="padding: 0; border: none;">
                                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 32px 16px; color: #94a3b8; text-align: center; gap: 10px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                        <line x1="8" y1="21" x2="16" y2="21"></line>
                                        <line x1="12" y1="17" x2="12" y2="21"></line>
                                    </svg>
                                    <span style="font-size: 0.88em; font-weight: 600;">Aún no hay clases registradas</span>
                                    <span style="font-size: 0.78em;">Usa el botón <strong style="color:#057a35;">+ Agregar Clase</strong> para comenzar</span>
                                </div>
                            </td>
                        </tr>`;
                    }
                }

                // Escuchar eventos en los campos del formulario de modificación
                const modInputs = formUpdate.querySelectorAll("input, select");
                modInputs.forEach(el => {
                    el.removeEventListener("input", checkChanges);
                    el.removeEventListener("change", checkChanges);
                    el.addEventListener("input", checkChanges);
                    el.addEventListener("change", checkChanges);
                });

                // Resetear estado del botón a deshabilitado
                checkChanges();
            }
        };

        let newClassCounter = 0;
        
        if (btnCancelNewClass) {
            btnCancelNewClass.addEventListener("click", function() {
                // Ocultar botón Cancelar y mostrar Agregar Clase
                btnCancelNewClass.style.display = "none";
                if (btnAddNewClass) {
                    btnAddNewClass.style.display = "inline-flex";
                    btnAddNewClass.disabled = false;
                    btnAddNewClass.style.pointerEvents = "auto";
                    btnAddNewClass.style.opacity = "1";
                }
                
                // Remover todas las filas de "Nueva Clase" añadidas
                const tbody = document.getElementById("mod_classes_tbody");
                if (tbody) {
                    const newRows = tbody.querySelectorAll("tr.new-class-row");
                    newRows.forEach(row => row.remove());

                    // Resetear el contador
                    newClassCounter = 0;

                    // Revisar si la tabla quedó vacía para volver a mostrar el mensaje de vacío
                    if (tbody.querySelectorAll("tr").length === 0) {
                        tbody.innerHTML = `
                            <tr class="empty-row">
                                <td colspan="5" style="padding: 0; border: none;">
                                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 32px 16px; color: #94a3b8; text-align: center; gap: 10px;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#cbd5e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                                            <line x1="8" y1="21" x2="16" y2="21"></line>
                                            <line x1="12" y1="17" x2="12" y2="21"></line>
                                        </svg>
                                        <span style="font-size: 0.88em; font-weight: 600;">Aún no hay clases registradas</span>
                                        <span style="font-size: 0.78em;">Usa el botón <strong style="color:#057a35;">+ Agregar Clase</strong> para comenzar</span>
                                    </div>
                                </td>
                            </tr>`;
                    }
                }

                // Volver a chequear si hay modificaciones reales
                checkChanges();
            });
        }

        if (btnAddNewClass) {
            btnAddNewClass.addEventListener("click", function() {
                btnAddNewClass.style.display = "none";
                if (btnCancelNewClass) btnCancelNewClass.style.display = "inline-flex";
                
                const tbody = document.getElementById("mod_classes_tbody");
                
                // Si estaba el estado vacío, limpiarlo
                const emptyRow = tbody.querySelector("td[colspan='5']");
                if (emptyRow) {
                    emptyRow.parentElement.remove();
                }

                let newMatOptionsHtml = `<option value="" disabled selected>Seleccione Material</option>`;
                MATERIAL_OPTIONS.forEach(mat => {
                    newMatOptionsHtml += `<option value="${mat}">${mat}</option>`;
                });

                let newProvOptionsHtml = `<option value="" selected>-- Sin Proveedor / Opcional --</option>`;
                FOUNDRY_PROVIDERS.forEach(prov => {
                    newProvOptionsHtml += `<option value="${prov}">${prov}</option>`;
                });

                let newClassOptionsHtml = `<option value="" disabled selected>Seleccione</option>`;
                CLASS_OPTIONS.forEach(cls => {
                    newClassOptionsHtml += `<option value="${cls}">${cls}</option>`;
                });

                const tr = document.createElement("tr");
                tr.className = "new-class-row";
                tr.innerHTML = `
                    <td>
                        <select name="new_classes[${newClassCounter}][nombre]" required class="form-control" style="width: 100%;">
                            ${newClassOptionsHtml}
                        </select>
                    </td>
                    <td>
                        <select name="new_classes[${newClassCounter}][material]" class="form-control class-mat-select" style="width: 100%;">
                            ${newMatOptionsHtml}
                        </select>
                    </td>
                    <td>
                        <select name="new_classes[${newClassCounter}][proveedor]" class="form-control class-prov-select" style="width: 100%;">
                            ${newProvOptionsHtml}
                        </select>
                    </td>
                    <td>
                        <input type="number" name="new_classes[${newClassCounter}][cantidad]" value="" min="1" required class="form-control class-qty-input">
                    </td>
                    <td>
                        <span style="color: #94a3b8; font-size: 0.85em;">Nueva Clase</span>
                    </td>
                `;
                tbody.appendChild(tr);
                
                // Re-bind change listeners
                const selectsAndInputs = tr.querySelectorAll("select, input");
                selectsAndInputs.forEach(el => {
                    el.addEventListener("input", checkChanges);
                    el.addEventListener("change", checkChanges);
                });
                
                // Validación para no permitir clases repetidas
                const classSelect = tr.querySelector("select");
                if (classSelect) {
                    classSelect.addEventListener("change", function() {
                        let selectedVal = this.value;
                        if (!selectedVal) return;
                        
                        let duplicate = false;
                        
                        const existingNames = [];
                        document.querySelectorAll("#mod_classes_tbody tr:not([style*='display: none']) .existing-class-name").forEach(el => {
                            existingNames.push(el.textContent.trim());
                        });
                        
                        if (existingNames.includes(selectedVal)) {
                            duplicate = true;
                        } else {
                            let count = 0;
                            document.querySelectorAll("select[name^='new_classes']").forEach(sel => {
                                if (sel.value === selectedVal) count++;
                            });
                            if (count > 1) duplicate = true;
                        }
                        
                        if (duplicate) {
                            if (window.toastpremium) {
                                window.toastpremium("La clase '" + selectedVal + "' ya se encuentra registrada o seleccionada en esta Orden de Trabajo.", "warning");
                            } else {
                                alert("La clase '" + selectedVal + "' ya se encuentra registrada o seleccionada en esta Orden de Trabajo.");
                            }
                            this.value = "";
                            checkChanges();
                        }
                    });
                }
                
                newClassCounter++;
                checkChanges();
            });
        }

        woSelect.addEventListener("change", async function () {
            if (hasUnsavedChanges()) {
                const res = await (window.gisConfirm ? window.gisConfirm({
                    title: "¿Descartar modificaciones?",
                    text: "Existen datos modificados en la Orden de Trabajo. Al cambiar de orden se perderán definitivamente.",
                    confirmButtonText: "Descartar cambios",
                    confirmButtonColor: "#b30404",
                    cancelButtonText: "Permanecer aquí"
                }) : Promise.resolve({ isConfirmed: true }));
                if (!res.isConfirmed) {
                    woSelect.value = previousWoSelectValue;
                    return;
                }
            }
            previousWoSelectValue = woSelect.value;
            populateFields();
        });

        // Si ya hay una OT seleccionada por URL/query param o por defecto, cargar sus datos
        if (woSelect.value) {
            populateFields();
        }
    }

    // Interceptor global de navegación (enlaces y menú) si hay cambios sin guardar
    document.addEventListener("click", function (e) {
        if (isSubmittingForm) return;

        const link = e.target.closest("a");
        if (!link) return;

        const href = link.getAttribute("href");
        if (!href || href === "#" || href.startsWith("javascript:")) return;

        if (link.id === "btn-pdf-modify" || link.target === "_blank") return;

        if (hasUnsavedChanges()) {
            e.preventDefault();
            e.stopPropagation();
            (window.gisConfirm ? window.gisConfirm({
                title: "¿Descartar modificaciones?",
                text: "Existen datos modificados en la Orden de Trabajo. Al salir a otra sección se perderán definitivamente.",
                confirmButtonText: "Descartar cambios",
                confirmButtonColor: "#b30404",
                cancelButtonText: "Permanecer aquí"
            }) : Promise.resolve({ isConfirmed: true })).then(res => {
                if (res.isConfirmed) {
                    isSubmittingForm = true;
                    window.location.href = href;
                }
            });
        }
    }, true);

    // ── Funcionalidad interactiva para registrar nuevos clientes dinámicamente ──
    function promptAddNewClient(targetSelectId) {
        const targetSelect = document.getElementById(targetSelectId);
        const lastValue = targetSelect ? (targetSelect.dataset.lastValidValue || "") : "";

        const restoreSelect = () => {
            if (targetSelect && targetSelect.value === "__nuevo__") {
                targetSelect.value = lastValue;
                targetSelect.dispatchEvent(new Event("change"));
            }
        };

        const executeAdd = (rawName) => {
            if (!rawName || !rawName.trim()) {
                restoreSelect();
                return;
            }

            const clientName = rawName.trim().toUpperCase();
            const selects = [document.getElementById("cliente"), document.getElementById("mod_cliente")];

            selects.forEach(sel => {
                if (!sel) return;
                const existing = Array.from(sel.options).find(opt => opt.value.toUpperCase() === clientName);
                if (!existing) {
                    const newOpt = document.createElement("option");
                    newOpt.value = clientName;
                    newOpt.textContent = clientName;
                    const optNuevo = sel.querySelector("option[value='__nuevo__']");
                    if (optNuevo) {
                        sel.insertBefore(newOpt, optNuevo);
                    } else {
                        sel.appendChild(newOpt);
                    }
                }
            });

            if (targetSelect) {
                targetSelect.value = clientName;
                targetSelect.dataset.lastValidValue = clientName;
                targetSelect.dispatchEvent(new Event("change"));
                targetSelect.dispatchEvent(new Event("input"));
            }

            if (typeof window.gisToast === "function") {
                window.gisToast(`Cliente "${clientName}" agregado a la lista.`, "success");
            }
        };

        if (typeof Swal !== "undefined") {
            Swal.fire({
                title: "Agregar Nuevo Cliente",
                text: "Ingrese el nombre del cliente o empresa a registrar:",
                input: "text",
                inputPlaceholder: "Ej. COSMOS, SIVESA, BA GLASS...",
                showCancelButton: true,
                confirmButtonText: "Agregar",
                cancelButtonText: "Cancelar",
                confirmButtonColor: "#057a35",
                cancelButtonColor: "#64748b",
                reverseButtons: true,
                inputAttributes: {
                    maxlength: 50,
                    autocapitalize: "characters"
                },
                inputValidator: (val) => {
                    if (!val || !val.trim()) {
                        return "Debe ingresar el nombre del cliente.";
                    }
                }
            }).then(result => {
                if (result.isConfirmed && result.value) {
                    executeAdd(result.value);
                } else {
                    restoreSelect();
                }
            });
        } else {
            const result = prompt("Ingrese el nombre del nuevo cliente:");
            if (result && result.trim()) {
                executeAdd(result);
            } else {
                restoreSelect();
            }
        }
    }

    const clientSelects = [
        { select: document.getElementById("cliente"), btn: document.getElementById("btn-add-client-create") },
        { select: document.getElementById("mod_cliente"), btn: document.getElementById("btn-add-client-modify") }
    ];

    clientSelects.forEach(({ select, btn }) => {
        if (select) {
            select.dataset.lastValidValue = select.value !== "__nuevo__" ? select.value : "";
            select.addEventListener("change", function () {
                if (this.value === "__nuevo__") {
                    promptAddNewClient(this.id);
                } else {
                    this.dataset.lastValidValue = this.value;
                }
            });
        }
        if (btn && select) {
            btn.addEventListener("click", function () {
                promptAddNewClient(select.id);
            });
        }
    });

    // Advertencia al cerrar o recargar la ventana/pestaña si hay cambios sin guardar
    window.addEventListener("beforeunload", function (e) {
        if (isSubmittingForm) return;

        if (hasUnsavedChanges()) {
            e.preventDefault();
            e.returnValue = "";
        }
    });
});

