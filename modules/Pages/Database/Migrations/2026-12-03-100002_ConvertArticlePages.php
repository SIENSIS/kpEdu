<?php

declare(strict_types=1);

namespace Modules\Pages\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Every page is built from sections (D-67-01): a page in `article` layout becomes a `sections`
 * page (title shown) with one `pages.text` section holding its body in each language (column
 * `wide` for the `wide` template, else `narrow`) and, for the `sidebar` template, a
 * `pages.subpages` section below. The `body` column is not cleared (older revisions, `down()`).
 *
 * Sections an article page kept from an earlier switch of layout were not shown, so they are
 * hidden. The generated sections carry `"from_article": true` in their data; `down()` turns back
 * into articles only the pages whose sections are all generated (or that have none), and
 * deletes those sections. Self-contained on purpose: no service that may change later.
 */
final class ConvertArticlePages extends Migration
{
    private const OPTIONS = ['style' => '', 'background' => 'none', 'background_image' => '', 'spacing' => 's', 'width' => 'contained', 'anchor' => ''];

    public function up(): void
    {
        $now   = date('Y-m-d H:i:s');
        $pages = $this->db->table('pages')->select('id, template')->groupStart()->where('layout', 'article')->orWhere('layout', null)->orWhere('layout', '')->groupEnd()->get()->getResultArray();

        foreach ($pages as $page) {
            $id       = (int) $page['id'];
            $position = 0;
            $bodies   = [];

            // Sections an article kept from an earlier switch were not shown: they stay hidden.
            $this->db->table('page_sections')->where('page_id', $id)->update(['hidden' => 1]);

            foreach ($this->db->table('page_translations')->select('locale, body')->where('page_id', $id)->get()->getResultArray() as $row) {
                if (self::hasText((string) $row['body'])) {
                    $bodies[(string) $row['locale']] = (string) $row['body'];
                }
            }

            if ($bodies !== []) {
                $section = $this->insertSection($id, $position, 'pages.text', ['column' => $page['template'] === 'wide' ? 'wide' : 'narrow', 'from_article' => true], $now);

                foreach ($bodies as $locale => $body) {
                    $this->db->table('page_section_translations')->insert(['section_id' => $section, 'locale' => $locale, 'data' => json_encode(['heading' => '', 'text' => $body], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
                }

                $position += 10;
            }

            if ($page['template'] === 'sidebar') {
                $this->insertSection($id, $position, 'pages.subpages', ['style' => 'list', 'from_article' => true], $now);
            }

            $this->db->table('pages')->where('id', $id)->update(['layout' => 'sections', 'show_title' => 1]);
        }
    }

    public function down(): void
    {
        $pages = $this->db->table('pages')->select('id')->where('layout', 'sections')->where('show_title', 1)->get()->getResultArray();

        foreach ($pages as $page) {
            $id       = (int) $page['id'];
            $sections = $this->db->table('page_sections')->select('id, data')->where('page_id', $id)->get()->getResultArray();
            $ours     = array_filter($sections, static fn (array $row): bool => (json_decode((string) $row['data'], true)['from_article'] ?? false) === true);

            if (count($ours) !== count($sections)) {
                continue; // edited as sections after the migration: keep it
            }

            $ids = array_map('intval', array_column($ours, 'id'));

            if ($ids !== []) {
                $this->db->table('page_section_translations')->whereIn('section_id', $ids)->delete();
                $this->db->table('page_sections')->whereIn('id', $ids)->delete();
            }

            $this->db->table('pages')->where('id', $id)->update(['layout' => 'article']);
        }
    }

    /** Whether a body has text or media (not only empty paragraphs). */
    public static function hasText(string $body): bool
    {
        if (preg_match('/<(img|iframe|video|audio|table|hr)\b/i', $body) === 1) {
            return true;
        }

        return trim(str_replace("\u{00a0}", ' ', html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'))) !== '';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertSection(int $pageId, int $position, string $type, array $data, string $now): int
    {
        $this->db->table('page_sections')->insert([
            'page_id'    => $pageId,
            'position'   => $position,
            'type'       => $type,
            'options'    => json_encode(self::OPTIONS),
            'data'       => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'hidden'     => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $row = $this->db->table('page_sections')->select('id')->where('page_id', $pageId)->where('position', $position)->where('type', $type)->orderBy('id', 'desc')->get(1)->getRowArray();

        return (int) ($row['id'] ?? 0);
    }
}
