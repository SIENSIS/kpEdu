<?php

declare(strict_types=1);

namespace Modules\Pages\Controllers;

use CodeIgniter\Exceptions\PageNotFoundException;
use Kpcrudy\Crud;
use Modules\Pages\Services\ArticleConverter;
use Modules\Pages\Services\PageRepository;
use Modules\Pages\Services\PageSections;
use Modules\Pages\Services\Revisions;

/**
 * The section editor of a page (`backend/pages/<id>/sections`, D-45-01; docs/pages.md, "Pages
 * built from sections"): `pages.edit` on the routes and the page's own record rules
 * (`$crud->isAllowed('edit', $page)`, the same resolver as the CRUD) on every request. The list,
 * gallery and forms are shared with reusable blocks (`SectionEditor`); a page adds the editor's
 * tab bar (Content, Page, Revisions; D-67-01) and a preview link. Every change records a page revision (sections included) and an activity entry.
 */
final class Sections extends SectionEditor
{
    protected function owner(int $id): array
    {
        $page = (new PageRepository())->find($id);

        if ($page === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $this->crud('pages')->setTable('pages')->isAllowed('edit', $page)) {
            security_log('Pages', 'sections_denied', ['resource' => 'pages', 'record_id' => (string) $id]);

            throw PageNotFoundException::forPageNotFound();
        }

        // A page still in the old article layout (an import) is converted when opened (D-67-01).
        if (($page['layout'] ?? 'article') !== 'sections' && (new ArticleConverter())->convert($id)) {
            $page = (new PageRepository())->find($id) ?? $page;
        }

        return $page;
    }

    protected function storage(): PageSections
    {
        return new PageSections();
    }

    protected function baseUrl(int $id): string
    {
        return backend_url('pages/' . $id . '/sections');
    }

    protected function ownerTitle(array $owner): string
    {
        return (string) $owner['title'];
    }

    protected function listExtras(array $owner): array
    {
        $id = (int) $owner['id'];

        return [
            'page'  => $owner,
            'tabs'  => Pages::tabs($id, 'content'),
            'links' => [
                ['url' => $this->crudUrl('preview', $id), 'label' => lang('Pages.preview'), 'icon' => 'bi bi-eye', 'newTab' => true],
            ],
        ];
    }

    protected function changed(int $id, string $action, array $owner, string $detail = ''): void
    {
        (new Revisions())->record($id, (int) auth()->id());
        activity_log('Pages', $action, [
            'resource'  => 'pages',
            'record_id' => (string) $id,
            'summary'   => (string) $owner['title'] . ($detail !== '' ? ' › ' . $detail : ''),
        ]);
    }

    protected function crumbs(array $owner, ?string $last = null): void
    {
        $id = (int) $owner['id'];
        $this->breadcrumb(lang('Pages.pages'), backend_url('pages'))
            ->breadcrumb((string) $owner['title'], $this->crudUrl('edit', $id));

        if ($last === null) {
            $this->breadcrumb(lang('Pages.sections.title'));
        } else {
            $this->breadcrumb(lang('Pages.sections.title'), $this->baseUrl($id))->breadcrumb($last);
        }
    }

    /** A URL of the pages CRUD with the masked id (`edit`, `preview`, `revisions`). */
    private function crudUrl(string $operation, int $pageId): string
    {
        return backend_url('pages/' . $operation . '/' . rawurlencode(Crud::idForUrl($pageId, 'pages')));
    }
}
