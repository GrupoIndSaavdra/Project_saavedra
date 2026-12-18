/**
 * Módulo de Gestión de Formulario de Operador
 * Renderizado de selects dinámicos (OT, Clase, Proceso, Subproceso) e integración con pickers
 */

import { openModalCalendar, formatDisplayDate } from '../../components/modalCmCalendar.js';
import { openModalShiftTime, openModalTime, getAutoDetectedShift, formatDisplayTime, getShiftSummaryText, getShiftTriggerHtml } from '../../components/modalCmTime.js';
import { openModalMachine, formatDisplayMachine, getMachinePlaceholderHtml, getMachineTriggerHtml } from '../../components/modalCmMachine.js';
import { formFieldIcons, getFieldLabelHtml } from './config/formFields.config.js';
import { insertWeldingTypeBox } from './ptaManager.js';

function createSelects(labelText, className) {
    let form_grid = document.querySelector(".form-grid");

    let form_group = document.createElement("div");
    form_group.className = "form-group";

    let select = document.createElement("select");
    select.className = `form-control ${className}`;
    select.name = className;
    select.id = className;
    if (className === "workOrder") {
        modifySelects(window.workOrders, select, labelText);
    } else {
        select.disabled = true;
        let optionEmpty = document.createElement("option");
        optionEmpty.value = "";
        optionEmpty.textContent = "No disponible";
        select.appendChild(optionEmpty);
    }

    if (labelText === "Clase") {
        form_group.classList.add("full-width");
    } else if (labelText === "Subproceso" || labelText === "Orden de trabajo" || labelText === "Proceso") {
        form_group.classList.add("full-width");
        form_group.id = "processGroup";
    }
    let label = document.createElement("label");
    label.className = "form-label";
    label.setAttribute("for", className);
    let iconFile = formFieldIcons[labelText] || formFieldIcons[className];
    label.innerHTML = getFieldLabelHtml(iconFile, labelText);

    select.addEventListener("change", function () {
        select.title = select.options[select.selectedIndex]?.textContent || select.value || "";
        disabledSelects(className);
        select.classList.add("cnom-select-white");
        if (select.value) {
            if (className === "subprocess") {
                let submit = document.querySelector(".btn-submit");
                submit.classList.remove("prod-submit-hidden"); submit.classList.add("prod-submit-visible");
            }
        } else {
            if (className === "subprocess") {
                let submit = document.querySelector(".btn-submit");
                if (submit) {
                    submit.classList.remove("prod-submit-visible"); submit.classList.add("prod-submit-hidden");
                }
            }
        }
    });

    form_group.appendChild(select);
    form_group.appendChild(label);
    if (labelText === "Subproceso") {
        let form_groupProcess = document.querySelectorAll("#processGroup");
        form_groupProcess[1].after(form_group);
    } else {
        form_grid.appendChild(form_group);
    }

    return select;
}

function validateProductionForm() {
    let submit = document.querySelector(".btn-submit");
    if (!submit) return;

    let formGrid = document.querySelector(".form-grid");
    if (!formGrid) return;

    // Obtener todos los campos requeridos (selects e inputs)
    let inputs = formGrid.querySelectorAll("input[required], select[required], .workOrder, .class, .process");
    let allFilled = true;

    inputs.forEach(input => {
        // Ignorar campos deshabilitados
        if (input.disabled) return;

        if (!input.value || input.value.trim() === "") {
            allFilled = false;
        }
    });

    let btnsContainer = submit.closest(".form-btns-container") || submit.parentElement;

    // Cambiar estado del botón y ocultar el contenedor para hacer la tarjeta compacta
    if (allFilled) {
        if (btnsContainer) btnsContainer.style.display = "flex";
        submit.classList.remove("prod-submit-hidden");
        submit.classList.add("prod-submit-visible");
    } else {
        if (btnsContainer) btnsContainer.style.display = "none";
        submit.classList.remove("prod-submit-visible");
        submit.classList.add("prod-submit-hidden");
    }
}

function modifySelects(array, select, labelText) {
    select.disabled = false; // Habilitar el select si ya existe
    select.innerHTML = ""; // Limpiar las opciones existentes

    // Crear opciones para cada orden de trabajo

    let arrayElements = labelText == "Proceso" || labelText == "Subproceso" ? Object.values(array) : Object.keys(array);

    arrayElements.forEach((element, key) => {
        // Crear un elemento de opción vacio
        if (key == 0) {
            let optionEmpty = document.createElement("option");
            optionEmpty.value = "";
            optionEmpty.textContent = "Selecciona una opción";
            select.appendChild(optionEmpty);
        }
        // Evitar crear opción si element es "moldura" y labelText es "Clase"
        if (labelText === "Clase" && element === "moldura") {
            return; // o `continue;` si estás en un for tradicional
        }

        // Crear un elemento de opción con el valor de la orden de trabajo
        let option = document.createElement("option");
        option.value = element;
        option.textContent = labelText == "Orden de trabajo" ? `${element} - ${array[element]["moldura"]}` : element;
        select.appendChild(option);
    });
}

function disabledSelects(className) {
    //Deshabilitar selects
    let array = ["subprocess", "process", "class"];
    for (let i = 0; i < array.length; i++) {
        if (array[i] === className) {
            break; // No deshabilitar el select actual
        }
        let select = document.querySelector(`.${array[i]}`);
        if (select) {
            if (array[i] !== "subprocess") {
                select.classList.add("cnom-select-white");
                select.disabled = true;
                select.innerHTML = ""; // Limpiar las opciones existentes
                let optionEmpty = document.createElement("option");
                optionEmpty.value = "";
                optionEmpty.textContent = "No disponible";
                select.appendChild(optionEmpty);

                let submit = document.querySelector(".btn-submit");
                if (submit) {
                    submit.classList.remove("prod-submit-visible");
                    submit.classList.add("prod-submit-hidden");
                    let btnsContainer = submit.closest(".form-btns-container") || submit.parentElement;
                    if (btnsContainer) btnsContainer.style.display = "none";
                }
            } else {
                let parent = select.parentElement;
                if (parent) {
                    let formGroupProcess = document.querySelector("#processGroup");
                    if (formGroupProcess) {
                        formGroupProcess.classList.remove("normal-width");
                        formGroupProcess.classList.add("full-width");
                    }
                    parent.innerHTML = ""; // Limpiar el contenido del div padre
                    parent.remove(); // Eliminar el div padre
                }
            }
        }
    }
}

function isNightShiftSelected(startVal, endVal) {
    if (!startVal) return false;
    const cleanStart = String(startVal).trim().substring(0, 5);
    const matchStart = /^(\d{2}):(\d{2})$/.exec(cleanStart);
    if (!matchStart) return false;
    const startMin = parseInt(matchStart[1], 10) * 60 + parseInt(matchStart[2], 10);
    if (startMin >= 21 * 60 || startMin < 6 * 60) return true;

    if (endVal) {
        const cleanEnd = String(endVal).trim().substring(0, 5);
        const matchEnd = /^(\d{2}):(\d{2})$/.exec(cleanEnd);
        if (matchEnd) {
            const endMin = parseInt(matchEnd[1], 10) * 60 + parseInt(matchEnd[2], 10);
            if (endMin < startMin) return true;
        }
    }
    return false;
}

function renderContingencyBannerIfNeeded() {
    const policy = window.operatorDatePolicy;
    const isEditMode = window.arrayData && window.arrayData["edit"] == 1;
    if (!policy || !policy.has_contingency || !policy.contingency || isEditMode) return;

    const formPrincipal = document.querySelector(".form-principal-data");
    if (!formPrincipal || formPrincipal.querySelector(".contingency-date-banner")) return;

    const c = policy.contingency;
    const banner = document.createElement("div");
    banner.className = "contingency-date-banner";
    banner.innerHTML = `
        <span class="contingency-dot"></span>
        <span><strong>Contingencia activa</strong> (hasta ${c.expires_at_display}): puedes registrar fechas desde <strong>${c.min_allowed_date_display}</strong>.</span>
    `;
    formPrincipal.prepend(banner);
}

/**
 * Crea un campo disparador interactivo para Fecha o Tiempo individual
 * Integra modalCmCalendar y modalCmTime con visualización elegante y validación nativa.
 */
function createInteractivePickerField(fieldName, labelText, initialValue = "", options = {}) {
    const hiddenInput = document.createElement("input");
    hiddenInput.type = "hidden";
    hiddenInput.name = fieldName;
    hiddenInput.id = fieldName;
    hiddenInput.value = initialValue ? String(initialValue).trim() : "";

    const triggerInput = document.createElement("input");
    triggerInput.type = "text";
    triggerInput.readOnly = true;
    triggerInput.required = true;
    triggerInput.className = "form-control normal-input custom-picker-trigger";
    triggerInput.id = `display_${fieldName}`;

    if (fieldName === "date") {
        const policy = window.operatorDatePolicy || null;
        const enforcePolicy = options.enforceOperatorPolicy === true && policy !== null;

        if (policy && policy.max_date) {
            hiddenInput.setAttribute("max", policy.max_date);
        }

        triggerInput.placeholder = "Elegir fecha";
        triggerInput.tabIndex = 0;
        triggerInput.setAttribute("role", "button");
        triggerInput.title = "Haz clic para seleccionar la fecha";

        const resolvedInitial = initialValue || (enforcePolicy && policy.server_today ? policy.server_today : "");
        if (resolvedInitial) {
            hiddenInput.value = resolvedInitial;
            triggerInput.value = formatDisplayDate(resolvedInitial);
            triggerInput.classList.remove("is-empty");
        } else {
            triggerInput.value = "";
            triggerInput.classList.add("is-empty");
        }

        const openCalendar = () => {
            if (triggerInput.dataset.dateLocked === "1") {
                if (typeof window.gisToast === "function") {
                    window.gisToast("La fecha es asignada automáticamente por el sistema (Hoy). Para fechas anteriores solicita autorización a tu Supervisor.", "info");
                }
                return;
            }
            openModalCalendar(hiddenInput, triggerInput, null, "Seleccionar Fecha de Producción");
        };

        triggerInput.addEventListener("click", openCalendar);
    } else {
        triggerInput.placeholder = "--:-- hrs";
        if (initialValue) {
            triggerInput.value = formatDisplayTime(initialValue) || `${initialValue} hrs`;
        } else {
            triggerInput.classList.add("is-empty");
        }

        const title = fieldName === "startTime" ? "Seleccionar Hora de Inicio" : "Seleccionar Hora de Término";
        const openTime = () => {
            openModalTime(hiddenInput, triggerInput, title);
        };

        triggerInput.addEventListener("click", openTime);
    }

    // Al cambiar el hiddenInput, sincronizar el trigger si se disparó programáticamente
    hiddenInput.addEventListener("input", () => {
        if (fieldName === "date") {
            triggerInput.value = formatDisplayDate(hiddenInput.value);
        } else {
            triggerInput.value = formatDisplayTime(hiddenInput.value) || `${hiddenInput.value} hrs`;
        }
        triggerInput.classList.remove("is-empty");
        triggerInput.dispatchEvent(new Event("input", { bubbles: true }));
        triggerInput.dispatchEvent(new Event("change", { bubbles: true }));
    });

    return { hiddenInput, triggerInput };
}

function getShiftPlaceholderHtml() {
    return `
        <div style="display: flex; align-items: center; justify-content: center; width: 100%; color: #64748b;">
            <span style="font-weight: 800; font-size: 0.92rem; color: #64748b;">Selecciona un turno</span>
        </div>
    `;
}

/**
 * Crea un único campo/botón interactivo para "Turno y Horario"
 * El usuario debe seleccionar el turno siempre explícitamente en el modal.
 */
function createInteractiveShiftTimeField(initialStart = "", initialEnd = "") {
    const hiddenStart = document.createElement("input");
    hiddenStart.type = "hidden";
    hiddenStart.name = "startTime";
    hiddenStart.id = "startTime";
    hiddenStart.required = true;

    const hiddenEnd = document.createElement("input");
    hiddenEnd.type = "hidden";
    hiddenEnd.name = "endTime";
    hiddenEnd.id = "endTime";
    hiddenEnd.required = true;

    const triggerInput = document.createElement("div");
    triggerInput.className = "form-control normal-input custom-picker-trigger is-shift-picker";
    triggerInput.id = "display_shift_time";
    triggerInput.tabIndex = 0;
    triggerInput.setAttribute("role", "button");
    triggerInput.title = "Haz clic para seleccionar el turno u horario";

    // No autoseleccionar turno si viene vacío: el usuario debe elegirlo
    let finalStart = initialStart ? String(initialStart).trim().substring(0, 5) : "";
    let finalEnd = initialEnd ? String(initialEnd).trim().substring(0, 5) : "";

    // Regla de seguridad para sábado: si es sábado nunca permitir turno noche
    const today = new Date();
    if (today.getDay() === 6 && finalStart === "22:00") {
        finalStart = "";
        finalEnd = "";
    }

    hiddenStart.value = finalStart;
    hiddenEnd.value = finalEnd;

    if (finalStart && finalEnd) {
        triggerInput.innerHTML = getShiftTriggerHtml(finalStart, finalEnd);
        triggerInput.classList.remove("is-empty");
    } else {
        triggerInput.innerHTML = getShiftPlaceholderHtml();
        triggerInput.classList.add("is-empty");
    }

    // Al hacer clic o presionar Enter/Espacio, abrir modal unificado de Turno y Horario
    const openShiftModal = () => {
        openModalShiftTime(hiddenStart, hiddenEnd, triggerInput);
    };
    triggerInput.addEventListener("click", openShiftModal);
    triggerInput.addEventListener("keydown", (e) => {
        if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            openShiftModal();
        }
    });

    // Sincronizar trigger si se modifican los valores de los hidden inputs
    const syncTrigger = () => {
        if (hiddenStart.value && hiddenEnd.value) {
            triggerInput.innerHTML = getShiftTriggerHtml(hiddenStart.value, hiddenEnd.value);
            triggerInput.classList.remove("is-empty");
        } else {
            triggerInput.innerHTML = getShiftPlaceholderHtml();
            triggerInput.classList.add("is-empty");
        }
        triggerInput.dispatchEvent(new Event("input", { bubbles: true }));
        triggerInput.dispatchEvent(new Event("change", { bubbles: true }));
        validateProductionForm();
    };

    hiddenStart.addEventListener("input", syncTrigger);
    hiddenEnd.addEventListener("input", syncTrigger);

    return { hiddenStart, hiddenEnd, triggerInput };
}

function createInputs() {
    let form_grid = document.querySelector(".form-grid");

    // 1. Campo unificado de Turno y Horario (engloba startTime y endTime en un solo botón/campo)
    let shiftGroup = document.createElement("div");
    shiftGroup.className = "form-group full-width";

    let labelShift = document.createElement("label");
    labelShift.innerHTML = getFieldLabelHtml("Light_Icons/Turno-Light.png", "Turno");
    labelShift.className = "form-label";
    labelShift.setAttribute("for", "display_shift_time");

    const { hiddenStart, hiddenEnd, triggerInput: triggerShift } = createInteractiveShiftTimeField();
    shiftGroup.appendChild(hiddenStart);
    shiftGroup.appendChild(hiddenEnd);
    shiftGroup.appendChild(triggerShift);
    shiftGroup.appendChild(labelShift);
    form_grid.appendChild(shiftGroup);

    // 2. Campo interactivo de Máquina (Columna izquierda)
    let machineGroup = document.createElement("div");
    machineGroup.className = "form-group";

    let labelMachine = document.createElement("label");
    labelMachine.innerHTML = getFieldLabelHtml("Light_Icons/Maquina-Light.png", "Máquina");
    labelMachine.className = "form-label";
    labelMachine.setAttribute("for", "display_machine");

    const hiddenMachine = document.createElement("input");
    hiddenMachine.type = "hidden";
    hiddenMachine.name = "machine";
    hiddenMachine.id = "machine";
    hiddenMachine.required = true;

    const triggerMachine = document.createElement("div");
    triggerMachine.className = "form-control normal-input custom-picker-trigger is-machine-picker is-empty";
    triggerMachine.id = "display_machine";
    triggerMachine.tabIndex = 0;
    triggerMachine.setAttribute("role", "button");
    triggerMachine.title = "Haz clic para seleccionar la máquina";
    triggerMachine.innerHTML = getMachinePlaceholderHtml();

    const openMachine = () => {
        openModalMachine(hiddenMachine, triggerMachine);
    };

    triggerMachine.addEventListener("click", openMachine);
    triggerMachine.addEventListener("keydown", (e) => {
        if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            openMachine();
        }
    });

    const syncMachineValidation = () => {
        validateProductionForm();
    };
    hiddenMachine.addEventListener("input", syncMachineValidation);
    hiddenMachine.addEventListener("change", syncMachineValidation);

    machineGroup.appendChild(hiddenMachine);
    machineGroup.appendChild(triggerMachine);
    machineGroup.appendChild(labelMachine);
    form_grid.appendChild(machineGroup);

    // 3. Campo de Fecha (Columna derecha) con política de fecha del servidor
    let dateGroup = document.createElement("div");
    dateGroup.className = "form-group";

    let labelDate = document.createElement("label");
    labelDate.innerHTML = getFieldLabelHtml("Light_Icons/Fecha-Light.png", "Fecha");
    labelDate.className = "form-label";
    labelDate.setAttribute("for", "date");

    const isEditMetaMode = window.arrayData && window.arrayData["edit"] == 1;
    const { hiddenInput: hiddenDate, triggerInput: triggerDate } = createInteractivePickerField(
        "date",
        "Fecha",
        "",
        { enforceOperatorPolicy: !isEditMetaMode }
    );

    const applyOperatorDateRestrictions = () => {
        const policy = window.operatorDatePolicy;
        if (!policy || isEditMetaMode) return;

        const today = policy.server_today;
        const maxDate = policy.max_date || today;
        hiddenDate.setAttribute("max", maxDate);

        const nightAllowed = policy.is_night_shift_grace && isNightShiftSelected(hiddenStart.value, hiddenEnd.value);

        if (policy.has_contingency) {
            const minDate = policy.min_date || today;
            hiddenDate.setAttribute("min", minDate);
            triggerDate.dataset.dateLocked = "0";
            triggerDate.classList.remove("date-auto-locked");
            triggerDate.title = `Contingencia activa: puedes elegir fecha desde ${formatDisplayDate(minDate)} hasta hoy`;
        } else if (nightAllowed) {
            const minDate = policy.server_yesterday || today;
            hiddenDate.setAttribute("min", minDate);
            triggerDate.dataset.dateLocked = "0";
            triggerDate.classList.remove("date-auto-locked");
            triggerDate.title = "Turno Noche en madrugada: puedes seleccionar ayer u hoy";
        } else {
            hiddenDate.setAttribute("min", today);
            hiddenDate.value = today;
            triggerDate.value = formatDisplayDate(today);
            triggerDate.classList.remove("is-empty");
            triggerDate.dataset.dateLocked = "1";
            triggerDate.classList.add("date-auto-locked");
            triggerDate.title = "Fecha asignada automáticamente por el sistema (Hoy)";
        }
    };

    applyOperatorDateRestrictions();
    renderContingencyBannerIfNeeded();

    hiddenStart.addEventListener("input", applyOperatorDateRestrictions);
    hiddenEnd.addEventListener("input", applyOperatorDateRestrictions);

    // Si el usuario cambia la fecha a sábado o entre semana, verificar bloqueos y revalidar formulario
    hiddenDate.addEventListener("change", () => {
        validateProductionForm();
        if (hiddenDate.value) {
            const parts = hiddenDate.value.split("-").map(Number);
            if (parts.length === 3) {
                const chosenDate = new Date(parts[0], parts[1] - 1, parts[2], 12, 0, 0);
                const isSat = chosenDate.getDay() === 6;
                if (isSat) {
                    if (hiddenStart.value === "22:00") {
                        // Sábado no tiene turno noche -> cambiar a Mañana
                        hiddenStart.value = "06:00";
                        hiddenEnd.value = "14:00";
                    } else if (hiddenStart.value === "13:45" && hiddenEnd.value === "21:45") {
                        // Sábado mixto termina a las 18:45
                        hiddenEnd.value = "18:45";
                    }
                } else {
                    if (hiddenStart.value === "13:45" && hiddenEnd.value === "18:45") {
                        // Entre semana mixto termina a las 21:45
                        hiddenEnd.value = "21:45";
                    }
                }
                triggerShift.innerHTML = getShiftTriggerHtml(hiddenStart.value, hiddenEnd.value);
            }
        }
        // Re-evaluar si existe un reporte incompleto del operador en la nueva fecha seleccionada
        lastAutofilledMetaKey = null;
        if (typeof window.tryAutofillIncompleteMetaByDate === "function") {
            window.tryAutofillIncompleteMetaByDate("date");
        }
    });

    dateGroup.appendChild(hiddenDate);
    dateGroup.appendChild(triggerDate);
    dateGroup.appendChild(labelDate);
    form_grid.appendChild(dateGroup);

    let form_principal_data = document.querySelector(".form-principal-data");

    let container = document.createElement("div");
    container.className = "form-btns-container";
    container.style.display = "none"; // Inicia oculto para que el contenedor principal sea compacto

    const resultadoIconSrc = window.imgResultado || (window.baseUrl ? `${window.baseUrl.replace(/\/$/, '')}/images/Light_Icons/Resultado-Light.png` : "/images/Light_Icons/Resultado-Light.png");
    let submit = document.createElement("button");
    submit.type = "submit";
    submit.className = "btn-submit prod-submit-hidden";
    submit.innerHTML = `<img src="${resultadoIconSrc}" class="btn-submit-icon" alt="Registrar"><span>Registrar</span>`;

    container.appendChild(submit);
    form_principal_data.appendChild(container);
}

function createInputsWithValue(values, valuesEnabled = []) {
    let arrayKeyNames = {
        workOrder: "Orden de trabajo",
        class: "Clase",
        process: "Proceso",
        subprocess: "Subproceso",
        machine: "Máquina",
        startTime: "Turno",
        endTime: "Hora de término",
        date: "Fecha",
        consignmentPieces: "Pedido con consignación",
        remainingPieces: "Piezas restantes",
    };
    let form_grid = document.querySelector(".form-grid");
    const isEditMode = (valuesEnabled && valuesEnabled.length > 0) || (values && values.edit == 1);
    const blockedIconUrl = window.imgBloqueado || (window.baseUrl ? `${window.baseUrl.replace(/\/$/, '')}/images/Light_Icons/Bloqueado-Light.png` : "/images/Light_Icons/Bloqueado-Light.png");

    // Banner informativo superior en modo edición
    if (isEditMode) {
        let existingBanner = document.querySelector(".edit-meta-notice-banner");
        if (!existingBanner) {
            let banner = document.createElement("div");
            banner.className = "edit-meta-notice-banner";
            banner.innerHTML = `
                <img src="${blockedIconUrl}" class="edit-meta-notice-icon" alt="Bloqueado">
                <span><strong>Modo Edición:</strong> Los campos en gris están <strong>bloqueados</strong> para proteger la integridad del proceso.</span>
            `;
            let formPrincipal = document.querySelector(".form-principal-data");
            if (formPrincipal) {
                formPrincipal.prepend(banner);
            }
        }
    }

    for (const [key, value] of Object.entries(values)) {
        if (key === "endTime") {
            // Ya está englobado dentro de startTime ("Turno y Horario")
            continue;
        }

        let form_group = document.createElement("div");
        form_group.className = (key === "workOrder" || key === "class" || key === "process" || key === "subprocess" || key === "startTime") ? "form-group full-width" : "form-group";

        if (
            key != "operator" &&
            key != "meta" &&
            key != "edit" &&
            key != "cNominals" &&
            key != "machinedPiecesInMeta" &&
            key != "numberPieces" &&
            key != "availableAssemblies" &&
            key != "history" &&
            key != "ptaTableHtml" &&
            key != "tipo_soldadura" &&
            key != "consignmentPieces" &&
            key != "remainingPieces" &&
            value != null &&
            value !== ""
        ) {
            let label = document.createElement("label");
            let labelText = arrayKeyNames[key] || key;
            let iconFile = formFieldIcons[key] || formFieldIcons[labelText];
            let isFieldEnabled = valuesEnabled.includes(key);

            let badgeHtml = (isEditMode && !isFieldEnabled)
                ? `<span class="locked-field-badge" title="Campo bloqueado - No modificable"><img src="${blockedIconUrl}" class="locked-field-icon" alt="Bloqueado"> Bloqueado</span>`
                : '';

            label.innerHTML = getFieldLabelHtml(iconFile, labelText) + badgeHtml;
            label.className = "form-label";
            label.setAttribute("for", key === "startTime" ? "display_shift_time" : key);

            if (isFieldEnabled) {
                if (key === "startTime") {
                    const { hiddenStart, hiddenEnd, triggerInput } = createInteractiveShiftTimeField(values.startTime, values.endTime);
                    form_group.appendChild(hiddenStart);
                    form_group.appendChild(hiddenEnd);
                    form_group.appendChild(triggerInput);
                } else if (key === "date") {
                    const { hiddenInput, triggerInput } = createInteractivePickerField(key, arrayKeyNames[key], value);
                    form_group.appendChild(hiddenInput);
                    form_group.appendChild(triggerInput);
                } else {
                    let input = document.createElement("input");
                    input.name = key;
                    input.id = key;
                    input.type = "text";
                    input.className = "form-control normal-input";
                    input.required = true;
                    input.value = value;
                    input.classList.add("cnom-select-white");
                    form_group.appendChild(input);
                }
            } else {
                form_group.classList.add("form-group-locked");
                let input = document.createElement("input");
                input.name = key;
                input.id = key;
                input.type = "text";
                input.className = "form-control normal-input input-locked";
                input.readOnly = true;
                input.setAttribute("tabindex", "-1");
                input.setAttribute("aria-readonly", "true");
                input.title = (key === "class" || key === "workOrder" || key === "process") ? String(value) : "Este campo está bloqueado y no se puede editar";

                if (key == "machine") {
                    let input_hidden = document.createElement("input");
                    input_hidden.type = "hidden";
                    input_hidden.name = key;
                    input_hidden.value = value;
                    form_group.appendChild(input_hidden);
                    input.value = value.replace("_", " y ");
                } else if (key == "date") {
                    input.value = formatDisplayDate(value) || value;
                } else if (key == "startTime") {
                    let shiftDiv = document.createElement("div");
                    shiftDiv.className = "form-control normal-input custom-picker-trigger is-shift-picker input-locked";
                    shiftDiv.id = "display_shift_time";
                    shiftDiv.style.pointerEvents = "none";
                    shiftDiv.setAttribute("aria-readonly", "true");
                    shiftDiv.title = "Este campo está bloqueado y no se puede editar";
                    shiftDiv.innerHTML = getShiftTriggerHtml(values.startTime, values.endTime);
                    form_group.appendChild(shiftDiv);

                    let hiddenStart = document.createElement("input");
                    hiddenStart.type = "hidden";
                    hiddenStart.name = "startTime";
                    hiddenStart.id = "startTime";
                    hiddenStart.value = values.startTime;
                    form_group.appendChild(hiddenStart);

                    form_group.appendChild(label);
                    form_grid.appendChild(form_group);
                    continue;
                } else {
                    input.value = key == "remainingPieces" ? value : value;
                }
                form_group.appendChild(input);
            }

            form_group.appendChild(label);
            form_grid.appendChild(form_group);
        }
    }
    // Actualizar campos de consignación y piezas restantes en la tabla superior
    let consInput = document.getElementById("meta_consignment_pieces");
    if (consInput && values.consignmentPieces !== undefined) {
        consInput.value = values.consignmentPieces + " piezas";
    }
    let remInput = document.getElementById("meta_remaining_pieces");
    if (remInput && values.remainingPieces !== undefined) {
        remInput.value = values.remainingPieces + " piezas";
    }

    // Crear el boton de submit si hay campos habilitados
    if (valuesEnabled.length > 0) {
        let container = document.createElement("div");
        container.className = "form-btns-container";

        // Agregar submit Confirmar
        container.appendChild(createBtnSubmit_editMeta());

        document.querySelector(".form-principal-data").appendChild(container);
    }
}
function createBtnSubmit_editMeta() {
    let submit = document.createElement("button");
    submit.type = "submit";
    submit.className = "btn-submit";
    submit.classList.remove("prod-submit-hidden");
    submit.classList.add("prod-submit-visible");

    const resultadoIconSrc = window.imgResultado || (window.baseUrl ? `${window.baseUrl.replace(/\/$/, '')}/images/Light_Icons/Resultado-Light.png` : "/images/Light_Icons/Resultado-Light.png");

    submit.innerHTML = `
        <img src="${resultadoIconSrc}" class="btn-submit-icon" alt="Confirmar">
        <span>Confirmar</span>
    `;
    return submit;
}

/**
 * Muestra el campo de tipo de soldadura en el formulario del operador (form-grid).
 * Solo se muestra en los procesos que aplican y cuando hay arrayData.
 */


let lastAutofilledMetaKey = null;

function isMachineOccupiedByOther(machineVal) {
    if (!machineVal) return false;
    const occupied = Array.isArray(window.occupiedMachines) ? window.occupiedMachines : [];
    const myMatricula = String(window.currentOperatorMatricula || "").trim();
    const norm = String(machineVal).trim().replace(/\s+y\s+/g, "_");
    const pairedConflicts = {
        "1": ["1", "1_2"], "2": ["2", "1_2"], "1_2": ["1", "2", "1_2"],
        "5": ["5", "5_6"], "6": ["6", "5_6"], "5_6": ["5", "6", "5_6"],
        "25": ["25", "25_26"], "26": ["26", "25_26"], "25_26": ["25", "26", "25_26"],
        "27": ["27", "27_28"], "28": ["28", "27_28"], "27_28": ["27", "28", "27_28"]
    };
    const conflictSet = new Set(pairedConflicts[norm] || [norm]);

    return occupied.some(item => {
        const occNorm = String(item.maquina || item.machine || "").trim().replace(/\s+y\s+/g, "_");
        if (!conflictSet.has(occNorm)) return false;
        const occMatricula = String(item.operator_matricula || "").trim();
        return !myMatricula || !occMatricula || occMatricula !== myMatricula;
    });
}

function setSelectValueIfExists(selectEl, targetVal) {
    if (!selectEl || !targetVal) return false;
    const targetStr = String(targetVal);
    for (let i = 0; i < selectEl.options.length; i++) {
        if (selectEl.options[i].value === targetStr) {
            selectEl.value = targetStr;
            selectEl.title = selectEl.options[i].textContent || targetStr;
            selectEl.classList.add("cnom-select-white");
            return true;
        }
    }
    return false;
}

/**
 * Detecta por fecha si lo que el operador está seleccionando coincide con un reporte
 * incompleto suyo del mismo día y auto-rellena los campos pendientes para que lo retome.
 */
function tryAutofillIncompleteMetaByDate(triggerSource = "process") {
    const metas = Array.isArray(window.operatorRecentMetas) ? window.operatorRecentMetas : [];
    if (metas.length === 0) return;

    const hiddenDate = document.getElementById("date");
    const selectWO = document.querySelector(".workOrder");
    const selectClass = document.querySelector(".class");
    const selectProcess = document.querySelector(".process");
    if (!hiddenDate || !hiddenDate.value || !selectWO || !selectWO.value) return;

    const chosenDate = String(hiddenDate.value).trim();
    const chosenWO = String(selectWO.value).trim();
    const chosenClass = selectClass && !selectClass.disabled ? String(selectClass.value || "").trim() : "";
    const chosenProcess = selectProcess && !selectProcess.disabled ? String(selectProcess.value || "").trim() : "";
    const selectSub = document.querySelector(".subprocess");
    const chosenSub = selectSub && !selectSub.disabled ? String(selectSub.value || "").trim() : "";

    let candidates = metas.filter(m => String(m.date) === chosenDate && String(m.workOrder) === chosenWO);
    if (candidates.length === 0) return;

    if (chosenClass) {
        candidates = candidates.filter(m => String(m.class) === chosenClass || String(m.class_raw) === chosenClass);
    }
    if (chosenProcess) {
        candidates = candidates.filter(m => String(m.process) === chosenProcess);
    }
    if (chosenSub) {
        candidates = candidates.filter(m => String(m.subprocess || "") === chosenSub);
    }

    // Solo auto-rellenar cuando hay una coincidencia inequívoca para esa fecha y selección
    if (candidates.length !== 1) return;

    const match = candidates[0];
    const matchKey = `${match.id}|${chosenDate}|${triggerSource}`;

    // Si disparó desde OT y aún no había clase elegida, auto-seleccionar Clase -> Proceso -> Subproceso
    if (!chosenClass && match.class && window.workOrders?.[chosenWO]) {
        modifySelects(window.workOrders[chosenWO], selectClass, "Clase");
        const classApplied = setSelectValueIfExists(selectClass, match.class) || setSelectValueIfExists(selectClass, match.class_raw);
        if (classApplied && selectClass.value && window.workOrders[chosenWO][selectClass.value]) {
            const procs = window.workOrders[chosenWO][selectClass.value];
            if (Array.isArray(procs) && procs.length > 0) {
                modifySelects(procs, selectProcess, "Proceso");
            }
        }
    }

    const currentClassVal = selectClass && !selectClass.disabled ? String(selectClass.value || "").trim() : "";
    if (!chosenProcess && currentClassVal && match.process && selectProcess && !selectProcess.disabled) {
        if (setSelectValueIfExists(selectProcess, match.process)) {
            if ((match.process === "Operacion Equipo" || match.process === "Candado Obturador") && match.subprocess) {
                let subEl = document.querySelector(".subprocess");
                if (!subEl) {
                    subEl = createSelects("Subproceso", "subprocess");
                    modifySelects(["1 operacion", "2 operacion"], subEl, "Subproceso");
                    subEl.addEventListener("change", () => tryAutofillIncompleteMetaByDate("subprocess"));
                }
                setSelectValueIfExists(subEl, match.subprocess);
            }
        }
    } else if (chosenProcess && (chosenProcess === "Operacion Equipo" || chosenProcess === "Candado Obturador") && !chosenSub && match.subprocess) {
        const subEl = document.querySelector(".subprocess");
        if (subEl) {
            setSelectValueIfExists(subEl, match.subprocess);
        }
    }

    // Auto-rellenar Turno (h_inicio / h_termino)
    const hiddenStart = document.getElementById("startTime");
    const hiddenEnd = document.getElementById("endTime");
    const triggerShift = document.getElementById("display_shift_time");
    let filledSomething = false;

    if (hiddenStart && hiddenEnd && match.startTime && match.endTime) {
        if (hiddenStart.value !== match.startTime || hiddenEnd.value !== match.endTime) {
            hiddenStart.value = match.startTime;
            hiddenEnd.value = match.endTime;
            if (triggerShift) {
                triggerShift.innerHTML = getShiftTriggerHtml(match.startTime, match.endTime);
                triggerShift.classList.remove("is-empty");
            }
            hiddenStart.dispatchEvent(new Event("input", { bubbles: true }));
            filledSomething = true;
        }
    }

    // Auto-rellenar Máquina (solo si no está ocupada por OTRO operador)
    const hiddenMachine = document.getElementById("machine");
    const triggerMachine = document.getElementById("display_machine");
    let machineSkippedOccupied = false;

    if (hiddenMachine && match.machine) {
        if (!isMachineOccupiedByOther(match.machine)) {
            if (hiddenMachine.value !== match.machine) {
                hiddenMachine.value = match.machine;
                if (triggerMachine) {
                    triggerMachine.innerHTML = getMachineTriggerHtml(match.machine);
                    triggerMachine.classList.remove("is-empty");
                }
                filledSomething = true;
            }
        } else {
            machineSkippedOccupied = true;
        }
    }

    validateProductionForm();

    if ((filledSomething || !chosenClass || !chosenProcess) && lastAutofilledMetaKey !== `${match.id}|${chosenDate}`) {
        lastAutofilledMetaKey = `${match.id}|${chosenDate}`;
        const avance = match.meta > 0 ? `${match.resultado} / ${match.meta}` : `${match.resultado} pzas`;
        const msg = machineSkippedOccupied
            ? `Se detectó tu reporte incompleto de hoy (${avance}). El turno se autorrellenó; elige otra máquina porque la ${String(match.machine).replace("_", " y ")} está ocupada.`
            : `Se detectó tu reporte incompleto de hoy (${avance}). Se autorrellenaron los datos para que puedas continuarlo.`;
        if (typeof window.gisToast === "function") {
            window.gisToast(msg, "info");
        }
    }
}

function insertSelects() {
    let form_grid = document.querySelector(".form-grid");
    if (window.workOrders != null) {
        //prettier-ignore
        let selectWO = createSelects("Orden de trabajo", "workOrder");
        let selectClasses = createSelects("Clase", "class");
        let selectProcesses = createSelects("Proceso", "process");

        selectWO.addEventListener("change", function () {
            lastAutofilledMetaKey = null;
            let selectedValue = selectWO.value;
            if (selectedValue) {
                // "Selección de OT" eliminado: es telemetría de bajo valor
                let classes = window.workOrders[selectedValue];
                modifySelects(classes, document.querySelector(".class"), "Clase");
                tryAutofillIncompleteMetaByDate("workOrder");
            }
            validateProductionForm();
        });
        //prettier-ignore
        selectClasses.addEventListener("change", function () {
            let selectedClass = selectClasses.value;
            if (selectedClass) {
                // "Selección de Clase" eliminado: es telemetría de bajo valor
                let processes = window.workOrders[selectWO.value][selectedClass];
                if (processes.length > 0) {
                    modifySelects(processes, document.querySelector(".process"), "Proceso");
                    tryAutofillIncompleteMetaByDate("class");
                }
            }
            validateProductionForm();
        });
        //prettier-ignore
        selectProcesses.addEventListener("change", function () {
            let selectedProcess = selectProcesses.value;
            if (selectedProcess) {
                // "Selección de Proceso" eliminado: es telemetría de bajo valor
            }
            let submit = document.querySelector(".btn-submit");
            if (selectedProcess && (selectedProcess === "Operacion Equipo" || selectedProcess === "Candado Obturador")) {
                let selectSubprocesses = createSelects("Subproceso", "subprocess");
                modifySelects(["1 operacion", "2 operacion"], selectSubprocesses, "Subproceso");
                selectSubprocesses.addEventListener("change", () => tryAutofillIncompleteMetaByDate("subprocess"));
                tryAutofillIncompleteMetaByDate("process");
            } else if (selectedProcess) {
                tryAutofillIncompleteMetaByDate("process");
                validateProductionForm();
            } else {
                validateProductionForm();
            }
        });
        createInputs();

        // Agregar listeners para validación en tiempo real
        let formContainer = document.querySelector(".form-principal-data");
        formContainer.addEventListener("change", validateProductionForm);
        formContainer.addEventListener("input", validateProductionForm);
    } else {
        let p = document.createElement("p");
        p.textContent = "No hay órdenes de trabajo disponibles.";
        form_grid.classList.add("form-grid-one");
        form_grid.appendChild(p);
    }
}

function createInputPassword(name = "passwordAdmin", placeholderText = "Contraseña de Administrador") {
    // Creación de contenedor
    let form_group = document.createElement("div");
    form_group.className = "form-group-password";
    form_group.classList.add("z-11000");

    // Input de contraseña
    let inputPassword = document.createElement("input");
    inputPassword.type = "password";
    inputPassword.name = name;
    inputPassword.placeholder = placeholderText;
    inputPassword.className = "normal-input input-password";
    inputPassword.required = true;
    inputPassword.autocomplete = "current-password";

    // Botón de submit con icono corporativo
    let submit = document.createElement("button");
    submit.type = "submit";
    submit.className = "btn-submit-password" + (name === "passwordQuality" ? " btn-quality" : "");
    const resultIconUrl = window.baseUrl ? (window.baseUrl + "/images/Light_Icons/Resultado-Light.png") : "/images/Light_Icons/Resultado-Light.png";
    submit.innerHTML = `
        <img src="${resultIconUrl}" class="btn-verify-icon" alt="Verificar">
        <span>Verificar</span>
    `;

    // Input oculto para meta
    let inputMeta = document.createElement("input");
    inputMeta.type = "hidden";
    inputMeta.name = "meta";
    if (window.arrayData && window.arrayData["meta"]) {
        inputMeta.value = window.arrayData["meta"].id;
    }

    // Contenedor del input para el ojo y candado
    let inputWrapper = document.createElement("div");
    inputWrapper.className = "password-input-wrapper pos-relative align-center";

    // Icono de candado a la izquierda
    let lockIcon = document.createElement("span");
    lockIcon.className = "password-lock-icon";
    lockIcon.innerHTML = `
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
        </svg>
    `;

    // Iconos SVG Premium
    const eyeOpen = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>`;
    const eyeClosed = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>`;

    // Icono del ojo
    let eyeIcon = document.createElement("span");
    eyeIcon.innerHTML = eyeOpen;
    eyeIcon.className = "eye-toggle";
    eyeIcon.title = "Mostrar / Ocultar contraseña";

    eyeIcon.onclick = () => {
        if (inputPassword.type === "password") {
            inputPassword.type = "text";
            eyeIcon.innerHTML = eyeClosed;
        } else {
            inputPassword.type = "password";
            eyeIcon.innerHTML = eyeOpen;
        }
    };

    inputWrapper.appendChild(lockIcon);
    inputWrapper.appendChild(inputPassword);
    inputWrapper.appendChild(eyeIcon);

    form_group.appendChild(inputWrapper);
    form_group.appendChild(submit);
    form_group.appendChild(inputMeta);

    return form_group;
}



// Exponer globalmente para compatibilidad
window.createSelects = createSelects;
window.validateProductionForm = validateProductionForm;
window.modifySelects = modifySelects;
window.disabledSelects = disabledSelects;
window.createInteractivePickerField = createInteractivePickerField;
window.getShiftPlaceholderHtml = getShiftPlaceholderHtml;
window.createInteractiveShiftTimeField = createInteractiveShiftTimeField;
window.createInputs = createInputs;
window.createInputsWithValue = createInputsWithValue;
window.createBtnSubmit_editMeta = createBtnSubmit_editMeta;
window.insertSelects = insertSelects;
window.createInputPassword = createInputPassword;
window.tryAutofillIncompleteMetaByDate = tryAutofillIncompleteMetaByDate;

export {
    createSelects,
    validateProductionForm,
    modifySelects,
    disabledSelects,
    createInteractivePickerField,
    getShiftPlaceholderHtml,
    createInteractiveShiftTimeField,
    createInputs,
    createInputsWithValue,
    createBtnSubmit_editMeta,
    insertSelects,
    createInputPassword
};
