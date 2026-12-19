<?php

namespace App\Ark\Installation\Mail;

/**
 * Blocks IMAP hosts that target cloud metadata or link-local admin endpoints.
 * Private LAN mail servers remain allowed for self-hosted shops.
 */
final class InstallationImapHostGuard
{
    /** @var list<int> */
    private const ALLOWED_PORTS = [143, 993];

    public function __construct(
        private readonly InstallationMailHostGuard $smtpGuard = new InstallationMailHostGuard,
    ) {}

    public function assertSafe(string $host, int $port): void
    {
        $host = strtolower(trim($host));
        if ($host === '') {
            throw new \InvalidArgumentException('IMAP hostname is required.');
        }

        if (str_contains($host, '/') || str_contains($host, '\\') || str_contains($host, ' ')) {
            throw new \InvalidArgumentException('IMAP hostname is invalid.');
        }

        if (! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new \InvalidArgumentException('IMAP port must be 143 or 993.');
        }

        try {
            $this->smtpGuard->assertSafe($host, 587);
        } catch (\InvalidArgumentException $exception) {
            throw new \InvalidArgumentException(str_replace('SMTP', 'IMAP', $exception->getMessage()), 0, $exception);
        }
    }
}
