<?php

use App\Ark\Install\InstallDraft;
use App\Ark\Install\InstallationState;
use Illuminate\Support\Facades\File;

test('installer shows import upload after database when journey is import', function (): void {
    InstallationState::resetForTests();
    InstallDraft::clear();
    $installRoot = storage_path('app/install');
    if (! is_dir($installRoot)) {
        mkdir($installRoot, 0755, true);
    }

    InstallDraft::merge([
        'setup_journey' => 'import',
        'db_tested' => true,
        'app_url' => 'http://localhost',
        'db_host' => '127.0.0.1',
        'db_port' => 3306,
        'db_database' => 'ark',
        'db_username' => 'root',
    ]);

    $this->get(route('install.import'))
        ->assertOk()
        ->assertSee('Import existing ARK shop');
})->skip(fn (): bool => InstallationState::isInstalled(), 'Skip when install lock is present');

afterEach(function (): void {
    $path = InstallDraft::path();
    if (is_file($path)) {
        File::delete($path);
    }
});