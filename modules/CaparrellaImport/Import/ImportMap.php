<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Import;

use CodeIgniter\I18n\Time;

/**
 * The table `caparrella_import_map`: what was created for each address of the old site, so that
 * running the import again updates instead of duplicating (D-56-01).
 */
final class ImportMap
{
    public const TABLE = 'caparrella_import_map';

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $kind, string $source): ?array
    {
        $row = db_connect()->table(self::TABLE)->where('kind', $kind)->where('source', $source)->get()->getRowArray();

        return is_array($row) ? $row : null;
    }

    /**
     * @param array{target_id?: int|null, target_key?: string|null, new_url?: string|null, checksum?: string|null} $values
     */
    public function save(string $kind, string $source, array $values): void
    {
        $db  = db_connect();
        $now = Time::now()->toDateTimeString();

        if ($this->find($kind, $source) === null) {
            $db->table(self::TABLE)->insert($values + ['kind' => $kind, 'source' => $source, 'created_at' => $now, 'updated_at' => $now]);

            return;
        }

        $db->table(self::TABLE)->where('kind', $kind)->where('source', $source)->update($values + ['updated_at' => $now]);
    }

    /**
     * The row of a page by its old key when its address changed (one page, several old paths),
     * moved to the new address; null when no page with that key was imported.
     *
     * @param callable(string): ?string $keyOf old address → page key
     *
     * @return array<string, mixed>|null
     */
    public function moveByKey(string $kind, string $source, string $key, callable $keyOf): ?array
    {
        foreach ($this->all($kind) as $old => $row) {
            if ($old !== $source && $keyOf($old) === $key) {
                db_connect()->table(self::TABLE)->where('id', (int) $row['id'])->update(['source' => $source]);

                return $this->find($kind, $source);
            }
        }

        return null;
    }

    /**
     * Every row of a kind, by source.
     *
     * @return array<string, array<string, mixed>>
     */
    public function all(string $kind): array
    {
        $rows = db_connect()->table(self::TABLE)->where('kind', $kind)->orderBy('id')->get()->getResultArray();
        $all  = [];

        foreach ($rows as $row) {
            $all[(string) $row['source']] = $row;
        }

        return $all;
    }
}
