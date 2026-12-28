<?php

namespace App\Ark\Install\Http;

use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchiveImportService;
use App\Ark\Install\DatabaseConnectionTester;
use App\Ark\Install\DatabaseSafetyInspector;
use App\Ark\Install\InstallDraft;
use App\Ark\Install\InstallStorage;
use App\Ark\Install\InstallFinalizeRunner;
use App\Ark\Install\InstallJourney;
use App\Ark\Install\InstallMode;
use App\Ark\Install\InstallationState;
use App\Ark\Install\InstallerDatabase;
use App\Ark\Install\InstallerEnvironmentWriter;
use App\Ark\Install\PendingInstallPayload;
use App\Ark\Install\RuntimeDatabaseConfig;
use App\Ark\Install\SystemRequirementsChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

final class SetupWizardController
{
    public function welcome(): View|RedirectResponse
    {
        if (InstallationState::isInstalled()) {
            return redirect()->route('login');
        }

        return view('install.welcome', [
            'step' => 1,
            'steps' => $this->steps(),
        ]);
    }

    public function chooseJourney(Request $request): RedirectResponse
    {
        $mode = $request->query('mode') === 'import' ? 'import' : 'fresh';
        InstallDraft::merge([
            'setup_journey' => $mode,
        ]);

        return redirect()->route($mode === 'import' && InstallMode::isManaged()
            ? 'install.import'
            : 'install.system');
    }

    public function importArchive(ShopArchiveImportService $importService): View|RedirectResponse
    {
        if (! $this->databaseReady()) {
            return redirect()->route('install.database');
        }

        if ((InstallDraft::all()['setup_journey'] ?? 'fresh') !== 'import') {
            return redirect()->route('install.shop');
        }

        $draft = InstallDraft::all();
        $preview = null;
        $error = null;
        $archivePath = (string) ($draft['portable_archive_path'] ?? '');
        if ($archivePath !== '' && is_file($archivePath)) {
            try {
                $result = $importService->previewFromPath($archivePath);
                $preview = $result['report'];
            } catch (ShopArchiveException $exception) {
                $error = $exception->getMessage();
            }
        }

        return view('install.import', [
            'step' => $this->stepNumber('Database') + 1,
            'steps' => $this->steps(),
            'draft' => $draft,
            'preview' => $preview,
            'error' => $error,
        ]);
    }

    public function storeImportArchive(Request $request, ShopArchiveImportService $importService): RedirectResponse
    {
        $this->rateLimit($request, 'install-archive-upload', 5);

        if ((InstallDraft::all()['setup_journey'] ?? 'fresh') !== 'import') {
            return redirect()->route('install.shop');
        }

        $request->validate([
            'archive' => ['required', 'file', 'max:512000'],
        ]);

        $dir = InstallStorage::path('portable-archive');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $target = $dir.'/pending.zip';
        $request->file('archive')?->move($dir, 'pending.zip');

        try {
            $result = $importService->previewFromPath($target);
            $preview = $result['report'];
        } catch (ShopArchiveException $exception) {
            @unlink($target);

            return back()->withErrors(['archive' => $exception->getMessage()]);
        }

        $draft = InstallDraft::all();
        InstallDraft::merge([
            'portable_archive_path' => $target,
            'portable_archive_preview_rows' => $preview['preview']['tables']['customers']['rows'] ?? 0,
            'shop_name' => (string) ($draft['shop_name'] ?? 'Imported shop'),
            'shop_timezone' => (string) ($draft['shop_timezone'] ?? 'America/Denver'),
        ]);
        return redirect()->route('install.admin');
    }

    public function system(SystemRequirementsChecker $checker): View
    {
        $checks = $checker->check();

        return view('install.system', [
            'step' => 2,
            'steps' => $this->steps(),
            'checks' => $checks,
            'blocked' => $checker->hasFailures($checks),
        ]);
    }

    public function database(
        Request $request,
        InstallerEnvironmentWriter $envWriter,
        DatabaseConnectionTester $tester,
        DatabaseSafetyInspector $safety,
    ): View {
        $draft = InstallDraft::all();
        $defaults = RuntimeDatabaseConfig::formDefaults($draft);
        $manual = $request->boolean('manual') || (bool) ($draft['db_manual'] ?? false);
        $managed = RuntimeDatabaseConfig::isManaged() && ! $manual;

        $databaseStatus = null;
        $databaseMessage = null;
        if ($managed) {
            $probe = $this->probeRuntimeDatabase($tester, $safety);
            $databaseStatus = $probe['ok'] ? 'connected' : 'failed';
            $databaseMessage = $probe['message'];
        }

        return view('install.database', [
            'step' => 3,
            'steps' => $this->steps(),
            'envMode' => $envWriter->mode(),
            'draft' => $draft,
            'defaults' => $defaults,
            'managed' => $managed,
            'runtimeManaged' => RuntimeDatabaseConfig::isManaged(),
            'databaseStatus' => $databaseStatus,
            'databaseMessage' => $databaseMessage,
            'suggestedUrl' => $draft['app_url'] ?? $this->suggestedAppUrl(),
        ]);
    }

    public function testDatabase(
        Request $request,
        DatabaseConnectionTester $tester,
        DatabaseSafetyInspector $safety,
    ): RedirectResponse {
        $this->rateLimit($request, 'install-db-test');

        $manual = $request->boolean('manual');
        $managed = RuntimeDatabaseConfig::isManaged() && ! $manual;

        if ($managed) {
            $data = $request->validate([
                'app_url' => ['required', 'url', 'max:255', 'regex:/^https?:\/\//i'],
            ]);

            if (str_starts_with(strtolower($data['app_url']), 'http://')) {
                session()->flash('install_http_warning', true);
            }

            $runtime = RuntimeDatabaseConfig::read();
            $db = [
                'connection' => $runtime['connection'],
                'host' => $runtime['host'],
                'port' => $runtime['port'],
                'database' => $runtime['database'],
                'username' => $runtime['username'],
                'password' => $runtime['password'],
            ];

            $test = $tester->test($db);
            if (! $test['ok']) {
                return back()->withInput($request->except('db_password'))->withErrors(['database' => $test['message']]);
            }

            $inspect = $safety->inspect($db);
            if (! $inspect['ok']) {
                return back()->withInput($request->except('db_password'))->withErrors(['database' => $inspect['message']]);
            }

            InstallDraft::merge([
                'app_url' => rtrim($data['app_url'], '/'),
                'db_connection' => $db['connection'],
                'db_host' => $db['host'],
                'db_port' => $db['port'],
                'db_database' => $db['database'],
                'db_username' => $db['username'],
                'db_tested' => true,
                'db_managed' => true,
                'db_manual' => false,
            ]);
            session(['install.db_password' => $db['password']]);

            return redirect()->route('install.shop')->with('status', 'Database is ready.');
        }

        $data = $request->validate([
            'app_url' => ['required', 'url', 'max:255', 'regex:/^https?:\/\//i'],
            'db_connection' => ['sometimes', 'required', 'string', 'in:mysql,pgsql'],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => [
                'required', 'integer', 'min:1', 'max:65535',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    try {
                        InstallerDatabase::port($value, 'mysql');
                    } catch (\InvalidArgumentException $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
            'db_database' => ['required', 'string', 'max:255'],
            'db_username' => ['required', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
        ], [
            'db_connection.in' => 'Choose MySQL or PostgreSQL as the database engine.',
        ]);

        if (str_starts_with(strtolower($data['app_url']), 'http://')) {
            session()->flash('install_http_warning', true);
        }

        $identity = [
            'connection' => $data['db_connection'] ?? 'mysql',
            'host' => $data['db_host'],
            'port' => $data['db_port'],
            'database' => $data['db_database'],
            'username' => $data['db_username'],
        ];

        $db = [
            ...$identity,
            'password' => RuntimeDatabaseConfig::resolvePassword(
                (string) ($data['db_password'] ?? ''),
                $identity,
            ),
        ];

        $test = $tester->test($db);
        if (! $test['ok']) {
            return back()->withInput($request->except('db_password'))->withErrors(['database' => $test['message']]);
        }

        $inspect = $safety->inspect($db);
        if (! $inspect['ok']) {
            return back()->withInput($request->except('db_password'))->withErrors(['database' => $inspect['message']]);
        }

        InstallDraft::merge([
            'app_url' => rtrim($data['app_url'], '/'),
            'db_connection' => $db['connection'],
            'db_host' => $db['host'],
            'db_port' => $db['port'],
            'db_database' => $db['database'],
            'db_username' => $db['username'],
            'db_tested' => true,
            'db_managed' => false,
            'db_manual' => true,
        ]);
        session(['install.db_password' => $db['password']]);

        return redirect()->route('install.shop')->with('status', $test['message']);
    }

    public function shop(): View|RedirectResponse
    {
        if (! $this->databaseReady()) {
            return redirect()->route('install.database');
        }

        $draft = InstallDraft::all();

        return view('install.shop', [
            'step' => $this->stepNumber('Shop'),
            'steps' => $this->steps(),
            'draft' => $draft,
            'timezones' => timezone_identifiers_list(),
            'managedInstall' => InstallMode::isManaged(),
        ]);
    }

    public function storeShop(Request $request): RedirectResponse
    {
        if (! $this->databaseReady()) {
            return redirect()->route('install.database');
        }

        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:120'],
            'shop_timezone' => ['required', 'timezone:all'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:60'],
            'postal_code' => ['nullable', 'string', 'max:30'],
        ]);

        InstallDraft::merge($data);

        if ((InstallDraft::all()['setup_journey'] ?? 'fresh') === 'import') {
            return redirect()->route('install.import');
        }

        return redirect()->route('install.admin');
    }

    public function admin(): View|RedirectResponse
    {
        if (InstallationState::isActivelyInstalling()) {
            return redirect()->route('install.progress');
        }

        if (InstallationState::hasFailedCheckpoint()) {
            InstallationState::recoverInterruptedProgress();
            PendingInstallPayload::clear();
        }

        if (! $this->databaseReady() || blank(InstallDraft::all()['shop_name'] ?? null)) {
            return redirect()->route('install.shop');
        }

        return view('install.admin', [
            'step' => $this->stepNumber('Admin'),
            'steps' => $this->steps(),
            'draft' => InstallDraft::all(),
        ]);
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        if (! $this->databaseReady() || blank(InstallDraft::all()['shop_name'] ?? null)) {
            return redirect()->route('install.shop');
        }

        $data = $request->validate([
            'admin_name' => ['required', 'string', 'max:120'],
            'admin_email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'create_workstation' => ['nullable', 'boolean'],
        ]);

        InstallDraft::merge([
            'admin_name' => $data['admin_name'],
            'admin_email' => $data['admin_email'],
            'create_workstation' => (bool) ($data['create_workstation'] ?? true),
        ]);
        session([
            'install.admin_password' => $data['password'],
        ]);

        return redirect()->route('install.review');
    }

    public function review(): View|RedirectResponse
    {
        if (InstallationState::isActivelyInstalling()) {
            return redirect()->route('install.progress');
        }

        if (! $this->adminReady()) {
            return redirect()->route('install.admin');
        }

        $draft = InstallDraft::all();

        return view('install.review', [
            'step' => $this->stepNumber('Review'),
            'steps' => $this->steps(),
            'draft' => $draft,
            'httpWarning' => str_starts_with(strtolower((string) ($draft['app_url'] ?? '')), 'http://'),
        ]);
    }

    public function install(Request $request): RedirectResponse
    {
        $this->rateLimit($request, 'install-finalize', 3);

        if (InstallationState::isInstalled()) {
            return redirect()->route('install.complete');
        }

        if (InstallationState::isActivelyInstalling()) {
            return redirect()->route('install.progress');
        }

        if (InstallationState::hasFailedCheckpoint()) {
            InstallationState::recoverInterruptedProgress();
            PendingInstallPayload::clear();
        }

        if (! $this->adminReady()) {
            return redirect()->route('install.admin');
        }

        $draft = InstallDraft::all();
        $password = (string) session('install.admin_password', '');
        $dbPassword = (string) session('install.db_password', '');

        if ($password === '') {
            return redirect()->route('install.admin')->withErrors(['password' => 'Re-enter the administrator password to continue.']);
        }

        $connection = RuntimeDatabaseConfig::draftConnection($draft);
        try {
            InstallerDatabase::connection(['connection' => $connection]);
            $port = InstallerDatabase::port(
                array_key_exists('db_port', $draft) ? $draft['db_port'] : null,
                $connection,
            );
        } catch (\InvalidArgumentException $e) {
            InstallDraft::merge(['db_tested' => false]);

            return redirect()->route('install.database')->withErrors(['database' => $e->getMessage()]);
        }

        $identity = [
            'connection' => $connection,
            'host' => (string) ($draft['db_host'] ?? ''),
            'port' => $port,
            'database' => (string) ($draft['db_database'] ?? ''),
            'username' => (string) ($draft['db_username'] ?? ''),
        ];

        if ($dbPassword === '' && (bool) ($draft['db_managed'] ?? false)) {
            $runtime = RuntimeDatabaseConfig::read();
            if (RuntimeDatabaseConfig::identityMatches($identity, $runtime)) {
                $dbPassword = $runtime['password'];
            }
        }

        if ($dbPassword === '' && RuntimeDatabaseConfig::isManaged()) {
            $dbPassword = RuntimeDatabaseConfig::resolvePassword('', $identity);
        }

        $input = [
            'db' => [
                'connection' => $connection,
                'host' => (string) $draft['db_host'],
                'port' => $port,
                'database' => (string) $draft['db_database'],
                'username' => (string) $draft['db_username'],
                'password' => $dbPassword,
            ],
            'app_url' => (string) $draft['app_url'],
            'shop' => [
                'shop_name' => (string) $draft['shop_name'],
                'shop_timezone' => (string) $draft['shop_timezone'],
                'phone' => $draft['phone'] ?? null,
                'email' => $draft['email'] ?? null,
                'address_line_1' => $draft['address_line_1'] ?? null,
                'city' => $draft['city'] ?? null,
                'state' => $draft['state'] ?? null,
                'postal_code' => $draft['postal_code'] ?? null,
            ],
            'admin' => [
                'name' => (string) $draft['admin_name'],
                'email' => (string) $draft['admin_email'],
                'password' => $password,
            ],
            'create_workstation' => (bool) ($draft['create_workstation'] ?? true),
            'skip_integrations' => true,
            'portable_archive_path' => $draft['portable_archive_path'] ?? null,
        ];

        PendingInstallPayload::write($input);
        InstallationState::markInProgress('queued');
        session()->forget(['install.admin_password', 'install.db_password']);

        InstallFinalizeRunner::start();

        return redirect()->route('install.progress');
    }

    public function progress(): View|RedirectResponse
    {
        if (InstallationState::isInstalled()) {
            return redirect()->route('install.complete');
        }

        if (! InstallationState::isInProgress() && PendingInstallPayload::read() === null) {
            return redirect()->route('install.review');
        }

        $state = InstallationState::read();

        return view('install.progress', [
            'step' => $this->stepNumber('Review'),
            'steps' => $this->steps(),
            'checkpoint' => $state['checkpoint'],
            'label' => InstallationState::checkpointLabel($state['checkpoint']),
            'failed' => InstallationState::hasFailedCheckpoint(),
            'errorMessage' => InstallationState::failureMessage(),
            'statusUrl' => route('install.progress.status'),
            'completeUrl' => route('install.complete'),
            'reviewUrl' => route('install.review'),
        ]);
    }

    public function progressStatus(): JsonResponse
    {
        if (InstallationState::isInstalled()) {
            return response()->json([
                'phase' => 'complete',
                'status' => InstallationState::INSTALLED,
                'checkpoint' => 'complete',
                'label' => InstallationState::checkpointLabel('complete'),
                'message' => null,
                'complete_url' => route('install.complete'),
            ]);
        }

        $state = InstallationState::read();
        $failed = InstallationState::hasFailedCheckpoint();

        if (! InstallationState::isInProgress()) {
            return response()->json([
                'phase' => 'idle',
                'status' => $state['status'],
                'checkpoint' => $state['checkpoint'],
                'label' => 'Installation has not started.',
                'message' => null,
                'review_url' => route('install.review'),
                'complete_url' => route('install.complete'),
            ]);
        }

        return response()->json([
            'phase' => $failed ? 'failed' : 'running',
            'status' => $state['status'],
            'checkpoint' => $state['checkpoint'],
            'label' => InstallationState::checkpointLabel($state['checkpoint']),
            'message' => $failed
                ? (InstallationState::failureMessage() ?? 'Installation failed. You can try again from Review.')
                : null,
            'review_url' => route('install.review'),
            'complete_url' => route('install.complete'),
        ]);
    }

    public function complete(): View|RedirectResponse
    {
        if (! InstallationState::isInstalled()) {
            if (InstallationState::isActivelyInstalling()) {
                return redirect()->route('install.progress');
            }

            return redirect()->route('install.welcome');
        }

        return view('install.complete', [
            'step' => $this->stepNumber('Review'),
            'steps' => $this->steps(),
        ]);
    }

    /**
     * @return list<array{n: int, label: string}>
     */
    private function steps(): array
    {
        if (InstallMode::isManaged()) {
            return [
                ['n' => 1, 'label' => 'Shop'],
                ['n' => 2, 'label' => 'Admin'],
                ['n' => 3, 'label' => 'Review'],
            ];
        }

        return [
            ['n' => 1, 'label' => 'Welcome'],
            ['n' => 2, 'label' => 'System'],
            ['n' => 3, 'label' => 'Database'],
            ['n' => 4, 'label' => 'Shop'],
            ['n' => 5, 'label' => 'Admin'],
            ['n' => 6, 'label' => 'Review'],
        ];
    }

    private function stepNumber(string $label): int
    {
        foreach ($this->steps() as $step) {
            if ($step['label'] === $label) {
                return $step['n'];
            }
        }

        return 1;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    private function probeRuntimeDatabase(
        DatabaseConnectionTester $tester,
        DatabaseSafetyInspector $safety,
    ): array {
        $runtime = RuntimeDatabaseConfig::read();
        $db = [
            'connection' => $runtime['connection'],
            'host' => $runtime['host'],
            'port' => $runtime['port'],
            'database' => $runtime['database'],
            'username' => $runtime['username'],
            'password' => $runtime['password'],
        ];

        $test = $tester->test($db);
        if (! $test['ok']) {
            return $test;
        }

        $inspect = $safety->inspect($db);
        if (! $inspect['ok']) {
            return ['ok' => false, 'message' => $inspect['message']];
        }

        return ['ok' => true, 'message' => 'Database is ready.'];
    }

    private function databaseReady(): bool
    {
        return InstallJourney::databaseReady();
    }

    private function adminReady(): bool
    {
        return InstallJourney::adminReady();
    }

    private function suggestedAppUrl(): string
    {
        $scheme = request()->isSecure() ? 'https' : 'http';
        $host = request()->getHttpHost();

        return $scheme.'://'.$host;
    }

    private function rateLimit(Request $request, string $key, int $max = 10): void
    {
        $limiterKey = $key.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($limiterKey, $max)) {
            abort(429, 'Too many attempts. Wait and try again.');
        }
        RateLimiter::hit($limiterKey, 60);
    }
}
