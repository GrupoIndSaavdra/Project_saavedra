<script>
    window.isReadOnlyPriorities = @json($isReadOnly);
    window.prioritiesWOsData = @json($wosJsData);
    window.prioritiesHasActiveFilters = @json(!empty($startWeek) || !empty($endWeek) || !empty($otId));

    window.getPriorityExportSections = function() {
        if (window.prioritiesHasActiveFilters) {
            return null;
        }
        var table = document.getElementById('prioritiesTable');
        if (!table) {
            return ['current_future'];
        }
        var dividers = table.querySelectorAll('tbody tr.week-section-divider');
        if (!dividers.length) {
            return null;
        }
        var expanded = [];
        dividers.forEach(function(div) {
            if (div.getAttribute('data-expanded') === 'true') {
                var sec = div.getAttribute('data-section');
                if (sec) expanded.push(sec);
            }
        });
        return expanded.length > 0 ? expanded : ['current_future'];
    };

    window.syncPrioritiesPdfHref = function() {
        var link = document.getElementById('btnDownloadPrioritiesPdf');
        if (!link) return null;
        var baseUrl = link.getAttribute('data-base-url') || link.getAttribute('href');
        if (!baseUrl) return null;
        var url = new URL(baseUrl, window.location.origin);
        var sections = window.getPriorityExportSections();
        if (sections && sections.length > 0) {
            url.searchParams.set('sections', sections.join(','));
        } else {
            url.searchParams.delete('sections');
        }
        link.setAttribute('href', url.toString());
        return url.toString();
    };

    window.handlePrioritiesPdfClick = function(event, link) {
        var finalUrl = window.syncPrioritiesPdfHref();
        if (finalUrl && link) {
            link.setAttribute('href', finalUrl);
        }
        return true;
    };

    document.addEventListener('DOMContentLoaded', function() {
        window.syncPrioritiesPdfHref();
    });

    window.togglePrioritySection = function(sectionKey) {
        if (!sectionKey) return;
        var table = document.getElementById('prioritiesTable');
        if (!table) return;
        var divider = table.querySelector('tbody tr.week-section-divider[data-section="' + sectionKey + '"]');
        if (!divider) return;

        var isExpanded = divider.getAttribute('data-expanded') === 'true';
        var nextExpanded = !isExpanded;

        divider.setAttribute('data-expanded', nextExpanded ? 'true' : 'false');
        divider.setAttribute('aria-expanded', nextExpanded ? 'true' : 'false');
        divider.setAttribute('title', nextExpanded ? 'Clic para contraer sección' : 'Clic para desplegar sección');
        divider.classList.toggle('is-collapsed', !nextExpanded);

        table.querySelectorAll('tbody tr.pm-table-row[data-section="' + sectionKey + '"]').forEach(function(row) {
            row.classList.toggle('is-section-collapsed', !nextExpanded);
        });

        window.syncPrioritiesPdfHref();

        if (typeof window._syncPrioritySelectionState === 'function') {
            window._syncPrioritySelectionState();
        }
    };

    function _escapeHtmlAttr(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function _formatFundicionDateDisplay(isoVal) {
        if (!isoVal || typeof isoVal !== 'string') return '';
        var trimmed = isoVal.trim();
        if (!trimmed) return '';
        if (typeof window.formatDisplayDate === 'function') {
            var formatted = window.formatDisplayDate(trimmed);
            if (formatted) return formatted;
        }
        if (/^\d{4}-\d{2}-\d{2}$/.test(trimmed)) {
            var parts = trimmed.split('-');
            return parts[2] + '/' + parts[1] + '/' + parts[0];
        }
        if (/^\d{2}\/\d{2}\/\d{4}$/.test(trimmed)) {
            return trimmed;
        }
        return '';
    }

    function _buildFundicionDateBtnHtml(opts) {
        var formatted = _formatFundicionDateDisplay(opts.value || '');
        var hasDate = Boolean(formatted);
        var idAttr = opts.id ? `id="${_escapeHtmlAttr(opts.id)}"` : '';
        var classAttr = opts.inputClass ? `class="${_escapeHtmlAttr(opts.inputClass)}"` : '';
        var claseAttr = opts.claseId !== undefined && opts.claseId !== null ? `data-clase-id="${_escapeHtmlAttr(opts.claseId)}"` : '';
        var onchangeAttr = opts.onChange ? `onchange="${_escapeHtmlAttr(opts.onChange)}"` : '';
        var groupClass = 'gis-date-pick-group' + (opts.center ? ' gis-date-pick-group--center' : '');
        var btnClass = 'gis-date-pick-btn' + (opts.small ? ' gis-date-pick-btn-sm' : '') + (hasDate ? ' has-date' : '');
        var disabledAttr = opts.disabled ? 'disabled' : '';
        var modalTitleAttr = _escapeHtmlAttr(opts.modalTitle || 'Seleccionar Fecha');
        var clearDisplay = (hasDate && !opts.disabled) ? 'inline-flex' : 'none';

        return `
            <div class="${groupClass}">
                <input type="hidden" ${idAttr} ${classAttr} ${claseAttr} value="${_escapeHtmlAttr(opts.value || '')}" ${onchangeAttr}>
                <button type="button" class="${btnClass}" ${disabledAttr} data-modal-title="${modalTitleAttr}" onclick="window.openSwalDatePicker(this)">
                    <svg class="gis-date-pick-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    <span class="gis-date-pick-label">${formatted || 'Seleccionar fecha'}</span>
                </button>
                <button type="button" class="gis-date-clear-btn" title="Limpiar fecha" aria-label="Limpiar fecha" style="display: ${clearDisplay};" onclick="window.clearSwalDatePicker(this)">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>
        `;
    }

    window.openSwalDatePicker = function(btn) {
        if (!btn || btn.disabled) return;
        var group = btn.closest('.gis-date-pick-group');
        if (!group) return;
        var hiddenInput = group.querySelector('input[type="hidden"]');
        var labelSpan = btn.querySelector('.gis-date-pick-label');
        var clearBtn = group.querySelector('.gis-date-clear-btn');
        var title = btn.dataset.modalTitle || 'Seleccionar Fecha';

        if (typeof window.openModalCalendar === 'function' && hiddenInput) {
            window.openModalCalendar(hiddenInput, labelSpan, clearBtn, title);
        }
    };

    window.clearSwalDatePicker = function(clearBtn) {
        if (!clearBtn) return;
        var group = clearBtn.closest('.gis-date-pick-group');
        if (!group) return;
        var hiddenInput = group.querySelector('input[type="hidden"]');
        if (!hiddenInput) return;

        hiddenInput.value = '';
        window.syncSwalDateButtonUI(hiddenInput);
        hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
    };

    window.syncSwalDateButtonUI = function(hiddenInput) {
        if (!hiddenInput) return;
        var group = hiddenInput.closest('.gis-date-pick-group');
        if (!group) return;
        var btn = group.querySelector('.gis-date-pick-btn');
        var labelSpan = btn ? btn.querySelector('.gis-date-pick-label') : null;
        var clearBtn = group.querySelector('.gis-date-clear-btn');
        var formatted = _formatFundicionDateDisplay(hiddenInput.value || '');

        if (labelSpan) {
            labelSpan.textContent = formatted || 'Seleccionar fecha';
            labelSpan.style.color = '';
            labelSpan.style.fontWeight = '';
        }
        if (btn) {
            btn.classList.toggle('has-date', Boolean(formatted));
        }
        if (clearBtn) {
            clearBtn.style.display = (formatted && !(btn && btn.disabled)) ? 'inline-flex' : 'none';
        }
    };

    window.openFundicionModal = function(otId) {
        if (typeof Swal === 'undefined') {
            alert("No se pudo cargar el componente visual. Por favor, revisa tu conexión a internet.");
            return;
        }

        var woData = window.prioritiesWOsData ? window.prioritiesWOsData[otId] : null;
        if (!woData) return;

        if (woData.hasCastingPfc) {
            Swal.fire({
                icon: 'warning',
                title: '<div style="text-align: center !important; width: 100%;">Acción no permitida</div>',
                html: '<style>.gis-center-alert { text-align: center !important; display: block; width: 100%; }</style><div class="gis-center-alert">Esta OT ya tiene una pre-orden de casting generada, por lo que la fecha de fundición ya no puede ser modificada.</div>',
                confirmButtonText: 'OK',
                confirmButtonColor: '#033966'
            });
            return;
        }

        var clases = woData.clases || [];
        if (clases.length === 0) {
            var currentVal = woData.fecha_entrega_fundicion || '';
            var singleDateBtnHtml = _buildFundicionDateBtnHtml({
                id: 'swal-single-fundicion-date',
                value: currentVal,
                disabled: false,
                small: false,
                modalTitle: 'Fecha Entrega Proveedor Fundición',
                onChange: 'window.syncSwalDateButtonUI(this)'
            });
            Swal.fire({
                title: 'Fecha Entrega Proveedor Fundición',
                html: `<div style="text-align: left;"><strong>OT ${otId}</strong> - ${woData.moldura || ''}<br><br><label style="font-size: 0.72rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 8px;">Fecha de entrega</label>${singleDateBtnHtml}</div>`,
                width: '460px',
                showCancelButton: true,
                confirmButtonText: 'Guardar Fecha',
                cancelButtonText: 'Cancelar',
                customClass: {
                    popup: 'gis-date-modal-popup',
                    title: 'gis-date-modal-title',
                    confirmButton: 'gis-swal-confirm',
                    cancelButton: 'gis-swal-cancel'
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    var val = document.getElementById('swal-single-fundicion-date')?.value || '';
                    _doAutosave(otId, 'fecha_entrega_fundicion', val, document.body);
                    setTimeout(function() {
                        window.location.reload();
                    }, 600);
                }
            });
            return;
        }

        var firstDate = clases[0].fecha_entrega_fundicion || '';
        var allSame = clases.every(function(c) {
            return (c.fecha_entrega_fundicion || '') === firstDate;
        });
        var masterDate = allSame ? firstDate : (firstDate || woData.fecha_entrega_fundicion || '');

        var rowsHtml = '';
        clases.forEach(function(c, index) {
            var cDate = c.fecha_entrega_fundicion || '';
            var classBtnHtml = _buildFundicionDateBtnHtml({
                inputClass: 'swal-class-date-input',
                claseId: c.id,
                value: cDate,
                disabled: allSame,
                small: true,
                center: true,
                modalTitle: 'Fecha Fundición - ' + (c.nombre || ''),
                onChange: 'window.syncSwalDateButtonUI(this)'
            });
            rowsHtml += `
                    <tr>
                        <td style="font-weight: 700;">${index + 1}</td>
                        <td style="font-weight: 700; text-align: left;">${c.nombre}</td>
                        <td style="font-weight: 700;">${c.pedido}</td>
                        <td>
                            ${classBtnHtml}
                        </td>
                    </tr>
                `;
        });

        var masterDateBtnHtml = _buildFundicionDateBtnHtml({
            id: 'swal-master-date',
            value: masterDate,
            disabled: false,
            small: false,
            modalTitle: 'Fecha General de Fundición',
            onChange: 'window.syncSwalDateButtonUI(this); window.applyMasterDateToAllClasses(this.value);'
        });

        var modalHtml = `
                <div class="gis-date-modal-info-card">
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">OT</span>
                        <span class="gis-date-modal-info-val" style="color: #033966;">#${woData.id}</span>
                    </div>
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">Cliente</span>
                        <span class="gis-date-modal-info-val">${woData.cliente}</span>
                    </div>
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">Producto / Moldura</span>
                        <span class="gis-date-modal-info-val">${woData.moldura}</span>
                    </div>
                </div>

                <div class="gis-date-modal-mode-box">
                    <div style="font-size: 0.72rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px; margin-bottom: 8px;">Asignación de Fechas</div>
                    <div style="display: flex; gap: 24px; align-items: center;">
                        <label>
                            <input type="radio" name="swal_date_mode" value="same" ${allSame ? 'checked' : ''} onchange="window.toggleSwalDateMode('same')">
                            Misma fecha para todas las clases
                        </label>
                        <label>
                            <input type="radio" name="swal_date_mode" value="diff" ${!allSame ? 'checked' : ''} onchange="window.toggleSwalDateMode('diff')">
                            Fechas diferentes por clase
                        </label>
                    </div>
                </div>

                <div id="swal-master-date-container" style="margin-bottom: 16px; text-align: left; ${allSame ? '' : 'display: none;'}">
                    <label style="font-size: 0.72rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 6px;">Fecha General (Aplica a todas las clases)</label>
                    ${masterDateBtnHtml}
                </div>

                <div class="gis-date-modal-table-wrap">
                    <table class="gis-date-modal-table">
                        <thead>
                            <tr>
                                <th style="width: 48px;">Nº</th>
                                <th style="text-align: left;">Clase</th>
                                <th style="width: 72px;">Cant.</th>
                                <th style="width: 230px;">Fecha Entrega Fundición</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rowsHtml}
                        </tbody>
                    </table>
                </div>
            `;

        Swal.fire({
            title: 'Fecha Entrega Proveedor Fundición',
            html: modalHtml,
            width: '740px',
            showCancelButton: true,
            confirmButtonText: 'Guardar Fechas',
            cancelButtonText: 'Cancelar',
            customClass: {
                popup: 'gis-date-modal-popup',
                title: 'gis-date-modal-title',
                confirmButton: 'gis-swal-confirm',
                cancelButton: 'gis-swal-cancel'
            },
            allowOutsideClick: false
        }).then(function(result) {
            if (result.isConfirmed) {
                var mode = document.querySelector('input[name="swal_date_mode"]:checked')?.value || 'same';
                var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

                if (mode === 'same') {
                    var val = document.getElementById('swal-master-date')?.value || '';
                    fetch("{{ route('master.priorities.autosave') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            ot_id: otId,
                            field: 'fecha_entrega_fundicion',
                            value: val,
                            apply_to_all: true
                        })
                    }).then(function(r) {
                        return r.json();
                    }).then(function(d) {
                        if (d.success) {
                            window.location.reload();
                        }
                    });
                } else {
                    var batch = [];
                    document.querySelectorAll('.swal-class-date-input').forEach(function(inp) {
                        var cId = inp.dataset.claseId;
                        batch.push({
                            clase_id: cId,
                            fecha: inp.value
                        });
                    });
                    fetch("{{ route('master.priorities.autosave') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            ot_id: otId,
                            field: 'fecha_entrega_fundicion',
                            batch_dates: batch
                        })
                    }).then(function(r) {
                        return r.json();
                    }).then(function(d) {
                        if (d.success) {
                            window.location.reload();
                        }
                    });
                }
            }
        });
    };

    window.toggleSwalDateMode = function(mode) {
        var masterContainer = document.getElementById('swal-master-date-container');
        if (masterContainer) {
            masterContainer.style.display = mode === 'same' ? 'block' : 'none';
        }
        var isSame = mode === 'same';
        document.querySelectorAll('.swal-class-date-input').forEach(function(inp) {
            var group = inp.closest('.gis-date-pick-group');
            var btn = group ? group.querySelector('.gis-date-pick-btn') : null;
            if (btn) {
                btn.disabled = isSame;
            }
            window.syncSwalDateButtonUI(inp);
        });
        if (isSame) {
            var masterVal = document.getElementById('swal-master-date')?.value || '';
            window.applyMasterDateToAllClasses(masterVal);
        }
    };

    window.applyMasterDateToAllClasses = function(val) {
        document.querySelectorAll('.swal-class-date-input').forEach(function(inp) {
            inp.value = val;
            window.syncSwalDateButtonUI(inp);
        });
    };

    const FOUNDRY_PROVIDERS_LIST = [
        "SS Metal Foundry, S. de R. L. de C. V.",
        "SOCIEDAD COOPERATIVA DE PRODUCCIÓN JACARANDAS",
        "EXTERNO",
        "Sin proveedor actual"
    ];

    window.openSupplierModal = function(otId) {
        if (typeof Swal === 'undefined') {
            alert("No se pudo cargar el componente visual. Por favor, revisa tu conexión a internet.");
            return;
        }

        var woData = window.prioritiesWOsData ? window.prioritiesWOsData[otId] : null;
        if (!woData) return;

        if (woData.hasCastingPfc) {
            Swal.fire({
                icon: 'warning',
                title: '<div style="text-align: center !important; width: 100%;">Acción no permitida</div>',
                html: '<style>.gis-center-alert { text-align: center !important; display: block; width: 100%; }</style><div class="gis-center-alert">Esta OT ya tiene una pre-orden de casting generada, por lo que el proveedor de fundición ya no puede ser modificado.</div>',
                confirmButtonText: 'OK',
                confirmButtonColor: '#033966'
            });
            return;
        }

        var clases = woData.clases || [];
        var currentSupplier = woData.proveedor_material || '';

        function buildSupplierOptions(selectedVal) {
            var opts = `<option value="">-- Seleccione Proveedor --</option>`;
            FOUNDRY_PROVIDERS_LIST.forEach(function(p) {
                var sel = (selectedVal === p) ? 'selected' : '';
                opts += `<option value="${p}" ${sel}>${p}</option>`;
            });
            if (selectedVal && !FOUNDRY_PROVIDERS_LIST.includes(selectedVal)) {
                opts += `<option value="${selectedVal}" selected>${selectedVal}</option>`;
            }
            return opts;
        }

        if (clases.length <= 1) {
            var singleSupplier = (clases.length === 1 && clases[0].proveedor) ? clases[0].proveedor :
                currentSupplier;
            var selectHtml = `<select id="swal-single-supplier" class="gis-date-input-clean" style="width: 100%; box-sizing: border-box;">
                    ${buildSupplierOptions(singleSupplier)}
                </select>`;

            Swal.fire({
                title: 'Proveedor de Fundición',
                html: `<strong>OT ${otId}</strong> - ${woData.moldura || ''}<br><br>Selecciona el proveedor:<br><br>${selectHtml}`,
                width: '420px',
                showCancelButton: true,
                confirmButtonText: 'Guardar Proveedor',
                cancelButtonText: 'Cancelar',
                customClass: {
                    popup: 'gis-date-modal-popup',
                    title: 'gis-date-modal-title',
                    confirmButton: 'gis-swal-confirm',
                    cancelButton: 'gis-swal-cancel'
                }
            }).then(function(result) {
                if (result.isConfirmed) {
                    var val = document.getElementById('swal-single-supplier')?.value || '';
                    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute(
                        'content');

                    fetch("{{ route('master.priorities.autosave') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            ot_id: otId,
                            field: 'proveedor',
                            value: val,
                            apply_to_all: true
                        })
                    }).then(function(r) {
                        return r.json();
                    }).then(function(d) {
                        if (d.success) {
                            window.location.reload();
                        }
                    });
                }
            });
            return;
        }

        var firstProv = clases[0].proveedor || '';
        var allSame = clases.every(function(c) {
            return (c.proveedor || '') === firstProv;
        });
        var masterProv = allSame ? firstProv : (firstProv || woData.proveedor_material || '');

        var rowsHtml = '';
        clases.forEach(function(c, index) {
            var cProv = c.proveedor || '';
            rowsHtml += `
                    <tr>
                        <td style="font-weight: 700;">${index + 1}</td>
                        <td style="font-weight: 700; text-align: left;">${c.nombre}</td>
                        <td style="font-weight: 700;">${c.pedido}</td>
                        <td>
                            <select class="swal-class-supplier-select gis-date-input-clean" data-clase-id="${c.id}" style="width: 100%; box-sizing: border-box; ${allSame ? 'opacity: 0.5; cursor: not-allowed;' : ''}" ${allSame ? 'disabled' : ''}>
                                ${buildSupplierOptions(cProv)}
                            </select>
                        </td>
                    </tr>
                `;
        });

        var modalHtml = `
                <div class="gis-date-modal-info-card">
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">OT</span>
                        <span class="gis-date-modal-info-val" style="color: #033966;">#${woData.id}</span>
                    </div>
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">Cliente</span>
                        <span class="gis-date-modal-info-val">${woData.cliente}</span>
                    </div>
                    <div class="gis-date-modal-info-item">
                        <span class="gis-date-modal-info-label">Producto / Moldura</span>
                        <span class="gis-date-modal-info-val">${woData.moldura}</span>
                    </div>
                </div>

                <div class="gis-date-modal-mode-box">
                    <div style="font-size: 0.72rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px; margin-bottom: 8px;">Asignación de Proveedor</div>
                    <div style="display: flex; gap: 24px; align-items: center;">
                        <label>
                            <input type="radio" name="swal_supplier_mode" value="same" ${allSame ? 'checked' : ''} onchange="window.toggleSwalSupplierMode('same')">
                            Mismo proveedor para todas las clases
                        </label>
                        <label>
                            <input type="radio" name="swal_supplier_mode" value="diff" ${!allSame ? 'checked' : ''} onchange="window.toggleSwalSupplierMode('diff')">
                            Proveedores diferentes por clase
                        </label>
                    </div>
                </div>

                <div id="swal-master-supplier-container" style="margin-bottom: 16px; text-align: left; ${allSame ? '' : 'display: none;'}">
                    <label style="font-size: 0.72rem; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 6px;">Proveedor General (Aplica a todas las clases)</label>
                    <select id="swal-master-supplier" class="gis-date-input-clean" style="width: 100%; box-sizing: border-box;" onchange="window.applyMasterSupplierToAllClasses(this.value)">
                        ${buildSupplierOptions(masterProv)}
                    </select>
                </div>

                <div class="gis-date-modal-table-wrap">
                    <table class="gis-date-modal-table">
                        <thead>
                            <tr>
                                <th style="width: 45px;">Nº</th>
                                <th style="text-align: left;">Clase</th>
                                <th style="width: 60px;">Cant.</th>
                                <th style="width: 250px;">Proveedor de Fundición</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${rowsHtml}
                        </tbody>
                    </table>
                </div>
            `;

        Swal.fire({
            title: 'Proveedor de Fundición',
            html: modalHtml,
            width: '740px',
            showCancelButton: true,
            confirmButtonText: 'Guardar Proveedor',
            cancelButtonText: 'Cancelar',
            customClass: {
                popup: 'gis-date-modal-popup',
                title: 'gis-date-modal-title',
                confirmButton: 'gis-swal-confirm',
                cancelButton: 'gis-swal-cancel'
            },
            allowOutsideClick: false
        }).then(function(result) {
            if (result.isConfirmed) {
                var mode = document.querySelector('input[name="swal_supplier_mode"]:checked')?.value ||
                    'same';
                var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

                if (mode === 'same') {
                    var val = document.getElementById('swal-master-supplier')?.value || '';
                    fetch("{{ route('master.priorities.autosave') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            ot_id: otId,
                            field: 'proveedor',
                            value: val,
                            apply_to_all: true
                        })
                    }).then(function(r) {
                        return r.json();
                    }).then(function(d) {
                        if (d.success) {
                            window.location.reload();
                        }
                    });
                } else {
                    var batch = [];
                    document.querySelectorAll('.swal-class-supplier-select').forEach(function(inp) {
                        var cId = inp.dataset.claseId;
                        batch.push({
                            clase_id: cId,
                            proveedor: inp.value
                        });
                    });
                    fetch("{{ route('master.priorities.autosave') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: JSON.stringify({
                            ot_id: otId,
                            field: 'proveedor',
                            batch_suppliers: batch
                        })
                    }).then(function(r) {
                        return r.json();
                    }).then(function(d) {
                        if (d.success) {
                            window.location.reload();
                        }
                    });
                }
            }
        });
    };

    window.toggleSwalSupplierMode = function(mode) {
        var masterContainer = document.getElementById('swal-master-supplier-container');
        if (masterContainer) {
            masterContainer.style.display = mode === 'same' ? 'block' : 'none';
        }
        var isSame = mode === 'same';
        document.querySelectorAll('.swal-class-supplier-select').forEach(function(inp) {
            inp.disabled = isSame;
            if (isSame) {
                inp.style.opacity = '0.5';
                inp.style.cursor = 'not-allowed';
            } else {
                inp.style.opacity = '1';
                inp.style.cursor = 'pointer';
            }
        });
        if (isSame) {
            var masterVal = document.getElementById('swal-master-supplier')?.value || '';
            window.applyMasterSupplierToAllClasses(masterVal);
        }
    };

    window.applyMasterSupplierToAllClasses = function(val) {
        document.querySelectorAll('.swal-class-supplier-select').forEach(function(inp) {
            inp.value = val;
        });
    };
</script>

<!-- Menú Contextual para Liberar Piezas -->

<script>
    document.addEventListener('focusin', function(e) {
        if (e.target && e.target.getAttribute('contenteditable') === 'true') {
            if (e.target.querySelector('.empty-editable-ph')) {
                e.target.innerText = '';
            }
        }
    });

    function autosaveField(otId, fieldName, element) {
        var value = element.innerText.trim();
        if (value === '' || value === '-') {
            element.innerHTML =
                '<span class="empty-editable-ph" style="color: #94a3b8; font-size: 0.85em; display: inline-flex; align-items: center; justify-content: center; gap: 3px;" title="Hacer clic para editar"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>-</span>';
            value = '';
        }
        _doAutosave(otId, fieldName, value, element);
    }

    function openDatePicker(td) {
        var input = td.querySelector('input[type="date"]');
        if (input) {
            var onchangeStr = input.getAttribute('onchange') || '';
            if (onchangeStr.includes('fecha_entrega_fundicion')) {
                var tr = td.closest('tr');
                var otId = tr ? tr.getAttribute('data-ot-id') : null;
                var woData = window.prioritiesWOsData && otId ? window.prioritiesWOsData[otId] : null;
                if (woData && woData.hasCastingPfc) {
                    Swal.fire('Acción no permitida',
                        'Esta OT ya tiene una pre-orden de casting generada, por lo que la fecha de fundición ya no puede ser modificada.',
                        'warning');
                    return;
                }
            }

            if (typeof window.openModalCalendar === 'function') {
                var title = onchangeStr.includes('fecha_entrega_fundicion') ? 'Seleccionar Fecha de Fundición' : 'Seleccionar Fecha de Entrega';
                window.openModalCalendar(input, td.querySelector('.date-display'), null, title);
            } else {
                try {
                    input.showPicker();
                } catch (e) {
                    input.focus();
                }
            }
        }
    }

    function handleDateChange(input, otId, fieldName, claseId) {
        var value = input.value;
        var td = input.parentElement;
        var span = td.querySelector('.date-display');

        // Update display text immediately
        if (value) {
            var parts = value.split('-');
            span.innerText = parts[2] + '/' + parts[1] + '/' + parts[0];
        } else {
            span.innerHTML =
                '<span class="empty-date-icon-wrap" title="Hacer clic para asignar fecha"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="empty-date-svg" style="vertical-align: middle; opacity: 0.65;"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg></span>';
        }

        _doAutosave(otId, fieldName, value, td, claseId);
    }

    function _doAutosave(otId, fieldName, value, feedbackElement, claseId) {
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

        if (!csrfToken) {
            console.error("CSRF token not found.");
            return;
        }

        // Add a visual indicator of saving (border outline)
        feedbackElement.style.outline = "2px solid #0d6efd";
        feedbackElement.style.outlineOffset = "-2px";

        var payload = {
            ot_id: otId,
            field: fieldName,
            value: value
        };
        if (claseId) {
            payload.clase_id = claseId;
        }

        fetch("{{ route('master.priorities.autosave') }}", {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify(payload)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Success indicator (green)
                    feedbackElement.style.outline = "2px solid #198754";
                    setTimeout(() => {
                        feedbackElement.style.outline = "none";
                    }, 1000);
                } else {
                    // Error indicator (red)
                    feedbackElement.style.outline = "2px solid #dc3545";
                    console.error(data.message);
                }
            })
            .catch(error => {
                feedbackElement.style.outline = "2px solid #dc3545";
                console.error("Error al guardar:", error);
            });
    }

    // ══════════════════════════════════════════════════════════════
    // CONTROL DEL MENÚ DE ACCIONES Y MODO SELECCIÓN MÚLTIPLE (DESACTIVAR)
    // ══════════════════════════════════════════════════════════════
    window.toggleActionsDropdown = function(e) {
        if (e) {
            e.preventDefault();
            e.stopPropagation();
        }
        var actionsContainer = document.getElementById('actionsDropdownContainer');
        var btnActionsTrigger = document.getElementById('btnActionsTrigger');
        if (!actionsContainer) return;

        var isOpen = actionsContainer.classList.contains('is-open');
        if (isOpen) {
            actionsContainer.classList.remove('is-open');
            if (btnActionsTrigger) btnActionsTrigger.setAttribute('aria-expanded', 'false');
        } else {
            actionsContainer.classList.add('is-open');
            if (btnActionsTrigger) btnActionsTrigger.setAttribute('aria-expanded', 'true');
        }
    };

    // Cerrar menú al hacer clic fuera
    document.addEventListener('click', function(e) {
        var actionsContainer = document.getElementById('actionsDropdownContainer');
        var btnActionsTrigger = document.getElementById('btnActionsTrigger');
        if (actionsContainer && !actionsContainer.contains(e.target)) {
            actionsContainer.classList.remove('is-open');
            if (btnActionsTrigger) btnActionsTrigger.setAttribute('aria-expanded', 'false');
        }
    });

    function initWhenReady(fn) {
        if (document.readyState === 'complete' || document.readyState === 'interactive') {
            setTimeout(fn, 1);
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    initWhenReady(function() {
        var actionsContainer = document.getElementById('actionsDropdownContainer');
        var btnActionsTrigger = document.getElementById('btnActionsTrigger');
        var btnStartDeactivateMode = document.getElementById('btnStartDeactivateMode');
        var selectionControls = document.getElementById('selectionModeControls');
        var btnCancelSelection = document.getElementById('btnCancelSelection');
        var btnConfirmDeactivate = document.getElementById('btnConfirmDeactivate');
        var selectedCountText = document.getElementById('selectedCountText');
        var selectAllCheckbox = document.getElementById('selectAllCheckbox');
        var prioritiesTable = document.getElementById('prioritiesTable');

        window.startDeactivateMode = function() {
            if (actionsContainer) {
                actionsContainer.classList.remove('is-open');
                actionsContainer.style.display = 'none';
            }
            if (selectionControls) selectionControls.style.display = 'flex';
            if (prioritiesTable) prioritiesTable.classList.add('is-selection-mode');
            updateSelectionState();
        };

        window.cancelSelectionMode = function() {
            if (selectionControls) selectionControls.style.display = 'none';
            if (actionsContainer) actionsContainer.style.display = 'inline-block';
            if (prioritiesTable) prioritiesTable.classList.remove('is-selection-mode');

            // Desmarcar todos los checkboxes y clases
            document.querySelectorAll('.ot-select-checkbox').forEach(function(cb) {
                cb.checked = false;
                var tr = cb.closest('tr');
                if (tr) tr.classList.remove('row-selected-deactivate');
            });
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
            updateSelectionState();
        };

        // Modo Selección Múltiple
        function updateSelectionState() {
            var checkedBoxes = document.querySelectorAll('.ot-select-checkbox:checked');
            var visibleBoxes = document.querySelectorAll('tr.pm-table-row:not(.is-section-collapsed) .ot-select-checkbox');
            var checkedVisibleBoxes = document.querySelectorAll('tr.pm-table-row:not(.is-section-collapsed) .ot-select-checkbox:checked');
            var count = checkedBoxes.length;

            if (selectedCountText) {
                selectedCountText.textContent = count === 1 ? '1 OT seleccionada' : count + ' OTs seleccionadas';
            }

            if (btnConfirmDeactivate) {
                btnConfirmDeactivate.disabled = (count === 0);
            }

            if (selectAllCheckbox) {
                if (visibleBoxes.length > 0) {
                    selectAllCheckbox.checked = (checkedVisibleBoxes.length === visibleBoxes.length);
                    selectAllCheckbox.indeterminate = (checkedVisibleBoxes.length > 0 && checkedVisibleBoxes.length < visibleBoxes.length);
                } else {
                    selectAllCheckbox.checked = false;
                    selectAllCheckbox.indeterminate = false;
                }
            }
        }
        window._syncPrioritySelectionState = updateSelectionState;

        // Iniciar modo desactivar
        if (btnStartDeactivateMode) {
            btnStartDeactivateMode.addEventListener('click', window.startDeactivateMode);
        }

        // Cancelar modo selección
        if (btnCancelSelection) {
            btnCancelSelection.addEventListener('click', window.cancelSelectionMode);
        }

        // Toggle individual checkbox y clic en la fila
        if (prioritiesTable) {
            prioritiesTable.addEventListener('change', function(e) {
                if (e.target && e.target.classList.contains('ot-select-checkbox')) {
                    var tr = e.target.closest('tr');
                    if (tr) {
                        if (e.target.checked) {
                            tr.classList.add('row-selected-deactivate');
                        } else {
                            tr.classList.remove('row-selected-deactivate');
                        }
                    }
                    updateSelectionState();
                }
            });

            // Permitir seleccionar haciendo clic en la celda del checkbox
            prioritiesTable.addEventListener('click', function(e) {
                if (!prioritiesTable.classList.contains('is-selection-mode')) return;
                var td = e.target.closest('td.col-select');
                if (td && e.target.tagName !== 'INPUT') {
                    var cb = td.querySelector('.ot-select-checkbox');
                    if (cb) {
                        cb.checked = !cb.checked;
                        cb.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }
            });
        }

        // Seleccionar / Deseleccionar todas las visibles
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                var isChecked = this.checked;
                document.querySelectorAll('tr.pm-table-row:not(.is-section-collapsed) .ot-select-checkbox').forEach(function(cb) {
                    cb.checked = isChecked;
                    var tr = cb.closest('tr');
                    if (tr) {
                        if (isChecked) {
                            tr.classList.add('row-selected-deactivate');
                        } else {
                            tr.classList.remove('row-selected-deactivate');
                        }
                    }
                });
                updateSelectionState();
            });
        }

        // Confirmar desactivación
        if (btnConfirmDeactivate) {
            btnConfirmDeactivate.addEventListener('click', function() {
                var checkedBoxes = Array.from(document.querySelectorAll('.ot-select-checkbox:checked'));
                if (checkedBoxes.length === 0) return;

                var selectedOts = checkedBoxes.map(function(cb) {
                    return {
                        id: cb.dataset.otId,
                        label: cb.dataset.otLabel || ('OT ' + cb.dataset.otId)
                    };
                });

                var listHtml = '<ul style="text-align: left; max-height: 150px; overflow-y: auto; padding-left: 20px; margin: 10px 0; font-size: 0.9rem; color: #1e293b;">';
                selectedOts.forEach(function(ot) {
                    listHtml += '<li style="margin-bottom: 4px;"><strong>' + ot.label + '</strong></li>';
                });
                listHtml += '</ul>';

                Swal.fire({
                    title: (selectedOts.length === 1 ? '¿Desactivar orden de trabajo?' : '¿Desactivar órdenes de trabajo?'),
                    html: `
                        <div style="text-align: left; font-size: 0.92rem; line-height: 1.5; color: #334155;">
                            <div style="background-color: #fef2f2; border: 1.5px solid #ef4444; border-radius: 8px; padding: 12px; margin-bottom: 12px;">
                                <p style="margin: 0; color: #991b1b; font-weight: 700; font-size: 0.95rem;">
                                    Suspensión de operaciones activas
                                </p>
                                <p style="margin: 6px 0 0 0; color: #b91c1c; font-size: 0.85rem;">
                                    Las órdenes y sus procesos asociados se ocultarán de todas las áreas operativas (Prioridades, Progreso, Maquinado). Solo podrán consultarse o reactivarse desde la vista de OTs Desactivadas.
                                </p>
                            </div>
                            <p style="font-weight: 600; color: #475569; margin-bottom: 4px;">Órdenes de Trabajo a desactivar:</p>
                            ${listHtml}
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: 'Desactivar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#64748b',
                    reverseButtons: true,
                    focusCancel: true,
                    customClass: { popup: 'swal2-gis-popup' }
                }).then(function(result) {
                    if (result.isConfirmed) {
                        Swal.fire({
                            title: 'Desactivando OTs...',
                            html: 'Actualizando el estado en la base de datos...',
                            allowOutsideClick: false,
                            didOpen: function() {
                                Swal.showLoading();
                            }
                        });

                        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                        var otIds = selectedOts.map(function(item) { return item.id; });

                        fetch("{{ route('master.priorities.deactivate') }}", {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest'
                            },
                            body: JSON.stringify({ ot_ids: otIds })
                        })
                        .then(function(res) { return res.json(); })
                        .then(function(data) {
                            if (data && data.success) {
                                Swal.fire({
                                    icon: 'success',
                                    title: '¡OTs Desactivadas!',
                                    text: data.message,
                                    timer: 1800,
                                    showConfirmButton: false
                                }).then(function() {
                                    window.location.reload();
                                });
                            } else {
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: data.message || 'No fue posible desactivar las OTs seleccionadas.'
                                });
                            }
                        })
                        .catch(function(err) {
                            console.error("Error al desactivar:", err);
                            Swal.fire({
                                icon: 'error',
                                title: 'Error de Red',
                                text: 'Ocurrió un error al procesar la solicitud con el servidor.'
                            });
                        });
                    }
                });
            });
        }
    });

    // ══════════════════════════════════════════════════════════════
    // DRAG AND DROP EN LA TABLA DE PRIORIDADES CON SELECCIÓN DE SEMANA
    // ══════════════════════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', function() {
        if (window.isReadOnlyPriorities) {
            // Modo solo lectura: inhabilitar drag & drop, autosaves y selectores
            window.openDatePicker = function() {};
            window.openFundicionModal = function() {};
            window.openSupplierModal = function() {};
            window.autosaveField = function() {};
            window.handleDateChange = function() {};
            return;
        }

        var tableBody = document.querySelector('#prioritiesTable tbody');
        if (!tableBody) return;

        var draggedRow = null;
        var originalNextSibling = null;
        var originalParent = null;
        var isSavingPriorities = false;
        var savePrioritiesPending = false;

        // Auto-scroll durante el arrastre
        var autoScrollSpeed = 0;
        var autoScrollInterval = null;

        document.addEventListener('dragover', function(e) {
            if (!draggedRow) return;

            var container = document.querySelector('.excel-table-container');
            if (!container) return;

            var rect = container.getBoundingClientRect();
            var edgeSize = 100; // Píxeles desde el borde del contenedor

            if (e.clientY < rect.top + edgeSize) {
                autoScrollSpeed = -15; // Hacia arriba
            } else if (e.clientY > rect.bottom - edgeSize) {
                autoScrollSpeed = 15; // Hacia abajo
            } else {
                autoScrollSpeed = 0;
            }

            if (autoScrollSpeed !== 0 && !autoScrollInterval) {
                autoScrollInterval = setInterval(function() {
                    container.scrollTop += autoScrollSpeed;
                }, 20);
            } else if (autoScrollSpeed === 0 && autoScrollInterval) {
                clearInterval(autoScrollInterval);
                autoScrollInterval = null;
            }
        });

        document.addEventListener('dragend', function() {
            if (autoScrollInterval) {
                clearInterval(autoScrollInterval);
                autoScrollInterval = null;
            }
        });

        var premiumPastels = [
            '#d4f0f0', '#ffdfd3', '#e2f0cb', '#f3e5f5', '#ffebd2',
            '#d6e4ff', '#ffe5e5', '#e8f4d9', '#f0e6ff', '#fff2cc',
            '#d9f0f9', '#fbe4e4', '#e0f7fa', '#f5f5dc', '#e6e6fa',
            '#ffefd5', '#e0e8f5', '#f0fff0', '#fff0f5', '#fdf5e6'
        ];

        function getJsPastelColor(weekStr) {
            var weekNum = parseInt(String(weekStr).replace(/[^0-9]/g, ''), 10) || 0;
            var index = weekNum % premiumPastels.length;
            return premiumPastels[index];
        }

        function initRowDrag(row) {
            var handle = row.querySelector('.table-drag-handle');
            if (!handle) return;

            handle.addEventListener('mousedown', function() {
                row.draggable = true;
            });
            handle.addEventListener('touchstart', function() {
                row.draggable = true;
            }, {
                passive: true
            });

            row.addEventListener('dragstart', function(e) {
                draggedRow = row;
                originalNextSibling = row.nextSibling;
                originalParent = row.parentNode;
                row.classList.add('is-row-dragging');
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', row.dataset.otId || '');
            });

            row.addEventListener('dragover', function(e) {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';

                if (!draggedRow || draggedRow === row) return;

                var rect = row.getBoundingClientRect();
                var isBottom = e.clientY > (rect.top + rect.height / 2);

                if (isBottom) {
                    row.classList.remove('drag-over-top');
                    row.classList.add('drag-over-bottom');
                } else {
                    row.classList.remove('drag-over-bottom');
                    row.classList.add('drag-over-top');
                }
            });

            row.addEventListener('dragleave', function(e) {
                var rect = row.getBoundingClientRect();
                if (
                    e.clientX < rect.left ||
                    e.clientX >= rect.right ||
                    e.clientY < rect.top ||
                    e.clientY >= rect.bottom
                ) {
                    row.classList.remove('drag-over-top', 'drag-over-bottom');
                }
            });

            row.addEventListener('drop', function(e) {
                e.preventDefault();
                e.stopPropagation();

                row.classList.remove('drag-over-top', 'drag-over-bottom');
                if (!draggedRow || draggedRow === row) return;

                var activeDragRow = draggedRow;
                var otId = activeDragRow.dataset.otId;
                var semanaCell = activeDragRow.querySelector('.cell-semana');

                var rect = row.getBoundingClientRect();
                var isBottom = e.clientY > (rect.top + rect.height / 2);

                if (isBottom) {
                    row.parentNode.insertBefore(activeDragRow, row.nextSibling);
                } else {
                    row.parentNode.insertBefore(activeDragRow, row);
                }

                renumberRows();

                function getPrevDataRow(el) {
                    var cur = el ? el.previousElementSibling : null;
                    while (cur && !cur.classList.contains('pm-table-row')) {
                        cur = cur.previousElementSibling;
                    }
                    return cur;
                }

                function getNextDataRow(el) {
                    var cur = el ? el.nextElementSibling : null;
                    while (cur && !cur.classList.contains('pm-table-row')) {
                        cur = cur.nextElementSibling;
                    }
                    return cur;
                }

                var prevRow = getPrevDataRow(activeDragRow);
                var nextRow = getNextDataRow(activeDragRow);

                var wPrev = extractWeekInfo(prevRow);
                var wNext = extractWeekInfo(nextRow);
                var currentInfo = extractWeekInfo(activeDragRow);

                var sameTargetInfo = (wPrev && wNext && wPrev.code === wNext.code) ? wPrev : null;

                // Si se movió estrictamente DENTRO de su misma semana+año (los vecinos pertenecen a su misma semana original)
                if (sameTargetInfo && currentInfo && sameTargetInfo.code === currentInfo.code) {
                    renderWeekCell(semanaCell, currentInfo);
                    applyRowBg(activeDragRow, currentInfo.code);
                    autoSaveTablePriorities(otId, currentInfo.code);
                    return;
                }

                var targetInfo = sameTargetInfo || wNext || wPrev || currentInfo || {
                    year: activeCurrentYear,
                    week: currentCalendarWeek,
                    code: formatWeekCode(activeCurrentYear, currentCalendarWeek),
                    key: activeCurrentYear * 100 + currentCalendarWeek
                };

                openWeekAssignmentModal({
                    row: activeDragRow,
                    otId: otId,
                    currentInfo: currentInfo,
                    targetInfo: targetInfo,
                    highlightCodes: [
                        currentInfo ? currentInfo.code : null,
                        targetInfo ? targetInfo.code : null,
                        wPrev ? wPrev.code : null,
                        wNext ? wNext.code : null
                    ].filter(Boolean),
                    onConfirm: function(selectedInfo) {
                        applyWeekMoveResult(activeDragRow, otId, selectedInfo);
                    },
                    onCancel: function() {
                        if (originalNextSibling) {
                            originalParent.insertBefore(activeDragRow, originalNextSibling);
                        } else {
                            originalParent.appendChild(activeDragRow);
                        }
                        renumberRows();
                    }
                });
            });

            row.addEventListener('dragend', function() {
                row.draggable = false;
                row.classList.remove('is-row-dragging');
                document.querySelectorAll('#prioritiesTable tbody tr.pm-table-row').forEach(function(r) {
                    r.classList.remove('drag-over-top', 'drag-over-bottom', 'is-row-dragging');
                });
                draggedRow = null;
            });
        }

        // ── Helpers compartidos de Semanas + Año (con rangos de fechas solo en edición) ──
        var activeCurrentYear = @json($currentYear ?? (int) now()->year);
        var currentCalendarWeek = @json($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
        var activeCurrentKey = @json($currentWeekKey ?? (((int) now()->year * 100) + \App\Models\Orden_trabajo::calendarWeekForDate()));
        var hasManualWeekRange = @json(!empty($startWeek) || !empty($endWeek));
        var manualStartKey = @json(\App\Models\Orden_trabajo::parsePriorityWeek($startWeek ?? null, null, (int) ($currentYear ?? now()->year))['key'] ?? null);
        var manualEndKey = @json(\App\Models\Orden_trabajo::parsePriorityWeek($endWeek ?? null, null, (int) ($currentYear ?? now()->year))['key'] ?? null);

        var ES_DAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        var ES_MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        function formatSpanishDateLong(dateObj) {
            return ES_DAYS[dateObj.getDay()] + ' ' + dateObj.getDate() + ' de ' + ES_MONTHS[dateObj.getMonth()];
        }

        function formatWeekCode(year, week) {
            var padW = week < 10 ? ('0' + week) : String(week);
            return year + '-S' + padW;
        }

        function parseWeekCodeJS(raw, fallbackYear) {
            if (!raw) return null;
            var str = String(raw).trim();
            if (!str) return null;
            var m = str.match(/^(\d{4})[\-\/\s]?[SWsw]?(\d{1,2})$/);
            var year, week;
            if (m) {
                year = parseInt(m[1], 10);
                week = parseInt(m[2], 10);
            } else {
                var digits = str.replace(/[^0-9]/g, '');
                week = parseInt(digits, 10);
                year = fallbackYear || activeCurrentYear;
            }
            if (isNaN(week) || week < 1 || week > 53 || isNaN(year) || year < 2000 || year > 2100) return null;
            return {
                year: year,
                week: week,
                code: formatWeekCode(year, week),
                key: year * 100 + week
            };
        }

        function getCalendarWeeksForYear(year) {
            var weeks = [];
            var jan1 = new Date(year, 0, 1);
            var dec31 = new Date(year, 11, 31);
            var jan1IsoDow = jan1.getDay() === 0 ? 7 : jan1.getDay(); // 1=lun .. 7=dom
            var firstSundayDay = 1 + (7 - jan1IsoDow);
            var w1End = new Date(year, 0, firstSundayDay);

            weeks.push({
                week: 1,
                year: year,
                code: formatWeekCode(year, 1),
                key: year * 100 + 1,
                start: jan1,
                end: w1End,
                rangeText: formatSpanishDateLong(jan1) + ' al ' + formatSpanishDateLong(w1End)
            });

            var cursor = new Date(year, 0, firstSundayDay + 1);
            var wNum = 2;
            while (cursor <= dec31) {
                var wStart = new Date(cursor.getTime());
                var wEnd = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 6);
                if (wEnd > dec31) {
                    wEnd = new Date(dec31.getTime());
                }
                weeks.push({
                    week: wNum,
                    year: year,
                    code: formatWeekCode(year, wNum),
                    key: year * 100 + wNum,
                    start: wStart,
                    end: wEnd,
                    rangeText: formatSpanishDateLong(wStart) + ' al ' + formatSpanishDateLong(wEnd)
                });
                cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 7);
                wNum++;
            }

            return weeks;
        }

        function formatWeekLabel(info) {
            if (!info) return 'Sin Semana';
            return info.year !== activeCurrentYear
                ? ('Semana ' + info.week + ' (' + info.year + ')')
                : ('Semana ' + info.week);
        }

        function extractWeekInfo(r) {
            if (!r) return null;
            var c = r.querySelector('.cell-semana');
            if (!c) return null;
            if (c.dataset.weekCode) {
                return parseWeekCodeJS(c.dataset.weekCode, activeCurrentYear);
            }
            var numAttr = parseInt(c.dataset.weekNum || '', 10);
            var yrAttr = parseInt(c.dataset.weekYear || '', 10);
            if (!isNaN(numAttr) && numAttr > 0) {
                var y = (!isNaN(yrAttr) && yrAttr >= 2000) ? yrAttr : activeCurrentYear;
                return { year: y, week: numAttr, code: formatWeekCode(y, numAttr), key: y * 100 + numAttr };
            }
            return parseWeekCodeJS(c.textContent.trim(), activeCurrentYear);
        }

        function renderWeekCell(cell, info) {
            if (!cell) return;
            if (!info) {
                cell.dataset.weekCode = '';
                cell.dataset.weekNum = '';
                cell.dataset.weekYear = '';
                cell.innerHTML = '';
                return;
            }
            cell.dataset.weekCode = info.code;
            cell.dataset.weekNum = String(info.week);
            cell.dataset.weekYear = String(info.year);
            var html = '<span class="week-num-val">' + info.week + '</span>';
            if (info.year !== activeCurrentYear) {
                html += ' <span class="week-year-badge">' + info.year + '</span>';
            }
            cell.innerHTML = html;
        }

        function applyRowBg(r, weekCode) {
            if (r.dataset.isInactive === '1') {
                r.style.backgroundColor = '#d6d6d6';
            } else {
                r.style.backgroundColor = getJsPastelColor(weekCode);
            }
        }

        function weekSortKey(info) {
            if (!info || !info.key) return 99999999;
            return info.key;
        }

        function isWeekOutsideActiveView(info) {
            if (!info || !info.key) return false;
            var k = info.key;
            if (hasManualWeekRange) {
                if (manualStartKey !== null && k < manualStartKey) return true;
                if (manualEndKey !== null && k > manualEndKey) return true;
                return false;
            }
            return false;
        }

        function repositionRowByWeek(movedRow, info) {
            if (!info || !info.key) return;
            var targetKey = weekSortKey(info);
            var tbody = movedRow.parentNode;
            var rows = Array.from(tbody.querySelectorAll('tr.pm-table-row')).filter(function(r) {
                return r !== movedRow;
            });

            var insertBeforeRow = null;
            for (var i = 0; i < rows.length; i++) {
                var rw = extractWeekInfo(rows[i]);
                if (weekSortKey(rw) > targetKey) {
                    insertBeforeRow = rows[i];
                    break;
                }
            }

            if (insertBeforeRow) {
                tbody.insertBefore(movedRow, insertBeforeRow);
            } else {
                tbody.appendChild(movedRow);
            }
            renumberRows();
        }

        function applyWeekMoveResult(movedRow, targetOtId, selectedInfo) {
            var labelTxt = formatWeekLabel(selectedInfo);
            if (isWeekOutsideActiveView(selectedInfo)) {
                movedRow.remove();
                renumberRows();
                if (typeof window.gisToast === 'function') {
                    window.gisToast('OT #' + targetOtId + ' movida a ' + labelTxt + ' (fuera del filtro de semanas activo)', 'info');
                }
                autoSaveTablePriorities(targetOtId, selectedInfo.code, 1200);
                return;
            }

            var semanaCell = movedRow.querySelector('.cell-semana');
            renderWeekCell(semanaCell, selectedInfo);
            applyRowBg(movedRow, selectedInfo.code);
            repositionRowByWeek(movedRow, selectedInfo);
            autoSaveTablePriorities(targetOtId, selectedInfo.code);
        }

        function openWeekAssignmentModal(opts) {
            var otId = opts.otId;
            var currentInfo = opts.currentInfo;
            var targetInfo = opts.targetInfo;
            var highlightCodes = opts.highlightCodes || [];

            var initialYear = targetInfo ? targetInfo.year : activeCurrentYear;
            var initialWeek = targetInfo ? targetInfo.week : currentCalendarWeek;

            var yearCandidates = [activeCurrentYear - 1, activeCurrentYear, activeCurrentYear + 1, activeCurrentYear + 2];
            if (currentInfo && yearCandidates.indexOf(currentInfo.year) === -1) yearCandidates.push(currentInfo.year);
            if (yearCandidates.indexOf(initialYear) === -1) yearCandidates.push(initialYear);
            yearCandidates.sort(function(a, b) { return a - b; });

            var yearOptionsHtml = yearCandidates.map(function(y) {
                var tag = (y === activeCurrentYear)
                    ? (y + ' (Año actual)')
                    : (y === activeCurrentYear + 1 ? (y + ' (Siguiente año)') : String(y));
                var sel = (y === initialYear) ? 'selected' : '';
                return '<option value="' + y + '" ' + sel + '>' + tag + '</option>';
            }).join('');

            function buildWeekOptionsForYear(year, selectedWeekNum) {
                var yearWeeks = getCalendarWeeksForYear(year);
                var safeWeek = Math.min(Math.max(1, selectedWeekNum || 1), yearWeeks.length);
                var html = '';
                var selectedObj = yearWeeks[0];

                yearWeeks.forEach(function(wObj) {
                    var isHighlighted = highlightCodes.indexOf(wObj.code) !== -1;
                    var isSel = (wObj.week === safeWeek);
                    if (isSel) selectedObj = wObj;
                    var optionStyle = isHighlighted
                        ? 'background-color: #e0f2fe; color: #033966; font-weight: 800; padding: 6px;'
                        : 'color: #1e293b; font-weight: 500;';
                    html += '<option value="' + wObj.week + '" data-range="' + wObj.rangeText + '" ' + (isSel ? 'selected' : '') + ' style="' + optionStyle + '">'
                        + 'Semana ' + wObj.week + ' — ' + wObj.rangeText
                        + '</option>';
                });

                return { html: html, selectedObj: selectedObj };
            }

            var initialBuild = buildWeekOptionsForYear(initialYear, initialWeek);
            var origLabel = formatWeekLabel(currentInfo);
            var targetLabel = formatWeekLabel(initialBuild.selectedObj);

            var modalHtml = `
                <div style="background: #f8fafc; border: 1.5px solid rgba(3, 57, 102, 0.2); border-radius: 12px; padding: 16px 18px; margin-bottom: 18px; text-align: left; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; padding-bottom: 10px; border-bottom: 1px dashed rgba(3, 57, 102, 0.25);">
                        <span style="font-size: 0.85em; text-transform: uppercase; color: #64748b; font-weight: 700; letter-spacing: 0.5px;">Orden de Trabajo</span>
                        <span style="font-size: 1.3em; font-weight: 800; color: #033966;">OT #${otId}</span>
                    </div>
                    <div style="display: flex; gap: 12px; align-items: stretch; justify-content: space-between;">
                        <div style="flex: 1; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; text-align: center; display: flex; flex-direction: column; justify-content: center;">
                            <span style="display: block; font-size: 0.75em; text-transform: uppercase; color: #64748b; font-weight: 700; margin-bottom: 4px;">Semana Anterior</span>
                            <span style="font-size: 1.12em; font-weight: 800; color: #334155;">${origLabel}</span>
                        </div>
                        <div style="color: #033966; font-weight: 900; font-size: 1.4em; display: flex; align-items: center; flex-shrink: 0;">➔</div>
                        <div style="flex: 1.25; background: #e0f2fe; border: 2px solid #033966; border-radius: 10px; padding: 10px 12px; text-align: center; display: flex; flex-direction: column; justify-content: center;">
                            <span style="display: block; font-size: 0.75em; text-transform: uppercase; color: #033966; font-weight: 800; margin-bottom: 4px;">Nueva Semana</span>
                            <span id="swal-target-week-badge" style="font-size: 1.12em; font-weight: 800; color: #033966;">${targetLabel}</span>
                            <span id="swal-target-week-range" style="display: block; font-size: 0.78em; font-weight: 600; color: #0369a1; margin-top: 4px;">${initialBuild.selectedObj.rangeText}</span>
                        </div>
                    </div>
                </div>

                <div style="text-align: left; display: flex; flex-direction: column; gap: 12px; margin-bottom: 6px;">
                    <div>
                        <label for="swal-year-select" style="display: block; font-size: 0.9em; font-weight: 700; color: #033966; margin-bottom: 6px;">
                            Año de la semana:
                        </label>
                        <select id="swal-year-select" style="width: 100%; height: 42px; padding: 6px 12px; font-size: 0.98em; font-weight: 700; color: #033966; background-color: #ffffff; border: 1.5px solid #033966; border-radius: 8px; cursor: pointer; outline: none; box-sizing: border-box; font-family: inherit;">
                            ${yearOptionsHtml}
                        </select>
                    </div>
                    <div>
                        <label for="swal-week-select" style="display: block; font-size: 0.9em; font-weight: 700; color: #033966; margin-bottom: 6px;">
                            Selecciona la semana definitiva (rango de fechas del año elegido):
                        </label>
                        <select id="swal-week-select" style="width: 100%; height: 44px; padding: 6px 12px; font-size: 0.94em; font-weight: 700; color: #033966; background-color: #ffffff; border: 1.5px solid #033966; border-radius: 8px; cursor: pointer; outline: none; box-sizing: border-box; font-family: inherit;">
                            ${initialBuild.html}
                        </select>
                    </div>
                </div>
            `;

            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Asignación de Semana y Año',
                    html: modalHtml,
                    width: '600px',
                    showCancelButton: true,
                    confirmButtonText: 'Guardar Orden y Semana',
                    cancelButtonText: 'Cancelar Cambio',
                    customClass: {
                        popup: 'gis-date-modal-popup',
                        title: 'gis-date-modal-title',
                        confirmButton: 'gis-swal-confirm',
                        cancelButton: 'gis-swal-cancel'
                    },
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    didOpen: function() {
                        var yearSel = document.getElementById('swal-year-select');
                        var weekSel = document.getElementById('swal-week-select');
                        var badge = document.getElementById('swal-target-week-badge');
                        var rangeEl = document.getElementById('swal-target-week-range');

                        function syncBadge() {
                            if (!yearSel || !weekSel) return;
                            var y = parseInt(yearSel.value, 10);
                            var w = parseInt(weekSel.value, 10);
                            var opt = weekSel.options[weekSel.selectedIndex];
                            if (badge) {
                                badge.textContent = formatWeekLabel({ year: y, week: w });
                            }
                            if (rangeEl && opt) {
                                rangeEl.textContent = opt.getAttribute('data-range') || '';
                            }
                        }

                        if (yearSel && weekSel) {
                            yearSel.addEventListener('change', function() {
                                var chosenYear = parseInt(yearSel.value, 10);
                                var prevWeek = parseInt(weekSel.value, 10) || 1;
                                var rebuilt = buildWeekOptionsForYear(chosenYear, prevWeek);
                                weekSel.innerHTML = rebuilt.html;
                                syncBadge();
                            });

                            weekSel.addEventListener('change', syncBadge);
                        }
                    },
                    preConfirm: function() {
                        var yearSel = document.getElementById('swal-year-select');
                        var weekSel = document.getElementById('swal-week-select');
                        var y = yearSel ? parseInt(yearSel.value, 10) : activeCurrentYear;
                        var w = weekSel ? parseInt(weekSel.value, 10) : null;
                        if (!w || isNaN(w) || isNaN(y)) {
                            Swal.showValidationMessage('Debes seleccionar un año y número de semana válidos.');
                            return false;
                        }
                        return {
                            year: y,
                            week: w,
                            code: formatWeekCode(y, w),
                            key: y * 100 + w
                        };
                    }
                }).then(function(result) {
                    if (result.isConfirmed && result.value) {
                        opts.onConfirm(result.value);
                    } else if (typeof opts.onCancel === 'function') {
                        opts.onCancel();
                    }
                });
            }
        }

        // Permitir también editar la semana y año haciendo clic directamente en la celda N° DE SEMANA
        window.openDirectWeekModal = function(cellEl, otId) {
            var row = cellEl ? cellEl.closest('tr.pm-table-row') : null;
            if (!row) return;
            var currentInfo = extractWeekInfo(row);
            var targetInfo = currentInfo || {
                year: activeCurrentYear,
                week: currentCalendarWeek,
                code: formatWeekCode(activeCurrentYear, currentCalendarWeek),
                key: activeCurrentYear * 100 + currentCalendarWeek
            };

            openWeekAssignmentModal({
                row: row,
                otId: otId,
                currentInfo: currentInfo,
                targetInfo: targetInfo,
                highlightCodes: currentInfo ? [currentInfo.code] : [],
                onConfirm: function(selectedInfo) {
                    if (currentInfo && currentInfo.code === selectedInfo.code) return;
                    applyWeekMoveResult(row, otId, selectedInfo);
                },
                onCancel: function() {}
            });
        };

        document.querySelectorAll('#prioritiesTable tbody tr.pm-table-row').forEach(initRowDrag);

        function renumberRows() {
            var rows = document.querySelectorAll('#prioritiesTable tbody tr.pm-table-row');
            rows.forEach(function(r, index) {
                var numCell = r.querySelector('.cell-row-num');
                if (numCell) {
                    numCell.textContent = index + 1;
                }
            });
        }

        function autoSaveTablePriorities(updatedOtId, updatedWeek, reloadDelayMs) {
            if (isSavingPriorities) {
                savePrioritiesPending = true;
                return;
            }
            isSavingPriorities = true;
            savePrioritiesPending = false;

            updateTableStatus('saving');

            var rows = document.querySelectorAll('#prioritiesTable tbody tr.pm-table-row');
            var priorities = [];
            rows.forEach(function(r, index) {
                var otId = r.dataset.otId;
                if (otId) {
                    var item = {
                        ot_id: otId,
                        prioridad: index + 1
                    };
                    if (updatedOtId && String(otId) === String(updatedOtId) && updatedWeek) {
                        item.semana_entrega_cliente = updatedWeek;
                    }
                    priorities.push(item);
                }
            });

            if (updatedOtId && updatedWeek && !priorities.some(function(p) {
                return String(p.ot_id) === String(updatedOtId);
            })) {
                priorities.push({
                    ot_id: updatedOtId,
                    prioridad: priorities.length + 1,
                    semana_entrega_cliente: updatedWeek
                });
            }

            var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            fetch("{{ route('savePriorities') }}", {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        priorities: priorities
                    })
                })
                .then(function(res) {
                    return res.json();
                })
                .then(function(data) {
                    if (data && data.success) {
                        updateTableStatus('saved');
                        setTimeout(function() {
                            window.location.reload();
                        }, typeof reloadDelayMs === 'number' ? reloadDelayMs : 300);
                    } else {
                        updateTableStatus('error');
                    }
                })
                .catch(function(err) {
                    console.error("Error al autoguardar prioridades:", err);
                    updateTableStatus('error');
                })
                .finally(function() {
                    isSavingPriorities = false;
                    if (savePrioritiesPending) {
                        autoSaveTablePriorities();
                    }
                });
        }

        function updateTableStatus(state) {
            var badge = document.getElementById('pm-status-badge');
            if (!badge) return;
            var spinner = badge.querySelector('.pm-table-spinner');
            var powerIcon = badge.querySelector('.pm-table-power-icon');
            var text = badge.querySelector('.pm-table-status-text');

            if (state === 'saving') {
                badge.className = 'pm-table-status-badge pm-status-saving no-print';
                if (spinner) spinner.hidden = false;
                if (powerIcon) powerIcon.style.display = 'none';
                if (text) text.textContent = 'Guardando orden...';
            } else if (state === 'saved') {
                badge.className = 'pm-table-status-badge pm-status-saved no-print';
                if (spinner) spinner.hidden = true;
                if (powerIcon) powerIcon.style.display = 'none';
                if (text) text.textContent = '✓ Orden Guardado';
            } else if (state === 'error') {
                badge.className = 'pm-table-status-badge pm-status-error no-print';
                if (spinner) spinner.hidden = true;
                if (powerIcon) powerIcon.style.display = 'none';
                if (text) text.textContent = '⚠ Error al guardar';
            } else {
                badge.className = 'pm-table-status-badge no-print';
                if (spinner) spinner.hidden = true;
                if (powerIcon) powerIcon.style.display = '';
                if (text) text.textContent = 'Modo Edición y Autoguardado Activo';
            }
        }
    });
</script>
