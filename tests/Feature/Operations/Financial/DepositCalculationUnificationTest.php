<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RepairOrderDefaultDepositCalculator;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard;
use App\Ark\Operations\Financial\ShopDepositPolicyMode;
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
    ]);

    $repairOrder = clutchDepositRepairOrder();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Suggested deposit')
        ->assertSee('$670.82')
        ->assertSee('Not requested')
        ->assertSee('Manage Deposit')
        ->assertSee('Remaining collectible')
        ->assertDontSee('Calculated deposit')
        ->assertDontSee('Deposit policy for this repair order');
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
