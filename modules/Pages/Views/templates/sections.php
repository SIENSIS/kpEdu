<?php
/**
 * Page template of every page (D-45-01, D-67-01): its visible sections in order over the whole
 * width of the public layout (`fullWidth`: no outer container; each section adds its own).
 * With "Show the title at the top" (`show_title`, D-67-01) the title, the summary and the
 * featured image come first in a container, as an article page showed them (not on the home
 * page); otherwise the `<h1>` is visually hidden and the sections carry the visible headings.
 *
 * @var string                                    $layout
 * @var array<string, mixed>                      $page
 * @var string                                    $sections HTML of the sections (SectionRenderer)
 * @var list<array{label: string, url?: string}> $trail
 * @var bool                                      $preview
 * @var bool                                      $home
 * @var string|null                               $image    the featured image's URL
 * @var bool                                      $narrowHeader the header in the readable column (unless the first section is a wide text)
 */
$showTitle = (int) ($page['show_title'] ?? 0) === 1 && (! ($home ?? false) || $preview);
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<?php if ($preview || $trail !== []): ?>
    <div class="container pt-3">
        <?php if ($preview): ?>
            <div class="alert alert-warning d-flex gap-2 align-items-start" role="status">
                <i class="bi bi-eye" aria-hidden="true"></i>
                <div>
                    <strong><?= esc(lang('Pages.previewNotice')) ?></strong>
                    <?= esc(lang('Pages.previewStatus', [lang('Pages.statuses.' . \Modules\Pages\Services\PageVisibility::displayStatus($page)), lang('Pages.visibilities.' . (string) $page['visibility'])])) ?>
                </div>
            </div>
        <?php endif ?>
        <?php if ($trail !== []): ?>
            <?= theme_component('breadcrumbs', ['items' => $trail]) ?>
        <?php endif ?>
    </div>
<?php endif ?>
<article class="page-sections">
    <?php if ($showTitle): ?>
        <header class="container pt-4 pb-2 page-header-block"><div class="<?= ($narrowHeader ?? true) ? 'page-column mx-auto' : '' ?>">
            <h1 class="display-6 text-break"><?= esc((string) $page['title']) ?></h1>
            <?php if ((string) $page['summary'] !== ''): ?>
                <p class="lead"><?= esc((string) $page['summary']) ?></p>
            <?php endif ?>
            <?php if (($image ?? null) !== null): ?>
                <?= ui_image((string) $page['featured_image'], ['class' => 'img-fluid rounded mt-2 page-image', 'sizes' => '(min-width: 1200px) 1140px, 100vw', 'lazy' => false]) ?>
            <?php endif ?>
        </div></header>
    <?php else: ?>
        <h1 class="visually-hidden"><?= esc((string) $page['title']) ?></h1>
    <?php endif ?>
    <?php if ($sections === ''): ?>
        <div class="container py-5">
            <p class="text-body-secondary text-center mb-0"><?= esc(lang('Pages.sections.emptyPage')) ?></p>
        </div>
    <?php else: ?>
        <?= $sections ?>
    <?php endif ?>
</article>
<?= $this->endSection() ?>
