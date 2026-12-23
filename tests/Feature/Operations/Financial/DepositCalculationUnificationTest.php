<?php

use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Events\OperationalEvent;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\Financial\RepairOrderDefaultDepositCalculator;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Operations\Financial\ShopDepositPolicyMode;
use App\Ark\Operations\Payments\CustomerDocumentAccessToken;
use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

test('manual clutch suggestion matches the reviewed parts and tax breakdown while required deposit stays zero', function () {
    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => null,
        'deposit_parts_percent' => null,
        'deposit_labor_percent' => null,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
        'default_deposit_diagnostic_labor_category_keys' => ['diagnostic'],
    ]);

    $repairOrder = clutchDepositRepairOrder();
    $suggested = app(RepairOrderDefaultDepositCalculator::class)->forRepairOrder($repairOrder);
    $policy = app(RepairOrderDepositPolicy::class);

    expect($suggested->totalCents)->toBe(67082)
        ->and($suggested->partsCents)->toBe(67082)
        ->and($suggested->diagnosticsCents)->toBe(0)
        ->and($policy->suggestedDepositCents($repairOrder))->toBe(67082)
        ->and($policy->requiredDepositCents($repairOrder))->toBe(0)
        ->and($policy->outstandingRequiredDepositCents($repairOrder))->toBe(0)
        ->and(app(RepairOrderDepositRecordingGuard::class)->remainingSuggestedDepositCents($repairOrder))->toBe(67082);
});

test('manual and automatic collection use the same suggested calculation for the same financial inputs', function () {
    $repairOrder = mixedDepositRepairOrder();

    ShopSettings::current()->update([
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
        'deposit_policy_mode' => ShopDepositPolicyMode::Manual->value,
        'deposit_amount_kind' => 'percent',
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 50,
        'deposit_include_tax_and_fees' => false,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => false,
    ]);

    $manualSuggested = app(RepairOrderDepositPolicy::class)->suggestedDepositCents($repairOrder->fresh(['lines.concern', 'customer']));
    $manualRequired = app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh());

    ShopSettings::reloadCurrent()->update([
        'deposit_policy_mode' => ShopDepositPolicyMode::Automatic->value,
    ]);

    $automaticSuggested = app(RepairOrderDepositPolicy::class)->suggestedDepositCents($repairOrder->fresh(['lines.concern', 'customer']));

    expect($manualSuggested)->toBe(20000)
        ->and($manualRequired)->toBe(0)
        ->and($automaticSuggested)->toBe(20000);
});

test('labor-only diagnostics discounts taxes fees and line exclusions stay on the shared calculator', function () {
    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => ShopDepositPolicyMode::Manual->value,
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 0,
        'deposit_include_tax_and_fees' => true,
        'default_deposit_enabled' => true,
        'default_deposit_include_diagnostics' => true,
        'default_deposit_diagnostic_labor_category_keys' => ['diagnostic'],
    ]);

    $laborOnly = laborOnlyDepositRepairOrder();
    $diagnostic = diagnosticDepositRepairOrder();
    $discounted = discountedPartsDepositRepairOrder();

    expect(app(RepairOrderDefaultDepositCalculator::class)->forRepairOrder($laborOnly)->totalCents)->toBe(0)
        ->and(app(RepairOrderDefaultDepositCalculator::class)->forRepairOrder($diagnostic)->diagnosticsCents)->toBeGreaterThan(0)
        ->and(app(RepairOrderDefaultDepositCalculator::class)->forRepairOrder($discounted)->partsCents)->toBe(10800);

    $workspace = app(RepairOrderDefaultDepositCalculator::class)->workspaceLines($laborOnly);
    expect(collect($workspace)->firstWhere('category', 'labor')?->includedByDefault)->toBeFalse();
});

test('repair order deposit summary distinguishes suggested required and remaining collectible amounts', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => null,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
        'default_deposit_diagnostic_labor_category_keys' => ['diagnostic'],
    ]);

    $repairOrder = clutchDepositRepairOrder();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Suggested deposit')
        ->assertSee('$670.82')
        ->assertSee('Not requested')
        ->assertSee('Manage deposit')
        ->assertSee('Deposit preview')
        ->assertSee('Recommended total')
        ->assertSee('not authorized')
        ->assertSee('100% parts, 0% labor')
        ->assertSee('Request deposit')
        ->assertDontSee('Update deposit')
        ->assertSee('Collect deposit / advance')
        ->assertDontSee('Remaining collectible')
        ->assertDontSee('data-ops-deposit-breakdown-open', false)
        ->assertDontSee('Deposit line breakdown')
        ->assertDontSee('Calculated deposit')
        ->assertDontSee('Deposit policy for this repair order');

    $workspace = app(RepairOrderDefaultDepositCalculator::class)->workspaceLines($repairOrder);
    $includedCents = collect($workspace)->where('includedByDefault', true)->sum('amountCents');
    $withoutFlywheelCents = collect($workspace)
        ->where('includedByDefault', true)
        ->reject(fn ($line) => $line->description === 'Clutch flywheel')
        ->sum('amountCents');

    expect($includedCents)->toBe(67082)
        ->and($withoutFlywheelCents)->toBe(46064);
});

test('saving a custom fixed amount does not request the deposit', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => null,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
    ]);

    $repairOrder = clutchDepositRepairOrder();

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'save',
        'deposit_action' => 'custom_fixed',
        'requested_deposit' => '250.00',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect();

    expect($repairOrder->fresh()->deposit_fixed_cents)->toBe(25000)
        ->and($repairOrder->fresh()->requested_deposit_cents)->toBeNull()
        ->and(app(RepairOrderDepositPolicy::class)->suggestedDepositCents($repairOrder->fresh(['lines.concern', 'customer'])))->toBe(25000)
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(0);
});

test('waiving a deposit is explicit and recorded on the repair order timeline', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    $repairOrder = clutchDepositRepairOrder();

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'save',
        'deposit_action' => 'waive',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect()
        ->assertSessionHas('status', 'Deposit waived for this repair order. The customer was not notified, and no payment was collected.')
        ->assertSessionHas('status_tone', 'success');

    expect($repairOrder->fresh()->deposit_policy_override)->toBe('none')
        ->and($repairOrder->fresh()->requested_deposit_cents)->toBe(0)
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(0)
        ->and(OperationalEvent::query()
            ->where('event_name', OperationalEventName::RepairOrderDepositWaived->value)
            ->where('aggregate_id', $repairOrder->id)
            ->where('actor_user_id', $advisor->id)
            ->exists())->toBeTrue();
});

test('requesting a deposit records the previewed amount without treating it as a saved calculation change', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => null,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
    ]);

    $repairOrder = clutchDepositRepairOrder();

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'request',
        'deposit_action' => 'shop',
        'requested_deposit' => '460.64',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect()
        ->assertSessionHas('status', 'Deposit requirement of $460.64 recorded. The customer was not notified, and no payment was collected.')
        ->assertSessionHas('status_tone', 'success');

    expect($repairOrder->fresh()->requested_deposit_cents)->toBe(46064)
        ->and(app(RepairOrderDepositPolicy::class)->requiredDepositCents($repairOrder->fresh()))->toBe(46064)
        ->and(CustomerDocumentAccessToken::query()->where('repair_order_id', $repairOrder->id)->exists())->toBeFalse()
        ->and(ConversationMessage::query()->count())->toBe(0);

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Requested deposit')
        ->assertSee('Update deposit')
        ->assertSee('data-deposit-requested="1"', false);

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'request',
        'deposit_action' => 'shop',
        'requested_deposit' => '670.82',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect()
        ->assertSessionHas('status', 'Deposit requirement updated to $670.82. The customer was not notified, and no payment was collected.');

    expect($repairOrder->fresh()->requested_deposit_cents)->toBe(67082);
});

test('requesting a zero deposit fails without recording a requirement or notifying the customer', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Advisor->value));

    $repairOrder = clutchDepositRepairOrder();

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'request',
        'deposit_action' => 'shop',
        'requested_deposit' => '0',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect()
        ->assertSessionHas('error', 'Enter a deposit amount greater than zero. The customer was not notified, and no payment was collected.');

    expect($repairOrder->fresh()->requested_deposit_cents)->toBeNull();
});

test('copying a deposit payment link requires a recorded request and does not send a message', function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->actingAs(User::factory()->create()->assignRole(ArkRole::Admin->value));

    $repairOrder = clutchDepositRepairOrder();

    $this->getJson(route('operations.repair-orders.deposit-portal-link', $repairOrder))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Record a deposit requirement before copying a payment link.');

    $this->patch(route('operations.repair-orders.deposit-policy.update', $repairOrder), [
        'deposit_intent' => 'request',
        'deposit_action' => 'shop',
        'requested_deposit' => '670.82',
        'deposit_required_before_scheduling' => 'shop',
        'deposit_required_before_ordering_parts' => 'shop',
        'deposit_required_before_starting_repairs' => 'shop',
    ])->assertRedirect();

    $copy = $this->getJson(route('operations.repair-orders.deposit-portal-link', $repairOrder));

    if ($copy->status() === 422) {
        $copy->assertJsonPath('message', 'Customer portal payments are not enabled.');
        expect(CustomerDocumentAccessToken::query()->where('repair_order_id', $repairOrder->id)->exists())->toBeFalse();
    } else {
        $copy->assertOk()->assertJsonStructure(['url', 'amount_display']);
        expect($copy->json('amount_display'))->toBe('$670.82')
            ->and(CustomerDocumentAccessToken::query()->where('repair_order_id', $repairOrder->id)->where('scope', CustomerDocumentAccessToken::SCOPE_PAY_DEPOSIT)->exists())->toBeTrue();
    }

    expect(ConversationMessage::query()->count())->toBe(0)
        ->and($repairOrder->fresh()->requested_deposit_cents)->toBe(67082);
});

test('previous deposits and refunds change remaining collectible without changing the suggested deposit', function () {
    ShopSettings::current()->update([
        'tax_enabled' => true,
        'shop_fee_enabled' => true,
        'deposit_policy_mode' => null,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => true,
    ]);

    $repairOrder = clutchDepositRepairOrder();
    $presenter = app(RepairOrderFinancialPresenter::class);
    $totals = app(EstimateTotalsCalculator::class)->totalsFor($repairOrder);
    $before = $presenter->for(
        $repairOrder,
        $totals,
        app(BalanceDueCalculator::class)->projectForRepairOrder($repairOrder),
    );

    app(RecordLedgerEntryAction::class)->recordDeposit($repairOrder, 10000, PaymentMethod::Cash);
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);
    $afterDeposit = $presenter->for(
        $repairOrder,
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder),
        app(BalanceDueCalculator::class)->projectForRepairOrder($repairOrder),
    );

    app(RecordLedgerEntryAction::class)->recordDepositRefund($repairOrder, 4000);
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);
    $afterRefund = $presenter->for(
        $repairOrder,
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder),
        app(BalanceDueCalculator::class)->projectForRepairOrder($repairOrder),
    );

    expect($before['depositSuggestedCents'])->toBe(67082)
        ->and($before['depositRequestedCents'])->toBe(0)
        ->and($afterDeposit['depositSuggestedCents'])->toBe(67082)
        ->and($afterDeposit['depositReceivedCents'])->toBe(10000)
        ->and($afterDeposit['depositRemainingCollectibleCents'])->toBe($before['depositRemainingCollectibleCents'] - 10000)
        ->and($afterRefund['depositReceivedCents'])->toBe(6000)
        ->and($afterRefund['depositRemainingCollectibleCents'])->toBe($before['depositRemainingCollectibleCents'] - 6000)
        ->and($afterRefund['depositRequestedCents'])->toBe(0);
});

test('partial authorization remaining collectible follows the approved balance', function () {
    ShopSettings::current()->update([
        'tax_enabled' => false,
        'shop_fee_enabled' => false,
        'deposit_policy_mode' => ShopDepositPolicyMode::Manual->value,
        'deposit_parts_percent' => 100,
        'deposit_labor_percent' => 50,
        'deposit_include_tax_and_fees' => false,
        'default_deposit_enabled' => true,
        'default_deposit_include_parts' => true,
        'default_deposit_include_diagnostics' => false,
    ]);

    $repairOrder = mixedDepositRepairOrder();
    $repairOrder->concerns()->first()->update([
        'disposition' => RepairOrderConcernDisposition::Approved,
    ]);
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);
    $presented = app(RepairOrderFinancialPresenter::class)->for(
        $repairOrder,
        app(EstimateTotalsCalculator::class)->totalsFor($repairOrder),
        app(BalanceDueCalculator::class)->projectForRepairOrder($repairOrder),
    );

    expect($presented['depositApprovedCents'])->toBe(30000)
        ->and($presented['depositSuggestedCents'])->toBe(20000)
        ->and($presented['depositRequestedCents'])->toBe(0)
        ->and($presented['depositRemainingCollectibleCents'])->toBe(
            app(RepairOrderDepositRecordingGuard::class)->remainingCollectableDepositCents($repairOrder)
        );
});

function clutchDepositRepairOrder(): RepairOrder
{
    return depositScenarioRepairOrder([
        ['type' => RepairOrderLineType::Labor, 'description' => 'Clutch, R&R', 'labor_category_key' => 'mechanical', 'unit_price_cents' => 143550, 'tax_cents' => 0, 'shop_fee_cents' => 5024, 'subtotal_cents' => 143550, 'total_cents' => 148574],
        ['type' => RepairOrderLineType::Part, 'description' => 'Clutch kit', 'unit_price_cents' => 42573, 'tax_cents' => 3491, 'shop_fee_cents' => 0, 'subtotal_cents' => 42573, 'total_cents' => 46064],
        ['type' => RepairOrderLineType::Part, 'description' => 'Clutch flywheel', 'unit_price_cents' => 19425, 'tax_cents' => 1593, 'shop_fee_cents' => 0, 'subtotal_cents' => 19425, 'total_cents' => 21018],
    ], RecommendationIntent::Diagnostic);
}

function mixedDepositRepairOrder(): RepairOrder
{
    return depositScenarioRepairOrder([
        ['type' => RepairOrderLineType::Part, 'description' => 'Pads', 'unit_price_cents' => 10000, 'subtotal_cents' => 10000, 'total_cents' => 10000],
        ['type' => RepairOrderLineType::Labor, 'description' => 'Brake labor', 'labor_category_key' => 'mechanical', 'unit_price_cents' => 20000, 'subtotal_cents' => 20000, 'total_cents' => 20000],
    ], RecommendationIntent::Maintenance);
}

function laborOnlyDepositRepairOrder(): RepairOrder
{
    return depositScenarioRepairOrder([
        ['type' => RepairOrderLineType::Labor, 'description' => 'Clutch labor', 'labor_category_key' => 'mechanical', 'unit_price_cents' => 15000, 'subtotal_cents' => 15000, 'total_cents' => 15000],
    ], RecommendationIntent::Maintenance);
}

function diagnosticDepositRepairOrder(): RepairOrder
{
    return depositScenarioRepairOrder([
        ['type' => RepairOrderLineType::Labor, 'description' => 'Cooling diagnostic', 'labor_category_key' => 'diagnostic', 'unit_price_cents' => 16500, 'subtotal_cents' => 16500, 'total_cents' => 16500],
    ], RecommendationIntent::Diagnostic);
}

function discountedPartsDepositRepairOrder(): RepairOrder
{
    return depositScenarioRepairOrder([
        ['type' => RepairOrderLineType::Part, 'description' => 'Discounted rotor', 'unit_price_cents' => 12000, 'standing_discount_cents' => 2000, 'tax_cents' => 800, 'subtotal_cents' => 12000, 'total_cents' => 10800],
    ], RecommendationIntent::Maintenance);
}

/**
 * @param  list<array<string, mixed>>  $lines
 */
function depositScenarioRepairOrder(array $lines, RecommendationIntent $intent): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Deposit',
        'last_name' => 'Scenario',
        'phone' => '555-0400',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2014,
        'make' => 'Toyota',
        'model' => 'Prius',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'Deposit calculation scenario.',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Scenario',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'recommendation_intent' => $intent,
        'position' => 1,
    ]);

    foreach ($lines as $line) {
        RepairOrderLine::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $concern->id,
            'type' => $line['type'],
            'description' => $line['description'],
            'labor_category_key' => $line['labor_category_key'] ?? null,
            'quantity' => '1.00',
            'unit_price_cents' => $line['unit_price_cents'],
            'subtotal_cents' => $line['subtotal_cents'] ?? $line['unit_price_cents'],
            'standing_discount_cents' => $line['standing_discount_cents'] ?? 0,
            'tax_cents' => $line['tax_cents'] ?? 0,
            'shop_fee_cents' => $line['shop_fee_cents'] ?? 0,
            'total_cents' => $line['total_cents'] ?? $line['unit_price_cents'],
        ]);
    }

    return $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);
}
