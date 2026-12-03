<?php

declare(strict_types=1);

namespace Modules\Auth\Tests;

use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use Modules\Auth\Services\Invitations;
use Modules\Auth\Services\LinkTokens;

/**
 * Invitation links (D-63-01): emailed through SecurityMailer, stored hashed, valid
 * `Auth.invitationDays`, used once to choose the first password (Shield's rules apply), never
 * for banned or inactive accounts; a new invitation replaces the previous link.
 *
 * @internal
 */
final class InvitationTest extends AuthTestCase
{
    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    public function testTheLinkSetsTheFirstPasswordOnce(): void
    {
        $user = $this->createUser();
        $this->assertTrue((new Invitations())->send($user));
        $this->assertTrue((new Invitations())->pending((int) $user->id));

        $email = $this->lastEmail();
        $this->assertNotNull($email);
        $this->assertSame(['ana@example.com'], $email['recipients'] ?? null);
        $token = $this->linkToken('auth/invitation');

        // Only the SHA-256 hash is stored.
        $row = model(UserIdentityModel::class)->where('user_id', $user->id)->where('type', LinkTokens::INVITATION)->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $token), $row->secret);
        $this->assertStringNotContainsString($token, (string) json_encode($row->toRawArray()));
        $this->assertSame(0, db_connect()->table('activity_log')->like('changes', $token)->countAllResults(), 'The token is never logged.');

        $html = (string) $this->send('GET', 'auth/invitation?token=' . $token, [], [])->getBody();
        $this->assertMatchesRegularExpression('/id="password"[^>]*autocomplete="new-password"[^>]*data-strength-min="\d+"/', $html);
        $this->assertStringContainsString('data-strength-user="ana"', $html);

        // Shield's rules: a weak password is refused and the link stays valid.
        $this->send('POST', 'auth/invitation', ['token' => $token, 'password' => 'short', 'password_confirm' => 'short'], [])->assertOK();
        $this->assertNotNull((new LinkTokens())->find(LinkTokens::INVITATION, $token));

        $this->send('POST', 'auth/invitation', ['token' => $token, 'password' => 'A-first-passphrase-71', 'password_confirm' => 'A-first-passphrase-71'], [])
            ->assertRedirectTo(site_url('login'));
        $fresh = model(UserModel::class)->findById($user->id);
        $this->assertTrue(service('passwords')->verify('A-first-passphrase-71', (string) $fresh?->password_hash));
        $this->assertFalse((new Invitations())->pending((int) $user->id));
        $this->assertSame(1, db_connect()->table('activity_log')->where('action', 'invitation_used')->countAllResults());

        // Used once: the same link no longer works.
        $this->send('GET', 'auth/invitation?token=' . $token, [], [])->assertRedirectTo(site_url('login'));
        $this->send('POST', 'auth/invitation', ['token' => $token, 'password' => 'Another-passphrase-72', 'password_confirm' => 'Another-passphrase-72'], [])
            ->assertRedirectTo(site_url('login'));
        $this->assertTrue(service('passwords')->verify('A-first-passphrase-71', (string) model(UserModel::class)->findById($user->id)?->password_hash));
    }

    public function testTheLinkExpiresAfterTheSettingAndANewOneReplacesIt(): void
    {
        setting('Auth.invitationDays', 2);
        $user = $this->createUser();
        (new Invitations())->send($user);
        $first = $this->linkToken('auth/invitation');

        (new Invitations())->send($user);
        $second = $this->linkToken('auth/invitation');
        $this->assertNotSame($first, $second);
        $this->send('GET', 'auth/invitation?token=' . $first, [], [])->assertRedirectTo(site_url('login'));
        $this->assertStringContainsString('2', (string) $this->lastEmail()['body']);

        Time::setTestNow(Time::now()->addDays(3));
        $this->send('GET', 'auth/invitation?token=' . $second, [], [])->assertRedirectTo(site_url('login'));
        $this->send('POST', 'auth/invitation', ['token' => $second, 'password' => 'A-first-passphrase-71', 'password_confirm' => 'A-first-passphrase-71'], [])
            ->assertRedirectTo(site_url('login'));
        $this->assertFalse(service('passwords')->verify('A-first-passphrase-71', (string) model(UserModel::class)->findById($user->id)?->password_hash));
        setting('Auth.invitationDays', 7);
    }

    public function testBannedOrInactiveAccountsGetNoInvitationAndCannotUseOne(): void
    {
        $user = $this->createUser();
        (new Invitations())->send($user);
        $token = $this->linkToken('auth/invitation');

        $user->ban();
        $this->assertFalse((new Invitations())->send($user));
        $this->send('POST', 'auth/invitation', ['token' => $token, 'password' => 'A-first-passphrase-71', 'password_confirm' => 'A-first-passphrase-71'], [])
            ->assertRedirectTo(site_url('login'));
        $this->assertFalse(service('passwords')->verify('A-first-passphrase-71', (string) model(UserModel::class)->findById($user->id)?->password_hash));
    }
}
