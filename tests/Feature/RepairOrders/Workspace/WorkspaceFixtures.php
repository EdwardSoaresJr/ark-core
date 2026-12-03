<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;

/** Synthetic customer, vehicle, and an open estimate repair order. */
function workspaceRepairOrder(array $customerOverrides = [], ?Vehicle $vehicle = null, ?Customer $customer = null): RepairOrder
{
    $customer ??= Customer::query()->create(array_merge([
        'first_name' => 'Casey',
        'last_name' => 'Workspace',
        'phone' => '555-0142',
        'email' => 'casey@example.test',
    ], $customerOverrides));

    $vehicle ??= Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2019,
        'make' => 'Ford',
        'model' => 'Transit',
        'plate' => 'WRK'.random_int(100, 999),
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Current visit',
        'opened_at' => now(),
    ]);
}

/** A prior closed-out visit on the same vehicle with one deferred concern worth $260. */
function workspacePriorVisitWithDeferred(RepairOrder $current, string $summary = 'Rear pads near minimum'): array
{
    $prior = RepairOrder::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Prior service',
        'opened_at' => now()->subMonths(3),
    ]);

    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $prior->id,
        'summary' => $summary,
        'verified_findings' => $summary,
        'recommendation' => 'Replace rear pads next visit.',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 1,
    ]);

    RepairOrderLine::query()->create([
        'repair_order_id' => $prior->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Rear pad labor',
        'quantity' => '1.00',
        'unit_price_cents' => 26000,
        'subtotal_cents' => 26000,
        'tax_cents' => 0,
        'shop_fee_cents' => 0,
        'total_cents' => 26000,
    ]);

    return [$prior, $concern];
}

function workspaceWarrantyOrg(string $name = 'Acme Warranty Co'): DirectoryOrganization
{
    return app(UpsertDirectoryOrganization::class)->handle([
        'name' => $name,
        'kind' => 'warranty',
        'endpoints' => [
            ['channel' => 'phone', 'label' => 'claims', 'value' => '555-010-2000', 'is_primary' => true],
            ['channel' => 'email', 'label' => 'claims', 'value' => 'claims@acme-warranty.test', 'is_primary' => true],
        ],
    ]);
}

function workspaceAdjuster(DirectoryOrganization $organization, string $first = 'Dana', string $last = 'Adjuster'): DirectoryPerson
{
    return app(UpsertDirectoryPerson::class)->handle([
        'first_name' => $first,
        'last_name' => $last,
        'organization_id' => $organization->id,
        'endpoints' => [['channel' => 'email', 'label' => 'work', 'value' => 'dana@acme-warranty.test', 'is_primary' => true]],
    ]);
}
