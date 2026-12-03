<?php
/**
 * Users › Import (D-63-01): the upload form, then the preview of every row and the confirmation.
 *
 * @var string                    $layout
 * @var list<string>              $columns
 * @var int                       $maxSize KB
 * @var int                       $maxRows
 * @var array<string, mixed>|null $preview rows, counts
 */
$badge = static fn (string $status): string => match ($status) {
    'create' => ui_badge(lang('Users.import.statusCreate'), 'success'),
    'skip'   => ui_badge(lang('Users.import.statusSkip'), 'secondary'),
    default  => ui_badge(lang('Users.import.statusError'), 'danger'),
};
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<?php if ($preview === null): ?>
    <div class="row">
        <div class="col-xl-8">
            <section class="card shadow-sm mb-4">
                <div class="card-body">
                    <p><?= esc(lang('Users.import.intro')) ?></p>
                    <ul class="small">
                        <li><?= esc(lang('Users.import.helpColumns')) ?> <code><?= esc(implode(', ', $columns)) ?></code></li>
                        <li><?= esc(lang('Users.import.helpPassword')) ?></li>
                        <li><?= esc(lang('Users.import.helpGroups')) ?></li>
                        <li><?= esc(lang('Users.import.helpLimits', [$maxSize, $maxRows])) ?></li>
                    </ul>
                    <p><a href="<?= esc(backend_url('users/import-csv/template'), 'attr') ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-download me-1" aria-hidden="true"></i><?= esc(lang('Users.import.template')) ?></a></p>
                    <form action="<?= esc(backend_url('users/import-csv'), 'attr') ?>" method="post" enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <label for="import-file" class="form-label"><?= esc(lang('Users.import.file')) ?></label>
                            <input type="file" class="form-control" id="import-file" name="file" accept=".csv,text/csv" required>
                        </div>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-eye me-1" aria-hidden="true"></i><?= esc(lang('Users.import.check')) ?></button>
                        <a href="<?= esc(backend_url('users'), 'attr') ?>" class="btn btn-link"><?= esc(lang('Users.import.cancel')) ?></a>
                    </form>
                </div>
            </section>
        </div>
    </div>
<?php else: ?>
    <p data-import-summary>
        <?= ui_badge(lang('Users.import.countCreate', [$preview['counts']['create']]), 'success') ?>
        <?= ui_badge(lang('Users.import.countSkip', [$preview['counts']['skip']]), 'secondary') ?>
        <?= ui_badge(lang('Users.import.countError', [$preview['counts']['error']]), 'danger') ?>
    </p>
    <p class="text-body-secondary small"><?= esc(lang('Users.import.previewHelp')) ?></p>
    <div class="card shadow-sm mb-4">
        <div class="table-responsive" data-scroll-region>
            <table class="table table-sm align-middle mb-0">
                <caption class="visually-hidden"><?= esc(lang('Users.import.previewCaption')) ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= esc(lang('Users.import.line')) ?></th>
                        <th scope="col"><?= esc(lang('Users.import.result')) ?></th>
                        <th scope="col"><?= esc(lang('Users.users.email')) ?></th>
                        <th scope="col"><?= esc(lang('Users.users.username')) ?></th>
                        <th scope="col"><?= esc(lang('Users.import.name')) ?></th>
                        <th scope="col"><?= esc(lang('Users.access.groups')) ?></th>
                        <th scope="col"><?= esc(lang('Users.import.access')) ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($preview['rows'] as $row): ?>
                        <tr data-import-row="<?= esc((string) $row['status'], 'attr') ?>">
                            <td><?= esc((string) $row['line']) ?></td>
                            <td><?= $badge((string) $row['status']) ?>
                                <?php foreach ((array) $row['messages'] as $message): ?>
                                    <div class="small <?= $row['status'] === 'error' ? 'text-danger-emphasis' : 'text-body-secondary' ?>"><?= esc((string) $message) ?></div>
                                <?php endforeach ?>
                            </td>
                            <td class="text-break"><?= esc((string) $row['email']) ?></td>
                            <td><?= esc((string) $row['username']) ?></td>
                            <td><?= esc((string) $row['name']) ?></td>
                            <td><?= esc(implode(', ', (array) $row['groups'])) ?></td>
                            <td class="small">
                                <?php if ($row['status'] !== 'create'): ?>
                                    —
                                <?php elseif ($row['password']): ?>
                                    <?= esc(lang($row['must_change'] ? 'Users.import.passwordMustChange' : 'Users.import.passwordGiven')) ?>
                                <?php else: ?>
                                    <?= esc(lang('Users.import.invitation')) ?>
                                <?php endif ?>
                                <?php if ($row['status'] === 'create' && ! $row['active']): ?><br><?= esc(lang('Users.import.inactive')) ?><?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
    <form action="<?= esc(backend_url('users/import-csv/confirm'), 'attr') ?>" method="post" class="d-flex flex-wrap gap-2">
        <?= csrf_field() ?>
        <?php if ($preview['counts']['create'] > 0): ?>
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= esc(lang('Users.import.confirm', [$preview['counts']['create']])) ?></button>
        <?php endif ?>
        <a href="<?= esc(backend_url('users/import-csv'), 'attr') ?>" class="btn btn-outline-secondary"><?= esc(lang('Users.import.again')) ?></a>
    </form>
<?php endif ?>
<?= $this->endSection() ?>
