<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

/**
 * The blocks of a page while ReskytParser reads it: consecutive text joins one `text` block; a
 * heading right before cards or a gallery becomes that block's heading, else an `<h2>` of the text.
 */
final class PageBlocks
{
    /** The page's own `<h1>` (Reskyt list pages), used when `<title>` is only the site name. */
    public string $pageTitle = '';

    /** @var list<array<string, mixed>> */
    private array $blocks = [];

    private string $text = '';

    private ?string $heading = null;

    public function heading(string $heading): void
    {
        $this->flushHeading();
        $this->heading = $heading;
    }

    public function text(string $html): void
    {
        if (trim(strip_tags($html, '<img><iframe>')) === '') {
            return;
        }

        $this->flushHeading();

        // Consecutive list items of rows: one list.
        if (str_starts_with($html, '<ul><li>') && str_ends_with($this->text, "</li></ul>\n")) {
            $this->text = substr($this->text, 0, -strlen("</ul>\n")) . substr($html, strlen('<ul>')) . "\n";

            return;
        }

        $this->text .= $html . "\n";
    }

    /**
     * @param list<array{title: string, url: string|null, image: string|null, text: string}> $cards
     */
    public function cards(array $cards): void
    {
        if ($cards === []) {
            return;
        }

        $this->flushText();
        $this->blocks[] = ['type' => 'cards', 'heading' => $this->takeHeading(), 'cards' => $cards];
    }

    /**
     * @param list<string> $images
     */
    public function gallery(array $images): void
    {
        if ($images === []) {
            return;
        }

        $this->flushText();
        $this->blocks[] = ['type' => 'gallery', 'heading' => $this->takeHeading(), 'images' => $images];
    }

    /**
     * The newest posts of the blog (Reskyt generates the list): the import shows the News list there.
     */
    /**
     * @param list<string> $posts the posts the list showed (their category filters the new list)
     */
    public function news(array $posts = []): void
    {
        $this->flushText();
        $this->blocks[] = ['type' => 'news', 'heading' => $this->takeHeading(), 'posts' => $posts];
    }

    /**
     * An embedded page (a frame of another site).
     */
    public function embed(string $url, string $title = ''): void
    {
        $this->flushText();
        $this->blocks[] = ['type' => 'embed', 'heading' => $this->takeHeading(), 'url' => $url, 'title' => $title];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function finish(): array
    {
        $this->flushHeading();
        $this->flushText();

        return $this->blocks;
    }

    private function flushHeading(): void
    {
        if ($this->heading !== null) {
            $this->text .= '<h2>' . htmlspecialchars($this->heading, ENT_QUOTES | ENT_HTML5, 'UTF-8') . "</h2>\n";
            $this->heading = null;
        }
    }

    private function takeHeading(): string
    {
        $heading       = $this->heading ?? '';
        $this->heading = null;

        return $heading;
    }

    private function flushText(): void
    {
        if (trim($this->text) !== '') {
            $this->blocks[] = ['type' => 'text', 'html' => trim($this->text)];
        }

        $this->text = '';
    }
}
