(() => {
    document.addEventListener('DOMContentLoaded', () => {
        const dialog = document.getElementById('priorityDocuments');
        if (!dialog) return;
        const title = dialog.querySelector('h2');
        const status = dialog.querySelector('[data-documents-status]');
        const sections = dialog.querySelector('[data-documents-sections]');
        const missingBox = dialog.querySelector('[data-documents-missing]');
        const retry = dialog.querySelector('[data-retry-documents]');
        let controller;
        let activeButton;
        const PER_CLASS_TRACKED_SECTIONS = new Set([
            'maquinados',
            'fundicion',
            'liberacion_modelo',
            'tratamientos_termicos',
            'remisiones',
            'r_interno_salidas',
            'volumetricos',
            'dimensionales',
        ]);

        async function checkAvailability() {
            const buttons = [...document.querySelectorAll('[data-check-documents]')];
            const ids = [...new Set(buttons.map((button) => button.dataset.priorityDocuments))];
            if (!ids.length) return;
            for (let offset = 0; offset < ids.length; offset += 100) {
                const batch = ids.slice(offset, offset + 100);
                const batchButtons = buttons.filter((button) => batch.includes(button.dataset.priorityDocuments));
                try {
                    const url = new URL(window.routes.priorityDocumentsAvailability, window.location.origin);
                    batch.forEach((id) => url.searchParams.append('ots[]', id));
                    const response = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (!response.ok) throw new Error('No se pudo comprobar la disponibilidad.');
                    const data = await response.json();
                    if (!data.success || !data.available) throw new Error('Respuesta de disponibilidad inválida.');
                    batchButtons.forEach((button) => {
                        const available = data.available[button.dataset.priorityDocuments] === true;
                        button.disabled = !available;
                        button.textContent = available ? 'Ver archivos' : 'Sin archivos';
                        button.title = available ? 'Consultar archivos y reportes de esta OT' : 'Esta OT no tiene archivos ni reportes disponibles';
                    });
                } catch (error) {
                    // Si falla la comprobación, permitir consultar y reintentar desde el modal.
                    batchButtons.forEach((button) => {
                        button.disabled = false;
                        button.title = 'No se pudo comprobar la disponibilidad. Pulsa para consultar.';
                    });
                    console.error('Disponibilidad de archivos de Prioridades:', error);
                } finally {
                    batchButtons.forEach((button) => button.removeAttribute('aria-busy'));
                }
            }
        }

        checkAvailability();

        function createFileCard(file, hideClassLabel = false) {
            const card = document.createElement('article');
            card.className = 'dibujos-file-card priority-document-card';
            const extension = file.name.split('.').pop().toLowerCase();
            const kind = extension === 'dwg' ? 'dwg'
                : extension === 'pdf' || file.detail.startsWith('PDF generado') ? 'pdf' : 'other';
            const icon = document.createElement('div');
            icon.className = 'file-icon-wrapper';
            window.priorityDocumentIcons[kind].forEach((src, index) => {
                const image = document.createElement('img');
                image.src = src;
                image.alt = '';
                image.className = `file-icon ${index ? 'icon-hover' : 'icon-default'}`;
                icon.append(image);
            });
            const name = document.createElement('strong');
            name.className = 'file-name';
            name.textContent = file.name;
            name.title = file.name;
            const detail = document.createElement('small');
            detail.className = 'priority-document-detail';
            detail.textContent = hideClassLabel
                ? (file.detail || '')
                : `${file.class || 'General'} · ${file.detail}`;
            const actions = document.createElement('div');
            actions.className = 'file-actions';
            const action = document.createElement(file.available ? 'a' : 'span');
            action.textContent = file.available ? (kind === 'dwg' ? 'Descargar' : 'Ver') : 'Archivo no disponible';
            if (file.available) {
                action.href = file.url;
                action.target = '_blank';
                action.rel = 'noopener noreferrer';
                action.className = 'btn-dibujos-sm btn-ver';
                action.setAttribute('aria-label', `${action.textContent}: ${file.name}`);
            } else {
                action.className = 'status-neutral';
            }
            actions.append(action);
            card.append(icon, name, detail, actions);
            if (file.previous_versions?.length || file.more_versions_url) {
                const history = document.createElement('details');
                history.className = 'priority-document-history';
                const summary = document.createElement('summary');
                summary.textContent = 'Ver versiones anteriores';
                const grid = document.createElement('div');
                grid.className = 'priority-documents-grid priority-document-history-grid';
                (file.previous_versions || []).forEach((version) => grid.append(createFileCard(version, hideClassLabel)));
                history.append(summary, grid);
                if (file.more_versions_url) {
                    let nextUrl = file.more_versions_url;
                    const more = document.createElement('button');
                    more.type = 'button';
                    more.className = 'priority-version-load-more';
                    more.textContent = 'Cargar 5 versiones anteriores más';
                    const error = document.createElement('p');
                    error.setAttribute('role', 'status');
                    error.hidden = true;
                    more.addEventListener('click', async () => {
                        if (more.disabled || !nextUrl) return;
                        more.disabled = true;
                        more.textContent = 'Cargando versiones…';
                        error.hidden = true;
                        try {
                            const signal = controller?.signal;
                            const response = await fetch(nextUrl, { headers: { Accept: 'application/json' }, signal });
                            if (!response.ok) throw new Error('No se pudieron cargar las versiones. Inténtalo de nuevo.');
                            const data = await response.json();
                            if (!data.success || !Array.isArray(data.files)) throw new Error('Respuesta de versiones inválida.');
                            if (signal?.aborted) return;
                            data.files.forEach((version) => grid.append(createFileCard(version, hideClassLabel)));
                            nextUrl = data.next_url;
                            if (!nextUrl) more.remove();
                        } catch (err) {
                            if (err.name !== 'AbortError') {
                                error.textContent = err.message;
                                error.hidden = false;
                            }
                        } finally {
                            more.disabled = false;
                            more.textContent = 'Cargar 5 versiones anteriores más';
                        }
                    });
                    history.append(more, error);
                }
                card.append(history);
            }
            return card;
        }

        function groupFilesByClass(files, otClasses) {
            const rawMap = new Map();
            for (const file of files) {
                const label = (file.class && String(file.class).trim()) || 'General';
                if (!rawMap.has(label)) rawMap.set(label, []);
                rawMap.get(label).push(file);
            }

            const ordered = new Map();
            for (const cls of otClasses) {
                if (rawMap.has(cls)) {
                    ordered.set(cls, rawMap.get(cls));
                    rawMap.delete(cls);
                }
            }

            const extras = [...rawMap.keys()]
                .filter((key) => key.toLowerCase() !== 'general')
                .sort((a, b) => a.localeCompare(b, 'es', { numeric: true, sensitivity: 'base' }));

            for (const key of extras) {
                ordered.set(key, rawMap.get(key));
            }
            if (rawMap.has('General')) {
                ordered.set('General', rawMap.get('General'));
            }

            return ordered;
        }

        function renderSection(section, otClasses = []) {
            const details = document.createElement('details');
            details.setAttribute('name', 'priority-documents-sections');
            const summary = document.createElement('summary');
            const files = Array.isArray(section.files) ? section.files : [];
            const useClassGroups = section.group_by_class !== false && files.length > 0;

            if (useClassGroups) {
                const groupMap = groupFilesByClass(files, otClasses);
                const groups = [...groupMap.entries()];
                const onlyGeneral = groups.length === 1 && groups[0][0] === 'General';
                summary.textContent = onlyGeneral
                    ? `${section.title} (${files.length})`
                    : `${section.title} (${files.length} ${files.length === 1 ? 'archivo' : 'archivos'} · ${groups.length} ${groups.length === 1 ? 'clase' : 'clases'})`;
                details.append(summary);

                const groupsWrap = document.createElement('div');
                groupsWrap.className = 'priority-class-groups';

                for (const [className, classFiles] of groups) {
                    const groupEl = document.createElement('section');
                    groupEl.className = 'priority-class-group';

                    const classHeader = document.createElement('div');
                    classHeader.className = 'priority-class-header';

                    const classTitle = document.createElement('span');
                    classTitle.className = 'priority-class-title';
                    classTitle.textContent = className;

                    const classCount = document.createElement('span');
                    classCount.className = 'priority-class-count';
                    classCount.textContent = `${classFiles.length} ${classFiles.length === 1 ? 'archivo' : 'archivos'}`;

                    classHeader.append(classTitle, classCount);

                    const grid = document.createElement('div');
                    grid.className = 'priority-documents-grid';
                    for (const file of classFiles) {
                        grid.append(createFileCard(file, true));
                    }

                    groupEl.append(classHeader, grid);
                    groupsWrap.append(groupEl);
                }

                details.append(groupsWrap);

                if (otClasses.length > 1 && PER_CLASS_TRACKED_SECTIONS.has(section.key)) {
                    const missingClasses = otClasses.filter((cls) => !groupMap.has(cls));
                    if (missingClasses.length > 0) {
                        const missingNotice = document.createElement('div');
                        missingNotice.className = 'priority-class-missing';
                        missingNotice.textContent = `Sin archivos en esta categoría para: ${missingClasses.join(', ')}`;
                        details.append(missingNotice);
                    }
                }
            } else {
                summary.textContent = `${section.title} (${files.length})`;
                details.append(summary);
                if (section.error || !files.length) {
                    const message = document.createElement('p');
                    message.textContent = section.error || 'No hay archivos registrados para esta OT.';
                    details.append(message);
                    if (section.error) retry.hidden = false;
                }
                if (files.length) {
                    const grid = document.createElement('div');
                    grid.className = 'priority-documents-grid';
                    for (const file of files) {
                        grid.append(createFileCard(file, false));
                    }
                    details.append(grid);
                }
            }

            sections.append(details);
        }

        function renderMissingAlert(allSections, renderedCount) {
            if (!missingBox) return;
            missingBox.replaceChildren();
            missingBox.classList.remove('is-complete');

            const missingRequired = allSections.filter(
                (s) => s.required !== false && !s.error && (!s.files || s.files.length === 0)
            );

            if (missingRequired.length === 0) {
                missingBox.classList.add('is-complete');
                const heading = document.createElement('strong');
                heading.className = 'priority-missing-title';
                heading.textContent = 'Documentación completa — esta OT cuenta con todos los documentos esperados.';
                missingBox.append(heading);
                missingBox.hidden = false;
                return;
            }

            const heading = document.createElement('strong');
            heading.className = 'priority-missing-title';
            heading.textContent = renderedCount === 0
                ? `No hay documentos cargados aún. Documentos faltantes (${missingRequired.length}):`
                : `Documentos faltantes para esta OT (${missingRequired.length}):`;

            const list = document.createElement('div');
            list.className = 'priority-missing-chips';
            missingRequired.forEach((sec) => {
                const chip = document.createElement('span');
                chip.className = 'priority-missing-chip';
                chip.textContent = sec.title;
                list.append(chip);
            });

            missingBox.append(heading, list);
            missingBox.hidden = false;
        }

        async function load(button) {
            controller?.abort();
            const pending = new AbortController();
            controller = pending;
            activeButton = button;
            title.textContent = `Archivos · ${button.dataset.label}`;
            sections.replaceChildren();
            if (missingBox) {
                missingBox.replaceChildren();
                missingBox.hidden = true;
            }
            status.textContent = 'Consultando archivos…';
            retry.hidden = true;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            if (!dialog.open) dialog.showModal();
            try {
                const url = window.routes.priorityDocuments.replace('__OT__', encodeURIComponent(button.dataset.priorityDocuments));
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: pending.signal,
                });
                if (!response.ok) {
                    throw new Error(response.status === 403 ? 'No tienes permiso para consultar estos archivos.'
                        : response.status === 401 || response.status === 419 ? 'Tu sesión expiró. Vuelve a iniciar sesión.'
                        : 'No se pudieron consultar los archivos. Vuelve a intentarlo.');
                }
                const data = await response.json();
                if (pending.signal.aborted) return;
                if (!data.success || !Array.isArray(data.sections)) throw new Error('La respuesta del servidor no es válida.');

                const otClasses = Array.isArray(data.classes) ? data.classes : [];
                const visibleSections = data.sections.filter((s) => (s.files && s.files.length > 0) || s.error);
                visibleSections.forEach((section) => renderSection(section, otClasses));
                renderMissingAlert(data.sections, visibleSections.length);

                status.textContent = visibleSections.length
                    ? 'Selecciona una sección para ver sus archivos.'
                    : 'No se encontraron archivos cargados para esta OT.';
            } catch (error) {
                if (error.name === 'AbortError') return;
                status.textContent = error.message || 'No se pudo conectar con el servidor.';
                retry.hidden = false;
            } finally {
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }
        }

        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-priority-documents]');
            if (!button || button.disabled) return;
            event.stopPropagation();
            load(button);
        });
        retry.addEventListener('click', () => { if (activeButton) load(activeButton); });
        dialog.querySelector('[data-close-documents]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => controller?.abort());
    });
})();
