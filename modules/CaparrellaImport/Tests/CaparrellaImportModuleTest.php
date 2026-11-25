<?php

declare(strict_types=1);

namespace Modules\CaparrellaImport\Tests;

use CodeIgniter\Database\Migration;
use CodeIgniter\Test\Mock\MockInputOutput;
use Config\Database;
use Modules\Auth\Tests\AuthTestCase;
use Modules\CaparrellaImport\Commands\CaparrellaFetch;
use Modules\CaparrellaImport\Commands\CaparrellaImport;
use Modules\CaparrellaImport\Config\Module;
use Modules\Core\Modules\ManifestValidator;

/**
 * The CaparrellaImport module: a valid development-only manifest without screens, its migration,
 * and commands that refuse to run outside development (D-56-01).
 *
 * @internal
 */
final class CaparrellaImportModuleTest extends AuthTestCase
{
    private string $root = '';

    protected function tearDown(): void
    {
        CaparrellaFetch::$testEnvironment = null;
        CaparrellaFetch::$testClient      = null;
        CaparrellaFetch::$testRoot        = null;
        CaparrellaImport::$testRoot       = null;

        if ($this->root !== '' && is_dir($this->root)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
                $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }

            rmdir($this->root);
        }

        parent::tearDown();
    }

    public function testManifestIsValidAndDevelopmentOnly(): void
    {
        $module = new Module();

        $this->assertSame([], (new ManifestValidator())->validate($module, dirname(__DIR__)));
        $this->assertTrue($module->developmentOnly);
        $this->assertFalse($module->enabledByDefault);
        $this->assertSame([], $module->resources, 'no screens: nothing to reach from the web');
        $this->assertSame(['www.iescaparrella.cat', 'cdn.reskyt.com'], $module->outboundHosts);
    }

    public function testCommandsRefuseOutsideDevelopment(): void
    {
        foreach (['production', 'testing'] as $environment) {
            CaparrellaFetch::$testEnvironment = $environment;
            $io                               = new MockInputOutput();
            \CodeIgniter\CLI\CLI::setInputOutput($io);

            $this->assertSame(EXIT_ERROR, (new CaparrellaFetch(service('logger'), service('commands')))->run(['since' => '2026-09-01']));
            $this->assertSame(EXIT_ERROR, (new CaparrellaImport(service('logger'), service('commands')))->run(['since' => '2026-09-01', 'status' => 'draft']));
            $this->assertStringContainsString(lang('CaparrellaImport.cli.developmentOnly'), $io->getOutput());
            \CodeIgniter\CLI\CLI::resetInputOutput();
        }
    }

    public function testCommandsAskTheDateAndTheStatus(): void
    {
        $this->createUser('admin@example.com', 'superadmin');
        $this->root                       = WRITEPATH . 'tests/caparrella-cli-' . bin2hex(random_bytes(4));
        CaparrellaFetch::$testEnvironment = 'development';
        CaparrellaFetch::$testClient      = new FakeSite('x', 'x', 'x');
        CaparrellaFetch::$testRoot        = $this->root;
        CaparrellaImport::$testRoot       = $this->root;

        // Fetch: the date asked, with the start of the school year as the default (here: typed "1/11/26").
        $io = new MockInputOutput();
        $io->setInputs(['1/11/26']);
        \CodeIgniter\CLI\CLI::setInputOutput($io);
        $this->assertSame(EXIT_SUCCESS, (new CaparrellaFetch(service('logger'), service('commands')))->run([]));
        $this->assertStringContainsString(lang('CaparrellaImport.cli.askSince'), $io->getOutput());
        $this->assertStringContainsString('2026-11-01', $io->getOutput());
        \CodeIgniter\CLI\CLI::resetInputOutput();

        // Import, dry run: the date (default: the fetch's) and the status asked.
        $io = new MockInputOutput();
        $io->setInputs(['', 'published']);
        \CodeIgniter\CLI\CLI::setInputOutput($io);
        $this->assertSame(EXIT_SUCCESS, (new CaparrellaImport(service('logger'), service('commands')))->run(['dry-run' => null]));
        $output = $io->getOutput();
        $this->assertStringContainsString(lang('CaparrellaImport.cli.askStatus'), $output);
        $this->assertStringContainsString(lang('CaparrellaImport.cli.dryRun', ['2026-11-01', lang('CaparrellaImport.status.published'), 'admin']), $output);
        \CodeIgniter\CLI\CLI::resetInputOutput();

        // Options written as --since=… are read too (CodeIgniter keeps them as "since=…"): nothing asked.
        $io = new MockInputOutput();
        \CodeIgniter\CLI\CLI::setInputOutput($io);
        $this->assertSame(EXIT_SUCCESS, (new CaparrellaImport(service('logger'), service('commands')))->run(['since=1/11/26' => null, 'status=draft' => null, 'dry-run' => null]));
        $this->assertStringNotContainsString(lang('CaparrellaImport.cli.askStatus'), $io->getOutput());
        $this->assertStringContainsString(lang('CaparrellaImport.cli.dryRun', ['2026-11-01', lang('CaparrellaImport.status.draft'), 'admin']), $io->getOutput());
        \CodeIgniter\CLI\CLI::resetInputOutput();

        // A bad date is refused.
        $io = new MockInputOutput();
        \CodeIgniter\CLI\CLI::setInputOutput($io);
        $this->assertSame(EXIT_USER_INPUT, (new CaparrellaImport(service('logger'), service('commands')))->run(['since' => 'ahir', 'status' => 'draft']));
        \CodeIgniter\CLI\CLI::resetInputOutput();

        $this->assertSame(0, db_connect()->table('pages')->countAllResults(), 'the dry run wrote nothing');
    }

    public function testMigrationsGoDownAndUpAgain(): void
    {
        $files      = glob(dirname(__DIR__) . '/Database/Migrations/*.php') ?: [];
        $migrations = [];

        foreach ($files as $file) {
            $class = 'Modules\CaparrellaImport\Database\Migrations\\' . preg_replace('/^[\d_-]+/', '', basename($file, '.php'));

            if (! class_exists($class, false)) {
                require_once $file;
            }

            $migrations[] = new $class(Database::forge('tests'));
        }

        $this->assertNotSame([], $migrations);

        foreach (array_reverse($migrations) as $migration) {
            \assert($migration instanceof Migration);
            $migration->down();
        }

        $this->db->resetDataCache();
        $this->assertFalse($this->db->tableExists('caparrella_import_map'));

        foreach ($migrations as $migration) {
            $migration->up();
        }

        $this->db->resetDataCache();
        $this->assertTrue($this->db->tableExists('caparrella_import_map'));
    }
}
