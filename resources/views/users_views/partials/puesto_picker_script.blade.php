<script>
(function () {
    if (window.createGisPuestoPicker) return;

    function normalizeText(str) {
        return (str || '')
            .toString()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim();
    }

    function detectLevelFromText(label, fallbackNivel) {
        const m = /nivel\s*([1-5])/i.exec(label || '');
        if (m) return m[1];
        const n = parseInt(fallbackNivel, 10);
        if (n >= 1 && n <= 5) return String(n);
        return '';
    }

    window.createGisPuestoPicker = function createGisPuestoPicker(selectEl, config = {}) {
        if (!selectEl) return null;

        selectEl.classList.add('gis-picker-native-hidden');
        selectEl.tabIndex = -1;

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'gis-picker-trigger' + (config.triggerClass === 'modal-select' ? ' is-modal-trigger' : '');
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const triggerMain = document.createElement('span');
        triggerMain.className = 'gis-picker-trigger-main';

        const levelPill = document.createElement('span');
        levelPill.className = 'gis-picker-level-pill';
        levelPill.style.display = 'none';

        const triggerText = document.createElement('span');
        triggerText.className = 'gis-picker-trigger-text';
        triggerText.textContent = 'Seleccione un puesto';

        triggerMain.appendChild(levelPill);
        triggerMain.appendChild(triggerText);

        const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        chevron.setAttribute('class', 'gis-picker-chevron');
        chevron.setAttribute('viewBox', '0 0 16 16');
        chevron.setAttribute('fill', 'none');
        chevron.innerHTML = '<path d="M2 5.5L8 11L14 5.5" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/>';

        trigger.appendChild(triggerMain);
        trigger.appendChild(chevron);
        selectEl.insertAdjacentElement('afterend', trigger);

        // Popover montado en document.body para evitar recortes por overflow en modales o contenedores
        const popover = document.createElement('div');
        popover.className = 'gis-picker-popover';
        popover.setAttribute('role', 'listbox');

        const searchWrap = document.createElement('div');
        searchWrap.className = 'gis-picker-search-wrap';
        searchWrap.innerHTML = `
            <svg class="gis-picker-search-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0z"/>
            </svg>
        `;
        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'gis-picker-search';
        searchInput.placeholder = 'Buscar puesto…';
        searchInput.autocomplete = 'off';
        searchWrap.appendChild(searchInput);

        const listEl = document.createElement('div');
        listEl.className = 'gis-picker-list';

        const footerEl = document.createElement('div');
        footerEl.className = 'gis-picker-footer';
        footerEl.style.display = 'none';

        popover.appendChild(searchWrap);
        popover.appendChild(listEl);
        popover.appendChild(footerEl);
        document.body.appendChild(popover);

        let isOpen = false;
        let currentFooterNote = '';

        function updateTriggerDisplay() {
            trigger.disabled = !!selectEl.disabled;

            const selectedOpt = selectEl.selectedOptions && selectEl.selectedOptions[0];
            if (!selectedOpt || !selectedOpt.value) {
                const placeholderText = selectedOpt ? selectedOpt.textContent : 'Seleccione perfil primero';
                triggerText.textContent = placeholderText;
                triggerText.classList.add('is-placeholder');
                levelPill.style.display = 'none';
                return;
            }

            triggerText.textContent = selectedOpt.textContent;
            triggerText.classList.remove('is-placeholder');

            const parentGroup = selectedOpt.parentElement && selectedOpt.parentElement.tagName === 'OPTGROUP'
                ? selectedOpt.parentElement.label
                : '';
            const lvl = detectLevelFromText(parentGroup, selectedOpt.dataset.nivel);

            if (lvl) {
                levelPill.textContent = `N${lvl}`;
                levelPill.className = `gis-picker-level-pill level-${lvl}`;
                levelPill.style.display = 'inline-flex';
            } else {
                levelPill.style.display = 'none';
            }
        }

        function buildList(query = '') {
            listEl.innerHTML = '';
            const q = normalizeText(query);
            let totalMatched = 0;

            const children = Array.from(selectEl.children);
            const hasOptgroups = children.some(el => el.tagName === 'OPTGROUP');

            function appendOptionButton(opt, groupLevel) {
                if (opt.disabled && !opt.value) return false;
                const text = opt.textContent || '';
                if (q && !normalizeText(text).includes(q)) return false;

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'gis-picker-option' + (opt.value === selectEl.value ? ' is-selected' : '');
                btn.dataset.value = opt.value;
                btn.setAttribute('role', 'option');
                btn.setAttribute('aria-selected', opt.value === selectEl.value ? 'true' : 'false');

                const labelSpan = document.createElement('span');
                labelSpan.textContent = text;
                const checkSpan = document.createElement('span');
                checkSpan.className = 'gis-picker-check';
                checkSpan.textContent = '✓';

                btn.appendChild(labelSpan);
                btn.appendChild(checkSpan);

                btn.addEventListener('click', function () {
                    selectEl.value = opt.value;
                    selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    updateTriggerDisplay();
                    close();
                });

                listEl.appendChild(btn);
                totalMatched++;
                return true;
            }

            if (hasOptgroups) {
                children.forEach(node => {
                    if (node.tagName === 'OPTGROUP') {
                        const groupOpts = Array.from(node.children).filter(o => o.tagName === 'OPTION');
                        const matchingOpts = groupOpts.filter(o => {
                            if (o.disabled && !o.value) return false;
                            return !q || normalizeText(o.textContent).includes(q);
                        });
                        if (matchingOpts.length === 0) return;

                        const lvl = detectLevelFromText(node.label, '');
                        const grpEl = document.createElement('div');
                        grpEl.className = 'gis-picker-group-label' + (lvl ? ` level-${lvl}` : '');
                        grpEl.textContent = node.label;
                        listEl.appendChild(grpEl);

                        matchingOpts.forEach(o => appendOptionButton(o, lvl));
                    } else if (node.tagName === 'OPTION') {
                        appendOptionButton(node, '');
                    }
                });
            } else {
                Array.from(selectEl.options).forEach(opt => appendOptionButton(opt, ''));
            }

            if (totalMatched === 0) {
                const empty = document.createElement('div');
                empty.className = 'gis-picker-empty';
                empty.textContent = 'Sin puestos que coincidan con tu búsqueda.';
                listEl.appendChild(empty);
            }
        }

        function positionPopover() {
            if (!isOpen) return;
            const rect = trigger.getBoundingClientRect();
            const vw = window.innerWidth;
            const vh = window.innerHeight;

            const width = Math.min(Math.max(rect.width, 300), vw - 24);
            let left = rect.left;
            if (left + width > vw - 12) {
                left = Math.max(12, vw - width - 12);
            }
            if (left < 12) left = 12;

            const safeTopMin = 74; // Respeta la barra de navegación superior
            const spaceBelow = vh - rect.bottom - 12;
            const spaceAbove = rect.top - safeTopMin - 8;

            const openBelow = spaceBelow >= 200 || spaceBelow >= spaceAbove;
            const maxAvailable = Math.max(140, Math.min(295, openBelow ? spaceBelow : spaceAbove));

            popover.style.width = `${Math.round(width)}px`;
            popover.style.left = `${Math.round(left)}px`;
            popover.style.maxHeight = `${Math.round(maxAvailable)}px`;

            // Calcular altura real una vez aplicado width/maxHeight
            const actualHeight = Math.min(popover.scrollHeight || maxAvailable, maxAvailable);
            let top = openBelow
                ? rect.bottom + 6
                : Math.max(safeTopMin, rect.top - actualHeight - 6);

            if (top + actualHeight > vh - 10) {
                top = Math.max(safeTopMin, vh - actualHeight - 10);
            }

            popover.style.top = `${Math.round(top)}px`;

            const reservedChrome = (searchWrap.offsetHeight || 46) + (footerEl.style.display !== 'none' ? (footerEl.offsetHeight || 34) : 0) + 4;
            listEl.style.maxHeight = `${Math.max(96, Math.round(maxAvailable - reservedChrome))}px`;
        }

        function open() {
            if (trigger.disabled || isOpen) return;
            isOpen = true;
            searchInput.value = '';
            buildList('');
            popover.classList.add('is-open');
            trigger.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            positionPopover();

            const selectedBtn = listEl.querySelector('.gis-picker-option.is-selected');
            if (selectedBtn) {
                selectedBtn.scrollIntoView({ block: 'nearest' });
            }
            setTimeout(() => searchInput.focus(), 10);
        }

        function close() {
            if (!isOpen) return;
            isOpen = false;
            popover.classList.remove('is-open');
            trigger.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
        }

        function sync(footerNote = '') {
            currentFooterNote = footerNote || '';
            if (currentFooterNote) {
                footerEl.innerHTML = currentFooterNote;
                footerEl.style.display = 'block';
            } else {
                footerEl.innerHTML = '';
                footerEl.style.display = 'none';
            }
            updateTriggerDisplay();
            if (isOpen) {
                buildList(searchInput.value);
                positionPopover();
            }
        }

        trigger.addEventListener('click', function () {
            if (isOpen) close();
            else open();
        });

        searchInput.addEventListener('input', function () {
            buildList(this.value);
            positionPopover();
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.stopPropagation();
                close();
                trigger.focus();
            } else if (e.key === 'Enter') {
                const firstOpt = listEl.querySelector('.gis-picker-option');
                if (firstOpt) {
                    e.preventDefault();
                    firstOpt.click();
                }
            }
        });

        document.addEventListener('mousedown', function (e) {
            if (!isOpen) return;
            if (!popover.contains(e.target) && !trigger.contains(e.target)) {
                close();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (isOpen && e.key === 'Escape') {
                close();
                trigger.focus();
            }
        });

        window.addEventListener('resize', function () {
            if (isOpen) positionPopover();
        });

        window.addEventListener('scroll', function (e) {
            if (!isOpen) return;
            if (e.target && popover.contains(e.target)) return;
            close();
        }, true);

        updateTriggerDisplay();

        return { sync, close, open };
    };
})();
</script>

