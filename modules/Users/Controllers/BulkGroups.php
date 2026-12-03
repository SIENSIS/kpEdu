<?php

declare(strict_types=1);

namespace Modules\Users\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Entities\User;
use Modules\Core\Controllers\BackendController;
use Modules\Core\Groups\GroupRegistry;
use Modules\Users\Services\UserBulk;

/**
 * Add the selected users to a group, or remove them from it (`backend/users/bulk-groups`,
 * `users-users.access` + `reauth`): the users list's "Change groups" bulk action keeps the
 * selection (ids already filtered by kpcrudy's per-record check) in the session and opens this
 * screen; every account is checked again by `UserBulk::groups()` (Auth's `GroupRules`).
 */
final class BulkGroups extends BackendController
{
    public const SESSION = 'users.bulkGroups';

    public function show(): RedirectResponse|string
    {
        $ids = $this->selection();

        if ($ids === []) {
            return redirect()->to(backend_url('users'))->with('error', lang('Users.bulk.noSelection'));
        }

        $this->breadcrumb(lang('Users.users.title'), backend_url('users'))->breadcrumb(lang('Users.bulk.groups'));
        $groups = [];

        foreach ((new GroupRegistry())->all() as $name => $group) {
            $groups[$name] = (string) $group['title'];
        }

        return $this->render('Modules\Users\Views\bulk_groups', [
            'title'  => lang('Users.bulk.groups'),
            'icon'   => 'bi bi-diagram-3',
            'count'  => count($ids),
            'groups' => $groups,
        ]);
    }

    public function save(): RedirectResponse
    {
        $ids    = $this->selection();
        $group  = (string) $this->request->getPost('group');
        $change = (string) $this->request->getPost('change');
        $actor  = auth()->user();

        if ($ids === [] || ! $actor instanceof User) {
            return redirect()->to(backend_url('users'))->with('error', lang('Users.bulk.noSelection'));
        }

        if (! array_key_exists($group, (new GroupRegistry())->all()) || ! in_array($change, ['add', 'remove'], true)) {
            return redirect()->to(backend_url('users/bulk-groups'))->with('error', lang('Users.bulk.chooseGroup'));
        }

        $result = (new UserBulk())->groups($ids, $group, $change === 'add', $actor);
        session()->remove(self::SESSION);

        return redirect()->to(backend_url('users'))->with($result['refused'] === [] ? 'success' : 'warning', UserBulk::message($result));
    }

    /**
     * @return list<int>
     */
    private function selection(): array
    {
        $ids = session()->get(self::SESSION);

        return is_array($ids) ? array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)) : [];
    }
}
