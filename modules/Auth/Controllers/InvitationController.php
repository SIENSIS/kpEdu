<?php

declare(strict_types=1);

namespace Modules\Auth\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use Modules\Auth\Services\LinkTokens;
use Modules\Auth\Services\PasswordChanger;

/**
 * The first password of an invited account (`auth/invitation?token=`, D-63-01): the link of the
 * invitation email opens a form with the strength meter; a valid, unexpired token sets the
 * password once (Shield's rules and the minimum length, as for a reset) and sends the user to
 * the login. Wrong tokens count like failed logins of the IP (`LoginThrottle`).
 */
final class InvitationController extends AuthController
{
    private const FORM = 'Modules\Auth\Views\invitation_form';

    /**
     * @return RedirectResponse|string
     */
    public function form()
    {
        $token    = $this->request->getGet('token');
        $identity = (new LinkTokens($this->policy()))->find(LinkTokens::INVITATION, $token);
        $user     = $identity !== null ? $this->users()->findById($identity->user_id) : null;

        if ($user === null || $user->isBanned() || ! $user->active) {
            return redirect()->to(site_url('login'))->with('error', lang('Auth.msg.invitationInvalid'));
        }

        return $this->render(self::FORM, ['title' => lang('Auth.ui.invitationTitle'), 'token' => $token, 'user' => $user]);
    }

    /**
     * @return RedirectResponse|ResponseInterface|string
     */
    public function update()
    {
        $wait = $this->throttle()->loginBlockedFor($this->ip(), '');

        if ($wait > 0) {
            return $this->tooManyAttempts($wait, 'Modules\Auth\Views\message', [
                'title'   => lang('Auth.ui.invitationTitle'),
                'message' => lang('Auth.msg.throttled', [max(1, (int) ceil($wait / 60))]),
            ]);
        }

        $token    = $this->request->getPost('token');
        $tokens   = new LinkTokens($this->policy());
        $identity = $tokens->find(LinkTokens::INVITATION, $token);
        $user     = $identity !== null ? $this->users()->findById($identity->user_id) : null;

        if ($user === null || $user->isBanned() || ! $user->active) {
            $this->throttle()->loginFailed($this->ip(), '');

            return redirect()->to(site_url('login'))->with('error', lang('Auth.msg.invitationInvalid'));
        }

        $data = [
            'password'         => (string) $this->request->getPost('password'),
            'password_confirm' => (string) $this->request->getPost('password_confirm'),
            'email'            => (string) $user->email,
            'username'         => (string) $user->username,
        ];

        if (! $this->validateData($data, ResetPasswordController::passwordRules())) {
            return $this->render(self::FORM, [
                'title'  => lang('Auth.ui.invitationTitle'),
                'token'  => $token,
                'user'   => $user,
                'errors' => $this->validator->getErrors(),
            ]);
        }

        if ($tokens->consume(LinkTokens::INVITATION, $token) === null) {
            return redirect()->to(site_url('login'))->with('error', lang('Auth.msg.invitationInvalid'));
        }

        (new PasswordChanger())->change($user, $data['password']);
        security_log('Auth', 'invitation_used', ['user_id' => $user->id, 'resource' => 'auth-profile', 'record_id' => $user->id, 'summary' => (string) $user->username]);

        return redirect()->to(site_url('login'))->with('message', lang('Auth.msg.invitationDone'));
    }
}
