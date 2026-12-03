/**
 * Row action menus of kpcrudy lists ("⋯", `Crud::rowActionsMenu()`, D-60-01).
 *
 * kpcrudy draws the menu as a `<details class="kp-menu">` whose list is absolutely positioned.
 * Inside the list's `.table-responsive` (overflow: auto) the open list is clipped and the table
 * gets its own scroll bar, most visibly when the list has one or two rows. While a menu is open
 * this places its list with `position: fixed` next to its button (below it, or above it when it
 * does not fit), so it opens over the page; it follows scrolling and resizing, closes with
 * Escape (focus back on the button) and keeps kpcrudy's own behaviour (one menu open at a time,
 * a click outside closes it). Styles are set through the CSSOM (no `style` attribute, CSP).
 */

const MENU = 'details.kp-menu';
const LIST = '.kp-menu-list';
const GAP = 4; // px between the button and the list
const MARGIN = 8; // px kept free from the edges of the window

/** The list of an open menu, placed over the page. */
function place(menu) {
    const summary = menu.querySelector(':scope > summary');
    const list = menu.querySelector(`:scope > ${LIST}`);
    if (summary === null || list === null) {
        return;
    }

    const box = summary.getBoundingClientRect();
    const viewportWidth = document.documentElement.clientWidth;
    const viewportHeight = document.documentElement.clientHeight;

    Object.assign(list.style, {
        position: 'fixed',
        right: 'auto',
        bottom: 'auto',
        marginTop: '0',
        maxHeight: '',
        overflowY: '',
    });

    const width = list.offsetWidth;
    const height = list.offsetHeight;
    const below = viewportHeight - box.bottom - GAP - MARGIN;
    const above = box.top - GAP - MARGIN;
    const openUp = height > below && above > below;
    const room = Math.max(openUp ? above : below, 80);

    if (height > room) {
        list.style.maxHeight = `${room}px`;
        list.style.overflowY = 'auto';
    }

    const shown = Math.min(height, room);
    const top = openUp ? box.top - GAP - shown : box.bottom + GAP;
    // Aligned with the button's right edge (as kpcrudy does), kept inside the window.
    let left = box.right - width;
    left = Math.min(left, viewportWidth - width - MARGIN);
    left = Math.max(left, MARGIN);

    list.style.top = `${Math.round(top)}px`;
    list.style.left = `${Math.round(left)}px`;
    list.dataset.kpPlacement = openUp ? 'top' : 'bottom';
}

/** Back to kpcrudy's own positioning. */
function reset(menu) {
    const list = menu.querySelector(`:scope > ${LIST}`);
    if (list === null) {
        return;
    }
    for (const property of ['position', 'top', 'left', 'right', 'bottom', 'marginTop', 'maxHeight', 'overflowY']) {
        list.style[property] = '';
    }
    delete list.dataset.kpPlacement;
}

function openMenus(root = document) {
    return root.querySelectorAll(`${MENU}[open]`);
}

let bound = false;

/**
 * Starts the behaviour for the whole document (idempotent). `toggle` does not bubble, so it is
 * listened to in the capture phase; menus added later (kpcrudy reloads, AJAX) need nothing more.
 */
export function initRowMenus(root = document) {
    if (bound) {
        return;
    }
    bound = true;

    root.addEventListener('toggle', (event) => {
        const menu = event.target;
        if (!(menu instanceof HTMLDetailsElement) || !menu.matches(MENU)) {
            return;
        }
        if (menu.open) {
            // One menu open at a time (kpcrudy only closes the others on a click).
            openMenus(root).forEach((other) => {
                if (other !== menu) {
                    other.open = false;
                }
            });
            place(menu);
        } else {
            reset(menu);
        }
    }, true);

    const follow = () => openMenus(root).forEach(place);
    window.addEventListener('resize', follow);
    // Any scrolling container (the page, the table, the sidebar) moves the button.
    root.addEventListener('scroll', follow, true);

    root.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        openMenus(root).forEach((menu) => {
            menu.open = false;
            const summary = menu.querySelector(':scope > summary');
            if (summary !== null && menu.contains(document.activeElement)) {
                summary.focus();
            }
        });
    });
}
