// Back-office layout fixes (session 60): the "⋯" row menu of a kpcrudy list with one row opens
// over the page (D-60-01), the checkbox list of a section field stays inside the form (D-60-02),
// and the Files folder toolbar keeps its shape with the details panel open (D-60-03). Every width
// and colour mode; axe and the CSP through checkPage().
import { test, expect, checkPage, axe, backend } from './support.mjs';

const shot = (page, name) => page.screenshot({ path: `writable/e2e/screenshots/${test.info().project.name}/${name}.png`, fullPage: false });

test.describe('kpcrudy row menus', () => {
    test('a one-row list opens its menu over the page', async ({ page }) => {
        // The demo has one reusable block: the list where the menu used to be clipped.
        await checkPage(page, backend('pages/blocks'), 'row-menu-list');
        const menus = page.locator('details.kp-menu');
        test.skip(await menus.count() === 0, 'No reusable block in the demo data.');

        const menu = page.locator('details.kp-menu').first();
        const summary = menu.locator('summary');
        await summary.click();
        await expect(menu).toHaveAttribute('open', '');
        const list = menu.locator('.kp-menu-list');
        await expect(list).toBeVisible();
        // `toggle` fires after the `open` attribute is set: wait for the script to place the list.
        await expect(list).toHaveCSS('position', 'fixed');

        const state = await page.evaluate(() => {
            const open = document.querySelector('details.kp-menu[open] .kp-menu-list');
            const table = open.closest('.table-responsive');
            const items = [...open.children].filter((item) => item.offsetParent !== null);

            return {
                position: getComputedStyle(open).position,
                tableScrolls: table !== null && table.scrollHeight > table.clientHeight + 1,
                // Every item is on top at its centre: nothing clipped or covered.
                reachable: items.every((item) => {
                    const box = item.getBoundingClientRect();
                    const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
                    return hit !== null && (item === hit || item.contains(hit));
                }),
                inWindow: items.every((item) => {
                    const box = item.getBoundingClientRect();
                    return box.left >= 0 && box.right <= document.documentElement.clientWidth;
                }),
                count: items.length,
            };
        });
        expect(state.position).toBe('fixed');
        expect(state.tableScrolls, 'the table gets no scroll bar of its own').toBe(false);
        expect(state.count).toBeGreaterThan(0);
        expect(state.reachable, 'every menu item can be clicked').toBe(true);
        expect(state.inWindow, 'the menu stays inside the window').toBe(true);
        expect(await axe(page)).toEqual([]);
        await shot(page, 'row-menu-open');

        // Escape closes it and gives the focus back to its button.
        await list.locator('a, button').first().focus();
        await page.keyboard.press('Escape');
        await expect(menu).not.toHaveAttribute('open', '');
        await expect(summary).toBeFocused();

        // A click outside closes it (kpcrudy) and the list goes back to the library's positioning.
        await summary.click();
        await page.locator('main h1').first().click();
        await expect(menu).not.toHaveAttribute('open', '');
        expect(await list.evaluate((el) => el.style.position)).toBe('');
    });

    test('the pages list (many rows) keeps working', async ({ page }) => {
        await checkPage(page, backend('pages'), 'row-menu-pages');
        const menu = page.locator('details.kp-menu').last();
        test.skip(await menu.count() === 0, 'No pages.');
        await menu.locator('summary').click();
        const list = menu.locator('.kp-menu-list');
        await expect(list).toBeVisible();
        const box = await list.boundingBox();
        const viewport = page.viewportSize();
        expect(box.y).toBeGreaterThanOrEqual(0);
        expect(box.y + box.height).toBeLessThanOrEqual(viewport.height + 1);
    });
});

test.describe('section editor', () => {
    test('the topics of the contact form section stay inside the form', async ({ page }) => {
        await page.goto(backend('pages'), { waitUntil: 'networkidle' });
        const row = page.locator('.kpcrudy tbody tr', { hasText: 'Escriu-nos' }).first();
        test.skip(await row.count() === 0, 'No "Escriu-nos" demo page (Pages and Contact demo data).');
        const sections = await row.locator('a[href*="/sections"]').first().getAttribute('href');
        test.skip(!sections, 'No sections link.');
        await page.goto(sections, { waitUntil: 'networkidle' });
        // The edit link of the page's first section (`…/pages/<id>/sections/<section id>`).
        const hrefs = await page.locator('main a[href*="/sections/"]').evaluateAll((links) => links.map((a) => a.getAttribute('href')).filter((h) => /\/sections\/\d+$/.test(h)));
        test.skip(hrefs.length === 0, 'The page has no section.');
        await checkPage(page, hrefs[0], 'section-editor-topics');

        const choices = page.locator('fieldset.kp-choices').first();
        test.skip(await choices.count() === 0, 'This section has no choices field.');
        await choices.scrollIntoViewIfNeeded();
        const inside = await choices.evaluate((fieldset) => {
            const container = fieldset.closest('.card') ?? fieldset.parentElement;
            const outer = container.getBoundingClientRect();
            return [...fieldset.querySelectorAll('.form-check')].every((check) => {
                const box = check.getBoundingClientRect();
                return box.left >= outer.left - 0.5 && box.right <= outer.right + 0.5;
            });
        });
        expect(inside, 'every checkbox inside the form').toBe(true);
        const first = choices.locator('input[type="checkbox"]').first();
        const before = await first.isChecked();
        await choices.locator('label').first().click();
        expect(await first.isChecked()).toBe(!before);
        await choices.screenshot({ path: `writable/e2e/screenshots/${test.info().project.name}/section-editor-topics-field.png` });
    });
});

test.describe('file manager', () => {
    test('the folder toolbar keeps its shape with the details panel open', async ({ page }) => {
        await checkPage(page, backend('files'), 'files-toolbar');
        const isPhone = (page.viewportSize()?.width ?? 1440) < 992;
        if (isPhone) {
            await page.locator('[data-fm-toggle-tree]').first().click();
        }
        const folder = page.getByRole('treeitem', { name: 'Documents comuns' });
        test.skip(await folder.count() === 0, 'No Files demo data.');
        await folder.click();
        await page.waitForLoadState('networkidle');

        const actions = page.locator('[data-fm-actions] > button:not(.d-none)');
        await expect(actions.first()).toBeVisible();
        const rows = () => actions.evaluateAll((buttons) => new Set(buttons.map((b) => Math.round(b.getBoundingClientRect().top))).size);
        const crumbsBottom = () => page.locator('[data-fm-crumbs]').evaluate((el) => el.getBoundingClientRect().bottom);
        const firstTop = () => actions.first().evaluate((el) => el.getBoundingClientRect().top);

        expect(await rows(), 'the folder actions on one row').toBe(1);
        expect(await firstTop(), 'the actions under the location').toBeGreaterThanOrEqual(await crumbsBottom() - 1);

        await page.locator('[data-fm-listing] tbody tr, [data-fm-listing] .fm-card').first().locator('a, button').first().click();
        const details = page.locator('[data-fm-details]');
        await expect(details).toBeVisible();

        expect(await rows(), 'still one row with the details panel open').toBe(1);
        expect(await firstTop()).toBeGreaterThanOrEqual(await crumbsBottom() - 1);
        // The folder's own actions never appear in the details panel, and every button has a name.
        await expect(details.locator('[data-fm-new-folder], [data-fm-delete-folder]')).toHaveCount(0);
        for (const button of await actions.all()) {
            expect((await button.getAttribute('title')) ?? (await button.innerText())).not.toBe('');
        }
        expect(await axe(page)).toEqual([]);
        await shot(page, 'files-toolbar-details');
    });
});
