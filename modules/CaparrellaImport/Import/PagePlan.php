<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Import;

use Modules\CaparrellaImport\Fetch\OldUrls;

/**
 * The tree of the imported pages, computed from the Dump without touching the database (D-56-01):
 *
 * - a page `<s1>/<s2>/<id>` hangs from the only page `<s1>/<id>`; a page `<s1>/<id>` that shares
 *   `<s1>` with other pages is the parent of the others when the menu links it, otherwise they all
 *   hang from a new group page named after `<s1>` (the galleries, `galeria/…`);
 * - each dropdown of the old menu (Centre, Secretaria…, links to `#`) becomes a group page, parent
 *   of the pages of the dropdown that have no parent yet;
 * - order: the menu's order, then the order of the links in the parent page, then the old id;
 * - a page with children uses the theme's `sidebar` template (its subpages beside it).
 *
 * Every node is keyed by its source: the old address of a page, `menu:<label>` or `segment:<s1>`.
 */
final class PagePlan
{
    /**
     * @param array<string, array<string, mixed>> $pages the Dump's `pages/*.json` by key
     * @param list<array<string, mixed>>          $menu  the Dump's `menu.json`
     *
     * @return list<array{source: string, kind: string, key: string|null, title: string, parent: string|null, position: int, template: string}>
     *                                                                                                                                         parents before children
     */
    public static function build(array $pages, array $menu): array
    {
        $byUrl    = [];
        $segments = [];

        foreach ($pages as $page) {
            $url         = (string) $page['url'];
            $byUrl[$url] = $page;
            $segments[$url] = array_values((array) ($page['segments'] ?? OldUrls::segments($url) ?? []));
        }

        // Menu: order of every linked page, the label, and its dropdown.
        $menuOrder = [];
        $menuGroup = [];
        $menuLabel = [];
        $nodes     = [];
        $order     = 0;

        foreach ($menu as $item) {
            $order += 10;
            $url = is_string($item['url'] ?? null) ? $item['url'] : null;

            if ($url === null && ($item['children'] ?? []) !== []) {
                $source         = 'menu:' . $item['label'];
                $nodes[$source] = ['source' => $source, 'kind' => 'group', 'key' => null, 'title' => (string) $item['label'], 'parent' => null, 'position' => $order, 'template' => 'sidebar'];
            } elseif ($url !== null && isset($byUrl[$url])) {
                $menuOrder[$url] ??= $order;
                $menuLabel[$url] ??= (string) $item['label'];
            }

            $childOrder = 0;

            foreach ((array) ($item['children'] ?? []) as $child) {
                $childOrder += 10;
                $childUrl = is_string($child['url'] ?? null) ? $child['url'] : null;

                if ($childUrl !== null && isset($byUrl[$childUrl])) {
                    $menuOrder[$childUrl] ??= $childOrder;
                    $menuLabel[$childUrl] ??= (string) $child['label'];

                    if ($url === null) {
                        $menuGroup[$childUrl] ??= 'menu:' . $item['label'];
                    }
                }
            }
        }

        // Pages `<s1>/<id>` by first segment.
        $heads = [];

        foreach ($segments as $url => $parts) {
            if (count($parts) === 2) {
                $heads[$parts[0]][] = $url;
            }
        }

        $parent = [];

        foreach ($segments as $url => $parts) {
            $first = $parts[0] ?? '';
            $same  = $heads[$first] ?? [];

            if (count($parts) === 3) {
                $parent[$url] = count($same) === 1 ? $same[0] : (self::menuHead($same, $menuOrder) ?? self::segmentGroup($first, $nodes));
            } elseif (count($same) > 1) {
                $head         = self::menuHead($same, $menuOrder);
                $parent[$url] = $head === $url ? null : ($head ?? self::segmentGroup($first, $nodes));
            } else {
                $parent[$url] = null;
            }

            if ($parent[$url] === null && isset($menuGroup[$url])) {
                $parent[$url] = $menuGroup[$url];
            }
        }

        // Positions: menu order, then the order of the links in the parent page, then the old id.
        $children = [];

        foreach ($parent as $url => $of) {
            $children[$of ?? ''][] = $url;
        }

        foreach ($byUrl as $url => $page) {
            $of       = $parent[$url];
            $links    = $of !== null && isset($byUrl[$of]) ? array_values((array) ($byUrl[$of]['links'] ?? [])) : [];
            $index    = array_search($url, $links, true);
            $position = $menuOrder[$url] ?? ($index !== false ? 1000 + (int) $index * 10 : 100000 + (int) preg_replace('/\D/', '', (string) $page['key']));

            $nodes[$url] = [
                'source'   => $url,
                'kind'     => 'page',
                'key'      => (string) $page['key'],
                'title'    => self::title($page, $menuLabel[$url] ?? ''),
                'parent'   => $of,
                'position' => $position,
                'template' => isset($children[$url]) ? 'sidebar' : 'default',
            ];
        }

        // Positions 10, 20… among siblings; parents before children.
        $siblings = [];

        foreach ($nodes as $source => $node) {
            $siblings[$node['parent'] ?? ''][] = $source;
        }

        foreach ($siblings as $list) {
            usort($list, static fn (string $a, string $b): int => [$nodes[$a]['position'], $a] <=> [$nodes[$b]['position'], $b]);

            foreach ($list as $i => $source) {
                $nodes[$source]['position'] = ($i + 1) * 10;
            }
        }

        $ordered = [];
        $visit   = static function (string $parent) use (&$visit, &$ordered, $siblings, $nodes): void {
            $list = $siblings[$parent] ?? [];
            usort($list, static fn (string $a, string $b): int => $nodes[$a]['position'] <=> $nodes[$b]['position']);

            foreach ($list as $source) {
                $ordered[] = $nodes[$source];
                $visit($source);
            }
        };
        $visit('');

        return $ordered;
    }

    /**
     * The title of an imported page: its own, else the text of a link to it, else its menu label,
     * else its first segment.
     *
     * @param array<string, mixed> $page
     */
    public static function title(array $page, string $menuLabel = ''): string
    {
        foreach ([$page['title'] ?? '', $menuLabel, $page['label'] ?? ''] as $title) {
            if (is_string($title) && trim($title) !== '') {
                return mb_substr(trim($title), 0, 190);
            }
        }

        return self::humanize((string) ((array) ($page['segments'] ?? ['pagina']))[0]);
    }

    public static function humanize(string $segment): string
    {
        return ucfirst(str_replace('-', ' ', $segment));
    }

    /**
     * The page of a group that the menu links (null when none does).
     *
     * @param list<string>       $urls
     * @param array<string, int> $menuOrder
     */
    private static function menuHead(array $urls, array $menuOrder): ?string
    {
        foreach ($urls as $url) {
            if (isset($menuOrder[$url])) {
                return $url;
            }
        }

        return null;
    }

    /**
     * The group page of a first segment, created on first use.
     *
     * @param array<string, array<string, mixed>> $nodes
     */
    private static function segmentGroup(string $segment, array &$nodes): string
    {
        $source = 'segment:' . $segment;

        $nodes[$source] ??= ['source' => $source, 'kind' => 'group', 'key' => null, 'title' => self::humanize($segment), 'parent' => null, 'position' => 50000, 'template' => 'sidebar'];

        return $source;
    }
}
