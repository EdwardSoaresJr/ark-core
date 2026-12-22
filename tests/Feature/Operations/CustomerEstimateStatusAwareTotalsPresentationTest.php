<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\DocumentPdfPresenter;
use App\Ark\Operations\Documents\EstimateSnapshotBuilder;
use App\Ark\Operations\Financial\CustomerEstimateStatusAwareTotalsPresentation;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;

function statusAwareTotalsRo(): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'Status',
        'last_name' => 'Aware',
        'phone' => '555-1881',
    ]);

    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Toyota',
        'model' => 'Camry',
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Status-aware totals seed',
    ]);
}

function statusAwareLaborLine(RepairOrder $ro, RepairOrderConcern $concern, int $subtotalCents, int $position = 1): RepairOrderLine
{
    return RepairOrderLine::query()->create([
        'repair_order_id' => $ro->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Labor '.$position,
        'quantity' => '1.00',
        'unit_price_cents' => $subtotalCents,
        'subtotal_cents' => $subtotalCents,
        'tax_cents' => 0,
        'shop_fee_cents' => 0,
        'standing_discount_cents' => 0,
        'total_cents' => $subtotalCents,
        'labor_category_key' => 'mechanical',
        'labor_category_name' => 'Mechanical',
        'labor_entered_hours' => '1.00',
        'labor_billed_hours' => '1.00',
        'labor_rate_cents' => $subtotalCents,
        'position' => $position,
    ]);
}

test('status-aware summary presents approved pending and projected side by side', function (): void {
    $repairOrder = statusAwareTotalsRo();

    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Diagnostic',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    statusAwareLaborLine($repairOrder, $approved, 10130, 1);

    $pending = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Additional work',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    statusAwareLaborLine($repairOrder, $pending, 73523, 2);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern', 'concerns']));
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);

    $summary = app(CustomerEstimateStatusAwareTotalsPresentation::class)->forRepairOrder($repairOrder);

    expect($summary['mode'])->toBe('mixed')
        ->and($summary['show_side_by_side'])->toBeTrue()
        ->and($summary['show_projected'])->toBeTrue()
        ->and($summary['approved']['total_cents'])->toBe(
            $summary['approved']['labor_cents']
            + $summary['approved']['parts_cents']
            + $summary['approved']['fees_cents']
            - $summary['approved']['standing_discount_cents']
            + $summary['approved']['tax_cents']
        )
        ->and($summary['pending']['total_cents'])->toBe(
            $summary['pending']['labor_cents']
            + $summary['pending']['parts_cents']
            + $summary['pending']['fees_cents']
            - $summary['pending']['standing_discount_cents']
            + $summary['pending']['tax_cents']
        )
        ->and($summary['projected_cents'])->toBe($summary['approved']['total_cents'] + $summary['pending']['total_cents'])
        ->and($summary['combined_discount_cents'])->toBe(
            $summary['approved']['standing_discount_cents'] + $summary['pending']['standing_discount_cents']
        )
        ->and($summary['combined_fees_cents'])->toBe(
            $summary['approved']['fees_cents'] + $summary['pending']['fees_cents']
        )
        ->and($summary['combined_tax_cents'])->toBe(
            $summary['approved']['tax_cents'] + $summary['pending']['tax_cents']
        );
});

test('status-aware summary excludes declined and deferred from pending and projected', function (): void {
    $repairOrder = statusAwareTotalsRo();

    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Keep',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    statusAwareLaborLine($repairOrder, $approved, 5000, 1);

    $pending = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Pending',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    statusAwareLaborLine($repairOrder, $pending, 7000, 2);

    $declined = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Declined',
        'disposition' => RepairOrderConcernDisposition::Declined,
        'position' => 3,
    ]);
    statusAwareLaborLine($repairOrder, $declined, 9000, 3);

    $deferred = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Deferred',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 4,
    ]);
    statusAwareLaborLine($repairOrder, $deferred, 11000, 4);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern', 'concerns']));
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns', 'customer']);

    $summary = app(CustomerEstimateStatusAwareTotalsPresentation::class)->forRepairOrder($repairOrder);

    expect($summary['mode'])->toBe('mixed')
        ->and($summary['projected_cents'])->toBe($summary['approved']['total_cents'] + $summary['pending']['total_cents'])
        ->and($summary['pending']['total_cents'])->toBeLessThan(9000)
        ->and($summary['projected_cents'])->toBeLessThan(5000 + 7000 + 9000);
});

test('estimate snapshot includes status-aware customer financial summary', function (): void {
    $repairOrder = statusAwareTotalsRo();

    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Diagnostic',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    statusAwareLaborLine($repairOrder, $approved, 10130, 1);

    $pending = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Additional work',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    statusAwareLaborLine($repairOrder, $pending, 73523, 2);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern', 'concerns']));

    $snapshot = app(EstimateSnapshotBuilder::class)
        ->build($repairOrder->fresh(['concerns.lines', 'lines.concern', 'customer']));

    expect($snapshot['customer_financial_summary']['mode'])->toBe('mixed')
        ->and($snapshot['customer_financial_summary']['projected_cents'])
        ->toBe(
            $snapshot['customer_financial_summary']['approved']['total_cents']
            + $snapshot['customer_financial_summary']['pending']['total_cents']
        );

    $html = view('operations.documents.partials._document-footer', [
        'snapshot' => app(DocumentPdfPresenter::class)->prepareForCustomer($snapshot),
        'variant' => 'pdf',
    ])->render();

    expect($html)
        ->toContain('Approved')
        ->toContain('Pending')
        ->toContain('If this recommendation is approved')
        ->toContain('customer-financial-summary--mixed')
        ->not->toContain('Approved Work Breakdown')
        ->not->toContain('Approval Forecast');
});
