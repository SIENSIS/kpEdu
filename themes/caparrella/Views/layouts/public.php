<?php
/**
 * Public layout of the Caparrella theme: the parent's public layout (default theme) with the
 * theme's header (partial `site_header`: the top bar and the menu bar, also used by the parent's
 * `auth` layout, session 58) and the classes of the image options on <body> (`cap-overlay-*`,
 * `cap-tint-*`, D-65-01). Everything else is the parent's: zones, sidebar region, full-width
 * mode (`$fullWidth`), footer, floating elements, cookie notice and scripts.
 *
 * @var string|null $title
 * @var bool|null   $fullWidth
 */
$font       = preg_replace('/[^a-z0-9-]/', '', (string) theme_option('font'));
$fullWidth  = ! empty($fullWidth);
$images     = \Themes\Caparrella\Theme::imageClasses(theme_option('imageOverlay'), theme_option('imageTint'));
$hasSidebar = ! $fullWidth && theme()->regions()->has('sidebar') && theme()->hasRegion('public', 'sidebar');
?>
<!doctype html>
<html lang="<?= esc(service('request')->getLocale()) ?>"<?= theme_mode()->attributes() ?>>
<head>
<?= $this->include(theme_resolve('partials/head')) ?>
</head>
<body class="layout-public theme-caparrella <?= esc($images, 'attr') ?> theme-font-<?= esc($font) ?> d-flex flex-column min-vh-100">
<a class="visually-hidden-focusable skip-link" href="#main"><?= esc(lang('Core.ui.skipToContent')) ?></a>
<?= theme_partial('site_header') ?>
<main id="main" class="site-main flex-grow-1<?= $fullWidth ? ' site-main-full' : ' py-4' ?>" tabindex="-1">
    <?php if (($zone = theme_zone('public.after_header')) !== ''): ?>
        <div class="site-zone site-zone-after-header<?= $fullWidth ? '' : ' mb-4' ?>"><?= $zone ?></div>
    <?php endif ?>
    <?php if ($fullWidth): ?>
        <div class="container site-main-notices">
            <?= $this->include(theme_resolve('partials/flash')) ?>
            <?= $this->include(theme_resolve('partials/page_top')) ?>
        </div>
        <?= $this->renderSection('content') ?>
    <?php else: ?>
    <div class="container">
        <?= $this->include(theme_resolve('partials/flash')) ?>
        <?= $this->include(theme_resolve('partials/page_top')) ?>
        <?php if ($hasSidebar): ?>
            <div class="row g-4">
                <div class="col-lg-8"><?= $this->renderSection('content') ?></div>
                <aside class="col-lg-4 site-sidebar"><?= theme_region('public', 'sidebar') ?></aside>
            </div>
        <?php else: ?>
            <?= $this->renderSection('content') ?>
        <?php endif ?>
    </div>
    <?php endif ?>
    <?php if (($zone = theme_zone('public.before_footer')) !== ''): ?>
        <div class="site-zone site-zone-before-footer"><?= $zone ?></div>
    <?php endif ?>
</main>
<?= theme_partial('footer') ?>
<?= theme_floating() ?>
<?= $this->include(theme_resolve('partials/cookie_notice')) ?>
<?= $this->include(theme_resolve('partials/scripts')) ?>
</body>
</html>
