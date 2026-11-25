<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Import;

use Closure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Modules\CaparrellaImport\Fetch\OldUrls;

/**
 * Rewrites the links and images of an imported HTML fragment (before HtmlSanitizer cleans it):
 * every address is normalised and given to the resolver, which returns the new address (a path of
 * the new site, `/…`, so the content works on any host after a backup is restored, D-56-01) or
 * null. An image without a new address is removed (the new site only shows its own images); a
 * link without one keeps its absolute address and is reported.
 */
final class LinkRewriter
{
    /** @var list<string> old addresses of the site that had no new address */
    public array $unresolved = [];

    /**
     * @param Closure(string, string): ?string $resolver (old absolute address, `link`|`image`) → new address or null
     */
    public function __construct(private readonly Closure $resolver)
    {
    }

    public function rewrite(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="caparrella-root">' . $html . '</div>', LIBXML_NONET | LIBXML_COMPACT | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);

        foreach (iterator_to_array($xpath->query('//img') ?: []) as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }

            $url = OldUrls::normalize($image->getAttribute('src'));
            $new = $url === null ? null : ($this->resolver)(OldUrls::original($url), 'image');

            if ($new === null) {
                $image->parentNode?->removeChild($image);

                continue;
            }

            $image->setAttribute('src', $new);
        }

        foreach ($xpath->query('//a[@href]') ?: [] as $link) {
            if (! $link instanceof DOMElement) {
                continue;
            }

            $href = $link->getAttribute('href');

            if (preg_match('#^(mailto|tel):#i', $href) === 1) {
                continue;
            }

            $url = OldUrls::normalize($href);

            if ($url === null) {
                $link->removeAttribute('href');

                continue;
            }

            $new = ($this->resolver)($url, 'link');

            if ($new === null && (OldUrls::isSite($url) || OldUrls::isFile($url))) {
                $this->unresolved[] = $url;
            }

            $link->setAttribute('href', $new ?? $url);
        }

        $root = $document->getElementById('caparrella-root');
        $out  = '';

        foreach ($root === null ? [] : $root->childNodes as $child) {
            $out .= (string) $document->saveHTML($child);
        }

        return trim($out);
    }
}
