<?php

use App\Ark\ShopArchive\ShopArchiveManifest;
use App\Ark\ShopArchive\ShopArchivePortableFieldExporter;
use App\Ark\ShopArchive\ShopArchivePortableFieldRewrap;
use App\Ark\ShopArchive\ShopArchivePortableSecretCodec;
use Illuminate\Encryption\Encrypter;

test('portable secret round trip never embeds source app key', function (): void {
    $sourceKey = base64_encode(random_bytes(32));
    $destinationKey = base64_encode(random_bytes(32));
    $source = new Encrypter(base64_decode($sourceKey), 'AES-256-CBC');
    $destination = new Encrypter(base64_decode($destinationKey), 'AES-256-CBC');

    $transportKey = ShopArchivePortableSecretCodec::generateTransportKey();
    $plain = 'integration-credential-value';
    $laravelCipher = $source->encryptString($plain);

    config(['shop-archive.portable_encrypted_columns' => ['shop_settings' => ['square_access_token']]]);

    $exporter = new ShopArchivePortableFieldExporter($source);
    $exported = $exporter->exportPortableValue($laravelCipher, $transportKey);

    expect(ShopArchivePortableSecretCodec::isPortableEnvelope($exported))->toBeTrue()
        ->and($exported)->not->toContain($sourceKey)
        ->and($exported)->not->toContain('base64:');

    $manifest = ShopArchiveManifest::fromArray([
        'archive_type' => 'ark.portable_shop_archive',
        'format_version' => 1,
        'payload_mode' => 'structured_jsonl',
        'exported_at' => '2026-12-01T12:00:00Z',
        'source_kind' => 'hosted_saas',
        'source_tenant_id' => 't',
        'tables' => [],
        'exclusions_applied' => [],
        'core_format_revision' => '1',
        'portable_secrets' => ShopArchivePortableSecretCodec::manifestBlock($transportKey),
    ]);

    $rewrap = new ShopArchivePortableFieldRewrap($destination);
    $destinationCipher = $rewrap->unwrapToDestination($exported, $manifest);

    expect($destination->decryptString($destinationCipher))->toBe($plain);
});