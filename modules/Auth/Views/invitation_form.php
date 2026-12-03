<?php
/**
 * First password of an invited account (auth layout; D-63-01). The strength meter reads the
 * minimum length and the account's user name and email (`data-strength-*`).
 *
 * @var string                                $layout
 * @var string                                $token
 * @var \CodeIgniter\Shield\Entities\User     $user
 * @var array<string, string>|null            $errors
 */
$errors ??= [];
$invalid  = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$feedback = static fn (string $field): string => isset($errors[$field]) ? '<div class="invalid-feedback">' . esc($errors[$field]) . '</div>' : '';
?>
<?= $this->extend($layout) ?>
<?= $this->section('content') ?>
<?= $this->include('Modules\Auth\Views\_alerts') ?>
<p><?= esc(lang('Auth.ui.invitationIntro', [site_name()])) ?></p>
<form action="<?= esc(site_url('auth/invitation')) ?>" method="post" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= esc($token) ?>">
    <div class="mb-3">
        <label for="invitation-email" class="form-label"><?= esc(lang('Auth.ui.email')) ?></label>
        <input type="email" class="form-control" id="invitation-email" name="username" value="<?= esc((string) $user->email) ?>" autocomplete="username" readonly data-strength-user="<?= esc((string) $user->username) ?>">
    </div>
    <div class="mb-3">
        <label for="password" class="form-label"><?= esc(lang('Auth.profile.newPassword')) ?></label>
        <input type="password" class="form-control<?= $invalid('password') ?>" id="password" name="password" required autocomplete="new-password" autofocus aria-describedby="password-help" data-strength-min="<?= esc((string) (int) config('Auth')->minimumPasswordLength) ?>">
        <?= $feedback('password') ?>
        <div id="password-help" class="form-text"><?= esc(lang('Auth.profile.passwordHelp', [(int) config('Auth')->minimumPasswordLength])) ?></div>
    </div>
    <div class="mb-3">
        <label for="password_confirm" class="form-label"><?= esc(lang('Auth.profile.confirmPassword')) ?></label>
        <input type="password" class="form-control<?= $invalid('password_confirm') ?>" id="password_confirm" name="password_confirm" required autocomplete="new-password">
        <?= $feedback('password_confirm') ?>
    </div>
    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= esc(lang('Auth.ui.setPassword')) ?></button>
</form>
<?= $this->endSection() ?>
