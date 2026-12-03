<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Import;

use Closure;
use CodeIgniter\Files\File;
use CodeIgniter\I18n\Time;
use Modules\CaparrellaImport\Fetch\Dump;
use Modules\CaparrellaImport\Fetch\Fetcher;
use Modules\CaparrellaImport\Fetch\OldUrls;
use Modules\Core\Content\ContentTranslations;
use Modules\Core\I18n\Locales;
use Modules\Core\Registry\ModuleState;
use Modules\Core\Sections\FieldContext;
use Modules\Core\Sections\SectionForm;
use Modules\Core\Sections\SectionRegistry;
use Modules\Core\Sections\SectionValidationException;
use Modules\Core\Security\HtmlSanitizer;
use Modules\Core\Storage\Storage;
use Modules\Core\Storage\UploadRefused;
use Modules\Core\Storage\UploadRules;
use Modules\Core\Text\Slugger;
use Modules\Files\Services\FileRepository;
use Modules\Files\Services\FolderRepository;
use Modules\Files\Services\Uploader;
use Modules\Menus\Services\MenuRepository;
use Modules\News\Search\NewsSearch;
use Modules\News\Services\NoticeCalendar;
use Modules\News\Services\Publisher;
use Modules\Pages\Services\ArticleConverter;
use Modules\Pages\Services\PageSections;
use Modules\Pages\Services\PageSlugs;
use Modules\Pages\Services\PageTree;
use Modules\Pages\Services\Revisions;
use RuntimeException;

/**
 * Creates the content of the old site from the Dump (`caparrella:import`, D-56-01), through the
 * services of the modules that own it:
 *
 * 1. the blog sections as News categories;
 * 2. the page tree (PagePlan) as Pages pages, with PageSlugs; then the posts as News posts
 *    (Slugger), so every new address is known;
 * 3. the bodies: links rewritten to the new addresses (LinkRewriter), images and attachments
 *    stored through the Storage service (`modules/pages`, `modules/news`; gallery photos through
 *    the Files module in `shared/caparrella/<page>`), HTML cleaned by HtmlSanitizer; pages with
 *    cards or galleries are built from sections (`pages.text`, `pages.cards`, `files.gallery`,
 *    validated by the Core's SectionForm), the others are articles;
 * 4. Revisions, the site search (Revisions → PagesSearch, NewsSearch), the calendar and Publisher;
 * 5. the old menu as a new public menu "Caparrella (importat)" without a location;
 * 6. `redirects.csv` in the Dump: old address → new address.
 *
 * Every item is recorded in `caparrella_import_map`: running it again updates what changed in the
 * Dump (a checksum of the source) and leaves the rest (and the edits made since) alone; `--force`
 * rewrites everything. Existing posts and pages keep their status. A dry run writes nothing.
 */
final class Importer
{
    public const MENU_SOURCE = 'menu:main';

    /** The theme location of the site's main menu. */
    public const MENU_LOCATION = 'primary';

    public const FOOTER_SOURCE = 'menu:footer';

    public const SOCIAL_SOURCE = 'menu:social';

    public const GALLERY_ROOT = 'shared/caparrella';

    /** Tiles without titles whose images were at most this wide on the old site are logos. */
    public const LOGO_WIDTH = 200;

    /** The modules that receive the content (not in the manifest's `$requires`, checked here). */
    public const NEEDS = ['Pages', 'News'];

    /** Images and attachments accepted from the old site. */
    public const FILE_TYPES = 'jpg,jpeg,png,gif,webp,svg,pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,odp,zip';

    private readonly ImportMap $map;

    private readonly string $locale;

    /** @var list<string> */
    private readonly array $locales;

    /** @var Closure(string): void */
    private Closure $log;

    /** @var array<string, string> old address => new address */
    private array $links = [];

    /** @var list<string> file keys stored by this run (accepted by the section forms) */
    private array $keys = [];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $problems = [];

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $redirects = [];

    /** @var array<string, string> old page key => new address (one page has several old paths) */
    private array $keyLinks = [];

    /** @var array<string, int> blog section id => News category id */
    private array $categoryOf = [];

    /** @var array<string, string> old page key => its title (the text of banners that have none) */
    private array $titles = [];

    /** @var array<string, array<string, string>> kind => source => checksum, saved once the item is complete */
    private array $checksums = [];

    /** Files refused or missing so far: an item with one is retried by the next run. */
    private int $incomplete = 0;

    /**
     * @param (Closure(string): void)|null $log progress lines
     */
    public function __construct(private readonly Dump $dump, private readonly ImportOptions $options, ?Closure $log = null)
    {
        $this->map     = new ImportMap();
        $this->locale  = ContentTranslations::defaultLocale();
        $this->locales = Locales::available();
        $this->log     = $log ?? static function (string $line): void {
        };
    }

    /**
     * @return array{counts: array<string, int>, problems: list<string>, redirects: string|null}
     */
    public function run(): array
    {
        if (! $this->dump->exists()) {
            throw new RuntimeException(lang('CaparrellaImport.import.noDump', [$this->dump->root()]));
        }

        $state   = new ModuleState();
        $missing = array_values(array_filter(self::NEEDS, static fn (string $module): bool => ! $state->isEnabled($module)));

        if ($missing !== []) {
            throw new RuntimeException(lang('CaparrellaImport.import.needsModules', [implode(', ', $missing)]));
        }

        // The file manager shows a folder only below registered folders: the galleries' parent too.
        if (! $this->options->dryRun && $state->isEnabled('Files')) {
            (new FolderRepository())->ensure('public', self::GALLERY_ROOT, ['created_by' => $this->options->user->id]);
        }

        $plan  = PagePlan::build($this->dump->all('pages'), array_values($this->dump->read('menu.json') ?? []));
        $posts = $this->posts();

        if ($this->options->dryRun) {
            $this->dryRun($plan, $posts);

            return ['counts' => $this->counts, 'problems' => $this->problems, 'redirects' => null];
        }

        $categories = $this->categories();
        $pageIds    = $this->createPages($plan);
        $newsIds    = $this->createPosts($posts, $categories);
        $this->collectLinks($plan, $pageIds, $posts, $newsIds);

        foreach ($plan as $node) {
            $page = $pageIds[$node['source']] ?? null;

            if ($page !== null && $page['changed']) {
                $before = $this->incomplete;
                $this->fillPage($node, $page['id'], $page['created']);
                $this->complete('page', (string) $node['source'], $before);
            }
        }

        foreach ($posts as $url => $post) {
            $news = $newsIds[$url] ?? null;

            if ($news !== null && $news['changed']) {
                $before = $this->incomplete;
                $this->fillPost($post, $news['id'], $news['created']);
                $this->complete('news', $url, $before);
            }
        }

        $this->homePage($pageIds);
        $this->menu($pageIds);
        $file = $this->writeRedirects();

        activity_log('CaparrellaImport', 'imported', ['summary' => json_encode($this->counts, JSON_UNESCAPED_SLASHES) ?: '']);

        return ['counts' => $this->counts, 'problems' => $this->problems, 'redirects' => $file];
    }

    /**
     * The fetched posts to import (from `since`), by old address.
     *
     * @return array<string, array<string, mixed>>
     */
    private function posts(): array
    {
        $posts = [];

        foreach ($this->dump->all('news') as $post) {
            $date = is_string($post['date'] ?? null) ? $post['date'] : null;

            // Posts the pages link to come whatever their date (Fetcher: `linked`).
            if ($this->options->since !== null && ($post['linked'] ?? false) !== true && ($date === null || $date < $this->options->since)) {
                continue;
            }

            $posts[(string) $post['url']] = $post;
        }

        uasort($posts, static fn (array $a, array $b): int => [(string) ($a['date'] ?? ''), (string) $a['id']] <=> [(string) ($b['date'] ?? ''), (string) $b['id']]);

        return $posts;
    }

    /**
     * @param list<array<string, mixed>>          $plan
     * @param array<string, array<string, mixed>> $posts
     */
    private function dryRun(array $plan, array $posts): void
    {
        foreach ($plan as $node) {
            $this->count($this->map->find('page', (string) $node['source']) === null ? 'pages.new' : 'pages.existing');
        }

        foreach ($posts as $url => $post) {
            $this->count($this->map->find('news', $url) === null ? 'news.new' : 'news.existing');
        }

        foreach ((array) ($this->dump->read('sections.json') ?? []) as $section) {
            $this->count($this->map->find('category', (string) $section['url']) === null ? 'categories.new' : 'categories.existing');
        }

        $files = [];

        foreach ($this->dump->all('pages') as $page) {
            foreach ((array) ($page['blocks'] ?? []) as $block) {
                $files = array_merge($files, Fetcher::blockFiles((array) $block));
            }
        }

        foreach ($posts as $post) {
            $files = array_merge($files, Fetcher::htmlFiles((string) ($post['html'] ?? '')), (array) ($post['gallery'] ?? []));
        }

        foreach (array_unique($files) as $url) {
            if ($this->dump->file((string) $url) === null) {
                $this->problems[] = lang('CaparrellaImport.import.missingFile', [$url]);
            } else {
                $this->count('files');
            }
        }
    }

    /**
     * The blog sections as News categories (an existing category with the same slug is reused).
     *
     * @return array<string, array{id: int, slug: string}> section id => category
     */
    private function categories(): array
    {
        $db         = db_connect();
        $categories = [];
        $position   = 0;

        foreach ((array) ($this->dump->read('sections.json') ?? []) as $section) {
            $position += 10;
            $source    = (string) $section['url'];
            $mapped    = $this->map->find('category', $source);
            $row       = $mapped === null ? null : $db->table('news_categories')->where('id', (int) $mapped['target_id'])->get()->getRowArray();
            $row     ??= $db->table('news_categories')->where('slug', (string) $section['slug'])->get()->getRowArray();

            if (! is_array($row)) {
                $now = Time::now()->toDateTimeString();
                $db->table('news_categories')->insert(['slug' => Slugger::unique('news_categories', (string) $section['slug']), 'position' => $position, 'active' => 1, 'created_at' => $now, 'updated_at' => $now]);
                $id = (int) $db->insertID();
                $db->table('news_category_translations')->insert(['category_id' => $id, 'locale' => $this->locale, 'name' => mb_substr((string) $section['name'], 0, 120), 'description' => '']);
                $row = $db->table('news_categories')->where('id', $id)->get()->getRowArray();
                $this->count('categories.created');
            }

            if (! is_array($row)) {
                continue;
            }

            $this->map->save('category', $source, ['target_id' => (int) $row['id'], 'new_url' => '/news/category/' . $row['slug']]);
            $categories[(string) $section['id']] = ['id' => (int) $row['id'], 'slug' => (string) $row['slug']];
            $this->categoryOf[(string) $section['id']] = (int) $row['id'];
            $this->links[$source]                = '/news/category/' . $row['slug'];
        }

        return $categories;
    }

    /**
     * Creates or updates the rows of the pages (title, slug, parent, order, template, layout); the
     * bodies come later, once every new address is known.
     *
     * @param list<array<string, mixed>> $plan
     *
     * @return array<string, array{id: int, changed: bool, created: bool}> source => page id
     */
    private function createPages(array $plan): array
    {
        $db    = db_connect();
        $pages = $this->dump->all('pages');
        $ids   = [];

        foreach ($plan as $node) {
            $source   = (string) $node['source'];
            $page     = $node['key'] === null ? null : ($pages[$node['key']] ?? null);
            $parent   = $node['parent'] === null ? null : ($ids[$node['parent']]['id'] ?? null);
            $blocks   = self::expand((array) ($page['blocks'] ?? []));
            $sections = array_filter($blocks, static fn ($block): bool => in_array($block['type'] ?? '', ['cards', 'gallery', 'news', 'embed', 'carousel'], true)) !== [];
            // Only a gallery (photos of students): the chosen status. Other pages are published and
            // their galleries are hidden sections while the status chosen is draft (sectionPosts()).
            $gallery  = $blocks !== [] && array_filter($blocks, static fn ($block): bool => ($block['type'] ?? '') !== 'gallery') === [];
            $checksum = sha1((string) json_encode([$node, $page, $parent]));
            $mapped   = $this->map->find('page', $source);

            // The same old page read from another of its paths: update it, never a second copy.
            if ($mapped === null && $node['key'] !== null) {
                $mapped = $this->map->moveByKey('page', $source, (string) $node['key'], OldUrls::pageKey(...));
            }
            $row      = $mapped === null ? null : $db->table('pages')->where('id', (int) $mapped['target_id'])->get()->getRowArray();
            $now      = Time::now()->toDateTimeString();

            if (is_array($row) && $row['deleted_at'] !== null) {
                $this->problems[] = lang('CaparrellaImport.import.inTrash', [$node['title']]);
                $ids[$source]     = ['id' => (int) $row['id'], 'changed' => false, 'created' => false];

                continue;
            }

            if (is_array($row) && ! $this->options->force && ($mapped['checksum'] ?? null) === $checksum && ! $this->hasOldLinks('page', (int) $row['id'])) {
                $ids[$source] = ['id' => (int) $row['id'], 'changed' => false, 'created' => false];
                $this->count('pages.unchanged');

                continue;
            }

            $values = [
                'parent_id'  => $parent,
                'position'   => (int) $node['position'],
                'template'   => (string) $node['template'],
                'layout'     => $sections ? 'sections' : 'article',
                'show_title' => $sections ? 0 : 1, // an article becomes a Text section below (D-67-01)
                'visibility' => 'public',
                'updated_at' => $now,
            ];

            if (is_array($row)) {
                $id = (int) $row['id'];
                $db->table('pages')->where('id', $id)->update($values);
                $this->count('pages.updated');
            } else {
                // Pages are published; galleries (photos of students) take the chosen status.
                $status = $gallery ? $this->options->status : 'published'; // see $gallery
                $db->table('pages')->insert($values + [
                    'status'     => $status,
                    'publish_at' => $status === 'published' ? $now : null,
                    'noindex'    => 0,
                    'author_id'  => $this->options->user->id,
                    'created_at' => $now,
                ]);
                $id = (int) $db->insertID();
                $this->count('pages.created');
            }

            $existing = $db->table('page_translations')->where('page_id', $id)->where('locale', $this->locale)->get()->getRowArray();
            $slug     = is_array($existing) && $existing['slug'] !== '' && $this->slugFree((string) $existing['slug'], $parent, $id) ? (string) $existing['slug'] : '';
            $filled   = (new PageSlugs())->fill([$this->locale => ['title' => $node['title'], 'slug' => $slug]], $parent, $id);
            $text     = ['title' => (string) $node['title'], 'slug' => (string) $filled[$this->locale]['slug']];

            if (is_array($existing)) {
                $db->table('page_translations')->where('id', (int) $existing['id'])->update($text);
            } else {
                $db->table('page_translations')->insert($text + ['page_id' => $id, 'locale' => $this->locale, 'summary' => '', 'body' => '']);
            }

            $this->map->save('page', $source, ['target_id' => $id, 'checksum' => null]);
            $this->checksums['page'][$source] = $checksum;
            $ids[$source] = ['id' => $id, 'changed' => true, 'created' => ! is_array($row)];
            ($this->log)(lang('CaparrellaImport.progress.page', [(string) $node['title']]));
        }

        return $ids;
    }

    /**
     * Creates or updates the posts' rows (title, slug, category, dates, status); the bodies come later.
     *
     * @param array<string, array<string, mixed>>      $posts
     * @param array<string, array{id: int, slug: string}> $categories
     *
     * @return array<string, array{id: int, changed: bool, created: bool}> old address => news id
     */
    private function createPosts(array $posts, array $categories): array
    {
        $db  = db_connect();
        $ids = [];

        foreach ($posts as $url => $post) {
            $checksum = sha1((string) json_encode($post));
            $mapped   = $this->map->find('news', $url);
            $row      = $mapped === null ? null : $db->table('news')->where('id', (int) $mapped['target_id'])->get()->getRowArray();

            if (is_array($row) && $row['deleted_at'] !== null) {
                $this->problems[] = lang('CaparrellaImport.import.inTrash', [$post['title']]);

                continue;
            }

            if (is_array($row) && ! $this->options->force && ($mapped['checksum'] ?? null) === $checksum && ! $this->hasOldLinks('news', (int) $row['id'])) {
                $ids[$url] = ['id' => (int) $row['id'], 'changed' => false, 'created' => false];
                $this->count('news.unchanged');

                continue;
            }

            $title    = mb_substr(trim((string) $post['title']) !== '' ? (string) $post['title'] : (string) $post['id'], 0, 190);
            $category = $this->category((array) ($post['sections'] ?? []), $categories);
            $date     = is_string($post['date'] ?? null) ? $post['date'] . ' 12:00:00' : Time::now()->toDateTimeString();
            $now      = Time::now()->toDateTimeString();
            $values   = ['category_id' => $category, 'published_at' => $date, 'updated_at' => $now];

            if (is_array($row)) {
                $id = (int) $row['id'];
                $db->table('news')->where('id', $id)->update($values);
                $this->count('news.updated');
            } else {
                $db->table('news')->insert($values + [
                    'slug'       => Slugger::unique('news', $title, null, fallback: 'post'),
                    'type'       => 'article',
                    'priority'   => 'info',
                    'pinned'     => 0,
                    'visibility' => 'public',
                    'status'     => 'draft',
                    'author_id'  => $this->options->user->id,
                    'created_at' => $now,
                ]);
                $id = (int) $db->insertID();
                $this->count('news.created');
            }

            $translation = ['title' => $title, 'summary' => mb_substr((string) ($post['subtitle'] ?? ''), 0, 500)];
            $existing    = $db->table('news_translations')->where('news_id', $id)->where('locale', $this->locale)->get()->getRowArray();

            if (is_array($existing)) {
                $db->table('news_translations')->where('id', (int) $existing['id'])->update($translation);
            } else {
                $db->table('news_translations')->insert($translation + ['news_id' => $id, 'locale' => $this->locale, 'body' => '']);
            }

            $this->map->save('news', $url, ['target_id' => $id, 'checksum' => null]);
            $this->checksums['news'][$url] = $checksum;
            $ids[$url] = ['id' => $id, 'changed' => true, 'created' => ! is_array($row)];
            ($this->log)(lang('CaparrellaImport.progress.post', [$title]));
        }

        return $ids;
    }

    /**
     * The category of a post: the most specific of its sections (one that is not the general
     * "Notícies"), else the first, else none.
     *
     * @param list<mixed>                                 $sections
     * @param array<string, array{id: int, slug: string}> $categories
     */
    private function category(array $sections, array $categories): ?int
    {
        $found = [];

        foreach ($sections as $section) {
            if (isset($categories[(string) $section])) {
                $found[] = $categories[(string) $section];
            }
        }

        if (count($found) > 1) {
            $specific = array_values(array_filter($found, static fn (array $category): bool => $category['slug'] !== 'noticies'));
            $found    = $specific === [] ? $found : $specific;
            $this->count('news.severalSections');
        }

        return $found[0]['id'] ?? null;
    }

    /**
     * The new address of every old page and post, and of the old site's fixed addresses.
     *
     * @param list<array<string, mixed>>               $plan
     * @param array<string, array{id: int}>            $pageIds
     * @param array<string, array<string, mixed>>      $posts
     * @param array<string, array{id: int}>            $newsIds
     */
    private function collectLinks(array $plan, array $pageIds, array $posts, array $newsIds): void
    {
        $tree = new PageTree();
        $tree->reset();

        $this->links[OldUrls::BASE . OldUrls::PREFIX] = '/';
        $this->links[OldUrls::BASE . '/']             = '/';
        $this->links[OldUrls::BASE . OldUrls::PREFIX . '/blog'] = '/news';
        $this->redirects[] = [OldUrls::BASE . OldUrls::PREFIX, '/', 'home'];
        $this->redirects[] = [OldUrls::BASE . OldUrls::PREFIX . '/blog', '/news', 'blog'];

        foreach ($plan as $node) {
            $path = $tree->path($pageIds[$node['source']]['id'] ?? 0, $this->locale);

            if ($path !== null && $node['kind'] === 'page') {
                $this->links[(string) $node['source']] = '/' . $path;
                $this->keyLinks[(string) $node['key']] = '/' . $path;
                $this->titles[(string) $node['key']]   = (string) $node['title'];
                $this->redirects[]                      = [(string) $node['source'], '/' . $path, 'page'];
                $this->map->save('page', (string) $node['source'], ['new_url' => '/' . $path]);
            }
        }

        foreach ($posts as $url => $post) {
            $id   = $newsIds[$url]['id'] ?? null;
            $slug = $id === null ? null : db_connect()->table('news')->select('slug')->where('id', $id)->get()->getRowArray()['slug'] ?? null;

            if (is_string($slug)) {
                $this->links[$url]                                    = '/news/' . $slug;
                $this->keyLinks['post:' . (string) OldUrls::postId($url)] = '/news/' . $slug;
                $this->redirects[]                                    = [$url, '/news/' . $slug, 'news'];
                $this->map->save('news', $url, ['new_url' => '/news/' . $slug]);
            }
        }

        // The home page is `/` (Pages.homePage), not its own path.
        $this->links[OldUrls::BASE . OldUrls::PREFIX] = '/';

        foreach ($this->map->all('category') as $source => $row) {
            $this->redirects[] = [$source, (string) $row['new_url'], 'category'];
        }
    }

    /**
     * The new address of an old one (pages, posts, fixed addresses, files stored on demand in `$folder`).
     */
    private function resolve(string $url, string $kind, string $folder): ?string
    {
        $url = strtok($url, '#') ?: $url;

        if (isset($this->links[$url])) {
            return $this->links[$url];
        }

        // The same page or post under another path (Reskyt answers any path with the right id).
        $key = OldUrls::pageKey($url) ?? (OldUrls::postId($url) !== null ? 'post:' . OldUrls::postId($url) : null);

        if ($key !== null && isset($this->keyLinks[$key])) {
            return $this->keyLinks[$key];
        }

        // The same Reskyt id under another kind of address (`ampa/43622.html` is `ampa/r-43622`).
        if ($key !== null && ! str_starts_with($key, 'post:')) {
            $number = (string) preg_replace('/^[a-z]-/', '', $key);

            foreach ($this->keyLinks as $known => $path) {
                if (! str_starts_with((string) $known, 'post:') && (string) preg_replace('/^[a-z]-/', '', (string) $known) === $number) {
                    return $path;
                }
            }
        }

        if (OldUrls::isFile($url)) {
            return $this->storeFile($url, $folder)['url'] ?? null;
        }

        if ($kind === 'image') {
            return null;
        }

        $segments = OldUrls::segments($url) ?? [];

        if (in_array('noticies', $segments, true)) {
            return '/news';
        }

        if (in_array('formulari', $segments, true) && (new ModuleState())->isEnabled('Contact')) {
            return '/contact';
        }

        if (OldUrls::postId($url) !== null || OldUrls::blogSection($url) !== null) {
            return null; // a post or section that was not imported
        }

        return OldUrls::isSite($url) ? null : $url;
    }

    /**
     * Stores a downloaded file through the Storage service (once per folder), or null.
     *
     * @return array{key: string, url: string}|null
     */
    private function storeFile(string $url, string $folder): ?array
    {
        $kind   = 'file:' . basename($folder);
        $mapped = $this->map->find($kind, $url);

        /** @var Storage $storage */
        $storage = service('storage');

        if ($mapped !== null && is_string($mapped['target_key']) && $storage->find($mapped['target_key']) !== null) {
            $this->keys[] = $mapped['target_key'];

            return ['key' => $mapped['target_key'], 'url' => (string) $mapped['new_url']];
        }

        // SVG images are refused by the Storage service unless Core.uploadAllowSvg (it then cleans
        // them with its SvgSanitizer): left out and not retried while it is off.
        if (OldUrls::extension($url) === 'svg' && setting('Core.uploadAllowSvg') !== true) {
            $this->problems[] = lang('CaparrellaImport.import.svgSkipped', [$url]);

            return null;
        }

        $local = $this->dump->file($url);

        if ($local === null) {
            $this->fileProblem(lang('CaparrellaImport.import.missingFile', [$url]));

            return null;
        }

        try {
            $rules = UploadRules::make(self::FILE_TYPES, 50 * 1024 * 1024);
            $name  = self::realName($local, $this->dump->fileName($url));
            $svg   = OldUrls::extension($url) === 'svg' ? self::withoutPlainDoctype((string) file_get_contents($local)) : null;
            $stored = $svg !== null
                ? $storage->storeContents($svg, $name, 'public', $folder, $rules)
                : $storage->store(new File($local), 'public', $folder, $rules, $name);
        } catch (UploadRefused $e) {
            $this->fileProblem(lang('CaparrellaImport.import.refusedFile', [$url, $e->getMessage()]));

            return null;
        }

        $path = (string) parse_url($storage->url($stored), PHP_URL_PATH);
        $this->map->save($kind, $url, ['target_id' => $stored->id, 'target_key' => $stored->key, 'new_url' => $path]);
        $this->redirects[] = [$url, $path, 'file'];
        $this->keys[]      = $stored->key;
        $this->count('files');

        return ['key' => $stored->key, 'url' => $path];
    }

    /**
     * The body of a page (an article) or its sections, a revision and the site search.
     *
     * @param array<string, mixed> $node
     */
    private function fillPage(array $node, int $id, bool $created): void
    {
        $page   = $node['key'] === null ? null : $this->dump->read('pages/' . $node['key'] . '.json');
        $blocks = self::expand((array) ($page['blocks'] ?? []));
        $db     = db_connect();
        $row    = $db->table('pages')->where('id', $id)->get()->getRowArray();

        if (! is_array($row)) {
            return;
        }

        if ($row['layout'] !== 'sections') {
            $html = implode("\n", array_map(fn (array $block): string => $this->html((string) ($block['html'] ?? ''), 'modules/pages'), $blocks));
            $db->table('page_translations')->where('page_id', $id)->where('locale', $this->locale)->update(['body' => HtmlSanitizer::clean($html)]);
            // Every page is built from sections (D-67-01): the text becomes a Text section (the
            // sections of an earlier import of this page are replaced).
            (new PageSections())->deleteAll($id);
            (new ArticleConverter())->convert($id);
        } else {
            // Built from sections: the article text of an earlier import is not shown any more.
            $db->table('page_translations')->where('page_id', $id)->update(['body' => '']);
            $this->sections($id, $blocks, (string) $node['title']);
        }

        (new Revisions())->record($id, (int) $this->options->user->id, $created ? 'create' : 'save');
    }

    /**
     * Replaces the sections of a page with its blocks.
     *
     * @param list<mixed> $blocks
     */
    private function sections(int $pageId, array $blocks, string $title): void
    {
        $sections = new PageSections();
        $sections->deleteAll($pageId);
        $registry = new SectionRegistry();
        $other    = array_filter($blocks, static fn ($block): bool => ((array) $block)['type'] !== 'gallery') !== [];
        $hide     = $other && $this->options->status === 'draft';

        foreach ($blocks as $index => $block) {
            $block = (array) $block;

            foreach ($this->sectionPosts($block, $pageId, $title, $index, $hide) as $post) {
                [$type, $fields, $hidden] = $post;
                $options                 = $post[3] ?? [];
                $sectionType = $registry->get($type);

                if ($sectionType === null) {
                    $this->problems[] = lang('CaparrellaImport.import.noSectionType', [$type, $title]);

                    continue;
                }

                $context = new FieldContext($this->options->user, 'Pages', $this->locales, $this->locale, $this->keys);

                try {
                    $sections->save($pageId, (new SectionForm($sectionType, $context))->validate($fields, $options, $hidden));
                } catch (SectionValidationException|RuntimeException $e) {
                    $this->problems[] = lang('CaparrellaImport.import.sectionRefused', [$title, $type, $e->getMessage()]);

                    // An embed of a host not allowed yet: a link instead, and the page is filled
                    // again by the next run (once the host is allowed, it becomes the embed).
                    if ($type === 'pages.embed' && is_string($fields['url'] ?? null) && ($text = $registry->get('pages.text')) !== null) {
                        $this->incomplete++;
                        $label = (string) ($fields['title'][$this->locale] ?? $fields['url']);
                        $html  = ($fields['heading'][$this->locale] ?? '') !== '' ? '<h2>' . esc((string) $fields['heading'][$this->locale]) . '</h2>' : '';
                        $html .= '<p><a href="' . esc((string) $fields['url'], 'attr') . '">' . esc($label) . '</a></p>';

                        try {
                            $sections->save($pageId, (new SectionForm($text, $context))->validate(['heading' => [$this->locale => ''], 'text' => [$this->locale => $html], 'column' => 'wide'], [], $hidden));
                        } catch (SectionValidationException|RuntimeException) {
                            // already reported
                        }
                    }
                }
            }
        }
    }

    /**
     * The posted fields of the sections of one block (cards in groups of 12, galleries of up to 60 photos per folder).
     *
     * @param array<string, mixed> $block
     *
     * A gallery of a page that has other content is hidden while the chosen status is draft: the
     * page stays published and an editor shows the gallery after reviewing its photos.
     *
     * @return list<array{0: string, 1: array<string, mixed>, 2: bool, 3?: array<string, string>}> type, posted fields, hidden, common options
     */
    private function sectionPosts(array $block, int $pageId, string $title, int $index, bool $hideGalleries): array
    {
        $heading = mb_substr((string) ($block['heading'] ?? ''), 0, 120);

        if (($block['type'] ?? '') === 'text') {
            return [['pages.text', ['heading' => [$this->locale => ''], 'text' => [$this->locale => $this->html((string) $block['html'], 'modules/pages')], 'column' => 'wide'], false]];
        }

        if (($block['type'] ?? '') === 'cards') {
            $posts = [];
            $all   = array_values((array) ($block['cards'] ?? []));

            // Banners without titles (wide images with the text drawn in): quick links with an icon
            // chosen from the name of the page they link to (the owner's design reference).
            $banners = $all !== [] && array_filter($all, static fn ($card): bool => ($card['title'] ?? '') !== '' || ! is_string($card['url'] ?? null) || (int) ($card['width'] ?? 0) <= self::LOGO_WIDTH) === [];

            if ($banners) {
                $posts = [];

                foreach (array_chunk($all, 24) as $chunk => $cards) {
                    $items = [];

                    foreach ($cards as $card) {
                        $link = $this->resolve((string) $card['url'], 'link', 'modules/pages');

                        if ($link === null) {
                            continue;
                        }

                        $label   = $this->titleFor((string) $card['url']);
                        $items[] = [
                            'icon'  => self::iconFor($label),
                            'image' => [],
                            'label' => [$this->locale => mb_substr($label, 0, 60)],
                            'link'  => ['type' => 'url', 'value' => ['url' => $link]],
                        ];
                    }

                    if ($items !== []) {
                        $posts[] = ['pages.links', ['heading' => [$this->locale => $chunk === 0 ? $heading : ''], 'intro' => [$this->locale => ''], 'items' => $items, 'columns' => '5'], false, ['style' => 'icons']];
                    }
                }

                return $posts;
            }

            // Small images without titles (at most 200 px wide on the old site): a row of logos.
            $logos = $all !== [] && array_filter($all, static fn ($card): bool => ($card['title'] ?? '') !== '' || ! is_string($card['image'] ?? null) || (int) ($card['width'] ?? 9999) > self::LOGO_WIDTH) === [];

            if ($logos) {
                foreach (array_chunk($all, 24) as $chunk => $cards) {
                    $items = [];

                    foreach ($cards as $card) {
                        $image = $this->storeFile(OldUrls::original((string) $card['image']), 'modules/pages');
                        $link  = is_string($card['url'] ?? null) ? $this->resolve($card['url'], 'link', 'modules/pages') : null;

                        if ($image !== null) {
                            $items[] = [
                                'image' => ['key' => $image['key'], 'alt' => [$this->locale => mb_substr($this->titleFor((string) ($card['url'] ?? '')), 0, 150)]],
                                'link'  => $link === null ? [] : ['type' => 'url', 'value' => ['url' => $link]],
                            ];
                        }
                    }

                    if ($items !== []) {
                        $posts[] = ['pages.logos', ['heading' => [$this->locale => $chunk === 0 ? $heading : ''], 'intro' => [$this->locale => ''], 'logos' => $items], false];
                    }
                }

                return $posts;
            }

            foreach (array_chunk($all, 12) as $chunk => $cards) {
                $items = [];

                foreach ($cards as $card) {
                    $image = is_string($card['image'] ?? null) ? $this->storeFile(OldUrls::original($card['image']), 'modules/pages') : null;
                    $link  = is_string($card['url'] ?? null) ? $this->resolve($card['url'], 'link', 'modules/pages') : null;
                    // Banners carry their text in the image: the title of the page they link to.
                    $name    = (string) ($card['title'] ?? '') !== '' ? (string) $card['title'] : $this->titleFor((string) ($card['url'] ?? ''));
                    $items[] = [
                        'image' => $image === null ? [] : ['key' => $image['key'], 'decorative' => '1'],
                        'title' => [$this->locale => mb_substr($name, 0, 120)],
                        'text'  => [$this->locale => mb_substr((string) ($card['text'] ?? ''), 0, 600)],
                        'link'  => $link === null ? [] : ['type' => 'url', 'value' => ['url' => $link], 'label' => [$this->locale => lang('CaparrellaImport.import.cardButton', [], $this->locale)]],
                    ];
                }

                $posts[] = ['pages.cards', ['heading' => [$this->locale => $chunk === 0 ? $heading : ''], 'intro' => [$this->locale => ''], 'cards' => $items], false];
            }

            return $posts;
        }

        // The header slider of the old home page: images with their text in them, no links.
        if (($block['type'] ?? '') === 'carousel') {
            $slides = [];

            foreach (array_slice((array) ($block['images'] ?? []), 0, 10) as $url) {
                $image = $this->storeFile((string) $url, 'modules/pages');

                if ($image !== null) {
                    $slides[] = ['image' => ['key' => $image['key'], 'decorative' => '1'], 'title' => [$this->locale => ''], 'text' => [$this->locale => ''], 'link' => []];
                }
            }

            if ($slides === []) {
                return [];
            }

            return [['pages.carousel', [
                'label'    => [$this->locale => mb_substr(trim((string) ($block['alt'] ?? '')) !== '' ? (string) $block['alt'] : $title, 0, 120)],
                'slides'   => $slides,
                'height'   => 'l',
                'rotate'   => '1',
                'interval' => '8',
            ], false, ['background' => 'none', 'width' => 'full', 'spacing' => 's']]];
        }

        if (($block['type'] ?? '') === 'news') {
            return [['news.list', [
                'heading'      => [$this->locale => $heading],
                'intro'        => [$this->locale => ''],
                'mode'         => 'latest',
                'limit'        => (string) max(1, min(24, count((array) ($block['posts'] ?? [])) ?: 8)),
                'categories'   => $this->listCategory((array) ($block['posts'] ?? [])),
                'columns'      => '4',
                'show_date'    => '1',
                'show_summary' => '0',
                'show_image'   => '1',
                'search'       => '0',
                'more'         => ['type' => 'url', 'value' => ['url' => '/news'], 'label' => [$this->locale => lang('CaparrellaImport.import.allNews', [], $this->locale)]],
            ], false]];
        }

        if (($block['type'] ?? '') === 'embed' && is_string($block['url'] ?? null)) {
            $title = trim((string) ($block['title'] ?? '')) !== '' ? (string) $block['title'] : ($heading !== '' ? $heading : $title);

            return [['pages.embed', [
                'heading'       => [$this->locale => $heading],
                'intro'         => [$this->locale => ''],
                'url'           => $block['url'],
                'title'         => [$this->locale => mb_substr($title, 0, 150)],
                'ratio'         => '16x9',
                'click_to_load' => '1',
                'fullscreen'    => '1',
            ], false]];
        }

        if (($block['type'] ?? '') === 'gallery' && (new ModuleState())->isEnabled('Files')) {
            $posts = [];
            $slug  = Slugger::slug($title, 'galeria') . '-' . $pageId;

            foreach (array_chunk((array) ($block['images'] ?? []), 60) as $chunk => $images) {
                $folder  = self::GALLERY_ROOT . '/' . $slug . ($index > 0 ? '-' . $index : '') . ($chunk > 0 ? '-' . ($chunk + 1) : '');
                $this->gallery($folder, array_map('strval', $images));
                $posts[] = ['files.gallery', [
                    'heading'  => [$this->locale => $chunk === 0 ? $heading : ''],
                    'intro'    => [$this->locale => ''],
                    'folder'   => 'public:' . $folder,
                    'columns'  => '4',
                    'limit'    => '60',
                    'order'    => 'name',
                    'captions' => '0',
                ], $hideGalleries];
            }

            return $posts;
        }

        return [];
    }

    /**
     * A public shared folder of the Files module with the photos of a gallery (uploaded once).
     *
     * @param list<string> $images
     */
    private function gallery(string $folder, array $images): void
    {
        (new FolderRepository())->ensure('public', $folder, ['created_by' => $this->options->user->id]);
        $uploader = new Uploader();
        $files    = new FileRepository();
        $number   = 0;

        foreach ($images as $url) {
            $number++;
            $source = $folder . '|' . $url;
            $mapped = $this->map->find('gallery', $source);

            if ($mapped !== null && $files->find((int) $mapped['target_id']) !== null) {
                continue;
            }

            $local = $this->dump->file($url);

            if ($local === null) {
                $this->fileProblem(lang('CaparrellaImport.import.missingFile', [$url]));

                continue;
            }

            try {
                // Names keep the old order (the gallery is sorted by name).
                $name = self::realName($local, sprintf('%03d', $number) . '.' . OldUrls::extension($url));
                $id   = $uploader->upload($this->options->user, 'public', $folder, new File($local), $name);
            } catch (UploadRefused|RuntimeException $e) {
                $this->fileProblem(lang('CaparrellaImport.import.refusedFile', [$url, $e->getMessage()]));

                continue;
            }

            $this->map->save('gallery', $source, ['target_id' => $id, 'target_key' => $folder]);
            $this->count('galleryPhotos');
        }
    }

    /**
     * The body of a post (its text and its gallery), its cover, and its status.
     *
     * @param array<string, mixed> $post
     */
    private function fillPost(array $post, int $id, bool $created): void
    {
        $db      = db_connect();
        $html    = $this->html((string) ($post['html'] ?? ''), 'modules/news');

        // Reskyt bodies are often bare text with <br>: one paragraph.
        if ($html !== '' && preg_match('#<(p|div|ul|ol|h[1-6]|table|blockquote)\b#i', $html) !== 1) {
            $html = '<p>' . $html . '</p>';
        }
        $gallery = '';
        $cover   = null;

        foreach ((array) ($post['gallery'] ?? []) as $url) {
            $stored = $this->storeFile((string) $url, 'modules/news');

            if ($stored !== null) {
                $cover ??= $stored['key'];
                $gallery .= '<p><img src="' . esc($stored['url'], 'attr') . '" alt=""></p>' . "\n";
            }
        }

        $body = HtmlSanitizer::clean($html . "\n" . $gallery);
        $db->table('news_translations')->where('news_id', $id)->where('locale', $this->locale)->update(['body' => $body]);
        $db->table('news')->where('id', $id)->update(['cover' => $cover]);

        $row = $db->table('news')->where('id', $id)->get()->getRowArray();

        // New posts take the chosen status; existing ones keep theirs (they may have been reviewed).
        if (is_array($row) && $created && $this->options->status === 'published') {
            (new Publisher())->publish($row);
            $row = $db->table('news')->where('id', $id)->get()->getRowArray();
        } else {
            NoticeCalendar::sync($id);
            NewsSearch::sync($id);
        }

        $this->count('news.' . (is_array($row) ? (string) $row['status'] : 'draft'));
    }

    /**
     * An HTML fragment of the old site with its links and images rewritten (files stored in `$folder`).
     */
    private function html(string $html, string $folder): string
    {
        $rewriter = new LinkRewriter(fn (string $url, string $kind): ?string => $this->resolve($url, $kind, $folder));
        $html     = $rewriter->rewrite($html);

        foreach ($rewriter->unresolved as $url) {
            $this->problems[] = lang('CaparrellaImport.import.unresolvedLink', [$url]);
        }

        return $html;
    }

    /**
     * The old menu as the public menu "Caparrella (importat)", without a location (choose it in
     * Menus › Public menus). Its items are replaced on every run.
     *
     * @param array<string, array{id: int}> $pageIds
     */
    private function menu(array $pageIds): void
    {
        if (! (new ModuleState())->isEnabled('Menus')) {
            return;
        }

        $menuId = $this->menuFor(self::MENU_SOURCE, lang('CaparrellaImport.import.menuName'), self::MENU_LOCATION);

        $repository = new MenuRepository();
        $repository->deleteMenuItems($menuId);

        foreach ((array) ($this->dump->read('menu.json') ?? []) as $item) {
            $url    = is_string($item['url'] ?? null) ? $item['url'] : null;
            $target = $url === null ? ['pages.page', (string) ($pageIds['menu:' . $item['label']]['id'] ?? '')] : $this->menuTarget($url, $pageIds);
            $parent = $this->menuItem($repository, $menuId, null, (string) $item['label'], $target);

            foreach ((array) ($item['children'] ?? []) as $child) {
                $childUrl = is_string($child['url'] ?? null) ? $child['url'] : null;

                if ($childUrl !== null && $parent !== null) {
                    $this->menuItem($repository, $menuId, $parent, (string) $child['label'], $this->menuTarget($childUrl, $pageIds));
                }
            }
        }

        $this->footerMenu($repository, $pageIds);
        $this->socialMenu($repository);
    }

    /**
     * The id of an imported menu (created once), given the theme location when no other menu
     * holds it (one menu per location); a location held by another menu is reported.
     */
    private function menuFor(string $source, string $name, string $location): int
    {
        $db     = db_connect();
        $mapped = $this->map->find('menu', $source);
        $menuId = $mapped === null ? null : (int) $mapped['target_id'];

        if ($menuId === null || $db->table('menus')->where('id', $menuId)->countAllResults() === 0) {
            $now = Time::now()->toDateTimeString();
            $db->table('menus')->insert(['name' => $name, 'location' => null, 'created_at' => $now, 'updated_at' => $now]);
            $menuId = (int) $db->insertID();
            $this->map->save('menu', $source, ['target_id' => $menuId]);
        }

        $holder = $db->table('menus')->where('location', $location)->get()->getRowArray();

        if ($holder === null) {
            $db->table('menus')->where('id', $menuId)->update(['location' => $location, 'updated_at' => Time::now()->toDateTimeString()]);
            $this->count('menuLocation');
        } elseif ((int) $holder['id'] !== $menuId) {
            $this->problems[] = lang('CaparrellaImport.import.menuLocationTaken', [(string) $holder['name']]);
        }

        return $menuId;
    }

    /**
     * The footer of the old site as the `footer` menu in columns (the theme shows a menu whose
     * items have children as columns). The column of the address (lines without a link) is left
     * to the theme's `footerContact`; a column links to the imported page of the same title, else
     * to its first link; e-mail links are left out (menus take web addresses only).
     *
     * @param array<string, array{id: int}> $pageIds
     */
    private function footerMenu(MenuRepository $repository, array $pageIds): void
    {
        $columns = (array) ($this->dump->read('footer.json') ?? []);

        if ($columns === []) {
            return;
        }

        $menuId = $this->menuFor(self::FOOTER_SOURCE, lang('CaparrellaImport.import.footerMenuName'), 'footer');
        $repository->deleteMenuItems($menuId);
        $byTitle = [];

        foreach ($pageIds as $source => $page) {
            $title = $this->titles[(string) (OldUrls::pageKey((string) $source) ?? '')] ?? (str_starts_with((string) $source, 'menu:') ? substr((string) $source, 5) : null);

            if ($title !== null) {
                $byTitle[mb_strtolower($title)] ??= $page['id'];
            }
        }

        foreach ($columns as $column) {
            $items = array_values(array_filter((array) ($column['items'] ?? []), static fn ($item): bool => is_string($item['url'] ?? null) && ! str_starts_with((string) $item['url'], 'mailto:')));

            if ($items === [] || array_filter((array) $column['items'], static fn ($item): bool => ($item['url'] ?? null) === null) !== []) {
                continue; // the address column
            }

            $page   = $byTitle[mb_strtolower((string) $column['title'])] ?? null;
            $target = $page !== null ? ['pages.page', (string) $page] : $this->menuTarget((string) $items[0]['url'], $pageIds);
            $parent = $this->menuItem($repository, $menuId, null, (string) $column['title'], $target);

            foreach ($items as $item) {
                if ($parent !== null) {
                    $this->menuItem($repository, $menuId, $parent, (string) $item['label'], $this->menuTarget((string) $item['url'], $pageIds));
                }
            }
        }
    }

    /**
     * The social networks of the old top bar as the `social` menu (icons of Bootstrap Icons).
     */
    private function socialMenu(MenuRepository $repository): void
    {
        $links = (array) ($this->dump->read('social.json') ?? []);

        if ($links === []) {
            return;
        }

        $menuId = $this->menuFor(self::SOCIAL_SOURCE, lang('CaparrellaImport.import.socialMenuName'), 'social');
        $repository->deleteMenuItems($menuId);

        foreach ($links as $link) {
            $this->menuItem($repository, $menuId, null, (string) $link['label'], ['url', (string) $link['url']], (string) ($link['icon'] ?? ''));
        }
    }

    /**
     * @param array{0: string, 1: string} $target type and value
     */
    private function menuItem(MenuRepository $repository, int $menuId, ?int $parent, string $label, array $target, string $icon = ''): ?int
    {
        if ($target[1] === '') {
            return null;
        }

        $this->count('menuItems');

        return $repository->saveItem($menuId, null, [
            'parent_id'  => $parent,
            'type'       => $target[0],
            'value'      => $target[1],
            'icon'       => $icon,
            'target'     => $target[0] === 'url' && str_starts_with($target[1], 'http') ? '_blank' : '_self',
            'css_class'  => '',
            'visibility' => 'all',
        ], [$this->locale => mb_substr($label, 0, 100)], []);
    }

    /**
     * @param array<string, array{id: int}> $pageIds
     *
     * @return array{0: string, 1: string}
     */
    private function menuTarget(string $url, array $pageIds): array
    {
        if (isset($pageIds[$url])) {
            return ['pages.page', (string) $pageIds[$url]['id']];
        }

        $new = $this->resolve($url, 'link', 'modules/pages');

        return ['url', $new ?? ''];
    }

    /**
     * Writes `redirects.csv` (old address, new address, kind) in the Dump.
     */
    private function writeRedirects(): string
    {
        $file   = $this->dump->root() . '/redirects.csv';
        $handle = fopen($file, 'wb');

        if ($handle === false) {
            throw new RuntimeException('Cannot write ' . $file);
        }

        fputcsv($handle, ['old_url', 'new_url', 'kind'], ',', '"', '');
        $seen = [];

        foreach ($this->redirects as $row) {
            if (! isset($seen[$row[0]])) {
                $seen[$row[0]] = true;
                fputcsv($handle, $row, ',', '"', '');
            }
        }

        fclose($handle);

        return $file;
    }

    private function slugFree(string $slug, ?int $parent, int $id): bool
    {
        return ! (new PageSlugs())->taken($slug, $this->locale, $parent, $id);
    }

    /** Addresses of the old site (and its file hosts) that imported content must not keep. */
    public const OLD_SITE_MARKERS = ['www.iescaparrella.cat/', '//iescaparrella.cat/', 'cdn.reskyt.com/', '//reskyt.com/', 'www.reskyt.com/', 'administracion.reskyt.com/uploads/'];

    /**
     * Whether an imported page or post still links the old site (a link that could not be
     * resolved last time): it is filled again, so links to content imported since get rewritten.
     */
    private function hasOldLinks(string $kind, int $id): bool
    {
        $db    = db_connect();
        $texts = $kind === 'news'
            ? array_column($db->table('news_translations')->select('body')->where('news_id', $id)->get()->getResultArray(), 'body')
            : array_merge(
                array_column($db->table('page_translations')->select('body')->where('page_id', $id)->get()->getResultArray(), 'body'),
                array_column($db->table('page_sections')->select('data')->where('page_id', $id)->get()->getResultArray(), 'data'),
                array_column($db->table('page_section_translations')->select('page_section_translations.data')
                    ->join('page_sections', 'page_sections.id = page_section_translations.section_id')
                    ->where('page_sections.page_id', $id)->get()->getResultArray(), 'data'),
            );
        $text = str_replace('\\/', '/', implode("\n", array_map('strval', $texts)));

        foreach (self::OLD_SITE_MARKERS as $marker) {
            if (str_contains($text, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * An SVG without its DOCTYPE when that DOCTYPE is the plain public one of editors such as
     * Illustrator (`<!DOCTYPE svg PUBLIC "…" "…">`, no internal subset, no entity). The Core's
     * SvgSanitizer refuses every DOCTYPE (entities) and still checks and cleans the rest; a DOCTYPE
     * with an internal subset or an entity is left in place, so the file is still refused.
     */
    public static function withoutPlainDoctype(string $svg): string
    {
        if (preg_match('/<!ENTITY/i', $svg) === 1) {
            return $svg;
        }

        return (string) preg_replace('/<!DOCTYPE\s+svg\s+PUBLIC\s+"[^"\[\]<>]*"\s+"[^"\[\]<>]*"\s*>/i', '', $svg, 1);
    }

    /**
     * The blocks of a page with every frame inside a text block taken out as an `embed` block in
     * its place (HtmlSanitizer removes frames from rich text: a video or a map would be lost).
     *
     * @param array<mixed> $blocks
     *
     * @return list<array<string, mixed>>
     */
    public static function expand(array $blocks): array
    {
        $out = [];

        foreach ($blocks as $block) {
            $block = (array) $block;
            $html  = (string) ($block['html'] ?? '');

            if (($block['type'] ?? '') !== 'text' || stripos($html, '<iframe') === false) {
                $out[] = $block;

                continue;
            }

            $parts = preg_split('#<iframe\b([^>]*)>.*?</iframe>#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];

            foreach ($parts as $i => $part) {
                if ($i % 2 === 1) {
                    $src = preg_match('#\bsrc\s*=\s*["\']([^"\']+)#i', $part, $m) === 1 ? OldUrls::normalize(html_entity_decode($m[1])) : null;
                    $title = preg_match('#\btitle\s*=\s*["\']([^"\']*)#i', $part, $t) === 1 ? html_entity_decode($t[1]) : '';

                    if ($src !== null) {
                        $out[] = ['type' => 'embed', 'heading' => '', 'url' => $src, 'title' => $title];
                    }
                } elseif (trim(strip_tags($part, '<img>')) !== '') {
                    $out[] = ['type' => 'text', 'html' => $part];
                }
            }
        }

        return $out;
    }

    /** Words of a link's name (lower case, no accents) => Bootstrap Icons class of its quick link. */
    public const ICONS = [
        'preinscrip' => 'bi bi-pencil-square', 'matricul' => 'bi bi-pencil-square',
        'complecio'  => 'bi bi-patch-check', 'titol' => 'bi bi-patch-check',
        'bibliotec'  => 'bi bi-book', 'informaci' => 'bi bi-info-circle',
        'portes'     => 'bi bi-door-open', 'video' => 'bi bi-play-btn', 'futur' => 'bi bi-play-btn',
        'llibre'     => 'bi bi-journal-bookmark', 'sortid' => 'bi bi-bus-front', 'activitat' => 'bi bi-bus-front',
        'erasmus'    => 'bi bi-globe-europe-africa', 'mobility' => 'bi bi-globe-europe-africa',
        'calendari'  => 'bi bi-calendar-event', 'borsa' => 'bi bi-briefcase', 'empresa' => 'bi bi-briefcase',
        'famil'      => 'bi bi-people', 'ampa' => 'bi bi-people', 'estudi' => 'bi bi-mortarboard',
        'cicle'      => 'bi bi-mortarboard', 'noticies' => 'bi bi-megaphone',
    ];

    /**
     * The icon of a quick link from the name of the page it leads to (the first word of ICONS found
     * in it), else an arrow.
     */
    public static function iconFor(string $name): string
    {
        $plain = strtolower(strtr($name, ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'í' => 'i', 'ï' => 'i', 'ò' => 'o', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c', 'À' => 'a', 'È' => 'e', 'É' => 'e', 'Í' => 'i', 'Ò' => 'o', 'Ó' => 'o', 'Ú' => 'u', 'Ç' => 'c']));

        foreach (self::ICONS as $word => $icon) {
            if (str_contains($plain, $word)) {
                return $icon;
            }
        }

        return 'bi bi-arrow-right-circle';
    }

    /**
     * The category of a list of posts of the old site: the blog section every listed post belongs
     * to (an Erasmus page lists the Erasmus posts), else none (every category).
     *
     * @param list<mixed> $posts old addresses of the listed posts
     *
     * @return list<string> News category ids (the posted value of the section's field)
     */
    private function listCategory(array $posts): array
    {
        $common = null;

        foreach ($posts as $url) {
            $id   = OldUrls::postId((string) $url);
            $post = $id === null ? null : $this->dump->read('news/' . $id . '.json');

            if ($post === null) {
                continue;
            }

            $sections = array_map('strval', (array) ($post['sections'] ?? []));
            $common   = $common === null ? $sections : array_values(array_intersect($common, $sections));
        }

        // Several sections in common (a post in Notícies and in Erasmus): the most specific one.
        $ids = array_values(array_filter(array_map(fn (string $section): ?int => $this->categoryOf[$section] ?? null, $common ?? [])));

        if (count($ids) > 1) {
            $general = (int) db_connect()->table('news_categories')->select('id')->where('slug', 'noticies')->get()->getRow('id');
            $ids     = array_values(array_diff($ids, [$general])) ?: $ids;
        }

        return count($ids) === 1 ? [(string) $ids[0]] : [];
    }

    /**
     * A name for what an old address points to: the imported page's title, a file's name, a post,
     * or the host of another site.
     */
    private function titleFor(string $url): string
    {
        $key = OldUrls::pageKey($url);

        if ($key !== null && isset($this->titles[$key])) {
            return $this->titles[$key];
        }

        if (OldUrls::isFile($url) || OldUrls::extension($url) === 'pdf') {
            return PagePlan::humanize(pathinfo(OldUrls::fileName($url), PATHINFO_FILENAME));
        }

        $post = OldUrls::postId($url) !== null ? OldUrls::segments($url)[1] ?? '' : '';

        if ($post !== '') {
            return PagePlan::humanize($post);
        }

        return (string) (parse_url($url, PHP_URL_HOST) ?? $url);
    }

    /**
     * The imported home page becomes the site's home (`Pages.homePage`) when none is chosen or the
     * chosen one is gone; a home page chosen by someone is left alone (reported).
     *
     * @param array<string, array{id: int, changed: bool, created: bool}> $pageIds
     */
    private function homePage(array $pageIds): void
    {
        $home = $pageIds[OldUrls::BASE . OldUrls::PREFIX]['id'] ?? null;

        if ($home === null) {
            return;
        }

        $current = setting('Pages.homePage');
        $exists  = is_numeric($current) && db_connect()->table('pages')->where('id', (int) $current)->where('deleted_at', null)->countAllResults() > 0;

        if ((int) $current === $home) {
            return;
        }

        if ($exists) {
            $this->problems[] = lang('CaparrellaImport.import.homeKept', [(string) $current]);

            return;
        }

        service('settings')->set('Pages.homePage', (string) $home);
        $this->count('homePage'); // in the run's activity entry
    }

    /**
     * A file that could not be stored: reported, and the item using it is not marked complete.
     */
    private function fileProblem(string $message): void
    {
        $this->problems[] = $message;
        $this->incomplete++;
    }

    /**
     * Saves the checksum of an item filled without file problems (since `$before`), so the next
     * run leaves it alone; an item with problems is filled again next time.
     */
    private function complete(string $kind, string $source, int $before): void
    {
        if ($this->incomplete === $before && isset($this->checksums[$kind][$source])) {
            $this->map->save($kind, $source, ['checksum' => $this->checksums[$kind][$source]]);
        }
    }

    /**
     * The original name with the extension of the real content: the CDN serves some `.jpg` as WebP.
     */
    public static function realName(string $path, string $name): string
    {
        $types = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/gif' => ['gif'], 'image/webp' => ['webp']];
        $mime  = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $ext   = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (! isset($types[$mime]) || in_array($ext, $types[$mime], true)) {
            return $name;
        }

        return pathinfo($name, PATHINFO_FILENAME) . '.' . $types[$mime][0];
    }

    private function count(string $what): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + 1;
    }
}
