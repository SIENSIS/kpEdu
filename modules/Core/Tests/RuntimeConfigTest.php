<?php

declare(strict_types=1);

namespace Modules\Core\Tests;

use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\CIUnitTestCase;
use Modules\Core\Install\RuntimeConfig;

/**
 * RuntimeConfig drops whatever holds the connection built before the values were applied: the
 * web installer's progress page reads a setting before its job runs in the same process, and
 * the settings handler kept the empty connection ("Access denied for user ''@'localhost'").
 *
 * @internal
 */
final class RuntimeConfigTest extends CIUnitTestCase
{
    use InstallFixturesTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->saveInstallConfig();
    }

    protected function tearDown(): void
    {
        $this->restoreInstallConfig();
        parent::tearDown();
    }

    public function testTheSettingsServiceAndSharedModelsAreBuiltAgain(): void
    {
        $settings = service('settings');
        $users    = model(UserModel::class);

        (new RuntimeConfig())->apply([]);

        $this->assertNotSame($settings, service('settings'));
        $this->assertNotSame($users, model(UserModel::class));
    }
}
