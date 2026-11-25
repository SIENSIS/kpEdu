<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Tests;

use CodeIgniter\I18n\Time;
use CodeIgniter\Test\CIUnitTestCase;
use Modules\CaparrellaImport\Commands\Since;
use Modules\CaparrellaImport\Fetch\OldUrls;
use Modules\CaparrellaImport\Fetch\ReskytParser;
use Modules\CaparrellaImport\Import\LinkRewriter;
use Modules\CaparrellaImport\Import\PagePlan;

/**
 * The parts that need neither the network nor the database: old addresses, the Reskyt parser,
 * the page tree, the link rewriter and the dates of the commands.
 *
 * @internal
 */
final class ParsingTest extends CIUnitTestCase
{
    private FakeSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        $this->site = new FakeSite('png', 'jpeg', 'pdf');
    }

    public function testOldAddressesAreNormalisedAndClassified(): void
    {
        $p = FakeSite::P;

        $this->assertSame("{$p}/eso/34746.html", OldUrls::normalize('/ca/educacio/iescaparrella/eso/34746.html'));
        $this->assertSame("{$p}/eso/34746.html", OldUrls::normalize('http://iescaparrella.cat/ca/educacio/iescaparrella/eso/34746.html#top'));
        $this->assertSame("{$p}/formulari/t-3764", OldUrls::normalize('https://reskyt.com/ca/educacio/iescaparrella/formulari/t-3764'));
        $this->assertSame("{$p}/eso/34746.html", OldUrls::normalize('https://www.iescaparrella.cat/educacio/iescaparrella/eso/34746.html'), 'old links without the language');
        $this->assertSame("{$p}/eso/34746.html", OldUrls::normalize('https://www.iescaparrella.cat/ca/educacion/iescaparrella/eso/34746.html'), 'old links with a typo');
        $this->assertSame("{$p}/horari/43674.html", OldUrls::normalize('https://reskyt.com/ca/educacia/iescaparrella/horari/43674.html'), '"educació" badly encoded');
        $this->assertSame(OldUrls::BASE . '/uploads/3939/files/RESOLUCIO.pdf', OldUrls::normalize('https://administracion.reskyt.com/uploads/3939/files/RESOLUCIO.pdf'), 'the same files on Reskyt\'s administration host');
        $this->assertTrue(OldUrls::isFile((string) OldUrls::normalize('https://administracion.reskyt.com/uploads/3939/files/25-26/x.pdf')));
        $this->assertSame('https://administracion.reskyt.com/other/x.pdf', OldUrls::normalize('https://administracion.reskyt.com/other/x.pdf'), 'other paths of that host are not ours');
        $this->assertSame('https://eduportal.iescaparrella.cat/login/index.php', OldUrls::normalize('https://eduportal.iescaparrella.cat/login/index.php'), 'the school\'s other sites are left alone');
        $this->assertNull(OldUrls::normalize('mailto:a@example.com'));
        $this->assertNull(OldUrls::normalize('#'));

        $this->assertSame('34746', OldUrls::pageKey("{$p}/eso/34746.html"));
        $this->assertSame('t-3747', OldUrls::pageKey("{$p}/familia/t-3747"));
        $this->assertSame('206633', OldUrls::pageKey("{$p}/documentacio/normes/206633.html"));
        $this->assertNull(OldUrls::pageKey("{$p}/blog/una/57759.html"));
        $this->assertNull(OldUrls::pageKey('https://example.org/eso/1.html'));
        $this->assertTrue(OldUrls::isSkippedPage("{$p}/entrada-de-contenido/producte-1/181929.html"));
        $this->assertFalse(OldUrls::isSkippedPage("{$p}/eso/34746.html"));

        $this->assertSame('57759', OldUrls::postId("{$p}/blog/visita/57759.html"));
        $this->assertSame(['id' => '1052', 'slug' => 'noticies'], OldUrls::blogSection("{$p}/blog/section/1052-87095/noticies.html"));

        $this->assertSame(FakeSite::CDN . 'institut-caparrella-496921.jpg', OldUrls::original(FakeSite::CDN . 'institut-caparrella-496921-min.jpg'));
        $this->assertSame(FakeSite::CDN . 'a-248877-190411.jpg', OldUrls::original(FakeSite::CDN . 'a-248877-min-190411.jpg'));
        $this->assertTrue(OldUrls::isFile(FakeSite::CDN . 'x.pdf'));
        $this->assertTrue(OldUrls::isFile(OldUrls::BASE . '/uploads/3939/files/x.pdf'));
        $this->assertFalse(OldUrls::isFile('https://example.org/x.pdf'), 'only files of the old site are downloaded');
        $this->assertFalse(OldUrls::isFile(FakeSite::CDN . 'custom.css'));
    }

    public function testTheMenuKeepsItsDropdowns(): void
    {
        $menu = (new ReskytParser())->menu($this->site->pages[FakeSite::P]);

        $this->assertSame(['Inici', 'Centre', 'Biblioteca', 'Moodle'], array_column($menu, 'label'));
        $this->assertNull($menu[1]['url']);
        $this->assertSame(['Documentació', 'Estudis'], array_column($menu[1]['children'], 'label'));
        $this->assertSame(FakeSite::P . '/estudis/t-100', $menu[1]['children'][1]['url']);
    }

    public function testListingsPostsAndSections(): void
    {
        $parser  = new ReskytParser();
        $listing = $parser->listing($this->site->pages[FakeSite::P . '/blog']);

        $this->assertSame(['2026-11-19', '2026-09-09', '2026-07-22'], array_column($listing['posts'], 'date'));
        $this->assertSame('Visita tecnològica', $listing['posts'][0]['title']);
        $this->assertSame(1, $listing['lastPage']);

        $sections = $parser->blogSections($this->site->pages[FakeSite::P . '/noticies/400.html']);
        $this->assertSame(['Notícies', 'Mobility - ERASMUS'], array_column($sections, 'name'));

        $post = $parser->post($this->site->pages[FakeSite::P . '/blog/visita-tecnologica/1003.html']);
        $this->assertSame('Visita tecnològica', $post['title']);
        $this->assertSame('2026-11-19', $post['date']);
        $this->assertSame([FakeSite::CDN . 'institut-caparrella-101.jpg', FakeSite::CDN . 'institut-caparrella-102.jpg'], $post['gallery']);
        $this->assertStringContainsString('biblioteca/300.html', $post['html']);
    }

    public function testPagesBecomeBlocks(): void
    {
        $parser = new ReskytParser();

        $cards = $parser->page($this->site->pages[FakeSite::P . '/estudis/t-100']);
        $this->assertSame('', $cards['title'], 'the site name is not a title');
        $this->assertSame('cards', $cards['blocks'][0]['type']);
        $this->assertSame('Estudis del centre', $cards['blocks'][0]['heading']);
        $this->assertSame(FakeSite::CDN . 'institut-caparrella-estudis-1-190411.png', $cards['blocks'][0]['cards'][0]['image'], 'lazy images give their original');

        $text = $parser->page($this->site->pages[FakeSite::P . '/documentacio/200.html']);
        $this->assertSame('Documentació estratègica', $text['title']);
        $this->assertCount(1, $text['blocks']);
        $this->assertStringContainsString('<h2>Projecte</h2>', $text['blocks'][0]['html']);
        $this->assertStringContainsString('mailto:iaw@example.com', $text['blocks'][0]['html'], 'Cloudflare e-mail protection decoded');
        $this->assertStringContainsString(FakeSite::CDN . 'institut-caparrella-foto-2.jpg', $text['blocks'][0]['html']);
        $this->assertStringNotContainsString('INICI', $text['blocks'][0]['html'], 'no breadcrumb');

        $list = $parser->page($this->site->pages[FakeSite::P . '/biblioteca/300.html']);
        $this->assertStringContainsString('<h2>Documents</h2>', $list['blocks'][0]['html']);
        $this->assertStringContainsString('<h3><a href="' . FakeSite::CDN . 'institut-caparrella-1-2.pdf">Normes de préstec</a></h3>', $list['blocks'][0]['html'], 'a row with a description: heading and text');
        $this->assertStringContainsString('<ul><li><a href="' . FakeSite::CDN . 'calendari-1.pdf">Calendari</a></li><li><a href="' . FakeSite::P . '/documentacio/200.html">Documentació</a></li></ul>', $list['blocks'][0]['html'], 'rows with only a title: one list');

        $gallery = $parser->page($this->site->pages[FakeSite::P . '/galeria/500.html']);
        $this->assertSame('gallery', $gallery['blocks'][0]['type']);
        $this->assertCount(2, $gallery['blocks'][0]['images']);
    }

    public function testThePageTree(): void
    {
        $p      = FakeSite::P;
        $parser = new ReskytParser();
        $pages  = [];

        foreach (['estudis/t-100', 'documentacio/200.html', 'documentacio/normes/210.html', 'biblioteca/300.html', 'galeria/500.html', 'galeria/501.html'] as $path) {
            $url               = "{$p}/{$path}";
            $key               = (string) OldUrls::pageKey($url);
            $page              = $parser->page($this->site->pages[$url]);
            $pages[$key]       = ['key' => $key, 'url' => $url, 'segments' => OldUrls::segments($url), 'title' => $page['title'], 'label' => '', 'blocks' => $page['blocks'], 'links' => $parser->links($this->site->pages[$url])];
        }

        $plan = PagePlan::build($pages, $parser->menu($this->site->pages[$p]));
        $by   = array_column($plan, null, 'source');

        $roots = array_values(array_filter($plan, static fn (array $node): bool => $node['parent'] === null));
        $this->assertSame(['menu:Centre', "{$p}/biblioteca/300.html", 'segment:galeria'], array_column($roots, 'source'), 'the menu order, then the groups of segments');
        $this->assertSame('menu:Centre', $by["{$p}/documentacio/200.html"]['parent']);
        $this->assertSame('menu:Centre', $by["{$p}/estudis/t-100"]['parent']);
        $this->assertSame('Estudis', $by["{$p}/estudis/t-100"]['title'], 'the menu label when the page has no title');
        $this->assertSame("{$p}/documentacio/200.html", $by["{$p}/documentacio/normes/210.html"]['parent']);
        $this->assertSame('sidebar', $by["{$p}/documentacio/200.html"]['template'], 'a page with children shows them beside it');
        $this->assertSame('segment:galeria', $by["{$p}/galeria/500.html"]['parent'], 'pages sharing a segment get a group page');
        $this->assertSame('Galeria', $by['segment:galeria']['title']);
        $this->assertSame([10, 20], [$by["{$p}/documentacio/200.html"]['position'], $by["{$p}/estudis/t-100"]['position']], 'the order of the menu');

        $positions = array_flip(array_column($plan, 'source'));

        foreach ($plan as $node) {
            if ($node['parent'] !== null) {
                $this->assertLessThan($positions[$node['source']], $positions[$node['parent']], 'parents come first');
            }
        }
    }

    public function testTheRewriterMapsLinksAndDropsForeignImages(): void
    {
        $rewriter = new LinkRewriter(static fn (string $url, string $kind): ?string => match (true) {
            str_ends_with($url, '/eso/1.html') => '/eso',
            str_ends_with($url, 'a.jpg')       => '/uploads/modules/pages/a.jpg',
            default                            => null,
        });

        $html = $rewriter->rewrite('<p><a href="/ca/educacio/iescaparrella/eso/1.html">ESO</a> <a href="/ca/educacio/iescaparrella/vella/2.html">vella</a> <a href="https://example.org/">fora</a> <a href="mailto:a@example.com">a</a></p>'
            . '<p><img src="' . FakeSite::CDN . 'a-min.jpg"><img src="https://tracker.example.org/x.gif"></p>');

        $this->assertStringContainsString('href="/eso"', $html);
        $this->assertStringContainsString('href="https://example.org/"', $html);
        $this->assertStringContainsString('href="mailto:a@example.com"', $html);
        $this->assertStringContainsString('src="/uploads/modules/pages/a.jpg"', $html);
        $this->assertStringNotContainsString('tracker', $html);
        $this->assertSame([FakeSite::P . '/vella/2.html'], $rewriter->unresolved);
    }

    public function testFramesInsideTextBecomeEmbeds(): void
    {
        $blocks = \Modules\CaparrellaImport\Import\Importer::expand([
            ['type' => 'text', 'html' => '<p>Com arribar-hi:</p><p><iframe src="https://www.google.com/maps/embed?pb=1" title="Mapa"></iframe></p><p>Fi</p>'],
            ['type' => 'cards', 'heading' => '', 'cards' => []],
        ]);

        $this->assertSame(['text', 'embed', 'text', 'cards'], array_column($blocks, 'type'));
        $this->assertSame('https://www.google.com/maps/embed?pb=1', $blocks[1]['url']);
        $this->assertSame('Mapa', $blocks[1]['title']);
        $this->assertStringNotContainsString('iframe', $blocks[0]['html'] . $blocks[2]['html']);
    }

    public function testOnlyThePlainSvgDoctypeIsRemoved(): void
    {
        $plain = '<?xml version="1.0"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>';
        $this->assertSame('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>', \Modules\CaparrellaImport\Import\Importer::withoutPlainDoctype($plain));

        // Internal subsets and entities stay: the Core's SvgSanitizer refuses those files.
        $subset = '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "x.dtd" [<!ENTITY a "b">]><svg/>';
        $this->assertSame($subset, \Modules\CaparrellaImport\Import\Importer::withoutPlainDoctype($subset));
        $entity = '<!DOCTYPE svg PUBLIC "a" "b"><!ENTITY x SYSTEM "file:///etc/passwd"><svg/>';
        $this->assertSame($entity, \Modules\CaparrellaImport\Import\Importer::withoutPlainDoctype($entity));
    }

    public function testQuickLinksGetAnIconFromTheirName(): void
    {
        $this->assertSame('bi bi-mortarboard', \Modules\CaparrellaImport\Import\Importer::iconFor('Estudis'));
        $this->assertSame('bi bi-patch-check', \Modules\CaparrellaImport\Import\Importer::iconFor('Compleció d’estudis d’FP'), 'the more specific word first');
        $this->assertSame('bi bi-book', \Modules\CaparrellaImport\Import\Importer::iconFor('BIBLIOTECA'));
        $this->assertSame('bi bi-arrow-right-circle', \Modules\CaparrellaImport\Import\Importer::iconFor('Una altra cosa'));
    }

    public function testDatesOfTheCommands(): void
    {
        $this->assertSame('2026-09-01', Since::parse('1/9/26'));
        $this->assertSame('2026-09-01', Since::parse('01/09/2026'));
        $this->assertSame('2026-09-01', Since::parse('2026-09-01'));
        $this->assertNull(Since::parse('totes'));
        $this->assertNull(Since::parse('ALL'));
        $this->assertFalse(Since::parse('31/2/26'));
        $this->assertFalse(Since::parse('ahir'));

        $this->assertSame('2026-09-01', Since::courseStart(Time::parse('2026-11-23')));
        $this->assertSame('2025-09-01', Since::courseStart(Time::parse('2026-06-30')));
        $this->assertSame('2026-09-01', Since::courseStart(Time::parse('2026-09-01')));
    }
}
