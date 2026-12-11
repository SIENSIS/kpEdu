<?php

declare(strict_types=1);

namespace Modules\Core\Install;

use Closure;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Config\Database;
use Modules\Core\Config\Packages;
use Modules\Core\Config\Version;
use Modules\Core\Demo\DemoDataException;
use Modules\Core\Demo\DemoDataManager;
use Modules\Core\Modules\ModuleDiscovery;
use Modules\Core\Modules\ModuleSynchronizer;
use Modules\Core\Modules\SyncFailedException;
use Modules\Core\Routing\BackendPath;
use Throwable;

/**
 * The installation service shared by `php spark app:install` and the web installer:
 *
 * 1. refuses when the application is configured (`.env` or `writable/install.lock`; the console
 *    may keep a developer's `.env`, see `$keepEnv`) or the database already has tables;
 * 2. generates the encryption key, `app.maskKey` and the Web Push VAPID keys and builds the
 *    `.env` content
 *    (`CI_ENVIRONMENT=production` unless development is chosen);
 * 3. applies it to the running process (RuntimeConfig) and checks the database;
 * 4. runs `modules:sync` (migrations, seeds, permissions, settings, assets);
 * 5. creates the first superadmin and fires `install.superadmin` (Auth offers 2FA);
 * 6. loads the chosen demo data (with the modules they depend on first);
 * 7. writes `.env` (or leaves it for the operator to copy when the root is not writable or the
 *    write fails) and the lock file, last, so a failed installation can be repeated.
 */
final class Installer
{
    /** Fired with (User $superadmin, ?InstallPrompt $prompt) once the first superadmin exists. */
    public const EVENT_SUPERADMIN = 'install.superadmin';

    private readonly InstallState $state;

    private ?InstallProgress $progress = null;

    /** The step being run, for the failure report. */
    private string $currentStep = 'checks';

    /**
     * @param Closure(): ModuleSynchronizer|null $synchronizer
     */
    public function __construct(
        ?InstallState $state = null,
        private readonly EnvWriter $env = new EnvWriter(),
        private readonly KeyGenerator $keys = new KeyGenerator(),
        private readonly RuntimeConfig $runtime = new RuntimeConfig(),
        private readonly ?Closure $synchronizer = null,
    ) {
        $this->state = $state ?? service('installstate');
    }

    public function state(): InstallState
    {
        return $this->state;
    }

    /**
     * The cron line of the scheduler for this installation.
     */
    public static function cronLine(string $rootPath = ROOTPATH): string
    {
        return '* * * * * cd ' . escapeshellarg(rtrim($rootPath, '/\\')) . ' && ' . PHP_BINARY . ' spark schedule:run >> /dev/null 2>&1';
    }

    /**
     * Whether the database of the default connection has tables (any prefix).
     *
     * @param BaseConnection<object|resource, object|resource>|null $db
     */
    public static function databaseHasTables(?BaseConnection $db = null): bool
    {
        $db ??= Database::connect();

        return $db->listTables(false) !== [];
    }

    /**
     * Problems with the options (field => message), including the password rules of Shield.
     *
     * @return array<string, string>
     */
    public function validate(InstallOptions $options, bool $checkDatabase = true): array
    {
        $errors = $options->validate($checkDatabase);

        if (! isset($errors['adminPassword'])) {
            $user   = new User(['username' => $options->adminUsername, 'email' => $options->adminEmail]);
            $result = service('passwords')->check($options->adminPassword, $user);

            if (! $result->isOK()) {
                $errors['adminPassword'] = (string) $result->reason();
            }
        }

        if ($options->environment === 'production' && $options->demo !== null && ! self::demoAllowedInProduction()) {
            $errors['demo'] = lang('Install.invalid.demoProduction');
        }

        return $errors;
    }

    /**
     * Whether demo data may be loaded in production. Read from the configuration
     * (`packages.allowDemoInProduction` in `.env`), not from the settings table: the database
     * does not exist yet when the installer asks.
     */
    public static function demoAllowedInProduction(): bool
    {
        return config(Packages::class)->allowDemoInProduction === true;
    }

    /**
     * The `.env` values of a new installation.
     *
     * @return array<string, string>
     */
    public function envValues(InstallOptions $options): array
    {
        $values = ['CI_ENVIRONMENT' => $options->environment];

        if ($options->baseURL !== '') {
            $values['app.baseURL'] = rtrim($options->baseURL, '/') . '/';
        }

        $values['app.backendPath'] = $options->backendPath;

        return $values + [
            'app.maskKey'    => $this->keys->maskKey(),
            'encryption.key' => $this->keys->encryptionKey(),
        ] + $this->keys->pushKeys($options->adminEmail, $values['app.baseURL'] ?? '') + $options->databaseEnv();
    }

    /**
     * Installs the application.
     *
     * @param bool                 $keepEnv  Console only: an existing `.env` (no lock file) is kept and used; the
     *                                        database options are ignored and missing keys are added to it.
     * @param InstallProgress|null $progress Told each step and the failing one (InstallProgress)
     *
     * @throws InstallException
     */
    public function install(InstallOptions $options, ?InstallPrompt $prompt = null, bool $keepEnv = false, ?InstallProgress $progress = null): InstallResult
    {
        $this->progress    = $progress;
        $this->currentStep = 'checks';

        try {
            return $this->run($options, $prompt, $keepEnv);
        } catch (Throwable $e) {
            $this->progress?->failed($this->currentStep, $e instanceof InstallException ? $e->getMessage() : lang('Install.error.unexpected'));

            throw $e;
        } finally {
            $this->progress = null;
        }
    }

    /**
     * Reports a step to the listener and remembers it for the failure report.
     *
     * @param array<string, scalar> $params
     */
    private function step(string $code, int $done = 0, int $total = 0, array $params = []): void
    {
        $this->currentStep = $code;
        $this->progress?->step($code, $done, $total, $params);
    }

    /**
     * @throws InstallException
     */
    private function run(InstallOptions $options, ?InstallPrompt $prompt, bool $keepEnv): InstallResult
    {
        $result = new InstallResult();
        $this->step('checks');

        if ($this->state->isLocked() || ($this->state->hasEnv() && ! $keepEnv)) {
            throw new InstallException(lang('Install.error.configured'));
        }

        $keepEnv = $keepEnv && $this->state->hasEnv();
        $errors  = $this->validate($options, ! $keepEnv);

        if ($errors !== []) {
            throw new InstallException(lang('Install.error.invalid'), $errors);
        }

        // 2-3. Keys and .env content, applied to this process.
        $this->step('env');

        if ($keepEnv) {
            $keys = [];

            if (trim((string) config('App')->maskKey) === '') {
                $keys['app.maskKey'] = $this->keys->maskKey();
            }

            if ((string) config('Encryption')->key === '') {
                $keys['encryption.key'] = $this->keys->encryptionKey();
            }

            if (trim((string) config('Push')->vapidPublicKey) === '' || trim((string) config('Push')->vapidPrivateKey) === '') {
                $keys += $this->keys->pushKeys($options->adminEmail, (string) config('App')->baseURL);
            }

            $result->envCompleted = $keys === [] ? [] : $this->env->complete($this->state->envPath(), $keys);

            if ($options->backendPath !== BackendPath::current()) {
                $content = EnvWriter::withValue((string) file_get_contents($this->state->envPath()), 'app.backendPath', $options->backendPath);
                $this->env->write($this->state->envPath(), $content);
                $result->envCompleted[] = 'app.backendPath';
                $keys['app.backendPath'] = $options->backendPath;
            }
            $values               = $keys;
        } else {
            $values      = $this->envValues($options);
            $result->env = $this->env->render($values, 'Written by the installer on ' . Time::now()->toDateTimeString() . ' (Core ' . Version::CORE . ').');
        }

        $result->pushKeysError = $this->keys->pushKeysError;

        if ($values !== []) {
            $this->runtime->apply($values);
        }

        $this->step('database');
        $this->checkDatabase();

        // 4. modules:sync.
        try {
            $report = $this->synchronizer()->sync(progress: function (string $code, int $done, int $total, array $params): void {
                $this->step($code, $done, $total, $params);
            });
        } catch (SyncFailedException $e) {
            throw new InstallException(lang('Install.error.sync') . ' ' . implode(' ', $e->errors));
        }

        $result->syncLines = $report->lines();

        foreach ($result->syncLines as $line) {
            $prompt?->write('  ' . $line);
        }

        // 5. The first superadmin.
        $this->step('superadmin');
        $user                 = $this->createSuperadmin($options);
        $result->superadminId = (int) $user->id;

        // 6. Demo data.
        // A failure here does not undo the installation: it is reported and the demo data can be
        // loaded later with `php spark modules:demo <Name>`.
        if ($options->demo !== null) {
            try {
                $this->loadDemo($options->demo, $report->order, $options->environment, $result);
            } catch (DemoDataException|InstallException $e) {
                $result->demoError = $e->getMessage();
                $this->progress?->log('Install.progress.demoFailed');
            }
        }

        activity_log('Core', 'installed', ['user_id' => $user->id, 'resource' => 'modules', 'summary' => Version::CORE]);

        Events::trigger(self::EVENT_SUPERADMIN, $user, $prompt);

        // 7. .env and the lock file, last.
        if (! $keepEnv) {
            $this->step('envFile');

            if ($this->state->rootWritable()) {
                try {
                    $this->env->write($this->state->envPath(), $result->env);
                    $result->envWritten = true;
                } catch (InstallException $e) {
                    // The check said writable but the write failed (ownership, open_basedir, a
                    // hosting panel's rules): the content is left to copy instead of failing an
                    // installation that is otherwise complete.
                    log_message('warning', 'The installer could not write .env: {message}', ['message' => $e->getMessage()]);
                }
            }

            $this->progress?->log($result->envWritten ? 'Install.progress.envWritten' : 'Install.progress.envToCopy');
        }

        $this->step('lock');
        $this->state->writeLock([
            'installed_at' => Time::now()->toDateTimeString(),
            'version'      => Version::CORE,
            'environment'  => $options->environment,
        ]);

        $result->lockPath = $this->state->lockPath();
        $result->cronLine = self::cronLine();

        return $result;
    }

    /**
     * Connects with the configured database and refuses a non-empty one.
     */
    private function checkDatabase(): void
    {
        try {
            $db = Database::connect();
            $db->initialize();
        } catch (Throwable $e) {
            throw new InstallException(lang('Install.error.database', [$e->getMessage()]));
        }

        if (self::databaseHasTables($db)) {
            throw new InstallException(lang('Install.error.notEmpty'));
        }
    }

    private function synchronizer(): ModuleSynchronizer
    {
        return $this->synchronizer !== null ? ($this->synchronizer)() : new ModuleSynchronizer();
    }

    private function createSuperadmin(InstallOptions $options): User
    {
        $users = model(UserModel::class);
        $user  = new User([
            'username' => $options->adminUsername,
            'email'    => mb_strtolower(trim($options->adminEmail)),
            'password' => $options->adminPassword,
            'active'   => 1,
        ]);

        try {
            $users->save($user);
        } catch (Throwable $e) {
            throw new InstallException(lang('Install.error.superadmin', [$e->getMessage()]));
        }

        $user = $users->findById((int) $users->getInsertID());

        if (! $user instanceof User) {
            throw new InstallException(lang('Install.error.superadmin', ['']));
        }

        $user->addGroup('superadmin');

        security_log('Core', 'superadmin_created', ['user_id' => $user->id, 'resource' => 'users', 'record_id' => $user->id, 'summary' => (string) $user->username]);

        return $user;
    }

    /**
     * Loads the demo data of the chosen modules ([] = every module with demo data) and of the
     * modules they require, in dependency order (e.g. Auth's demo users before News).
     *
     * @param list<string> $requested
     * @param list<string> $order     Modules in dependency order (modules:sync)
     */
    private function loadDemo(array $requested, array $order, string $environment, InstallResult $result): void
    {
        $manager   = new DemoDataManager(environment: $environment);
        $available = $manager->modulesWithDemo();
        $wanted    = $requested === [] ? $available : $this->withDependencies($requested, $available);

        foreach ($requested as $module) {
            if (! in_array($module, $available, true)) {
                throw new InstallException(lang('Install.error.noDemo', [$module]));
            }
        }

        $modules = array_values(array_filter($order, static fn (string $module): bool => in_array($module, $wanted, true)));

        try {
            foreach ($modules as $i => $module) {
                $this->step('demo', $i + 1, count($modules), ['module' => $module]);

                if ($manager->load($module)) {
                    $result->demoLoaded[] = $module;
                }
            }
        } finally {
            // Also after a failure: the modules loaded before it keep their demo users.
            $result->demoSecrets = $manager->takeSecrets();
        }
    }

    /**
     * @param list<string> $modules
     * @param list<string> $available
     *
     * @return list<string>
     */
    private function withDependencies(array $modules, array $available): array
    {
        $manifests = [];

        foreach ((new ModuleDiscovery())->discover() as $name => $module) {
            $manifests[$name] = $module->manifest;
        }

        $all       = [];
        $queue     = $modules;

        while ($queue !== []) {
            $module = array_shift($queue);

            if (in_array($module, $all, true)) {
                continue;
            }

            $all[] = $module;

            foreach (array_keys($manifests[$module]->requires ?? []) as $required) {
                if (in_array($required, $available, true)) {
                    $queue[] = $required;
                }
            }
        }

        return $all;
    }
}
