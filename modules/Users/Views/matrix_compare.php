<?php
/**
 * Every group side by side, read-only (`backend/users/permissions?compare=1`, D-64-01): one card
 * per module, one row per resource, one column per group with the operations it holds ("all" =
 * the resource wildcard; the superadmin bypasses every check).
 *
 * @var string                                                                                                       $layout
 * @var array<string, array<string, array{label: string, operations: array<string, array{name: string, label: string}>}>> $blocks
 * @var array<string, array{id: int, name: string, title: string, description: string, reserved: bool, two_factor: string}> $groups
 * @var array<string, list<string>>                                                                                   $grants
 * @var string                                                                                                        $backUrl
 */
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<p class="d-flex flex-wrap gap-2 align-items-center">
    <a href="<?= esc($backUrl, 'attr') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i><?= esc(lang('Users.matrix.backToEdit')) ?></a>
    <span class="text-body-secondary small"><?= esc(lang('Users.matrix.compareHelp')) ?></span>
</p>
<?php foreach ($blocks as $module => $resources): ?>
    <section class="card shadow-sm mb-4">
        <div class="card-header fw-semibold"><?= esc($module) ?></div>
        <div class="table-responsive" data-scroll-region>
            <table class="table table-sm align-top mb-0">
                <caption class="visually-hidden"><?= esc(lang('Users.matrix.compareCaption', [$module])) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= esc(lang('Users.matrix.resource')) ?></th>
                        <?php foreach ($groups as $group): ?>
                            <th scope="col"><?= esc($group['title']) ?></th>
                        <?php endforeach ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resources as $prefix => $resource): ?>
                        <tr>
                            <th scope="row">
                                <?= esc($resource['label']) ?>
                                <div class="small text-body-secondary font-monospace"><?= esc($prefix) ?></div>
                            </th>
                            <?php foreach ($groups as $name => $group): ?>
                                <?php
                                $held  = array_flip($grants[$name] ?? []);
                                $all   = $name === 'superadmin' || isset($held[$prefix . '.*']);
                                $items = [];

                                foreach ($resource['operations'] as $entry) {
                                    if ($all || isset($held[$entry['name']])) {
                                        $items[] = lang($entry['label']);
                                    }
                                }
                                ?>
                                <td class="small">
                                    <?php if ($all): ?>
                                        <?= ui_badge(lang('Users.matrix.all'), 'success') ?>
                                    <?php elseif ($items === []): ?>
                                        <span class="text-body-secondary">—</span>
                                    <?php else: ?>
                                        <?= esc(implode(', ', $items)) ?>
                                    <?php endif ?>
                                </td>
                            <?php endforeach ?>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endforeach ?>
<p class="small text-body-secondary"><?= esc(lang('Users.matrix.superadmin')) ?></p>
<?= $this->endSection() ?>
