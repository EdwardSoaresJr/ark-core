<?php

use App\Ark\Installation\Mail\InstallationImapConfiguration;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\Runtime\HostedRuntime;
use App\Models\User;

it('saves inbound mailbox settings without flashing the password', function (): void {
    $admin = User::factory()->create()
        ->assignRole(ArkRole::Admin->value)
        ->givePermissionTo(ArkCapability::SettingsManage->value);

    $this->actingAs($admin)
        ->patch(route('operations.settings.shop.installation-mail.inbound'), [
            'installation_mail_imap_enabled' => '1',
            'installation_mail_imap_host' => '127.0.0.1',
            'installation_mail_imap_port' => 993,
            'installation_mail_imap_encryption' => 'ssl',
            'installation_mail_imap_username' => 'shop',
            'replace_imap_password' => '1',
            'installation_mail_imap_password' => 'imap-secret',
            'installation_mail_imap_mailbox' => 'INBOX',
        ])
        ->assertRedirect(route('operations.settings.shop.edit', ['section' => 'email']))
        ->assertSessionMissing('installation_mail_imap_password');

    $settings = ShopSettings::current()->fresh();
    expect((bool) $settings->installation_mail_imap_enabled)->toBeTrue()
        ->and($settings->installation_mail_imap_host)->toBe('127.0.0.1')
        ->and($settings->installation_mail_imap_password)->toBe('imap-secret')
        ->and(app(InstallationImapConfiguration::class)->configured())->toBeTrue();

    $this->actingAs($admin)
        ->get(route('operations.settings.shop.edit', ['section' => 'email']))
        ->assertOk()
        ->assertSee('Receive email')
        ->assertDontSee('imap-secret');
});

it('keeps hosted products from saving installation mailbox settings', function (): void {
    $catalog = tempnam(sys_get_temp_dir(), 'ark-hosted-tenants-');
    file_put_contents($catalog, '{}');
    $previous = getenv('ARK_HOSTED_TENANTS');
    putenv('ARK_HOSTED_TENANTS='.$catalog);
    $_ENV['ARK_HOSTED_TENANTS'] = $catalog;

    try {
        expect(HostedRuntime::isHostedProduct())->toBeTrue();
        $admin = User::factory()->create()
            ->assignRole(ArkRole::Admin->value)
            ->givePermissionTo(ArkCapability::SettingsManage->value);

        $this->actingAs($admin)
            ->patch(route('operations.settings.shop.installation-mail.inbound'), [
                'installation_mail_imap_enabled' => '1',
                'installation_mail_imap_host' => '127.0.0.1',
                'installation_mail_imap_port' => 993,
                'installation_mail_imap_username' => 'shop',
            ])
            ->assertNotFound();
    } finally {
        if ($previous === false) {
            putenv('ARK_HOSTED_TENANTS');
            unset($_ENV['ARK_HOSTED_TENANTS']);
        } else {
            putenv('ARK_HOSTED_TENANTS='.$previous);
            $_ENV['ARK_HOSTED_TENANTS'] = $previous;
        }
        @unlink($catalog);
    }
});
