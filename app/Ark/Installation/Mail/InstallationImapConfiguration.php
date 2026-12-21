<?php

namespace App\Ark\Installation\Mail;

use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Database\SchemaPresence;
use App\Ark\Runtime\HostedRuntime;

/**
 * Standalone mailbox receive settings. Hosted SaaS never reads this mailbox.
 */
final class InstallationImapConfiguration
{
    public function __construct(
        private readonly InstallationImapHostGuard $hostGuard = new InstallationImapHostGuard,
    ) {}

    public function hostedIsolated(): bool
    {
        return HostedRuntime::isHostedProduct();
    }

    public function configured(): bool
    {
        return $this->resolved() !== null;
    }

    /**
     * @return array{
     *     host: string,
     *     port: int,
     *     encryption: string,
     *     username: string,
     *     password: string,
     *     mailbox: string,
     *     password_configured: bool
     * }|null
     */
    public function resolved(): ?array
    {
        if ($this->hostedIsolated() || ! $this->hasColumns()) {
            return null;
        }

        $settings = ShopSettings::current();
        if (! (bool) ($settings->installation_mail_imap_enabled ?? false)) {
            return null;
        }

        $host = trim((string) ($settings->installation_mail_imap_host ?? ''));
        $port = (int) ($settings->installation_mail_imap_port ?: 993);
        $username = trim((string) ($settings->installation_mail_imap_username ?? ''));
        $password = $settings->installation_mail_imap_password;
        $password = is_string($password) ? $password : '';
        $mailbox = trim((string) ($settings->installation_mail_imap_mailbox ?: 'INBOX')) ?: 'INBOX';
        $encryption = strtolower(trim((string) ($settings->installation_mail_imap_encryption ?: 'ssl')));
        if (! in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            $encryption = 'ssl';
        }

        if ($host === '' || $username === '' || $password === '') {
            return null;
        }

        try {
            $this->hostGuard->assertSafe($host, $port);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return [
            'host' => $host,
            'port' => $port,
            'encryption' => $encryption,
            'username' => $username,
            'password' => $password,
            'mailbox' => $mailbox,
            'password_configured' => true,
        ];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     host: string,
     *     port: int,
     *     encryption: string,
     *     username: string,
     *     mailbox: string,
     *     password_configured: bool
     * }
     */
    public function formDefaults(): array
    {
        $settings = ShopSettings::current();

        return [
            'enabled' => (bool) ($settings->installation_mail_imap_enabled ?? false),
            'host' => (string) ($settings->installation_mail_imap_host ?? ''),
            'port' => (int) ($settings->installation_mail_imap_port ?: 993),
            'encryption' => (string) ($settings->installation_mail_imap_encryption ?: 'ssl'),
            'username' => (string) ($settings->installation_mail_imap_username ?? ''),
            'mailbox' => (string) ($settings->installation_mail_imap_mailbox ?: 'INBOX'),
            'password_configured' => filled($settings->installation_mail_imap_password ?? null),
        ];
    }

    private function hasColumns(): bool
    {
        return SchemaPresence::hasTable('shop_settings')
            && SchemaPresence::hasColumn('shop_settings', 'installation_mail_imap_enabled');
    }
}
