<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Documents\PdfRenderer;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\Presentation\EstimatePresentationRevision;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\Presentation\RevokeCustomerEstimateAccessAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'portal_signature_required' => false,
        'tax_enabled' => true,
    ]);
    Mail::fake();
    Storage::fake('local');
});

function independentIaRepairOrder(): array
{
    $customer = \App\Ark\Operations\Customers\Customer::query()->create([
        'first_name' => 'Riley',
        'last_name' => 'Nguyen',
        'phone' => '7195554401',
        'email' => 'riley.nguyen@example.test',
        'customer_type' => 'Retail',
    ]);
    $vehicle = \App\Ark\Operations\Vehicles\Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Subaru',
        'model' => 'Outback',
        'vin' => '4S4BSANC6G3123456',
    ]);
    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'Brake noise',
    ]);
    $concern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Front brake pads',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);
    $line = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $concern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace front pads',
        'quantity' => '1.00',
        'unit_price_cents' => 18000,
        'subtotal_cents' => 18000,
        'total_cents' => 18000,
    ]);

    return [$repairOrder->fresh(['customer', 'vehicle', 'concerns.lines', 'lines']), $concern, $line, $customer];
}

test('presentation rechecks locked terminal status before creating a revision', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $stale = $repairOrder->fresh(['customer', 'concerns.lines', 'lines']);

    $repairOrder->forceFill(['status' => RepairOrderStatus::Closed])->save();

    expect(fn () => app(PresentEstimateAction::class)->execute($stale, $advisor))
        ->toThrow(RuntimeException::class);

    expect(EstimatePresentationRevision::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('presentation rechecks locked billable readiness before creating a revision', function () {
    [$repairOrder, , $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $stale = $repairOrder->fresh(['customer', 'concerns.lines', 'lines']);

    $line->forceFill([
        'selling_price_basis' => \App\Ark\Operations\RepairOrders\SellingPriceBasis::Unresolved->value,
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'total_cents' => 0,
    ])->save();

    expect(fn () => app(PresentEstimateAction::class)->execute($stale, $advisor))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(EstimatePresentationRevision::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('failed presented pdf generation does not leave a customer-accessible revision', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->app->instance(PdfRenderer::class, new class implements PdfRenderer
    {
        public function renderEstimate(\App\Ark\Operations\Documents\EstimateDocument $document): string
        {
            throw new RuntimeException('PDF renderer failed.');
        }
    });

    expect(fn () => app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $advisor))
        ->toThrow(RuntimeException::class);

    expect(EstimatePresentationRevision::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0)
        ->and($repairOrder->fresh()->current_presentation_revision_id)->toBeNull();
});

test('zero-dollar presented concern keeps an explicit zero authorized amount', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $line->forceFill([
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'total_cents' => 0,
    ])->save();

    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $amount = app(CustomerEstimatePresentation::class)->presentedAuthorizedAmountCents($revision, [(int) $concern->id]);

    expect($amount)->toBe(0)
        ->and((int) data_get($revision->snapshot_json, 'concerns.0.subtotal_cents'))->toBe(0);
});

test('work-group lines are not double counted in a zero-dollar fallback amount', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $group = RepairOrderWorkGroup::query()->create([
        'repair_order_concern_id' => $concern->id,
        'title' => 'Pads package',
        'position' => 1,
    ]);
    $line->forceFill([
        'repair_order_work_group_id' => $group->id,
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'total_cents' => 0,
    ])->save();

    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $snapshot = $revision->snapshot_json;
    $concernLines = data_get($snapshot, 'concerns.0.lines', []);
    $groupLines = data_get($snapshot, 'concerns.0.work_groups.0.lines', []);

    expect($concernLines)->not->toBeEmpty()
        ->and($groupLines)->not->toBeEmpty();

    $amount = app(CustomerEstimatePresentation::class)->presentedAuthorizedAmountCents($revision, [(int) $concern->id]);
    expect($amount)->toBe(0);
});

test('partial authorization amount uses presented concern commercial total not a duplicated line sum', function () {
    [$repairOrder, $first] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $second = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Cabin filter',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $second->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Cabin filter',
        'quantity' => '1.00',
        'unit_price_cents' => 4200,
        'subtotal_cents' => 4200,
        'total_cents' => 4200,
    ]);

    $revision = presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $presentation = app(CustomerEstimatePresentation::class);
    $firstAmount = $presentation->presentedAuthorizedAmountCents($revision, [(int) $first->id]);
    $bothAmount = $presentation->presentedAuthorizedAmountCents($revision, [(int) $first->id, (int) $second->id]);
    $documentTotal = (int) data_get($revision->snapshot_json, 'totals.total_cents');

    expect($bothAmount)->toBe($documentTotal)
        ->and($firstAmount)->toBeGreaterThan(0)
        ->and($firstAmount)->toBeLessThan($documentTotal);
});

test('authorization replay uses the recorded request rather than only current dispositions', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('d', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $fields = portalPresentationFields($repairOrder);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ])->assertRedirect();

    expect(ApprovalEvent::query()->count())->toBe(1);

    $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Deferred])->save();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ])->assertRedirect();

    expect(ApprovalEvent::query()->count())->toBe(1)
        ->and($concern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Deferred);
});

test('changed concern selections after approval are not treated as the original replay', function () {
    [$repairOrder, $first] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $second = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Wipers',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $second->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Wiper blades',
        'quantity' => '1.00',
        'unit_price_cents' => 2500,
        'subtotal_cents' => 2500,
        'total_cents' => 2500,
    ]);
    presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $plain = str_repeat('e', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $fields = portalPresentationFields($repairOrder);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [
            (string) $first->id => 'approved',
            (string) $second->id => 'declined',
        ],
        ...$fields,
    ])->assertRedirect();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [
            (string) $first->id => 'approved',
            (string) $second->id => 'approved',
        ],
        ...$fields,
    ])->assertRedirect();

    expect(ApprovalEvent::query()->count())->toBe(1)
        ->and($second->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Declined);
});

test('duplicate authorization of the same presented revision does not create a second approval event', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('f', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $fields = portalPresentationFields($repairOrder);
    $payload = [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ];

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), $payload)->assertRedirect();
    $this->post(route('portal.estimates.authorize', ['token' => $plain]), $payload)->assertRedirect();

    expect(ApprovalEvent::query()->count())->toBe(1);
});

test('login review does not remint a replacement token after staff revocation', function () {
    [$repairOrder, , , $customer] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('g', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder->fresh(), $advisor);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.show', $repairOrder->vehicle))
        ->assertOk()
        ->assertDontSee('Review estimate', false);

    expect(EstimateAccessToken::query()->where('repair_order_id', $repairOrder->id)->whereNull('revoked_at')->count())->toBe(0);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();
});

test('staff copy after revoke is a deliberate manage-gated replacement mint', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('h', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder->fresh(), $advisor);

    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $this->actingAs($technician)
        ->getJson(route('operations.repair-orders.estimate-portal-link', $repairOrder))
        ->assertForbidden();

    $response = $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.estimate-portal-link', $repairOrder))
        ->assertOk();

    $url = (string) $response->json('url');
    expect($url)->not->toContain($plain);
    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();
    $this->get($url)->assertOk();
});

test('unpresented recommended work does not show awaiting approval on the customer estimate', function () {
    [$repairOrder] = independentIaRepairOrder();
    $plain = str_repeat('i', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('Awaiting your approval', false)
        ->assertDontSee('AWAITING YOUR APPROVAL', false);
});

test('an unpresented concern title is not repeated from the intake summary', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $repairOrder->forceFill(['concern_summary' => $concern->summary])->save();
    $plain = str_repeat('n', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertSee('Estimate details are being prepared.', false);

    $snapshot = app(CustomerEstimatePresentation::class)->customerSnapshot($repairOrder->fresh());
    expect(data_get($snapshot, 'intake.concern_summary'))->toBeNull();
});

test('an unpresented concern title is not restored from the living visit reason', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $repairOrder->forceFill([
        'concern_summary' => 'Brake noise',
        'visit_reason' => $concern->summary,
    ])->save();
    $plain = str_repeat('o', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertSee('Brake noise', false)
        ->assertDontSee('AWAITING YOUR APPROVAL', false);
});

test('presented customer snapshot omits private cost keys and living recommended titles', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $line->forceFill(['part_cost_cents' => 4400])->save();
    presentCustomerEstimate($repairOrder, $advisor);
    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Unpresented axle seal',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);

    $snapshot = app(CustomerEstimatePresentation::class)->customerSnapshot($repairOrder->fresh());
    $encoded = json_encode($snapshot, JSON_THROW_ON_ERROR);

    expect($encoded)->toContain('Front brake pads')
        ->and($encoded)->not->toContain('Unpresented axle seal')
        ->and($encoded)->not->toContain('part_cost_cents')
        ->and($encoded)->not->toContain('gross_profit')
        ->and($encoded)->not->toContain('technician_compensation');
});

test('historical presented pdf bytes stay unchanged after a later commercial edit', function () {
    [$repairOrder, , $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $path = $revision->pdf_path;
    expect($path)->not->toBeNull();
    $before = hash('sha256', Storage::disk('local')->get($path));

    $line->forceFill([
        'unit_price_cents' => 21000,
        'subtotal_cents' => 21000,
        'total_cents' => 21000,
    ])->save();

    expect(hash('sha256', Storage::disk('local')->get($path)))->toBe($before)
        ->and(app(CustomerEstimatePresentation::class)->revisionIsEligibleForAuthorization($repairOrder->fresh()))->toBeFalse();
});

test('customer display launch does not create a presentation revision', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertOk()
        ->assertDontSee('Front brake pads', false);

    expect(EstimatePresentationRevision::query()->count())->toBe(0);
});

test('staff estimate preview does not create a presentation revision', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.portal-preview', $repairOrder))
        ->assertOk()
        ->assertSee('Front brake pads', false);

    expect(EstimatePresentationRevision::query()->count())->toBe(0)
        ->and(EstimateAccessToken::query()->count())->toBe(0);
});

test('presented work-group totals are not doubled when a draft concern keeps living scope wider', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $group = RepairOrderWorkGroup::query()->create([
        'repair_order_concern_id' => $concern->id,
        'title' => 'Pads package',
        'position' => 1,
    ]);
    $line->forceFill(['repair_order_work_group_id' => $group->id])->save();
    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Draft cabin filter',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 2,
    ]);

    $revision = presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $living = app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->totalsFor($repairOrder->fresh());
    $presentedTotal = (int) data_get($revision->snapshot_json, 'totals.total_cents');
    $customerTotal = (int) data_get(
        app(CustomerEstimatePresentation::class)->customerSnapshot($repairOrder->fresh()),
        'totals.total_cents',
    );

    expect($presentedTotal)->toBe($living->totalCents())
        ->and($customerTotal)->toBe($living->totalCents());
});

test('partial authorization uses presented line commercial totals including tax', function () {
    [$repairOrder, $first] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $second = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Cabin filter',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $second->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Cabin filter',
        'quantity' => '1.00',
        'unit_price_cents' => 4200,
        'subtotal_cents' => 4200,
        'total_cents' => 4200,
    ]);
    ShopSettings::current()->update([
        'tax_enabled' => true,
        'default_tax_rate' => '8.250',
        'taxable_labor' => true,
        'taxable_parts' => true,
    ]);
    $repairOrder->forceFill([
        'tax_profile' => \App\Ark\Operations\EstimatePricing\TaxProfile::fromShopSettings(ShopSettings::current())->toArray(),
    ])->save();
    app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $revision = presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $firstLineTotal = (int) data_get($revision->snapshot_json, 'concerns.0.lines.0.total_cents');
    $amount = app(CustomerEstimatePresentation::class)->presentedAuthorizedAmountCents($revision, [(int) $first->id]);

    expect($firstLineTotal)->toBeGreaterThan(18000)
        ->and($amount)->toBe($firstLineTotal);
});

test('later recommended work does not by itself change the presented commercial fingerprint', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Later axle seal',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 9,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $later->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace axle seal',
        'quantity' => '1.00',
        'unit_price_cents' => 9000,
        'subtotal_cents' => 9000,
        'total_cents' => 9000,
    ]);

    $fresh = $repairOrder->fresh();
    $live = app(\App\Ark\Operations\Presentation\PresentedEstimateSnapshotBuilder::class)
        ->liveFingerprintForPresentedScope($fresh, $revision->fresh());
    $line = $repairOrder->lines()->orderBy('id')->first();

    expect($revision->fresh()->fingerprint)->toBe($live)
        ->and((int) $line->fresh()->total_cents)->toBe((int) data_get($revision->snapshot_json, 'concerns.0.lines.0.total_cents'))
        ->and(app(CustomerEstimatePresentation::class)->revisionIsEligibleForAuthorization($fresh, $revision->fresh()))
        ->toBeTrue();
});

test('deposit cap after authorization stays on the recorded presented amount after a later price drop', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('k', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...portalPresentationFields($repairOrder),
    ])->assertRedirect();

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->firstOrFail();
    $presented = (int) $approval->approved_amount_cents;
    $line->forceFill([
        'unit_price_cents' => 1000,
        'subtotal_cents' => 1000,
        'total_cents' => 1000,
    ])->save();
    app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $guard = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class);
    $fresh = $repairOrder->fresh();
    $charge = $guard->portalChargeCents($fresh, $presented);
    $collectible = $guard->portalCollectibleCents($fresh, $presented);
    $currentApproved = app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)
        ->approvedTotalsForRead($fresh)
        ->totalCents();

    expect($presented)->toBeGreaterThan(1000)
        ->and($charge)->toBe($presented)
        ->and($currentApproved)->toBeLessThan($presented)
        ->and($collectible)->toBe(min($presented, $currentApproved))
        ->and($collectible)->toBeLessThan($presented);
});

test('a presented revision whose fingerprint no longer describes its snapshot cannot be authorized', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $revision->forceFill(['fingerprint' => str_repeat('b', 64)])->save();
    $plain = str_repeat('k', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $presentation = app(CustomerEstimatePresentation::class);
    expect($presentation->revisionIsEligibleForAuthorization($repairOrder->fresh(), $revision->fresh()))->toBeFalse()
        ->and($presentation->customerStatusLabel($repairOrder->fresh()))->toBe('Estimate updated');

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('The shop updated this estimate', false)
        ->assertDontSee('Awaiting your approval', false)
        ->assertDontSee('portal-estimate-authorize', false);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => str_repeat('b', 64),
        'concern_dispositions' => [(string) $concern->id => 'approved'],
    ])->assertRedirect();

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0);
});

test('a commercial change keeps the last presented revision visible and refuses authorization', function () {
    [$repairOrder, $concern, $line] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $presentedTotal = (int) data_get($revision->snapshot_json, 'totals.total_cents');
    $line->forceFill([
        'unit_price_cents' => 25000,
        'subtotal_cents' => 25000,
        'total_cents' => 25000,
    ])->save();
    app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());
    $plain = str_repeat('m', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $snapshot = app(CustomerEstimatePresentation::class)->customerSnapshot($repairOrder->fresh());
    expect((int) data_get($snapshot, 'totals.total_cents'))->toBe($presentedTotal)
        ->and(app(CustomerEstimatePresentation::class)->canCustomerAuthorize($repairOrder->fresh()))->toBeFalse()
        ->and(app(CustomerEstimatePresentation::class)->customerStatusLabel($repairOrder->fresh()))->toBe('Estimate updated');

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertDontSee('Customer visibility needs review', false)
        ->assertDontSee('The customer still sees the last presented revision', false)
        ->assertDontSee('Re-present estimate', false)
        ->assertSee('Request Approval', false);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('The shop updated this estimate', false)
        ->assertDontSee('AWAITING YOUR APPROVAL', false);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertOk()
        ->assertSee('Estimate updated', false)
        ->assertDontSee('Re-present estimate', false)
        ->assertDontSee('Customer visibility needs review', false)
        ->assertDontSee('Awaiting your approval', false)
        ->assertDontSee('$250.00', false);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.portal-preview', $repairOrder))
        ->assertOk()
        ->assertSee('Estimate updated', false)
        ->assertSee('The customer cannot approve this preview', false)
        ->assertDontSee('Awaiting your approval', false);

    expect(EstimatePresentationRevision::query()->count())->toBe(1);
});

test('authorization after a presented concern is deferred does not overwrite the staff disposition', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('p', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $fields = portalPresentationFields($repairOrder);
    $concern->forceFill(['disposition' => RepairOrderConcernDisposition::Deferred])->save();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ])->assertRedirect();

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and($concern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Deferred);
});

test('authorization replay after revocation does not reopen the revoked credential', function () {
    [$repairOrder, $concern] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('q', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $fields = portalPresentationFields($repairOrder);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ])->assertRedirect();

    app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder->fresh(), $advisor);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [(string) $concern->id => 'approved'],
        ...$fields,
    ])->assertNotFound();

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();
    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(1);
});

test('a later vehicle or customer identity change keeps the presented estimate identity and refuses authorization', function () {
    [$repairOrder, $concern, , $customer] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('n', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $access = app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder->fresh(), $advisor);

    $customer->forceFill(['first_name' => 'Morgan', 'last_name' => 'Hale'])->save();
    $repairOrder->vehicle->forceFill(['model' => 'Forester', 'vin' => '4S4BSANC6G3999999'])->save();

    $snapshot = app(CustomerEstimatePresentation::class)->customerSnapshot($repairOrder->fresh());
    expect((string) data_get($snapshot, 'vehicle.display_name'))->toContain('Outback')
        ->and((string) data_get($snapshot, 'vehicle.model'))->toBe('Outback')
        ->and((string) data_get($snapshot, 'customer.first_name'))->toBe('Riley')
        ->and(app(CustomerEstimatePresentation::class)->revisionIsEligibleForAuthorization($repairOrder->fresh()))->toBeFalse();

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Outback', false)
        ->assertDontSee('Forester', false)
        ->assertSee('Estimate updated', false)
        ->assertDontSee('Awaiting your approval', false);

    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertSee('Outback', false)
        ->assertDontSee('Forester', false);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertOk()
        ->assertSee('Outback', false)
        ->assertDontSee('Forester', false)
        ->assertSee('Riley', false)
        ->assertDontSee('Morgan', false);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and((int) data_get($revision->fresh()->snapshot_json, 'totals.total_cents'))
        ->toBe((int) data_get($revision->snapshot_json, 'totals.total_cents'));
});

test('authorizing later presented recommendations preserves previously authorized presented amounts', function () {
    [$repairOrder, $approved] = independentIaRepairOrder();
    $approved->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $recommended = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Recommended rotors',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $recommended->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Rotor labor',
        'quantity' => '1.00',
        'unit_price_cents' => 12000,
        'subtotal_cents' => 12000,
        'total_cents' => 12000,
    ]);
    app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh());

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $plain = str_repeat('q', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $presentation = app(CustomerEstimatePresentation::class);
    $priorAmount = (int) data_get($revision->snapshot_json, 'totals.total_cents');
    $addedAmount = $presentation->presentedAuthorizedAmountCents($revision, [(int) $recommended->id]);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $recommended->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()->assertSessionHas('portal_authorization');

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->latest('id')->first();
    $approvedAfter = app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)
        ->totalsForApprovedWork($repairOrder->fresh())
        ->totalCents();

    expect($priorAmount)->toBeGreaterThan(0)
        ->and($addedAmount)->toBeGreaterThan($priorAmount)
        ->and($approval?->approved_amount_cents)->toBe($addedAmount)
        ->and($approval?->approved_amount_cents)->toBe($approvedAfter)
        ->and($approval?->presentation_revision_id)->toBe($revision->id);
});

test('a long-lived settings cache cannot keep a legacy fee change eligible for authorization', function () {
    [$repairOrder] = independentIaRepairOrder();
    $repairOrder->forceFill([
        'shop_fee_profile' => null,
        'tax_profile' => null,
        'commercial_pricing_profile' => null,
    ])->saveQuietly();
    ShopSettings::current()->update([
        'shop_fee_enabled' => false,
        'shop_fee_mode' => 'percent',
        'shop_fee_rate' => 0,
    ]);
    ShopSettings::reloadCurrent();

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder->fresh(), $advisor);
    $plain = str_repeat('c', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    ShopSettings::current();
    \Illuminate\Support\Facades\DB::table('shop_settings')->update([
        'shop_fee_enabled' => 1,
        'shop_fee_mode' => 'percent',
        'shop_fee_rate' => 10,
    ]);

    expect(ShopSettings::current()->shop_fee_enabled)->toBeFalse()
        ->and(app(CustomerEstimatePresentation::class)->revisionIsEligibleForAuthorization($repairOrder->fresh()))->toBeFalse();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $repairOrder->concerns()->first()->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and($repairOrder->fresh()->concerns()->first()->disposition)->toBe(RepairOrderConcernDisposition::Recommended);

    ShopSettings::current()->update([
        'shop_fee_enabled' => false,
        'shop_fee_rate' => 0,
    ]);
    ShopSettings::current();
    \Illuminate\Support\Facades\DB::table('shop_settings')->update([
        'shop_fee_enabled' => 1,
        'shop_fee_rate' => 10,
    ]);
    (new \App\Http\Middleware\ApplyShopRuntimeConfig)->handle(
        \Illuminate\Http\Request::create('/'),
        fn () => response('ok'),
    );
    [$created] = independentIaRepairOrder();

    expect($created->shop_fee_profile['enabled'] ?? null)->toBeTrue();
});

test('token mint after presentation still refuses incidental review when every credential is revoked', function () {
    [$repairOrder] = independentIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    EstimateAccessToken::createForPlainToken($repairOrder, str_repeat('j', 64));
    app(RevokeCustomerEstimateAccessAction::class)->execute($repairOrder->fresh(), $advisor);

    expect(app(CustomerEstimatePresentation::class)->customerMayReviewEstimate($repairOrder->fresh()))->toBeTrue();

    expect(fn () => app(CreateOrReuseEstimateAccessTokenAction::class)->execute($repairOrder->fresh()))
        ->toThrow(RuntimeException::class);
});
