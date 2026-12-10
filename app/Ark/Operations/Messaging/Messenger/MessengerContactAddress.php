<?php

namespace App\Ark\Operations\Messaging\Messenger;

/**
 * Messenger thread identity is Page ID + PSID.
 *
 * Canonical contact_address form: "{pageId}:{psid}".
 * Legacy rows may store a bare PSID; callers pass the shop's connected page
 * when resolving those addresses.
 */
final class MessengerContactAddress
{
    public function __construct(
        public readonly string $pageId,
        public readonly string $psid,
    ) {}

    public static function fromParts(string $pageId, string $psid): ?self
    {
        $pageId = trim($pageId);
        $psid = trim($psid);

        if ($pageId === '' || $psid === '') {
            return null;
        }

        return new self($pageId, $psid);
    }

    /**
     * Parse a stored contact address. Bare PSIDs need an explicit page id.
     */
    public static function parse(string $contactAddress, ?string $fallbackPageId = null): ?self
    {
        $trimmed = trim($contactAddress);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^([^:]+):(.+)$/', $trimmed, $matches) === 1) {
            return self::fromParts($matches[1], $matches[2]);
        }

        if ($fallbackPageId === null || trim($fallbackPageId) === '') {
            return null;
        }

        return self::fromParts($fallbackPageId, $trimmed);
    }

    public function encoded(): string
    {
        return $this->pageId.':'.$this->psid;
    }

    public function isLegacyBarePsid(string $stored): bool
    {
        return ! str_contains(trim($stored), ':');
    }
}
