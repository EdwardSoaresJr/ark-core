<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Communications\CommunicationEvent;
use App\Ark\Operations\Communications\OperationalCommunicationType;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\RepairOrderPortalAccess;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\Presentation\EstimatePresentationRevision;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\RepairOrders\ApprovedWorkScope;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\SelectTaxProfileOnRepairOrderAction;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update([
        'portal_signature_required' => false,
        'tax_enabled' => true,
    ]);
    Mail::fake();
});

function sliceIaRepairOrder(): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Riley',
        'last_name' => 'Nguyen',
        'phone' => '7195554401',
        'email' => 'riley.nguyen@example.test',
        'customer_type' => 'Retail',
    ]);
    $vehicle = Vehicle::query()->create([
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

test('draft and unpresented recommended work stay hidden on an existing customer token', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Draft cabin filter',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 2,
    ]);
    $plain = str_repeat('i', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('Replace front pads', false)
        ->assertDontSee('Draft cabin filter', false)
        ->assertDontSee('$180.00', false);

    expect($concern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended);
});

test('presenting stores an immutable revision fingerprint actor and pdf without sending', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.estimate-presentation.store', $repairOrder))
        ->assertRedirect()
        ->assertSessionHas('status');

    $revision = EstimatePresentationRevision::query()->sole();
    expect($revision->fingerprint)->toHaveLength(64)
        ->and($revision->presented_by_user_id)->toBe($advisor->id)
        ->and($revision->presented_concern_ids)->not->toBeEmpty()
        ->and($revision->snapshot_json)->not->toHaveKey('gross_profit')
        ->and(json_encode($revision->snapshot_json))->not->toContain('part_cost_cents')
        ->and(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeFalse();
});

test('copy link presents first and does not send a message', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.estimate-portal-link', $repairOrder))
        ->assertOk()
        ->assertJsonStructure(['url']);

    expect(EstimatePresentationRevision::query()->count())->toBe(1)
        ->and(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeFalse();
});

test('newly added recommended work stays hidden on the existing token until re-presented', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('j', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Rear brake pads',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $later->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace rear pads',
        'quantity' => '1.00',
        'unit_price_cents' => 16000,
        'subtotal_cents' => 16000,
        'total_cents' => 16000,
    ]);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false)
        ->assertDontSee('Rear brake pads', false)
        ->assertDontSee('Replace rear pads', false);
});

test('a commercial edit keeps the last presented revision and stale authorize fails', function () {
    [$repairOrder, $concern, $line] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('k', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $presentedAmount = (int) data_get($revision->snapshot_json, 'totals.total_cents');

    $line->forceFill([
        'unit_price_cents' => 22000,
        'subtotal_cents' => 22000,
        'total_cents' => 22000,
        'quantity' => '1.50',
    ])->save();

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()
        ->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->count())->toBe(0)
        ->and($presentedAmount)->toBeGreaterThan(0)
        ->and(app(CustomerEstimatePresentation::class)->revisionIsEligibleForAuthorization($repairOrder->fresh()))->toBeFalse();
});

test('tax profile change without estimate_version increment invalidates authorization', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('l', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $version = (int) $repairOrder->fresh()->estimate_version;

    $repairOrder->forceFill([
        'tax_profile' => array_merge((array) $repairOrder->tax_profile, [
            'rate' => '0.0825',
            'combined_rate' => '0.0825',
        ]),
    ])->save();

    expect((int) $repairOrder->fresh()->estimate_version)->toBe($version);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()
        ->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->count())->toBe(0);
});

test('customer authorization records presented amounts and fingerprint', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('m', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $presented = (int) data_get($revision->snapshot_json, 'totals.total_cents');

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()
        ->assertSessionHas('portal_authorization');

    $approval = ApprovalEvent::query()->sole();
    expect($approval->presentation_revision_id)->toBe($revision->id)
        ->and($approval->presentation_fingerprint)->toBe($revision->fingerprint)
        ->and($approval->approved_amount_cents)->toBe($presented)
        ->and($approval->authorized_snapshot_json)->not->toBeNull();
});

test('missing revision identity or fingerprint is rejected', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    presentCustomerEstimate($repairOrder);
    $plain = str_repeat('n', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertSessionHasErrors(['presentation_revision_id', 'presentation_fingerprint']);
});

test('staff revoke closes estimate tokens hub codes and later authorize 404s', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('o', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder, $advisor)
        ->forceFill(['public_code' => 'ab12cd'])
        ->save();

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.customer-access.revoke', $repairOrder))
        ->assertRedirect();

    expect(EstimateAccessToken::query()->whereNull('revoked_at')->count())->toBe(0)
        ->and(RepairOrderPortalAccess::query()->whereNull('revoked_at')->count())->toBe(0);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();
    $this->get(route('portal.repair.show', ['code' => 'ab12cd']))->assertNotFound();
});

test('default technician cannot present send copy preview-mint or revoke', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->post(route('operations.repair-orders.estimate-presentation.store', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->postJson(route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->getJson(route('operations.repair-orders.estimate-portal-link', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->post(route('operations.repair-orders.customer-access.revoke', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->get(route('operations.repair-orders.portal-preview', $repairOrder))
        ->assertForbidden();
    $this->actingAs($technician)
        ->get(route('operations.repair-orders.inspection-portal-preview', $repairOrder))
        ->assertForbidden();

    $token = $technician->createToken('tech')->plainTextToken;
    $this->withToken($token)
        ->postJson('/api/mobile/repair-orders/'.$repairOrder->repair_order_id.'/send-estimate')
        ->assertForbidden();
    $this->withToken($token)
        ->postJson('/api/mobile/repair-orders/'.$repairOrder->repair_order_id.'/estimate-presentation')
        ->assertForbidden();
    $this->withToken($token)
        ->getJson('/api/mobile/repair-orders/'.$repairOrder->repair_order_id.'/estimate-portal-link')
        ->assertForbidden();
    $this->withToken($token)
        ->postJson('/api/mobile/repair-orders/'.$repairOrder->repair_order_id.'/customer-access/revoke')
        ->assertForbidden();
    $this->withToken($token)
        ->getJson('/api/mobile/repair-orders/'.$repairOrder->repair_order_id.'/inspection-portal-preview')
        ->assertForbidden();
});

test('staff inspection and payment previews mint no customer-usable token', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $beforeInspection = \App\Ark\Operations\Portal\InspectionAccessToken::query()->count();
    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.inspection-portal-preview', $repairOrder));
    expect(\App\Ark\Operations\Portal\InspectionAccessToken::query()->count())->toBe($beforeInspection);

    $beforePay = \App\Ark\Operations\Payments\CustomerDocumentAccessToken::query()->count();
    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.payment-portal-preview', $repairOrder));
    expect(\App\Ark\Operations\Payments\CustomerDocumentAccessToken::query()->count())->toBe($beforePay);
});

test('customer display does not publish unpresented recommended work', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertSee('Request Approval', false);

    presentCustomerEstimate($repairOrder, $advisor);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.customer-display', $repairOrder))
        ->assertOk()
        ->assertSee('Front brake pads', false);
});

test('legacy ambiguous recommended work stays hidden and recovery can re-present without sending', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $repairOrder->forceFill([
        'presentation_review_required' => true,
        'presentation_review_reason' => 'ambiguous_historical_recommended',
    ])->save();
    $plain = str_repeat('p', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Customer visibility needs review', false)
        ->assertSee('Request Approval', false);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.estimate-presentation.store', $repairOrder))
        ->assertRedirect();

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false);

    expect(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeFalse()
        ->and(EstimateAccessToken::query()->where('repair_order_id', $repairOrder->id)->whereNull('revoked_at')->exists())->toBeTrue();
});

test('previously authorized contractual history remains after later unpresented work', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('q', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $scopeAmount = ApprovedWorkScope::query()->sole()->approved_lines[0]['total_cents'] ?? null;

    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Unpresented coolant leak',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $later->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Pressure test',
        'quantity' => '1.00',
        'unit_price_cents' => 9500,
        'subtotal_cents' => 9500,
        'total_cents' => 9500,
    ]);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false)
        ->assertDontSee('Unpresented coolant leak', false);

    expect(ApprovedWorkScope::query()->sole()->approved_lines[0]['total_cents'] ?? null)->toBe($scopeAmount);
});

test('hub uses the same presentation boundary and hides unpresented recommended work', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $access = app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder, $advisor);

    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('Replace front pads', false);

    presentCustomerEstimate($repairOrder, $advisor);

    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertSee('Front brake pads', false);
});

test('logged-in home and vehicle do not mint review for unpresented recommended work or draft titles', function () {
    [$repairOrder, , , $customer] = sliceIaRepairOrder();
    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Draft alignment check',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 3,
    ]);

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.show', $repairOrder->vehicle))
        ->assertOk()
        ->assertDontSee('Review estimate', false)
        ->assertDontSee('Draft alignment check', false)
        ->assertDontSee('Front brake pads', false);
});

test('unresolved i0 pricing hides review on vehicle records instead of 422', function () {
    [$repairOrder, $concern, $line, $customer] = sliceIaRepairOrder();
    $line->forceFill([
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'selling_price_basis' => \App\Ark\Operations\RepairOrders\SellingPriceBasis::Unresolved->value,
    ])->save();

    $this->actingAs($customer, 'portal')
        ->get(route('portal.home'))
        ->assertOk();

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.show', $repairOrder->vehicle))
        ->assertOk()
        ->assertDontSee('Review estimate', false);
});

test('i0 unresolved work blocks present and token show prices', function () {
    [$repairOrder, , $line] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $line->forceFill([
        'unit_price_cents' => 0,
        'selling_price_basis' => \App\Ark\Operations\RepairOrders\SellingPriceBasis::Unresolved->value,
    ])->save();

    expect(fn () => app(PresentEstimateAction::class)->execute($repairOrder->fresh(), $advisor))
        ->toThrow(ValidationException::class);
});

test('copy without presentation is refused when presentation is impossible', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $repairOrder->concerns()->update(['disposition' => RepairOrderConcernDisposition::Draft]);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->getJson(route('operations.repair-orders.estimate-portal-link', $repairOrder))
        ->assertStatus(422);
});

test('emergency restriction hides uncertain recommended scope', function () {
    [$repairOrder] = sliceIaRepairOrder();
    presentCustomerEstimate($repairOrder);
    $plain = str_repeat('r', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    config(['ark.customer_estimate_emergency_restriction' => true]);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false);
});

test('read-only impact inventory does not mutate rows', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $repairOrder->forceFill([
        'presentation_review_required' => true,
        'presentation_review_reason' => 'ambiguous_historical_recommended',
    ])->save();

    Artisan::call('ark:estimate-presentation-impact-inventory', ['--json' => true]);
    $payload = json_decode(Artisan::output(), true);

    expect($payload['read_only'])->toBeTrue()
        ->and($repairOrder->fresh()->presentation_review_required)->toBeTrue()
        ->and(EstimatePresentationRevision::query()->count())->toBe(0);
});

test('migration rollback keeps presentation and revocation columns', function () {
    expect(Schema::hasTable('estimate_presentation_revisions'))->toBeTrue()
        ->and(Schema::hasColumn('repair_orders', 'current_presentation_revision_id'))->toBeTrue()
        ->and(Schema::hasColumn('estimate_access_tokens', 'revoked_at'))->toBeTrue();

    Artisan::call('migrate:rollback', ['--step' => 1, '--force' => true]);

    expect(Schema::hasTable('estimate_presentation_revisions'))->toBeTrue()
        ->and(Schema::hasColumn('repair_orders', 'presentation_review_required'))->toBeTrue()
        ->and(Schema::hasColumn('estimate_access_tokens', 'revoked_at'))->toBeTrue();

    Artisan::call('migrate', ['--force' => true]);
});

test('two presentations of the same revision are idempotent', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $first = presentCustomerEstimate($repairOrder, $advisor);
    $second = presentCustomerEstimate($repairOrder->fresh(), $advisor);

    expect($second->id)->toBe($first->id)
        ->and(EstimatePresentationRevision::query()->count())->toBe(1);
});

test('minting a customer token without presentation is refused', function () {
    [$repairOrder] = sliceIaRepairOrder();

    expect(fn () => app(CreateOrReuseEstimateAccessTokenAction::class)->execute($repairOrder))
        ->toThrow(RuntimeException::class);
});

test('staff estimate preview mints no customer token and may show unfinished work', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $before = EstimateAccessToken::query()->count();

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.portal-preview', $repairOrder))
        ->assertOk()
        ->assertSee('Front brake pads', false);

    expect(EstimateAccessToken::query()->count())->toBe($before);
});

test('short link destination still hides unpresented recommended work', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $plain = str_repeat('s', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $short = app(\App\Ark\Operations\Portal\CreatePortalShortLinkAction::class)->execute(
        route('portal.estimates.show', ['token' => $plain]),
        null,
        $repairOrder,
        \App\Ark\Operations\Portal\PortalShortLinkPurpose::Estimate,
    );

    $this->get($short)->assertRedirect();
    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('$180.00', false);
});

test('staff declined or deferred never-presented recommendations stay hidden', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $concern->update(['disposition' => RepairOrderConcernDisposition::Declined]);
    $plain = str_repeat('t', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('Replace front pads', false);
});

test('quantity discount shop-fee narrative and package edits keep the last presented revision', function () {
    [$repairOrder, $concern, $line] = sliceIaRepairOrder();
    $revision = presentCustomerEstimate($repairOrder);
    $plain = str_repeat('u', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $line->forceFill([
        'quantity' => '2.00',
        'standing_discount_cents' => 500,
        'shop_fee_cents' => 250,
        'description' => 'Replace front pads after later edit',
    ])->save();
    $concern->update(['summary' => 'Updated front brake narrative']);

    $packageConcern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Package later',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $packageConcern->id,
        'type' => RepairOrderLineType::Package,
        'description' => 'Later package',
        'quantity' => '1.00',
        'unit_price_cents' => 4000,
        'subtotal_cents' => 4000,
        'total_cents' => 4000,
    ]);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false)
        ->assertSee('Replace front pads', false)
        ->assertDontSee('Updated front brake narrative', false)
        ->assertDontSee('Replace front pads after later edit', false)
        ->assertDontSee('Later package', false);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->count())->toBe(0);
});

test('out of scope concern identities are rejected', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $revision = presentCustomerEstimate($repairOrder);
    $plain = str_repeat('v', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Hidden later concern',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
            $later->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->count())->toBe(0)
        ->and($later->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended);
});

test('partial authorization records presented amounts for the approved subset', function () {
    [$repairOrder, $first] = sliceIaRepairOrder();
    $second = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Rear brake pads',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $second->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Replace rear pads',
        'quantity' => '1.00',
        'unit_price_cents' => 12000,
        'subtotal_cents' => 12000,
        'total_cents' => 12000,
    ]);
    $revision = presentCustomerEstimate($repairOrder->fresh());
    $plain = str_repeat('w', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $presentedFirst = collect($revision->snapshot_json['concerns'] ?? [])->firstWhere('id', $first->id);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $first->id => RepairOrderConcernDisposition::Approved->value,
            $second->id => RepairOrderConcernDisposition::Declined->value,
        ],
    ])->assertRedirect()->assertSessionHas('portal_authorization');

    $approval = ApprovalEvent::query()->sole();
    $expected = app(CustomerEstimatePresentation::class)->presentedAuthorizedAmountCents($revision, [$first->id]);

    $documentTotal = (int) data_get($revision->snapshot_json, 'totals.total_cents', 0);

    expect($approval->approved_amount_cents)->toBe($expected)
        ->and($approval->approved_amount_cents)->toBeLessThan($documentTotal)
        ->and($first->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and($second->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Declined)
        ->and((int) ($presentedFirst['total_cents'] ?? $presentedFirst['subtotal_cents'] ?? 0))->toBeGreaterThan(0);
});

test('re-presenting later recommended work keeps the existing customer link and does not send', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('x', 64);
    $token = EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Later coolant leak',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $later->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Pressure test',
        'quantity' => '1.00',
        'unit_price_cents' => 9500,
        'subtotal_cents' => 9500,
        'total_cents' => 9500,
    ]);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.estimate-presentation.store', $repairOrder))
        ->assertRedirect();

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Later coolant leak', false);

    expect(EstimatePresentationRevision::query()->count())->toBe(2)
        ->and($token->fresh()->revoked_at)->toBeNull()
        ->and(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeFalse();
});

test('send presents before delivery and a later edit does not change the stored revision', function () {
    bindFakeOutboundSms();
    \App\Ark\Operations\Messaging\PhoneSmsCapability::query()->updateOrCreate(
        ['normalized_phone' => \App\Ark\Operations\PhoneNumber::normalize('7195554401')],
        [
            'valid' => true,
            'line_type' => 'mobile',
            'carrier_name' => 'Test',
            'sms_capable' => true,
            'reason' => null,
            'checked_at' => now(),
        ],
    );
    [$repairOrder, , $line] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder), [
            'delivery' => 'sms',
            'timing' => 'now',
        ])
        ->assertOk();

    $revision = EstimatePresentationRevision::query()->sole();
    $presentedTotal = (int) data_get($revision->snapshot_json, 'totals.total_cents');
    $line->forceFill([
        'unit_price_cents' => 25000,
        'subtotal_cents' => 25000,
        'total_cents' => 25000,
    ])->save();

    expect((int) data_get($revision->fresh()->snapshot_json, 'totals.total_cents'))->toBe($presentedTotal)
        ->and(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeTrue();
});

test('scheduled delivery stores the presented revision and later living work is not re-presented', function () {
    bindFakeOutboundSms();
    \App\Ark\Operations\Messaging\PhoneSmsCapability::query()->updateOrCreate(
        ['normalized_phone' => \App\Ark\Operations\PhoneNumber::normalize('7195554401')],
        [
            'valid' => true,
            'line_type' => 'mobile',
            'carrier_name' => 'Test',
            'sms_capable' => true,
            'reason' => null,
            'checked_at' => now(),
        ],
    );
    \Illuminate\Support\Carbon::setTestNow(\Illuminate\Support\Carbon::parse('2026-07-22 04:30:00', 'UTC'));
    ShopSettings::current()->update([
        'telephony_inbound_number' => '7195559999',
        'shop_timezone' => 'America/Denver',
    ]);

    [$repairOrder, , $line] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    \Illuminate\Support\Facades\Queue::fake();
    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder), [
            'delivery' => 'sms',
            'timing' => 'tomorrow_morning',
        ])
        ->assertOk()
        ->assertJsonPath('scheduled', true);

    $row = \App\Ark\Operations\Communications\ScheduledOutboundMessage::query()->sole();
    $revisionId = (int) ($row->payload_json['presentation_revision_id'] ?? 0);
    $pdfPath = $row->payload_json['presented_pdf_path'] ?? null;
    expect($revisionId)->toBeGreaterThan(0)
        ->and($pdfPath)->not->toBeNull();

    $line->forceFill([
        'unit_price_cents' => 31000,
        'subtotal_cents' => 31000,
        'total_cents' => 31000,
    ])->save();

    $later = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Queued later work',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 2,
    ]);
    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $later->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Queued later labor',
        'quantity' => '1.00',
        'unit_price_cents' => 7000,
        'subtotal_cents' => 7000,
        'total_cents' => 7000,
    ]);

    (new \App\Ark\Operations\Communications\DispatchScheduledOutboundEstimateJob($row->id))->handle(
        app(\App\Ark\Operations\Messaging\SendEstimateDeliveryAction::class),
        app(\App\Ark\Operations\Communications\CancelScheduledOutboundMessagesAction::class),
    );

    $current = app(CustomerEstimatePresentation::class)->currentRevision($repairOrder->fresh());
    expect($current?->id)->toBe($revisionId)
        ->and(EstimatePresentationRevision::query()->count())->toBe(1)
        ->and($row->fresh()->payload_json['presented_pdf_path'] ?? null)->toBe($pdfPath);
});

test('superseded revision submission is rejected after re-present', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $first = presentCustomerEstimate($repairOrder);
    $concern->update(['summary' => 'Revised front pads']);
    $second = presentCustomerEstimate($repairOrder->fresh());
    $plain = str_repeat('y', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $first->id,
        'presentation_fingerprint' => $first->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect()->assertSessionHasErrors('authorization');

    expect($second->id)->not->toBe($first->id)
        ->and(ApprovalEvent::query()->count())->toBe(0);
});

test('revoked token cannot authorize', function () {
    [$repairOrder, $concern] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('z', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->actingAs($advisor)
        ->post(route('operations.repair-orders.customer-access.revoke', $repairOrder))
        ->assertRedirect();

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertNotFound();

    expect(ApprovalEvent::query()->count())->toBe(0);
});

test('missing presentation rows hide uncertain recommended scope for tenant migration', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $repairOrder->forceFill([
        'current_presentation_revision_id' => null,
        'presentation_review_required' => true,
        'presentation_review_reason' => 'ambiguous_historical_recommended',
    ])->save();
    EstimatePresentationRevision::query()->delete();
    $plain = str_repeat('1', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false);

    expect(Schema::hasTable('estimate_presentation_revisions'))->toBeTrue()
        ->and(EstimatePresentationRevision::query()->getConnection()->getName())->toBe(config('database.default'));
});

test('staff invoice pdf open does not create an estimate presentation revision', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $before = EstimatePresentationRevision::query()->count();

    $document = \App\Ark\Operations\Documents\EstimateDocument::query()->create([
        'repair_order_id' => $repairOrder->id,
        'document_type' => 'invoice',
        'document_number' => 1901,
        'status' => 'issued',
        'generated_at' => now(),
        'pdf_path' => 'estimate-documents/invoice-fixture.pdf',
        'snapshot_json' => [],
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $document]));

    expect(EstimatePresentationRevision::query()->count())->toBe($before);
});

test('hub mint before presentation does not expose recommended prices', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $access = app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder, $advisor);

    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('Replace front pads', false);
});

test('unauthenticated staff http cannot present or revoke', function () {
    [$repairOrder] = sliceIaRepairOrder();

    $this->post(route('operations.repair-orders.estimate-presentation.store', $repairOrder))
        ->assertRedirect();
    $this->post(route('operations.repair-orders.customer-access.revoke', $repairOrder))
        ->assertRedirect();

    expect(EstimatePresentationRevision::query()->count())->toBe(0);
});

test('token pdf stays unavailable until presentation and then serves the presented revision', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $plain = str_repeat('2', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->get(route('portal.estimates.pdf.view', ['token' => $plain]))->assertNotFound();

    $revision = presentCustomerEstimate($repairOrder);

    $response = $this->get(route('portal.estimates.pdf.view', ['token' => $plain]))
        ->assertOk();

    expect($revision->pdf_path)->not->toBeNull()
        ->and($response->getContent())->toStartWith('%PDF');

    $html = view(\App\Ark\Operations\Documents\HeadlessChromiumPdfRenderer::VIEW, [
        'document' => \App\Ark\Operations\Documents\EstimateDocument::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('document_type', 'estimate')
            ->firstOrFail(),
        'snapshot' => app(\App\Ark\Operations\Documents\DocumentPdfPresenter::class)
            ->prepareForCustomer($revision->fresh()->snapshot_json),
    ])->render();

    expect($html)->toContain('Front brake pads')
        ->and($html)->not->toContain('part_cost_cents');
});

test('vehicle records serve only a presented estimate pdf including closed repair orders', function () {
    [$repairOrder, , , $customer] = sliceIaRepairOrder();
    $document = \App\Ark\Operations\Documents\EstimateDocument::query()->create([
        'repair_order_id' => $repairOrder->id,
        'document_type' => 'estimate',
        'document_number' => 1801,
        'status' => 'issued',
        'generated_at' => now(),
        'pdf_path' => 'estimate-documents/unpresented-estimate.pdf',
        'snapshot_json' => ['concerns' => [['summary' => 'Front brake pads']]],
    ]);
    \Illuminate\Support\Facades\Storage::disk('local')->put($document->pdf_path, '%PDF-1.4 living');

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.documents.view', [$repairOrder->vehicle, $document]))
        ->assertNotFound();

    $revision = presentCustomerEstimate($repairOrder);
    \Illuminate\Support\Facades\Storage::disk('local')->put((string) $revision->pdf_path, '%PDF-1.4 presented');

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.documents.view', [$repairOrder->vehicle, $document]))
        ->assertOk();

    $repairOrder->forceFill([
        'status' => RepairOrderStatus::Closed,
        'closed_at' => now(),
    ])->save();

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.documents.view', [$repairOrder->vehicle, $document]))
        ->assertOk();
});

test('expired token returns 404', function () {
    [$repairOrder] = sliceIaRepairOrder();
    presentCustomerEstimate($repairOrder);
    $plain = str_repeat('3', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain, [
        'expires_at' => now()->subMinute(),
    ]);

    $this->get(route('portal.estimates.show', ['token' => $plain]))->assertNotFound();
});

test('unresolved i0 work hides token hub pdf and authorize prices', function () {
    [$repairOrder, $concern, $line] = sliceIaRepairOrder();
    $line->forceFill([
        'unit_price_cents' => 0,
        'subtotal_cents' => 0,
        'total_cents' => 0,
        'selling_price_basis' => \App\Ark\Operations\RepairOrders\SellingPriceBasis::Unresolved->value,
    ])->save();
    $plain = str_repeat('4', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $access = app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder, $advisor);

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('$180.00', false);
    $this->get(route('portal.estimates.pdf.view', ['token' => $plain]))->assertNotFound();
    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertDontSee('Front brake pads', false)
        ->assertDontSee('$180.00', false);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => 1,
        'presentation_fingerprint' => str_repeat('a', 64),
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    expect(ApprovalEvent::query()->count())->toBe(0);
});

test('raising an approved line keeps the prior authorized amount visible', function () {
    [$repairOrder, $concern, $line] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $revision = presentCustomerEstimate($repairOrder, $advisor);
    $plain = str_repeat('5', 64);
    EstimateAccessToken::createForPlainToken($repairOrder, $plain);

    $this->post(route('portal.estimates.authorize', ['token' => $plain]), [
        'confirmed_name' => 'Riley Nguyen',
        'presentation_revision_id' => $revision->id,
        'presentation_fingerprint' => $revision->fingerprint,
        'concern_dispositions' => [
            $concern->id => RepairOrderConcernDisposition::Approved->value,
        ],
    ])->assertRedirect();

    $approvedAmount = ApprovalEvent::query()->sole()->approved_amount_cents;
    $scopeAmount = ApprovedWorkScope::query()->sole()->approved_lines[0]['total_cents'] ?? null;

    $line->forceFill([
        'quantity' => '1.50',
        'subtotal_cents' => 27000,
        'total_cents' => 27000,
    ])->save();

    $this->get(route('portal.estimates.show', ['token' => $plain]))
        ->assertOk()
        ->assertSee('Front brake pads', false)
        ->assertSee('$180.00', false);

    expect(ApprovalEvent::query()->sole()->approved_amount_cents)->toBe($approvedAmount)
        ->and(ApprovedWorkScope::query()->sole()->approved_lines[0]['total_cents'] ?? null)->toBe($scopeAmount);
});

test('sms send failure after presentation leaves the revision presented and unviewed', function () {
    \App\Ark\Operations\Messaging\PhoneSmsCapability::query()->updateOrCreate(
        ['normalized_phone' => \App\Ark\Operations\PhoneNumber::normalize('7195554401')],
        [
            'valid' => true,
            'line_type' => 'mobile',
            'carrier_name' => 'Test',
            'sms_capable' => true,
            'reason' => null,
            'checked_at' => now(),
        ],
    );
    $this->mock(\App\Ark\Operations\Messaging\SendOutboundMessageAction::class, function ($mock): void {
        $mock->shouldReceive('execute')->andThrow(new RuntimeException('SMS send failed'));
    });

    [$repairOrder] = sliceIaRepairOrder();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->postJson(route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder), [
            'delivery' => 'sms',
            'timing' => 'now',
        ])
        ->assertStatus(422);

    $token = EstimateAccessToken::query()->where('repair_order_id', $repairOrder->id)->first();

    expect(EstimatePresentationRevision::query()->count())->toBe(1)
        ->and($token)->not->toBeNull()
        ->and($token?->last_viewed_at)->toBeNull()
        ->and(CommunicationEvent::query()->where('event_type', OperationalCommunicationType::EstimateSent)->exists())->toBeFalse();
});

test('unpublished inspection stays unpublished on hub login and staff print', function () {
    \App\Ark\Operations\Inspections\DefaultInspectionTemplateCatalog::rebuildStandardCornerInspectionV1();
    [$repairOrder, , , $customer] = sliceIaRepairOrder();
    $standard = \App\Ark\Operations\Inspections\DefaultInspectionTemplateCatalog::standardTemplate();
    $repairOrder->forceFill(['required_inspection_template_id' => $standard?->id])->save();
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $inspection = app(\App\Ark\Operations\Inspections\EnsureInspectionAction::class)->execute($repairOrder, $advisor);
    app(\App\Ark\Operations\Inspections\ApplyInspectionTemplateAction::class)->execute($repairOrder, $inspection, actor: $advisor);
    $item = $inspection->fresh()->items()->whereNotNull('inspection_template_item_id')->first();
    expect($item)->not->toBeNull();
    $item->forceFill([
        'observed_state' => \App\Ark\Operations\Inspections\InspectionObservedState::Fail->value,
        'notes' => 'Pads worn.',
    ])->save();

    $block = app(\App\Ark\Operations\Inspections\GuardInspectionCustomerPublication::class)->blockReason($repairOrder->fresh());
    expect($block)->not->toBeNull();

    $access = app(\App\Ark\Operations\Portal\CreateOrReuseRepairOrderPortalAccessAction::class)
        ->execute($repairOrder, $advisor);
    $inspectionUrl = route('portal.repair.inspection.show', ['code' => $access->public_code]);
    $loginInspectionUrl = route('portal.vehicles.inspections.show', [$repairOrder->vehicle, $repairOrder]);

    $this->get(route('portal.repair.show', ['code' => $access->public_code]))
        ->assertOk()
        ->assertDontSee($inspectionUrl, false);

    $this->actingAs($customer, 'portal')
        ->get(route('portal.vehicles.show', $repairOrder->vehicle))
        ->assertOk()
        ->assertDontSee($loginInspectionUrl, false);

    $before = RepairOrderPortalAccess::query()->count();
    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.inspection.print', $repairOrder))
        ->assertOk()
        ->assertDontSee($inspectionUrl, false);

    expect(RepairOrderPortalAccess::query()->count())->toBe($before);
});

test('technician cannot send estimate from the conversation endpoint', function () {
    [$repairOrder] = sliceIaRepairOrder();
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $conversation = \App\Ark\Operations\Conversations\Conversation::query()->create([
        'customer_id' => $repairOrder->customer_id,
        'contact_surface' => \App\Ark\Operations\Conversations\ConversationContactSurface::Phone,
        'contact_address' => '7195554401',
        'status' => \App\Ark\Operations\Conversations\ConversationStatus::Open,
    ]);

    $this->actingAs($technician)
        ->postJson(route('operations.communications.conversations.send-estimate', $conversation))
        ->assertForbidden();
});

