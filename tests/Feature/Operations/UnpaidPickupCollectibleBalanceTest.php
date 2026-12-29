<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\LedgerEntryType;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderPaymentStatus;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Reports\OperationalReportDateScope;
use App\Ark\Operations\Reports\OperationalReportRangeMetrics;
use App\Ark\Operations\Reports\ShopBehaviorPulse;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-06-06 18:00:00', OperationalReportDateScope::displayTimezone()));
    $this->seed(ArkAuthorizationSeeder::class);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('unpaid pickup reports remaining invoice balance after partial payment', function () {
    $repairOrder = unpaidPickupCollectibleFixture(invoiceTotalCents: 38958, paymentCents: 26446);

    [$from, $to] = OperationalReportDateScope::resolveRange(
        OperationalReportDateScope::shopNow()->toDateString(),
        OperationalReportDateScope::shopNow()->toDateString(),
    );

    $metrics = new OperationalReportRangeMetrics($from, $to);
    $pulse = collect((new ShopBehaviorPulse)->priorities())->firstWhere('label', 'Unpaid pickup');

    expect($repairOrder->balanceDue()->balanceDueCents)->toBe(12512)
        ->and(collect($metrics->kpis())->firstWhere('label', 'Unpaid Pickups')['value'] ?? null)->toBe('$125.12')
        ->and($pulse['hint'] ?? null)->toBe('$125.12 · collect before keys');

    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    $this->actingAs($admin)
        ->get(route('operations.reports.operational', [
            'from' => OperationalReportDateScope::shopNow()->toDateString(),
            'to' => OperationalReportDateScope::shopNow()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Unpaid Pickups')
        ->assertSee('$125.12')
        ->assertDontSee('$389.58');

    $this->actingAs($admin)
        ->get(route('operations.owner.day-review', [
            'date' => OperationalReportDateScope::shopNow()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('$125.12 · collect before keys');
});

test('unpaid pickup opened before the report range still counts remaining balance', function () {
    $repairOrder = unpaidPickupCollectibleFixture(invoiceTotalCents: 38958, paymentCents: 26446);
    $repairOrder->forceFill([
        'opened_at' => now()->subDays(4),
        'created_at' => now()->subDays(4),
    ])->save();

    [$from, $to] = OperationalReportDateScope::resolveRange(
        OperationalReportDateScope::shopNow()->toDateString(),
        OperationalReportDateScope::shopNow()->toDateString(),
    );

    $kpi = collect((new OperationalReportRangeMetrics($from, $to))->kpis())->firstWhere('label', 'Unpaid Pickups');

    expect($kpi['value'] ?? null)->toBe('$125.12')
        ->and($kpi['hint'] ?? null)->toBe('1 awaiting collection');
});

test('uninvoiced unpaid pickup still reports the authorized estimate total', function () {
    unpaidPickupCollectibleFixture(invoiceTotalCents: null, paymentCents: 0, soldTotalCents: 18000);

    [$from, $to] = OperationalReportDateScope::resolveRange(
        OperationalReportDateScope::shopNow()->toDateString(),
        OperationalReportDateScope::shopNow()->toDateString(),
    );

    expect(collect((new OperationalReportRangeMetrics($from, $to))->kpis())->firstWhere('label', 'Unpaid Pickups')['value'] ?? null)
        ->toBe('$180.00');
});

function unpaidPickupCollectibleFixture(?int $invoiceTotalCents, int $paymentCents, int $soldTotalCents = 38958): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Pickup',
        'last_name' => 'Balance',
        'phone' => '555-0199',
    ]);

    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);

    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::ReadyPickup,
        'payment_status' => RepairOrderPaymentStatus::Unpaid,
        'concern_summary' => 'Unpaid pickup remaining balance.',
        'opened_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Approved pickup work',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'recommendation_intent' => 'maintenance',
        'billing_posture' => 'default',
        'position' => 1,
    ]);

    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Pickup labor',
        'quantity' => '1.00',
        'unit_price_cents' => $soldTotalCents,
        'subtotal_cents' => $soldTotalCents,
        'tax_cents' => 0,
        'shop_fee_cents' => 0,
        'total_cents' => $soldTotalCents,
    ]);

    if ($invoiceTotalCents !== null) {
        freezePostedInvoiceSnapshot($repairOrder, $invoiceTotalCents, 0);
    }

    if ($paymentCents > 0) {
        RepairOrderLedgerEntry::query()->create([
            'repair_order_id' => $repairOrder->id,
            'customer_id' => $customer->id,
            'entry_type' => LedgerEntryType::Payment,
            'payment_method' => PaymentMethod::Cash,
            'amount_cents' => $paymentCents,
            'recorded_at' => now(),
        ]);
    }

    return $repairOrder->fresh();
}
