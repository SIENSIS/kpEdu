<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Fetch;

use RuntimeException;

/**
 * The folder `caparrella:fetch` writes and `caparrella:import` reads (default
 * `writable/import/caparrella/`, never served by the web server):
 *
 * - `meta.json` (when and from which date), `menu.json`, `sections.json` (blog sections);
 * - `pages/<key>.json`, `news/<id>.json` (what ReskytParser read, plus the address and order);
 * - `files/<sha1 of the address>.<ext>` and `files.json` (address → file and original name);
 * - `failed.json` (addresses that could not be read, with the reason).
 */
final class Dump
{
    public function __construct(private readonly string $root = WRITEPATH . 'import/caparrella')
    {
    }

    public function root(): string
    {
        return $this->root;
    }

    public function exists(): bool
    {
        return is_file($this->root . '/meta.json');
    }

    /**
     * @return array<string, mixed>|list<mixed>|null
     */
    public function read(string $name): ?array
    {
        $file = $this->root . '/' . $name;

        if (! is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<mixed> $data
     */
    public function write(string $name, array $data): void
    {
        $file = $this->root . '/' . $name;
        $this->ensureDirectory(dirname($file));

        if (file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Cannot write ' . $file);
        }
    }

    public function has(string $name): bool
    {
        return is_file($this->root . '/' . $name);
    }

    /**
     * Every JSON file of a folder (`pages`, `news`), by name without `.json`.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(string $folder): array
    {
        $items = [];

        foreach (glob($this->root . '/' . $folder . '/*.json') ?: [] as $file) {
            $data = json_decode((string) file_get_contents($file), true);

            if (is_array($data)) {
                $items[basename($file, '.json')] = $data;
            }
        }

        ksort($items, SORT_NATURAL);

        return $items;
    }

    /**
     * The local copy of a downloaded file, or null.
     */
    public function file(string $url): ?string
    {
        $entry = $this->files()[$url] ?? null;
        $path  = is_array($entry) ? $this->root . '/files/' . $entry['file'] : null;

        return $path !== null && is_file($path) ? $path : null;
    }

    /**
     * The original name of a downloaded file.
     */
    public function fileName(string $url): string
    {
        $entry = $this->files()[$url] ?? null;

        return is_array($entry) ? (string) $entry['name'] : OldUrls::fileName($url);
    }

    public function saveFile(string $url, string $contents): void
    {
        $extension = OldUrls::extension($url);
        $name      = sha1($url) . ($extension !== '' ? '.' . $extension : '');
        $this->ensureDirectory($this->root . '/files');

        if (file_put_contents($this->root . '/files/' . $name, $contents) === false) {
            throw new RuntimeException('Cannot write the file of ' . $url);
        }

        $files       = $this->files();
        $files[$url] = ['file' => $name, 'name' => OldUrls::fileName($url), 'size' => strlen($contents)];
        $this->write('files.json', $files);
        $this->files = $files;
    }

    /** @var array<string, array{file: string, name: string, size: int}>|null */
    private ?array $files = null;

    /**
     * @return array<string, array{file: string, name: string, size: int}>
     */
    public function files(): array
    {
        if ($this->files === null) {
            /** @var array<string, array{file: string, name: string, size: int}> $files */
            $files       = $this->read('files.json') ?? [];
            $this->files = $files;
        }

        return $this->files;
    }

    private function ensureDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('Cannot create ' . $directory);
        }
    }
}
