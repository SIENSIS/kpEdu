<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Tests;

use CodeIgniter\Shield\Entities\User;
use Modules\CaparrellaImport\Fetch\Dump;
use Modules\CaparrellaImport\Fetch\Fetcher;
use Modules\CaparrellaImport\Import\Importer;
use Modules\CaparrellaImport\Import\ImportMap;
use Modules\CaparrellaImport\Import\ImportOptions;
use Modules\Core\Content\ContentTranslations;
use Modules\Files\Tests\FilesTestCase;
use Modules\Pages\Services\PageTree;

/**
 * Fetch (from FakeSite) and import into Pages, News, Files and Menus: the tree, the sections,
 * the posts as drafts with their categories and covers, files through Storage, links rewritten,
 * HTML sanitised, the menu, `redirects.csv`, a second run that duplicates nothing, the dry run.
 *
 * @internal
 */
final class ImportTest extends FilesTestCase
{
    private string $root = '';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root  = WRITEPATH . 'tests/caparrella-' . bin2hex(random_bytes(4));
        $this->admin = $this->createUser('admin@example.com', 'superadmin');
        service('settings')->set('Pages.embedHosts', ['tour.example.org']); // the owner allows the tour (Settings › Security)
    }

    public function testTheOldHomePageBecomesTheHomePageWithTheMainMenu(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $report = $this->import('draft');
        $db     = db_connect();

        $home = (string) db_connect()->table(ImportMap::TABLE)->where('kind', 'page')->where('source', FakeSite::P)->get()->getRow('target_id');
        $this->assertSame($home, (string) setting('Pages.homePage'), 'the home page of the site');
        $this->assertSame(['pages.carousel', 'pages.text', 'pages.links', 'news.list', 'pages.embed', 'pages.logos'], array_column($db->table('page_sections')->select('type')->where('page_id', (int) $home)->orderBy('position')->get()->getResultArray(), 'type'));

        $cardTexts = $db->table('page_section_translations')->select('page_section_translations.data')
            ->join('page_sections', 'page_sections.id = page_section_translations.section_id')
            ->where('page_sections.page_id', (int) $home)->where('page_sections.type', 'pages.links')
            ->where('page_section_translations.locale', ContentTranslations::defaultLocale())->get()->getRow('data');
        $this->assertStringContainsString('Documentació estratègica', (string) json_encode(json_decode((string) $cardTexts, true), JSON_UNESCAPED_UNICODE), 'a banner without text becomes a quick link named after the page it links to');
        $links = json_decode((string) $db->table('page_sections')->where('page_id', (int) $home)->where('type', 'pages.links')->get()->getRow('data'), true);
        $this->assertSame('bi-arrow-right-circle', $links['items'][0]['icon'] ?? null, 'an icon from the name (here none of the known words)');
        $embed = json_decode((string) $db->table('page_sections')->where('page_id', (int) $home)->where('type', 'pages.embed')->get()->getRow('data'), true);
        $this->assertSame('https://tour.example.org/index.html', $embed['url'] ?? null);

        $menu = $db->table('menus')->where('name', lang('CaparrellaImport.import.menuName'))->get()->getRowArray();
        $this->assertSame('primary', $menu['location'] ?? null, 'no other menu held the main location');
        $this->assertSame(1, $report['counts']['homePage'] ?? 0);

        // The footer in columns (the address column is left to the theme) and the social networks.
        $footer = (int) $db->table('menus')->where('location', 'footer')->get()->getRow('id');
        $labels = static fn (int $menu): array => array_column($db->table('menu_items')->select('menu_item_translations.label')->join('menu_item_translations', 'menu_item_translations.item_id = menu_items.id')->where('menu_id', $menu)->orderBy('menu_items.id')->get()->getResultArray(), 'label');
        $this->assertSame(['Biblioteca', 'Normes de la biblioteca', 'SAGA'], $labels($footer));
        $this->assertSame('pages.page', $db->table('menu_items')->where('menu_id', $footer)->where('parent_id', null)->get()->getRow('type'), 'a column links to the page of the same title');
        $social = $db->table('menu_items')->join('menus', 'menus.id = menu_items.menu_id')->where('menus.location', 'social')->get()->getRowArray();
        $this->assertSame(['https://www.facebook.com/example/', 'bi bi-facebook'], [$social['value'] ?? null, $social['icon'] ?? null]);

        // A home page or a main menu chosen by someone else is never replaced.
        service('settings')->set('Pages.homePage', (string) $db->table('pages')->where('id !=', (int) $home)->get()->getRow('id'));
        $db->table('menus')->where('id', $menu['id'])->update(['location' => null]);
        $db->table('menus')->insert(['name' => 'Un altre', 'location' => 'primary']);
        $again = $this->import('draft');
        $this->assertNotSame($home, (string) setting('Pages.homePage'));
        $this->assertNull($db->table('menus')->where('id', $menu['id'])->get()->getRow('location'));
        $this->assertContains(lang('CaparrellaImport.import.menuLocationTaken', ['Un altre']), $again['problems']);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
        parent::tearDown();
    }

    public function testFetchDownloadsPagesPostsFromTheDateAndTheirFiles(): void
    {
        $site   = $this->site();
        $report = (new Fetcher($site, $this->dump()))->run('2026-09-01');

        $this->assertSame(['pages' => 6, 'posts' => 2, 'sections' => 2, 'files' => 13, 'newFiles' => 13, 'failed' => 0], $report);
        $this->assertSame(['1002', '1003'], array_map('strval', array_keys($this->dump()->all('news'))));
        $this->assertSame(['1052', '1325'], $this->dump()->read('news/1003.json')['sections'] ?? null);
        $this->assertNotContains(FakeSite::P . '/entrada-de-contenido/999.html', $site->requested, 'test pages are skipped');
        $this->assertNotContains(FakeSite::P . '/blog/una-noticia-antiga/1001.html', $site->requested, 'posts before the date are not read');

        // A second run reads no page, post or file again.
        $site->requested = [];
        (new Fetcher($site, $this->dump()))->run('2026-09-01');
        $this->assertSame([], array_filter($site->requested, static fn (string $url): bool => str_contains($url, '/blog/visita') || str_contains($url, 'cdn.reskyt.com') || str_contains($url, '200.html')));
    }

    public function testFetchWithoutADateTakesEveryPost(): void
    {
        $report = (new Fetcher($this->site(), $this->dump()))->run(null);

        $this->assertSame(3, $report['posts']);
    }

    public function testImportCreatesTheSiteThroughTheModules(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $report = $this->import('draft');

        $db = db_connect();

        // Pages: the tree, articles and section pages, published (galleries take the chosen status).
        $tree  = new PageTree();
        $pages = $this->pagesByTitle();
        $this->assertSame(['Biblioteca', 'Centre', 'Documentació estratègica', 'Estudis', 'Galeria', 'Galeria', 'Galeria', 'Inici', 'Normes'], array_keys($pages) === [] ? [] : $this->titles());
        $this->assertSame('centre/documentacio-estrategica/normes', $tree->path((int) $pages['Normes']['id'], ContentTranslations::defaultLocale()));
        $this->assertSame('published', $pages['Normes']['status']);
        $this->assertSame('sidebar', $pages['Centre']['template']);

        $body = (string) $db->table('page_translations')->where('page_id', $pages['Documentació estratègica']['id'])->get()->getRow('body');
        $this->assertStringContainsString('href="/centre/documentacio-estrategica/normes"', $body, 'links to pages rewritten');
        $this->assertStringContainsString('href="/biblioteca"', $body);
        $this->assertMatchesRegularExpression('#<img src="/uploads/modules/pages/[^"]+\.jpg"#', $body, 'images stored, relative address');
        $this->assertMatchesRegularExpression('#href="/uploads/modules/pages/[^"]+\.pdf"#', $body, 'attachments stored');
        $this->assertStringContainsString('mailto:iaw@example.com', $body);
        $this->assertStringNotContainsString('<script', $body, 'sanitised');
        $this->assertStringNotContainsString('onclick', $body);
        $this->assertStringNotContainsString('iescaparrella.cat', $body);

        $cards = $db->table('page_sections')->where('page_id', $pages['Estudis']['id'])->get()->getResultArray();
        $this->assertSame(['pages.cards'], array_column($cards, 'type'));
        $this->assertSame('sections', $pages['Estudis']['layout']);

        $galleries = $db->table('page_sections')->where('type', 'files.gallery')->get()->getResultArray();
        $this->assertCount(2, $galleries);
        $folder = (string) (json_decode((string) $galleries[0]['data'], true)['folder'] ?? '');
        $this->assertStringStartsWith('public:shared/caparrella/', $folder);
        $this->assertSame(3, $db->table('files')->like('folder', 'shared/caparrella/', 'after')->countAllResults(), 'gallery photos in the Files module');
        $this->assertSame(1, $db->table('folders')->where('disk', 'public')->where('path', 'shared/caparrella')->countAllResults(), 'the galleries\' parent is registered: the file manager shows them');
        // Pages with a gallery (every page is built from sections since D-67-01: a text page titled
        // "Galeria" is one too, with a Text section).
        $withGallery  = array_map('intval', array_column($db->table('page_sections')->select('page_id')->where('type', 'files.gallery')->get()->getResultArray(), 'page_id'));
        $galleryPages = $db->table('pages')->select('pages.id, pages.status')->join('page_translations', 'page_translations.page_id = pages.id')->where('title', 'Galeria')->whereIn('pages.id', $withGallery)->orderBy('pages.id')->get()->getResultArray();
        $this->assertSame(['draft', 'published'], array_column($galleryPages, 'status'), 'a page that is only a gallery takes the chosen status; one with other content is published');
        $hidden = $db->table('page_sections')->select('type, hidden')->where('page_id', $galleryPages[1]['id'])->orderBy('position')->get()->getResultArray();
        $this->assertSame([['type' => 'pages.text', 'hidden' => '0'], ['type' => 'files.gallery', 'hidden' => '1']], array_map(static fn (array $row): array => ['type' => (string) $row['type'], 'hidden' => (string) $row['hidden']], $hidden), 'its gallery is hidden until the photos are reviewed');

        // News: drafts with their date, category (the most specific section), cover and gallery.
        $posts = $db->table('news')->join('news_translations', 'news_translations.news_id = news.id')->orderBy('published_at')->get()->getResultArray();
        $this->assertSame(['Inici de curs', 'Visita tecnològica'], array_column($posts, 'title'));
        $this->assertSame(['draft', 'draft'], array_column($posts, 'status'));
        $this->assertSame('2026-11-19 12:00:00', $posts[1]['published_at']);
        $erasmus = $db->table('news_categories')->where('slug', 'mobility-erasmus')->get()->getRowArray();
        $this->assertIsArray($erasmus);
        $this->assertSame((int) $erasmus['id'], (int) $posts[1]['category_id'], 'Erasmus rather than the general Notícies');
        $this->assertSame(2, $db->table('news_categories')->countAllResults());
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', (string) $posts[1]['cover']);
        $this->assertSame(2, substr_count((string) $posts[1]['body'], '<img src="/uploads/modules/news/'));
        $this->assertStringContainsString('href="/biblioteca"', (string) $posts[1]['body']);
        $this->assertSame(2, substr_count((string) $posts[1]['body'], 'href="/biblioteca"'), 'the same page by another old path');
        $this->assertNull($posts[0]['cover']);

        // Menu, redirects, activity.
        $menu = $db->table('menus')->where('name', lang('CaparrellaImport.import.menuName'))->get()->getRowArray();
        $this->assertIsArray($menu);
        $this->assertSame('primary', $menu['location'], 'the main menu, as no other menu holds the location');
        $this->assertSame(6, $db->table('menu_items')->where('menu_id', $menu['id'])->countAllResults());

        $this->assertIsString($report['redirects']);
        $csv = (string) file_get_contents($report['redirects']);
        $this->assertStringContainsString(FakeSite::P . '/documentacio/normes/210.html,/centre/documentacio-estrategica/normes,page', $csv);
        $this->assertStringContainsString(FakeSite::P . '/blog/visita-tecnologica/1003.html,/news/visita-tecnologica,news', $csv);
        $this->assertStringContainsString(FakeSite::P . '/blog/section/1325-400/mobility-erasmus.html,/news/category/mobility-erasmus,category', $csv);
        $this->assertSame(1, $db->table('activity_log')->where('module', 'CaparrellaImport')->where('action', 'imported')->countAllResults());
    }

    public function testRunningItAgainDuplicatesNothingAndKeepsEdits(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $this->import('draft');

        $db     = db_connect();
        $counts = static fn (): array => array_map(static fn (string $table): int => $db->table($table)->countAllResults(), ['pages', 'news', 'news_categories', 'stored_files', 'files', 'menus', 'menu_items', 'page_sections']);
        $before = $counts();

        $news = $db->table('news_translations')->where('title', 'Visita tecnològica')->get()->getRowArray();
        $this->assertIsArray($news);
        $db->table('news_translations')->where('id', $news['id'])->update(['body' => '<p>Revisada</p>']);
        $db->table('news')->where('id', $news['news_id'])->update(['status' => 'published']);

        $report = $this->import('draft');

        $this->assertSame($before, $counts());
        $this->assertSame(['menuItems' => 10, 'news.unchanged' => 2, 'pages.unchanged' => 9], $this->sorted($report['counts']));
        $this->assertSame('<p>Revisada</p>', $db->table('news_translations')->where('id', $news['id'])->get()->getRow('body'), 'edits made since are kept');
        $this->assertSame('published', $db->table('news')->where('id', $news['news_id'])->get()->getRow('status'));

        // --force rewrites the content but keeps the status and duplicates nothing.
        $this->import('draft', force: true);
        $this->assertSame($before, $counts());
        $this->assertStringContainsString('fàbrica', (string) $db->table('news_translations')->where('id', $news['id'])->get()->getRow('body'));
        $this->assertSame('published', $db->table('news')->where('id', $news['news_id'])->get()->getRow('status'));
    }

    public function testItemsWithMissingFilesAreRetriedByTheNextRun(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $photo = (string) $this->dump()->file(FakeSite::CDN . 'institut-caparrella-101.jpg');
        rename($photo, $photo . '.away');

        $first = $this->import('draft');
        $this->assertContains(lang('CaparrellaImport.import.missingFile', [FakeSite::CDN . 'institut-caparrella-101.jpg']), $first['problems']);

        rename($photo . '.away', $photo);
        $second = $this->import('draft');

        $this->assertSame(1, $second['counts']['news.updated'] ?? 0, 'the post with the missing photo is filled again');
        $this->assertSame(1, $second['counts']['news.unchanged'] ?? 0);
        $this->assertSame([], $second['problems']);
        $body = (string) db_connect()->table('news_translations')->where('title', 'Visita tecnològica')->get()->getRow('body');
        $this->assertSame(2, substr_count($body, '<img src="/uploads/modules/news/'));
    }

    public function testLinksToContentImportedLaterAreRewrittenByTheNextRun(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run(null);
        $body = static fn (): string => (string) db_connect()->table('page_translations')->where('title', 'Normes')->get()->getRow('body');

        $this->import('draft', since: '2026-09-10');
        $this->assertStringContainsString(FakeSite::P . '/blog/inici-de-curs/1002.html', $body(), 'the post is not imported yet');

        $report = $this->import('draft', since: '2026-09-01');
        $this->assertStringContainsString('href="/news/inici-de-curs"', $body());
        $this->assertStringNotContainsString('iescaparrella.cat', $body());
        $this->assertSame(1, $report['counts']['pages.updated'] ?? 0, 'only the page that still linked the old site');
    }

    public function testTheImportNeedsPagesAndNewsButDoesNotBlockThem(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        (new \Modules\Core\Modules\ModuleToggler())->disable('News'); // allowed: not required by the manifest

        try {
            $this->import('draft');
            $this->fail('Imported without News.');
        } catch (\RuntimeException $e) {
            $this->assertSame(lang('CaparrellaImport.import.needsModules', ['News']), $e->getMessage());
        }

        $this->assertSame(0, db_connect()->table('pages')->countAllResults(), 'nothing written');
    }

    public function testPostsLinkedFromPagesComeWhateverTheirDate(): void
    {
        // 1002 (9 September) is older than the date, but the page "Normes" links to it.
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-10');
        $this->assertTrue($this->dump()->read('news/1002.json')['linked'] ?? false);
        $this->assertNull($this->dump()->read('news/1001.json'), 'an old post nobody links to stays out');

        $this->import('draft', since: '2026-09-10');
        $body = (string) db_connect()->table('page_translations')->where('title', 'Normes')->get()->getRow('body');
        $this->assertStringContainsString('href="/news/inici-de-curs"', $body);
        $this->assertSame(['Inici de curs', 'Visita tecnològica'], array_column(db_connect()->table('news_translations')->orderBy('title')->get()->getResultArray(), 'title'));
    }

    public function testAnEmbedOfAHostNotAllowedBecomesALinkUntilItIsAllowed(): void
    {
        service('settings')->set('Pages.embedHosts', []);
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $home  = static fn (): int => (int) db_connect()->table(ImportMap::TABLE)->where('kind', 'page')->where('source', FakeSite::P)->get()->getRow('target_id');
        $types = static fn (): array => array_column(db_connect()->table('page_sections')->select('type')->where('page_id', $home())->orderBy('position')->get()->getResultArray(), 'type');

        $this->import('draft');
        $this->assertSame(['pages.carousel', 'pages.text', 'pages.links', 'news.list', 'pages.text', 'pages.logos'], $types(), 'a link instead of the refused embed');
        $this->assertStringContainsString('https://tour.example.org/index.html', implode(' ', array_column(db_connect()->table('page_section_translations')->get()->getResultArray(), 'data')));

        service('settings')->set('Pages.embedHosts', ['tour.example.org']);
        $this->import('draft');
        $this->assertSame(['pages.carousel', 'pages.text', 'pages.links', 'news.list', 'pages.embed', 'pages.logos'], $types(), 'retried once the host is allowed');
    }

    public function testImagesAreNamedAfterTheirRealType(): void
    {
        $file = WRITEPATH . 'tests/caparrella-real-' . bin2hex(random_bytes(4));
        file_put_contents($file, self::png());

        try {
            $this->assertSame('institut-caparrella-1.png', Importer::realName($file, 'institut-caparrella-1.jpg'), 'the CDN serves some .jpg as another type');
            $this->assertSame('foto.png', Importer::realName($file, 'foto.png'));
            file_put_contents($file, self::pdf());
            $this->assertSame('doc.pdf', Importer::realName($file, 'doc.pdf'));
        } finally {
            unlink($file);
        }
    }

    public function testAPageReadFromAnotherOfItsPathsIsNotDuplicated(): void
    {
        $site = $this->site();
        (new Fetcher($site, $this->dump()))->run('2026-09-01');
        $this->import('draft');
        $pages = db_connect()->table('pages')->countAllResults();

        // The import knows the page by another address (as if the crawl had found it elsewhere).
        $dump        = $this->dump();
        $page        = (array) $dump->read('pages/300.json');
        $page['url'] = FakeSite::P . '/altra-ruta/300.html';
        $dump->write('pages/300.json', $page);
        $this->import('draft');
        $this->assertSame($pages, db_connect()->table('pages')->countAllResults(), 'updated, not created again');
        $this->assertSame(1, db_connect()->table(ImportMap::TABLE)->where('kind', 'page')->like('source', '/300.html', 'before')->countAllResults());

        // A refresh keeps the address the page was first read from.
        $site->pages[FakeSite::P . '/altra-ruta/300.html'] = $site->pages[FakeSite::P . '/biblioteca/300.html'];
        (new Fetcher($site, $dump))->run('2026-09-01', refresh: true);
        $this->assertSame(FakeSite::P . '/altra-ruta/300.html', $this->dump()->read('pages/300.json')['url'] ?? null);
    }

    public function testPublishedImportKeepsTheOriginalDates(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run(null);
        $this->import('published', since: null);

        $posts = db_connect()->table('news')->select('status, published_at')->orderBy('published_at')->get()->getResultArray();

        $this->assertSame(['published', 'published', 'published'], array_column($posts, 'status'));
        $this->assertSame('2026-07-22 12:00:00', $posts[0]['published_at']);
    }

    public function testTheImportDateFiltersTheFetchedPosts(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run(null);
        $this->import('draft', since: '2026-11-01');

        $this->assertSame(['Visita tecnològica'], array_column(db_connect()->table('news_translations')->get()->getResultArray(), 'title'));
    }

    public function testADryRunWritesNothing(): void
    {
        (new Fetcher($this->site(), $this->dump()))->run('2026-09-01');
        $report = $this->import('draft', dryRun: true);

        $this->assertSame(['categories.new' => 2, 'files' => 13, 'news.new' => 2, 'pages.new' => 9], $this->sorted($report['counts']));
        $this->assertSame([], $report['problems']);
        $this->assertNull($report['redirects']);
        $this->assertSame(0, db_connect()->table('pages')->countAllResults());
        $this->assertSame(0, db_connect()->table('stored_files')->countAllResults());
        $this->assertSame(0, db_connect()->table(ImportMap::TABLE)->countAllResults());
    }

    /**
     * @return array{counts: array<string, int>, problems: list<string>, redirects: string|null}
     */
    private function import(string $status, ?string $since = '2026-09-01', bool $dryRun = false, bool $force = false): array
    {
        return (new Importer($this->dump(), new ImportOptions($since, $status, $this->admin, $dryRun, $force)))->run();
    }

    private function site(): FakeSite
    {
        return new FakeSite(self::png(), self::jpegWithMetadata(), self::pdf());
    }

    private function dump(): Dump
    {
        return new Dump($this->root);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function pagesByTitle(): array
    {
        $rows  = db_connect()->table('pages')->select('pages.*, page_translations.title')->join('page_translations', 'page_translations.page_id = pages.id')->get()->getResultArray();
        $pages = [];

        foreach ($rows as $row) {
            $pages[(string) $row['title']] = $row;
        }

        return $pages;
    }

    /**
     * @return list<string>
     */
    private function titles(): array
    {
        $titles = array_map('strval', array_column(db_connect()->table('page_translations')->get()->getResultArray(), 'title'));
        sort($titles);

        return $titles;
    }

    /**
     * @param array<string, int> $counts
     *
     * @return array<string, int>
     */
    private function sorted(array $counts): array
    {
        ksort($counts);

        return $counts;
    }

    private function removeTree(string $path): void
    {
        if ($path === '' || ! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $full = $path . '/' . $item;
                is_dir($full) ? $this->removeTree($full) : unlink($full);
            }
        }

        rmdir($path);
    }
}
