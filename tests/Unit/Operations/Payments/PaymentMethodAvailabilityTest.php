<?php

use App\Ark\Operations\Payments\Capture\PaymentMethodAvailability;

test('terminal and keyed stay unavailable without promoting square shops to ark pay', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => true,
        'status' => 'connected',
        'provider' => 'square',
        'supports_terminal' => false,
        'supports_keyed' => true,
        'devices' => [],
        'boarding_cta' => true,
        'boarding_url' => 'https://example.test/ark-pay',
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['available'])->toBeFalse()
        ->and($availability['terminal']['reason'])->toBe('processor_no_terminal')
        ->and($availability['keyed']['available'])->toBeTrue()
        ->and($availability['ark_pay']['show_cta'])->toBeFalse();
});

test('shops without a processor can open ark pay onboarding when boarding is available', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => false,
        'status' => 'boarding_required',
        'provider' => null,
        'supports_terminal' => false,
        'supports_keyed' => false,
        'devices' => [],
        'boarding_cta' => true,
        'boarding_url' => 'https://example.test/ark-pay',
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['available'])->toBeFalse()
        ->and($availability['terminal']['action'])->toBe('onboard')
        ->and($availability['keyed']['action'])->toBe('onboard')
        ->and($availability['ark_pay']['show_cta'])->toBeTrue()
        ->and($availability['ark_pay']['primary_url'])->toBe('https://example.test/ark-pay');
});

test('forward without terminal support explains capability instead of inviting another application', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => true,
        'status' => 'connected',
        'provider' => 'forward',
        'supports_terminal' => false,
        'supports_keyed' => true,
        'devices' => [],
        'boarding_cta' => false,
        'boarding_url' => null,
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['reason'])->toBe('processor_no_terminal')
        ->and($availability['terminal']['message'])->toContain('not currently supported')
        ->and($availability['ark_pay']['show_cta'])->toBeFalse();
});
