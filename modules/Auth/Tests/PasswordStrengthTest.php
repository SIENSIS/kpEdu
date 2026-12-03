<?php

declare(strict_types=1);

namespace Modules\Auth\Tests;

use CodeIgniter\Shield\Models\UserModel;
use Modules\Auth\Services\AuthPolicy;

/**
 * The password strength meter (D-62-01) on the Auth screens: the new-password fields carry the
 * server's minimum length (`data-strength-min`) and the user's own data (`data-strength-user`),
 * the login's `current-password` field does not, and the server's rules are unchanged: a password
 * below the minimum length is refused whatever the meter would say.
 *
 * @internal
 */
final class PasswordStrengthTest extends AuthTestCase
{
    public function testThePasswordChangeFormGivesTheMeterTheMinimumAndTheUsersData(): void
    {
        setting('Auth.minimumPasswordLength', 12);
        AuthPolicy::apply();
        $this->createUser();
        $this->login('ana@example.com');

        $html = (string) $this->send('GET', 'backend/profile/password')->getBody();

        $this->assertMatchesRegularExpression('/<input type="password"[^>]*id="password"[^>]*autocomplete="new-password"[^>]*data-strength-min="12"/', $html);
        $this->assertMatchesRegularExpression('/<input type="text"[^>]*value="ana@example\.com"[^>]*data-strength-user="ana"/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="current_password"[^>]*data-strength/', $html);
    }

    public function testTheResetFormGivesTheMinimumAndTheLoginHasNoMeter(): void
    {
        $this->createUser();
        $this->send('POST', 'reset-password', ['email' => 'ana@example.com'], []);
        $token = $this->linkToken('reset-password/new');

        $html = (string) $this->send('GET', 'reset-password/new?token=' . $token, [], [])->getBody();
        $this->assertMatchesRegularExpression('/id="password"[^>]*autocomplete="new-password"[^>]*data-strength-min="' . (int) config('Auth')->minimumPasswordLength . '"/', $html);

        $login = (string) $this->send('GET', 'login', [], [])->getBody();
        $this->assertStringContainsString('autocomplete="current-password"', $login);
        $this->assertStringNotContainsString('new-password', $login);
        $this->assertStringNotContainsString('data-strength', $login);
    }

    public function testTheServerStillRefusesAPasswordBelowTheMinimumLength(): void
    {
        setting('Auth.minimumPasswordLength', 16);
        AuthPolicy::apply();
        $user = $this->createUser();
        $this->login('ana@example.com');

        // 15 characters of every class and no pattern: the meter scores it "strong" or better,
        // the server refuses it (the meter never decides).
        $password = 'kT9#mQ2$vLx7&Wp';
        $this->send('POST', 'backend/profile/password', [
            'current_password' => self::$password,
            'password'         => $password,
            'password_confirm' => $password,
        ])->assertRedirectTo(site_url('backend/profile/password'));

        $this->assertArrayHasKey('password', $_SESSION['errors'] ?? []);

        $this->assertTrue(service('passwords')->verify(self::$password, (string) model(UserModel::class)->findById($user->id)?->password_hash), 'The password did not change.');
        setting('Auth.minimumPasswordLength', 8);
    }
}
