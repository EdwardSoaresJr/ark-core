<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Scheduling\ServiceOperationMode;
use App\Ark\Operations\Scheduling\ServiceTruck;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    ShopSettings::current()->update([
        'appointments_enabled' => true,
        'shop_timezone' => 'America/Denver',
        'service_operation_mode' => ServiceOperationMode::Hybrid->value,
    ]);
    ShopSettings::forgetCurrent();
    Carbon::setTestNow(Carbon::parse('2026-09-15 08:00:00', 'America/Denver'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('hybrid phone schedule keeps the day board and opens assign without moving the booking', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create(['name' => 'Edward Tech'])->assignRole(ArkRole::Technician->value);
    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $truck = ServiceTruck::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Truck 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $customer = Customer::query()->create([
        'first_name' => 'Jordan',
        'last_name' => 'Lee',
        'phone' => '5550103111',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Toyota',
        'model' => 'Camry',
    ]);
    $starts = ShopDisplayTimezone::parseLocal('2026-09-15 13:00')->utc();
    $ends = ShopDisplayTimezone::parseLocal('2026-09-15 14:00')->utc();
    $appointment = Appointment::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => $starts,
        'ends_at' => $ends,
        'concern' => 'Alternator diagnosis',
        'status' => AppointmentStatus::Scheduled,
        'service_location_type' => 'customer_site',
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-schedule-board="day"')
        ->toContain('data-schedule-phone')
        ->toContain('Service Schedule')
        ->toContain('data-schedule-phone-day')
        ->toContain('Shop bays')
        ->toContain('Service trucks')
        ->toContain('Unassigned')
        ->toContain('Alternator diagnosis')
        ->toContain('Waiting list')
        ->toContain('Assign');

    $assignHtml = $this->actingAs($advisor)
        ->get(route('operations.appointments.assign.show', $appointment))
        ->assertOk()
        ->getContent();

    expect($assignHtml)
        ->toContain('data-appointment-assign')
        ->toContain('Assign appointment')
        ->toContain('Truck 1')
        ->toContain('Edward Tech')
        ->toContain('Cancel')
        ->toContain('Saving rechecks the technician, bay, and truck')
        ->toContain('data-assign-conflicts');

    $this->actingAs($advisor)
        ->patch(route('operations.appointments.assign', $appointment), [
            'technician_user_id' => $technician->id,
            'service_truck_id' => $truck->id,
            'day' => '2026-09-15',
            'view' => 'day',
            'return' => 'assign',
        ])
        ->assertRedirect(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']));

    $appointment->refresh();
    expect((int) $appointment->technician_user_id)->toBe((int) $technician->id)
        ->and((int) $appointment->service_truck_id)->toBe((int) $truck->id)
        ->and($appointment->starts_at?->equalTo($starts))->toBeTrue()
        ->and($appointment->ends_at?->equalTo($ends))->toBeTrue();

    $confirmed = $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($confirmed)
        ->toContain('Appointment assigned')
        ->toContain('data-notice-dismiss')
        ->toContain('Truck 1')
        ->toContain('2017 Toyota Camry');
});

test('visit diagnosis, supplement, approval, payment, and complete reuse existing records', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);

    $diagnosis = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.visit.diagnosis', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($diagnosis)
        ->toContain('data-visit-diagnosis')
        ->toContain('Repair order')
        ->toContain('Add recommendation')
        ->toContain('Complete diagnosis')
        ->toContain('Time not recorded')
        ->toContain('Finding photo not recorded')
        ->toContain('does not authorize additional work');

    $supplement = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.visit.supplement', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($supplement)
        ->toContain('data-visit-supplement')
        ->toContain('data-visit-supplement-actions')
        ->toContain('Approved')
        ->toContain('Approved diagnosis')
        ->toContain('Additional request')
        ->toContain('Projected total')
        ->toContain('New total')
        ->toContain('Preview estimate')
        ->toContain('Send for approval')
        ->toContain('data-visit-supplement-labor')
        ->toContain('Labor ·');

    $approved = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.visit.approved', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($approved)
        ->toContain('data-visit-approved')
        ->toContain('data-visit-approved-actions')
        ->toContain('Work approved')
        ->toContain('does not start labor')
        ->toContain('Approval history')
        ->toContain('Customer approval not recorded');

    $payment = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.visit.payment', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($payment)
        ->toContain('data-visit-payment')
        ->toContain('data-visit-payment-actions')
        ->toContain('Collect payment')
        ->toContain('RO #'.$repairOrder->repair_order_id)
        ->not->toContain('Mobile service visit')
        ->toContain('Invoice not issued')
        ->toContain('Payment method not recorded')
        ->toContain('Terminal reference not recorded')
        ->toContain('Total')
        ->toContain('Travel')
        ->toContain($concern->summary)
        ->toContain('Records a payment already taken. No new charge.');

    $complete = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.visit.complete', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($complete)
        ->toContain('data-visit-complete')
        ->toContain('data-visit-complete-actions')
        ->toContain('Visit complete')
        ->not->toContain('Mobile service visit')
        ->toContain('Back to schedule')
        ->toContain('Keys not recorded')
        ->toContain('Vehicle not released')
        ->toContain('Travel time not recorded')
        ->toContain('Receipt not recorded')
        ->toContain('A payment entry alone never releases a vehicle.');

    $verify = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.verification', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($verify)
        ->toContain('Verify repair')
        ->toContain('Unassigned')
        ->toContain('data-visit-verification-actions')
        ->toContain('Collect payment')
        ->toContain('Final checks not recorded')
        ->toContain('Wheel torque not recorded')
        ->toContain('Brake pedal not recorded')
        ->toContain('Road test not recorded')
        ->toContain('Review invoice')
        ->toContain('Travel')
        ->toContain('Service')
        ->not->toContain('Terminal secure')
        ->not->toContain('Battery light off');

    $ro = $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->getContent();

    expect($ro)
        ->toContain('Diagnosis')
        ->toContain('Review estimate')
        ->toContain('Collect payment')
        ->toContain($concern->summary);
});

test('hybrid phone schedule reports an empty day without claiming appointments are assigned', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.appointments.index', ['day' => '2026-09-15', 'view' => 'day']))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('data-schedule-phone-day')
        ->toContain('No appointments on this day')
        ->toContain('data-schedule-phone-now')
        ->toContain('Current shop time · 8:00 AM')
        ->not->toContain('All appointments assigned');
});

test('assign appointment reports a recorded bay overlap instead of no scheduling conflicts', function (): void {
    $advisor = User::factory()->create(['name' => 'Lane Advisor'])->assignRole(ArkRole::Advisor->value);
    $bayOne = Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $bayTwo = Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 2',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);
    $customer = Customer::query()->create([
        'first_name' => 'Jordan',
        'last_name' => 'Lee',
        'phone' => '5550103112',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Honda',
        'model' => 'Odyssey',
    ]);
    $starts = ShopDisplayTimezone::parseLocal('2026-09-15 09:00')->utc();
    $ends = ShopDisplayTimezone::parseLocal('2026-09-15 10:30')->utc();
    $appointment = Appointment::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => $starts,
        'ends_at' => $ends,
        'concern' => 'Front brakes',
        'status' => AppointmentStatus::Scheduled,
        'workstation_id' => $bayOne->id,
    ]);
    Appointment::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'created_by_user_id' => $advisor->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-09-15 10:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-09-15 11:30')->utc(),
        'concern' => 'Alignment',
        'status' => AppointmentStatus::Scheduled,
        'workstation_id' => $bayTwo->id,
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.appointments.assign.show', $appointment))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('Bay 2')
        ->toContain('Overlap')
        ->toContain('Bay 2 overlaps another appointment on the current day board')
        ->toContain('No conflicts for Bay 1 at this time.')
        ->toContain('Bay 2 is already booked')
        ->toContain('data-assign-technician')
        ->not->toContain('No scheduling conflicts on the current day board');
});

test('a technician can review visit screens without estimate amounts or send actions', function (): void {
    $repairOrder = repairOrderForEstimateWorkspace();
    $concern = concernForEstimateWorkspace($repairOrder);
    \App\Ark\Operations\RepairOrders\RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor,
        'description' => 'Diagnose cold-start rattle',
        'quantity' => 1,
        'unit_price_cents' => 15000,
        'subtotal_cents' => 15000,
        'total_cents' => 15000,
    ]);
    $technician = User::factory()->create(['name' => 'Visit Tech'])->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.visit.supplement', $repairOrder))
        ->assertOk()
        ->assertSee('Approved diagnosis')
        ->assertSee('Work approved')
        ->assertDontSee('Preview estimate')
        ->assertDontSee('Send for approval')
        ->assertDontSee('$150.00');

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.jobs.approved', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Open job')
        ->assertSee('Diagnose cold-start rattle')
        ->assertDontSee('Approved subtotal')
        ->assertDontSee('$150.00');

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.customer-preview', $repairOrder))
        ->assertForbidden();

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.verification', $repairOrder))
        ->assertOk()
        ->assertSee('Verify repair')
        ->assertDontSee('Collect payment')
        ->assertDontSee('Review invoice');

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.visit.payment', $repairOrder))
        ->assertForbidden();
});
