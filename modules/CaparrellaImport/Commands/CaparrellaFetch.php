<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Modules\CaparrellaImport\Fetch\Dump;
use Modules\CaparrellaImport\Fetch\Fetcher;
use Modules\CaparrellaImport\Fetch\FetchFailed;
use Modules\CaparrellaImport\Fetch\OutboundSiteClient;
use Modules\CaparrellaImport\Fetch\SiteClient;
use Modules\Core\Commands\ModulesSync;
use Modules\Core\Registry\ModuleState;

/**
 * php spark caparrella:fetch [--since=<date>|--all] [--refresh] [--pause=<ms>]
 *
 * Downloads the old site into writable/import/caparrella/ (development only, D-56-01).
 */
final class CaparrellaFetch extends BaseCommand
{
    protected $group       = 'CaparrellaImport';
    protected $name        = 'caparrella:fetch';
    protected $description = 'Downloads the pages, the posts from a date, their images and attachments of the old site www.iescaparrella.cat into writable/import/caparrella/ (development only).';
    protected $usage       = 'caparrella:fetch [--since=<date>|--all] [--refresh] [--pause=<ms>]';

    /**
     * @var array<string, string>
     */
    protected $options = [
        '--since'   => 'The oldest post to download (2026-09-01 or 1/9/26); asked when missing (default: the start of the school year).',
        '--all'     => 'Download every post.',
        '--refresh' => 'Read again the pages and posts already downloaded (files are never downloaded twice).',
        '--pause'   => 'Milliseconds between two requests (default 1000).',
    ];

    /** Tests only: the environment (the suite runs in `testing`). */
    public static ?string $testEnvironment = null;

    /** Tests only: the client instead of the network. */
    public static ?SiteClient $testClient = null;

    /** Tests only: the Dump folder. */
    public static ?string $testRoot = null;

    /**
     * @param array<int|string, string|null> $params
     *
     * @return int
     */
    public function run(array $params)
    {
        if (! self::allowed()) {
            return EXIT_ERROR;
        }

        $since = Since::resolve($params, Since::courseStart());

        if ($since === false) {
            CLI::error(lang('CaparrellaImport.cli.badDate'));

            return EXIT_USER_INPUT;
        }

        $refresh = ModulesSync::option($params, 'refresh') !== null;
        $pause   = ModulesSync::option($params, 'pause');
        $pause   = is_string($pause) && ctype_digit($pause) ? (int) $pause : 1000;
        $dump    = new Dump(self::$testRoot ?? WRITEPATH . 'import/caparrella');

        CLI::write(lang('CaparrellaImport.cli.fetching', [$since ?? lang('CaparrellaImport.cli.allPosts'), $dump->root()]), 'yellow');

        $fetcher = new Fetcher(self::$testClient ?? new OutboundSiteClient(max(0, $pause)), $dump, log: static function (string $line): void {
            CLI::write('  ' . $line);
        });

        try {
            $report = $fetcher->run($since, $refresh);
        } catch (FetchFailed $e) {
            CLI::error($e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write(lang('CaparrellaImport.cli.fetched', [$report['pages'], $report['posts'], $report['sections'], $report['files'], $report['newFiles']]), 'green');

        if ($report['failed'] > 0) {
            CLI::write(lang('CaparrellaImport.cli.fetchFailed', [$report['failed'], $dump->root() . '/failed.json']), 'yellow');
        }

        CLI::write(lang('CaparrellaImport.cli.nextImport'));

        return EXIT_SUCCESS;
    }

    /**
     * Development only, with the module enabled (its hosts are then in the outbound allow-list).
     */
    public static function allowed(): bool
    {
        if ((self::$testEnvironment ?? ENVIRONMENT) !== 'development') {
            CLI::error(lang('CaparrellaImport.cli.developmentOnly'));

            return false;
        }

        if (! (new ModuleState())->isEnabled('CaparrellaImport')) {
            CLI::error(lang('CaparrellaImport.cli.disabled'));

            return false;
        }

        return true;
    }
}
