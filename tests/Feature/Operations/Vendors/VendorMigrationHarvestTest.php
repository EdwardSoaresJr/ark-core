<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Vendors\Vendor;
use App\Ark\Operations\Vendors\VendorNameNormalizer;
use Illuminate\Support\Facades\DB;

test('vendor migration harvest creates vendors from legacy vendor_name strings and links lines', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Harvest',
        'last_name' => 'Tester',
        'phone' => '555-0111',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2020,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Harvest vendors',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Parts',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);

    $suffix = uniqid();
    $legacyDisplayA = "Harvest Vendor {$suffix}";
    $legacyDisplayB = "  harvest   vendor   {$suffix}  ";

    $lineA = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Line A',
        'quantity' => '1.00',
        'unit_price_cents' => 1000,
        'vendor_name' => $legacyDisplayA,
        'vendor_id' => null,
    ]);
    $lineB = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Line B',
        'quantity' => '1.00',
        'unit_price_cents' => 2000,
        'vendor_name' => $legacyDisplayB,
        'vendor_id' => null,
    ]);

    $normalized = VendorNameNormalizer::normalize($legacyDisplayA);
    Vendor::query()->where('name_normalized', $normalized)->delete();
    DB::table('repair_order_lines')->whereIn('id', [$lineA->id, $lineB->id])->update(['vendor_id' => null]);

    $migration = require database_path('migrations/2026_12_14_120000_create_vendors_and_line_vendor_id.php');
    $migration->up();

    $vendor = Vendor::query()->where('name_normalized', $normalized)->first();
    expect($vendor)->not->toBeNull();

    $lineA->refresh();
    $lineB->refresh();

    expect($lineA->vendor_id)->toBe($vendor->id)
        ->and($lineB->vendor_id)->toBe($vendor->id)
        ->and($lineA->vendor_name)->toBe($legacyDisplayA)
        ->and($lineB->vendor_name)->toBe($legacyDisplayB);
});