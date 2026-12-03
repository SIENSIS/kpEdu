<?php
/**
 * The permission matrix of one group (D-64-01): the group selector (tabs up to 5 groups, a select
 * from 6; `?group=` in the URL), a search and "Show only granted" (client side, component
 * `users/matrix`), then one card per module with one row per resource: "All" (the resource
 * wildcard), the atomic operations and the quick selections "Read" and "None" (they only tick
 * checkboxes). Read-only for a group the user may not change (their own, `superadmin`).
 *
 * @var string                                                                                                       $layout
 * @var array<string, array<string, array{label: string, operations: array<string, array{name: string, label: string}>}>> $blocks
 * @var array<string, array{id: int, name: string, title: string, description: string, reserved: bool, two_factor: string}> $groups
 * @var string                                                                                                        $group
 * @var list<string>                                                                                                  $grants
 * @var array<string, bool>                                                                                           $editable
 * @var bool                                                                                                          $canEdit
 * @var string                                                                                                        $formAction
 */
$held      = array_flip($grants);
$bypass    = $group === 'superadmin';
$shown     = [];
$groupUrl  = static fn (string $name): string => backend_url('users/permissions') . '?group=' . rawurlencode($name);
$useSelect = count($groups) > 5;

foreach ($blocks as $resources) {
    foreach ($resources as $prefix => $resource) {
        $shown[$prefix . '.*'] = true;

        foreach ($resource['operations'] as $operation) {
            $shown[$operation['name']] = true;
        }
    }
}

$other = array_values(array_filter($grants, static fn (string $grant): bool => ! isset($shown[$grant])));
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<div data-component="users/matrix">
    <nav class="mb-3" aria-label="<?= esc(lang('Users.matrix.groupNav'), 'attr') ?>">
        <?php if ($useSelect): ?>
            <form method="get" action="<?= esc(backend_url('users/permissions'), 'attr') ?>" class="d-flex flex-wrap gap-2 align-items-end" data-matrix-group-form>
                <div>
                    <label for="matrix-group" class="form-label mb-1"><?= esc(lang('Users.matrix.group')) ?></label>
                    <select id="matrix-group" name="group" class="form-select" data-matrix-group>
                        <?php foreach ($groups as $name => $item): ?>
                            <option value="<?= esc($name, 'attr') ?>"<?= $name === $group ? ' selected' : '' ?>><?= esc($item['title']) ?><?= $editable[$name] ? '' : ' (' . esc(lang('Users.matrix.readOnly')) . ')' ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-outline-secondary" data-matrix-group-submit><?= esc(lang('Users.matrix.show')) ?></button>
            </form>
        <?php else: ?>
            <ul class="nav nav-tabs">
                <?php foreach ($groups as $name => $item): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $name === $group ? ' active' : '' ?>" href="<?= esc($groupUrl($name), 'attr') ?>"<?= $name === $group ? ' aria-current="page"' : '' ?>>
                            <?= esc($item['title']) ?><?php if (! $editable[$name]): ?> <i class="bi bi-lock" role="img" aria-label="<?= esc(lang('Users.matrix.readOnly'), 'attr') ?>" title="<?= esc(lang('Users.matrix.readOnly'), 'attr') ?>"></i><?php endif ?>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </nav>

    <?php if ($groups[$group]['description'] !== ''): ?>
        <p class="text-body-secondary"><?= esc($groups[$group]['description']) ?></p>
    <?php endif ?>

    <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
        <div class="flex-grow-1 matrix-search">
            <label for="matrix-search" class="visually-hidden"><?= esc(lang('Users.matrix.search')) ?></label>
            <input type="search" id="matrix-search" class="form-control" placeholder="<?= esc(lang('Users.matrix.search'), 'attr') ?>" autocomplete="off" data-matrix-search>
        </div>
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="matrix-granted" data-matrix-granted>
            <label class="form-check-label" for="matrix-granted"><?= esc(lang('Users.matrix.onlyGranted')) ?></label>
        </div>
        <a href="<?= esc(backend_url('users/permissions') . '?compare=1', 'attr') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-table me-1" aria-hidden="true"></i><?= esc(lang('Users.matrix.compare')) ?></a>
    </div>
    <p class="visually-hidden" aria-live="polite" data-matrix-count data-template="<?= esc(lang('Users.matrix.shown'), 'attr') ?>"></p>

    <?php if ($bypass): ?>
        <div class="alert alert-info" role="status"><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= esc(lang('Users.matrix.superadmin')) ?></div>
    <?php elseif (! $canEdit): ?>
        <div class="alert alert-secondary" role="status"><i class="bi bi-lock me-1" aria-hidden="true"></i><?= esc(lang('Users.matrix.groupReadOnly')) ?></div>
    <?php endif ?>

    <form action="<?= esc($formAction, 'attr') ?>" method="post" data-dirty-guard data-matrix-form>
        <?= csrf_field() ?>
        <input type="hidden" name="group" value="<?= esc($group, 'attr') ?>">
        <?php if ($canEdit): ?><input type="hidden" name="grants[<?= esc($group, 'attr') ?>][]" value=""><?php endif ?>
        <p class="text-body-secondary small"><?= esc(lang('Users.matrix.help')) ?></p>
        <?php foreach ($blocks as $module => $resources): ?>
            <section class="card shadow-sm mb-3" data-matrix-block>
                <div class="card-header fw-semibold"><?= esc($module) ?></div>
                <ul class="list-group list-group-flush">
                    <?php foreach ($resources as $prefix => $resource): ?>
                        <?php
                        $wildcard = $bypass || isset($held[$prefix . '.*']);
                        $cell     = 'm-' . str_replace('.', '_', $prefix);
                        $words    = [$module, $resource['label'], $prefix];

                        foreach ($resource['operations'] as $entry) {
                            $words[] = lang($entry['label']);
                            $words[] = $entry['name'];
                        }
                        ?>
                        <li class="list-group-item" data-matrix-row data-matrix-cell data-search="<?= esc(mb_strtolower(implode(' ', $words)), 'attr') ?>">
                            <div class="row g-2 align-items-start">
                                <div class="col-md-4">
                                    <div class="fw-semibold"><?= esc($resource['label']) ?></div>
                                    <div class="small text-body-secondary font-monospace"><?= esc($prefix) ?></div>
                                </div>
                                <div class="col-md-8">
                                    <div class="d-flex flex-wrap gap-3 align-items-center">
                                        <div class="form-check mb-0 fw-semibold">
                                            <input class="form-check-input" type="checkbox" id="<?= esc($cell, 'attr') ?>-all" value="<?= esc($prefix . '.*', 'attr') ?>"
                                                <?= $canEdit ? 'name="grants[' . esc($group, 'attr') . '][]"' : 'disabled' ?>
                                                data-matrix-all<?= $wildcard ? ' checked' : '' ?>>
                                            <label class="form-check-label" for="<?= esc($cell, 'attr') ?>-all"><?= esc(lang('Users.matrix.all')) ?></label>
                                        </div>
                                        <?php foreach ($resource['operations'] as $operation => $entry): ?>
                                            <div class="form-check mb-0">
                                                <input class="form-check-input" type="checkbox" id="<?= esc($cell . '-' . $operation, 'attr') ?>" value="<?= esc($entry['name'], 'attr') ?>"
                                                    <?= $canEdit && ! $wildcard ? 'name="grants[' . esc($group, 'attr') . '][]"' : 'disabled' ?>
                                                    data-matrix-op="<?= esc($operation, 'attr') ?>" data-field="grants[<?= esc($group, 'attr') ?>][]"<?= $wildcard || isset($held[$entry['name']]) ? ' checked' : '' ?><?= $canEdit ? '' : ' data-matrix-locked' ?>>
                                                <label class="form-check-label" for="<?= esc($cell . '-' . $operation, 'attr') ?>"><?= esc(lang($entry['label'])) ?></label>
                                            </div>
                                        <?php endforeach ?>
                                        <?php if ($canEdit): ?>
                                            <div class="btn-group btn-group-sm ms-md-auto" role="group" aria-label="<?= esc(lang('Users.matrix.quickFor', [$resource['label']]), 'attr') ?>">
                                                <button type="button" class="btn btn-outline-secondary" data-matrix-quick="read"><?= esc(lang('Users.matrix.readOnlyQuick')) ?></button>
                                                <button type="button" class="btn btn-outline-secondary" data-matrix-quick="none"><?= esc(lang('Users.matrix.none')) ?></button>
                                            </div>
                                        <?php endif ?>
                                    </div>
                                </div>
                            </div>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>
        <?php endforeach ?>
        <p class="text-body-secondary d-none" data-matrix-empty><?= esc(lang('Users.matrix.noMatch')) ?></p>
        <?php if ($other !== []): ?>
            <p class="small text-body-secondary mb-1"><?= esc(lang('Users.matrix.otherGrants', [$groups[$group]['title']])) ?> <code><?= esc(implode(', ', $other)) ?></code></p>
        <?php endif ?>
        <?php if ($canEdit): ?>
            <div class="d-flex justify-content-end gap-2 sticky-bottom bg-body py-2 border-top">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= esc(lang('Users.matrix.saveGroup', [$groups[$group]['title']])) ?></button>
            </div>
        <?php endif ?>
    </form>
</div>
<?= $this->endSection() ?>
