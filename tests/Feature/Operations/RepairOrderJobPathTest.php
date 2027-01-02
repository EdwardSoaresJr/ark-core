<?php

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $this->actingAs($this->admin);
});

function jobPathRepairOrder(): RepairOrder
{
    $repairOrder = workspaceTabRepairOrder(true);
    $concern = $repairOrder->concerns->first();
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace front pads',
        'quantity' => '1.20',
        'unit_price_cents' => 15000,
        'subtotal_cents' => 18000,
        'total_cents' => 18000,
    ]);

    return $repairOrder->fresh(['concerns.lines', 'lines']);
}

it('opens a repair order from the shop board and returns a job through save and reload', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.index'))
        ->assertOk()
        ->assertSee('RO #'.$repairOrder->repair_order_id, false);

    $show = $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Shop Board')
        ->assertSee('View job')
        ->assertSee(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]), false);

    $job = $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Brakes')
        ->assertSee('Front brake pads')
        ->assertSee('Replace front pads')
        ->assertSee('$120.00')
        ->assertSee('$180.00')
        ->assertSee('$300.00')
        ->assertSee('Return to Shop Board')
        ->assertSee(route('operations.index'), false)
        ->assertSee('Inspection')
        ->assertSee('Recommendations')
        ->assertSee('/app/repair-orders/'.$repairOrder->repair_order_id.'/inspection', false)
        ->assertSee('return_to=job', false)
        ->assertSee('concern_id='.$concern->id, false)
        ->assertSee('data-job-mileage-form', false)
        ->assertSee('data-job-authorization-review', false)
        ->assertSee('data-job-authorization-history', false)
        ->assertSee('Approved subtotal')
        ->assertSee('Authorized total')
        ->assertSee('Only approved work is released.')
        ->assertSee('data-job-notes', false)
        ->assertSee('Technician notes')
        ->assertSee('data-job-inspection-coverage', false)
        ->assertSee('data-job-finding-count', false)
        ->assertSee('Labor guide')
        ->assertSee('recorded finding');

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]))
        ->assertOk()
        ->assertSee('data-job-edit-form', false);

    $this->patch(route('operations.repair-orders.concerns.update', [$repairOrder, $concern]), [
        'summary' => 'Front brakes updated',
        'customer_states' => 'Grinding when stopping',
        'verified_findings' => 'Pads below 3 mm',
        'recommendation' => 'Replace pads and resurface rotors',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Saved')
        ->assertSee('Front brakes updated')
        ->assertSee('Grinding when stopping')
        ->assertSee('Pads below 3 mm')
        ->assertSee('Replace pads and resurface rotors');

    expect($concern->fresh()->summary)->toBe('Front brakes updated');

    $this->get(route('operations.index'))
        ->assertOk()
        ->assertSee('RO #'.$repairOrder->repair_order_id, false);
});

it('returns from the job page to the previously filtered shop board', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $filtered = route('operations.index', ['q' => 'Pilot']);

    $this->get($filtered)
        ->assertOk()
        ->assertSee('RO #'.$repairOrder->repair_order_id, false)
        ->assertSee('Pilot');

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee($filtered, false);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Return to Shop Board')
        ->assertSee($filtered, false);

    $this->get($filtered)
        ->assertOk()
        ->assertSee('RO #'.$repairOrder->repair_order_id, false)
        ->assertSee('Pilot');
});

it('adds and updates labor and parts on the job through the existing line endpoints', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $labor = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Labor);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-labor-add', false)
        ->assertSee('data-job-part-add', false);

    $this->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor->value,
        'description' => 'Machine rotors',
        'quantity' => '0.50',
        'labor_entered_hours' => '0.50',
        'unit_price' => '165.00',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part->value,
        'description' => 'Rotor set',
        'quantity' => '2.00',
        'part_cost' => '80.00',
        'unit_price' => '120.00',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->patch(route('operations.repair-orders.lines.update', [$repairOrder, $labor]), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor->value,
        'description' => 'Replace front pads and hardware',
        'quantity' => '1.50',
        'labor_entered_hours' => '1.50',
        'unit_price' => '150.00',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Saved')
        ->assertSee('Machine rotors')
        ->assertSee('Rotor set')
        ->assertSee('Replace front pads and hardware');

    expect(RepairOrderLine::query()->where('repair_order_id', $repairOrder->id)->where('description', 'Machine rotors')->exists())->toBeTrue()
        ->and(RepairOrderLine::query()->where('repair_order_id', $repairOrder->id)->where('description', 'Rotor set')->value('total_cents'))->toBe(24000);
});

it('records a recommendation from the job and opens the existing inspection', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->post(route('operations.repair-orders.recommendations.store', $repairOrder), [
            'title' => 'Replace rear pads',
            'customer_description' => 'Rear pads are thin',
            'return_to' => 'job',
            'concern_id' => $concern->id,
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Recommendation recorded: Replace rear pads')
        ->assertSee('data-job-recommendation-list', false)
        ->assertSee('Replace rear pads');

    $recommendationId = \App\Ark\Operations\Recommendations\Recommendation::query()
        ->where('title', 'Replace rear pads')
        ->value('id');

    $this->post(route('operations.repair-orders.recommendations.present', [$repairOrder, $recommendationId]), [
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->post(route('operations.repair-orders.recommendations.decision', [$repairOrder, $recommendationId]), [
        'decision' => 'deferred',
        'follow_up_at' => '2027-01-12 09:00:00',
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Replace rear pads');

    $this->get(route('operations.repair-orders.inspection.show', $repairOrder))
        ->assertOk()
        ->assertSee('Shop Board')
        ->assertSee('RO #'.$repairOrder->repair_order_id);
});

it('records a cash deposit from the job through the existing deposit endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-deposit-form', false)
        ->assertSee('Print estimate')
        ->assertSee(route('operations.repair-orders.estimate.pdf', $repairOrder), false);

    $this->patch(route('operations.repair-orders.deposit.update', $repairOrder), [
        'amount' => '10.00',
        'payment_method' => 'cash',
        'deposit_confirmed' => '1',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'worksheet_idempotency_key' => (string) str()->uuid(),
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Deposit recorded.');
});

it('issues an invoice and records payment and refund from the job closeout forms', function () {
    $repairOrder = financialCloseoutRepairOrder(RepairOrderStatus::ReadyPickup);
    $concern = $repairOrder->concerns()->firstOrFail();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-invoice-form', false);

    $this->post(route('operations.repair-orders.invoice.store', $repairOrder), [
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Final invoice issued')
        ->assertSee('data-job-payment-form', false);

    $this->patch(route('operations.repair-orders.payment.update', $repairOrder), [
        'amount' => '50.00',
        'payment_method' => 'cash',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'worksheet_idempotency_key' => (string) str()->uuid(),
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->post(route('operations.repair-orders.refund.store', $repairOrder), [
            'amount' => '10.00',
            'return_to' => 'job',
            'concern_id' => $concern->id,
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Refund recorded.');
});

it('moves repair-order status from the job through the existing lifecycle endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $next = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class)
        ->allowedTargetSlugs($repairOrder->status->value, $this->admin)[0] ?? null;

    expect($next)->not->toBeNull();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-lifecycle-form', false);

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->patch(route('operations.repair-orders.lifecycle.update', $repairOrder), [
            'status' => $next,
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect($repairOrder->fresh()->status->value)->toBe($next);
});

it('updates job production status through the existing concern endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-complete>', false)
        ->assertSee('Completing this job does not close the repair order.');

    $this->patch(route('operations.repair-orders.concerns.production-status', [$repairOrder, $concern]), [
        'production_status' => 'completed',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Completed')
        ->assertDontSee('data-job-complete>', false);

    expect($concern->fresh()->productionStatus()->value)->toBe('completed');
});

it('records a customer decision from the job through the existing disposition endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->patch(route('operations.repair-orders.concerns.disposition', [$repairOrder, $concern]), [
        'disposition' => 'deferred',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Concern outcome updated.')
        ->assertSee('Deferred')
        ->assertSee('data-job-authorization-follow-up="'.$concern->id.'"', false);

    expect($concern->fresh()->disposition->value)->toBe('deferred');
});

it('keeps the worksheet concern save on the repair order when return_to is omitted', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->patch(route('operations.repair-orders.concerns.update', [$repairOrder, $concern]), [
        'summary' => 'Worksheet save',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#estimate-lines');
});

it('hides job editing from a technician who can view the repair order', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]))
        ->assertOk()
        ->assertDontSee('data-job-edit-form', false)
        ->assertSee('Front brake pads');
});

it('saves billing class and tax treatment from the job through the existing pricing endpoints', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Pricing and discounts')
        ->assertSee('data-job-billing-form', false)
        ->assertSee('data-job-financial-form', false)
        ->assertSee('Quality check')
        ->assertSee('Vehicle release')
        ->assertSee('Quality control')
        ->assertSee('Pickup checklist')
        ->assertSee(route('operations.repair-orders.release.show', $repairOrder), false)
        ->assertSee('Customer preview')
        ->assertSee('Job profitability')
        ->assertSee('/portal-preview?', false)
        ->assertSee('return_to=job', false);

    $this->get(route('operations.repair-orders.release.show', $repairOrder))
        ->assertOk()
        ->assertSee('Vehicle release')
        ->assertSee('Quality control')
        ->assertSee('Pickup checklist')
        ->assertSee('Confirm vehicle release')
        ->assertSee('Open payment workspace')
        ->assertSee('Not confirmed')
        ->assertSee('Mileage not recorded')
        ->assertSee('data-release-back', false)
        ->assertSee('Back to RO #'.$repairOrder->repair_order_id)
        ->assertSee('Not issued')
        ->assertSee('Building Estimate');


    $this->patch(route('operations.repair-orders.concerns.billing-posture', [$repairOrder, $concern]), [
        'billing_posture' => 'inherit',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->patch(route('operations.repair-orders.concerns.financial-treatment', [$repairOrder, $concern]), [
        'financial_tax_selection' => 'inherit',
        'financial_shop_fee_mode' => 'inherit',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Concern financial treatment updated.');
});

it('keeps worksheet billing save on the repair order when return_to is omitted', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->patch(route('operations.repair-orders.concerns.billing-posture', [$repairOrder, $concern]), [
        'billing_posture' => 'inherit',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#estimate-lines');
});

it('moves a repair order to quality check from the job when that transition is allowed', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $allowed = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class)
        ->allowedTargetSlugs($repairOrder->status->value, $this->admin);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-quality', false)
        ->assertSee('Open inspection');

    if (! in_array('quality_check', $allowed, true)) {
        $repairOrder->update(['status' => RepairOrderStatus::InProgress]);
        $allowed = app(\App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog::class)
            ->allowedTargetSlugs($repairOrder->fresh()->status->value, $this->admin);
    }

    expect($allowed)->toContain('quality_check');

    $repairOrder->forceFill(['mileage_in' => 44168, 'mileage_out' => 44200])->save();

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->patch(route('operations.repair-orders.lifecycle.update', $repairOrder->fresh()), [
        'status' => 'quality_check',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertSessionHasNoErrors();

    expect($repairOrder->fresh()->status->value)->toBe('quality_check');
});

it('completes a linked service visit from the job and appointment without closing the repair order', function () {
    \App\Ark\Operations\Settings\ShopSettings::current()->update(['appointments_enabled' => true]);
    \App\Ark\Operations\Settings\ShopSettings::forgetCurrent();

    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $appointment = \App\Ark\Operations\Appointments\Appointment::query()->create([
        'customer_id' => $repairOrder->customer_id,
        'vehicle_id' => $repairOrder->vehicle_id,
        'repair_order_id' => $repairOrder->id,
        'created_by_user_id' => $this->admin->id,
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'concern' => 'Mobile brake visit',
        'status' => \App\Ark\Operations\Appointments\AppointmentStatus::Arrived,
    ]);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-visit', false)
        ->assertSee('data-job-visit-summary', false)
        ->assertSee('Complete visit')
        ->assertSee('Mobile brake visit')
        ->assertSee('Completing the visit does not close the repair order.')
        ->assertSee('Balance due');

    $this->get(route('operations.appointments.show', $appointment))
        ->assertOk()
        ->assertSee('data-appointment-visit-complete', false)
        ->assertSee('Complete visit')
        ->assertSee('View job');

    $this->patch(route('operations.appointments.status', $appointment), [
        'status' => 'completed',
        'redirect' => route('operations.repair-orders.jobs.show', [$repairOrder, $concern]),
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect($appointment->fresh()->status->value)->toBe('completed')
        ->and($repairOrder->fresh()->isTerminal())->toBeFalse();
});

it('keeps Open RO on a linked visit when the repair order has no job yet', function () {
    \App\Ark\Operations\Settings\ShopSettings::current()->update(['appointments_enabled' => true]);
    \App\Ark\Operations\Settings\ShopSettings::forgetCurrent();

    $repairOrder = workspaceTabRepairOrder(false);
    $repairOrder->concerns()->delete();
    $repairOrder->refresh();
    $appointment = \App\Ark\Operations\Appointments\Appointment::query()->create([
        'customer_id' => $repairOrder->customer_id,
        'vehicle_id' => $repairOrder->vehicle_id,
        'repair_order_id' => $repairOrder->id,
        'created_by_user_id' => $this->admin->id,
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'concern' => 'Visit without a job yet',
        'status' => \App\Ark\Operations\Appointments\AppointmentStatus::Arrived,
    ]);

    $this->get(route('operations.appointments.show', $appointment))
        ->assertOk()
        ->assertSee('Open RO')
        ->assertSee('This repair order has no job yet. Open RO to add work.')
        ->assertDontSee('data-appointment-view-job', false);

    expect($repairOrder->concerns()->count())->toBe(0);
});

it('adds a job from the job page through the existing concern endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-add-form', false)
        ->assertSee('Add job');

    $response = $this->post(route('operations.repair-orders.concerns.store', $repairOrder), [
        'summary' => 'Cabin air filter',
        'customer_states' => 'Musty smell',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ]);

    $added = $repairOrder->fresh()->concerns()->where('summary', 'Cabin air filter')->first();
    expect($added)->not->toBeNull();
    $response->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $added]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $added]))
        ->assertOk()
        ->assertSee('Cabin air filter')
        ->assertSee('data-job-siblings', false)
        ->assertSee($concern->summary);
});

it('previews and applies a canned job from the job page through the existing apply endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $template = \App\Ark\Operations\WorkTemplates\WorkTemplate::query()->create([
        'title' => 'Cabin air filter service',
        'description' => 'Replace cabin filter',
        'position' => 1,
        'lock_version' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace cabin air filter',
        'quantity' => '0.40',
        'position' => 1,
    ]);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'canned_q' => 'cabin']))
        ->assertOk()
        ->assertSee('data-job-canned-search', false)
        ->assertSee('Cabin air filter service');

    $preview = $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'canned' => $template->id]));
    $preview->assertOk()
        ->assertSee('data-job-canned-preview', false)
        ->assertSee('Replace cabin air filter')
        ->assertSee('Cancel');

    $fingerprint = \App\Ark\Operations\WorkTemplates\WorkTemplateApplyFingerprint::for($template->fresh(['lines']));
    $response = $this->post(route('operations.repair-orders.work-templates.apply', $repairOrder), [
        'work_template_id' => $template->id,
        'lock_version' => 1,
        'preview_fingerprint' => $fingerprint,
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ]);

    $added = $repairOrder->fresh()->concerns()->where('summary', 'Cabin air filter service')->first();
    expect($added)->not->toBeNull();
    $response->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $added]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $added]))
        ->assertOk()
        ->assertSee('Replace cabin air filter');
});

it('rejects a job that belongs to another repair order', function () {
    $repairOrder = jobPathRepairOrder();
    $other = workspaceTabRepairOrder();
    $foreign = RepairOrderConcern::query()->create([
        'repair_order_id' => $other->id,
        'summary' => 'Other job',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 1,
    ]);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $foreign]))
        ->assertNotFound();
});

it('returns from the staff customer preview to the job that opened it', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('/portal-preview?', false)
        ->assertSee('return_to=job', false)
        ->assertSee('concern_id='.$concern->id, false);

    $this->get(route('operations.repair-orders.portal-preview', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]))
        ->assertOk()
        ->assertSee('Staff preview')
        ->assertSee('data-job-preview-return', false)
        ->assertSee(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]), false);

    $this->get(route('operations.repair-orders.portal-preview', $repairOrder))
        ->assertOk()
        ->assertDontSee('data-job-preview-return', false);
});

it('keeps parts catalog, warranty, and canned-job access on the existing repair-order path', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Estimate, parts catalog, deposits, payments, and invoice')
        ->assertSee('Warranty and payers')
        ->assertSee('Canned jobs')
        ->assertSee('Open parts catalog')
        ->assertSee(route('operations.repair-orders.show', $repairOrder).'#builder', false)
        ->assertSee(route('operations.repair-orders.show', $repairOrder).'#parts-rail', false)
        ->assertSee(route('operations.canned-jobs.index'), false);
});

it('removes a job line through the existing destroy endpoint and returns to the job', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $labor = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Labor);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-labor-remove="'.$labor->id.'"', false);

    $this->delete(route('operations.repair-orders.lines.destroy', [$repairOrder, $labor]), [
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect(RepairOrderLine::query()->whereKey($labor->id)->exists())->toBeFalse();
});

it('saves mileage from the job through the existing mileage endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->patch(route('operations.repair-orders.mileage.update', $repairOrder), [
            'mileage_in' => 44168,
            'mileage_out' => 44200,
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertSessionHasNoErrors();

    expect($repairOrder->fresh()->mileage_in)->toBe(44168)
        ->and($repairOrder->fresh()->mileage_out)->toBe(44200);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Out 44,200');
});

it('returns from inspection to the job when the job opened the inspection', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.inspection.show', [
        $repairOrder,
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ]))
        ->assertOk()
        ->assertSee('Return to job')
        ->assertSee('/app/repair-orders/'.$repairOrder->repair_order_id.'/jobs/'.$concern->id, false);

    $this->get(route('operations.repair-orders.inspection.show', $repairOrder))
        ->assertOk()
        ->assertDontSee('Return to job');
});

it('keeps worksheet line removal on the repair order when return_to is omitted', function () {
    $repairOrder = jobPathRepairOrder();
    $labor = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Labor);

    $this->delete(route('operations.repair-orders.lines.destroy', [$repairOrder, $labor]), [
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#estimate-lines');
});

it('shows recorded inspection evidence on the job quality check', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $inspection = app(\App\Ark\Operations\Inspections\EnsureInspectionAction::class)->execute($repairOrder, $this->admin);
    \App\Ark\Operations\Inspections\InspectionItem::query()->create([
        'inspection_id' => $inspection->id,
        'category' => \App\Ark\Operations\Inspections\InspectionItemCategory::Brakes->value,
        'label' => 'Front pads',
        'observed_state' => \App\Ark\Operations\Inspections\InspectionObservedState::Fail,
        'notes' => '[Safety] Pads at 2 mm',
        'position' => 1,
    ]);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-linked-inspection', false)
        ->assertSee('data-job-findings', false)
        ->assertSee('Front pads')
        ->assertSee('Pads at 2 mm')
        ->assertSee('1 recorded finding')
        ->assertSee('no photo')
        ->assertSee('Record recommendation');
});

it('records a recommendation from a job-page inspection finding through the existing endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $inspection = app(\App\Ark\Operations\Inspections\EnsureInspectionAction::class)->execute($repairOrder, $this->admin);
    $item = \App\Ark\Operations\Inspections\InspectionItem::query()->create([
        'inspection_id' => $inspection->id,
        'category' => \App\Ark\Operations\Inspections\InspectionItemCategory::Brakes->value,
        'label' => 'Front pads',
        'observed_state' => \App\Ark\Operations\Inspections\InspectionObservedState::Fail,
        'notes' => '[Safety] Pads at 2 mm',
        'position' => 1,
    ]);

    $this->post(route('operations.repair-orders.inspection.items.recommendations.store', [$repairOrder, $item]), [
        'return_to' => 'job',
        'concern_id' => $concern->id,
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $recommendation = \App\Ark\Operations\Recommendations\Recommendation::query()
        ->where('originating_inspection_item_id', $item->id)
        ->first();
    expect($recommendation)->not->toBeNull();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-recommendation-list', false)
        ->assertSee($recommendation->title)
        ->assertSee('Inspection: Front pads');
});

it('saves concern warranty from the job through the existing warranty endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-warranty-form', false)
        ->assertSee('Open warranty and payers');

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->patch(route('operations.repair-orders.concerns.warranty', [$repairOrder, $concern]), [
            'action' => 'override',
            'return_to' => 'job',
            'warranty' => [
                'months' => 12,
                'miles' => 12000,
                'covers_parts' => '1',
                'covers_labor' => '1',
                'description' => 'Job warranty override',
                'exclusions' => '',
                'third_party' => '0',
            ],
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertSessionHasNoErrors();

    expect($concern->fresh()->inheritsClassWarranty())->toBeFalse()
        ->and($concern->fresh()->warrantyOverridePayload()['months'] ?? null)->toBe(12);

    $this->patch(route('operations.repair-orders.concerns.warranty', [$repairOrder, $concern]), [
        'action' => 'inherit',
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect($concern->fresh()->inheritsClassWarranty())->toBeTrue();
});

it('checks in a linked visit from the job through the existing appointment status', function () {
    \App\Ark\Operations\Settings\ShopSettings::current()->update(['appointments_enabled' => true]);
    \App\Ark\Operations\Settings\ShopSettings::forgetCurrent();

    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $appointment = \App\Ark\Operations\Appointments\Appointment::query()->create([
        'customer_id' => $repairOrder->customer_id,
        'vehicle_id' => $repairOrder->vehicle_id,
        'repair_order_id' => $repairOrder->id,
        'created_by_user_id' => $this->admin->id,
        'starts_at' => now()->addHour(),
        'ends_at' => now()->addHours(2),
        'concern' => 'Mobile brake visit',
        'status' => \App\Ark\Operations\Appointments\AppointmentStatus::Scheduled,
        'service_location_type' => \App\Ark\Operations\Booking\ServiceLocationType::CustomerSite,
        'service_address' => [
            'line1' => '100 Synthetic Way',
            'city' => 'Denver',
            'state' => 'CO',
            'postal_code' => '80202',
        ],
    ]);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-visit-check-in', false)
        ->assertSee('Check in')
        ->assertSee('100 Synthetic Way');

    $this->patch(route('operations.appointments.status', $appointment), [
        'status' => 'arrived',
        'redirect' => route('operations.repair-orders.jobs.show', [$repairOrder, $concern]),
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect($appointment->fresh()->status->value)->toBe('arrived')
        ->and($repairOrder->fresh()->isTerminal())->toBeFalse();
});

it('saves a private technician note from the job through the existing line endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();

    $this->post(route('operations.repair-orders.lines.store', $repairOrder), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Note->value,
        'description' => 'Pads measured at 3 mm',
        'is_private' => '1',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Pads measured at 3 mm')
        ->assertSee('Private note')
        ->assertSee('data-job-note-add', false);

    $note = RepairOrderLine::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('type', RepairOrderLineType::Note)
        ->where('description', 'Pads measured at 3 mm')
        ->first();

    expect($note)->not->toBeNull()
        ->and((bool) $note->is_private)->toBeTrue()
        ->and((bool) $note->visible_to_customer)->toBeFalse();
});

it('shows part quantity, unit price, and part number on the job page', function () {
    $repairOrder = workspaceTabRepairOrder(true);
    $concern = $repairOrder->concerns->first();
    $part = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Part);
    $part->update(['part_number' => 'BP-100']);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('1 · $120.00 · BP-100')
        ->assertSee('name="part_number"', false)
        ->assertSee('name="labor_category_key"', false)
        ->assertSee('name="labor_rate_override_reason"', false);
});

it('keeps existing part number, vendor, core, and source when a job-page part is saved', function () {
    $repairOrder = workspaceTabRepairOrder(true);
    $concern = $repairOrder->concerns->first();
    $part = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Part);
    $part->update([
        'part_number' => 'BP-100',
        'vendor_name' => 'Local supplier',
        'sourcing_notes' => 'Will-call',
        'part_source' => 'shop_supplied',
        'has_core' => true,
        'save_old_part' => true,
    ]);

    $this->patch(route('operations.repair-orders.lines.update', [$repairOrder, $part]), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Part->value,
        'description' => 'Front brake pads',
        'quantity' => '1.00',
        'part_cost' => '60.00',
        'unit_price' => '120.00',
        'unit_price_override' => '1',
        'pricing_mode' => 'manual',
        'part_number' => 'BP-100',
        'vendor_name' => 'Local supplier',
        'sourcing_notes' => 'Will-call',
        'part_source' => 'shop_supplied',
        'has_core' => '1',
        'save_old_part' => '1',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    $part->refresh();

    expect($part->part_number)->toBe('BP-100')
        ->and($part->vendor_name)->toBe('Local supplier')
        ->and($part->sourcing_notes)->toBe('Will-call')
        ->and((bool) $part->has_core)->toBeTrue()
        ->and((bool) $part->save_old_part)->toBeTrue();
});

it('keeps the existing labor category when a job-page labor line is saved', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $labor = $repairOrder->lines->firstWhere('type', RepairOrderLineType::Labor);
    $labor->update([
        'labor_category_key' => 'mechanical',
        'labor_category_name' => 'Mechanical',
        'labor_entered_hours' => '1.20',
    ]);

    $this->patch(route('operations.repair-orders.lines.update', [$repairOrder, $labor]), [
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor->value,
        'description' => 'Replace front pads',
        'quantity' => '1.20',
        'labor_entered_hours' => '1.20',
        'unit_price' => '150.00',
        'unit_price_override' => '1',
        'labor_category_key' => 'mechanical',
        'labor_hours_overridden' => '1',
        'labor_override_reason' => 'Keep billed hours from the job page',
        'labor_rate_override_reason' => 'management_approval',
        'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        'return_to' => 'job',
    ])->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]));

    expect($labor->fresh()->labor_category_key)->toBe('mechanical');
});

it('assigns a technician from the job page through the existing assignment endpoint', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $technician = User::factory()->create(['name' => 'Alex Tech'])->assignRole(ArkRole::Technician->value);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('data-job-technician-form', false)
        ->assertSee('Alex Tech');

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->patch(route('operations.repair-orders.technician-assignment.update', $repairOrder), [
            'assigned_technician_id' => $technician->id,
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertSessionHasNoErrors();

    expect($repairOrder->fresh()->assigned_technician_id)->toBe($technician->id);

    $this->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Alex Tech')
        ->assertSee('Technician assigned: Alex Tech.');
});

it('keeps unsaved job edits after a failed save', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $originalSummary = $concern->summary;

    $this->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]))
        ->patch(route('operations.repair-orders.concerns.update', [$repairOrder, $concern]), [
            'summary' => '',
            'customer_states' => 'Keep this unsaved concern text',
            'verified_findings' => 'Keep these unsaved findings',
            'recommendation' => 'Keep this unsaved recommendation',
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
            'return_to' => 'job',
        ])
        ->assertRedirect(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]))
        ->assertSessionHasErrors('summary');

    expect($concern->fresh()->summary)->toBe($originalSummary);

    $this->followingRedirects()
        ->from(route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]))
        ->patch(route('operations.repair-orders.concerns.update', [$repairOrder, $concern]), [
            'summary' => '',
            'customer_states' => 'Keep this unsaved concern text',
            'verified_findings' => 'Keep these unsaved findings',
            'recommendation' => 'Keep this unsaved recommendation',
            'opened_estimate_version' => $repairOrder->fresh()->estimate_version,
            'return_to' => 'job',
        ])
        ->assertOk()
        ->assertSee('data-job-edit-form', false)
        ->assertSee('Keep this unsaved concern text')
        ->assertSee('Keep these unsaved findings')
        ->assertSee('Keep this unsaved recommendation');
});

it('hides job prices from a technician without financial access', function () {
    $repairOrder = jobPathRepairOrder();
    $concern = $repairOrder->concerns->first();
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.jobs.show', [$repairOrder, $concern]))
        ->assertOk()
        ->assertSee('Replace front pads')
        ->assertSee('1.2 billed hrs')
        ->assertDontSee('$150.00/hr')
        ->assertDontSee('$180.00')
        ->assertDontSee('Job subtotal')
        ->assertDontSee('Open payment workspace')
        ->assertDontSee('Print estimate')
        ->assertDontSee('data-ro-builder-send', false)
        ->assertDontSee('Send estimate')
        ->assertDontSee('Customer preview')
        ->assertDontSee('Canned jobs')
        ->assertDontSee('Open parts catalog')
        ->assertDontSee('Open warranty and payers')
        ->assertDontSee('Estimate, parts catalog, deposits, payments, and invoice')
        ->assertSee('Inspection')
        ->assertSee('History');

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.estimate.pdf', $repairOrder))
        ->assertForbidden();
});
