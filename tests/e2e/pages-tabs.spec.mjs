// Every page is built from sections, with a "Page" tab (session 67, D-67-01): the editor's tabs
// at every width and colour mode (axe, CSP, overflow), and once at desktop width the whole flow:
// new page → its first Text section → "Page" tab (meta description) → preview.
import { test, expect, checkPage, backend } from './support.mjs';

test('the editor tabs: Content, Page and Revisions', async ({ page }) => {
    await page.goto(backend('pages'));
    const href = await page.locator('tr', { hasText: 'Qui som' }).locator('a[href*="/sections"]').first().getAttribute('href');
    test.skip(!href, 'No demo pages (php spark modules:demo Pages).');

    await checkPage(page, href, 'pages-tab-content');
    await expect(page.locator('[data-page-tab="content"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('form[action$="/sections/layout"]')).toHaveCount(0);

    await checkPage(page, await page.locator('[data-page-tab="page"]').getAttribute('href'), 'pages-tab-page');
    await expect(page.locator('[data-page-tab="page"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('input[name="show_title"][type="checkbox"]')).toHaveCount(1);
    await expect(page.locator('[name="kp_tr[ca][body]"]')).toHaveCount(0);
    await expect(page.locator('.kp-page-tabs')).toHaveCount(1);
});

test('create a page: title, Text section, meta description, preview', async ({ page }) => {
    test.skip(test.info().project.name !== 'desktop-light', 'Once, at desktop width.');
    const title = `Pàgina e2e ${Date.now()}`;

    await checkPage(page, backend('pages/add'), 'pages-new');
    await expect(page.locator('[name="kp_tr[ca][body]"]')).toHaveCount(0);
    await page.fill('input[name="kp_tr[ca][title]"]', title);
    await Promise.all([page.waitForURL(/\/sections\/new\/pages\.text$/), page.locator('#main form button[type=submit]').first().click()]);

    // The first Text section.
    await page.locator('[data-component="core/forms/editor"] .ql-editor, [contenteditable="true"]').first().click();
    await page.keyboard.type('Horari de secretaria: de 9 a 13 h.');
    await Promise.all([page.waitForURL(/\/sections#section-\d+$/), page.locator('.kp-section-editor button[type=submit]').click()]);
    const editor = page.url().replace(/#.*$/, '');

    // The "Page" tab: the meta description.
    await page.click('[data-page-tab="page"]');
    await page.fill('textarea[name="kp_tr[ca][meta_description]"]', 'Horari de la secretaria del centre');
    await Promise.all([page.waitForLoadState('networkidle'), page.locator('#main form button[type=submit]').first().click()]);

    // The preview shows the title on top, the text and the meta description.
    await page.goto(editor);
    const preview = await page.locator('a[target="_blank"][href*="/pages/preview/"]').first().getAttribute('href');
    await page.goto(preview);
    await expect(page.locator('main h1')).toHaveText(title);
    await expect(page.locator('main')).toContainText('Horari de secretaria');
    await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', 'Horari de la secretaria del centre');
});
