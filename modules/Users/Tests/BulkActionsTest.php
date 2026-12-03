<?php

declare(strict_types=1);

namespace Modules\Users\Tests;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Modules\Auth\Services\Invitations;
use Modules\Users\Controllers\BulkGroups;
use Modules\Users\Services\UserBulk;

/**
 * Bulk actions on the users list: each action on several users, the single action's rules
 * checked account by account (self-protection, stronger accounts, the last superadmin, groups
 * through GroupRules with a re-authentication), forged selections and partial results.
 *
 * @internal
 */
final class BulkActionsTest extends UsersTestCase
{
    /**
     * @param list<User> $users
     */
    private function bulk(string $action, array $users): \CodeIgniter\Test\TestResponse
    {
        return $this->send('POST', 'backend/users/bulk', [
            'action' => $action,
            'ids'    => array_map(fn (User $user): string => $this->code($user->id), $users),
        ]);
    }

    public function testBanUnbanDeactivateActivateForceresetAndLogoutOnSeveralUsers(): void
    {
        $boss = $this->createUser('boss@example.com', 'admin');
        $ana  = $this->createUser('ana@example.com', 'user');
        $bob  = $this->createUser('bob@example.com', 'editor');
        $this->login('boss@example.com');

        $this->bulk('bulkban', [$ana, $bob])->assertRedirect();
        $this->assertTrue($this->fresh($ana)->isBanned());
        $this->assertTrue($this->fresh($bob)->isBanned());
        $this->assertSame(2, db_connect()->table('activity_log')->where('action', 'user_banned')->countAllResults());

        $this->bulk('bulkunban', [$ana, $bob]);
        $this->assertFalse($this->fresh($ana)->isBanned());

        $this->bulk('bulkdeactivate', [$ana, $bob]);
        $this->assertFalse((bool) $this->fresh($ana)->active);
        $this->assertFalse((bool) $this->fresh($bob)->active);
        $this->assertSame(2, db_connect()->table('activity_log')->where('action', 'user_deactivated')->countAllResults());

        $this->bulk('bulkactivate', [$ana, $bob]);
        $this->assertTrue((bool) $this->fresh($ana)->active);

        $this->bulk('bulkforcereset', [$ana, $bob]);
        $this->assertTrue($this->fresh($ana)->requiresPasswordReset());
        $this->assertTrue($this->fresh($bob)->requiresPasswordReset());

        $this->bulk('bulklogout', [$ana, $bob]);
        $this->assertSame(2, db_connect()->table('activity_log')->where('action', 'logged_out_everywhere')->countAllResults());
        $this->assertNotNull($boss->id);
    }

    public function testSelfAndStrongerAccountsAreRefusedAndThePartialResultIsReported(): void
    {
        $boss = $this->createUser('boss@example.com', 'admin');
        $ana  = $this->createUser('ana@example.com', 'user');
        $root = $this->createUser('root@example.com', 'superadmin');
        $this->login('boss@example.com');

        // kpcrudy drops the accounts the single action would not offer (canManage), so the admin's
        // own and the superadmin's are never touched.
        $this->bulk('bulkban', [$boss, $ana, $root]);
        $this->assertTrue($this->fresh($ana)->isBanned());
        $this->assertFalse($this->fresh($boss)->isBanned());
        $this->assertFalse($this->fresh($root)->isBanned());

        // The service checks again (a forged selection): the report names the refused accounts.
        $result = (new UserBulk())->run('deactivate', [$boss->id, $ana->id, $root->id], $this->fresh($boss));
        $this->assertSame(['ana'], $result['done']);
        $this->assertSame(['boss' => lang('Users.bulk.refusedSelf'), 'root' => lang('Users.bulk.refusedStronger')], $result['refused']);
        $this->assertTrue((bool) $this->fresh($root)->active);
        $this->assertStringContainsString(lang('Users.bulk.result', [1, 2]), UserBulk::message($result));

        // Nothing changes twice: banning a banned account is reported.
        $again = (new UserBulk())->run('ban', [$ana->id], $this->fresh($boss));
        $this->assertSame(['ana' => lang('Users.bulk.alreadyBanned')], $again['refused']);
    }

    public function testTheLastActiveSuperadminIsNeverBannedNorDeactivated(): void
    {
        $root  = $this->createUser('root@example.com', 'superadmin');
        $other = $this->createUser('other@example.com', 'superadmin');
        $this->login('root@example.com');

        // Another superadmin can be banned while one stays active…
        $result = (new UserBulk())->run('ban', [$other->id], $this->fresh($root));
        $this->assertSame(['other'], $result['done']);

        // …but not the last active one: with `root` inactive, `other` is the only one left.
        (new UserBulk())->run('unban', [$other->id], $this->fresh($root));
        model(UserModel::class)->update($root->id, ['active' => 0]);
        $result = (new UserBulk())->run('deactivate', [$other->id], $this->fresh($root));
        $this->assertSame(['other' => lang('Users.bulk.lastSuperadmin')], $result['refused']);
        $this->assertTrue((bool) $this->fresh($other)->active);
    }

    public function testAForgedPostWithoutThePermissionChangesNothing(): void
    {
        $ana = $this->loginWith('users-users.list');
        $bob = $this->createUser('bob@example.com', 'user');

        foreach (['bulkban', 'bulkdeactivate', 'bulkforcereset', 'bulkgroups'] as $action) {
            $this->bulk($action, [$bob])->assertRedirect();
        }

        $bob = $this->fresh($bob);
        $this->assertFalse($bob->isBanned());
        $this->assertTrue((bool) $bob->active);
        $this->assertFalse($bob->requiresPasswordReset());
        $this->assertNull(session(BulkGroups::SESSION));
        $this->assertNotNull($ana->id);

        // Plain numeric ids are not codes: nothing is selected.
        $this->createUser('boss@example.com', 'admin');
        $this->login('boss@example.com');
        $this->send('POST', 'backend/users/bulk', ['action' => 'bulkban', 'ids' => [(string) $bob->id]]);
        $this->assertFalse($this->fresh($bob)->isBanned());
    }

    public function testGroupsThroughTheirScreenWithTheEscalationRulesAndAReauthentication(): void
    {
        $this->createUser('boss@example.com', 'admin');
        $ana = $this->createUser('ana@example.com', 'user');
        $bob = $this->createUser('bob@example.com', 'user');
        $this->login('boss@example.com');

        $this->bulk('bulkgroups', [$ana, $bob])->assertRedirectTo(site_url('backend/users/bulk-groups'));
        $this->send('GET', 'backend/users/bulk-groups')->assertOK();

        // An admin cannot give superadmin; editor is fine.
        $this->send('POST', 'backend/users/bulk-groups', ['group' => 'superadmin', 'change' => 'add'])->assertRedirectTo(site_url('backend/users'));
        $this->assertFalse($this->fresh($ana)->inGroup('superadmin'));

        $this->bulk('bulkgroups', [$ana, $bob]);
        $this->send('POST', 'backend/users/bulk-groups', ['group' => 'editor', 'change' => 'add']);
        $this->assertTrue($this->fresh($ana)->inGroup('editor'));
        $this->assertTrue($this->fresh($bob)->inGroup('editor'));
        $this->assertSame(2, db_connect()->table('activity_log')->where('action', 'group_added')->where('summary', 'editor')->countAllResults());

        // Removing needs a recent re-authentication too.
        $this->bulk('bulkgroups', [$ana]);
        $this->later(16 * 60);
        $this->send('POST', 'backend/users/bulk-groups', ['group' => 'editor', 'change' => 'remove'])->assertRedirectTo(site_url('auth/reauth'));
        $this->assertTrue($this->fresh($ana)->inGroup('editor'));
    }

    public function testResendInvitationOnlyToPendingOnes(): void
    {
        $boss    = $this->createUser('boss@example.com', 'admin');
        $invited = $this->createUser('invited@example.com', 'user');
        $ana     = $this->createUser('ana@example.com', 'user');
        (new Invitations())->send($invited);
        $this->sentEmails = [];

        $result = (new UserBulk())->run('invite', [$invited->id, $ana->id], $this->fresh($boss));
        $this->assertSame(['invited'], $result['done']);
        $this->assertSame(['ana' => lang('Users.bulk.noInvitation')], $result['refused']);
        $this->assertCount(1, $this->sentEmails);
    }

    public function testTheListOffersTheBulkActions(): void
    {
        $this->createUser('boss@example.com', 'admin');
        $this->createUser('ana@example.com', 'user');
        $this->login('boss@example.com');

        $html = (string) $this->send('GET', 'backend/users')->getBody();

        foreach (['bulkban', 'bulkunban', 'bulkdeactivate', 'bulkactivate', 'bulkforcereset', 'bulklogout', 'bulkinvite', 'bulkgroups'] as $action) {
            $this->assertStringContainsString('value="' . $action . '"', $html, $action);
        }
    }
}
