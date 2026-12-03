<?php

declare(strict_types=1);

namespace Modules\Users\Services;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Modules\Auth\Exceptions\GroupRuleException;
use Modules\Auth\Services\GroupRules;
use Modules\Auth\Services\Invitations;
use Modules\Auth\Services\SessionTracker;
use Modules\Core\Permissions\Authorization;

/**
 * Bulk actions on users (the users list's "Actions on the selection", session 63): every
 * selected account is checked one by one with the rules of the single action:
 *
 * - `UserAccounts::canManage()`: nobody acts on their own account nor on a stronger one
 *   (`EscalationGuard::canManageUser()`);
 * - the last active superadmin is never banned nor deactivated;
 * - groups only through Auth's `GroupRules` (escalation rules, the last superadmin keeps the
 *   group; sessions regenerated);
 * - an action that changes nothing (ban a banned account…) is reported, not repeated.
 *
 * The result lists the accounts done and those refused with the reason; each change writes its
 * own activity entry (the account services' entries, or `user_activated`/`user_deactivated`).
 */
final class UserBulk
{
    public const ACTIONS = ['ban', 'unban', 'activate', 'deactivate', 'forcereset', 'logout', 'invite'];

    public function __construct(
        private readonly UserAccounts $accounts = new UserAccounts(),
        private readonly GroupRules $rules = new GroupRules(),
    ) {
    }

    /**
     * @param list<int|string> $ids
     *
     * @return array{done: list<string>, refused: array<string, string>}
     */
    public function run(string $action, array $ids, User $actor): array
    {
        $result = ['done' => [], 'refused' => []];

        foreach ($this->targets($ids) as $target) {
            $name = (string) $target->username;

            if (! $this->accounts->canManage($actor, $target)) {
                $result['refused'][$name] = lang((int) $target->id === (int) $actor->id ? 'Users.bulk.refusedSelf' : 'Users.bulk.refusedStronger');

                continue;
            }

            $reason = $this->apply($action, $target, $actor);

            if ($reason === null) {
                $result['done'][] = $name;
            } else {
                $result['refused'][$name] = $reason;
            }
        }

        return $result;
    }

    /**
     * Adds the accounts to a group, or removes them from it.
     *
     * @param list<int|string> $ids
     *
     * @return array{done: list<string>, refused: array<string, string>}
     */
    public function groups(array $ids, string $group, bool $add, User $actor): array
    {
        $result = ['done' => [], 'refused' => []];

        foreach ($this->targets($ids) as $target) {
            $name = (string) $target->username;

            if ($target->inGroup($group) === $add) {
                $result['refused'][$name] = lang($add ? 'Users.bulk.alreadyInGroup' : 'Users.bulk.notInGroup');

                continue;
            }

            try {
                $add ? $this->rules->assign($actor, $target, $group) : $this->rules->remove($actor, $target, $group);
                $result['done'][] = $name;
            } catch (GroupRuleException $e) {
                $result['refused'][$name] = $e->getMessage();
            }
        }

        return $result;
    }

    /**
     * A short report: "12 done, 2 refused: ana (reason), …" (at most 10 names).
     *
     * @param array{done: list<string>, refused: array<string, string>} $result
     */
    public static function message(array $result): string
    {
        $message = lang('Users.bulk.result', [count($result['done']), count($result['refused'])]);

        if ($result['refused'] !== []) {
            $items = [];

            foreach (array_slice($result['refused'], 0, 10, true) as $name => $reason) {
                $items[] = $name . ' (' . $reason . ')';
            }

            $message .= ' ' . implode('; ', $items) . (count($result['refused']) > 10 ? '; …' : '');
        }

        return $message;
    }

    /**
     * @param list<int|string> $ids
     *
     * @return list<User>
     */
    private function targets(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        /** @var list<User> $users */
        $users = model(UserModel::class)->whereIn('id', $ids)->where('deleted_at', null)->findAll();

        return $users;
    }

    /**
     * Applies one action; null when done, else the reason it was refused.
     */
    private function apply(string $action, User $target, User $actor): ?string
    {
        return match ($action) {
            'ban'        => $target->isBanned() ? lang('Users.bulk.alreadyBanned') : ($this->lastSuperadmin($target) ? lang('Users.bulk.lastSuperadmin') : $this->toggleBan($target, $actor)),
            'unban'      => ! $target->isBanned() ? lang('Users.bulk.notBanned') : $this->toggleBan($target, $actor),
            'activate'   => (bool) $target->active ? lang('Users.bulk.alreadyActive') : $this->setActive($target, true, $actor),
            'deactivate' => ! (bool) $target->active ? lang('Users.bulk.alreadyInactive') : ($this->lastSuperadmin($target) ? lang('Users.bulk.lastSuperadmin') : $this->setActive($target, false, $actor)),
            'forcereset' => $this->done(fn () => $this->accounts->forceReset($target, $actor)),
            'logout'     => $this->done(fn () => $this->accounts->logoutEverywhere($target, $actor)),
            'invite'     => ! (new Invitations())->pending((int) $target->id) ? lang('Users.bulk.noInvitation') : ((new Invitations())->send($target, $actor) ? null : lang('Users.bulk.notSent')),
            default      => lang('Users.bulk.unknown'),
        };
    }

    private function done(callable $callback): null
    {
        $callback();

        return null;
    }

    private function toggleBan(User $target, User $actor): null
    {
        $this->accounts->toggleBan($target, $actor);

        return null;
    }

    private function setActive(User $target, bool $active, User $actor): null
    {
        model(UserModel::class)->update($target->id, ['active' => $active ? 1 : 0]);

        if (! $active) {
            (new SessionTracker())->endOthers((int) $target->id, SessionTracker::END_REVOKED);
        }

        activity_log('Users', $active ? 'user_activated' : 'user_deactivated', [
            'user_id'   => $actor->id,
            'resource'  => 'users-users',
            'record_id' => $target->id,
            'summary'   => (string) $target->username,
        ]);

        return null;
    }

    /**
     * Whether the account is the only active, unbanned superadmin left.
     */
    private function lastSuperadmin(User $target): bool
    {
        if (! Authorization::isSuperadmin($target)) {
            return false;
        }

        $others = db_connect()->table('auth_groups_users g')
            ->join('users u', 'u.id = g.user_id')
            ->where('g.group', Authorization::SUPERADMIN)
            ->where('u.id !=', $target->id)
            ->where('u.active', 1)
            ->where('u.deleted_at', null)
            ->groupStart()->where('u.status', null)->orWhere('u.status !=', 'banned')->groupEnd()
            ->countAllResults();

        return $others === 0;
    }
}
