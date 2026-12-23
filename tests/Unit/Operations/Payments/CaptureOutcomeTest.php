<?php

use App\Ark\Operations\Payments\Capture\CaptureOutcome;

test('processor declines without a transport status are definitive failures', function () {
    $response = [
        'ok' => false,
        'reason_code' => 'card_declined',
        'message' => 'Not sufficient funds',
    ];

    expect(CaptureOutcome::isUncertain($response))->toBeFalse()
        ->and(CaptureOutcome::isDefinitiveFailure($response))->toBeTrue();
});

test('transport failures stay uncertain until reconciled', function () {
    $response = [
        'ok' => false,
        'reason_code' => 'provider_unavailable',
        'message' => 'Card capture is unavailable.',
    ];

    expect(CaptureOutcome::isUncertain($response))->toBeTrue()
        ->and(CaptureOutcome::isDefinitiveFailure($response))->toBeFalse();
});

test('generic rejected responses without a processor status stay uncertain', function () {
    $response = [
        'ok' => false,
        'reason_code' => 'rejected',
        'message' => 'Card capture was rejected.',
    ];

    expect(CaptureOutcome::isUncertain($response))->toBeTrue()
        ->and(CaptureOutcome::isDefinitiveFailure($response))->toBeFalse();
});
