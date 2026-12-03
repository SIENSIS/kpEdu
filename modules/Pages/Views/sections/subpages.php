<?php
/**
 * Section `pages.subpages` (D-67-01): the child pages the visitor may read, as a list or cards.
 * Override: `themes/<slug>/Views/overrides/Pages/sections/subpages.php`.
 *
 * @var array<string, mixed>                          $values   heading, style
 * @var list<array{title: string, summary: string, url: string}> $children
 * @var \Modules\Core\Sections\SectionData            $section
 */
$heading = (string) ($values['heading'] ?? '');
$cards   = ($values['style'] ?? 'list') === 'cards';
$id      = 'kp-subpages-' . (int) ($section->id ?? 0);
?>
<?php if ($children !== []): ?>
<nav class="kp-subpages<?= $cards ? '' : ' page-column mx-auto' ?>" aria-labelledby="<?= esc($id, 'attr') ?>">
    <h2 class="h4 mb-3<?= $heading === '' ? ' visually-hidden' : '' ?>" id="<?= esc($id, 'attr') ?>"><?= esc($heading !== '' ? $heading : lang('Pages.subpages')) ?></h2>
    <?php if ($cards): ?>
        <ul class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3 list-unstyled mb-0">
            <?php foreach ($children as $child): ?>
                <li class="col">
                    <div class="card h-100 shadow-sm">
                        <div class="card-body">
                            <h3 class="h6 card-title"><a class="stretched-link" href="<?= esc($child['url'], 'attr') ?>"><?= esc($child['title']) ?></a></h3>
                            <?php if ($child['summary'] !== ''): ?>
                                <p class="card-text small text-body-secondary mb-0"><?= esc($child['summary']) ?></p>
                            <?php endif ?>
                        </div>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php else: ?>
        <ul class="list-unstyled mb-0">
            <?php foreach ($children as $child): ?>
                <li class="py-1">
                    <a href="<?= esc($child['url'], 'attr') ?>"><?= esc($child['title']) ?></a>
                    <?php if ($child['summary'] !== ''): ?>
                        <div class="small text-body-secondary"><?= esc($child['summary']) ?></div>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</nav>
<?php endif ?>
