// The Caparrella theme's image options and palette (session 65, D-65-01): with Caparrella as the
// public theme, the public pages of the demo data pass axe (contrast of the palette in light and
// dark) at every width; the option "Carousel image overlay" (none / soft / brand) changes the
// carousel through a class of <body>, never an inline style. The public theme and the options are
// set in Settings › Theme as the administrator and put back afterwards.
import { test, expect, checkPage, backend } from './support.mjs';

const OPTIONS = { public: 'caparrella', imageOverlay: 'soft', imageTint: 'none' };

/** Saves the public theme and Caparrella's image options in Settings › Theme. */
async function saveTheme(browser, baseURL, values) {
    const context = await browser.newContext({ baseURL, storageState: 'writable/e2e/admin.json', locale: 'ca-ES' });
    const page = await context.newPage();
    await page.goto(backend('settings/theme?theme=caparrella'));
    await page.selectOption('select[name="Theme-public"]', values.public);
    await page.selectOption('select[name="option-imageOverlay"]', values.imageOverlay);
    await page.selectOption('select[name="option-imageTint"]', values.imageTint);
    // "Primary colour in dark mode" not set (a site that saved the tab before D-65-02 stored black).
    const dark = page.locator('input[name="option-primaryColorDark"]');
    if (await dark.count()) await dark.fill('');
    await Promise.all([page.waitForLoadState('networkidle'), page.locator('#main form button[type=submit]').last().click()]);
    await expect(page.locator('.alert-danger')).toHaveCount(0);
    await context.storageState({ path: 'writable/e2e/admin.json' });
    await context.close();
}

/** Scrolls through the page so lazy images load before checks and screenshots. */
async function loadLazyImages(page) {
    await page.evaluate(async () => {
        for (let y = 0; y < document.body.scrollHeight; y += 400) {
            window.scrollTo(0, y);
            await new Promise((resolve) => setTimeout(resolve, 30));
        }
        window.scrollTo(0, 0);
    });
    await page.waitForLoadState('networkidle');
}

test.describe.serial('Caparrella theme', () => {
    test.use({ storageState: { cookies: [], origins: [] } });

    test.beforeAll(async ({ browser }, info) => {
        await saveTheme(browser, info.project.use.baseURL, OPTIONS);
    });

    test.afterAll(async ({ browser }, info) => {
        await saveTheme(browser, info.project.use.baseURL, { public: 'default', imageOverlay: 'soft', imageTint: 'none' });
    });

    for (const [url, name] of [['/', 'home'], ['/portada-seccions', 'sections-home'], ['/mes-seccions', 'more-sections'], ['/news', 'news']]) {
        test(`public page ${url} (palette, AA contrast)`, async ({ page }) => {
            const response = await page.request.get(url);
            test.skip(response.status() === 404, 'No demo data.');
            await checkPage(page, url, `caparrella-${name}`, { ready: loadLazyImages });
            await expect(page.locator('body')).toHaveClass(/\btheme-caparrella\b.*\bcap-overlay-soft\b.*\bcap-tint-none\b/);
        });
    }

    test('the overlay option changes the carousel by a class, without inline styles', async ({ page, browser }, info) => {
        const response = await page.request.get('/mes-seccions');
        test.skip(response.status() === 404, 'No Pages demo data.');
        const wide = info.project.use.viewport.width >= 992;

        for (const overlay of ['none', 'soft', 'brand']) {
            await saveTheme(browser, info.project.use.baseURL, { ...OPTIONS, imageOverlay: overlay });
            await checkPage(page, '/mes-seccions', `caparrella-carousel-${overlay}`);
            await expect(page.locator('body')).toHaveClass(new RegExp(`\\bcap-overlay-${overlay}\\b`));
            expect(await page.locator('[data-section-type="pages.carousel"] [style]').count(), 'no inline style').toBe(0);

            // A slide with text: soft draws a gradient (on wide screens) instead of the flat layer.
            const layer = await page.locator('.kp-carousel-slide .kp-hero-overlay').first()
                .evaluate((el) => ({ image: getComputedStyle(el).backgroundImage, color: getComputedStyle(el).backgroundColor }));
            if (overlay === 'soft') {
                if (wide) expect(layer.image).toContain('linear-gradient');
                else expect(layer.color).toBe('rgba(8, 12, 20, 0.72)');
            } else {
                expect(layer.image).toBe('none');
                expect(layer.color).toBe('rgba(8, 12, 20, 0.62)'); // the section's own overlay (dark)
            }

            // A slide without text (as the imported slider's): the photo as it is, except brand.
            const photo = await page.locator('.kp-carousel-slide').first().evaluate((slide) => {
                slide.querySelector('.kp-hero-body')?.remove();
                const image = slide.querySelector('.kp-hero-bg');
                const layer = slide.querySelector('.kp-hero-overlay');
                return { blend: getComputedStyle(image).mixBlendMode, layer: getComputedStyle(layer).display };
            });
            expect(photo.blend).toBe(overlay === 'brand' ? 'luminosity' : 'normal');
            expect(photo.layer).toBe(overlay === 'brand' ? 'block' : 'none');
        }
        await saveTheme(browser, info.project.use.baseURL, OPTIONS);
    });

    test('the section\'s colour over the image wins over the theme option (D-66-01)', async ({ page, browser }, info) => {
        const response = await page.request.get('/mes-seccions');
        test.skip(response.status() === 404, 'No Pages demo data.');
        const expected = {
            none: { display: 'block', color: 'rgba(0, 0, 0, 0)' },
            dark: { display: 'block', color: 'rgba(8, 12, 20, 0.62)' },
            light: { display: 'block', color: 'rgba(255, 255, 255, 0.86)' },
        };

        for (const overlay of ['none', 'soft', 'brand']) {
            await saveTheme(browser, info.project.use.baseURL, { ...OPTIONS, imageOverlay: overlay });
            await page.goto('/mes-seccions', { waitUntil: 'networkidle' });

            // A slide without text (the imported slider's) with each value of the section.
            for (const [value, want] of Object.entries(expected)) {
                const layer = await page.locator('.kp-carousel-slide').first().evaluate((slide, cls) => {
                    slide.querySelector('.kp-hero-body')?.remove();
                    slide.className = slide.className.replace(/\bkp-overlay-\w+/, `kp-overlay-${cls}`);
                    const image = slide.querySelector('.kp-hero-bg');
                    const el = slide.querySelector('.kp-hero-overlay');
                    return { display: getComputedStyle(el).display, color: getComputedStyle(el).backgroundColor, blend: getComputedStyle(image).mixBlendMode };
                }, value);
                expect(layer, `${overlay} / ${value}`).toEqual({ ...want, blend: 'normal' });
            }

            // primary: the theme's primary colour, not the option's look.
            const primary = await page.locator('.kp-carousel-slide').first().evaluate((slide) => {
                slide.className = slide.className.replace(/\bkp-overlay-\w+/, 'kp-overlay-primary');
                const el = slide.querySelector('.kp-hero-overlay');
                return { display: getComputedStyle(el).display, color: getComputedStyle(el).backgroundColor };
            });
            expect(primary.display).toBe('block');
            expect(primary.color).not.toBe('rgba(0, 0, 0, 0)');
        }
        await saveTheme(browser, info.project.use.baseURL, OPTIONS);
    });

    test('the tint option greys the cards and logos only with brand', async ({ page, browser }, info) => {
        const response = await page.request.get('/portada-seccions');
        test.skip(response.status() === 404, 'No Pages demo data.');

        for (const tint of ['none', 'brand']) {
            await saveTheme(browser, info.project.use.baseURL, { ...OPTIONS, imageTint: tint });
            await page.goto('/portada-seccions', { waitUntil: 'networkidle' });
            await expect(page.locator('body')).toHaveClass(new RegExp(`\\bcap-tint-${tint}\\b`));
            const image = page.locator('[data-section-type="pages.cards"] .kp-card-image').first();
            test.skip(await image.count() === 0, 'No cards with images.');
            expect(await image.evaluate((el) => getComputedStyle(el).mixBlendMode)).toBe(tint === 'brand' ? 'luminosity' : 'normal');
        }
        await saveTheme(browser, info.project.use.baseURL, OPTIONS);
    });
});
