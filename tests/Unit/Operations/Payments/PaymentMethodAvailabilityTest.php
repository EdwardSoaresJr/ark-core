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
        'learn_more_url' => 'https://example.test/ark-pay/learn',
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['available'])->toBeFalse()
        ->and($availability['terminal']['action'])->toBe('onboard')
        ->and($availability['keyed']['action'])->toBe('onboard')
        ->and($availability['ark_pay']['show_cta'])->toBeTrue()
        ->and($availability['ark_pay']['primary_url'])->toBe('https://example.test/ark-pay')
        ->and($availability['ark_pay']['primary_label'])->toBe('Get started with ARK Pay')
        ->and($availability['ark_pay']['secondary_label'])->toBe('Not now')
        ->and($availability['ark_pay']['learn_more_url'])->toBe('https://example.test/ark-pay/learn');
});

test('offline reader troubleshooting does not advertise onboarding', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => true,
        'status' => 'connected',
        'provider' => 'square',
        'supports_terminal' => true,
        'supports_keyed' => true,
        'devices' => [
            ['device_ref' => 'r1', 'label' => 'Front', 'ready' => false],
        ],
        'boarding_cta' => true,
        'boarding_url' => 'https://example.test/ark-pay',
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['action'])->toBe('troubleshoot')
        ->and($availability['terminal']['message'])->toContain('offline')
        ->and($availability['ark_pay']['show_cta'])->toBeFalse();
});

test('self-hosted shops without boarding destinations do not invent saas links', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => false,
        'status' => 'not_configured',
        'provider' => null,
        'supports_terminal' => false,
        'supports_keyed' => false,
        'devices' => [],
        'boarding_cta' => false,
        'boarding_url' => null,
        'learn_more_url' => null,
        'boarding_authorized' => true,
        'message' => null,
    ]);

    expect($availability['terminal']['action'])->toBe('onboard')
        ->and($availability['ark_pay']['show_cta'])->toBeFalse()
        ->and($availability['ark_pay']['primary_url'])->toBeNull()
        ->and($availability['ark_pay']['learn_more_url'])->toBeNull();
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

test('unauthorized staff see owner guidance without a boarding launch link', function () {
    $availability = PaymentMethodAvailability::fromReadiness([
        'ready' => false,
        'status' => 'boarding_required',
        'provider' => null,
        'supports_terminal' => false,
        'supports_keyed' => false,
        'devices' => [],
        'boarding_cta' => true,
        'boarding_url' => 'https://example.test/ark-pay',
        'learn_more_url' => null,
        'boarding_authorized' => false,
        'message' => null,
    ]);

    expect($availability['ark_pay']['show_cta'])->toBeTrue()
        ->and($availability['ark_pay']['primary_url'])->toBeNull()
        ->and($availability['ark_pay']['body'])->toContain('shop owner or administrator')
        ->and($availability['ark_pay']['secondary_label'])->toBe('Not now');
});
