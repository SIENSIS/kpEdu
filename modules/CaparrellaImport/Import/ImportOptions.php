<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Import;

use CodeIgniter\Shield\Entities\User;
use InvalidArgumentException;

/**
 * What `caparrella:import` was asked for: the oldest post, the status of the posts (and of the
 * gallery pages: photos of students), the author, a dry run, and whether to overwrite items whose
 * source has not changed since the last import.
 */
final class ImportOptions
{
    public const STATUSES = ['draft', 'published'];

    /**
     * @param string|null $since `Y-m-d`; null: every fetched post
     */
    public function __construct(
        public readonly ?string $since,
        public readonly string $status,
        public readonly User $user,
        public readonly bool $dryRun = false,
        public readonly bool $force = false,
    ) {
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Unknown status: ' . $status);
        }

        if ($since !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) !== 1) {
            throw new InvalidArgumentException('Invalid date: ' . $since);
        }
    }
}
