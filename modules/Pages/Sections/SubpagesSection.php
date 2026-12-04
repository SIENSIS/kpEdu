<?php

declare(strict_types=1);

namespace Modules\Pages\Sections;

use Modules\Core\Sections\Fields\SelectField;
use Modules\Core\Sections\Fields\TextField;
use Modules\Core\Sections\RenderContext;
use Modules\Core\Sections\SectionData;
use Modules\Core\Sections\SectionOptions;
use Modules\Pages\Services\CurrentPage;
use Modules\Pages\Services\PageRepository;
use Modules\Pages\Services\PageTree;

/**
 * Subpages `pages.subpages` (D-67-01): the child pages of the page being shown that the visitor
 * may read (`PageRepository::children()`, the same visibility rules as the public pages), with
 * their summaries, as a list or as cards. It replaces the old `sidebar` page template. Outside a
 * page (a reusable block shown in a theme zone of another screen) it shows nothing.
 */
final class SubpagesSection extends PagesSectionType
{
    protected function typeName(): string
    {
        return 'subpages';
    }

    public function icon(): string
    {
        return 'bi bi-diagram-3';
    }

    public function backgrounds(): array
    {
        return ['none', 'light'];
    }

    protected function schema(): array
    {
        return [
            TextField::make('heading')->label('Pages.sectionTypes.fields.heading')->translated()->maxLength(160),
            SelectField::make('style')->label('Pages.sectionTypes.fields.subpagesStyle')->options([
                'list'  => 'Pages.sectionTypes.subpagesStyles.list',
                'cards' => 'Pages.sectionTypes.subpagesStyles.cards',
            ]),
        ];
    }

    public function render(SectionData $section, RenderContext $context): string
    {
        $page     = CurrentPage::id();
        $children = [];

        if ($page !== null) {
            $tree = new PageTree();

            foreach ((new PageRepository())->children($page, $context->user) as $child) {
                $path = $tree->path((int) $child['id'], $context->locale);

                if ($path !== null) {
                    $children[] = ['title' => (string) $child['title'], 'summary' => (string) $child['summary'], 'url' => site_url($path)];
                }
            }
        }

        return theme_view($this->view(), [
            'section'  => $section,
            'values'   => $this->resolve($section, $context->locale, $context->defaultLocale),
            'options'  => SectionOptions::normalise($section->options, $this),
            'context'  => $context,
            'type'     => $this,
            'children' => $children,
        ]);
    }
}
