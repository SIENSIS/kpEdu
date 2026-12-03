// Coherent language on the sign-in screens (session 61, D-61-01): a first visit is in the site's
// default language whatever the browser asks for; the login has a language switch, the choice is
// kept for the next screens; a public page in another language signs in in that language. Every
// width and colour mode; axe and the CSP through checkPage().
import { test, expect, checkPage } from './support.mjs';

test.describe('sign-in language', () => {
    // A guest with a browser in Spanish.
    test.use({ storageState: { cookies: [], origins: [] }, locale: 'es-ES' });

    test('first visit in the default language, then the visitor\'s choice', async ({ page }) => {
        await checkPage(page, '/login', 'login-default-language');
        const lang = await page.locator('html').getAttribute('lang');
        expect(lang, 'not the browser\'s language').not.toBe('es');
        const defaultLang = lang;

        const switchMenu = page.locator('.language-switch').first();
        test.skip(await switchMenu.count() === 0, 'The site offers a single language.');
        // On phones the switch is inside the collapsed menu.
        const toggler = page.locator('.navbar-toggler:visible, [data-site-menu-toggle]:visible').first();
        if (!(await switchMenu.isVisible()) && await toggler.count() > 0) {
            await toggler.click();
        }
        await switchMenu.locator('button').click();
        const spanish = switchMenu.locator('a[hreflang="es"]');
        await expect(spanish).toBeVisible();
        expect(await spanish.getAttribute('href')).toContain('lang=es');
        await spanish.click();
        await page.waitForLoadState('networkidle');

        await expect(page.locator('html')).toHaveAttribute('lang', 'es');
        expect(page.url(), 'the URL is cleaned after storing the choice').not.toContain('lang=');
        await checkPage(page, '/login', 'login-spanish');

        // The choice is kept on the other sign-in screens.
        const forgot = page.locator('#main a[href*="reset-password"], #main a[href*="magic-link"]').first();
        if (await forgot.count() > 0) {
            await forgot.click();
            await page.waitForLoadState('networkidle');
            await expect(page.locator('html')).toHaveAttribute('lang', 'es');
        }

        // And can be changed back.
        await page.goto(`/login?lang=${defaultLang}`);
        await expect(page.locator('html')).toHaveAttribute('lang', defaultLang);
    });

    test('a public page in another language signs in in that language', async ({ page }) => {
        const response = await page.goto('/es/', { waitUntil: 'networkidle' });
        test.skip(response === null || response.status() >= 400, 'Spanish is not offered.');
        const link = page.locator('a[data-account-link="login"]').first();
        test.skip(await link.count() === 0, 'No account link in this theme.');
        expect(await link.getAttribute('href')).toContain('lang=es');
        await page.goto(await link.getAttribute('href'));
        await page.waitForLoadState('networkidle');
        await expect(page.locator('html')).toHaveAttribute('lang', 'es');
    });
});
