// Users: CSV import with a preview (D-63-01), bulk actions on the list, masked ids (D-63-02).
// The import screen needs a recent re-authentication: when the stored session is older than its
// window, the spec confirms the password (E2E_PASSWORD) like a person would.
import { test, expect, checkPage, backend, axe } from './support.mjs';

async function reauthenticate(page) {
    if (/\/auth\/reauth/.test(page.url())) {
        await page.fill('#password', process.env.E2E_PASSWORD ?? '');
        await Promise.all([page.waitForURL((url) => !/\/auth\/reauth/.test(url.pathname)), page.click('form[action$="auth/reauth"] button[type=submit]')]);
    }
}

async function openImport(page) {
    await page.goto(backend('users/import-csv'));
    await reauthenticate(page);
    await expect(page).toHaveURL(/users\/import-csv/);
}

test('users list: import button, bulk actions and masked ids', async ({ page }) => {
    await checkPage(page, backend('users'), 'users-list-bulk');

    await expect(page.locator(`a[href$="users/import-csv"]`)).toHaveCount(1);
    const options = await page.locator('select[name=action] option').evaluateAll((items) => items.map((item) => item.value));
    for (const action of ['bulkban', 'bulkunban', 'bulkdeactivate', 'bulkactivate', 'bulkforcereset', 'bulklogout', 'bulkinvite', 'bulkgroups']) {
        expect(options, action).toContain(action);
    }

    // No Users URL carries a numeric id (D-63-02).
    const hrefs = await page.locator('a[href*="/users/"]').evaluateAll((links) => links.map((link) => link.getAttribute('href')));
    for (const href of hrefs) {
        expect(href, href).not.toMatch(/\/users\/(?:show|edit|access|op\/[a-z0-9]+)\/\d+(?:$|[?#/])/);
    }
});

test('import: upload, preview of every row, nothing saved until confirmed', async ({ page }) => {
    await openImport(page);
    expect(page.cspViolations).toEqual([]);
    expect(await axe(page)).toEqual([]);
    await page.screenshot({ path: `writable/e2e/screenshots/${test.info().project.name}/users-import-form.png` });

    const stamp = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
    const csv = [
        'email,username,first_name,last_name,groups,password,must_change,active',
        `e2e.invited.${stamp}@example.com,,Iris,Mas,editor,,,`,
        `e2e.password.${stamp}@example.com,,Pere,Vila,,Violet-Harbour-Lantern-42,1,1`,
        'admin@example.com,,,,,,,',
        'not-an-email,,,,,,,',
        `e2e.group.${stamp}@example.com,,,,nosuchgroup,,,`,
    ].join('\n');
    await page.setInputFiles('#import-file', { name: 'users.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await Promise.all([page.waitForLoadState('networkidle'), page.click('form[enctype] button[type=submit]')]);

    await expect(page.locator('[data-import-row="create"]')).toHaveCount(2);
    await expect(page.locator('[data-import-row="skip"]')).toHaveCount(1);
    await expect(page.locator('[data-import-row="error"]')).toHaveCount(2);
    expect(page.cspViolations).toEqual([]);
    expect(await axe(page)).toEqual([]);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    await page.screenshot({ path: `writable/e2e/screenshots/${test.info().project.name}/users-import-preview.png`, fullPage: true });

    // Confirm once (desktop light): the accounts exist afterwards.
    if (test.info().project.name !== 'desktop-light') return;
    await Promise.all([page.waitForURL(/\/users(\?|$)/), page.click('form[action$="import-csv/confirm"] button[type=submit]')]);
    // "2 accounts created, N invitations sent" (N is 0 on a demo site without a mail server: the
    // invitation stays pending and can be sent again from the list).
    await expect(page.locator('.alert-success, .toast').first()).toContainText(/^\s*2\b/);
});

test('bulk groups screen', async ({ page }) => {
    test.skip(test.info().project.name !== 'desktop-light', 'Once.');
    await page.goto(backend('users'));
    const boxes = page.locator('input[type=checkbox][name="ids[]"]');
    test.skip(await boxes.count() < 2, 'Not enough users.');
    // Select a non-admin row: the demo editor and user accounts.
    for (const name of ['editor', 'usuari']) {
        const row = page.locator('tr', { hasText: `${name}@example.com` }).first();
        if (await row.count()) await row.locator('input[type=checkbox][name="ids[]"]').check();
    }
    await page.selectOption('select[name=action]', 'bulkgroups');
    await page.locator('select[name=action]').evaluate((select) => select.form.requestSubmit());
    await page.waitForLoadState('networkidle');
    await reauthenticate(page);
    await expect(page).toHaveURL(/users\/bulk-groups/);
    expect(await axe(page)).toEqual([]);
});
