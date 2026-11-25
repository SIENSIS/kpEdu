<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

/**
 * Addresses of the old Reskyt site (D-56-01): normalised to `https://www.iescaparrella.cat/…`,
 * classified (page, post, blog section, file) and keyed.
 *
 * A page is `<prefix>/<section>[/<child>]/<id>.html` or `…/<t|r|c|q>-<id>`; its key is the last
 * segment without `.html` (`34746`, `t-3747`), which is the same whatever path links to it.
 */
final class OldUrls
{
    public const HOST   = 'www.iescaparrella.cat';
    public const BASE   = 'https://www.iescaparrella.cat';
    public const PREFIX = '/ca/educacio/iescaparrella';
    public const CDN    = 'cdn.reskyt.com';

    /** Files downloaded as attachments or images (by extension). */
    public const FILE_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'zip', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

    /** Image extensions (stored as images, re-encoded by Storage). */
    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    /** Segments of pages that are not imported: the blog (news), news overviews, test pages and the contact form. */
    public const SKIPPED_SEGMENTS = ['blog', 'noticies', 'entrada-de-contenido', 'apartat-1', 'apartat-2', 'apartat-3', 'apartat-4', 'prova-id', 'survey', 'formulari'];

    /**
     * The absolute, normalised address of a link (null: not a web address, or a fragment).
     */
    public static function normalize(string $href, string $base = self::BASE . self::PREFIX): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($href === '' || str_starts_with($href, '#') || preg_match('#^(mailto|tel|javascript|data):#i', $href) === 1) {
            return null;
        }

        if (str_starts_with($href, '//')) {
            $href = 'https:' . $href;
        } elseif (str_starts_with($href, '/')) {
            $href = self::BASE . $href;
        } elseif (preg_match('#^https?://#i', $href) !== 1) {
            $href = rtrim($base, '/') . '/' . $href;
        }

        $parts = parse_url($href);

        if (! is_array($parts) || ! isset($parts['host'])) {
            return null;
        }

        $host   = strtolower($parts['host']);
        $path   = $parts['path'] ?? '/';
        $reskyt = in_array($host, ['reskyt.com', 'www.reskyt.com'], true);

        // Typed links of the old site that Reskyt answers anyway: no language, `educacion`, and
        // "educació" badly encoded (`educacia`).
        if ($host === self::HOST || $host === 'iescaparrella.cat' || $reskyt) {
            $path = (string) preg_replace('#^/(?:ca/)?educaci[^/]*/iescaparrella(?=/|$)#', self::PREFIX, $path);
        }

        // The same site under other names (the footer links to reskyt.com, the sitemap has http://,
        // older files are linked on Reskyt's administration host).
        if ($host === 'iescaparrella.cat' || ($reskyt && str_starts_with($path, self::PREFIX))
            || ($host === 'administracion.reskyt.com' && str_starts_with($path, '/uploads/3939/'))) {
            $host = self::HOST;
        }

        $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';

        return 'https://' . $host . $path . $query;
    }

    public static function isSite(string $url): bool
    {
        return parse_url($url, PHP_URL_HOST) === self::HOST;
    }

    /**
     * The segments after the prefix (`['eso', '34746.html']`), or null for another address.
     *
     * @return list<string>|null
     */
    public static function segments(string $url): ?array
    {
        if (! self::isSite($url)) {
            return null;
        }

        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));

        if (! str_starts_with($path . '/', self::PREFIX . '/')) {
            return null;
        }

        $rest = trim(substr($path, strlen(self::PREFIX)), '/');

        return $rest === '' ? [] : explode('/', $rest);
    }

    /**
     * The key of a page (`34746`, `t-3747`), or null when the address is not a page.
     */
    public static function pageKey(string $url): ?string
    {
        $segments = self::segments($url);

        if ($segments === null || count($segments) < 2 || count($segments) > 3 || $segments[0] === 'blog') {
            return null;
        }

        $last = (string) end($segments);

        return preg_match('/^((?:[a-z]-)?\d+)(?:\.html)?$/', $last, $m) === 1 ? $m[1] : null;
    }

    /**
     * Whether a page is left out of the import (blog, news overviews, test pages, contact form).
     */
    public static function isSkippedPage(string $url): bool
    {
        return array_intersect(self::segments($url) ?? [], self::SKIPPED_SEGMENTS) !== [];
    }

    /**
     * Whether the address is the home page of the old site.
     */
    public static function isHome(string $url): bool
    {
        return self::segments($url) === [];
    }

    /**
     * The id of a post (`/blog/<slug>/<id>.html`), or null.
     */
    public static function postId(string $url): ?string
    {
        $segments = self::segments($url);

        if ($segments === null || count($segments) !== 3 || $segments[0] !== 'blog' || $segments[1] === 'section') {
            return null;
        }

        return preg_match('/^(\d+)\.html$/', $segments[2], $m) === 1 ? $m[1] : null;
    }

    /**
     * The id and slug of a blog section (`/blog/section/1052-87095/noticies.html`), or null.
     *
     * @return array{id: string, slug: string}|null
     */
    public static function blogSection(string $url): ?array
    {
        $segments = self::segments($url);

        if ($segments === null || count($segments) !== 4 || $segments[0] !== 'blog' || $segments[1] !== 'section') {
            return null;
        }

        if (preg_match('/^(\d+)-\d+$/', $segments[2], $id) !== 1 || preg_match('/^([a-z0-9-]+)\.html$/', $segments[3], $slug) !== 1) {
            return null;
        }

        return ['id' => $id[1], 'slug' => $slug[1]];
    }

    /**
     * Whether the address is a file to download (the CDN, or `/uploads/` of the site) by its extension.
     */
    public static function isFile(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($host !== self::CDN && ! ($host === self::HOST && str_starts_with($path, '/uploads/'))) {
            return false;
        }

        return in_array(self::extension($url), self::FILE_EXTENSIONS, true);
    }

    public static function isImage(string $url): bool
    {
        return in_array(self::extension($url), self::IMAGE_EXTENSIONS, true);
    }

    public static function extension(string $url): string
    {
        return strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
    }

    /**
     * The original of a CDN image: `…-496921-min.jpg` / `…-med.jpg` → `…-496921.jpg` (the
     * `-min-<date>` and `-med-<date>` forms too).
     */
    public static function original(string $url): string
    {
        if (parse_url($url, PHP_URL_HOST) !== self::CDN) {
            return $url;
        }

        return (string) preg_replace('/-(?:min|med)(-\d{6,})?(\.[A-Za-z0-9]+)$/', '$1$2', $url);
    }

    /**
     * The file name of an address, decoded (`Full de matrícula.pdf`).
     */
    public static function fileName(string $url): string
    {
        return rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
    }
}
