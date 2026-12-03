<?php

declare(strict_types=1);

namespace Modules\Pages\Tests;

use CodeIgniter\Database\Migration;
use Config\Database;
use Modules\Core\Cache\CoreCache;
use Modules\Core\Registry\DeclarationRegistry;
use Modules\Core\Sections\SectionData;
use Modules\Pages\Config\Module;
use Modules\Pages\Database\Migrations\ConvertArticlePages;
use Modules\Pages\Services\PageSections;

/**
 * Every page is built from sections, with a "Page" tab (D-67-01): the migration of article pages
 * (up, down, up), their conversion when the editor opens or an old revision is restored, the
 * editor's tabs, the "Page" tab (settings, meta, "Show the title at the top"), the title block
 * on the public page and the section type `pages.subpages`.
 *
 * @internal
 */
final class PagesAlwaysSectionsTest extends PagesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        service('routes')->loadRoutes();
        $registry = new DeclarationRegistry();
        $registry->store($registry->build(['Pages' => new Module()]));
        (new CoreCache())->invalidate('modules');
    }

    private function migration(): Migration
    {
        if (! class_exists(ConvertArticlePages::class, false)) {
            require_once dirname(__DIR__) . '/Database/Migrations/2026-12-03-100002_ConvertArticlePages.php';
        }

        return new ConvertArticlePages(Database::forge('tests'));
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>, hidden: bool, texts: array<string, array<string, mixed>>}>
     */
    private function sectionsOf(int $page): array
    {
        $sections = [];

        foreach ((new PageSections())->all($page) as $section) {
            $sections[] = ['type' => $section->type, 'data' => $section->values, 'hidden' => $section->hidden, 'texts' => $section->texts];
        }

        return $sections;
    }

    public function testTheMigrationConvertsArticlePagesAndGoesBack(): void
    {
        $text    = $this->page('Qui som', [], ['es' => ['title' => 'Quiénes somos', 'slug' => 'quienes-somos']]);
        $wide    = $this->page('Mapa', ['template' => 'wide']);
        $sidebar = $this->page('Secretaria', ['template' => 'sidebar']);
        $empty   = $this->page('Buida');
        db_connect()->table('page_translations')->where('page_id', $empty)->update(['body' => '<p><br></p>']);
        $built   = $this->page('Portada', ['layout' => 'sections']);
        (new PageSections())->save($built, new SectionData('pages.cta', [], ['ca' => ['title' => 'Vine']]));
        // An article that kept sections from an earlier switch of layout: they were not shown.
        $kept = $this->page('Antiga');
        (new PageSections())->save($kept, new SectionData('pages.cta', [], ['ca' => ['title' => 'Amagada']]));

        $this->migration()->up();

        $this->assertSame('sections', $this->row($text)['layout']);
        $this->assertSame('1', (string) $this->row($text)['show_title']);
        $sections = $this->sectionsOf($text);
        $this->assertCount(1, $sections);
        $this->assertSame('pages.text', $sections[0]['type']);
        $this->assertSame('narrow', $sections[0]['data']['column']);
        $this->assertSame('<p>Text de Qui som</p>', $sections[0]['texts']['ca']['text']);
        $this->assertSame('<p>Text de Quiénes somos</p>', $sections[0]['texts']['es']['text'], 'One Text section with the body of every language.');
        $this->assertSame('<p>Text de Qui som</p>', $this->text($text)['body'], 'The body column is kept.');

        $this->assertSame('wide', $this->sectionsOf($wide)[0]['data']['column']);
        $this->assertSame(['pages.text', 'pages.subpages'], array_column($this->sectionsOf($sidebar), 'type'), 'The sidebar template becomes a Subpages section.');
        $this->assertSame([], $this->sectionsOf($empty), 'An empty body makes no section.');
        $this->assertSame('sections', $this->row($empty)['layout']);
        $this->assertSame('0', (string) $this->row($built)['show_title'], 'A page built from sections keeps its look.');
        $this->assertSame(['pages.cta'], array_column($this->sectionsOf($built), 'type'));
        $this->assertSame([[false, 'pages.text'], [true, 'pages.cta']], array_map(static fn (array $s): array => [$s['hidden'], $s['type']], $this->sectionsOf($kept)), 'Kept sections stay hidden.');

        // The public page shows the same text, with its title on top.
        $html = $this->body('GET', 'qui-som');
        $this->assertMatchesRegularExpression('/<h1 class="display-6 text-break">Qui som<\/h1>/', $html);
        $this->assertStringContainsString('<p>Text de Qui som</p>', $html);
        $this->assertStringContainsString('Resum de Qui som', $html);

        // Down: only the pages the migration converted (and not edited since) go back.
        $this->migration()->down();
        foreach ([$text, $wide, $sidebar, $empty] as $page) {
            $this->assertSame('article', $this->row($page)['layout'], (string) $page);
            $this->assertSame([], $this->sectionsOf($page));
        }
        $this->assertSame('sections', $this->row($built)['layout']);
        $this->assertSame('sections', $this->row($kept)['layout'], 'A page with sections of its own stays.');

        // Up again.
        $this->migration()->up();
        $this->assertSame(['pages.text'], array_column($this->sectionsOf($text), 'type'));
    }

    public function testAnArticlePageIsConvertedWhenItsEditorOpens(): void
    {
        $parent = $this->page('Secretaria', ['template' => 'sidebar']);
        $this->page('Matrícula', ['parent_id' => $parent]);
        $this->page('Privada', ['parent_id' => $parent, 'visibility' => 'private']);
        $this->editor();

        $list = $this->body('GET', 'backend/pages/' . $parent . '/sections');
        $this->assertSame('sections', $this->row($parent)['layout']);
        $this->assertSame(['pages.text', 'pages.subpages'], array_column($this->sectionsOf($parent), 'type'));
        $this->assertMatchesRegularExpression('/<a class="nav-link text-nowrap active" href="[^"]*\/pages\/' . $parent . '\/sections" aria-current="page" data-page-tab="content">/', $list, 'The Content tab is current.');
        $this->assertStringContainsString('data-page-tab="page"', $list);
        $this->assertStringContainsString('data-page-tab="revisions"', $list);
        $this->assertStringNotContainsString('/sections/layout', $list, 'No layout switch any more.');

        $this->logout();
        $html = $this->body('GET', 'secretaria');
        $this->assertStringContainsString('<p>Text de Secretaria</p>', $html);
        $this->assertStringContainsString('>Matrícula</a>', $html, 'Subpages: the readable child…');
        $this->assertStringNotContainsString('Privada', $html, '… not a private one.');
    }

    public function testThePageTabEditsTheSettingsAndTheTitleBlock(): void
    {
        $id = $this->page('Horaris', ['layout' => 'sections', 'show_title' => 1]);
        (new PageSections())->save($id, new SectionData('pages.text', ['column' => 'narrow'], ['ca' => ['heading' => '', 'text' => '<p>De 8 a 15 h</p>']]));
        $this->editor();

        $form = $this->body('GET', 'backend/pages/edit/' . $this->code($id));
        $this->assertMatchesRegularExpression('/data-page-tab="page"/', $form);
        $this->assertMatchesRegularExpression('/<a class="nav-link text-nowrap active" href="[^"]*\/pages\/edit\/[^"]+" aria-current="page" data-page-tab="page">/', $form, 'The Page tab is current.');
        $this->assertStringContainsString('name="show_title"', $form);
        $this->assertSame(1, substr_count($form, 'name="kp_tr[ca][title]"'), 'One form under the tab bar.');
        $this->assertSame(1, substr_count($form, 'kp-page-tabs'));
        $this->assertStringContainsString('name="kp_tr[ca][meta_description]"', $form);
        $this->assertStringNotContainsString('name="kp_tr[ca][body]"', $form);
        $this->assertStringNotContainsString('name="layout"', $form);
        $this->assertStringNotContainsString('name="template"', $form);

        $this->assertMatchesRegularExpression('/<h1 class="display-6 text-break">Horaris<\/h1>/', $this->body('GET', 'backend/pages/preview/' . $this->code($id)));

        $publishAt = (string) $this->row($id)['publish_at'];
        $this->send('POST', 'backend/pages/edit/' . $this->code($id), $this->form(['title' => 'Horaris', 'slug' => 'horaris', 'meta_description' => 'Horari del centre'], ['show_title' => '0']))->assertRedirect();
        db_connect()->table('pages')->where('id', $id)->update(['publish_at' => $publishAt]); // the form's date field, posted empty here
        $this->assertSame('0', (string) $this->row($id)['show_title']);
        $this->assertSame('Horari del centre', $this->text($id)['meta_description']);

        $this->logout();
        $html = $this->body('GET', 'horaris');
        $this->assertStringContainsString('<h1 class="visually-hidden">Horaris</h1>', $html, 'Off: the sections carry the headings.');
        $this->assertStringContainsString('<meta name="description" content="Horari del centre">', $html);
        $this->assertStringContainsString('<p>De 8 a 15 h</p>', $html);
    }

    public function testRestoringARevisionFromBeforeConvertsIt(): void
    {
        $id = $this->page('Normes', ['layout' => 'sections', 'show_title' => 1]);
        $this->editor();
        $snapshot = ['page' => ['template' => 'default', 'layout' => 'article', 'visibility' => 'public', 'noindex' => 0], 'translations' => ['ca' => ['title' => 'Normes', 'slug' => 'normes', 'summary' => '', 'body' => '<p>Les normes antigues</p>', 'meta_title' => '', 'meta_description' => '', 'canonical' => '']], 'groups' => [], 'sections' => []];
        db_connect()->table('page_revisions')->insert(['page_id' => $id, 'action' => 'save', 'changes' => '[]', 'snapshot' => json_encode($snapshot), 'created_at' => date('Y-m-d H:i:s')]);

        $this->send('POST', 'backend/pages/restorerevision/' . $this->code($id), ['revision' => db_connect()->insertID()])->assertRedirect();

        $this->assertSame('sections', $this->row($id)['layout'], 'An article revision comes back as sections.');
        $sections = $this->sectionsOf($id);
        $this->assertSame(['pages.text'], array_column($sections, 'type'));
        $this->assertSame('<p>Les normes antigues</p>', $sections[0]['texts']['ca']['text']);
    }

    public function testTheSubpagesSectionAsCardsAndOutsideAPage(): void
    {
        $parent = $this->page('Estudis', ['layout' => 'sections']);
        $this->page('ESO', ['parent_id' => $parent]);
        $this->page('Esborrany', ['parent_id' => $parent, 'status' => 'draft', 'publish_at' => null]);
        (new PageSections())->save($parent, new SectionData('pages.subpages', ['style' => 'cards'], ['ca' => ['heading' => 'Què oferim']]));

        $html = $this->body('GET', 'estudis');
        $this->assertStringContainsString('<h2 class="h4 mb-3" id="kp-subpages-', $html);
        $this->assertStringContainsString('Què oferim', $html);
        $this->assertMatchesRegularExpression('/<a class="stretched-link" href="[^"]*\/estudis\/eso">ESO<\/a>/', $html);
        $this->assertStringNotContainsString('Esborrany', $html, 'Drafts are not listed.');

        // A page without readable children shows nothing.
        $alone = $this->page('Sola', ['layout' => 'sections']);
        (new PageSections())->save($alone, new SectionData('pages.subpages', ['style' => 'list'], []));
        $this->assertStringNotContainsString('kp-subpages', $this->body('GET', 'sola'));
    }

    private function logout(): void
    {
        $_SESSION      = [];
        $this->cookies = [];
    }
}
