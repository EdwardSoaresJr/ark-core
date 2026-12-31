<?php

namespace Tests;

use App\Ark\Install\InstallationState;
use App\Ark\Operations\RepairOrders\RepairOrderReadCache;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Settings\ShopSettingsSchema;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AssertDisposableTestDatabase;
use Tests\Support\TestEnvironment;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $owned = TestEnvironment::ownedEngine() ?? TestEnvironment::phpUnitOwnedEngine();
        TestEnvironment::initialize($owned);
        $app = require dirname(__DIR__).'/bootstrap/app.php';
        TestEnvironment::configureApplication($app, $owned);
        $this->traitsUsedByTest = class_uses_recursive(static::class);
        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        AssertDisposableTestDatabase::reconcilePhpUnitEnvironmentIntoProcess();

        parent::setUp();

        $this->withoutVite();
        $this->app->bind(
            \App\Ark\Operations\Documents\PdfRenderer::class,
            \Tests\Support\TestingFakePdfRenderer::class,
        );
        \App\Ark\Operations\Inspections\DefaultInspectionTemplateCatalog::forgetSeededCache();

        // Production defaults the write gate off; Core Pest is standalone (empty allowlist) with the gate on.
        config([
            'ark-communications.canonical_authority' => true,
            'ark-communications.canonical_authority_tenants' => [],
        ]);

        // Existing suites assume a running shop - not the first-run wizard.
        InstallationState::markInstalled();

        try {
            if (! Schema::hasTable('shop_settings')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        ShopSettings::forgetCurrent();
        ShopSettingsSchema::flush();
        RepairOrderReadCache::beginUnitOfWork();

        $settings = ShopSettings::current();
        $updates = [
            'learn_training_gate_enabled' => false,
            'telephony_call_flow' => array_merge(
                ShopSettings::defaultTelephonyCallFlow(),
                ['comms_attention_gate_enabled' => false],
            ),
        ];

        if (! filled($settings->shop_timezone)) {
            $updates['shop_timezone'] = ShopSettings::INSTALL_DEFAULT_TIMEZONE;
        }

        $settings->update($updates);
        ShopDisplayTimezone::apply();
    }
}
