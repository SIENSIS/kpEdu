<?php
/**
 * The header of the Caparrella theme (public and auth layouts): the top bar (partial `topbar`)
 * and a sticky white bar with the logo and the `primary` menu, in the bar from xl widths and in a
 * side panel below (Bootstrap's responsive offcanvas, "menú" button), with a search field and a
 * contact button on wide screens. The account link, the language switch and the light/dark
 * switch are together at the end of the menu bar from xl (in the side panel below), so their
 * menus open over the page (session 58).
 */
?>
<?= theme_partial('topbar') ?>
<header class="site-header bg-body">
    <nav class="navbar navbar-expand-xl site-bar-container" aria-label="<?= esc(lang('Core.ui.mainMenu')) ?>">
        <?= theme_partial('brand', ['brandClass' => 'navbar-brand', 'brandUrl' => site_url('/')]) ?>
        <button class="btn site-menu-button d-inline-flex d-xl-none align-items-center gap-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#site-menu" aria-controls="site-menu" aria-label="<?= esc(lang('Core.ui.openMenu')) ?>">
            <i class="bi bi-list" aria-hidden="true"></i><span><?= esc(lang('ThemeCaparrella.menu')) ?></span>
        </button>
        <?php /* A side panel below xl; the same menu in the header bar from xl (Bootstrap's responsive offcanvas). */ ?>
        <div class="offcanvas-xl offcanvas-end site-menu-panel" tabindex="-1" id="site-menu" data-menu-location="primary" aria-labelledby="site-menu-title">
            <div class="offcanvas-header d-xl-none">
                <p class="offcanvas-title h5 mb-0" id="site-menu-title"><?= esc(site_name()) ?></p>
                <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#site-menu" aria-label="<?= esc(lang('ThemeCaparrella.closeMenu')) ?>"></button>
            </div>
            <div class="offcanvas-body d-flex flex-column flex-xl-row align-items-xl-center gap-3 gap-xl-1">
                <?= theme_partial('public_menu', ['location' => 'primary']) ?>
                <?= theme_region('public', 'header') ?>
                <?php if (theme_option('showSearch')): ?>
                    <?php /* From xl: a magnifier (the field's label); a click gives the field the focus and it opens over the menu (session 58, no JavaScript). */ ?>
                    <form class="site-search-inline d-none d-xl-block ms-xl-1" action="<?= esc(site_url('search'), 'attr') ?>" method="get" role="search">
                        <label class="site-search-icon" for="site-search-inline-q" title="<?= esc(lang('Core.search.label'), 'attr') ?>"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden"><?= esc(lang('Core.search.label')) ?></span></label>
                        <input class="form-control" type="search" id="site-search-inline-q" name="q" maxlength="200" placeholder="<?= esc(lang('Core.search.placeholder'), 'attr') ?>" autocomplete="off">
                    </form>
                    <form class="site-search-panel d-xl-none" action="<?= esc(site_url('search'), 'attr') ?>" method="get" role="search">
                        <label class="visually-hidden" for="site-search-panel-q"><?= esc(lang('Core.search.label')) ?></label>
                        <div class="input-group">
                            <input class="form-control" type="search" id="site-search-panel-q" name="q" maxlength="200" placeholder="<?= esc(lang('Core.search.placeholder'), 'attr') ?>" autocomplete="off">
                            <button class="btn btn-outline-secondary" type="submit" aria-label="<?= esc(lang('Core.search.submit'), 'attr') ?>"><i class="bi bi-search" aria-hidden="true"></i></button>
                        </div>
                    </form>
                <?php endif ?>
                <?php if ((new \Modules\Core\Registry\ModuleState())->isEnabled('Contact')): ?>
                    <a class="btn btn-primary btn-sm site-header-cta d-none d-xxl-inline-flex ms-xl-2" href="<?= esc(site_url('contact'), 'attr') ?>"><?= esc(lang('ThemeCaparrella.topbar.contact')) ?></a>
                <?php endif ?>
                <?php /* The account link and the switches: in the side panel below xl, at the end of the menu bar from xl (session 58). */ ?>
                <div class="site-menu-tools d-flex align-items-center gap-2 gap-xl-0 ms-xl-2">
                    <?= theme_partial('account_link') ?>
                    <?= theme_partial('language_switch', ['switchClass' => 'site-language-switch']) ?>
                    <?= theme_partial('theme_switch', ['switchClass' => 'site-theme-switch']) ?>
                </div>
            </div>
        </div>
    </nav>
</header>
