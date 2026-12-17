<?php

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RepairOrderFinancialPresenter;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimatePage;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\FitmentStatus;
use App\Ark\Operations\RepairOrders\PartLineSource;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderEstimateInstrumentProjection;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderPosting;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Ark\Operations\RepairOrders\SyncLinePricingReadiness;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\ApplyWorkTemplateAction;
use App\Ark\Operations\WorkTemplates\ResolveHistoricalWorkRecall;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

    presentCustomerEstimate($ro->fresh(), $actor);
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
            ...cannedJobApplyFields($actor, $ro, $template),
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

    presentCustomerEstimate($ro->fresh(), $actor);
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

    $grossProfit = collect($margin['inspect']['items'])->firstWhere('label', 'Gross profit')['detail'] ?? null;
    $knownContribution = collect($margin['inspect']['items'])->firstWhere('label', 'Known-cost contribution (partial)')['detail'] ?? null;

    expect($margin['value'])->toBe('Incomplete')
        ->and($margin['badge'])->toBe('Incomplete cost')
        ->and($partsGp)->toContain('known')
        ->and($labels)->toContain('Unknown-cost parts sell')
        ->and($labels)->toContain('Known-cost contribution (partial)')
        ->and($grossProfit)->toBe('Incomplete')
        ->and($knownContribution)->toBe('$40.00')
        ->and($margin['inspect']['footer'])->toContain('not treated as zero COGS')
        ->and($margin['inspect']['footer'])->toContain('not established total gross profit');

    // Known GP on Part A is $40 — never report $240 as established parts GP or as total GP.
    expect($partsGp)->toStartWith('$40.00');
});

test('incomplete margin inspect never presents partial known contribution as total gross profit', function () {
    $concern = new RepairOrderConcern([
        'disposition' => RepairOrderConcernDisposition::Approved,
        'summary' => 'Mixed incomplete costs',
    ]);
    $concern->id = 51;

    $knownPart = new RepairOrderLine([
        'type' => RepairOrderLineType::Part,
        'repair_order_concern_id' => 51,
        'description' => 'Known pad',
        'quantity' => '1.00',
        'part_cost_cents' => 6000,
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified,
        'selling_price_basis' => SellingPriceBasis::Established,
    ]);
    $knownPart->id = 1;
    $knownPart->setRelation('concern', $concern);

    $unknownPart = new RepairOrderLine([
        'type' => RepairOrderLineType::Part,
        'repair_order_concern_id' => 51,
        'description' => 'Unknown rotor',
        'quantity' => '1.00',
        'part_cost_cents' => null,
        'unit_price_cents' => 20000,
        'subtotal_cents' => 20000,
        'total_cents' => 20000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown,
        'selling_price_basis' => SellingPriceBasis::Established,
    ]);
    $unknownPart->id = 2;
    $unknownPart->setRelation('concern', $concern);

    $labor = new RepairOrderLine([
        'type' => RepairOrderLineType::Labor,
        'repair_order_concern_id' => 51,
        'description' => 'Brake labor',
        'quantity' => '1.00',
        'labor_billed_hours' => '1.00',
        'unit_price_cents' => 16500,
        'subtotal_cents' => 16500,
        'total_cents' => 16500,
        'selling_price_basis' => SellingPriceBasis::Established,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable,
    ]);
    $labor->id = 3;
    $labor->setRelation('concern', $concern);

    $tech = new User(['name' => 'Tech Missing Cost']);
    $tech->labor_cost_cents = null;

    $repairOrder = new RepairOrder;
    $repairOrder->repair_order_id = 510;
    $repairOrder->setRelation('concerns', collect([$concern]));
    $repairOrder->setRelation('lines', collect([$knownPart, $unknownPart, $labor]));
    $repairOrder->setRelation('assignedTechnician', $tech);

    // Fees included in known-cost contribution when costs incomplete (parts known GP $40 + labor incomplete + fees $5).
    $totals = new EstimateTotals(
        lines: collect([$knownPart, $unknownPart, $labor]),
        concernSubtotals: [51 => 46500],
        laborCents: 16500,
        partsCents: 30000,
        feesCents: 500,
        taxCents: 0,
        grossLaborCents: 16500,
        grossPartsCents: 30000,
    );

    $projection = RepairOrderEstimateInstrumentProjection::for($repairOrder, $totals);
    $margin = collect($projection['instruments'])->firstWhere('key', 'margin');
    $items = collect($margin['inspect']['items']);
    $byLabel = $items->mapWithKeys(fn (array $row) => [$row['label'] => $row['detail']]);

    expect($margin['value'])->toBe('Incomplete')
        ->and($byLabel->get('Gross profit'))->toBe('Incomplete')
        ->and($byLabel->get('Known-cost contribution (partial)'))->toBe('$45.00')
        ->and($byLabel->get('Parts GP'))->toBe('$40.00 known')
        ->and($byLabel->get('Labor GP'))->toBe('Incomplete')
        ->and($byLabel->get('Labor margin'))->toBe('Incomplete')
        ->and($byLabel->get('Profit / hour'))->toBe('Incomplete')
        ->and($byLabel->get('Effective labor rate'))->toBe('$165.00/hr')
        ->and($byLabel->get('Unknown-cost parts sell'))->toBe('$200.00')
        ->and($items->firstWhere('label', 'Gross profit')['detail'] ?? null)->not->toContain('known')
        ->and($margin['inspect']['footer'])->toContain('shop fees')
        ->and($margin['inspect']['footer'])->toContain('not established total gross profit');

    // Explicit zero labor rate remains established zero — not Incomplete — when costs otherwise complete.
    $zeroTech = new User(['name' => 'Zero Rate Tech']);
    $zeroTech->labor_cost_cents = 0;
    $completePartsOnly = new RepairOrder;
    $completePartsOnly->repair_order_id = 511;
    $completePartsOnly->setRelation('concerns', collect([$concern]));
    $completePartsOnly->setRelation('lines', collect([$knownPart]));
    $completePartsOnly->setRelation('assignedTechnician', $zeroTech);
    $partsOnlyTotals = new EstimateTotals(
        lines: collect([$knownPart]),
        concernSubtotals: [51 => 10000],
        laborCents: 0,
        partsCents: 10000,
        feesCents: 0,
        taxCents: 0,
        grossLaborCents: 0,
        grossPartsCents: 10000,
    );
    $completeMargin = collect(RepairOrderEstimateInstrumentProjection::for($completePartsOnly, $partsOnlyTotals)['instruments'])
        ->firstWhere('key', 'margin');
    $completeItems = collect($completeMargin['inspect']['items'])->mapWithKeys(fn (array $row) => [$row['label'] => $row['detail']]);

    expect($completeMargin['value'])->toBe('40%')
        ->and($completeItems->get('Gross profit'))->toBe('$40.00')
        ->and($completeItems->has('Known-cost contribution (partial)'))->toBeFalse();
});

test('unknown direct labor cost does not establish 100 percent labor margin', function () {
    $concern = new RepairOrderConcern([
        'disposition' => RepairOrderConcernDisposition::Approved,
        'summary' => 'Labor cost unknown',
    ]);
    $concern->id = 31;

    $labor = new RepairOrderLine([
        'type' => RepairOrderLineType::Labor,
        'repair_order_concern_id' => 31,
        'description' => 'Diagnostic',
        'quantity' => '1.00',
        'labor_billed_hours' => '1.00',
        'unit_price_cents' => 16500,
        'subtotal_cents' => 16500,
        'total_cents' => 16500,
        'selling_price_basis' => SellingPriceBasis::Established,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable,
    ]);
    $labor->id = 1;
    $labor->setRelation('concern', $concern);

    $part = new RepairOrderLine([
        'type' => RepairOrderLineType::Part,
        'repair_order_concern_id' => 31,
        'description' => 'Known pad',
        'quantity' => '1.00',
        'part_cost_cents' => 6000,
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified,
        'selling_price_basis' => SellingPriceBasis::Established,
    ]);
    $part->id = 2;
    $part->setRelation('concern', $concern);

    $tech = new User(['name' => 'Tech Without Cost']);
    $tech->labor_cost_cents = null;

    $repairOrder = new RepairOrder;
    $repairOrder->repair_order_id = 100;
    $repairOrder->setRelation('concerns', collect([$concern]));
    $repairOrder->setRelation('lines', collect([$labor, $part]));
    $repairOrder->setRelation('assignedTechnician', $tech);

    $totals = new EstimateTotals(
        lines: collect([$labor, $part]),
        concernSubtotals: [31 => 26500],
        laborCents: 16500,
        partsCents: 10000,
        feesCents: 0,
        taxCents: 0,
        grossLaborCents: 16500,
        grossPartsCents: 10000,
    );

    $projection = RepairOrderEstimateInstrumentProjection::for($repairOrder, $totals);
    $margin = collect($projection['instruments'])->firstWhere('key', 'margin');
    $laborInstrument = collect($projection['instruments'])->firstWhere('key', 'labor');
    $laborMargin = collect($margin['inspect']['items'])->firstWhere('label', 'Labor margin')['detail'] ?? null;
    $partsGp = collect($margin['inspect']['items'])->firstWhere('label', 'Parts GP')['detail'] ?? null;
    $profitPerHour = collect($margin['inspect']['items'])->firstWhere('label', 'Profit / hour')['detail'] ?? null;
    $elr = collect($margin['inspect']['items'])->firstWhere('label', 'Effective labor rate')['detail'] ?? null;

    expect($margin['value'])->toBe('Incomplete')
        ->and($laborInstrument['badge'])->toBe('Incomplete cost')
        ->and($laborMargin)->toBe('Incomplete')
        ->and($profitPerHour)->toBe('Incomplete')
        ->and($partsGp)->toBe('$40.00')
        ->and($elr)->toBe('$165.00/hr');
});

test('explicit zero technician labor cost establishes zero direct labor cost', function () {
    $concern = new RepairOrderConcern([
        'disposition' => RepairOrderConcernDisposition::Approved,
        'summary' => 'Zero labor cost',
    ]);
    $concern->id = 32;

    $labor = new RepairOrderLine([
        'type' => RepairOrderLineType::Labor,
        'repair_order_concern_id' => 32,
        'description' => 'Courtesy labor',
        'quantity' => '1.00',
        'labor_billed_hours' => '1.00',
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'selling_price_basis' => SellingPriceBasis::Established,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable,
    ]);
    $labor->id = 1;
    $labor->setRelation('concern', $concern);

    $tech = new User(['name' => 'Owner Tech']);
    $tech->labor_cost_cents = 0;

    $repairOrder = new RepairOrder;
    $repairOrder->repair_order_id = 101;
    $repairOrder->setRelation('concerns', collect([$concern]));
    $repairOrder->setRelation('lines', collect([$labor]));
    $repairOrder->setRelation('assignedTechnician', $tech);

    $totals = new EstimateTotals(
        lines: collect([$labor]),
        concernSubtotals: [32 => 10000],
        laborCents: 10000,
        partsCents: 0,
        feesCents: 0,
        taxCents: 0,
        grossLaborCents: 10000,
        grossPartsCents: 0,
    );

    $projection = RepairOrderEstimateInstrumentProjection::for($repairOrder, $totals);
    $margin = collect($projection['instruments'])->firstWhere('key', 'margin');
    $laborGp = collect($margin['inspect']['items'])->firstWhere('label', 'Labor GP')['detail'] ?? null;

    expect($margin['value'])->toBe('100%')
        ->and($laborGp)->toBe('$100.00');
});

test('new part explicit zero sell without intentional flag stays unresolved', function () {
    $sync = app(SyncLinePricingReadiness::class);

    $unresolved = $sync->attributesForNewPart(null, 0, intentionalZeroSell: false);
    $intentional = $sync->attributesForNewPart(null, 0, intentionalZeroSell: true);
    $missing = $sync->attributesForNewPart(null, null);

    expect($unresolved['selling_price_basis'])->toBe(SellingPriceBasis::Unresolved->value)
        ->and($intentional['selling_price_basis'])->toBe(SellingPriceBasis::IntentionalZero->value)
        ->and($missing['selling_price_basis'])->toBe(SellingPriceBasis::Unresolved->value);
});

test('posting is blocked by I0 readiness with invoice paid and unresolved approved work', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($actor);

    ShopSettings::current()->update(['shop_fee_enabled' => false, 'tax_enabled' => false]);

    $ro = i0OpenRepairOrder();
    $approved = RepairOrderConcern::query()->create([
        'repair_order_id' => $ro->id,
        'summary' => 'Approved work',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 1,
        ...RepairOrderConcern::inheritedBillingAttributes(),
    ]);
    $wg = $approved->workGroups()->create(['title' => 'Approved', 'position' => 1]);
    $ro->lines()->create([
        'repair_order_concern_id' => $approved->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Complete diagnostic',
        'quantity' => '1.00',
        'unit_price_cents' => 15000,
        'subtotal_cents' => 15000,
        'total_cents' => 15000,
        'selling_price_basis' => SellingPriceBasis::Established->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
        'fitment_status' => FitmentStatus::NotApplicable->value,
    ]);
    $part = $ro->lines()->create([
        'repair_order_concern_id' => $approved->id,
        'repair_order_work_group_id' => $wg->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Complete pad',
        'quantity' => '1.00',
        'unit_price_cents' => 10000,
        'part_cost_cents' => 4000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'selling_price_basis' => SellingPriceBasis::Established->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
        'fitment_status' => FitmentStatus::Confirmed->value,
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($ro->fresh());
    issueFinalInvoiceFor($ro->fresh());
    payRepairOrderInFull($ro->fresh());

    $fresh = $ro->fresh(['lines.concern', 'concerns']);
    $posting = app(RepairOrderPosting::class);
    expect($posting->blockingReason($fresh))->toBeNull()
        ->and($fresh->readyToPost())->toBeTrue();

    // After invoice/pay, mutate approved included work to unresolved — I0 must block every posting entry.
    $part->forceFill([
        'unit_price_cents' => 0,
        'part_cost_cents' => null,
        'subtotal_cents' => 0,
        'total_cents' => 0,
        'selling_price_basis' => SellingPriceBasis::Unresolved->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::Unknown->value,
        'fitment_status' => FitmentStatus::Unknown->value,
        'unknown_cost_acknowledged_at' => null,
    ])->save();

    $blocked = $ro->fresh(['lines.concern', 'concerns']);
    $reason = $posting->blockingReason($blocked);
    $totals = app(EstimateTotalsCalculator::class)->totalsFor($blocked);
    $presenter = app(RepairOrderFinancialPresenter::class)->for($blocked, $totals);

    expect($reason)->toContain('Selling price is unresolved')
        ->and($blocked->readyToPost())->toBeFalse()
        ->and($presenter['canPost'])->toBeFalse()
        ->and($presenter['postBlockingReason'])->toContain('Selling price is unresolved');

    // Soft auto-post must not post or roll back payment ledger.
    $unchanged = $posting->postWhenReady($blocked, $actor);
    expect($unchanged->posted_at)->toBeNull();
    expect(fn () => $posting->post($blocked, $actor))->toThrow(HttpException::class);

    $ledgerCount = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $ro->id)
        ->count();
    expect($ledgerCount)->toBeGreaterThan(0);

    // Resolve readiness — posting succeeds.
    $part->forceFill([
        'unit_price_cents' => 10000,
        'subtotal_cents' => 10000,
        'total_cents' => 10000,
        'part_cost_cents' => 4000,
        'selling_price_basis' => SellingPriceBasis::Established->value,
        'acquisition_cost_basis' => AcquisitionCostBasis::Verified->value,
        'fitment_status' => FitmentStatus::Confirmed->value,
    ])->save();

    $ready = $ro->fresh(['lines.concern', 'concerns']);
    expect($posting->blockingReason($ready))->toBeNull();
    $posted = $posting->post($ready, $actor);
    expect($posted->posted_at)->not->toBeNull();
});

test('portal blocked view suppresses live quote totals and pdf availability', function () {
    $actor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $template = WorkTemplate::query()->create(['title' => 'Portal block priced', 'position' => 1]);
    $template->lines()->create([
        'type' => RepairOrderLineType::Part,
        'description' => 'Portal pad',
        'quantity' => '1.00',
        'part_cost_cents' => 4000,
        'unit_price_cents' => 10000,
        'position' => 1,
    ]);
    $ro = i0OpenRepairOrder();
    app(ApplyWorkTemplateAction::class)->handle($ro, $template->fresh('lines'), $actor);

    presentCustomerEstimate($ro->fresh(), $actor);
    $token = app(CreateOrReuseEstimateAccessTokenAction::class)->execute($ro->fresh(), $actor);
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

    $html = $page->render();

    expect($page->getData()['customerFacingBlocked'])->toBeTrue()
        ->and($page->getData()['canAuthorize'])->toBeFalse()
        ->and($page->getData()['estimatePdfAvailable'])->toBeFalse()
        ->and($html)->toContain('This estimate is being updated by the shop')
        ->and($html)->toContain('Pricing for recommended work is still being prepared')
        ->and($html)->not->toContain('portal-estimate-authorize')
        ->and($html)->not->toContain('Acquisition cost');
});

/**
 * Independent expected-value cases for I0 financial integrity.
 * Expected cents/margins are calculated here, not copied from the projection under test.
 */
test('independent expected values cover known unknown labor parts customer-supplied warranty and discounts', function () {
    $approved = new RepairOrderConcern([
        'disposition' => RepairOrderConcernDisposition::Approved,
        'summary' => 'Expected values',
    ]);
    $approved->id = 41;

    $makeLabor = function (int $id, string $hours, int $sellCents) use ($approved): RepairOrderLine {
        $line = new RepairOrderLine([
            'type' => RepairOrderLineType::Labor,
            'repair_order_concern_id' => 41,
            'description' => 'Labor '.$id,
            'quantity' => $hours,
            'labor_billed_hours' => $hours,
            'unit_price_cents' => $sellCents,
            'subtotal_cents' => $sellCents,
            'total_cents' => $sellCents,
            'selling_price_basis' => SellingPriceBasis::Established,
            'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable,
        ]);
        $line->id = $id;
        $line->setRelation('concern', $approved);

        return $line;
    };

    $makePart = function (
        int $id,
        int $sellCents,
        ?int $costCents,
        AcquisitionCostBasis $costBasis,
        SellingPriceBasis $sellBasis = SellingPriceBasis::Established,
        ?PartLineSource $source = null,
    ) use ($approved): RepairOrderLine {
        $line = new RepairOrderLine([
            'type' => RepairOrderLineType::Part,
            'repair_order_concern_id' => 41,
            'description' => 'Part '.$id,
            'quantity' => '1.00',
            'part_cost_cents' => $costCents,
            'unit_price_cents' => $sellCents,
            'subtotal_cents' => $sellCents,
            'total_cents' => $sellCents,
            'acquisition_cost_basis' => $costBasis,
            'selling_price_basis' => $sellBasis,
            'part_source' => $source ?? PartLineSource::ShopSupplied,
        ]);
        $line->id = $id;
        $line->setRelation('concern', $approved);

        return $line;
    };

    $project = function (array $lines, int $laborCents, int $partsCents, ?int $techRateCents) use ($approved): array {
        $ro = new RepairOrder;
        $ro->repair_order_id = 410;
        $ro->setRelation('concerns', collect([$approved]));
        $ro->setRelation('lines', collect($lines));

        if ($techRateCents === null) {
            $ro->setRelation('assignedTechnician', null);
        } else {
            $tech = new User(['name' => 'Expected Tech']);
            $tech->labor_cost_cents = $techRateCents;
            $ro->setRelation('assignedTechnician', $tech);
        }

        $totals = new EstimateTotals(
            lines: collect($lines),
            concernSubtotals: [41 => $laborCents + $partsCents],
            laborCents: $laborCents,
            partsCents: $partsCents,
            feesCents: 0,
            taxCents: 0,
            grossLaborCents: $laborCents,
            grossPartsCents: $partsCents,
        );

        $projection = RepairOrderEstimateInstrumentProjection::for($ro, $totals);
        $margin = collect($projection['instruments'])->firstWhere('key', 'margin');
        $laborInstrument = collect($projection['instruments'])->firstWhere('key', 'labor');
        $items = collect($margin['inspect']['items']);

        return [
            'margin_value' => $margin['value'],
            'margin_badge' => $margin['badge'],
            'labor_badge' => $laborInstrument['badge'] ?? null,
            'parts_gp' => $items->firstWhere('label', 'Parts GP')['detail'] ?? null,
            'labor_gp' => $items->firstWhere('label', 'Labor GP')['detail'] ?? null,
            'labor_margin' => $items->firstWhere('label', 'Labor margin')['detail'] ?? null,
            'profit_per_hour' => $items->firstWhere('label', 'Profit / hour')['detail'] ?? null,
            'elr' => $items->firstWhere('label', 'Effective labor rate')['detail'] ?? null,
        ];
    };

    // 1) Known parts + unknown labor: Parts GP $40 established; overall Incomplete; ELR available.
    $knownPart = $makePart(1, 10000, 6000, AcquisitionCostBasis::Verified);
    $laborUnknown = $makeLabor(2, '1.00', 16500);
    $r1 = $project([$knownPart, $laborUnknown], 16500, 10000, null);
    expect($r1['margin_value'])->toBe('Incomplete')
        ->and($r1['parts_gp'])->toBe('$40.00')
        ->and($r1['labor_margin'])->toBe('Incomplete')
        ->and($r1['profit_per_hour'])->toBe('Incomplete')
        ->and($r1['elr'])->toBe('$165.00/hr')
        ->and($r1['labor_badge'])->toBe('Incomplete cost');

    // 2) Unknown parts + known labor ($55/hr): Labor GP $110; overall Incomplete; Parts GP incomplete subset.
    $unknownPart = $makePart(3, 20000, null, AcquisitionCostBasis::Unknown);
    $laborKnown = $makeLabor(4, '2.00', 22000);
    $r2 = $project([$unknownPart, $laborKnown], 22000, 20000, 5500);
    expect($r2['margin_value'])->toBe('Incomplete')
        ->and($r2['labor_gp'])->toBe('$110.00')
        ->and($r2['labor_margin'])->toBe('50%')
        ->and($r2['parts_gp'])->toBe('$0.00 known');

    // 3) Both unknown → Incomplete everywhere for GP; revenue meters still present.
    $r3 = $project([$unknownPart, $laborUnknown], 16500, 20000, null);
    expect($r3['margin_value'])->toBe('Incomplete')
        ->and($r3['labor_margin'])->toBe('Incomplete')
        ->and($r3['profit_per_hour'])->toBe('Incomplete');

    // 4) Both known: parts $100/$60 + labor 1.0h @$165 with tech $55/hr
    // Independent: Parts GP=40, Labor GP=110, total GP=150 on revenue 265 → margin round(150/265*100)=57%
    $laborBothKnown = $makeLabor(40, '1.00', 16500);
    $r4 = $project([$knownPart, $laborBothKnown], 16500, 10000, 5500);
    expect($r4['margin_value'])->toBe('57%')
        ->and($r4['parts_gp'])->toBe('$40.00')
        ->and($r4['labor_gp'])->toBe('$110.00')
        ->and($r4['margin_badge'])->not->toBe('Incomplete cost');

    // 5) Explicit zero labor cost: 1.0h @$100 sell, rate 0 → Labor GP $100, margin 100%
    $courtesy = $makeLabor(5, '1.00', 10000);
    $r5 = $project([$courtesy], 10000, 0, 0);
    expect($r5['margin_value'])->toBe('100%')
        ->and($r5['labor_gp'])->toBe('$100.00');

    // 6) Owner-performed with configured staff rate ($40/hr): same authority as technician rate — not free, not duplicated.
    $ownerLabor = $makeLabor(6, '1.50', 18000);
    $r6 = $project([$ownerLabor], 18000, 0, 4000);
    // Labor cost = 1.5 * 4000 = 6000; GP = 18000-6000 = 12000 → 67%
    expect($r6['margin_value'])->toBe('67%')
        ->and($r6['labor_gp'])->toBe('$120.00')
        ->and($r6['elr'])->toBe('$120.00/hr');

    // 7) Labor-only known
    $r7 = $project([$laborKnown], 22000, 0, 5500);
    expect($r7['margin_value'])->toBe('50%')
        ->and($r7['labor_gp'])->toBe('$110.00');

    // 8) Parts-only known
    $r8 = $project([$knownPart], 0, 10000, null);
    expect($r8['margin_value'])->toBe('40%')
        ->and($r8['parts_gp'])->toBe('$40.00')
        ->and($r8['labor_badge'])->toBeNull();

    // 9) Customer-supplied: shop COGS $0 on that line; sell $0 intentional.
    $customerPart = $makePart(
        9,
        0,
        null,
        AcquisitionCostBasis::NotApplicable,
        SellingPriceBasis::IntentionalZero,
        PartLineSource::CustomerSupplied,
    );
    $r9 = $project([$customerPart, $laborKnown], 22000, 0, 5500);
    expect($r9['margin_value'])->toBe('50%')
        ->and($r9['labor_gp'])->toBe('$110.00');

    // 10) Discounted RO: gross labor/parts already net of standing discount in EstimateTotals inputs.
    // Independent: discounted labor sell $80 on 1.0h with tech $30 → GP $50 → 63%
    $discountedLabor = $makeLabor(10, '1.00', 8000);
    $r10 = $project([$discountedLabor], 8000, 0, 3000);
    expect($r10['margin_value'])->toBe('63%')
        ->and($r10['labor_gp'])->toBe('$50.00')
        ->and($r10['elr'])->toBe('$80.00/hr');

    // 11) Zero-dollar warranty / complimentary intentional zero sell + intentional zero cost.
    $warranty = $makePart(11, 0, 0, AcquisitionCostBasis::IntentionalZero, SellingPriceBasis::IntentionalZero);
    $r11 = $project([$warranty], 0, 0, null);
    expect($r11['margin_value'])->toBe('n/a');

    // 12) Mixed known + unknown parts lines: known GP $40 only (never $240).
    $r12 = $project([$knownPart, $unknownPart], 0, 30000, null);
    expect($r12['margin_value'])->toBe('Incomplete')
        ->and($r12['parts_gp'])->toStartWith('$40.00');
});
