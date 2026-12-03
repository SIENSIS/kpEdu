<?php
/**
 * Bulk group change: add the selected users to a group or remove them from it.
 *
 * @var string                $layout
 * @var int                   $count
 * @var array<string, string> $groups name => title
 */
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<div class="row">
    <div class="col-lg-6">
        <form action="<?= esc(backend_url('users/bulk-groups'), 'attr') ?>" method="post" class="card shadow-sm">
            <?= csrf_field() ?>
            <div class="card-body">
                <p><?= esc(lang('Users.bulk.groupsIntro', [$count])) ?></p>
                <fieldset class="mb-3">
                    <legend class="form-label fs-6"><?= esc(lang('Users.bulk.change')) ?></legend>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="change" id="bulk-change-add" value="add" checked>
                        <label class="form-check-label" for="bulk-change-add"><?= esc(lang('Users.bulk.addToGroup')) ?></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="change" id="bulk-change-remove" value="remove">
                        <label class="form-check-label" for="bulk-change-remove"><?= esc(lang('Users.bulk.removeFromGroup')) ?></label>
                    </div>
                </fieldset>
                <div class="mb-3">
                    <label for="bulk-group" class="form-label"><?= esc(lang('Users.groups.group')) ?></label>
                    <select class="form-select" id="bulk-group" name="group" required>
                        <?php foreach ($groups as $name => $title): ?>
                            <option value="<?= esc($name, 'attr') ?>"><?= esc($title) ?> (<?= esc($name) ?>)</option>
                        <?php endforeach ?>
                    </select>
                </div>
                <p class="small text-body-secondary mb-0"><?= esc(lang('Users.access.groupsHelp')) ?></p>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= esc(lang('Users.bulk.apply')) ?></button>
                <a href="<?= esc(backend_url('users'), 'attr') ?>" class="btn btn-outline-secondary"><?= esc(lang('Users.import.cancel')) ?></a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
