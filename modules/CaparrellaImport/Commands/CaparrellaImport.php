<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Shield\Entities\User;
use Modules\CaparrellaImport\Fetch\Dump;
use Modules\CaparrellaImport\Import\Importer;
use Modules\CaparrellaImport\Import\ImportOptions;
use Modules\Core\Commands\ModulesSync;
use RuntimeException;

/**
 * php spark caparrella:import [--since=<date>|--all] [--status=draft|published] [--user=<username|id>] [--dry-run] [--force]
 *
 * Creates the pages, posts, categories, files and menu of the old site from the Dump (development only, D-56-01).
 */
final class CaparrellaImport extends BaseCommand
{
    protected $group       = 'CaparrellaImport';
    protected $name        = 'caparrella:import';
    protected $description = 'Imports what caparrella:fetch downloaded into Pages, News, Files and Menus; asks the date of the oldest post and whether posts are drafts or published (development only).';
    protected $usage       = 'caparrella:import [--since=<date>|--all] [--status=draft|published] [--user=<username|id>] [--dry-run] [--force]';

    /**
     * @var array<string, string>
     */
    protected $options = [
        '--since'   => 'The oldest post to import (2026-09-01 or 1/9/26); asked when missing (default: the date of the fetch).',
        '--all'     => 'Import every fetched post.',
        '--status'  => 'draft or published: the status of new posts and gallery pages; asked when missing (default draft).',
        '--user'    => 'Author of the new content (username or id; default the first superadmin).',
        '--dry-run' => 'Show what would be created or updated; write nothing.',
        '--force'   => 'Rewrite every item, also those whose source did not change since the last import (edits made since are lost).',
    ];

    /** Tests only: the Dump folder. */
    public static ?string $testRoot = null;

    /**
     * @param array<int|string, string|null> $params
     *
     * @return int
     */
    public function run(array $params)
    {
        if (! CaparrellaFetch::allowed()) {
            return EXIT_ERROR;
        }

        self::waitWhenBusy();
        $dump = new Dump(self::$testRoot ?? WRITEPATH . 'import/caparrella');

        if (! $dump->exists()) {
            CLI::error(lang('CaparrellaImport.import.noDump', [$dump->root()]));

            return EXIT_ERROR;
        }

        $meta  = $dump->read('meta.json') ?? [];
        $since = Since::resolve($params, is_string($meta['since'] ?? null) ? $meta['since'] : Since::courseStart());

        if ($since === false) {
            CLI::error(lang('CaparrellaImport.cli.badDate'));

            return EXIT_USER_INPUT;
        }

        $status = ModulesSync::option($params, 'status');

        if (! is_string($status) || $status === '') {
            CLI::write(lang('CaparrellaImport.cli.statusHelp'));
            $status = CLI::prompt(lang('CaparrellaImport.cli.askStatus'), ImportOptions::STATUSES);
        }

        if (! in_array($status, ImportOptions::STATUSES, true)) {
            CLI::error(lang('CaparrellaImport.cli.badStatus'));

            return EXIT_USER_INPUT;
        }

        $user = self::user(ModulesSync::option($params, 'user'));

        if ($user === null) {
            CLI::error(lang('CaparrellaImport.cli.noUser'));

            return EXIT_USER_INPUT;
        }

        $dryRun  = ModulesSync::option($params, 'dry-run') !== null;
        $force   = ModulesSync::option($params, 'force') !== null;
        $options = new ImportOptions($since, $status, $user, $dryRun, $force);

        CLI::write(lang($dryRun ? 'CaparrellaImport.cli.dryRun' : 'CaparrellaImport.cli.importing', [$since ?? lang('CaparrellaImport.cli.allPosts'), lang('CaparrellaImport.status.' . $status), (string) $user->username]), 'yellow');

        try {
            $report = (new Importer($dump, $options, static function (string $line): void {
                CLI::write('  ' . $line);
            }))->run();
        } catch (RuntimeException $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        ksort($report['counts']);
        $rows = [];

        foreach ($report['counts'] as $what => $count) {
            $rows[] = [lang('CaparrellaImport.counts.' . $what), $count];
        }

        if ($rows !== []) {
            CLI::table($rows, [lang('CaparrellaImport.cli.what'), lang('CaparrellaImport.cli.count')]);
        }

        $problems = array_values(array_unique($report['problems']));

        foreach (array_slice($problems, 0, 40) as $problem) {
            CLI::write('  ! ' . $problem, 'yellow');
        }

        if (count($problems) > 40) {
            CLI::write(lang('CaparrellaImport.cli.moreProblems', [count($problems) - 40]), 'yellow');
        }

        if ($report['redirects'] !== null) {
            CLI::write(lang('CaparrellaImport.cli.redirects', [$report['redirects']]), 'green');
        }

        CLI::write(lang($dryRun ? 'CaparrellaImport.cli.dryRunDone' : 'CaparrellaImport.cli.done'), 'green');

        return EXIT_SUCCESS;
    }

    /**
     * On SQLite (the local copy) the import writes for minutes while the open back office also
     * writes (sessions, notifications): wait up to 15 s for a lock instead of failing with
     * "database is locked". Only this command's connection; the site's configuration is unchanged.
     */
    private static function waitWhenBusy(): void
    {
        $db = db_connect();
        $db->initialize();

        if ($db->connID instanceof \SQLite3) {
            $db->connID->busyTimeout(15000);
        }
    }

    /**
     * The author: a username or id, else the first superadmin.
     */
    private static function user(mixed $given): ?User
    {
        $provider = auth()->getProvider();

        if (is_string($given) && $given !== '') {
            $user = ctype_digit($given) ? $provider->findById((int) $given) : $provider->where('username', $given)->first();

            return $user instanceof User ? $user : null;
        }

        $row  = db_connect()->table('auth_groups_users')->select('user_id')->where('group', 'superadmin')->orderBy('user_id')->get()->getRowArray();
        $user = is_array($row) ? $provider->findById((int) $row['user_id']) : null;

        return $user instanceof User ? $user : null;
    }
}
