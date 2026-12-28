<?php

use App\Ark\Install\CompleteInstallationAction;
use App\Ark\Install\DatabaseConnectionTester;
use App\Ark\Install\DatabaseSafetyInspector;
use App\Ark\Install\InstallationState;
use App\Ark\Install\InstallDraft;
use App\Ark\Install\InstallerDatabase;
use App\Ark\Install\InstallerEnvironmentWriter;
use App\Ark\Install\InstallFinalizeRunner;
use App\Ark\Install\PendingInstallPayload;
use App\Ark\Install\RuntimeDatabaseConfig;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    InstallationState::resetForTests();
    InstallDraft::clear();
    PendingInstallPayload::clear();
    InstallFinalizeRunner::$fakeStart = null;
    $this->dualOriginalDatabase = config('database');
    $this->dualOriginalExplicit = config('install.database_connection_explicit');
    config([
        'cache.default' => 'file',
        'install.mode' => 'self_hosted',
        'install.managed_database' => false,
        'install.database_connection_explicit' => true,
        'database.default' => 'mysql',
    ]);
    foreach (['install-db-test', 'install-finalize'] as $key) {
        RateLimiter::clear($key.'|127.0.0.1');
    }
    session()->forget(['install.db_password', 'install.admin_password']);
});

afterEach(function () {
    InstallFinalizeRunner::$fakeStart = null;
    InstallationState::resetForTests();
    InstallDraft::clear();
    PendingInstallPayload::clear();
    config([
        'database' => $this->dualOriginalDatabase,
        'install.mode' => 'self_hosted',
        'install.managed_database' => false,
        'install.database_connection_explicit' => $this->dualOriginalExplicit,
    ]);
});

function dualInstallerForm(array $overrides = []): array
{
    return array_merge([
        'app_url' => 'https://shop.test',
        'db_host' => '127.0.0.1',
        'db_port' => 5432,
        'db_database' => 'ark_install_wizard_test',
        'db_username' => 'synthetic',
        'db_password' => 'synthetic-secret',
    ], $overrides);
}

function dualInstallerMockProbes($test, bool $empty = true): ArrayObject
{
    $calls = new ArrayObject(['test' => [], 'inspect' => []]);

    app()->instance(DatabaseConnectionTester::class, new class($calls) extends DatabaseConnectionTester
    {
        public function __construct(private ArrayObject $calls) {}

        public function test(array $config): array
        {
            $this->calls['test'] = array_merge($this->calls['test'], [$config]);

            return ['ok' => true, 'message' => 'Database connection successful.'];
        }
    });
    app()->instance(DatabaseSafetyInspector::class, new class($calls, $empty) extends DatabaseSafetyInspector
    {
        public function __construct(private ArrayObject $calls, private bool $empty) {}

        public function inspect(array $config): array
        {
            $this->calls['inspect'] = array_merge($this->calls['inspect'], [$config]);

            return $this->empty
                ? ['ok' => true, 'verdict' => 'empty', 'message' => 'Database is empty and ready for ARK.']
                : ['ok' => false, 'verdict' => 'suspicious', 'message' => 'This database is not empty.'];
        }
    });

    return $calls;
}

function dualInstallerRuntime(string $connection, mixed $port = null): void
{
    $values = [
        'database.default' => $connection,
        'install.managed_database' => true,
    ];
    foreach ([
        'host' => '127.0.0.1',
        'port' => $port ?? ($connection === 'pgsql' ? 5432 : 3306),
        'database' => 'ark_install_wizard_test',
        'username' => 'synthetic',
        'password' => 'synthetic-secret',
        'url' => null,
    ] as $key => $value) {
        $values["database.connections.$connection.$key"] = $value;
    }
    config($values);
}

function dualInstallerFinishDraft(): void
{
    InstallDraft::merge([
        'shop_name' => 'Synthetic Shop',
        'shop_timezone' => 'America/Denver',
        'admin_name' => 'Synthetic Admin',
        'admin_email' => 'admin@example.test',
    ]);
}

it('offers MySQL by default and an accessible PostgreSQL choice', function () {
    $this->get(route('install.database'))
        ->assertOk()
        ->assertSee('<label for="db_connection">Database engine</label>', false)
        ->assertSee('<option value="mysql" selected>MySQL</option>', false)
        ->assertSee('<option value="pgsql" >PostgreSQL</option>', false)
        ->assertSee('value="3306"', false)
        ->assertSee('aria-describedby="db_port_hint"', false)
        ->assertSee('<main class="card">', false);
});

it('carries the selected manual database engine through to finalization', function (?string $submitted, string $expected) {
    $calls = dualInstallerMockProbes($this);
    $form = dualInstallerForm(['db_port' => $expected === 'pgsql' ? 5432 : 3306]);
    if ($submitted !== null) {
        $form['db_connection'] = $submitted;
    }

    $this->from(route('install.database'))
        ->post(route('install.database.test'), $form)
        ->assertRedirect(route('install.shop'));

    expect($calls['test'][0]['connection'])->toBe($expected)
        ->and($calls['inspect'][0])->toBe($calls['test'][0])
        ->and(InstallDraft::all()['db_connection'])->toBe($expected)
        ->and(json_encode(InstallDraft::all()))->not->toContain('synthetic-secret');

    $this->get(route('install.database', ['manual' => 1]))
        ->assertOk()
        ->assertSee('<option value="'.$expected.'" selected>', false);

    dualInstallerFinishDraft();
    $this->withSession(['install.admin_password' => 'Password1!']);

    $this->get(route('install.review'))
        ->assertOk()
        ->assertSee('Database engine')
        ->assertSee(InstallerDatabase::label($expected));

    InstallFinalizeRunner::$fakeStart = function (): void {};
    $this->post(route('install.run'))->assertRedirect(route('install.progress'));

    $payload = PendingInstallPayload::read();
    expect($payload['db']['connection'])->toBe($expected)
        ->and($payload['db']['port'])->toBe($expected === 'pgsql' ? 5432 : 3306)
        ->and($payload['db']['database'])->toBe('ark_install_wizard_test')
        ->and($payload['db']['password'])->toBe('synthetic-secret');
})->with([
    'legacy request' => [null, 'mysql'],
    'mysql' => ['mysql', 'mysql'],
    'postgresql' => ['pgsql', 'pgsql'],
]);

it('uses the configured PostgreSQL runtime database in managed installation modes', function (string $mode) {
    dualInstallerRuntime('pgsql');
    config(['install.mode' => $mode, 'app.url' => 'https://shop.test']);
    $calls = dualInstallerMockProbes($this);

    if ($mode === 'self_hosted') {
        $this->get(route('install.database'))
            ->assertOk()
            ->assertSee('PostgreSQL')
            ->assertDontSee('synthetic-secret');

        $this->post(route('install.database.test'), [
            'app_url' => 'https://shop.test',
            'db_connection' => 'mysql',
        ])->assertRedirect(route('install.shop'));

        expect($calls['test'][0]['connection'])->toBe('pgsql')
            ->and($calls['inspect'][0]['connection'])->toBe('pgsql');
    } else {
        $this->get(route('install.shop'))->assertOk();
    }

    expect(InstallDraft::all()['db_connection'])->toBe('pgsql')
        ->and(InstallDraft::all()['db_port'])->toBe(5432);

    dualInstallerFinishDraft();
    InstallFinalizeRunner::$fakeStart = function (): void {};
    $this->withSession(['install.admin_password' => 'Password1!'])
        ->post(route('install.run'))
        ->assertRedirect(route('install.progress'));

    expect(PendingInstallPayload::read()['db']['connection'])->toBe('pgsql');
})->with(['self_hosted', 'managed']);

it('rejects unsupported engines and invalid ports before probing', function (array $invalid, string $field) {
    $calls = dualInstallerMockProbes($this);

    $this->from(route('install.database'))
        ->post(route('install.database.test'), dualInstallerForm($invalid))
        ->assertRedirect(route('install.database'))
        ->assertSessionHasErrors($field);

    expect($calls['test'])->toBe([])
        ->and($calls['inspect'])->toBe([])
        ->and(InstallDraft::all()['db_tested'] ?? false)->toBeFalse();

    $this->followingRedirects()
        ->from(route('install.database'))
        ->post(route('install.database.test'), dualInstallerForm($invalid))
        ->assertOk()
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('id="'.$field.'_error"', false);
})->with([
    'sqlite' => [['db_connection' => 'sqlite'], 'db_connection'],
    'unknown' => [['db_connection' => 'oracle'], 'db_connection'],
    'array engine' => [['db_connection' => ['pgsql']], 'db_connection'],
    'empty engine' => [['db_connection' => ''], 'db_connection'],
    'zero port' => [['db_port' => 0], 'db_port'],
    'negative port' => [['db_port' => -1], 'db_port'],
    'large port' => [['db_port' => 65536], 'db_port'],
    'fractional port' => [['db_port' => '5432.5'], 'db_port'],
    'text port' => [['db_port' => 'abc'], 'db_port'],
]);

it('rejects invalid managed runtime settings without falling back to MySQL', function (string $connection, mixed $port) {
    dualInstallerRuntime($connection, $port);
    // Invalid settings are rejected before any network connection is attempted.
    app()->instance(DatabaseConnectionTester::class, new DatabaseConnectionTester);

    $this->from(route('install.database'))
        ->post(route('install.database.test'), ['app_url' => 'https://shop.test'])
        ->assertRedirect(route('install.database'))
        ->assertSessionHasErrors('database');

    expect(InstallDraft::all()['db_tested'] ?? false)->toBeFalse();
})->with([
    'unsupported engine' => ['sqlsrv', 1433],
    'invalid port' => ['pgsql', 70000],
    'nonnumeric port' => ['mysql', 'invalid'],
]);

it('does not save a populated database as ready', function (string $connection) {
    $calls = dualInstallerMockProbes($this, false);

    $this->from(route('install.database'))
        ->post(route('install.database.test'), dualInstallerForm(['db_connection' => $connection]))
        ->assertRedirect(route('install.database'))
        ->assertSessionHasErrors(['database' => 'This database is not empty.']);

    expect($calls['inspect'][0]['connection'])->toBe($connection)
        ->and(InstallDraft::all()['db_tested'] ?? false)->toBeFalse();
})->with(['mysql', 'pgsql']);

it('does not reuse a saved password for a different database engine', function () {
    dualInstallerRuntime('pgsql');

    $identity = [
        'connection' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 5432,
        'database' => 'ark_install_wizard_test',
        'username' => 'synthetic',
    ];

    expect(RuntimeDatabaseConfig::resolvePassword('', $identity))->toBe('synthetic-secret')
        ->and(RuntimeDatabaseConfig::resolvePassword('', array_replace($identity, ['connection' => 'mysql'])))->toBe('');

    InstallDraft::merge([
        'db_connection' => 'pgsql',
        'db_host' => '127.0.0.1',
        'db_port' => 5432,
        'db_database' => 'ark_install_wizard_test',
        'db_username' => 'synthetic',
    ]);
    session(['install.db_password' => 'session-secret']);
    config(['database.connections.pgsql.password' => '']);

    expect(RuntimeDatabaseConfig::resolvePassword('', $identity))->toBe('session-secret')
        ->and(RuntimeDatabaseConfig::resolvePassword('', array_replace($identity, ['connection' => 'mysql'])))->toBe('');
});

it('defaults only an unspecified runtime connection to MySQL', function () {
    config(['database.default' => 'sqlite', 'install.database_connection_explicit' => false]);
    expect(RuntimeDatabaseConfig::read()['connection'])->toBe('mysql');

    config(['install.database_connection_explicit' => true]);
    expect(RuntimeDatabaseConfig::read()['connection'])->toBe('sqlite');

    config(['database.default' => 'pgsql', 'database.connections.pgsql.port' => null]);
    expect(RuntimeDatabaseConfig::read()['port'])->toBe(5432);
});

it('resolves DB_URL and rejects a conflicting installation target', function () {
    dualInstallerRuntime('pgsql');
    config([
        'database.connections.pgsql.url' => 'postgresql://synthetic:synthetic-secret@127.0.0.1:55432/ark_install_url_test',
    ]);

    $runtime = RuntimeDatabaseConfig::read();
    expect($runtime['connection'])->toBe('pgsql')
        ->and($runtime['port'])->toBe(55432)
        ->and($runtime['database'])->toBe('ark_install_url_test');

    InstallerDatabase::assertNoConflictingOverrides($runtime);

    $conflict = array_replace($runtime, ['database' => 'ark_install_other_test']);
    expect(fn () => InstallerDatabase::assertNoConflictingOverrides($conflict))
        ->toThrow(InvalidArgumentException::class, 'DB_URL points to a different database');

    config(['database.default' => 'mysql', 'database.connections.mysql.url' => 'pgsql://synthetic@127.0.0.1/ark_install_url_test']);
    expect(RuntimeDatabaseConfig::read()['connection'])->toBe('invalid');
});

it('stops final installation before persisting or migrating an unsafe target', function (string $scenario, string $checkpoint) {
    $db = [
        'connection' => 'pgsql',
        'host' => '127.0.0.1',
        'port' => 5432,
        'database' => 'ark_install_wizard_test',
        'username' => 'synthetic',
        'password' => 'synthetic-secret',
    ];

    if ($scenario === 'engine') {
        $db['connection'] = 'sqlite';
    } elseif ($scenario === 'port') {
        $db['port'] = '5432invalid';
    } else {
        dualInstallerMockProbes($this, false);
    }

    $path = app(InstallerEnvironmentWriter::class)->envPath();
    $before = is_file($path) ? file_get_contents($path) : null;
    Artisan::shouldReceive('call')->never();

    $result = app(CompleteInstallationAction::class)->execute([
        'db' => $db,
        'app_url' => 'https://shop.test',
        'shop' => ['shop_name' => 'Synthetic', 'shop_timezone' => 'UTC'],
        'admin' => ['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'Password1!'],
    ]);

    expect(is_file($path) ? file_get_contents($path) : null)->toBe($before);
    expect($result['ok'])->toBeFalse()
        ->and($result['checkpoint'])->toBe($checkpoint)
        ->and(InstallationState::isInstalled())->toBeFalse();
})->with([
    'unsupported engine' => ['engine', 'database_test'],
    'invalid port' => ['port', 'database_test'],
    'populated database' => ['populated', 'database_safety'],
]);

it('persists the selected engine in the installer environment file', function (string $connection) {
    $writer = app(InstallerEnvironmentWriter::class);
    $path = $writer->envPath();
    $original = is_file($path) ? file_get_contents($path) : null;
    $persisted = storage_path('app/install/dotenv');
    $originalPersisted = is_file($persisted) ? file_get_contents($persisted) : null;

    try {
        file_put_contents($path, "DB_CONNECTION=mysql\n");
        $method = new ReflectionMethod(CompleteInstallationAction::class, 'persistBootstrap');
        $method->invoke(app(CompleteInstallationAction::class), 'https://shop.test', [
            'connection' => $connection,
            'host' => '127.0.0.1',
            'port' => $connection === 'pgsql' ? 5432 : 3306,
            'database' => 'ark_install_wizard_test',
            'username' => 'synthetic',
            'password' => 'synthetic-secret',
        ]);

        $content = (string) file_get_contents($path);
        expect($content)->toContain('DB_CONNECTION='.$connection)
            ->and($content)->toContain('DB_PORT='.($connection === 'pgsql' ? 5432 : 3306))
            ->and(file_get_contents($persisted))->toBe($content);
    } finally {
        if ($original === null) {
            @unlink($path);
        } else {
            file_put_contents($path, $original);
        }
        if ($originalPersisted === null) {
            @unlink($persisted);
        } else {
            file_put_contents($persisted, $originalPersisted);
        }
    }
})->with(['mysql', 'pgsql']);
