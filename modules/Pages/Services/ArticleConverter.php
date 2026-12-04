<?php

declare(strict_types=1);

namespace Modules\Pages\Services;

use Modules\Core\Sections\SectionData;
use Modules\Core\Security\HtmlSanitizer;
use Modules\Pages\Database\Migrations\ConvertArticlePages;

/**
 * Every page is built from sections (D-67-01). Turns a page still in the old `article` layout (a
 * restored revision older than the change, a page written by an import) into a `sections` page
 * the same way the migration `ConvertArticlePages` does: the title shown, a `pages.text` section
 * with its body per language (column `wide` for the `wide` template, else `narrow`) and, for the
 * `sidebar` template, a `pages.subpages` section. Nothing happens to a page already in sections.
 */
final class ArticleConverter
{
    /** The common options of the generated sections (the defaults of the types). */
    private const OPTIONS = ['style' => '', 'background' => 'none', 'background_image' => '', 'spacing' => 's', 'width' => 'contained', 'anchor' => ''];

    /**
     * Returns whether the page was converted.
     */
    public function convert(int $pageId): bool
    {
        $db   = db_connect();
        $page = $db->table('pages')->select('id, layout, template')->where('id', $pageId)->get(1)->getRowArray();

        if (! is_array($page) || ($page['layout'] ?? '') === 'sections') {
            return false;
        }

        $texts = [];

        foreach ($db->table('page_translations')->select('locale, body')->where('page_id', $pageId)->get()->getResultArray() as $row) {
            if (ConvertArticlePages::hasText((string) $row['body'])) {
                $texts[(string) $row['locale']] = ['heading' => '', 'text' => HtmlSanitizer::clean((string) $row['body'])];
            }
        }

        $sections = new PageSections();

        // Sections an article kept from an earlier switch of layout were not shown: hidden.
        $db->table('page_sections')->where('page_id', $pageId)->update(['hidden' => 1]);

        if ($texts !== []) {
            $sections->save($pageId, new SectionData('pages.text', ['column' => $page['template'] === 'wide' ? 'wide' : 'narrow'], $texts, self::OPTIONS));
        }

        if ($page['template'] === 'sidebar') {
            $sections->save($pageId, new SectionData('pages.subpages', ['style' => 'list'], [], self::OPTIONS));
        }

        $db->table('pages')->where('id', $pageId)->update(['layout' => 'sections', 'show_title' => 1]);

        return true;
    }
}
