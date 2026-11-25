<?php
/**
 * The dark top bar of the Caparrella theme: the lines of the option `topbarText` (separated by
 * `|`; an e-mail address becomes a mailto link, a "Tel" line a tel: link), the contact page
 * (Contact module) and the `social` menu as icons. The account link and the switches are in the
 * menu bar (partial `site_header`, session 58).
 */
use Modules\Core\Registry\ModuleState;
use Modules\Core\Settings\TranslatedText;

$text  = theme_option('topbarText');
$text  = is_array($text) ? TranslatedText::resolve(array_filter($text, 'is_string'), [], service('request')->getLocale()) : '';
$lines = array_values(array_filter(array_map('trim', explode('|', $text)), static fn (string $line): bool => $line !== ''));
$links = menu('social');
$hasContact = (new ModuleState())->isEnabled('Contact');
?>
<div class="site-topbar" role="region" aria-label="<?= esc(lang('ThemeCaparrella.topbar.label'), 'attr') ?>">
    <div class="site-bar-container d-flex flex-wrap align-items-center justify-content-center justify-content-lg-end gap-2 gap-lg-3 py-1">
        <?php foreach ($lines as $line): ?>
            <?php if (filter_var($line, FILTER_VALIDATE_EMAIL) !== false): ?>
                <a class="site-topbar-email" href="mailto:<?= esc($line, 'attr') ?>"><?= esc($line) ?></a>
            <?php elseif (preg_match('/^(tel\.?|telèfon|teléfono|phone)\s*:?\s*([+0-9 ]{6,})$/iu', $line, $phone) === 1): ?>
                <a class="site-topbar-item" href="tel:<?= esc(preg_replace('/[^+0-9]/', '', $phone[2]), 'attr') ?>"><?= esc($line) ?></a>
            <?php else: ?>
                <span class="site-topbar-item"><?= esc($line) ?></span>
            <?php endif ?>
        <?php endforeach ?>
        <?php if ($hasContact): ?>
            <a class="site-topbar-item" href="<?= esc(site_url('contact'), 'attr') ?>"><?= esc(lang('ThemeCaparrella.topbar.contact')) ?></a>
        <?php endif ?>
        <?php if ($links !== []): ?>
            <ul class="site-topbar-social list-inline mb-0 d-flex gap-2" aria-label="<?= esc(lang('ThemeCaparrella.topbar.social'), 'attr') ?>">
                <?php foreach ($links as $link): ?>
                    <?php if ($link->url !== null): ?>
                        <li><a href="<?= esc($link->url, 'attr') ?>"<?= $link->newTab() ? ' target="_blank" rel="noopener noreferrer"' : '' ?> title="<?= esc($link->label, 'attr') ?>"><?php if ($link->icon !== ''): ?><i class="<?= esc($link->icon, 'attr') ?>" aria-hidden="true"></i><span class="visually-hidden"><?= esc($link->label) ?></span><?php else: ?><?= esc($link->label) ?><?php endif ?></a></li>
                    <?php endif ?>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </div>
</div>
