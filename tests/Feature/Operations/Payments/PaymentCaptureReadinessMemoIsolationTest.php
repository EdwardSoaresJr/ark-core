<?php

use App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('feature isolation clears payment readiness memo so take payment can appear after a failed readiness', function (): void {
    // Simulate a prior Feature file that memoized a disconnected readiness payload.
    $reflection = new ReflectionClass(PaymentCaptureReadinessProjection::class);
    $memo = $reflection->getProperty('memo');
    $memo->setAccessible(true);
    $memo->setValue(null, [
        'ready' => false,
        'status' => 'cloud_disconnected',
        'supports_terminal' => false,
        'supports_keyed' => false,
        'supports_portal' => false,
        'devices' => [],
        'public_config' => null,
        'message' => null,
        'provider' => null,
        'boarding_cta' => false,
        'boarding_url' => null,
        'learn_more_url' => null,
        'boarding_authorized' => false,
        'billing_country' => 'US',
    ]);

    expect(app(PaymentCaptureReadinessProjection::class)->current()['ready'])->toBeFalse();

    // Mimic Pest Feature beforeEach + hosted payments bootstrap for the next test.
    PaymentCaptureReadinessProjection::resetMemo();
    enableHostedPlatformPayments();

    Http::fake([
        'https://cloud.test/api/v1/services/payments/readiness' => Http::response(platformPaymentReadinessPayload(), 200),
    ]);

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    $repairOrder = financialCloseoutRepairOrder();
    issueFinalInvoiceFor($repairOrder);

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Take payment', false)
        ->assertSee('>Reader</button>', false);
});
