<?php

declare(strict_types=1);

use CodeIgniter\Router\RouteCollection;
use Modules\Core\Crud\CrudFactory;

/**
 * Routes of the Users module (discovered by CodeIgniter; never queries the database).
 *
 * - `backend/users/access/<masked id>`: a user's groups and individual permissions
 *   (`users-users.access` + `reauth`);
 * - `backend/users/import-csv…`: CSV import with a preview (`users-users.import` + `reauth`);
 * - `backend/users/bulk-groups`: group change of the list's selection (`users-users.access` + `reauth`);
 * - `backend/users/permissions`: the permission matrix (`users-matrix.view`; saving needs
 *   `users-matrix.edit` + `reauth`);
 * - `backend/users/groups…`: the groups (kpcrudy; changes need a re-authentication, checked by
 *   the controller);
 * - `backend/users…`: the users (kpcrudy). Registered last so the paths above are not taken as
 *   operations of the users' CRUD.
 *
 * @var RouteCollection $routes
 */
$routes->group(backend_path('users'), ['namespace' => 'Modules\Users\Controllers'], static function (RouteCollection $routes): void {
    $access = ['filter' => ['can:users-users.access', 'reauth']];

    // The user's masked id (D-63-02, `Crud::maskId($id, 'users')`); a plain number answers 404.
    $routes->get('access/(:segment)', 'Access::show/$1', $access + ['as' => 'users-access']);
    $routes->post('access/(:segment)', 'Access::save/$1', $access);

    // CSV import (D-63-01, D-63-03): every step needs the permission and a recent
    // re-authentication. Not `import`: that path is kpcrudy's own import of the users' CRUD.
    $import = ['filter' => ['can:users-users.import', 'reauth']];
    $routes->get('import-csv', 'Import::index', $import + ['as' => 'users-import']);
    $routes->get('import-csv/template', 'Import::template', ['filter' => 'can:users-users.import']);
    $routes->post('import-csv', 'Import::upload', ['filter' => ['can:users-users.import', 'reauth', 'ratelimit:uploads']]);
    $routes->post('import-csv/confirm', 'Import::confirm', $import);

    // Bulk group change of the users list's selection (kept in the session).
    $routes->get('bulk-groups', 'BulkGroups::show', $access + ['as' => 'users-bulk-groups']);
    $routes->post('bulk-groups', 'BulkGroups::save', $access);

    $routes->get('permissions', 'Matrix::index', ['as' => 'users-matrix', 'filter' => 'can:users-matrix.view']);
    $routes->post('permissions', 'Matrix::save', ['filter' => ['can:users-matrix.edit', 'reauth']]);
});

CrudFactory::routes($routes, 'users-groups', backend_path('users/groups'), '\Modules\Users\Controllers\Groups::index');
CrudFactory::routes($routes, 'users-users', backend_path('users'), '\Modules\Users\Controllers\Users::index');
