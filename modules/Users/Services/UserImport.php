<?php

declare(strict_types=1);

namespace Modules\Users\Services;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Config\Database;
use Modules\Auth\Models\UserProfileModel;
use Modules\Auth\Services\GroupRules;
use Modules\Auth\Services\Invitations;
use Modules\Core\Groups\GroupRegistry;
use Modules\Core\Permissions\EscalationGuard;
use Throwable;

/**
 * CSV import of user accounts (D-63-01; `backend/users/import-csv`, `users-users.import`):
 *
 * 1. `preview()` reads the file (UTF-8, header row, `,` or `;`) and checks every row without
 *    writing anything: email (required, valid, not in the file twice; an existing account is
 *    skipped), user name (given or made from the email, unique), name, groups (known, and only
 *    those the importer may grant: `EscalationGuard`), password (Shield's rules and the minimum
 *    length), `must_change` and `active` (`0`/`1`). Passwords are hashed at once: the plain text
 *    never leaves the upload request.
 * 2. `import()` creates the accounts of the valid rows, one transaction each: through Shield
 *    (email identity, hash), the groups through Auth's `GroupRules` (the same escalation rules
 *    again), the name in `user_profiles`, a forced password change (`must_change`) or, without a
 *    password, an unusable random one and an invitation link (`Invitations`). One activity entry
 *    per account and one for the import; never a password.
 */
final class UserImport
{
    public const COLUMNS = ['email', 'username', 'first_name', 'last_name', 'groups', 'password', 'must_change', 'active'];

    private const USERNAME_PATTERN = '/\A[a-zA-Z0-9.]{3,30}\z/';

    public function __construct(
        private readonly EscalationGuard $guard = new EscalationGuard(),
        private readonly GroupRules $rules = new GroupRules(),
    ) {
    }

    /**
     * The template's contents: the header and two sample rows.
     */
    public static function template(): string
    {
        return implode(',', self::COLUMNS) . "\r\n"
            . "anna.puig@example.com,anna.puig,Anna,Puig,editor,,,1\r\n"
            . "joan.serra@example.com,,Joan,Serra,user|editor,Initial-Passphrase-2026,1,1\r\n";
    }

    /**
     * Checks a CSV file. Never writes.
     *
     * @return array{rows: list<array<string, mixed>>, counts: array{create: int, skip: int, error: int}, error: string|null}
     */
    public function preview(string $contents, User $actor, int $maxRows): array
    {
        $result = ['rows' => [], 'counts' => ['create' => 0, 'skip' => 0, 'error' => 0], 'error' => null];

        if (! mb_check_encoding($contents, 'UTF-8')) {
            return ['error' => lang('Users.import.notUtf8')] + $result;
        }

        $contents = preg_replace('/\A\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $lines    = preg_split('/\r\n|\r|\n/', $contents) ?: [];
        $first    = (string) ($lines[0] ?? '');
        $sep      = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $records  = $this->records($contents, $sep);

        if ($records === []) {
            return ['error' => lang('Users.import.empty')] + $result;
        }

        $header = array_map(static fn ($name): string => strtolower(trim((string) $name)), array_shift($records));

        if (! in_array('email', $header, true)) {
            return ['error' => lang('Users.import.noEmailColumn')] + $result;
        }

        $unknown = array_values(array_diff(array_filter($header, static fn (string $name): bool => $name !== ''), self::COLUMNS));

        if ($unknown !== []) {
            return ['error' => lang('Users.import.unknownColumns', [implode(', ', $unknown)])] + $result;
        }

        if (count($records) > $maxRows) {
            return ['error' => lang('Users.import.tooManyRows', [count($records), $maxRows])] + $result;
        }

        $groups    = (new GroupRegistry())->all();
        $default   = (string) setting('AuthGroups.defaultGroup');
        $emails    = [];
        $usernames = [];
        $newUser   = new User(['id' => 0]);

        foreach ($records as $index => $record) {
            if (count(array_filter($record, static fn ($value): bool => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $values = [];

            foreach ($header as $position => $name) {
                if ($name !== '') {
                    $values[$name] = trim((string) ($record[$position] ?? ''));
                }
            }

            $row = $this->row($index + 2, $values, $groups, $default, $actor, $newUser, $emails, $usernames);
            $result['counts'][$row['status']]++;
            $result['rows'][] = $row;
        }

        if ($result['rows'] === []) {
            return ['error' => lang('Users.import.empty')] + $result;
        }

        return $result;
    }

    /**
     * Creates the accounts of the rows marked `create`. Rows are checked again (the database may
     * have changed since the preview: an email or user name now taken, a group no longer
     * grantable); a row that fails is reported, the others go on.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return array{created: int, invited: int, failed: list<string>}
     */
    public function import(array $rows, User $actor): array
    {
        $created = 0;
        $invited = 0;
        $failed  = [];
        $users   = model(UserModel::class);

        foreach ($rows as $row) {
            if (($row['status'] ?? '') !== 'create') {
                continue;
            }

            $email    = (string) $row['email'];
            $username = (string) $row['username'];

            if (UserAccounts::emailTaken($email) || $users->where('username', $username)->countAllResults() > 0) {
                $failed[] = lang('Users.import.failedTaken', [$row['line'], $email]);

                continue;
            }

            $db = Database::connect();
            $db->transException(true)->transStart();

            try {
                $user = new User(['username' => $username, 'email' => $email, 'active' => (bool) $row['active'] ? 1 : 0]);
                $hash = is_string($row['hash'] ?? null) ? $row['hash'] : service('passwords')->hash(bin2hex(random_bytes(32)));
                $user->setPasswordHash($hash);
                $users->save($user);
                $user = $users->findById($users->getInsertID());

                if (! $user instanceof User) {
                    throw new \RuntimeException('not created');
                }

                foreach ((array) $row['groups'] as $group) {
                    $this->rules->assign($actor, $user, (string) $group);
                }

                if ((string) $row['name'] !== '') {
                    model(UserProfileModel::class)->saveFor((int) $user->id, ['name' => (string) $row['name']]);
                }

                if ($row['hash'] !== null && (bool) $row['must_change']) {
                    $user->forcePasswordReset();
                }

                activity_log('Users', 'user_created', [
                    'user_id'   => $actor->id,
                    'resource'  => 'users-users',
                    'record_id' => $user->id,
                    'summary'   => $username,
                    'changes'   => ['import' => true, 'groups' => array_values((array) $row['groups']), 'invitation' => $row['hash'] === null],
                ]);

                $db->transComplete();
            } catch (Throwable $e) {
                $db->transRollback();
                $failed[] = lang('Users.import.failedRow', [$row['line'], $email]);
                log_message('error', 'User import: row {line} failed: {message}', ['line' => $row['line'], 'message' => $e->getMessage()]);

                continue;
            }

            $created++;

            if ($row['hash'] === null && (new Invitations())->send($user, $actor)) {
                $invited++;
            }
        }

        activity_log('Users', 'users_imported', [
            'user_id'  => $actor->id,
            'resource' => 'users-users',
            'summary'  => lang('Users.import.done', [$created, $invited]),
            'changes'  => ['created' => $created, 'invited' => $invited, 'failed' => count($failed)],
        ]);

        return ['created' => $created, 'invited' => $invited, 'failed' => $failed];
    }

    /**
     * @return list<list<string|null>>
     */
    private function records(string $contents, string $sep): array
    {
        $handle = fopen('php://temp', 'w+b');

        if ($handle === false) {
            return [];
        }

        fwrite($handle, $contents);
        rewind($handle);
        $records = [];

        while (($record = fgetcsv($handle, null, $sep, '"', '')) !== false) {
            if ($record === [null]) {
                continue;
            }

            $records[] = $record;
        }

        fclose($handle);

        return $records;
    }

    /**
     * Checks one row.
     *
     * @param array<string, string>                $values
     * @param array<string, array<string, mixed>>  $groups
     * @param array<string, int>                   $emails    emails seen in the file (line)
     * @param array<string, int>                   $usernames user names seen in the file (line)
     *
     * @return array<string, mixed>
     */
    private function row(int $line, array $values, array $groups, string $default, User $actor, User $newUser, array &$emails, array &$usernames): array
    {
        $errors   = [];
        $email    = mb_strtolower($values['email'] ?? '');
        $username = $values['username'] ?? '';
        $password = $values['password'] ?? '';
        $name     = trim(($values['first_name'] ?? '') . ' ' . ($values['last_name'] ?? ''));
        $status   = 'create';
        $note     = null;

        if ($email === '' || mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = lang('Users.import.errEmail');
        } elseif (isset($emails[$email])) {
            $errors[] = lang('Users.import.errDuplicate', [$emails[$email]]);
        } elseif (UserAccounts::emailTaken($email)) {
            $status = 'skip';
            $note   = lang('Users.import.exists');
        }

        if ($email !== '' && ! isset($emails[$email])) {
            $emails[$email] = $line;
        }

        if ($username !== '') {
            if (preg_match(self::USERNAME_PATTERN, $username) !== 1) {
                $errors[] = lang('Users.import.errUsername');
            } elseif (isset($usernames[strtolower($username)]) || model(UserModel::class)->where('username', $username)->countAllResults() > 0) {
                $errors[] = lang('Users.import.errUsernameTaken', [$username]);
            }
        } elseif ($status === 'create' && $errors === []) {
            // Only for an account that will be created (not for a skipped or invalid row).
            $username = $this->username($email, $usernames);
        }

        if ($username !== '') {
            $usernames[strtolower($username)] = $line;
        }

        if (mb_strlen($name) > 150) {
            $errors[] = lang('Users.import.errName');
        }

        $wanted = array_values(array_unique(array_filter(array_map(static fn (string $g): string => strtolower(trim($g)), explode('|', $values['groups'] ?? '')), static fn (string $g): bool => $g !== '')));

        if ($wanted === []) {
            $wanted = [$default];
        }

        foreach ($wanted as $group) {
            if (! isset($groups[$group])) {
                $errors[] = lang('Users.import.errGroupUnknown', [$group]);
            } elseif (! $this->guard->canAddToGroup($actor, $newUser, $group)) {
                $errors[] = lang('Users.import.errGroupRefused', [$group]);
            }
        }

        $flags = [];

        foreach (['must_change' => $password !== '', 'active' => true] as $flag => $fallback) {
            $value = $values[$flag] ?? '';

            if ($value === '') {
                $flags[$flag] = $fallback;
            } elseif (in_array($value, ['0', '1'], true)) {
                $flags[$flag] = $value === '1';
            } else {
                $errors[] = lang('Users.import.errFlag', [$flag]);
                $flags[$flag] = $fallback;
            }
        }

        $hash = null;

        if ($password !== '') {
            // Shield's validators against the new account (its `strong_password` rule would check
            // the signed-in importer's own data instead).
            $check = service('passwords')->check($password, new User(['email' => $email, 'username' => $username]));

            $maxBytes = config('Auth')->hashAlgorithm === PASSWORD_BCRYPT ? 72 : 255;

            if (strlen($password) > $maxBytes) {
                $errors[] = lang('Users.import.errPasswordLong', [$maxBytes]);
            } elseif (! $check->isOK()) {
                $errors[] = lang('Users.import.errPassword', [(string) $check->reason()]);
            } elseif ($status === 'create') {
                $hash = service('passwords')->hash($password);
            }
        } elseif (! $flags['active']) {
            $errors[] = lang('Users.import.errInactiveNoPassword');
        }

        if ($errors !== []) {
            $status = 'error';
        }

        return [
            'line'        => $line,
            'email'       => $email,
            'username'    => $username,
            'name'        => $name,
            'groups'      => $wanted,
            'hash'        => $hash,
            'password'    => $password !== '',
            'must_change' => $flags['must_change'] && $password !== '',
            'active'      => $flags['active'],
            'status'      => $status,
            'messages'    => $note !== null && $errors === [] ? [$note] : $errors,
        ];
    }

    /**
     * A user name made from the email's local part: letters, digits and dots, 3–30 characters,
     * unique in the database and in the file (`.2`, `.3`… added).
     *
     * @param array<string, int> $usernames
     */
    private function username(string $email, array $usernames): string
    {
        $base = (string) preg_replace('/[^a-z0-9.]+/', '', strtolower((string) strstr($email, '@', true)));
        $base = trim((string) preg_replace('/\.{2,}/', '.', $base), '.');
        $base = substr(str_pad($base, 3, '0'), 0, 26);
        $name = $base;

        for ($n = 2; isset($usernames[$name]) || model(UserModel::class)->where('username', $name)->countAllResults() > 0; $n++) {
            $name = $base . '.' . $n;
        }

        return $name;
    }
}
