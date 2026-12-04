<?php
/**
 * The tab bar of a page's editor (D-67-01): links to Content (the sections), Page (settings and
 * meta, the CRUD's edit form) and Revisions; the current one carries `aria-current="page"`.
 *
 * @var string                                                         $active content|page|revisions
 * @var array<string, array{url: string, label: string, icon: string}> $tabs
 */
?>
<nav class="mb-3" aria-label="<?= esc(lang('Pages.tabs.label'), 'attr') ?>">
    <ul class="nav nav-tabs flex-nowrap overflow-x-auto kp-page-tabs">
        <?php foreach ($tabs as $key => $tab): ?>
            <li class="nav-item">
                <a class="nav-link text-nowrap<?= $key === $active ? ' active' : '' ?>" href="<?= esc($tab['url'], 'attr') ?>"<?= $key === $active ? ' aria-current="page"' : '' ?> data-page-tab="<?= esc($key, 'attr') ?>"><i class="<?= esc($tab['icon'], 'attr') ?> me-1" aria-hidden="true"></i><?= esc($tab['label']) ?></a>
            </li>
        <?php endforeach ?>
    </ul>
</nav>
