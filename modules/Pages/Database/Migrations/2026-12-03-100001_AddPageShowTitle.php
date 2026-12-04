<?php

declare(strict_types=1);

namespace Modules\Pages\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Column `pages.show_title` (D-67-01): every page is built from sections; `1` shows the title,
 * the breadcrumbs, the summary and the featured image above the sections (what an article page
 * showed), `0` (the default: pages written by code, pages already built from sections keep
 * their look) keeps the `<h1>` visually hidden (the sections carry the headings). The page form
 * and the conversion of articles (`ConvertArticlePages`, `ArticleConverter`) set `1`.
 */
final class AddPageShowTitle extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('pages', [
            'show_title' => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => 'layout'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('pages', 'show_title');
    }
}
