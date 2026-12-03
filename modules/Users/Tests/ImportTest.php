<?php

declare(strict_types=1);

namespace Modules\Users\Tests;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;
use CodeIgniter\Shield\Models\UserModel;
use Modules\Auth\Services\Invitations;
use Modules\Auth\Services\LinkTokens;
use Modules\Core\Storage\UploadRefused;
use Modules\Users\Controllers\Import;
use Modules\Users\Services\ImportPreviews;
use Modules\Users\Services\UserImport;

/**
 * CSV import of users (D-63-01): the preview reports every kind of row error and writes nothing;
 * confirming creates accounts with a password (forced change honoured) or with an invitation
 * (email, hashed single-use link); groups only within the importer's rights; limits; the
 * permission, the re-authentication and the activity log.
 *
 * @internal
 */
final class ImportTest extends UsersTestCase
{
    private const HEADER = "email,username,first_name,last_name,groups,password,must_change,active\n";

    private function admin(): User
    {
        $admin = $this->createUser('boss@example.com', 'admin');
        $this->login('boss@example.com');

        return $this->fresh($admin);
    }

    /**
     * @param array{rows: list<array<string, mixed>>} $preview
     *
     * @return array<string, array<string, mixed>> rows by email (the first one; or line)
     */
    private function rows(array $preview): array
    {
        $rows = [];

        foreach ($preview['rows'] as $row) {
            $rows[$row['email'] !== '' ? $row['email'] : 'line' . $row['line']] ??= $row;
        }

        return $rows;
    }

    public function testThePreviewReportsEveryKindOfRowAndWritesNothing(): void
    {
        $admin = $this->admin();
        $users = model(UserModel::class)->countAllResults();
        $csv   = self::HEADER
            . "new.one@example.com,,Nova,Una,,,,\n"                              // create, invitation
            . "boss@example.com,,,,,,,\n"                                        // skip: exists
            . "not-an-email,,,,,,,\n"                                            // invalid email
            . "new.one@example.com,,,,,,,\n"                                     // duplicate in the file
            . "x@example.com,,,,nosuchgroup,,,\n"                                // unknown group
            . "y@example.com,,,,superadmin,,,\n"                                 // group the admin may not grant
            . "z@example.com,,,,,password,,\n"                                   // password refused
            . "w@example.com,,,,,,2,\n"                                          // bad flag
            . "v@example.com,bad name!,,,,,,\n"                                  // bad user name
            . "u@example.com,,,,,,,0\n"                                          // inactive without password
            . "pw.user@example.com,pwuser,,,user|editor,Correct-Horse-Battery-88,0,1\n";
        $preview = (new UserImport())->preview($csv, $admin, 100);
        $rows    = $this->rows($preview);

        $this->assertNull($preview['error']);
        $this->assertSame(['create' => 2, 'skip' => 1, 'error' => 8], $preview['counts']);
        $this->assertSame('create', $rows['new.one@example.com']['status']);
        $this->assertSame('new.one', $rows['new.one@example.com']['username'], 'The user name comes from the email.');
        $this->assertSame('Nova Una', $rows['new.one@example.com']['name']);
        $default = setting('AuthGroups.defaultGroup');
        $this->assertSame([is_string($default) ? $default : ''], $rows['new.one@example.com']['groups']);
        $this->assertNull($rows['new.one@example.com']['hash']);
        $this->assertSame('skip', $rows['boss@example.com']['status']);
        $this->assertSame('error', $rows['not-an-email']['status']);
        $this->assertStringContainsString(lang('Users.import.errDuplicate', [2]), implode(' ', $preview['rows'][3]['messages']));
        $this->assertSame([lang('Users.import.errGroupUnknown', ['nosuchgroup'])], $rows['x@example.com']['messages']);
        $this->assertSame([lang('Users.import.errGroupRefused', ['superadmin'])], $rows['y@example.com']['messages']);
        $this->assertStringStartsWith(lang('Users.import.errPassword', ['']), $rows['z@example.com']['messages'][0]);
        $this->assertSame([lang('Users.import.errFlag', ['must_change'])], $rows['w@example.com']['messages']);
        $this->assertSame([lang('Users.import.errUsername')], $rows['v@example.com']['messages']);
        $this->assertSame([lang('Users.import.errInactiveNoPassword')], $rows['u@example.com']['messages']);

        // The password is hashed at once; the preview never holds it in plain text.
        $this->assertTrue(service('passwords')->verify('Correct-Horse-Battery-88', (string) $rows['pw.user@example.com']['hash']));
        $this->assertStringNotContainsString('Correct-Horse-Battery-88', (string) json_encode($preview));

        $this->assertSame($users, model(UserModel::class)->countAllResults(), 'Nothing written before confirming.');
    }

    public function testTheFileLevelChecks(): void
    {
        $admin  = $this->admin();
        $import = new UserImport();

        $this->assertSame(lang('Users.import.noEmailColumn'), $import->preview("name\nx\n", $admin, 10)['error']);
        $this->assertSame(lang('Users.import.unknownColumns', ['role']), $import->preview("email,role\na@example.com,x\n", $admin, 10)['error']);
        $this->assertSame(lang('Users.import.tooManyRows', [3, 2]), $import->preview("email\na@example.com\nb@example.com\nc@example.com\n", $admin, 2)['error']);
        $this->assertSame(lang('Users.import.notUtf8'), $import->preview("email\n\xFF\xFE@example.com\n", $admin, 10)['error']);
        $this->assertSame(lang('Users.import.empty'), $import->preview("email\n", $admin, 10)['error']);

        // Semicolons, a BOM and spaces in the header.
        $preview = $import->preview("\xEF\xBB\xBF Email ;groups\na@example.com;editor\n", $admin, 10);
        $this->assertNull($preview['error']);
        $this->assertSame(['editor'], $preview['rows'][0]['groups']);

        // Only .csv files within the size limit (the Storage service's validator).
        setting('Users.importMaxSize', 1);
        $rules = Import::uploadRules();
        $this->assertSame(['csv'], $rules->types);
        $this->assertSame(1024, $rules->maxSize);

        foreach ([['users.txt', "email\n"], ['users.php', '<?php echo 1;'], ['big.csv', str_repeat("a@example.com\n", 200)]] as [$name, $contents]) {
            $path = (string) tempnam(sys_get_temp_dir(), 'kpt');
            file_put_contents($path, $contents);

            try {
                service('storage')->validator()->validate($path, $name, $rules);
                $this->fail($name . ' was accepted.');
            } catch (UploadRefused) {
                $this->addToAssertionCount(1);
            } finally {
                @unlink($path);
            }
        }

        setting('Users.importMaxSize', 2048);
    }

    public function testConfirmingCreatesAccountsWithAPasswordOrAnInvitation(): void
    {
        $admin   = $this->admin();
        $csv     = self::HEADER
            . "pw.user@example.com,pwuser,Pere,Vila,user|editor,Correct-Horse-Battery-88,,\n"
            . "free.user@example.com,,,,,Correct-Horse-Battery-89,0,\n"
            . "invited@example.com,,Iris,Mas,,,,\n";
        $preview = (new UserImport())->preview($csv, $admin, 100);
        $name    = ImportPreviews::save($preview['rows'], (int) $admin->id);

        $this->send('POST', 'backend/users/import-csv/confirm', [], [Import::SESSION => $name] + $_SESSION)->assertRedirectTo(site_url('backend/users'));
        $this->assertNull(ImportPreviews::load($name, (int) $admin->id), 'The preview is deleted after the import.');

        $users = model(UserModel::class);
        $pw    = $users->findByCredentials(['email' => 'pw.user@example.com']);
        $this->assertNotNull($pw);
        $this->assertSame('pwuser', $pw->username);
        $this->assertEqualsCanonicalizing(['user', 'editor'], $pw->getGroups());
        $this->assertTrue(service('passwords')->verify('Correct-Horse-Battery-88', (string) $pw->password_hash));
        $this->assertTrue($pw->requiresPasswordReset(), 'must_change defaults to 1 with a password.');
        $this->assertSame('Pere Vila', db_connect()->table('user_profiles')->where('user_id', $pw->id)->get()->getRow()?->name);

        $free = $users->findByCredentials(['email' => 'free.user@example.com']);
        $this->assertNotNull($free);
        $this->assertFalse($free->requiresPasswordReset());

        $invited = $users->findByCredentials(['email' => 'invited@example.com']);
        $this->assertNotNull($invited);
        $this->assertTrue((new Invitations())->pending((int) $invited->id));
        $this->assertSame(['invited@example.com'], $this->lastEmail()['recipients'] ?? null);
        $token = $this->linkToken('auth/invitation');
        $this->assertSame(hash('sha256', $token), model(UserIdentityModel::class)->where('user_id', $invited->id)->where('type', LinkTokens::INVITATION)->first()?->secret);

        // Activity: one entry per account and one for the import; never a password.
        $this->assertSame(3, db_connect()->table('activity_log')->where('action', 'user_created')->countAllResults());
        $this->assertSame(1, db_connect()->table('activity_log')->where('action', 'users_imported')->countAllResults());
        $this->assertSame(0, db_connect()->table('activity_log')->like('changes', 'Correct-Horse')->countAllResults());

        // The invitation sets the password once; the same preview cannot be imported twice.
        $this->send('POST', 'auth/invitation', ['token' => $token, 'password' => 'Iris-first-passphrase-7', 'password_confirm' => 'Iris-first-passphrase-7'], [])->assertRedirectTo(site_url('login'));
        $this->assertTrue(service('passwords')->verify('Iris-first-passphrase-7', (string) $users->findById($invited->id)?->password_hash));

        $this->login('boss@example.com');
        $this->send('POST', 'backend/users/import-csv/confirm', [], [Import::SESSION => $name] + $_SESSION)->assertRedirectTo(site_url('backend/users/import-csv'));
        $this->assertSame(3, db_connect()->table('activity_log')->where('action', 'user_created')->countAllResults());
    }

    public function testAnImporterOnlyGivesGroupsTheyCouldGiveByHand(): void
    {
        // A user with the import permission but not the admin group's permissions.
        $actor   = $this->loginWith('users-users.list', 'users-users.add', 'users-users.import');
        $preview = (new UserImport())->preview(self::HEADER . "a@example.com,,,,admin,,,\nb@example.com,,,,superadmin,,,\n", $this->fresh($actor), 10);

        $this->assertSame(['create' => 0, 'skip' => 0, 'error' => 2], $preview['counts']);

        // A forged preview (a row changed after the check) still goes through GroupRules.
        $rows = [['line' => 2, 'email' => 'forged@example.com', 'username' => 'forged', 'name' => '', 'groups' => ['admin'], 'hash' => null, 'password' => false, 'must_change' => false, 'active' => true, 'status' => 'create', 'messages' => []]];
        $result = (new UserImport())->import($rows, $this->fresh($actor));
        $this->assertSame(0, $result['created']);
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => 'forged@example.com']));
    }

    public function testThePermissionAndTheReauthenticationAreRequired(): void
    {
        $this->loginWith('users-users.list', 'users-users.add');
        $this->send('GET', 'backend/users/import-csv')->assertStatus(403);
        $this->send('GET', 'backend/users/import-csv/template')->assertStatus(403);
        $this->send('POST', 'backend/users/import-csv/confirm')->assertStatus(403);

        $admin = $this->admin();
        $name  = ImportPreviews::save([['line' => 2, 'email' => 'late@example.com', 'username' => 'late', 'name' => '', 'groups' => ['user'], 'hash' => null, 'password' => false, 'must_change' => false, 'active' => true, 'status' => 'create', 'messages' => []]], (int) $admin->id);
        $this->later(16 * 60);
        $this->send('POST', 'backend/users/import-csv/confirm', [], [Import::SESSION => $name] + $_SESSION)->assertRedirectTo(site_url('auth/reauth'));
        $this->assertNull(model(UserModel::class)->findByCredentials(['email' => 'late@example.com']));
    }

    public function testTheScreenAndTheTemplate(): void
    {
        $this->admin();
        $this->send('GET', 'backend/users')->assertSee(backend_url('users/import-csv'));
        $screen = $this->send('GET', 'backend/users/import-csv');
        $screen->assertOK();
        $screen->assertSee('multipart/form-data');

        $template = $this->send('GET', 'backend/users/import-csv/template');
        $template->assertOK();
        $this->assertStringContainsString('text/csv', $template->response()->getHeaderLine('Content-Type'));
        $this->assertStringStartsWith(implode(',', UserImport::COLUMNS), (string) $template->response()->getBody());
    }
}
