<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\ShopDepositPolicyMode;
use App\Ark\Operations\Payments\Capture\PaymentCaptureReadinessProjection;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\PaymentCaptureContextKind;
use App\Ark\Operations\Payments\Capture\PaymentCaptureMethod;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimatePaymentEligibility;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Vehicles\Vehicle;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::reloadCurrent()->update([
        'portal_signature_required' => false,
        'shop_fee_enabled' => false,
        'tax_enabled' => false,
        'deposit_policy_mode' => ShopDepositPolicyMode::Manual->value,
        'deposit_required_before_scheduling' => false,
        'deposit_required_before_ordering_parts' => false,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => false,
    ]);
});

test('labor-only approved estimate requires no deposit and still allows a voluntary payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);

    authorizeDepositPolicyEstimate($concern);

    $policy = app(RepairOrderDepositPolicy::class);
    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh(), 63878);

    expect($policy->approvedAmountCents($repairOrder->fresh()))->toBe(63878)
        ->and($policy->approvedPartsSubtotalCents($repairOrder->fresh()))->toBe(0)
        ->and($policy->requiredDepositCents($repairOrder->fresh()))->toBe(0)
        ->and($eligibility['outstanding_deposit_cents'])->toBe(0)
        ->and($eligibility['voluntary'])->toBeTrue()
        ->and($eligibility['charge_cents'])->toBe(63878)
        ->and($eligibility['scheduling_blocked'])->toBeFalse();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Thank you for approving your estimate.')
        ->assertSee('No deposit is required. You may make an advance payment toward your approved repairs.')
        ->assertDontSee('Continue to pay deposit')
        ->assertDontSee('you’ll pay the deposit on the next step')
        ->assertSee('$638.78')
        ->assertDontSee('needed before we can schedule')
        ->assertDontSee('Nothing left to collect. Another payment is already recorded or still in progress.')
        ->assertDontSee('Step 3 - Pay deposit');

    $approval = ApprovalEvent::query()->sole();
    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk()
        ->assertJsonPath('attempt.amount_cents', 63878);
});

test('approved estimate card capture uses the estimate token session instead of the staff route', function () {
    enableHostedPlatformPayments();
    Http::fake(function (Illuminate\Http\Client\Request $request) {
        if (str_contains($request->url(), '/readiness')) {
            return Http::response(platformPaymentReadinessPayload([
                'provider' => 'forward',
                'supports_terminal' => false,
                'public_config' => [
                    'public_key' => 'test_pkey_example',
                    'environment' => 'sandbox',
                    'elements_sdk_url' => 'https://sandbox-cdn.pci.getfwd.com/sdk/forward.js',
                    'elements_session_url' => '/app/payments/forward/elements-session',
                    'account_id' => 'acct_example',
                ],
            ]), 200);
        }

        if (str_contains($request->url(), '/api/v1/status')) {
            return Http::response([
                'ok' => true,
                'services' => [
                    ['key' => 'voice', 'label' => 'ARK Voice', 'status' => 'not_enabled', 'status_label' => 'Not enabled', 'detail' => null, 'runtime_owner' => 'core'],
                ],
            ], 200);
        }

        return Http::response(['ok' => false], 500);
    });
    PaymentCaptureReadinessProjection::resetMemo();

    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    $html = $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('elements-session')
        ->and($html)->toContain(depositPolicyPlainToken())
        ->and($html)->not->toContain('app/payments/forward/elements-session')
        ->and($html)->not->toContain('app\\/payments\\/forward\\/elements-session');
    expect(preg_match('/portal.{0,12}estimates.{0,80}'.depositPolicyPlainToken().'.{0,12}elements-session/', $html))->toBe(1);
});

test('labor-only estimate does not promise a deposit before authorization', function () {
    fakeHostedPlatformPaymentCapture();
    depositPolicyRepairOrder(laborCents: 63878);

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Approve all services')
        ->assertDontSee('Continue to pay deposit')
        ->assertDontSee('you can pay the requested deposit')
        ->assertDontSee('needed before we can schedule');
});

test('changing shop deposit policy does not rewrite another repair order or its payments', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 20000, partsCents: 15000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 15000])->save();
    app(RecordLedgerEntryAction::class)->recordDeposit($repairOrder->fresh(), 5000, PaymentMethod::Cash);

    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::AutomaticTotal->value,
        'deposit_amount_kind' => 'full',
        'deposit_required_before_scheduling' => true,
    ]);

    expect($repairOrder->fresh()->requested_deposit_cents)->toBe(15000)
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(15000)
        ->and(app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh())['collected_cents'])->toBe(5000);
});

test('manual parts deposit request is outstanding without blocking scheduling', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 20000, partsCents: 15000);
    authorizeDepositPolicyEstimate($concern);

    $repairOrder->forceFill(['requested_deposit_cents' => 15000])->save();

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());

    expect($eligibility['required_deposit_cents'])->toBe(15000)
        ->and($eligibility['outstanding_deposit_cents'])->toBe(15000)
        ->and($eligibility['charge_cents'])->toBe(15000)
        ->and($eligibility['scheduling_blocked'])->toBeFalse()
        ->and($eligibility['state'])->toBe('deposit_requested_outstanding');

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('A deposit of $150.00 has been requested for your approved repairs.')
        ->assertDontSee('required before the approved work can be scheduled');
});

test('automatic parts percentage deposit ignores labor-only estimates', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::AutomaticParts->value,
        'deposit_amount_kind' => 'percent',
        'deposit_percent' => 50,
    ]);

    [$laborOrder] = depositPolicyRepairOrder(laborCents: 63878, token: str_repeat('d', 64));
    $laborOrder->concerns()->first()->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($laborOrder->fresh());

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($laborOrder->fresh()))->toBe(0);

    [$partsOrder] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 20000, token: str_repeat('e', 64), roSuffix: 2);
    $partsOrder->concerns()->first()->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($partsOrder->fresh());

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($partsOrder->fresh()))->toBe(10000);
});

test('automatic total fixed deposit cannot exceed the approved total', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::AutomaticTotal->value,
        'deposit_amount_kind' => 'fixed',
        'deposit_fixed_cents' => 90000,
    ]);

    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(63878);
});

test('partial authorization only requires a deposit against approved work', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $approved] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 8000);
    $declined = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Declined cabin filter',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $declined->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Cabin filter',
        'quantity' => '1.00',
        'unit_price_cents' => 4500,
        'part_cost_cents' => 2000,
    ]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());
    presentCustomerEstimate($repairOrder->fresh());

    $this->post(route('portal.estimates.authorize', ['token' => depositPolicyPlainToken()]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields($repairOrder),
        'concern_dispositions' => [
            $approved->id => RepairOrderConcernDisposition::Approved->value,
            $declined->id => RepairOrderConcernDisposition::Declined->value,
        ],
    ])->assertRedirect();

    $repairOrder->forceFill(['requested_deposit_cents' => 8000])->save();
    $policy = app(RepairOrderDepositPolicy::class);

    expect($policy->approvedPartsSubtotalCents($repairOrder->fresh()))->toBe(8000)
        ->and($policy->requiredDepositCents($repairOrder->fresh()))->toBe(8000);

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Declined cabin filter')
        ->assertSee('Declined');
});

test('scheduling language appears only when shop policy requires a deposit first', function () {
    fakeHostedPlatformPaymentCapture();
    ShopSettings::reloadCurrent()->update(['deposit_required_before_scheduling' => true]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 5000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 5000])->save();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('This deposit is required before the approved work can be scheduled.');
});

test('customers can start a partial voluntary payment without exceeding the remaining balance', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 16000);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Amount to pay')
        ->assertSee('You can pay up to $160.00.');

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
        'amount_cents' => 5000,
    ])->assertOk()
        ->assertJsonPath('attempt.amount_cents', 5000);

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
        'amount_cents' => 16000,
    ])->assertOk()
        ->assertJsonPath('attempt.amount_cents', 5000);

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => depositPolicyPlainToken(),
        'attempt' => PaymentGatewayAttempt::query()->sole()->id,
    ]), ['source_id' => 'cnon:portal-partial'])->assertOk()
        ->assertJsonPath('message', 'Thank you - we received your $50.00 payment.');

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['collected_cents'])->toBe(5000)
        ->and($eligibility['charge_cents'])->toBe(11000)
        ->and($eligibility['voluntary'])->toBeTrue();
});

test('partial required deposit payments stay within the outstanding deposit', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 20000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 20000])->save();
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
        'amount_cents' => 25000,
    ])->assertStatus(422);

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
        'amount_cents' => 7500,
    ])->assertOk()
        ->assertJsonPath('attempt.amount_cents', 7500);
});

test('partial deposit payment leaves the remaining required amount collectible', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 20000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 20000])->save();

    app(RecordLedgerEntryAction::class)->recordDeposit($repairOrder->fresh(), 5000, PaymentMethod::Cash);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['state'])->toBe('deposit_partially_paid')
        ->and($eligibility['outstanding_deposit_cents'])->toBe(15000)
        ->and($eligibility['charge_cents'])->toBe(15000);
});

test('satisfied deposit still allows voluntary payment of the remaining approved balance', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 20000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 20000])->save();
    app(RecordLedgerEntryAction::class)->recordDeposit($repairOrder->fresh(), 20000, PaymentMethod::Cash);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['outstanding_deposit_cents'])->toBe(0)
        ->and($eligibility['voluntary'])->toBeTrue()
        ->and($eligibility['charge_cents'])->toBe(10000);
});

test('a reissued estimate link does not resume another token pending payment', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $replacement = EstimateAccessToken::createForPlainToken($repairOrder, str_repeat('c', 64));
    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder(
        $repairOrder->fresh(),
        accessTokenId: $replacement->id,
    );

    expect($eligibility['state'])->toBe('payment_processing')
        ->and($eligibility['show_payment'])->toBeFalse();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => str_repeat('c', 64)]), [
        'approval_id' => $approval->id,
    ])->assertStatus(422);
});

test('pending estimate payment resumes instead of reporting nothing left to collect', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $first = $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $second = $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    expect($second->json('attempt.id'))->toBe($first->json('attempt.id'))
        ->and(PaymentGatewayAttempt::query()->count())->toBe(1);

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertDontSee('Nothing left to collect. Another payment is already recorded or still in progress.');
});

test('failed and canceled attempts do not consume the collectible balance', function (PaymentGatewayAttemptStatus $status) {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $first = $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    PaymentGatewayAttempt::query()->whereKey($first->json('attempt.id'))->update([
        'status' => $status->value,
    ]);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['state'])->toBe('payment_failed_or_canceled')
        ->and($eligibility['headline'])->toBe('The last payment did not complete.')
        ->and($eligibility['action_label'])->toContain('Pay toward approved repairs')
        ->and($eligibility['action_label'])->not->toContain('Pay deposit');

    $retry = $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    expect($retry->json('attempt.id'))->not->toBe($first->json('attempt.id'))
        ->and((int) $retry->json('attempt.amount_cents'))->toBe(63878);
})->with([
    PaymentGatewayAttemptStatus::Failed,
    PaymentGatewayAttemptStatus::Canceled,
]);

test('completed payment cannot be charged twice', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $first = $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $this->postJson(route('portal.estimates.deposits.complete', [
        'token' => depositPolicyPlainToken(),
        'attempt' => $first->json('attempt.id'),
    ]), ['source_id' => 'cnon:portal-deposit'])->assertOk();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertStatus(422);

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertDontSee('Nothing left to collect. Another payment is already recorded or still in progress.');
});

test('repair order policy override wins over the shop default', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::AutomaticTotal->value,
        'deposit_amount_kind' => 'full',
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill([
        'deposit_policy_override' => ShopDepositPolicyMode::None->value,
    ])->save();

    expect(app(RepairOrderDepositPolicy::class)->mode($repairOrder->fresh()))->toBe(ShopDepositPolicyMode::None)
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(0);
});

test('online payments unavailable state does not invent a collect restriction', function () {
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['state'])->toBe('online_payments_unavailable')
        ->and($eligibility['show_payment'])->toBeFalse()
        ->and($eligibility['required_deposit_cents'])->toBe(0)
        ->and($eligibility['body'])->toContain("We'll be in touch to coordinate your repairs.");

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Thank you for approving your estimate.')
        ->assertSee("We'll be in touch to coordinate your repairs.")
        ->assertDontSee('Thanks - your estimate choices are already with us.')
        ->assertDontSee('needed before we can schedule')
        ->assertDontSee('Nothing left to collect. Another payment is already recorded or still in progress.');
});

test('signed estimate links remain required for authorization and payment', function () {
    fakeHostedPlatformPaymentCapture();
    [, , $concern] = depositPolicyRepairOrder(laborCents: 10000);
    authorizeDepositPolicyEstimate($concern);

    $this->post(route('portal.estimates.authorize', ['token' => str_repeat('z', 64)]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields(),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertNotFound();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => str_repeat('z', 64)]), [
        'approval_id' => 1,
    ])->assertNotFound();
});

test('expired estimate links cannot authorize or collect payment', function () {
    fakeHostedPlatformPaymentCapture();
    [, $token] = depositPolicyRepairOrder(laborCents: 10000);
    $token->forceFill(['expires_at' => now()->subMinute()])->save();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertNotFound();
    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => 1,
    ])->assertNotFound();
});

test('tax and fees stay in the approved collectible total', function () {
    fakeHostedPlatformPaymentCapture();
    ShopSettings::reloadCurrent()->update([
        'tax_enabled' => true,
        'default_tax_rate' => '10.000',
        'taxable_parts' => true,
        'taxable_labor' => false,
        'shop_fee_enabled' => true,
        'shop_fee_mode' => 'percent',
        'shop_fee_rate' => '5.000',
        'shop_fee_applies_to' => 'both',
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 5000);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());
    presentCustomerEstimate($repairOrder->fresh());
    authorizeDepositPolicyEstimate($concern);

    $approved = app(RepairOrderDepositPolicy::class)->approvedAmountCents($repairOrder->fresh());
    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());

    expect($approved)->toBeGreaterThan(15000)
        ->and($eligibility['charge_cents'])->toBe($approved)
        ->and($eligibility['required_deposit_cents'])->toBe(0)
        ->and($eligibility['approved_parts_cents'])->toBeGreaterThan(0);
});

test('standing discounts remain in the approved collectible total', function () {
    fakeHostedPlatformPaymentCapture();
    $settings = ShopSettings::reloadCurrent();
    $settings->update([
        'customer_types' => collect($settings->storedCustomerTypeRows())
            ->map(function (array $row) use ($settings): array {
                if (($row['name'] ?? '') === 'Retail') {
                    $row['discount_type'] = 'labor';
                    $row['discount_amount'] = '10.00';
                }

                return $settings->normalizeStoredCustomerTypeRow($row);
            })
            ->all(),
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 10000);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());
    presentCustomerEstimate($repairOrder->fresh());
    authorizeDepositPolicyEstimate($concern);

    $approved = app(RepairOrderDepositPolicy::class)->approvedAmountCents($repairOrder->fresh());
    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());

    expect($approved)->toBeLessThan(10000)
        ->and($approved)->toBeGreaterThan(0)
        ->and($eligibility['charge_cents'])->toBe($approved)
        ->and($eligibility['required_deposit_cents'])->toBe(0);
});

test('estimate snapshot totals stay unchanged after portal approval', function () {
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    $revisionId = (int) $repairOrder->fresh()->current_presentation_revision_id;
    $before = (int) data_get(\App\Ark\Operations\Presentation\EstimatePresentationRevision::query()->find($revisionId)?->snapshot_json, 'totals.total_cents');
    authorizeDepositPolicyEstimate($concern);
    $after = (int) data_get(\App\Ark\Operations\Presentation\EstimatePresentationRevision::query()->find($revisionId)?->snapshot_json, 'totals.total_cents');

    expect($before)->toBe(63878)
        ->and($after)->toBe(63878)
        ->and(app(RepairOrderDepositPolicy::class)->approvedPartsSubtotalCents($repairOrder->fresh()))->toBe(0);
});

test('saving shop deposit policy persists mode and scheduling independence', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(\App\Models\User::factory()->create()->assignRole(\App\Ark\Runtime\Authorization\ArkRole::Admin->value));

    $this->patch(route('operations.settings.shop.deposits.update'), [
        'default_deposit_enabled' => '1',
        'default_deposit_include_parts' => '1',
        'default_deposit_include_diagnostics' => '0',
        'deposit_policy_mode' => 'manual',
        'deposit_amount_kind' => 'full',
        'deposit_required_before_scheduling' => '0',
        'deposit_required_before_ordering_parts' => '0',
        'deposit_required_before_starting_repairs' => '0',
    ])->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = ShopSettings::reloadCurrent();
    expect($settings->depositPolicyMode()->value)->toBe('manual')
        ->and($settings->depositRequiredBeforeScheduling())->toBeFalse();
});

test('repair order deposit policy override can be saved without rewriting other orders', function () {
    [$repairOrder] = depositPolicyRepairOrder(laborCents: 10000);
    [$other] = depositPolicyRepairOrder(laborCents: 12000, token: str_repeat('f', 64), roSuffix: 3);
    $this->actingAs(\App\Models\User::factory()->create()->assignRole(\App\Ark\Runtime\Authorization\ArkRole::Admin->value));

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_policy_override' => 'none',
        'requested_deposit' => '0',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect();

    expect($repairOrder->fresh()->deposit_policy_override)->toBe('none')
        ->and($other->fresh()->deposit_policy_override)->toBeNull()
        ->and($other->fresh()->requested_deposit_cents)->toBeNull();
});

test('scheduling stays available when the shop does not require a deposit first', function () {
    ShopSettings::reloadCurrent()->update(['appointments_enabled' => true]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $advisor = actingAsLearnCurrentAdvisor();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.appointments.store', $repairOrder), [
            'starts_at' => now()->addDay()->format('Y-m-d').'T08:00',
            'duration_minutes' => 60,
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder));

    expect(\App\Ark\Operations\Appointments\Appointment::query()->where('repair_order_id', $repairOrder->id)->exists())->toBeTrue();
});

test('scheduling is blocked only when policy requires an outstanding deposit first', function () {
    ShopSettings::reloadCurrent()->update([
        'appointments_enabled' => true,
        'deposit_required_before_scheduling' => true,
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 5000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 5000])->save();
    $advisor = actingAsLearnCurrentAdvisor();

    $this->actingAs($advisor)
        ->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.appointments.store', $repairOrder), [
            'starts_at' => now()->addDay()->format('Y-m-d').'T09:00',
            'duration_minutes' => 60,
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder))
        ->assertSessionHas('error');

    expect(\App\Ark\Operations\Appointments\Appointment::query()->where('repair_order_id', $repairOrder->id)->exists())->toBeFalse();
});

test('beginning repairs is blocked only when policy requires an outstanding deposit', function () {
    ShopSettings::reloadCurrent()->update(['deposit_required_before_starting_repairs' => true]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 5000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill([
        'requested_deposit_cents' => 5000,
        'status' => RepairOrderStatus::Approved,
    ])->save();

    $reason = app(\App\Ark\Operations\RepairOrders\RepairOrderLifecycleTransition::class)
        ->blockingReason($repairOrder->fresh(), RepairOrderStatus::InProgress);

    expect($reason)->toBe('Collect the required deposit before beginning repairs on this repair order.');

    ShopSettings::reloadCurrent()->update(['deposit_required_before_starting_repairs' => false]);
    expect(app(\App\Ark\Operations\Financial\RepairOrderDepositRequirementGuard::class)
        ->repairStartBlockedReason($repairOrder->fresh()))->toBeNull();
});

test('ordering parts is blocked only when policy requires an outstanding deposit', function () {
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 5000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill([
        'requested_deposit_cents' => 5000,
        'deposit_required_before_ordering_parts' => true,
    ])->save();

    expect(app(\App\Ark\Operations\Financial\RepairOrderDepositRequirementGuard::class)
        ->partsOrderingBlockedReason($repairOrder->fresh()))
        ->toBe('Collect the required deposit before ordering parts for this repair order.');

    $repairOrder->forceFill(['deposit_required_before_ordering_parts' => false])->save();
    expect(app(\App\Ark\Operations\Financial\RepairOrderDepositRequirementGuard::class)
        ->partsOrderingBlockedReason($repairOrder->fresh()))->toBeNull();
});

test('partial and paid portal pages keep one payment status instead of repeating approval copy', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 16000);
    authorizeDepositPolicyEstimate($concern);

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Thank you for approving your estimate.')
        ->assertSee('Advance payment', false)
        ->assertDontSee('Deposit due', false);

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        5000,
        PaymentMethod::Cash,
    );

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Partial payment received')
        ->assertSee('$110.00 remaining')
        ->assertDontSee('Thank you for approving your estimate.')
        ->assertDontSee('No deposit is required. You may make an advance payment toward your approved repairs.');

    app(RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        11000,
        PaymentMethod::Cash,
    );

    $html = $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Payment received')
        ->assertSee('we received your $160.00 payment')
        ->assertSee('has your approval and payment')
        ->assertDontSee('Thank you — this approved estimate is paid in full.')
        ->getContent();

    expect(substr_count($html, 'Payment received'))->toBe(1);
});

test('required deposit mobile bar labels the outstanding amount as deposit due', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 12000, partsCents: 20000);
    authorizeDepositPolicyEstimate($concern);
    $repairOrder->forceFill(['requested_deposit_cents' => 20000])->save();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('Deposit due', false)
        ->assertSee('Pay requested deposit')
        ->assertDontSee('Amount available', false);
});

test('approved portal layout keeps one contact panel and no stepper', function () {
    fakeHostedPlatformPaymentCapture();
    [, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    $html = $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('portal-estimate-pay', false)
        ->assertSee('portal-estimate-mobile-bar', false)
        ->assertDontSee('portal-estimate-stepper', false)
        ->assertDontSee('Step 3 - Pay deposit')
        ->getContent();

    expect(substr_count($html, 'Questions?'))->toBe(1);
});

test('pending payment page reports processing instead of a catch-all collect error', function () {
    fakeHostedPlatformPaymentCapture();
    [, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $this->get(route('portal.estimates.show', ['token' => depositPolicyPlainToken()]))
        ->assertOk()
        ->assertSee('A payment is in progress.')
        ->assertSee('Continue payment')
        ->assertSee('portal-estimate-deposit', false)
        ->assertDontSee('Nothing left to collect. Another payment is already recorded or still in progress.');
});

test('automatic mixed percentages use approved parts and labor independently', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::Automatic->value,
        'deposit_amount_kind' => 'percent',
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 25,
        'deposit_include_tax_and_fees' => false,
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 20000, partsCents: 10000);
    authorizeDepositPolicyEstimate($concern);

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(15000);
});

test('minimum deposit does not create a required deposit when the eligible base is zero', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::Automatic->value,
        'deposit_amount_kind' => 'percent',
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 0,
        'deposit_min_amount_cents' => 5000,
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(0);
});

test('legacy automatic parts percentage still ignores labor-only estimates', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::AutomaticParts->value,
        'deposit_amount_kind' => 'percent',
        'deposit_percent' => 50,
    ]);
    [$laborOrder] = depositPolicyRepairOrder(laborCents: 63878, token: str_repeat('g', 64), roSuffix: 4);
    $laborOrder->concerns()->first()->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($laborOrder->fresh());

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($laborOrder->fresh()))->toBe(0);
});

test('authorization freezes the required deposit against later shop setting changes', function () {
    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::Automatic->value,
        'deposit_amount_kind' => 'percent',
        'deposit_parts_percent' => 50,
        'deposit_labor_percent' => 0,
    ]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 10000, partsCents: 20000);
    authorizeDepositPolicyEstimate($concern);

    expect($repairOrder->fresh()->required_deposit_snapshot_cents)->toBe(10000);

    ShopSettings::reloadCurrent()->update([
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 100,
    ]);

    expect(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(10000);
});

test('voluntary advances can be turned off without creating a required deposit', function () {
    fakeHostedPlatformPaymentCapture();
    ShopSettings::reloadCurrent()->update(['deposit_voluntary_advances_enabled' => false]);
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['required_deposit_cents'])->toBe(0)
        ->and($eligibility['voluntary'])->toBeFalse()
        ->and($eligibility['charge_cents'])->toBe(0)
        ->and($eligibility['show_payment'])->toBeFalse();
});

test('expired estimate payment reservations release collectible capacity', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $token->forceFill(['expires_at' => now()->subMinute()])->save();

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['reserved_cents'])->toBe(0)
        ->and(PaymentGatewayAttempt::query()->sole()->status)->toBe(PaymentGatewayAttemptStatus::Canceled);
});

test('an in-progress estimate capture and matching gateway attempt reserve the amount once', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $gateway = PaymentGatewayAttempt::query()->sole();
    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) $gateway->public_id,
        'idempotency_key' => (string) $gateway->idempotency_key,
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $gateway->amount_cents,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Pending,
        'initiated_at' => now(),
    ]);

    $reserved = app(RepairOrderCollectionReservation::class)->reservedCents($repairOrder->fresh());
    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());

    expect($reserved)->toBe((int) $gateway->amount_cents)
        ->and($eligibility['state'])->toBe('payment_processing')
        ->and($eligibility['show_payment'])->toBeTrue()
        ->and($eligibility['charge_cents'])->toBe((int) $gateway->amount_cents);
});

test('expired estimate reservations release a pending capture that never reached the processor', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, $token, $concern] = depositPolicyRepairOrder(laborCents: 63878);
    authorizeDepositPolicyEstimate($concern);
    $approval = ApprovalEvent::query()->sole();

    $this->postJson(route('portal.estimates.deposits.store', ['token' => depositPolicyPlainToken()]), [
        'approval_id' => $approval->id,
    ])->assertOk();

    $gateway = PaymentGatewayAttempt::query()->sole();
    PaymentCaptureAttempt::query()->create([
        'public_id' => (string) $gateway->public_id,
        'idempotency_key' => (string) $gateway->idempotency_key,
        'repair_order_id' => $repairOrder->id,
        'customer_id' => $repairOrder->customer_id,
        'amount_cents' => $gateway->amount_cents,
        'currency' => 'USD',
        'context_kind' => PaymentCaptureContextKind::Payment,
        'capture_method' => PaymentCaptureMethod::Keyed,
        'status' => PaymentCaptureAttemptStatus::Pending,
        'initiated_at' => now(),
    ]);

    $token->forceFill(['expires_at' => now()->subMinute()])->save();

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['reserved_cents'])->toBe(0)
        ->and(PaymentGatewayAttempt::query()->sole()->status)->toBe(PaymentGatewayAttemptStatus::Canceled)
        ->and(PaymentCaptureAttempt::query()->sole()->status)->toBe(PaymentCaptureAttemptStatus::Cancelled);
});

test('staff can save mixed repair order deposit percentages', function () {
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 20000, partsCents: 10000);
    authorizeDepositPolicyEstimate($concern);
    $this->actingAs(\App\Models\User::factory()->create()->assignRole(\App\Ark\Runtime\Authorization\ArkRole::Admin->value));

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_action' => 'custom_percent',
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 25,
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect();

    expect($repairOrder->fresh()->deposit_policy_override)->toBe('automatic')
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(15000);
});

test('saving automatic deposit settings persists parts and labor percentages', function () {
    $this->actingAs(\App\Models\User::factory()->create()->assignRole(\App\Ark\Runtime\Authorization\ArkRole::Admin->value));

    $this->patch(route('operations.settings.shop.deposits.update'), [
        'default_deposit_enabled' => '1',
        'default_deposit_include_parts' => '1',
        'default_deposit_include_diagnostics' => '0',
        'deposit_policy_mode' => 'automatic',
        'deposit_amount_kind' => 'percent',
        'deposit_parts_percent' => '50',
        'deposit_labor_percent' => '25',
        'deposit_required_before_scheduling' => '0',
        'deposit_required_before_ordering_parts' => '1',
        'deposit_required_before_starting_repairs' => '0',
        'deposit_voluntary_advances_enabled' => '1',
    ])->assertRedirect()
        ->assertSessionHasNoErrors();

    $settings = ShopSettings::reloadCurrent();
    expect($settings->depositCollectionMode()->value)->toBe('automatic')
        ->and($settings->depositPartsPercent())->toBe(50)
        ->and($settings->depositLaborPercent())->toBe(25)
        ->and($settings->depositRequiredBeforeOrderingParts())->toBeTrue();
});

test('refunds restore collectible voluntary balance', function () {
    fakeHostedPlatformPaymentCapture();
    [$repairOrder, , $concern] = depositPolicyRepairOrder(laborCents: 20000);
    authorizeDepositPolicyEstimate($concern);
    $ledger = app(RecordLedgerEntryAction::class);
    $ledger->recordDeposit($repairOrder->fresh(), 20000, PaymentMethod::Cash);
    $ledger->recordDepositRefund($repairOrder->fresh(), 5000);

    $eligibility = app(PortalEstimatePaymentEligibility::class)->forRepairOrder($repairOrder->fresh());
    expect($eligibility['charge_cents'])->toBe(5000)
        ->and($eligibility['voluntary'])->toBeTrue();
});

/**
 * @return array{0: RepairOrder, 1: EstimateAccessToken, 2: RepairOrderConcern}
 */
function depositPolicyRepairOrder(
    int $laborCents,
    int $partsCents = 0,
    ?string $token = null,
    int $roSuffix = 1,
): array {
    $customer = Customer::query()->create([
        'first_name' => 'Morgan',
        'last_name' => 'Brown',
        'phone' => '555-0188',
        'email' => 'deposit-policy-'.$roSuffix.'@example.test',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
        'vin' => '2HGFC2F59JH00000'.$roSuffix,
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'Noise when braking',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Brake inspection',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Brake labor',
        'quantity' => '1.00',
        'unit_price_cents' => $laborCents,
    ]);
    if ($partsCents > 0) {
        RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $concern->id,
            'type' => RepairOrderLineType::Part,
            'description' => 'Brake pads',
            'quantity' => '1.00',
            'unit_price_cents' => $partsCents,
            'part_cost_cents' => (int) round($partsCents / 2),
        ]);
    }

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());
    presentCustomerEstimate($repairOrder->fresh());
    $plain = $token ?? depositPolicyPlainToken();
    $access = EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    return [$repairOrder->fresh(['customer', 'vehicle', 'concerns.lines']), $access, $concern];
}

function depositPolicyPlainToken(): string
{
    return str_repeat('b', 64);
}

function authorizeDepositPolicyEstimate(RepairOrderConcern $concern): void
{
    test()->post(route('portal.estimates.authorize', ['token' => depositPolicyPlainToken()]), [
        'confirmed_name' => 'Morgan Brown',
        ...portalPresentationFields($concern->repairOrder),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();
}
