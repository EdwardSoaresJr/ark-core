<?php

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimatePage;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\FitmentStatus;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderEstimateInstrumentProjection;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderPosting;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateAction;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateController;
use App\Ark\Operations\WorkTemplates\ResolveHistoricalWorkRecall;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
});

function i0TemplateWithUnknownParts(): WorkTemplate
{
    $template = WorkTemplate::query()->create([
        'title' => 'I0 Brake Job',
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace front brake pads and rotors',
        'quantity' => '1.00',
        'position' => 1,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Machine rotors',
        'quantity' => '0.50',
        'position' => 2,
    ]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Front brake pads',
        'quantity' => '1.00',
        'part_cost_cents' => null,
        'unit_price_cents' => null,
        'position' => 3,
    ]);

    return $template->fresh('lines');
}

function i0OpenRepairOrder(): RepairOrder
{
    $customer = Customer::query()->create([
        'first_name' => 'I0',
        'last_name' => 'Customer',
        'phone' => '5551002000',
        'email' => 'i0-customer@example.test',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Toyota',
        'model' => 'Tacoma',
        'engine' => '3.5L',
        'engine_display' => '3.5L',
        'displacement_liters' => 3.5,
        'drivetrain' => '4wd',
        'drive' => '4WD/4-Wheel Drive/4x4',
    ]);

    return RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'I0 integrity',
    ]);
}

test('null template part cost remains null and unresolved sell is machine-checkable', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = i0TemplateWithUnknownParts();
    $ro = i0OpenRepairOrder();

    $result = app(ApplyWorkTemplateAction::class)->handle($ro, $template, $actor);
    $part = $ro->lines()->where('type', RepairOrderLineType::Part->value)->first();

    expect($part->part_cost_cents)->toBeNull()
        ->and($part->acquisition_cost_basis)->toBe(AcquisitionCostBasis::Unknown)
        ->and($part->selling_price_basis)->toBe(SellingPriceBasis::Unresolved)
        ->and($part->fitment_status)->toBe(FitmentStatus::Unknown)
        ->and($part->unit_price_cents)->toBe(0)
        ->and($part->profitabilityIsUnknown())->toBeTrue();
});

test('intentional zero template part cost remains intentional zero', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = WorkTemplate::query()->create(['title' => 'Promo pad', 'position' => 1]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Promo pad',
        'quantity' => '1.00',
        'part_cost_cents' => 0,
        'unit_price_cents' => 0,
        'position' => 1,
    ]);
    $ro = i0OpenRepairOrder();

    app(ApplyWorkTemplateAction::class)->handle($ro, $template->fresh('lines'), $actor);
    $part = $ro->lines()->where('type', RepairOrderLineType::Part->value)->first();

    expect($part->part_cost_cents)->toBe(0)
        ->and($part->acquisition_cost_basis)->toBe(AcquisitionCostBasis::IntentionalZero)
        ->and($part->selling_price_basis)->toBe(SellingPriceBasis::IntentionalZero);
});

test('unresolved included work blocks customer estimate token creation', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = i0TemplateWithUnknownParts();
    $ro = i0OpenRepairOrder();
    app(ApplyWorkTemplateAction::class)->handle($ro, $template, $actor);

    expect(fn () => app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro, $actor))
        ->toThrow(ValidationException::class);
});

test('known sell with unknown cost requires acknowledgment before customer estimate', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = WorkTemplate::query()->create(['title' => 'Priced unknown cost', 'position' => 1]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Pad set',
        'quantity' => '1.00',
        'part_cost_cents' => null,
        'unit_price_cents' => 15600,
        'position' => 1,
    ]);
    $ro = i0OpenRepairOrder();
    app(ApplyWorkTemplateAction::class)->handle($ro, $template->fresh('lines'), $actor);
    $part = $ro->lines()->where('type', RepairOrderLineType::Part->value)->first();

    expect($part->selling_price_basis)->toBe(SellingPriceBasis::Established)
        ->and($part->acquisition_cost_basis)->toBe(AcquisitionCostBasis::Unknown);

    expect(fn () => app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro, $actor))
        ->toThrow(ValidationException::class);

    $this->actingAs($actor)
        ->post(route('operations.repair-orders.lines.acknowledge-unknown-cost', [$ro, $part]))
        ->assertRedirect();

    $token = app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro->fresh(), $actor);
    expect($token->plainToken)->not->toBeEmpty();
});

test('authorization of unresolved concern is blocked while unrelated complete concern can approve', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = i0TemplateWithUnknownParts();
    $ro = i0OpenRepairOrder();
    $unresolved = app(ApplyWorkTemplateAction::class)->handle($ro, $template, $actor);

    $complete = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Complete diagnostic',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $wg = $complete->workGroups()->create(['title' => 'Diag', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $complete->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Diagnostic',
        'quantity' => '1.00',
        'unit_price_cents' => 16500,
        'part_cost_cents' => null,
        'subtotal_cents' => 16500,
        'selling_price_basis' => SellingPriceBasis::Established->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
        'fitment_status' => FitmentStatus::NotApplicable->value,
    ]);

    $auth = app(RecordCustomerAuthorizationAction::class);

    expect(fn () => $auth->execute(
        $ro->fresh(['concerns', 'customer']),
        ApprovalType::Partial,
        ApprovalSource::InPerson,
        'Advisor',
        null,
        null,
        [
            (string) $unresolved['concern']->id => RepairOrderConcernDisposition::Approved->value,
            (string) $complete->id => RepairOrderConcernDisposition::Recommended->value,
        ],
        null,
        $actor,
    ))->toThrow(ValidationException::class);

    $auth->execute(
        $ro->fresh(['concerns', 'customer']),
        ApprovalType::Partial,
        ApprovalSource::InPerson,
        'Advisor',
        null,
        null,
        [
            (string) $unresolved['concern']->id => RepairOrderConcernDisposition::Deferred->value,
            (string) $complete->id => RepairOrderConcernDisposition::Approved->value,
        ],
        null,
        $actor,
    );

    expect($complete->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved);
});

test('historical recall uses work-group observations and proportional multi-line prepare', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = i0TemplateWithUnknownParts();

    // Seed one historical work group with two labor lines totaling 3.25h and matching descriptions.
    $customer = Customer::query()->create(['first_name' => 'Hist', 'last_name' => 'I0', 'phone' => '5553334444']);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Toyota',
        'model' => 'Tacoma',
        'engine' => '3.5L',
        'engine_display' => '3.5L',
        'displacement_liters' => 3.5,
        'drivetrain' => '4wd',
        'drive' => '4WD/4-Wheel Drive/4x4',
    ]);
    $histRo = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'close_variant_key' => 'paid',
        'posted_at' => now()->subDay(),
        'closed_at' => now()->subDay(),
        'concern_summary' => 'I0 Brake Job historical',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $histRo->id,
        'summary' => 'I0 Brake Job',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    $wg = $concern->workGroups()->create([
        'title' => 'I0 Brake Job',
        'position' => 1,
        'created_from_template_id' => $template->id,
    ]);
    foreach ([
        ['Replace front brake pads and rotors', '2.00'],
        ['Machine rotors', '1.25'],
    ] as $index => [$description, $hours]) {
        $histRo->lines()->create([
            'repair_order_concern_id' => $concern->id,
            'repair_order_work_group_id' => $wg->id,
            'type' => RepairOrderLineType::Labor,
            'description' => $description,
            'quantity' => $hours,
            'labor_entered_hours' => $hours,
            'unit_price_cents' => 16500,
            'subtotal_cents' => (int) round(((float) $hours) * 16500),
        ]);
    }

    $current = i0OpenRepairOrder();
    $recall = app(ResolveHistoricalWorkRecall::class)->for($current, $template);

    expect($recall->sampleCount)->toBe(1)
        ->and($recall->medianHours)->toBe(3.25)
        ->and($recall->templateDefaultHours)->toBe(1.5)
        ->and($recall->preparesLabor)->toBeTrue();

    $laborIds = $template->lines->filter(fn ($l) => $l->type->isLabor())->values();
    expect($recall->hoursByTemplateLineId[(int) $laborIds[0]->id])->toBe(2.17)
        ->and($recall->hoursByTemplateLineId[(int) $laborIds[1]->id])->toBe(1.08);

    $result = app(ApplyWorkTemplateAction::class)->handle(
        $current,
        $template,
        $actor,
        null,
        [
            'tier' => $recall->tier->value,
            'hours_by_template_line_id' => $recall->hoursByTemplateLineId,
        ],
    );

    $labors = $current->lines()->where('type', RepairOrderLineType::Labor->value)->orderBy('id')->get();
    expect((float) $labors[0]->quantity)->toBe(2.17)
        ->and((float) $labors[1]->quantity)->toBe(1.08)
        ->and(round((float) $labors->sum(fn ($l) => (float) $l->quantity), 2))->toBe(3.25);
});

test('tampered client historical hours are rejected by apply endpoint', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = i0TemplateWithUnknownParts();
    $ro = i0OpenRepairOrder();

    $this->actingAs($actor)
        ->from(route('operations.repair-orders.show', $ro))
        ->post(route('operations.repair-orders.work-templates.apply', $ro), [
            'work_template_id' => $template->id,
            'historical_labor_hours' => '9.99',
            'historical_match_tier' => 'exact',
            'historical_labor_confirmed' => '1',
            'apply_historical_labor' => '1',
        ])
        ->assertSessionHasErrors('historical_labor_hours');
});

test('billable readiness ignores specialized package lines', function () {
    $ro = i0OpenRepairOrder();
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Testing Package',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $wg = $concern->workGroups()->create(['title' => 'Testing Package', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $concern->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Package,
        'description' => 'Testing Package',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
        'part_cost_cents' => null,
        'subtotal_cents' => 0,
    ]);

    expect(app(BillableWorkReadiness::class)->blockingReasonsForLines($ro->lines()->get()))->toBe([]);
});

test('acknowledgment rejects verified intentional-zero customer-supplied and unresolved sell', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $ro = i0OpenRepairOrder();
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Ack matrix',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $wg = $concern->workGroups()->create(['title' => 'Ack', 'position' => 1]);

    $verified = $ro->lines()->create([
        'repair_order_concern_id' => $concern->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Verified pad',
        'quantity' => '1.00',
        'unit_price_cents' => 10000,
        'part_cost_cents' => 4000,
        'subtotal_cents' => 10000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
        'selling_price_basis' => SellingPriceBasis::Established->value,
    ]);

    $this->actingAs($actor)
        ->post(route('operations.repair-orders.lines.acknowledge-unknown-cost', [$ro, $verified]))
        ->assertSessionHasErrors('line');

    expect($verified->fresh()->unknown_cost_acknowledged_at)->toBeNull();

    $unresolvedSell = $ro->lines()->create([
        'repair_order_concern_id' => $concern->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Unresolved sell pad',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
        'part_cost_cents' => null,
        'subtotal_cents' => 0,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
        'selling_price_basis' => SellingPriceBasis::Unresolved->value,
    ]);

    $this->actingAs($actor)
        ->post(route('operations.repair-orders.lines.acknowledge-unknown-cost', [$ro, $unresolvedSell]))
        ->assertSessionHasErrors('line');
});

test('deferred unresolved work does not block finalization of approved work', function () {
    $ro = i0OpenRepairOrder();
    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Approved complete',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $approvedWg = $approved->workGroups()->create(['title' => 'Approved', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $approved->id,
        'repair_order_work_group_id' => $approvedWg->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Diagnostic',
        'quantity' => '1.00',
        'unit_price_cents' => 16500,
        'subtotal_cents' => 16500,
        'selling_price_basis' => SellingPriceBasis::Established->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
        'fitment_status' => FitmentStatus::NotApplicable->value,
    ]);

    $deferred = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Deferred unresolved',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 2,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $deferredWg = $deferred->workGroups()->create(['title' => 'Deferred', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $deferred->id,
        'repair_order_work_group_id' => $deferredWg->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Unresolved deferred pad',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
        'part_cost_cents' => null,
        'subtotal_cents' => 0,
        'selling_price_basis' => SellingPriceBasis::Unresolved->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
        'fitment_status' => FitmentStatus::Unknown->value,
    ]);

    expect(app(BillableWorkReadiness::class)->blockingReasonsForFinalization($ro->fresh(['lines.concern', 'concerns'])))
        ->toBe([]);
});

test('postWhenReady shares I0 finalization guard with post', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $ro = i0OpenRepairOrder();
    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Approved unresolved',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $wg = $approved->workGroups()->create(['title' => 'Approved', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $approved->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Unresolved approved pad',
        'quantity' => '1.00',
        'unit_price_cents' => 0,
        'part_cost_cents' => null,
        'subtotal_cents' => 0,
        'selling_price_basis' => SellingPriceBasis::Unresolved->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
    ]);

    $posting = app(RepairOrderPosting::class);
    $fresh = $ro->fresh(['lines.concern', 'concerns']);

    expect(app(BillableWorkReadiness::class)->blockingReasonsForFinalization($fresh))
        ->not->toBeEmpty();

    // Soft auto-post uses the same blockingReason() authority as post() and never posts when blocked.
    $unchanged = $posting->postWhenReady($fresh, $actor);
    expect($unchanged->posted_at)->toBeNull()
        ->and($posting->blockingReason($fresh))->not->toBeNull();
});

test('existing customer estimate token cannot authorize after work becomes unresolved', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = WorkTemplate::query()->create(['title' => 'Complete priced', 'position' => 1]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Complete pad',
        'quantity' => '1.00',
        'part_cost_cents' => 4000,
        'unit_price_cents' => 10000,
        'position' => 1,
    ]);
    $ro = i0OpenRepairOrder();
    app(ApplyWorkTemplateAction::class)->handle($ro, $template->fresh('lines'), $actor);

    $token = app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro->fresh(), $actor);
    expect($token->plainToken)->not->toBeEmpty();

    $part = $ro->lines()->where('type', RepairOrderLineType::Part->value)->first();
    $part->forceFill([
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'selling_price_basis' => SellingPriceBasis::Unresolved->value,
        'part_cost_cents' => null,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
        'unknown_cost_acknowledged_at' => null,
    ])->save();

    $page = app(PortalEstimatePage::class)->render(
        accessToken: EstimateAccessToken::query()->where('token_hash', EstimateAccessToken::hashPlainToken($token->plainToken))->firstOrFail(),
        plainToken: $token->plainToken,
        recordCustomerView: false,
    );

    expect($page->getData()['customerFacingBlocked'])->toBeTrue()
        ->and($page->getData()['canAuthorize'])->toBeFalse();
});

test('single-labor historical groups require matching description before prepare', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = WorkTemplate::query()->create(['title' => 'Single labor A', 'position' => 1]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace front brake pads',
        'quantity' => '1.50',
        'position' => 1,
    ]);

    $customer = Customer::query()->create(['first_name' => 'Hist', 'last_name' => 'Single', 'phone' => '5557778888']);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2017,
        'make' => 'Toyota',
        'model' => 'Tacoma',
        'engine' => '3.5L',
        'engine_display' => '3.5L',
        'displacement_liters' => 3.5,
        'drivetrain' => '4wd',
        'drive' => '4WD/4-Wheel Drive/4x4',
    ]);
    $histRo = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::Closed,
        'close_variant_key' => 'paid',
        'posted_at' => now()->subDay(),
        'closed_at' => now()->subDay(),
        'concern_summary' => 'Different labor history',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $histRo->id,
        'summary' => 'Oil change',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
    ]);
    $wg = $concern->workGroups()->create([
        'title' => 'Oil change',
        'position' => 1,
        'created_from_template_id' => $template->id,
    ]);
    $histRo->lines()->create([
        'repair_order_concern_id' => $concern->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Perform oil change',
        'quantity' => '0.80',
        'labor_entered_hours' => '0.80',
        'unit_price_cents' => 16500,
        'subtotal_cents' => 13200,
    ]);

    $current = i0OpenRepairOrder();
    $recall = app(ResolveHistoricalWorkRecall::class)->for($current, $template->fresh('lines'));

    expect($recall->sampleCount)->toBe(1)
        ->and($recall->preparesLabor)->toBeFalse()
        ->and($recall->hoursByTemplateLineId)->toBeNull();
});

test('aggregate parts gross profit is not established when an unknown-cost part is present', function () {
    $concern = new RepairOrderConcern([
        'disposition' => RepairOrderConcernDisposition::Approved,
        'summary' => 'Mixed cost',
    ]);
    $concern->id = 21;

    $known = new RepairOrderLine([
        'type' => RepairOrderLineType::Part,
        'repair_order_concern_id' => 21,
        'description' => 'Part A',
        'quantity' => '1.00',
        'part_cost_cents' => 6000,
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified,
        'selling_price_basis' => SellingPriceBasis::Established,
    ]);
    $known->id = 1;
    $known->setRelation('concern', $concern);

    $unknown = new RepairOrderLine([
        'type' => RepairOrderLineType::Part,
        'repair_order_concern_id' => 21,
        'description' => 'Part B',
        'quantity' => '1.00',
        'part_cost_cents' => null,
        'unit_price_cents' => 20000,
        'subtotal_cents' => 20000,
        'total_cents' => 20000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown,
        'selling_price_basis' => SellingPriceBasis::Established,
    ]);
    $unknown->id = 2;
    $unknown->setRelation('concern', $concern);

    $repairOrder = new RepairOrder;
    $repairOrder->repair_order_id = 99;
    $repairOrder->setRelation('concerns', collect([$concern]));
    $repairOrder->setRelation('lines', collect([$known, $unknown]));
    $repairOrder->setRelation('assignedTechnician', null);

    $totals = new EstimateTotals(
        lines: collect([$known, $unknown]),
        concernSubtotals: [21 => 30000],
        laborCents: 0,
        partsCents: 30000,
        feesCents: 0,
        taxCents: 0,
        grossLaborCents: 0,
        grossPartsCents: 30000,
    );

    $projection = RepairOrderEstimateInstrumentProjection::for($repairOrder, $totals);
    $margin = collect($projection['instruments'])->firstWhere('key', 'margin');
    $labels = collect($margin['inspect']['items'])->pluck('label')->all();
    $partsGp = collect($margin['inspect']['items'])->firstWhere('label', 'Parts GP')['detail'] ?? null;

    expect($margin['value'])->toBe('Incomplete')
        ->and($margin['badge'])->toBe('Incomplete cost')
        ->and($partsGp)->toContain('known')
        ->and($labels)->toContain('Unknown-cost parts sell')
        ->and($margin['inspect']['footer'])->toContain('not treated as zero COGS');

    // Known GP on Part A is $40 — never report $240 as established parts GP.
    expect($partsGp)->toStartWith('$40.00');
});
