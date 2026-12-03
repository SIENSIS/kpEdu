<?php

declare(strict_types=1);

namespace Modules\Users\Controllers;

use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use Modules\Core\Controllers\BackendController;
use Modules\Core\Storage\UploadRefused;
use Modules\Core\Storage\UploadRules;
use Modules\Users\Services\ImportPreviews;
use Modules\Users\Services\UserImport;

/**
 * Users › Import (`backend/users/import-csv`, `users-users.import` + `reauth` on the routes; D-63-01):
 * upload a CSV (checked by the Storage service's `UploadValidator`: `.csv` only, at most
 * `Users.importMaxSize` KB), see every row's result, then confirm. The uploaded file is read in
 * the upload request and never stored; the preview (no plain passwords: hashes only) waits in
 * `ImportPreviews` (a private file of the user, named in the session), deleted when importing,
 * when starting again or after an hour.
 */
final class Import extends BackendController
{
    /** Session key of the pending preview's name (ImportPreviews). */
    public const SESSION = 'users.import';

    public function index(): string
    {
        $this->forget();
        $this->breadcrumb(lang('Users.users.title'), backend_url('users'))->breadcrumb(lang('Users.import.title'));

        return $this->render('Modules\Users\Views\import', $this->data() + ['preview' => null]);
    }

    public function template(): ResponseInterface
    {
        return $this->response
            ->setHeader('Content-Type', 'text/csv; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="users-import.csv"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(UserImport::template());
    }

    public function upload(): RedirectResponse|string
    {
        $this->forget();
        $file = $this->request->getFile('file');

        if ($file === null || ! $file->isValid()) {
            return redirect()->to(backend_url('users/import-csv'))->with('error', lang('Users.import.noFile'));
        }

        try {
            service('storage')->validator()->validate($file->getTempName(), $file->getClientName(), self::uploadRules());
        } catch (UploadRefused $e) {
            return redirect()->to(backend_url('users/import-csv'))->with('error', $e->getMessage());
        }

        $contents = (string) file_get_contents($file->getTempName());
        @unlink($file->getTempName());
        $preview = (new UserImport())->preview($contents, $this->actor(), self::maxRows());

        if ($preview['error'] !== null) {
            return redirect()->to(backend_url('users/import-csv'))->with('error', $preview['error']);
        }

        $this->keep($preview['rows']);
        $this->breadcrumb(lang('Users.users.title'), backend_url('users'))->breadcrumb(lang('Users.import.title'));

        return $this->render('Modules\Users\Views\import', $this->data() + ['preview' => $preview]);
    }

    public function confirm(): RedirectResponse
    {
        $rows = $this->pending();
        $this->forget();

        if ($rows === null) {
            return redirect()->to(backend_url('users/import-csv'))->with('error', lang('Users.import.expired'));
        }

        $result  = (new UserImport())->import($rows, $this->actor());
        $message = lang('Users.import.done', [$result['created'], $result['invited']]);

        if ($result['failed'] !== []) {
            return redirect()->to(backend_url('users'))->with('warning', $message . ' ' . implode(' ', $result['failed']));
        }

        return redirect()->to(backend_url('users'))->with('success', $message);
    }

    /**
     * The upload rules: `.csv` only (within the site's `Core.uploadTypes`), `Users.importMaxSize`.
     */
    public static function uploadRules(): UploadRules
    {
        return UploadRules::make(['csv'], self::maxSize() * 1024, false);
    }

    public static function maxSize(): int
    {
        return min(10240, max(1, (int) setting('Users.importMaxSize')));
    }

    public static function maxRows(): int
    {
        return min(10000, max(1, (int) setting('Users.importMaxRows')));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        return [
            'title'    => lang('Users.import.title'),
            'icon'     => 'bi bi-upload',
            'columns'  => UserImport::COLUMNS,
            'maxSize'  => self::maxSize(),
            'maxRows'  => self::maxRows(),
        ];
    }

    private function actor(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            throw new \RuntimeException('No signed-in user.');
        }

        return $user;
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function keep(array $rows): void
    {
        session()->set(self::SESSION, ImportPreviews::save($rows, (int) auth()->id()));
    }

    /**
     * The rows of this session's pending preview (null: none, expired or another user's).
     *
     * @return list<array<string, mixed>>|null
     */
    private function pending(): ?array
    {
        return ImportPreviews::load(session()->get(self::SESSION), (int) auth()->id());
    }

    /**
     * Deletes this session's pending preview and any expired one.
     */
    private function forget(): void
    {
        ImportPreviews::delete(session()->get(self::SESSION));
        session()->remove(self::SESSION);
        ImportPreviews::purge();
    }
}
