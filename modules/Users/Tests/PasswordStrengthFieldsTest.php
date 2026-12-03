<?php

declare(strict_types=1);

namespace Modules\Users\Tests;

/**
 * The new user form (kpcrudy) gives the password strength meter (D-62-01) the server's minimum
 * length and marks the user name and email as the user's own data; the confirmation field and
 * the edit form (no password) carry nothing for it.
 *
 * @internal
 */
final class PasswordStrengthFieldsTest extends UsersTestCase
{
    public function testTheNewUserFormMarksTheFieldsOfTheMeter(): void
    {
        $this->createUser('boss@example.com', 'admin');
        $this->login('boss@example.com');

        $html = (string) $this->send('GET', 'backend/users/add')->getBody();
        $min  = (int) config('Auth')->minimumPasswordLength;

        $this->assertMatchesRegularExpression('/<input type="password"[^>]*name="password"[^>]*autocomplete="new-password"[^>]*data-strength-min="' . $min . '"/', $html);
        $this->assertMatchesRegularExpression('/<input type="email"[^>]*name="email"[^>]*data-strength-user/', $html);
        $this->assertMatchesRegularExpression('/<input[^>]*name="username"[^>]*data-strength-user|<input[^>]*data-strength-user[^>]*name="username"/', $html);
        $this->assertDoesNotMatchRegularExpression('/name="password_confirm"[^>]*data-strength-min/', $html);
    }
}
