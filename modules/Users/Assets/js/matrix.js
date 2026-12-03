/**
 * Permission matrix of one group (`data-component="users/matrix"`, D-64-01):
 *
 * - in each resource row, "all" (the resource wildcard) ticks and locks the operations, and the
 *   quick selections only tick checkboxes ("read only": list, show and view; "none": nothing);
 * - the search (every word, without accents) filters modules, resources and permission names,
 *   and "Show only granted" hides
 *   the rows with nothing ticked; both only hide rows (no request), and every checkbox stays in
 *   the form, so saving sends the whole group;
 * - choosing another group in the select opens it (the unsaved-changes warning of the form,
 *   `data-dirty-guard`, asks first).
 *
 * The server stores only what is ticked (atomic names and wildcards) and adds the implied
 * permissions.
 */
const READ_ONLY = ['list', 'show', 'view'];

function sync(cell) {
    const all = cell.querySelector('[data-matrix-all]');
    const wildcard = all instanceof HTMLInputElement && all.checked;

    cell.querySelectorAll('[data-matrix-op]').forEach((input) => {
        if (!(input instanceof HTMLInputElement) || input.hasAttribute('data-matrix-locked')) {
            return;
        }

        input.disabled = wildcard;

        if (wildcard) {
            input.checked = true;
            input.removeAttribute('name');
        } else {
            input.name = input.dataset.field ?? '';
        }
    });
}

function bindCell(root, cell) {
    const all = cell.querySelector('[data-matrix-all]');

    if (all instanceof HTMLInputElement && !all.disabled) {
        all.addEventListener('change', () => {
            if (!all.checked) {
                cell.querySelectorAll('[data-matrix-op]').forEach((input) => {
                    if (input instanceof HTMLInputElement) {
                        input.checked = false;
                    }
                });
            }
            sync(cell);
        });
    }

    cell.querySelectorAll('[data-matrix-quick]').forEach((button) => {
        button.addEventListener('click', () => {
            const quick = button.getAttribute('data-matrix-quick');

            if (all instanceof HTMLInputElement) {
                all.checked = false;
            }

            cell.querySelectorAll('[data-matrix-op]').forEach((input) => {
                if (input instanceof HTMLInputElement) {
                    input.checked = quick === 'read' && READ_ONLY.includes(input.dataset.matrixOp ?? '');
                }
            });
            sync(cell);
            const form = cell.closest('form');
            (form ?? root).dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
}

/** Lower case without accents: "notíc" and "notic" both find "Notícies". */
function fold(text) {
    return String(text).normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
}

function granted(row) {
    return Array.from(row.querySelectorAll('input[type="checkbox"]')).some((input) => input.checked);
}

/**
 * Shows the rows that match the search (every word) and, with the switch, hold something.
 */
function filter(root) {
    const search = root.querySelector('[data-matrix-search]');
    const onlyGranted = root.querySelector('[data-matrix-granted]');
    const words = fold(search instanceof HTMLInputElement ? search.value : '').split(/\s+/).filter((word) => word !== '');
    const grantedOnly = onlyGranted instanceof HTMLInputElement && onlyGranted.checked;
    let visible = 0;

    root.querySelectorAll('[data-matrix-block]').forEach((block) => {
        let shown = 0;

        block.querySelectorAll('[data-matrix-row]').forEach((row) => {
            const text = fold(row.getAttribute('data-search') ?? '');
            const match = words.every((word) => text.includes(word)) && (!grantedOnly || granted(row));
            row.hidden = !match;
            shown += match ? 1 : 0;
        });

        block.hidden = shown === 0;
        visible += shown;
    });

    const empty = root.querySelector('[data-matrix-empty]');

    if (empty instanceof HTMLElement) {
        empty.classList.toggle('d-none', visible > 0);
    }

    const count = root.querySelector('[data-matrix-count]');

    if (count instanceof HTMLElement) {
        count.textContent = words.length > 0 || grantedOnly ? (count.dataset.template ?? '{0}').split('{0}').join(String(visible)) : '';
    }
}

export function mount(root) {
    root.querySelectorAll('[data-matrix-cell]').forEach((cell) => bindCell(root, cell));

    const search = root.querySelector('[data-matrix-search]');
    const onlyGranted = root.querySelector('[data-matrix-granted]');
    let timer = 0;

    if (search instanceof HTMLInputElement) {
        search.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => filter(root), 150);
        });
        // Enter in the search box must not submit anything.
        search.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });
    }

    if (onlyGranted instanceof HTMLInputElement) {
        onlyGranted.addEventListener('change', () => filter(root));
    }

    const select = root.querySelector('[data-matrix-group]');

    if (select instanceof HTMLSelectElement && select.form !== null) {
        const button = select.form.querySelector('[data-matrix-group-submit]');

        if (button instanceof HTMLElement) {
            button.classList.add('visually-hidden');
        }

        select.addEventListener('change', () => select.form?.requestSubmit());
    }
}
