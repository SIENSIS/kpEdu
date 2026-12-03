<?php

declare(strict_types=1);

namespace Themes\Caparrella;

use Modules\Core\Settings\TranslatedText;
use Modules\Core\Theme\ThemeManifest;

/**
 * Theme "Caparrella", child of "default": the look of the old website of Institut Caparrella
 * (www.iescaparrella.cat), whose content the CaparrellaImport module brings in (D-56-01).
 *
 * - A dark indigo top bar with the address, the phones, the e-mail, the contact link and the `social`
 *   menu (option `topbarText`, partial `partials/topbar`).
 * - A white sticky header with the logo, the `primary` menu in the bar from xl widths and in a side
 *   panel ("menú" button) below, and a contact button (its own `public` layout).
 * - A professional palette (the logo's violet blue, deeper, as primary; its green only in small
 *   accents; slate greys, light sections, dark indigo top bar and footer;
 *   owner's design reference docs/design/reference-home-sections.webp), Montserrat headings,
 *   Open Sans text and the Abel top bar (served from `public/assets/vendor/`), images of cards and of
 *   text-free carousel slides at their own ratio (the old banners carry text in the image).
 * - The footer in five columns with the address column (`footerContact`).
 * - A palette from the logo (its violet blue, its green and a warm amber of the old site's banners)
 *   for accents, and photos in their own colours: the carousel's layer (`imageOverlay`) and the
 *   cards' tint (`imageTint`) are options (D-65-01).
 *
 * Everything else (other layouts, partials, components, options) comes from "default".
 */
final class Theme extends ThemeManifest
{
    public string $name    = 'Caparrella';
    public string $version = '1.1.0';
    public string $author  = 'Institut Caparrella';
    public ?string $parent = 'default';

    /** The public layout adds the top bar and the side menu; the others come from the parent. */
    public array $layouts = ['public'];

    /**
     * Loaded after the parent's stylesheets: the school's fonts (vendored, Fontsource, OFL; Latin
     * subsets, `public/assets/vendor/`), then the theme's own styles.
     */
    public array $styles = ['vendor:open-sans/fonts.css', 'vendor:montserrat/fonts.css', 'vendor:abel/fonts.css', 'css/theme.css'];

    /**
     * Redeclared defaults of the parent's options, and the top bar's own options.
     */
    public array $options = [
        'primaryColor'  => ['default' => '#4553a8'],
        'logo'          => ['default' => 'themes/caparrella/img/logo.webp'],
        // The logo's emblem, redrawn from its shapes: the browser tab and the installed app (PWA).
        'favicon'       => ['default' => 'themes/caparrella/img/favicon.png'],
        'appIcon'       => ['default' => 'themes/caparrella/img/app-icon.png'],
        'footerColumns' => ['default' => '5'],
        'footerContact' => ['default' => []], // ThemeCaparrella.defaults.footerContact (constructor)
        'footerText'    => ['default' => '© Institut Caparrella'],
        'topbarText'    => [
            'type'    => 'translated',
            'default' => [], // ThemeCaparrella.defaults.topbarText (constructor)
            'label'   => 'ThemeCaparrella.options.topbarText',
            'help'    => 'ThemeCaparrella.options.topbarTextHelp',
        ],
        'topbarColor'   => [
            'type'    => 'color',
            'default' => '#161a36',
            'css'     => '--cap-topbar-bg',
            'label'   => 'ThemeCaparrella.options.topbarColor',
        ],
        // The layer over the carousel's photos (D-65-01): a class on the page's <body>
        // (`cap-overlay-<value>`, layout `public`), styled by css/theme.css.
        'imageOverlay' => [
            'type'    => 'select',
            'default' => 'soft',
            'label'   => 'ThemeCaparrella.options.imageOverlay',
            'help'    => 'ThemeCaparrella.options.imageOverlayHelp',
            'options' => [
                'none'  => 'ThemeCaparrella.options.imageOverlayNone',
                'soft'  => 'ThemeCaparrella.options.imageOverlaySoft',
                'brand' => 'ThemeCaparrella.options.imageOverlayBrand',
            ],
        ],
        // The tint of the cards' photos and of the logos (D-65-01): `cap-tint-<value>` on <body>.
        'imageTint' => [
            'type'    => 'select',
            'default' => 'none',
            'label'   => 'ThemeCaparrella.options.imageTint',
            'help'    => 'ThemeCaparrella.options.imageTintHelp',
            'options' => [
                'none'  => 'ThemeCaparrella.options.imageTintNone',
                'brand' => 'ThemeCaparrella.options.imageTintBrand',
            ],
        ],
    ];

    /** Values of `imageOverlay` and `imageTint` (anything else falls back to the default). */
    public const IMAGE_OVERLAYS = ['none', 'soft', 'brand'];
    public const IMAGE_TINTS    = ['none', 'brand'];

    /**
     * The classes of the public page's <body> for the image options (D-65-01): `cap-overlay-<value>`
     * and `cap-tint-<value>`, only from the allowed values.
     */
    public static function imageClasses(mixed $overlay, mixed $tint): string
    {
        $overlay = in_array($overlay, self::IMAGE_OVERLAYS, true) ? $overlay : 'soft';
        $tint    = in_array($tint, self::IMAGE_TINTS, true) ? $tint : 'none';

        return 'cap-overlay-' . $overlay . ' cap-tint-' . $tint;
    }

    /**
     * The address texts in every language come from the language files (no language code in the
     * code; `Modules\Core\I18n\Locales`).
     */
    public function __construct()
    {
        $this->options['footerContact']['default'] = TranslatedText::defaults('ThemeCaparrella.defaults.footerContact');
        $this->options['topbarText']['default']    = TranslatedText::defaults('ThemeCaparrella.defaults.topbarText');
    }
}
