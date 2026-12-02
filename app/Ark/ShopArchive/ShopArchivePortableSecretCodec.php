<?php

namespace App\Ark\ShopArchive;

/**
 * Portable Shop Archive secret envelope (v1).
 *
 * Values are NOT plaintext in JSONL and do NOT require the source installation APP_KEY on import.
 * A per-archive transport key lives in manifest.portable_secrets (never the source APP_KEY).
 */
final class ShopArchivePortableSecretCodec
{
    public const PREFIX = 'ark.portable_secret.v1:';

    public const ENVELOPE_VERSION = 1;

    public const CIPHER = 'aes-256-gcm';

    private const IV_BYTES = 12;

    private const KEY_BYTES = 32;

    public static function generateTransportKey(): string
    {
        return random_bytes(self::KEY_BYTES);
    }

    public static function isPortableEnvelope(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    public static function looksLikeLaravelCiphertext(?string $value): bool
    {
        if (! is_string($value) || $value === '') {
            return false;
        }
        if (self::isPortableEnvelope($value)) {
            return false;
        }

        return str_starts_with($value, 'eyJpdiI6');
    }

    public static function encode(string $plaintext, string $transportKey): string
    {
        self::assertTransportKey($transportKey);
        $iv = random_bytes(self::IV_BYTES);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $transportKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );
        if (! is_string($ciphertext)) {
            throw ShopArchiveException::integrityFailure('could not encode portable secret envelope.');
        }

        $envelope = json_encode([
            'v' => self::ENVELOPE_VERSION,
            'iv' => base64_encode($iv),
            'tag' => base64_encode($tag),
            'ct' => base64_encode($ciphertext),
        ], JSON_THROW_ON_ERROR);

        return self::PREFIX.base64_encode($envelope);
    }

    public static function decode(string $encoded, string $transportKey): string
    {
        self::assertTransportKey($transportKey);
        if (! self::isPortableEnvelope($encoded)) {
            throw ShopArchiveException::integrityFailure('value is not a portable secret envelope.');
        }

        $json = base64_decode(substr($encoded, strlen(self::PREFIX)), true);
        if (! is_string($json) || $json === '') {
            throw ShopArchiveException::integrityFailure('portable secret envelope payload is invalid.');
        }

        $envelope = json_decode($json, true);
        if (! is_array($envelope)) {
            throw ShopArchiveException::integrityFailure('portable secret envelope JSON is invalid.');
        }

        if ((int) ($envelope['v'] ?? 0) !== self::ENVELOPE_VERSION) {
            throw ShopArchiveException::integrityFailure('unsupported portable secret envelope version.');
        }

        $iv = base64_decode((string) ($envelope['iv'] ?? ''), true);
        $tag = base64_decode((string) ($envelope['tag'] ?? ''), true);
        $ciphertext = base64_decode((string) ($envelope['ct'] ?? ''), true);
        if (! is_string($iv) || $iv === '' || ! is_string($tag) || ! is_string($ciphertext)) {
            throw ShopArchiveException::integrityFailure('portable secret envelope parts are invalid.');
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $transportKey,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
        );
        if (! is_string($plaintext)) {
            throw ShopArchiveException::integrityFailure('could not decode portable secret envelope.');
        }

        return $plaintext;
    }

    public static function transportKeyFromManifest(ShopArchiveManifest $manifest): ?string
    {
        $block = $manifest->portableSecrets;
        if ($block === null) {
            return null;
        }

        $version = (int) ($block['envelope_version'] ?? 0);
        if ($version !== self::ENVELOPE_VERSION) {
            throw ShopArchiveException::invalidManifest('unsupported portable_secrets.envelope_version.');
        }

        $b64 = (string) ($block['transport_key_b64'] ?? '');
        $key = base64_decode($b64, true);
        if (! is_string($key) || strlen($key) !== self::KEY_BYTES) {
            throw ShopArchiveException::invalidManifest('portable_secrets.transport_key_b64 is invalid.');
        }

        return $key;
    }

  /**
     * @return array{envelope_version: int, transport_key_b64: string, algorithm: string}
     */
    public static function manifestBlock(string $transportKey): array
    {
        self::assertTransportKey($transportKey);

        return [
            'envelope_version' => self::ENVELOPE_VERSION,
            'transport_key_b64' => base64_encode($transportKey),
            'algorithm' => self::CIPHER,
        ];
    }

    private static function assertTransportKey(string $transportKey): void
    {
        if (strlen($transportKey) !== self::KEY_BYTES) {
            throw ShopArchiveException::integrityFailure('portable transport key must be 32 bytes.');
        }
    }
}