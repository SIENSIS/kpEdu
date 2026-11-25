<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;

/**
 * Reads the HTML of the old Reskyt site (D-56-01): the menu, the sitemap, the blog listings and
 * sections, a post and a page. Nothing here touches the network or the database.
 *
 * A page is a list of blocks in reading order:
 * - `text`: HTML (not yet sanitised: the import cleans it with HtmlSanitizer);
 * - `cards`: a heading and cards (title, link, image), Reskyt's tiles of links to other pages;
 * - `gallery`: a heading and the addresses of the original images.
 */
final class ReskytParser
{
    /** The site name used as the `<title>` of pages without one of their own. */
    public const SITE_NAME = 'IES Caparrella';

    private const BLOCK_TAGS = ['p', 'ul', 'ol', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'figure', 'pre', 'iframe', 'div', 'section', 'article', 'hr', 'img'];

    private const SKIPPED_TAGS = ['script', 'style', 'noscript', 'form', 'button', 'svg', 'hr', 'input', 'select', 'textarea'];

    private const SKIPPED_CLASSES = ['breadcrumb', 'arrow-next', 'media-left', 'list-icon'];

    /**
     * The main menu: top-level entries with their dropdown entries (`url` null for a group).
     *
     * @return list<array{label: string, url: string|null, children: list<array{label: string, url: string|null}>}>
     */
    public function menu(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $nav                = $xpath->query('//nav[contains(concat(" ", normalize-space(@class), " "), " navbar ")]')->item(0);

        if (! $nav instanceof DOMElement) {
            return [];
        }

        $items = [];

        foreach ($xpath->query('.//a[contains(concat(" ", normalize-space(@class), " "), " nav-link ")]', $nav) ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $children = [];

            if (str_contains($link->getAttribute('class'), 'dropdown-toggle') && $link->parentNode instanceof DOMNode) {
                foreach ($xpath->query('.//a[contains(concat(" ", normalize-space(@class), " "), " dropdown-item ")]', $link->parentNode) ?: [] as $child) {
                    if ($child instanceof DOMElement) {
                        $children[] = ['label' => self::text($child), 'url' => OldUrls::normalize($child->getAttribute('href'))];
                    }
                }
            }

            $label = self::text($link);

            if ($label !== '') {
                $items[] = ['label' => $label, 'url' => OldUrls::normalize($link->getAttribute('href')), 'children' => $children];
            }
        }

        return $items;
    }

    /**
     * The images of the header slider (`.slick-banner`, the largest of each `data-srcset`), in order.
     *
     * @return list<array{image: string, alt: string}>
     */
    public function banner(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $slider             = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " slick-banner ")]')->item(0);
        $slides             = [];

        foreach ($slider instanceof DOMNode ? ($xpath->query('.//img', $slider) ?: []) : [] as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $candidates = array_values(array_filter(array_map('trim', explode(',', $image->getAttribute('data-srcset') ?: $image->getAttribute('src')))));
            $last       = $candidates === [] ? '' : (string) end($candidates);
            $url        = OldUrls::normalize(trim(explode(' ', $last)[0]));

            if ($url !== null && OldUrls::isImage($url)) {
                $slides[OldUrls::original($url)] = ['image' => OldUrls::original($url), 'alt' => trim($image->getAttribute('alt'))];
            }
        }

        return array_values($slides);
    }

    /**
     * The columns of the footer (`.footer-widget`): the column title and its links; lines without
     * a link (the address) are kept with a null address.
     *
     * @return list<array{title: string, items: list<array{label: string, url: string|null}>}>
     */
    public function footer(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $this->prepare($document, $xpath);
        $columns = [];

        foreach ($xpath->query('//footer//*[contains(concat(" ", normalize-space(@class), " "), " footer-widget ")]') ?: [] as $widget) {
            $title = '';
            $items = [];

            foreach ($xpath->query('.//li', $widget) ?: [] as $li) {
                if (! $li instanceof DOMElement) {
                    continue;
                }

                $text = self::text($li);
                $link = $xpath->query('.//a[@href]', $li)->item(0);
                $href = $link instanceof DOMElement ? $link->getAttribute('href') : '';

                if (str_contains($li->getAttribute('class'), 'widget-title')) {
                    $title = $text;
                } elseif ($text !== '') {
                    $items[] = ['label' => $text, 'url' => in_array($href, ['', '#'], true) ? null : (str_starts_with($href, 'mailto:') ? $href : OldUrls::normalize($href))];
                }
            }

            if ($title !== '' && $items !== []) {
                $columns[] = ['title' => $title, 'items' => $items];
            } elseif ($items !== [] && $columns !== []) {
                // A block without a title continues the previous column (the legal notice under "Centre").
                $columns[count($columns) - 1]['items'] = array_merge($columns[count($columns) - 1]['items'], $items);
            }
        }

        return $columns;
    }

    /**
     * The social networks of the top bar (links with a Font Awesome icon to another site).
     *
     * @return list<array{label: string, url: string, icon: string}>
     */
    public function socialLinks(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $links              = [];

        foreach ($xpath->query('//nav[contains(@class, "menu-topbar")]//a[@href][.//i[contains(@class, "fa-")]]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $url  = OldUrls::normalize($link->getAttribute('href'));
            $host = (string) parse_url((string) $url, PHP_URL_HOST);

            if ($url === null || OldUrls::isSite($url)) {
                continue;
            }

            $icon = match (true) {
                str_contains($host, 'facebook')  => 'bi bi-facebook',
                str_contains($host, 'linkedin')  => 'bi bi-linkedin',
                str_contains($host, 'youtube')   => 'bi bi-youtube',
                str_contains($host, 'instagram') => 'bi bi-instagram',
                str_contains($host, 'google')    => 'bi bi-images',
                default                          => 'bi bi-link-45deg',
            };
            $label = match ($icon) {
                'bi bi-facebook'  => 'Facebook',
                'bi bi-linkedin'  => 'LinkedIn',
                'bi bi-youtube'   => 'YouTube',
                'bi bi-instagram' => 'Instagram',
                'bi bi-images'    => 'Google Drive',
                default           => self::text($link) !== '' ? self::text($link) : $host,
            };
            $links[$url] = ['label' => $label, 'url' => $url, 'icon' => $icon];
        }

        return array_values($links);
    }

    /**
     * The addresses of a sitemap.
     *
     * @return list<string>
     */
    public function sitemap(string $xml): array
    {
        preg_match_all('#<loc>\s*([^<]+?)\s*</loc>#i', $xml, $matches);
        $urls = [];

        foreach ($matches[1] as $loc) {
            $url = OldUrls::normalize($loc);

            if ($url !== null) {
                $urls[$url] = true;
            }
        }

        return array_keys($urls);
    }

    /**
     * The posts of a blog listing (the blog or one of its sections), in the order shown, and the
     * last page number of the listing.
     *
     * @return array{posts: list<array{url: string, date: string|null, title: string}>, lastPage: int}
     */
    public function listing(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $posts              = [];

        foreach ($xpath->query('//main//a[@href]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $url = OldUrls::normalize($link->getAttribute('href'));

            if ($url === null || OldUrls::postId($url) === null || (isset($posts[$url]) && $posts[$url]['title'] !== '')) {
                continue; // a card links the post twice (image and title): the second gives the title
            }

            $date = null;

            // The date is inside the card's link, or next to it in the card.
            for ($node = $link, $depth = 0; $node instanceof DOMElement && $depth < 4 && $date === null; $node = $node->parentNode, $depth++) {
                $time = $xpath->query('.//time | .//*[contains(@class, "news-published-at")]', $node)->item(0);
                $date = $time instanceof DOMNode ? self::date(self::text($time)) : null;
            }

            $title       = $xpath->query('.//*[contains(@class, "list-title")] | .//h2 | .//h3', $link)->item(0);
            $posts[$url] = ['url' => $url, 'date' => $date, 'title' => $title instanceof DOMNode ? self::text($title) : self::text($link)];
        }

        $last = 1;

        if (preg_match_all('#[?&]page=(\d+)#', $html, $pages) > 0) {
            $last = max(array_map('intval', $pages[1]));
        }

        return ['posts' => array_values($posts), 'lastPage' => $last];
    }

    /**
     * The blog sections linked from a page (the news overview links each with "Llegir més notícies sobre …").
     *
     * @return list<array{id: string, slug: string, url: string, name: string}>
     */
    public function blogSections(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $sections           = [];

        foreach ($xpath->query('//a[@href]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $url     = OldUrls::normalize($link->getAttribute('href'));
            $section = $url === null ? null : OldUrls::blogSection($url);

            if ($url === null || $section === null || isset($sections[$section['id']])) {
                continue;
            }

            $name = trim((string) preg_replace('/^.*\bsobre\s+/iu', '', self::text($link)));

            $sections[$section['id']] = $section + ['url' => strtok($url, '?') ?: $url, 'name' => $name !== '' ? $name : ucfirst(str_replace('-', ' ', $section['slug']))];
        }

        return array_values($sections);
    }

    /**
     * A post: title, subtitle, date (`Y-m-d`), body HTML and the original images of its gallery.
     *
     * @return array{title: string, subtitle: string, date: string|null, html: string, gallery: list<string>}
     */
    public function post(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $this->prepare($document, $xpath);

        $title = $xpath->query('//h1[contains(@class, "news-h1")]')->item(0);
        $sub   = $xpath->query('//h2[contains(@class, "news-h2")]')->item(0);
        $date  = $xpath->query('//*[contains(@class, "news-published-at")]')->item(0);
        $body  = $xpath->query('//div[contains(@class, "news-description")]')->item(0);

        $gallery = [];

        foreach ($xpath->query('//*[@id="galeria-fotos-noticies"]//a[@href] | //article//a[contains(@class, "thumb-link")]') ?: [] as $link) {
            if ($link instanceof DOMElement) {
                $url = OldUrls::normalize($link->getAttribute('href'));

                if ($url !== null && OldUrls::isImage($url)) {
                    $gallery[OldUrls::original($url)] = true;
                }
            }
        }

        return [
            'title'    => $title instanceof DOMNode ? self::text($title) : $this->title($xpath),
            'subtitle' => $sub instanceof DOMNode ? self::text($sub) : '',
            'date'     => $date instanceof DOMNode ? self::date(self::text($date)) : null,
            'html'     => $body instanceof DOMNode ? $this->inner($body) : '',
            'gallery'  => array_keys($gallery),
        ];
    }

    /**
     * A page: its own title ('' when Reskyt only gives the site name) and its blocks.
     *
     * @return array{title: string, blocks: list<array<string, mixed>>}
     */
    public function page(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $this->prepare($document, $xpath);

        $main  = $xpath->query('//main')->item(0) ?? $document->documentElement;
        $state = new PageBlocks();

        if ($main instanceof DOMNode) {
            $this->walk($main, $xpath, $state);
        }

        $title = $this->title($xpath);

        if ($title === '' && $state->pageTitle !== '') {
            $title = $state->pageTitle;
        }

        return ['title' => $title, 'blocks' => $state->finish()];
    }

    /**
     * Every link of the page's main content and menus (normalised), for the crawler.
     *
     * @return list<string>
     */
    public function links(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $links              = [];

        foreach ($xpath->query('//main//a[@href] | //nav//a[@href]') ?: [] as $link) {
            if ($link instanceof DOMElement) {
                $url = OldUrls::normalize($link->getAttribute('href'));

                if ($url !== null) {
                    $links[$url] = true;
                }
            }
        }

        return array_keys($links);
    }

    /**
     * The texts of the links of a page by address (the label of pages whose title is only the site name).
     *
     * @return array<string, string>
     */
    public function linkTexts(string $html): array
    {
        [$document, $xpath] = $this->load($html);
        $texts              = [];

        foreach ($xpath->query('//a[@href]') ?: [] as $link) {
            if ($link instanceof DOMElement) {
                $url  = OldUrls::normalize($link->getAttribute('href'));
                $text = self::text($link);

                if ($url !== null && $text !== '' && ! isset($texts[$url])) {
                    $texts[$url] = $text;
                }
            }
        }

        return $texts;
    }

    /**
     * `dd/mm/yyyy` → `yyyy-mm-dd`, or null.
     */
    public static function date(string $text): ?string
    {
        if (preg_match('#\b(\d{1,2})/(\d{1,2})/(\d{4})\b#', $text, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
    }

    /**
     * Decodes an address hidden by Cloudflare's e-mail protection (`data-cfemail`).
     */
    public static function cloudflareEmail(string $hex): string
    {
        if (preg_match('/^[0-9a-f]{4,}$/i', $hex) !== 1 || strlen($hex) % 2 !== 0) {
            return '';
        }

        $key   = hexdec(substr($hex, 0, 2));
        $email = '';

        for ($i = 2, $length = strlen($hex); $i < $length; $i += 2) {
            $email .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? '' : $email;
    }

    /**
     * @return array{0: DOMDocument, 1: DOMXPath}
     */
    private function load(string $html): array
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return [$document, new DOMXPath($document)];
    }

    /**
     * Lazy images get their real address (the original on the CDN); e-mail addresses hidden by
     * Cloudflare are decoded.
     */
    private function prepare(DOMDocument $document, DOMXPath $xpath): void
    {
        foreach ($xpath->query('//img') ?: [] as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $src = $image->getAttribute('src');

            if ($src === '' || str_starts_with($src, 'data:')) {
                $src = trim(explode(' ', trim($image->getAttribute('data-srcset') ?: $image->getAttribute('data-src')))[0]);
            }

            $url = OldUrls::normalize($src);
            $image->setAttribute('src', $url === null ? '' : OldUrls::original($url));
            $image->removeAttribute('data-srcset');
            $image->removeAttribute('data-src');
        }

        foreach ($xpath->query('//a[contains(@href, "/cdn-cgi/l/email-protection")]') ?: [] as $link) {
            if ($link instanceof DOMElement) {
                $email = self::cloudflareEmail((string) substr((string) strrchr($link->getAttribute('href'), '#'), 1));
                $link->setAttribute('href', $email === '' ? '#' : 'mailto:' . $email);
            }
        }

        foreach ($xpath->query('//*[@data-cfemail]') ?: [] as $span) {
            if ($span instanceof DOMElement) {
                $span->parentNode?->replaceChild($document->createTextNode(self::cloudflareEmail($span->getAttribute('data-cfemail'))), $span);
            }
        }
    }

    private function walk(DOMNode $node, DOMXPath $xpath, PageBlocks $state): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMText) {
                $text = trim((string) preg_replace('/\s+/u', ' ', $child->textContent));

                if ($text !== '') {
                    $state->text('<p>' . htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</p>');
                }

                continue;
            }

            if (! $child instanceof DOMElement || in_array($child->nodeName, self::SKIPPED_TAGS, true) || $this->hasClass($child, self::SKIPPED_CLASSES) || $child->getAttribute('id') === 'cartaId') {
                continue;
            }

            if ($this->hasClass($child, ['page-header'])) {
                $heading = self::text($child);

                if ($xpath->query('.//h1', $child)->length > 0 && $state->pageTitle === '') {
                    $state->pageTitle = $heading;
                } elseif ($heading !== '') {
                    $state->heading($heading);
                }

                continue;
            }

            if ($this->hasClass($child, ['gallery-popup', 'list-gallery']) || $child->getAttribute('id') === 'galeria-fotos-noticies') {
                $state->gallery($this->galleryImages($child, $xpath));

                continue;
            }

            if ($child->nodeName === 'iframe') {
                $url = OldUrls::normalize($child->getAttribute('src'));

                if ($url !== null) {
                    $state->embed($url, $child->getAttribute('title'));
                }

                continue;
            }

            // Lists of posts generated by Reskyt (the newest posts, or those of a blog section, as
            // tiles or as rows): a list of posts on the new site, with the posts it showed.
            if ($this->hasClass($child, ['blog-2', 'blog-1', 'blog-3'])
                || ($this->hasClass($child, ['cards']) && $xpath->query('.//*[contains(@class, "blog-2") or contains(@class, "blog-1") or contains(@class, "blog-3")] | .//*[contains(@class, "list-row")]//a[contains(@href, "/blog/")]', $child)->length > 0)) {
                $posts = [];

                foreach ($xpath->query('.//a[@href]', $child) ?: [] as $link) {
                    $url = $link instanceof DOMElement ? OldUrls::normalize($link->getAttribute('href')) : null;

                    if ($url !== null && OldUrls::postId($url) !== null) {
                        $posts[$url] = true;
                    }
                }

                $state->news(array_keys($posts));

                continue;
            }

            if ($this->hasClass($child, ['cards']) && $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " card ")]', $child)->length > 0) {
                $this->tiles($this->cards($child, $xpath), $state);

                continue;
            }

            if ($this->hasClass($child, ['card-description', 'list-top-description'])) {
                $state->text($this->inner($child));

                continue;
            }

            if ($this->hasClass($child, ['list-row'])) {
                $state->text($this->row($child, $xpath));

                continue;
            }

            if (in_array($child->nodeName, ['div', 'section', 'article', 'span', 'main', 'header', 'aside', 'figcaption'], true)) {
                if (! $this->hasBlocks($child) && trim($child->textContent) !== '' && $child->nodeName !== 'span') {
                    $state->text('<p>' . $this->inner($child) . '</p>');
                } else {
                    $this->walk($child, $xpath, $state);
                }

                continue;
            }

            if (in_array($child->nodeName, self::BLOCK_TAGS, true) || $child->nodeName === 'a') {
                $html = (string) $child->ownerDocument?->saveHTML($child);
                $state->text($child->nodeName === 'a' ? '<p>' . $html . '</p>' : $html);
            }
        }
    }

    /**
     * The tiles of a `.cards` row, in order: tiles with a title or an image that link somewhere
     * become cards (consecutive ones one block; banners without a title keep the image's width so
     * the import can tell big banners from small logos); tiles of text become text (an embedded
     * frame inside one becomes an embed block); an image without a link becomes an image.
     *
     * @param list<array{title: string, url: string|null, image: string|null, width: int|null, text: string, html: string, iframe: string|null}> $cards
     */
    private function tiles(array $cards, PageBlocks $state): void
    {
        $group = [];

        foreach ($cards as $card) {
            if ($card['url'] !== null && $card['iframe'] === null && ($card['title'] !== '' || ($card['image'] !== null && $card['html'] === ''))) {
                $group[] = array_diff_key($card, ['html' => true, 'iframe' => true]);

                continue;
            }

            $this->flushTiles($group, $state);

            if ($card['iframe'] !== null) {
                $state->embed($card['iframe'], $card['title']);
            } elseif ($card['html'] !== '' || $card['title'] !== '') {
                $title = $card['title'] === '' ? '' : '<h3>' . htmlspecialchars($card['title'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</h3>';
                $html  = $title . $card['html'];

                // A text tile that links to a page: its first heading becomes the link.
                if ($card['url'] !== null) {
                    $href = htmlspecialchars($card['url'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $html = (string) preg_replace_callback('#(<h[1-6]\b[^>]*>)(.*?)(</h[1-6]>)#is', static fn (array $m): string => $m[1] . '<a href="' . $href . '">' . $m[2] . '</a>' . $m[3], $html, 1);
                }

                $state->text(($card['image'] !== null ? '<p><img src="' . htmlspecialchars($card['image'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt=""></p>' : '') . $html);
            } elseif ($card['image'] !== null) {
                $state->text('<p><img src="' . htmlspecialchars($card['image'], ENT_QUOTES | ENT_HTML5, 'UTF-8') . '" alt=""></p>');
            }
        }

        $this->flushTiles($group, $state);
    }

    /**
     * Writes the cards gathered so far as one block.
     *
     * @param list<array<string, mixed>> $group
     */
    private function flushTiles(array &$group, PageBlocks $state): void
    {
        if ($group !== []) {
            $state->cards($group);
            $group = [];
        }
    }

    /**
     * @return list<array{title: string, url: string|null, image: string|null, width: int|null, text: string, html: string, iframe: string|null}>
     */
    private function cards(DOMElement $element, DOMXPath $xpath): array
    {
        $cards = [];

        foreach ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " card ")]', $element) ?: [] as $card) {
            $title  = $xpath->query('.//*[contains(@class, "card-title")]', $card)->item(0);
            $image  = $xpath->query('.//img[@src]', $card)->item(0);
            $text   = $xpath->query('.//*[contains(@class, "card-description")]', $card)->item(0);
            $iframe = $xpath->query('.//iframe[@src]', $card)->item(0);
            $url    = null;

            foreach ($xpath->query('.//a[@href]', $card) ?: [] as $link) {
                if ($link instanceof DOMElement && ($url = OldUrls::normalize($link->getAttribute('href'))) !== null) {
                    break;
                }
            }

            // Reskyt's banners and logos: the image is the background of a lazy box.
            $src   = $image instanceof DOMElement && $image->getAttribute('src') !== '' ? $image->getAttribute('src') : null;
            $width = null;
            $box   = $xpath->query('.//*[contains(@style, "background-image")]', $card)->item(0);

            if ($box instanceof DOMElement) {
                $style = $box->getAttribute('style');

                if ($src === null && preg_match('/background-image:\s*url\(\s*[\'"]?([^\'")]+)/i', $style, $m) === 1) {
                    $normal = OldUrls::normalize($m[1]);
                    $src    = $normal === null ? null : OldUrls::original($normal);
                }

                $width = preg_match('/max-width:\s*(\d+)px/i', $style, $w) === 1 ? (int) $w[1] : null;
            }

            $html = '';

            if ($text instanceof DOMElement && $iframe === null && trim($text->textContent) !== '') {
                $html = $this->hasBlocks($text) ? $this->inner($text) : '<p>' . $this->inner($text) . '</p>';
            }

            $cards[] = [
                'title'  => $title instanceof DOMNode ? self::text($title) : '',
                'url'    => $url,
                'image'  => $src,
                'width'  => $width,
                'text'   => $text instanceof DOMNode ? self::text($text) : '',
                'html'   => $html,
                'iframe' => $iframe instanceof DOMElement ? OldUrls::normalize($iframe->getAttribute('src')) : null,
            ];
        }

        return $cards;
    }

    /**
     * @return list<string>
     */
    private function galleryImages(DOMElement $element, DOMXPath $xpath): array
    {
        $images = [];

        foreach ($xpath->query('.//a[@href] | .//img[@src]', $element) ?: [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $url = OldUrls::normalize($node->getAttribute($node->nodeName === 'a' ? 'href' : 'src'));

            if ($url !== null && OldUrls::isImage($url)) {
                $images[OldUrls::original($url)] = true;
            }
        }

        return array_keys($images);
    }

    /**
     * A row of a Reskyt list: its title (a link when the row links to a page or a file) and its description.
     */
    private function row(DOMElement $row, DOMXPath $xpath): string
    {
        $title = $xpath->query('.//*[contains(@class, "list-title")]', $row)->item(0);
        $text  = $title instanceof DOMNode ? htmlspecialchars(self::text($title), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        $link  = $xpath->query('.//*[contains(@class, "list-row-body")]//a[@href] | .//a[@href]', $row)->item(0);
        $href  = $link instanceof DOMElement ? OldUrls::normalize($link->getAttribute('href')) : null;
        $title       = $href !== null ? '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">' . $text . '</a>' : $text;
        $description = $xpath->query('.//*[contains(@class, "descripcion-article")]', $row)->item(0);

        // A row with only a title (a document or a link) is an item of a list; PageBlocks joins
        // consecutive items into one list.
        if (! $description instanceof DOMElement || trim($description->textContent) === '') {
            return $text === '' ? '' : '<ul><li>' . $title . '</li></ul>';
        }

        $html = $text !== '' ? '<h3>' . $title . '</h3>' : '';

        return $html . ($this->hasBlocks($description) ? $this->inner($description) : '<p>' . $this->inner($description) . '</p>');
    }

    private function title(DOMXPath $xpath): string
    {
        $title = $xpath->query('//title')->item(0);
        $text  = $title instanceof DOMNode ? self::text($title) : '';

        return $text === self::SITE_NAME ? '' : $text;
    }

    private function inner(DOMNode $node): string
    {
        $html = '';

        foreach ($node->childNodes as $child) {
            $html .= (string) $node->ownerDocument?->saveHTML($child);
        }

        return trim($html);
    }

    private function hasBlocks(DOMElement $element): bool
    {
        foreach ($element->getElementsByTagName('*') as $descendant) {
            if (in_array($descendant->nodeName, self::BLOCK_TAGS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $classes
     */
    private function hasClass(DOMElement $element, array $classes): bool
    {
        $own = preg_split('/\s+/', trim($element->getAttribute('class'))) ?: [];

        return array_intersect($own, $classes) !== [];
    }

    private static function text(DOMNode $node): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{a0}", ' ', $node->textContent)));
    }
}
