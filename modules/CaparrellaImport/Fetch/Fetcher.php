<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

use Closure;

/**
 * Downloads the old site into the Dump (`caparrella:fetch`, D-56-01):
 *
 * 1. the home page and its menu, the sitemap, and every page reachable from them (pages only:
 *    `OldUrls::pageKey()`, minus `OldUrls::SKIPPED_SEGMENTS`), with the order of their links;
 * 2. the blog sections (from the news overview pages) and, from the blog and each section's
 *    listing, the posts published on or after `$since` (all of them when null), with their sections;
 * 3. every image and attachment those pages and posts use (CDN and `/uploads/`).
 *
 * It can be stopped and run again: pages and posts already in the Dump are kept (unless
 * `$refresh`), files already downloaded are never downloaded again.
 */
final class Fetcher
{
    /** Never more pages than this (a guard against a crawl that never ends). */
    public const MAX_PAGES = 2000;

    /** The key of the old home page in the Dump (`pages/home.json`). */
    public const HOME = 'home';

    /** @var Closure(string): void */
    private Closure $log;

    /** @var array<string, string> address => reason */
    private array $failed = [];

    /**
     * @param (Closure(string): void)|null $log progress lines
     */
    public function __construct(
        private readonly SiteClient $client,
        private readonly Dump $dump,
        private readonly ReskytParser $parser = new ReskytParser(),
        ?Closure $log = null,
    ) {
        $this->log = $log ?? static function (string $line): void {
        };
    }

    /**
     * @param string|null $since `Y-m-d`: the oldest post to download; null: every post
     *
     * @return array{pages: int, posts: int, sections: int, files: int, newFiles: int, failed: int}
     */
    public function run(?string $since, bool $refresh = false): array
    {
        $this->failed = $this->dump->read('failed.json') ?? [];
        $home         = $this->get(OldUrls::BASE . OldUrls::PREFIX);

        if ($home === null) {
            throw new FetchFailed('The home page of the old site cannot be read: ' . ($this->failed[OldUrls::BASE . OldUrls::PREFIX] ?? ''));
        }

        $menu = $this->parser->menu($home);
        $this->dump->write('menu.json', $menu);

        // The home page is not a page of Reskyt's tree: kept as the page `home` (always read again),
        // with the header slider as its first block.
        $slides = $this->parser->banner($home);
        $this->dump->write('pages/' . self::HOME . '.json', [
            'key'      => self::HOME,
            'url'      => OldUrls::BASE . OldUrls::PREFIX,
            'segments' => [],
            'title'    => '',
            'label'    => '',
            'blocks'   => array_merge(
                $slides === [] ? [] : [['type' => 'carousel', 'images' => array_column($slides, 'image'), 'alt' => $slides[0]['alt']]],
                $this->parser->page($home)['blocks'],
            ),
            'links'    => $this->parser->links($home),
        ]);

        // The footer columns and the social networks of the top bar (menus of the new site).
        $this->dump->write('footer.json', $this->parser->footer($home));
        $this->dump->write('social.json', $this->parser->socialLinks($home));

        $sitemap = $this->get(OldUrls::BASE . '/sitemap.xml');
        $seeds   = [];

        foreach ($menu as $item) {
            $seeds[] = $item['url'];

            foreach ($item['children'] as $child) {
                $seeds[] = $child['url'];
            }
        }

        // The footer's links too (pages such as "Racó dels pares" are only linked from there).
        foreach ($this->parser->footer($home) as $column) {
            foreach ($column['items'] as $item) {
                $seeds[] = $item['url'];
            }
        }

        $seeds = array_merge(array_filter($seeds), $this->parser->links($home), $sitemap === null ? [] : $this->parser->sitemap($sitemap));

        $pages    = $this->pages($seeds, $this->parser->linkTexts($home), $refresh);
        $sections = $this->sections($seeds);
        $posts    = $this->posts($since, $sections, $refresh);
        [$files, $new] = $this->files();

        $this->dump->write('failed.json', $this->failed);
        $this->dump->write('meta.json', [
            'fetchedAt' => date('c'),
            'since'     => $since,
            'pages'     => $pages,
            'posts'     => $posts,
            'sections'  => count($sections),
            'files'     => $files,
        ]);

        return ['pages' => $pages, 'posts' => $posts, 'sections' => count($sections), 'files' => $files, 'newFiles' => $new, 'failed' => count($this->failed)];
    }

    /**
     * Crawls the pages (breadth first) and writes `pages/<key>.json`.
     *
     * @param list<string>          $seeds
     * @param array<string, string> $labels address => text of a link to it
     */
    private function pages(array $seeds, array $labels, bool $refresh): int
    {
        $queue = $seeds;
        $seen  = [];

        while ($queue !== [] && count($seen) < self::MAX_PAGES) {
            $url = (string) array_shift($queue);
            $key = OldUrls::pageKey($url);

            if ($key === null || isset($seen[$key]) || OldUrls::isSkippedPage($url)) {
                continue;
            }

            $seen[$key] = true;
            $name       = 'pages/' . $key . '.json';
            $previous   = $this->dump->read($name);
            $stored     = $refresh ? null : $previous;

            // One page is reachable by several paths: it keeps the first address it was read
            // from, so the tree and the import (which knows pages by address) stay the same.
            if (is_string($previous['url'] ?? null) && OldUrls::pageKey($previous['url']) === $key) {
                $url = $previous['url'];
            }

            if ($stored === null) {
                $html = $this->get($url);

                if ($html === null) {
                    continue;
                }

                ($this->log)(lang('CaparrellaImport.progress.page', [$url]));
                $page   = $this->parser->page($html);
                $links  = $this->parser->links($html);
                $labels += $this->parser->linkTexts($html);
                $stored = [
                    'key'      => $key,
                    'url'      => $url,
                    'segments' => OldUrls::segments($url),
                    'title'    => $page['title'],
                    'label'    => $labels[$url] ?? '',
                    'blocks'   => $page['blocks'],
                    'links'    => $links,
                ];
                $this->dump->write($name, $stored);
            }

            // Normalised again: a page read by an older version keeps the links as they were then.
            foreach ((array) ($stored['links'] ?? []) as $link) {
                $queue[] = OldUrls::normalize((string) $link) ?? (string) $link;
            }
        }

        return count($seen);
    }

    /**
     * The blog sections, read from the news overview pages (`/noticies/…`) found in the seeds.
     *
     * @param list<string> $seeds
     *
     * @return list<array{id: string, slug: string, url: string, name: string}>
     */
    private function sections(array $seeds): array
    {
        $sections = [];

        foreach (array_unique($seeds) as $url) {
            if (in_array('noticies', OldUrls::segments($url) ?? [], true) && OldUrls::pageKey($url) !== null) {
                $html = $this->get($url);

                foreach ($html === null ? [] : $this->parser->blogSections($html) as $section) {
                    $sections[$section['id']] = $section;
                }
            }
        }

        $sections = array_values($sections);
        $this->dump->write('sections.json', $sections);

        return $sections;
    }

    /**
     * The posts from `$since` (blog listing), their sections (each section's listing) and `news/<id>.json`.
     *
     * @param list<array{id: string, slug: string, url: string, name: string}> $sections
     */
    private function posts(?string $since, array $sections, bool $refresh): int
    {
        $posts = $this->listing(OldUrls::BASE . OldUrls::PREFIX . '/blog', $since);

        $inSection = [];

        foreach ($sections as $section) {
            foreach ($this->listing($section['url'], $since) as $url => $post) {
                $inSection[$url][] = $section['id'];
                $posts[$url] ??= $post; // a post only listed in its section
            }
        }

        // Posts the pages link to are read whatever their date (`linked`), so no link is left
        // pointing to the old site; their sections are those of the listings read above.
        $linked = [];

        foreach ($since === null ? [] : $this->linkedPosts() as $url) {
            $canonical = $this->canonicalPost($url, $posts);
            $linked[$canonical] = true;
            $posts[$canonical] ??= ['url' => $canonical, 'date' => null, 'title' => ''];
        }

        $count = 0;

        foreach ($posts as $url => $listed) {
            if ($since !== null && ! isset($linked[$url]) && $listed['date'] !== null && $listed['date'] < $since) {
                continue;
            }

            $id     = (string) OldUrls::postId($url);
            $name   = 'news/' . $id . '.json';
            $stored = $refresh ? null : $this->dump->read($name);

            if ($stored === null) {
                $html = $this->get($url);

                if ($html === null) {
                    continue;
                }

                ($this->log)(lang('CaparrellaImport.progress.post', [$url]));
                $post   = $this->parser->post($html);
                $stored = ['id' => $id, 'url' => $url] + $post;
                $stored['date'] ??= $listed['date'];
            }

            $stored['sections'] = $inSection[$url] ?? [];
            $stored['linked']   = isset($linked[$url]);
            $this->dump->write($name, $stored);
            $count++;
        }

        return $count;
    }

    /**
     * The posts the downloaded pages link to (their text and their cards).
     *
     * @return list<string>
     */
    private function linkedPosts(): array
    {
        $urls = [];

        foreach ($this->dump->all('pages') as $page) {
            foreach ((array) ($page['blocks'] ?? []) as $block) {
                $block = (array) $block;
                $hrefs = [];

                if (preg_match_all('#\bhref\s*=\s*["\']([^"\']+)["\']#i', (string) ($block['html'] ?? ''), $m) > 0) {
                    $hrefs = $m[1];
                }

                foreach ((array) ($block['cards'] ?? []) as $card) {
                    $hrefs[] = (string) ($card['url'] ?? '');
                }

                foreach ((array) ($block['posts'] ?? []) as $post) {
                    $hrefs[] = (string) $post;
                }

                foreach ($hrefs as $href) {
                    $url = OldUrls::normalize($href);

                    if ($url !== null && OldUrls::postId($url) !== null) {
                        $urls[$url] = true;
                    }
                }
            }
        }

        return array_keys($urls);
    }

    /**
     * The address a post is known by in the listings (one post, several slugs), else the given one.
     *
     * @param array<string, mixed> $posts
     */
    private function canonicalPost(string $url, array $posts): string
    {
        $id = OldUrls::postId($url);

        foreach (array_keys($posts) as $known) {
            if (OldUrls::postId((string) $known) === $id) {
                return (string) $known;
            }
        }

        return $url;
    }

    /**
     * The posts of a listing (`?page=N`) down to `$since`, by address.
     *
     * @return array<string, array{url: string, date: string|null, title: string}>
     */
    private function listing(string $url, ?string $since): array
    {
        $posts = [];
        $last  = 1;

        for ($page = 1; $page <= $last; $page++) {
            $html = $this->get($url . ($page > 1 ? '?page=' . $page : ''));

            if ($html === null) {
                break;
            }

            $listing = $this->parser->listing($html);
            $last    = max($last, $listing['lastPage']);
            $older   = 0;

            foreach ($listing['posts'] as $post) {
                $posts[$post['url']] ??= $post;

                if ($since !== null && $post['date'] !== null && $post['date'] < $since) {
                    $older++;
                }
            }

            // Listings are newest first: a page that is all older than $since is the last one needed.
            if ($listing['posts'] === [] || ($since !== null && $older === count($listing['posts']))) {
                break;
            }
        }

        return $posts;
    }

    /**
     * Downloads every image and attachment used by the pages and posts in the Dump.
     *
     * @return array{0: int, 1: int} files used, files downloaded now
     */
    private function files(): array
    {
        $urls = [];

        foreach ($this->dump->all('pages') as $page) {
            foreach ((array) ($page['blocks'] ?? []) as $block) {
                foreach (self::blockFiles((array) $block) as $url) {
                    $urls[$url] = true;
                }
            }
        }

        foreach ($this->dump->all('news') as $post) {
            foreach (array_merge(self::htmlFiles((string) ($post['html'] ?? '')), (array) ($post['gallery'] ?? [])) as $url) {
                $urls[(string) $url] = true;
            }
        }

        $new = 0;

        foreach (array_keys($urls) as $url) {
            if ($this->dump->file($url) !== null) {
                continue;
            }

            $contents = $this->get($url);

            if ($contents !== null) {
                ($this->log)(lang('CaparrellaImport.progress.file', [$url]));
                $this->dump->saveFile($url, $contents);
                $new++;
            }
        }

        return [count($urls), $new];
    }

    /**
     * The files a block uses: images and attachments of its HTML, card images and links to files, gallery images.
     *
     * @param array<string, mixed> $block
     *
     * @return list<string>
     */
    public static function blockFiles(array $block): array
    {
        $urls = self::htmlFiles((string) ($block['html'] ?? ''));

        foreach ((array) ($block['cards'] ?? []) as $card) {
            foreach ([$card['image'] ?? null, $card['url'] ?? null] as $url) {
                if (is_string($url) && OldUrls::isFile($url)) {
                    $urls[] = $url;
                }
            }
        }

        foreach ((array) ($block['images'] ?? []) as $url) {
            $urls[] = (string) $url;
        }

        return array_values(array_unique($urls));
    }

    /**
     * The files (images and attachments of the old site) an HTML fragment uses.
     *
     * @return list<string>
     */
    public static function htmlFiles(string $html): array
    {
        if ($html === '' || preg_match_all('#\b(?:src|href)\s*=\s*["\']([^"\']+)["\']#i', $html, $matches) === 0) {
            return [];
        }

        $urls = [];

        foreach ($matches[1] as $href) {
            $url = OldUrls::normalize($href);

            if ($url !== null && OldUrls::isFile($url)) {
                $urls[OldUrls::original($url)] = true;
            }
        }

        return array_keys($urls);
    }

    private function get(string $url): ?string
    {
        try {
            $body = $this->client->get($url);
            unset($this->failed[$url]);

            return $body;
        } catch (FetchFailed $e) {
            $this->failed[$url] = $e->getMessage();
            ($this->log)(lang('CaparrellaImport.progress.failed', [$url, $e->getMessage()]));

            return null;
        }
    }
}
