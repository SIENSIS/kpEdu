// The password strength meter (core/forms/password-strength.js, docs/frontend.md "Password
// strength", D-62-01): the estimator's rules (imported in Node), and the meter on the profile
// password form, the new user form (kpcrudy) and the password reset form: it appears under the
// new password only (not under the confirmation nor the current password), updates while typing,
// is announced (aria-live), shows the server's minimum length, and axe passes; the login form
// (current-password) has none.
import { test, expect, checkPage, backend, axe } from './support.mjs';
import { readFileSync, existsSync } from 'node:fs';
import { createHash, randomBytes } from 'node:crypto';
import { estimate } from '../../modules/Core/Assets/js/forms/password-estimate.js';

const common = new Set(JSON.parse(readFileSync('modules/Core/Assets/data/common-passwords.json', 'utf8')));

test.describe('estimator', () => {
    test.beforeEach(() => {
        test.skip(test.info().project.name !== 'desktop-light', 'Pure JavaScript: once.');
    });

    test('a common password scores 0', () => {
        for (const password of ['password', 'Password123!', 'P@ssw0rd!', 'qwerty123', 'iloveyou']) {
            const result = estimate(password, { common, min: 8 });
            expect(result.score, password).toBe(0);
            expect(result.hint, password).toBe('common');
        }
    });

    test('a long passphrase scores 4', () => {
        for (const password of ['correct horse battery staple', 'el gat menja peix blau', 'Quatre paraules ben llargues']) {
            expect(estimate(password, { common, min: 8 }).score, password).toBe(4);
        }
    });

    test("the user's email in the password lowers the score", () => {
        const password = 'marta.serra@example.com2026';
        const alone = estimate(password, { common, min: 8 });
        const withUser = estimate(password, { common, min: 8, user: ['marta.serra@example.com', 'mserra'] });
        expect(alone.score).toBeGreaterThanOrEqual(3);
        expect(withUser.score).toBeLessThan(alone.score);
        expect(withUser.hint).toBe('personal');
        expect(estimate('mserra2026', { common, min: 8, user: ['mserra'] }).score).toBe(0);
    });

    test('repeats, sequences and keyboard rows count as one character', () => {
        for (const password of ['aaaaaaaaaaaa', '123456789012', 'qwertyuiop', 'abcdefghijkl', 'zyxwvutsrq']) {
            const result = estimate(password, { common, min: 8 });
            expect(result.score, password).toBe(0);
        }
    });

    test('below the minimum length the score is at most 1, and empty is 0 without a hint', () => {
        const short = estimate('kT9#mQ2$', { common, min: 12 });
        expect(short.meetsMin).toBe(false);
        expect(short.score).toBeLessThanOrEqual(1);
        expect(estimate('', { common, min: 8 })).toMatchObject({ score: 0, hint: null, meetsMin: false });
    });
});

async function checkMeter(page, field, { min = true } = {}) {
    const input = page.locator(field);
    const meter = page.locator(`[data-strength-field="${await input.getAttribute('id')}"]`);
    await expect(meter).toHaveCount(1);
    await expect(meter.locator('[aria-live="polite"]')).toHaveCount(1);
    await expect(meter.locator('.password-strength-bar')).toHaveAttribute('aria-hidden', 'true');

    if (min) {
        await expect(meter.locator('.password-strength-min')).toBeVisible();
        await expect(meter.locator('.password-strength-min')).not.toHaveClass(/is-met/);
    }

    await input.fill('password1');
    await expect(meter).toHaveAttribute('data-score', '0');
    await expect(meter).toHaveAttribute('data-hint', 'common');
    await expect(meter.locator('.password-strength-label')).not.toBeEmpty();

    await input.fill('');
    await input.pressSequentially('Correct horse battery 42', { delay: 5 });
    await expect(meter).toHaveAttribute('data-score', '4');
    await expect(meter.locator('.password-strength-label')).not.toBeEmpty();

    if (min) {
        await expect(meter.locator('.password-strength-min')).toHaveClass(/is-met/);
    }

    const violations = await axe(page);
    expect(violations, 'axe after typing').toEqual([]);

    return meter;
}

test('profile password form', async ({ page }) => {
    await checkPage(page, backend('profile/password'), 'password-strength-profile');
    await checkMeter(page, '#password');

    // Only under the new password: not the current password nor the confirmation.
    await expect(page.locator('.password-strength')).toHaveCount(1);
    await expect(page.locator('[data-strength-field="password_confirm"], [data-strength-field="current_password"]')).toHaveCount(0);

    // The email of the signed-in user lowers the score.
    const email = await page.locator('input[autocomplete="username"]').inputValue();
    await page.locator('#password').fill(email + '2026');
    await expect(page.locator('[data-strength-field="password"]')).toHaveAttribute('data-hint', 'personal');
});

test('new user form (kpcrudy)', async ({ page }) => {
    await checkPage(page, backend('users/add'), 'password-strength-new-user');
    const id = await page.locator('form input[type="password"][name="password"]').getAttribute('id');
    await checkMeter(page, `#${id}`);
    await expect(page.locator('.password-strength')).toHaveCount(1);

    // The user name typed in the same form counts as the user's own data.
    await page.locator('input[name="username"]').fill('marta.serra');
    await page.locator(`#${id}`).fill('marta.serra.2026');
    await expect(page.locator(`[data-strength-field="${id}"]`)).toHaveAttribute('data-hint', 'personal');
});

test.describe('as a guest', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test('the login form has no meter', async ({ page }) => {
        await page.goto('/login');
        await expect(page.locator('#password')).toHaveAttribute('autocomplete', 'current-password');
        await page.locator('#password').fill('password1');
        await expect(page.locator('.password-strength')).toHaveCount(0);
    });

    test('password reset form', async ({ page }) => {
        // A reset link for the demo administrator, written straight into the demo site's SQLite
        // database (the token only travels by email); removed afterwards, nothing is reset.
        const file = process.env.E2E_DB ?? 'writable/e2e.db';
        test.skip(!existsSync(file), `No SQLite database of the demo site at ${file} (E2E_DB).`);
        const { DatabaseSync } = await import('node:sqlite');
        const db = new DatabaseSync(file);
        const user = db.prepare("SELECT user_id FROM auth_identities WHERE type = 'email_password' AND secret = ?").get(process.env.E2E_USER ?? 'admin@example.com');
        test.skip(!user, 'Administrator not found.');
        const token = randomBytes(24).toString('hex');
        const secret = createHash('sha256').update(token).digest('hex');
        db.prepare("INSERT INTO auth_identities (user_id, type, secret, expires, created_at, updated_at) VALUES (?, 'reset-password', ?, '2099-01-01 00:00:00', datetime('now'), datetime('now'))").run(user.user_id, secret);

        try {
            await checkPage(page, `/reset-password/new?token=${token}`, 'password-strength-reset');
            await checkMeter(page, '#password');
            await expect(page.locator('.password-strength')).toHaveCount(1);
        } finally {
            db.prepare("DELETE FROM auth_identities WHERE type = 'reset-password' AND secret = ?").run(secret);
            db.close();
        }
    });
});
