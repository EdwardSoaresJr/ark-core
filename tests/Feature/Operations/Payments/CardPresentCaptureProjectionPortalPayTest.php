<?php

use App\Ark\Operations\Payments\CardPresentCaptureProjection;
use App\Ark\Platform\Payments\ArkPaymentsClient;
use App\Ark\Platform\Payments\ManagedPaymentsGate;

function fakePlatformCaptureGate(): void
{
    $gate = Mockery::mock(ManagedPaymentsGate::class);
    $gate->shouldReceive('connected')->andReturn(true);
    $gate->shouldReceive('captureEnabled')->andReturn(true);
    app()->instance(ManagedPaymentsGate::class, $gate);
}

it('enables portal pay for Square Web Payments readiness', function () {
    fakePlatformCaptureGate();

    $client = Mockery::mock(ArkPaymentsClient::class);
    $client->shouldReceive('readiness')->andReturn([
        'status' => 'connected',
        'supports_portal' => true,
        'supports_keyed' => true,
        'supports_terminal' => false,
        'public_config' => [
            'application_id' => 'sandbox-sq0idb',
            'location_id' => 'LXXXX',
            'environment' => 'sandbox',
            'web_payments_sdk_url' => 'https://sandbox.web.squarecdn.com/v1/square.js',
        ],
    ]);

    $projection = new CardPresentCaptureProjection($client);

    expect($projection->portalPayEnabled())->toBeTrue()
        ->and($projection->publicConfig()['applicationId'])->toBe('sandbox-sq0idb')
        ->and($projection->publicConfig()['locationId'])->toBe('LXXXX');
});

it('enables portal pay for hosted Elements readiness without Square ids', function () {
    fakePlatformCaptureGate();

    $client = Mockery::mock(ArkPaymentsClient::class);
    $client->shouldReceive('readiness')->andReturn([
        'status' => 'connected',
        'supports_portal' => true,
        'supports_keyed' => true,
        'supports_terminal' => false,
        'provider' => 'forward',
        'public_config' => [
            'public_key' => 'test_pkey_example',
            'environment' => 'sandbox',
            'elements_sdk_url' => 'https://sandbox-cdn.pci.getfwd.com/sdk/forward.js',
            'elements_session_url' => '/app/payments/forward/elements-session',
            'account_id' => 'acct_example',
        ],
    ]);

    $projection = new CardPresentCaptureProjection($client);
    $config = $projection->publicConfig();

    expect($projection->portalPayEnabled())->toBeTrue()
        ->and($config['applicationId'])->toBe('')
        ->and($config['locationId'])->toBe('')
        ->and($config['publicKey'])->toBe('test_pkey_example')
        ->and($config['elementsSdkUrl'])->toContain('forward.js')
        ->and($config['elementsSessionUrl'])->toBe('/app/payments/forward/elements-session');
});

it('keeps portal pay disabled when Elements public key is missing', function () {
    fakePlatformCaptureGate();

    $client = Mockery::mock(ArkPaymentsClient::class);
    $client->shouldReceive('readiness')->andReturn([
        'status' => 'connected',
        'supports_portal' => true,
        'supports_keyed' => true,
        'public_config' => [
            'elements_sdk_url' => 'https://sandbox-cdn.pci.getfwd.com/sdk/forward.js',
            'elements_session_url' => '/app/payments/forward/elements-session',
        ],
    ]);

    expect((new CardPresentCaptureProjection($client))->portalPayEnabled())->toBeFalse();
});
