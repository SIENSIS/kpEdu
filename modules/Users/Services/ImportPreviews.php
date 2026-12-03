<?php

declare(strict_types=1);

namespace Modules\Users\Services;

/**
 * Previews of the CSV import waiting for the administrator's confirmation (D-63-01): one private
 * file per preview in `writable/users-import/` (random name, `0600`), holding the checked rows of
 * one user (hashes, never plain passwords). Read only by the same user within an hour; deleted
 * when imported, when another file is uploaded or once expired.
 */
final class ImportPreviews
{
    public const TTL = HOUR;

    private const NAME = '/^[a-f0-9]{32}\.json$/';

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return string the preview's name
     */
    public static function save(array $rows, int $userId): string
    {
        $folder = self::folder();

        if (! is_dir($folder)) {
            mkdir($folder, 0o700, true);
        }

        $name = bin2hex(random_bytes(16)) . '.json';
        file_put_contents($folder . $name, json_encode(['user' => $userId, 'time' => time(), 'rows' => $rows], JSON_THROW_ON_ERROR), LOCK_EX);
        @chmod($folder . $name, 0o600);

        return $name;
    }

    /**
     * @return list<array<string, mixed>>|null null: unknown, expired or another user's
     */
    public static function load(mixed $name, int $userId): ?array
    {
        if (! is_string($name) || preg_match(self::NAME, $name) !== 1 || ! is_file(self::folder() . $name)) {
            return null;
        }

        $data = json_decode((string) file_get_contents(self::folder() . $name), true);

        if (! is_array($data) || (int) ($data['user'] ?? 0) !== $userId || time() - (int) ($data['time'] ?? 0) > self::TTL || ! is_array($data['rows'] ?? null)) {
            return null;
        }

        return array_values($data['rows']);
    }

    public static function delete(mixed $name): void
    {
        if (is_string($name) && preg_match(self::NAME, $name) === 1) {
            @unlink(self::folder() . $name);
        }
    }

    /**
     * Deletes every preview older than the TTL.
     */
    public static function purge(): void
    {
        foreach (glob(self::folder() . '*.json') ?: [] as $file) {
            if (filemtime($file) < time() - self::TTL) {
                @unlink($file);
            }
        }
    }

    private static function folder(): string
    {
        return WRITEPATH . 'users-import' . DIRECTORY_SEPARATOR;
    }
}
