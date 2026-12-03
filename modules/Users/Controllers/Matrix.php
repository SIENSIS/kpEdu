<?php

declare(strict_types=1);

namespace Modules\Users\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Modules\Core\Controllers\BackendController;
use Modules\Core\Groups\GroupRegistry;
use Modules\Core\Permissions\EscalationException;
use Modules\Users\Services\PermissionMatrix;

/**
 * The permission matrix (`backend/users/permissions`), one group at a time (D-64-01):
 *
 * - `?group=<name>` shows that group's permissions (an unknown group is a 404); without it, the
 *   first group the user may edit (else the first group);
 * - `?compare=1`: every group side by side, read-only (auditing, printing);
 * - `users-matrix.view` shows it, `users-matrix.edit` + `reauth` save it: the POST names one group
 *   (`group`) and only that group is saved (`PermissionMatrix::save()`: escalation rules first,
 *   implied permissions, Shield's matrix, `privilegesChanged`, activity log). Groups the user may
 *   not change (their own, `superadmin`) are read-only.
 */
final class Matrix extends BackendController
{
    public function index(): string
    {
        $actor  = $this->currentUser();
        $matrix = new PermissionMatrix();
        $groups = (new GroupRegistry())->all();
        $edit   = $this->can('users-matrix.edit');

        $editable = [];

        foreach (array_keys($groups) as $name) {
            $editable[$name] = $edit && $name !== 'superadmin' && $matrix->canEditGroup($actor, $name);
        }

        $this->breadcrumb(lang('Users.matrix.title'), backend_url('users/permissions'));

        if ($this->request->getGet('compare') !== null) {
            $this->breadcrumb(lang('Users.matrix.compare'));

            return $this->render('Modules\Users\Views\matrix_compare', [
                'title'    => lang('Users.matrix.compareTitle'),
                'icon'     => 'bi bi-grid-3x3',
                'blocks'   => $matrix->blocks(),
                'groups'   => $groups,
                'grants'   => $matrix->grants(),
                'backUrl'  => backend_url('users/permissions'),
            ]);
        }

        $group = $this->request->getGet('group');

        if ($group === null || $group === '') {
            $group = array_key_first(array_filter($editable)) ?? array_key_first($groups);
        }

        if (! is_string($group) || ! isset($groups[$group])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $this->breadcrumb((string) $groups[$group]['title']);

        return $this->render('Modules\Users\Views\matrix', [
            'title'      => lang('Users.matrix.title'),
            'subtitle'   => lang('Users.matrix.subtitle'),
            'icon'       => 'bi bi-grid-3x3',
            'blocks'     => $matrix->blocks(),
            'groups'     => $groups,
            'group'      => $group,
            'grants'     => $matrix->grants()[$group] ?? [],
            'editable'   => $editable,
            'canEdit'    => $editable[$group],
            'formAction' => backend_url('users/permissions'),
        ]);
    }

    public function save(): RedirectResponse
    {
        $group  = $this->request->getPost('group');
        $groups = (new GroupRegistry())->all();

        if (! is_string($group) || ! isset($groups[$group])) {
            throw PageNotFoundException::forPageNotFound();
        }

        $posted = $this->request->getPost('grants');
        $mine   = is_array($posted) && is_array($posted[$group] ?? null) ? $posted[$group] : [];
        $back   = backend_url('users/permissions') . '?group=' . rawurlencode($group);

        try {
            // Only the named group: anything posted for other groups is ignored.
            $changed = (new PermissionMatrix())->save($this->currentUser(), [$group => $mine]);
        } catch (EscalationException $e) {
            return redirect()->to($back)->with('error', $e->getMessage());
        }

        return redirect()->to($back)->with($changed === [] ? 'info' : 'success', $changed === []
            ? lang('Users.matrix.unchanged')
            : lang('Users.matrix.saved', [implode(', ', $changed)]));
    }
}
