// The permission matrix one group at a time (D-64-01): switching group (`?group=`), the
// client-side search and "Show only granted", the unsaved-changes warning when leaving with
// changes, the read-only comparison; axe and no horizontal overflow at every width.
import { test, expect, checkPage, backend, axe } from './support.mjs';

test('one group, search and only granted', async ({ page }) => {
    await checkPage(page, backend('users/permissions?group=editor'), 'matrix-editor', {
        ready: (p) => p.waitForFunction(() => document.documentElement.dataset.app === 'ready'),
    });

    // Only the chosen group is on the page.
    await expect(page.locator('input[name="group"]')).toHaveValue('editor');
    await expect(page.locator('input[name="grants[user][]"]')).toHaveCount(0);
    const rows = page.locator('[data-matrix-row]');
    const total = await rows.count();
    expect(total).toBeGreaterThan(5);

    // Search: every word, without accents.
    await page.locator('[data-matrix-search]').fill('notic');
    await expect.poll(async () => page.locator('[data-matrix-row]:visible').count()).toBeLessThan(total);
    await expect(page.locator('[data-matrix-row]:visible').first()).toBeVisible();
    await expect(page.locator('[data-matrix-count]')).not.toBeEmpty();
    await page.locator('[data-matrix-search]').fill('zzzz-nothing');
    await expect(page.locator('[data-matrix-empty]')).toBeVisible();
    expect(await axe(page)).toEqual([]);
    await page.locator('[data-matrix-search]').fill('');
    await expect.poll(async () => page.locator('[data-matrix-row]:visible').count()).toBe(total);

    // Only granted: the rows left all have something ticked.
    await page.locator('[data-matrix-granted]').check();
    const shown = page.locator('[data-matrix-row]:visible');
    await expect.poll(async () => shown.count()).toBeLessThanOrEqual(total);
    const counts = await shown.evaluateAll((items) => items.map((row) => row.querySelectorAll('input[type=checkbox]:checked').length));
    expect(counts.every((count) => count > 0)).toBe(true);
    expect(await axe(page)).toEqual([]);
});

test('switching group and the unsaved-changes warning', async ({ page }) => {
    await page.goto(backend('users/permissions?group=editor'));
    await page.waitForFunction(() => document.documentElement.dataset.app === 'ready');

    // Another group through the tabs (or the select with many groups).
    const tab = page.locator('.nav-tabs a', { hasText: /^\s*User\s*$/ });
    if (await tab.count()) {
        await tab.click();
    } else {
        await page.selectOption('[data-matrix-group]', 'user');
    }
    await expect(page).toHaveURL(/group=user/);
    await expect(page.locator('input[name="group"]')).toHaveValue('user');

    // A change, then leaving: the browser asks first (beforeunload).
    const box = page.locator('[data-matrix-row] input[data-matrix-op]:not([disabled])').first();
    await box.click();
    let asked = false;
    page.once('dialog', async (dialog) => {
        asked = dialog.type() === 'beforeunload';
        await dialog.dismiss();
    });
    await page.locator('.nav-tabs a', { hasText: /^\s*Editor\s*$/ }).click({ noWaitAfter: true }).catch(() => {});
    await expect.poll(() => asked).toBe(true);
    await expect(page).toHaveURL(/group=user/);
});

test('read-only comparison of every group', async ({ page }) => {
    await checkPage(page, backend('users/permissions?compare=1'), 'matrix-compare');
    await expect(page.locator('input[name^="grants["]')).toHaveCount(0);
});
