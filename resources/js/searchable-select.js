// #558: búsqueda sin distinguir acentos ni mayúsculas ("jose" encuentra "José").
const normalize = (value) => (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

function initSearchableSelect(container) {
    const select = container?.querySelector('.searchable-select__list');
    const search = container.querySelector('.searchable-select__search');
    const isCombo = container.hasAttribute('data-searchable-combo') && !select?.multiple;

    if (!select) {
        return null;
    }

    let optionsRoot = container.querySelector('.searchable-select__options');
    if (!optionsRoot) {
        optionsRoot = document.createElement('div');
        optionsRoot.className = 'searchable-select__options';
        select.insertAdjacentElement('afterend', optionsRoot);
    }

    if (isCombo) {
        optionsRoot.classList.add('searchable-select__options--combo');
    }

    select.classList.add('searchable-select__native');

    const items = [];

    const updateSelectedState = () => {
        items.forEach(({ option, item }) => {
            const isSelected = option.selected;
            item.classList.toggle('is-selected', isSelected);

            if (select.multiple) {
                const checkbox = item.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    checkbox.checked = isSelected;
                }
            }
        });
    };

    const syncComboSearchLabel = () => {
        if (!isCombo || !search) {
            return;
        }

        const selected = select.selectedOptions[0];
        if (selected && selected.value !== '') {
            search.value = selected.textContent.trim();
        } else {
            search.value = '';
        }
    };

    // #558: lista accesible y navegable con teclado (flechas, Enter, Escape).
    optionsRoot.id ||= `${select.id || 'searchable'}-options-${Math.random().toString(36).slice(2, 8)}`;
    optionsRoot.setAttribute('role', 'listbox');
    if (isCombo && search) {
        search.setAttribute('role', 'combobox');
        search.setAttribute('aria-autocomplete', 'list');
        search.setAttribute('aria-controls', optionsRoot.id);
        search.setAttribute('aria-expanded', 'false');
    }

    let activeItem = null;
    const setActive = (item) => {
        activeItem?.classList.remove('is-active');
        activeItem = item;
        if (item) {
            item.classList.add('is-active');
            item.scrollIntoView({ block: 'nearest' });
            search?.setAttribute('aria-activedescendant', item.id);
        } else {
            search?.removeAttribute('aria-activedescendant');
        }
    };

    const openCombo = () => {
        if (isCombo) {
            optionsRoot.classList.add('is-open');
            search?.setAttribute('aria-expanded', 'true');
        }
    };

    const closeCombo = () => {
        if (isCombo) {
            optionsRoot.classList.remove('is-open');
            search?.setAttribute('aria-expanded', 'false');
            setActive(null);
            syncComboSearchLabel();
        }
    };

    const addItem = (option, index) => {
        const item = document.createElement(select.multiple ? 'label' : 'button');
        item.type = select.multiple ? undefined : 'button';
        item.className = 'searchable-select__option';
        item.id = `${optionsRoot.id}-${index}`;
        item.setAttribute('role', 'option');
        if (!select.multiple) {
            item.tabIndex = -1;
        }
        item.dataset.search = normalize(option.dataset.search || option.textContent);
        item.dataset.studentId = option.dataset.studentId || '';
        item.dataset.value = option.value;

        if (select.multiple) {
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.value = option.value;
            checkbox.checked = option.selected;
            checkbox.className = 'searchable-select__check';
            checkbox.addEventListener('change', () => {
                option.selected = checkbox.checked;
                updateSelectedState();
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
            item.appendChild(checkbox);
        } else {
            item.addEventListener('click', () => {
                Array.from(select.options).forEach((entry) => {
                    entry.selected = false;
                });
                option.selected = true;
                select.value = option.value;
                updateSelectedState();
                if (isCombo) {
                    syncComboSearchLabel();
                    closeCombo();
                }
                select.dispatchEvent(new Event('change', { bubbles: true }));
            });
        }

        const text = document.createElement('span');
        text.className = 'searchable-select__option-text';
        text.textContent = option.textContent.trim();
        item.appendChild(text);

        optionsRoot.appendChild(item);
        items.push({ option, item, index });
    };

    const buildItems = () => {
        items.length = 0;
        optionsRoot.replaceChildren();
        Array.from(select.options).forEach((option, index) => addItem(option, index));
    };

    buildItems();

    // #452: modo remoto. El <select> trae solo los alumnos ya elegidos; al escribir se piden
    // coincidencias a data-remote-url (students.search) y se agregan como opciones.
    const remoteUrl = container.dataset.remoteUrl;
    let remoteTimer = null;
    let remoteSeq = 0;
    const remoteSearch = (term) => {
        clearTimeout(remoteTimer);
        if (!remoteUrl || term.trim().length < 2) {
            return;
        }
        remoteTimer = setTimeout(async () => {
            const seq = ++remoteSeq;
            try {
                const response = await fetch(`${remoteUrl}?q=${encodeURIComponent(term.trim())}`, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (seq !== remoteSeq) {
                    return;
                }
                Array.from(select.options).forEach((option) => {
                    if (!option.selected && option.value !== '') {
                        option.remove();
                    }
                });
                const present = new Set(Array.from(select.options).map((option) => option.value));
                (data.results || []).forEach((result) => {
                    if (present.has(String(result.id))) {
                        return;
                    }
                    const option = new Option(result.detail ? `${result.name} · ${result.detail}` : result.name, result.id);
                    option.dataset.search = term.trim().toLowerCase();
                    select.add(option);
                });
                buildItems();
                updateSelectedState();
                if (isCombo) {
                    openCombo();
                }
            } catch {
                // Sin red: queda lo que ya había.
            }
        }, 250);
    };

    const filter = ({ studentId = '', term = '' } = {}) => {
        const normalizedTerm = normalize((term || (isCombo ? '' : search?.value) || '').trim());

        items.forEach(({ option, item, index }) => {
            if (index === 0 && option.value === '') {
                item.classList.toggle('is-hidden', false);
                return;
            }

            const optionStudentId = item.dataset.studentId || '';
            const searchText = item.dataset.search || '';
            const studentMatch = !studentId || optionStudentId === String(studentId);
            const termMatch = !normalizedTerm || searchText.includes(normalizedTerm);
            const visible = studentMatch && termMatch;

            item.classList.toggle('is-hidden', !visible);

            if (!visible && option.selected) {
                option.selected = false;
                if (!select.multiple) {
                    select.value = '';
                }
            }
        });

        updateSelectedState();
    };

    if (isCombo && search) {
        search.addEventListener('focus', () => {
            search.value = '';
            openCombo();
            filter({ term: '' });
        });

        search.addEventListener('input', () => {
            openCombo();
            if (remoteUrl) {
                remoteSearch(search.value);

                return;
            }
            filter({ term: search.value });
        });

        search.addEventListener('keydown', (event) => {
            // Con texto escrito, la opción vacía ("Todos…") no entra en la navegación.
            const typed = search.value.trim() !== '';
            const visible = items.map(({ item }) => item)
                .filter((item) => !item.classList.contains('is-hidden') && !(typed && item.dataset.value === ''));
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!optionsRoot.classList.contains('is-open')) {
                    openCombo();
                }
                const current = visible.indexOf(activeItem);
                const next = event.key === 'ArrowDown'
                    ? Math.min(visible.length - 1, current + 1)
                    : Math.max(0, current - 1);
                setActive(visible[next] || null);
            } else if (event.key === 'Enter' && optionsRoot.classList.contains('is-open')) {
                // Enter elige la opción marcada (o la única que queda) sin enviar el formulario.
                const target = activeItem && !activeItem.classList.contains('is-hidden')
                    ? activeItem
                    : (typed && visible.length === 1 ? visible[0] : null);
                event.preventDefault();
                target?.click();
            } else if (event.key === 'Escape' && optionsRoot.classList.contains('is-open')) {
                event.preventDefault();
                closeCombo();
            }
        });

        search.addEventListener('input', () => setActive(null));

        document.addEventListener('click', (event) => {
            if (!container.contains(event.target)) {
                closeCombo();
            }
        });

        container.addEventListener('focusout', (event) => {
            if (!event.relatedTarget || !container.contains(event.relatedTarget)) {
                closeCombo();
            }
        });

        select.addEventListener('change', syncComboSearchLabel);
        syncComboSearchLabel();
    } else {
        search?.addEventListener('input', () => (remoteUrl ? remoteSearch(search.value) : filter()));
    }

    updateSelectedState();

    return {
        filter,
        syncFromSelect: syncComboSearchLabel,
        syncSize: () => {},
        select,
    };
}

export function syncSearchableSelectSize() {}

export { initSearchableSelect };

window.initSearchableSelect = initSearchableSelect;
window.syncSearchableSelectSize = syncSearchableSelectSize;

/**
 * #558: convierte un <select data-searchable> común en selector con búsqueda, sin cambiar el
 * formulario: el <select> sigue enviando el valor y la etiqueta pasa a apuntar al campo de búsqueda.
 */
let enhancedCount = 0;
function enhanceSelect(select) {
    if (select.closest('[data-searchable-select]')) {
        return null;
    }

    const wrapper = document.createElement('div');
    wrapper.className = `searchable-select searchable-select--combo ${select.className}`.trim();
    wrapper.dataset.searchableSelect = '';
    wrapper.dataset.searchableCombo = '';
    select.className = 'searchable-select__list';
    select.parentNode.insertBefore(wrapper, select);

    const search = document.createElement('input');
    search.type = 'text';
    search.className = 'searchable-select__search';
    search.autocomplete = 'off';
    // Sin selección se ve el texto de la opción vacía ("Todos los cursos"); al enfocar, la ayuda para buscar.
    const searchHint = select.dataset.searchPlaceholder || 'Escribe para buscar…';
    const emptyText = Array.from(select.options).find((option) => option.value === '')?.textContent.trim();
    search.placeholder = emptyText || searchHint;
    search.addEventListener('focus', () => { search.placeholder = searchHint; });
    search.addEventListener('blur', () => { search.placeholder = emptyText || searchHint; });
    search.id = `${select.id || `searchable-${++enhancedCount}`}-search`;

    const label = select.id ? document.querySelector(`label[for="${CSS.escape(select.id)}"]`) : null;
    if (label) {
        label.htmlFor = search.id;
    } else if (select.getAttribute('aria-label')) {
        search.setAttribute('aria-label', select.getAttribute('aria-label'));
    } else if (select.closest('label')) {
        search.setAttribute('aria-label', select.closest('label').textContent.trim());
    }
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');

    wrapper.append(search, select);
    wrapper.searchableSelect = initSearchableSelect(wrapper);

    return wrapper.searchableSelect;
}

window.enhanceSearchableSelect = enhanceSelect;

document.querySelectorAll('select[data-searchable]').forEach(enhanceSelect);

document.querySelectorAll('[data-searchable-select]').forEach((container) => {
    container.searchableSelect ||= initSearchableSelect(container);
});
