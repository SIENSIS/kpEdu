<?php

declare(strict_types=1);

namespace Tests\Feature\Themes;

use CodeIgniter\I18n\Time;
use Config\Services;
use Modules\Auth\Tests\AuthTestCase;
use Modules\Core\Theme\ThemeRegistry;

/**
 * The school's theme, `themes/caparrella` (child of `default`, D-56-01): its own public layout with
 * the top bar (contact lines, the contact page, the `social` menu) and the side menu, the school's
 * colour and logo, the parent's CSS before its own, the footer in columns with the address, and no
 * inline code (strict CSP).
 *
 * @internal
 */
final class CaparrellaThemeTest extends AuthTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ThemeRegistry::reset();
        setting()->set('Theme.public', 'caparrella');
        Services::resetSingle('theme');
        service('routes')->loadRoutes();
    }

    protected function tearDown(): void
    {
        setting()->forget('Theme.public');
        Services::resetSingle('theme');
        ThemeRegistry::reset();
        parent::tearDown();
    }

    public function testTheThemeIsAChildOfTheDefaultThemeWithItsOwnPublicLayout(): void
    {
        $registry = new ThemeRegistry();
        $this->assertSame(['caparrella', 'default'], $registry->chain('caparrella'));
        $this->assertFileExists(ROOTPATH . 'themes/caparrella/Views/layouts/public.php');
        $this->assertFileExists(ROOTPATH . 'themes/caparrella/Assets/img/logo.webp');
        $this->assertSame([64, 64], array_slice(getimagesize(ROOTPATH . 'themes/caparrella/Assets/img/favicon.png') ?: [], 0, 2));
        $this->assertSame([512, 512], array_slice(getimagesize(ROOTPATH . 'themes/caparrella/Assets/img/app-icon.png') ?: [], 0, 2));
        $this->assertFileDoesNotExist(ROOTPATH . 'themes/caparrella/Views/layouts/backend.php', 'the back office keeps the parent\'s layout');
    }

    public function testThePublicPagesHaveTheTopBarTheSideMenuAndTheFooter(): void
    {
        $now = Time::now()->toDateTimeString();
        $db  = db_connect();
        $db->table('menus')->insert(['name' => 'Xarxes', 'location' => 'social', 'created_at' => $now, 'updated_at' => $now]);
        $menu = (int) $db->insertID();
        $db->table('menu_items')->insert(['menu_id' => $menu, 'parent_id' => null, 'position' => 10, 'type' => 'url', 'value' => 'https://www.instagram.com/example/', 'icon' => 'bi bi-instagram', 'target' => '_blank', 'css_class' => '', 'visibility' => 'all', 'created_at' => $now, 'updated_at' => $now]);
        $db->table('menu_item_translations')->insert(['item_id' => (int) $db->insertID(), 'locale' => 'ca', 'label' => 'Instagram']);
        (new \Modules\Core\Modules\CacheInvalidator())->invalidate(['menus']);

        $response = $this->send('GET', 'news');
        $response->assertOK();
        $html = (string) $response->response()->getBody();
        $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'); // attributes are escaped (esc(..., 'attr'))

        // Top bar: the contact lines (an e-mail and a phone become links) and the social menu.
        $this->assertStringContainsString('class="site-topbar"', $html);
        // The account link and the switches are at the end of the menu bar (side panel below xl),
        // not in the top bar: their menus would open behind the sticky header (session 58).
        $this->assertStringNotContainsString('site-topbar-tools', $html);
        $this->assertMatchesRegularExpression('~<div class="site-menu-tools d-flex[^"]*">\s*(?:<!--[^>]*-->\s*)?<ul class="navbar-nav[^"]*site-account-link">~', $html);
        $this->assertStringContainsString('href="mailto:iescaparrella@iescaparrella.cat"', $text);
        $this->assertMatchesRegularExpression('#href="tel:(\+34)?973288180"#', $text);
        $this->assertStringContainsString('https://www.instagram.com/example/', $text);
        $this->assertStringContainsString('class="bi bi-instagram"', $text);

        // Header: the logo and the button of the side menu (offcanvas) with the primary menu.
        $this->assertStringContainsString('themes/caparrella/img/logo.webp', $text);
        // The school's icons (the logo's emblem; options `favicon` and `appIcon`), not favicon.ico.
        $this->assertMatchesRegularExpression('~<link rel="icon" href="[^"]*themes/caparrella/img/favicon\.png">~', $text);
        $this->assertMatchesRegularExpression('~<link rel="apple-touch-icon" href="[^"]*themes/caparrella/img/app-icon\.png">~', $text);
        $this->assertStringContainsString('data-bs-toggle="offcanvas"', $html);
        $this->assertStringContainsString('id="site-menu"', $html);
        // The search in the bar (from xl): a magnifier, the label of the field it opens (session 58).
        $this->assertMatchesRegularExpression('~<form class="site-search-inline[^"]*"[^>]*method="get"[^>]*>\s*<label class="site-search-icon" for="site-search-inline-q"[^>]*><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">[^<]+</span></label>\s*<input[^>]*id="site-search-inline-q"[^>]*name="q"~', $html);

        // Colours and styles: the school's primary colour, the parent's CSS then the theme's.
        $this->assertStringContainsString('--bs-primary: #4553a8;', $html);
        $this->assertStringContainsString('--cap-topbar-bg: #161a36;', $html);
        $this->assertLessThan(strpos($html, 'themes/caparrella/css/theme.css'), strpos($html, 'themes/default/css/theme.css'));

        // The school's fonts, served by the site (vendored, OFL), before the theme's styles.
        foreach (['open-sans', 'montserrat', 'abel'] as $font) {
            $this->assertStringContainsString('assets/vendor/' . $font . '/fonts.css', $text);
            $this->assertLessThan(strpos($text, 'themes/caparrella/css/theme.css'), strpos($text, 'assets/vendor/' . $font . '/fonts.css'));
        }

        // Footer: the address column of the theme's default.
        $this->assertStringContainsString('Partida Caparrella 98', $html);

        // Strict CSP: no inline scripts, handlers or styles.
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bnonce=)(?![^>]*\bsrc=)(?![^>]*type="application\/json")[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/', $html);
    }
    public function testTheImageOptionsAreClassesOfTheBodyAndPhotosKeepTheirColoursByDefault(): void
    {
        // Defaults (D-65-01): a soft layer on the carousel, no tint on the cards.
        $html = (string) $this->send('GET', 'news')->response()->getBody();
        $this->assertMatchesRegularExpression('~<body class="[^"]*\btheme-caparrella cap-overlay-soft cap-tint-none\b~', $html);

        foreach ([['none', 'brand'], ['brand', 'none'], ['soft', 'brand']] as [$overlay, $tint]) {
            setting()->set('Theme.imageOverlay', $overlay, 'theme:caparrella');
            setting()->set('Theme.imageTint', $tint, 'theme:caparrella');
            Services::resetSingle('theme');
            $html = (string) $this->send('GET', 'news')->response()->getBody();
            $this->assertStringContainsString('cap-overlay-' . $overlay . ' cap-tint-' . $tint, $html);
            $this->assertDoesNotMatchRegularExpression('/\sstyle="/', $html);
        }
        setting()->forget('Theme.imageOverlay', 'theme:caparrella');
        setting()->forget('Theme.imageTint', 'theme:caparrella');

        // Only the allowed values reach the class attribute.
        $this->assertSame('cap-overlay-soft cap-tint-none', \Themes\Caparrella\Theme::imageClasses('x" onload="y', null));
        $this->assertSame('cap-overlay-none cap-tint-brand', \Themes\Caparrella\Theme::imageClasses('none', 'brand'));

        // The stylesheet: no luminosity blend unless an option asks for the brand look.
        $css = (string) file_get_contents(ROOTPATH . 'themes/caparrella/Assets/css/theme.css');
        foreach (preg_split('/\}/', $css) ?: [] as $rule) {
            if (str_contains($rule, 'mix-blend-mode: luminosity') || str_contains($rule, 'grayscale(1)')) {
                $this->assertMatchesRegularExpression('/\.cap-(overlay|tint)-brand\b/', $rule);
            }
        }
    }
}
