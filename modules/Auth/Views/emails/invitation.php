<?php
/**
 * Invitation email: an account was created without a password (D-63-01).
 *
 * @var string                            $subject
 * @var string                            $url
 * @var int                               $days
 * @var string                            $site
 * @var string                            $username
 * @var \CodeIgniter\Shield\Entities\User $user
 */
$site ??= site_name();
$days ??= 7;
$username ??= (string) $user->username;
?>
<!doctype html>
<html lang="<?= esc(service('language')->getLocale()) ?>">
<head><meta charset="utf-8"><title><?= esc($subject) ?></title></head>
<body>
<p><?= esc(lang('Auth.mail.hello')) ?></p>
<p><?= esc(lang('Auth.mail.invitationBody', [$site, $username])) ?></p>
<p><a href="<?= esc($url) ?>"><?= esc(lang('Auth.mail.invitationAction')) ?></a></p>
<p><?= esc(lang('Auth.mail.invitationExpires', [$days])) ?></p>
<p><?= esc(lang('Auth.mail.invitationIgnore')) ?></p>
</body>
</html>
