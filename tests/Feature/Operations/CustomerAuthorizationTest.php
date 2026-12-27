<?php

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\ResolveStaffAuthorizationType;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\DocumentFooterPresenter;
use App\Ark\Operations\Documents\DocumentPdfPresenter;
use App\Ark\Operations\Documents\EstimateSnapshotBuilder;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use App\Ark\Operations\RepairOrders\ApprovedWorkScope;
use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\WorkCompletionAuthorization;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('advisor can record customer authorization from review without per-concern dropdowns', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertDontSee('name="concern_dispositions', false)
        ->assertDontSee('Authorization type', false);

    $recommendedConcern->update(['disposition' => RepairOrderConcernDisposition::Approved]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => '255.45',
        'notes' => 'Customer signed estimate at counter.',
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    $repairOrder->refresh();
    $recommendedConcern->refresh();

    expect($recommendedConcern->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(1);

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->first();

    expect($approval)
        ->approval_type->toBe(ApprovalType::Repair)
        ->source->toBe(ApprovalSource::InPerson)
        ->approved_by->toBe('Morgan Brown')
        ->notes->toBe('Customer signed estimate at counter.')
        ->and($approval->approved_amount_cents)->toBeGreaterThan(0);
});

test('duplicate staff authorization with the same worksheet key does not create a second approval event', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder] = presentedEstimateForAuthorization();
    $payload = [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'notes' => 'Customer approved the estimate at the counter.',
        'worksheet_idempotency_key' => 'auth-dup-click-1',
    ];

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), $payload)
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');
    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), $payload)
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(1);
});

test('advisor authorization derives partial type from mixed scope dispositions', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Deferred coolant hose',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 3,
    ]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::Phone->value,
        'approved_by' => 'Morgan Brown',
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->latest('id')->first();
    $recommendedConcern->refresh();

    expect($approval->approval_type)->toBe(ApprovalType::Partial)
        ->and($approval->source)->toBe(ApprovalSource::Phone)
        ->and($recommendedConcern->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and(ApprovedWorkScope::query()->where('repair_order_concern_id', $recommendedConcern->id)->exists())->toBeFalse();
});

test('recording approval authorizes every recommended concern and line on the presented estimate', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    $diagnosticLine = $diagnostic->lines()->first();
    $brakeLine = $brakes->lines()->first();
    $ledgerBefore = RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Records the customer\'s approval of the recommended work on this estimate.', false)
        ->assertDontSee('Set each concern to Approved or Declined', false);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'notes' => 'Customer approved the estimate at the counter.',
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    $diagnostic->refresh();
    $brakes->refresh();
    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns']);
    $coverage = app(WorkCompletionAuthorization::class);
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder);
    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
    $scopes = ApprovedWorkScope::query()->where('repair_order_id', $repairOrder->id)->get();

    expect($diagnostic->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and($brakes->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and($coverage->customerApprovalCovers($diagnosticLine->fresh(['concern'])))->toBeTrue()
        ->and($coverage->customerApprovalCovers($brakeLine->fresh(['concern'])))->toBeTrue()
        ->and($coverage->linesRequiringAuthorization($repairOrder))->toHaveCount(0)
        ->and($scopes)->toHaveCount(2)
        ->and($scopes->every(fn (ApprovedWorkScope $scope): bool => $scope->recorded_by_user_id === $advisor->id))->toBeTrue()
        ->and($scopes->flatMap(fn (ApprovedWorkScope $scope): array => $scope->lineIds())->sort()->values()->all())
        ->toEqual(collect([$diagnosticLine->id, $brakeLine->id])->sort()->values()->all())
        ->and($approval->approval_type)->toBe(ApprovalType::Repair)
        ->and($approval->source)->toBe(ApprovalSource::InPerson)
        ->and($approval->approved_by)->toBe('Morgan Brown')
        ->and($approval->notes)->toBe('Customer approved the estimate at the counter.')
        ->and($approval->approved_amount_cents)->toBe($approved->totalCents())
        ->and($approved->lines->pluck('id')->sort()->values()->all())
        ->toEqual(collect([$diagnosticLine->id, $brakeLine->id])->sort()->values()->all())
        ->and(RepairOrderLedgerEntry::query()->where('repair_order_id', $repairOrder->id)->count())->toBe($ledgerBefore);

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertDontSee('Needs authorization', false);
});

test('work added after estimate authorization stays unauthorized', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic] = presentedEstimateForAuthorization();

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
    ])->assertRedirect();

    $authorizedCents = app(EstimateTotalsCalculator::class)
        ->approvedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    $addedLine = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $diagnostic->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Additional repair',
        'quantity' => '1.00',
        'unit_price_cents' => 35000,
    ]);

    $addedConcern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Later coolant leak',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 3,
    ]);

    $addedConcernLine = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $addedConcern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Coolant leak diagnosis',
        'quantity' => '1.00',
        'unit_price_cents' => 16500,
    ]);

    $repairOrder = $repairOrder->fresh(['lines.concern', 'concerns']);
    $coverage = app(WorkCompletionAuthorization::class);
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder);

    expect($coverage->customerApprovalCovers($addedLine->fresh(['concern'])))->toBeFalse()
        ->and($coverage->linesRequiringAuthorization($repairOrder)->pluck('id')->all())->toContain($addedLine->id)
        ->and($addedConcern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($coverage->customerApprovalCovers($addedConcernLine->fresh(['concern'])))->toBeFalse()
        ->and($approved->totalCents())->toBe($authorizedCents)
        ->and($approved->lines->pluck('id')->all())->not->toContain($addedLine->id)
        ->and($approved->lines->pluck('id')->all())->not->toContain($addedConcernLine->id);

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Needs authorization', false)
        ->assertSee('Additional repair', false);
});

test('declined deferred and draft work is not authorized with the presented estimate', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    $brakes->update(['disposition' => RepairOrderConcernDisposition::Declined]);

    $deferred = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Deferred coolant hose',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 3,
    ]);

    $deferredLine = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $deferred->id,
        'type' => RepairOrderLineType::Part,
        'description' => 'Coolant hose',
        'quantity' => '1.00',
        'unit_price_cents' => 4200,
    ]);

    $draft = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Draft overheating diagnostic',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 4,
    ]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::Phone->value,
        'approved_by' => 'Morgan Brown',
    ])->assertRedirect();

    $diagnostic->refresh();
    $brakes->refresh();
    $deferred->refresh();
    $draft->refresh();
    $repairOrder = $repairOrder->fresh(['lines.concern']);
    $coverage = app(WorkCompletionAuthorization::class);
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder);
    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();

    expect($diagnostic->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and($brakes->disposition)->toBe(RepairOrderConcernDisposition::Declined)
        ->and($deferred->disposition)->toBe(RepairOrderConcernDisposition::Deferred)
        ->and($draft->disposition)->toBe(RepairOrderConcernDisposition::Draft)
        ->and($coverage->customerApprovalCovers($diagnostic->lines()->first()->fresh(['concern'])))->toBeTrue()
        ->and($coverage->customerApprovalCovers($brakes->lines()->first()->fresh(['concern'])))->toBeFalse()
        ->and($coverage->customerApprovalCovers($deferredLine->fresh(['concern'])))->toBeFalse()
        ->and(ApprovedWorkScope::query()->where('repair_order_concern_id', $brakes->id)->exists())->toBeFalse()
        ->and(ApprovedWorkScope::query()->where('repair_order_concern_id', $deferred->id)->exists())->toBeFalse()
        ->and($approval->approval_type)->toBe(ApprovalType::Partial)
        ->and($approved->lines->pluck('id')->all())->toBe([$diagnostic->lines()->first()->id])
        ->and($approval->approved_amount_cents)->toBe($approved->totalCents());
});

test('a later recording does not authorize recommended work left beside an earlier approval', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
    ])->assertRedirect();

    $recommendedConcern->refresh();

    expect($recommendedConcern->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($approvedConcern->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and(ApprovedWorkScope::query()->where('repair_order_concern_id', $recommendedConcern->id)->exists())->toBeFalse()
        ->and(app(WorkCompletionAuthorization::class)->customerApprovalCovers($recommendedConcern->lines()->first()->fresh(['concern'])))->toBeFalse();
});

test('matching entered authorization amount records the authorized scope total', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));
    $scopeCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($scopeCents)->toBeGreaterThan(0);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => number_format($scopeCents / 100, 2, '.', ''),
    ])->assertRedirect();

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder->fresh(['lines.concern']));

    expect($approval->approved_amount_cents)->toBe($scopeCents)
        ->and($approved->totalCents())->toBe($scopeCents)
        ->and($approved->lines)->toHaveCount(2);
});

test('mismatched entered authorization amount is rejected and leaves work unauthorized', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));
    $scopeCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($scopeCents)->toBeGreaterThan(10000);

    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'Morgan Brown',
            'approved_amount' => '100.00',
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder))
        ->assertSessionHasErrors(['approved_amount', 'authorization']);

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and($diagnostic->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($brakes->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and(ApprovedWorkScope::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('submitting the current approved total cannot bypass when authorizing a different recommended scope', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));

    $approvedNow = app(EstimateTotalsCalculator::class)
        ->approvedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();
    $recommendedNow = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($approvedNow)->toBe(0)
        ->and($recommendedNow)->toBeGreaterThan(0);

    // Repair (non-diagnostic) approval: posting the current approved total ($0.00)
    // must not authorize the recommended scope under the stale-default exception.
    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'Morgan Brown',
            'approved_amount' => number_format($approvedNow / 100, 2, '.', ''),
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder))
        ->assertSessionHasErrors(['approved_amount', 'authorization']);

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and($diagnostic->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($brakes->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and(ApprovedWorkScope::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('stale recommended total is rejected after the authorized concern scope changes', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));

    $staleRecommendedCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    // Advisor defers one concern after the form showed the full recommended total.
    $brakes->update(['disposition' => RepairOrderConcernDisposition::Deferred]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));

    $proposedCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($staleRecommendedCents)->toBeGreaterThan($proposedCents)
        ->and($proposedCents)->toBeGreaterThan(0);

    $this->from(route('operations.repair-orders.show', $repairOrder))
        ->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
            'source' => ApprovalSource::InPerson->value,
            'approved_by' => 'Morgan Brown',
            'approved_amount' => number_format($staleRecommendedCents / 100, 2, '.', ''),
        ])
        ->assertRedirect(route('operations.repair-orders.show', $repairOrder))
        ->assertSessionHasErrors(['approved_amount', 'authorization']);

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0)
        ->and($diagnostic->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($brakes->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Deferred)
        ->and(ApprovedWorkScope::query()->where('repair_order_id', $repairOrder->id)->count())->toBe(0);
});

test('authorization form shows the work total this approval records', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));
    $scopeCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();
    $formatted = number_format($scopeCents / 100, 2, '.', '');

    $this->get(route('operations.repair-orders.show', $repairOrder->fresh()))
        ->assertOk()
        ->assertSee('Work this approval records:', false)
        ->assertSee('data-authorization-scope-total', false)
        ->assertSee('data-authorization-required-amount="'.$formatted.'"', false)
        ->assertSee('does not authorize a partial labor or part line', false);
});

test('a diagnostic estimate records the recommended amount instead of zero', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    $diagnostic->update(['recommendation_intent' => RecommendationIntent::Diagnostic]);
    $brakes->update(['recommendation_intent' => RecommendationIntent::Diagnostic]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => '0.00',
    ])->assertRedirect();

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder->fresh(['lines.concern']));

    expect($approval->approval_type)->toBe(ApprovalType::Diagnostic)
        ->and($approved->totalCents())->toBeGreaterThan(0)
        ->and($approval->approved_amount_cents)->toBe($approved->totalCents())
        ->and($diagnostic->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved)
        ->and($brakes->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Approved);
});

test('historical mismatched approval event amount is preserved without rewriting scopes', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();

    $diagnostic->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $brakes->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));

    $scopeCents = app(EstimateTotalsCalculator::class)
        ->approvedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    $approval = ApprovalEvent::query()->create([
        'visit_id' => $repairOrder->id,
        'approval_type' => ApprovalType::Repair,
        'approved_amount_cents' => 10000,
        'source' => ApprovalSource::InPerson,
        'approved_by' => 'Historical Customer',
        'approved_at' => now()->subDay(),
        'notes' => 'Pre-guard documentary amount',
    ]);

    foreach ([$diagnostic->fresh('lines'), $brakes->fresh('lines')] as $concern) {
        $lines = $concern->lines
            ->filter(fn (RepairOrderLine $line): bool => $line->isPart() || $line->type->isLabor())
            ->values();

        ApprovedWorkScope::query()->create([
            'repair_order_id' => $repairOrder->id,
            'repair_order_concern_id' => $concern->id,
            'line_ids' => $lines->map(fn (RepairOrderLine $line): int => (int) $line->id)->all(),
            'approved_lines' => $lines->map(fn (RepairOrderLine $line): array => [
                'id' => (int) $line->id,
                'description' => (string) $line->description,
                'customer_description' => (string) ($line->customer_description ?? ''),
                'subtotal_cents' => (int) $line->subtotal_cents,
                'quantity' => (string) $line->quantity,
                'unit_price_cents' => (int) $line->unit_price_cents,
                'standing_discount_cents' => (int) $line->standing_discount_cents,
                'shop_fee_cents' => (int) $line->shop_fee_cents,
                'tax_cents' => (int) $line->tax_cents,
                'total_cents' => (int) $line->total_cents,
            ])->all(),
            'recorded_by_user_id' => $advisor->id,
        ]);
    }

    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder->fresh(['lines.concern']));

    expect($approval->fresh()->approved_amount_cents)->toBe(10000)
        ->and($approved->totalCents())->toBe($scopeCents)
        ->and($approved->totalCents())->not->toBe(10000)
        ->and($approval->fresh()->notes)->toBe('Pre-guard documentary amount');
});

test('partial deposit against authorized work does not change authorized scope dollars', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder] = presentedEstimateForAuthorization();
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));
    $scopeCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($scopeCents)->toBeGreaterThan(10000);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => number_format($scopeCents / 100, 2, '.', ''),
    ])->assertRedirect();

    $depositCents = 10000;

    app(\App\Ark\Operations\Financial\RecordLedgerEntryAction::class)->recordDeposit(
        $repairOrder->fresh(),
        $depositCents,
        \App\Ark\Operations\Financial\PaymentMethod::Cash,
    );

    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder->fresh(['lines.concern']));
    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();
    $deposits = RepairOrderLedgerEntry::query()
        ->where('repair_order_id', $repairOrder->id)
        ->where('entry_type', 'deposit')
        ->sum('amount_cents');

    expect($approval->approved_amount_cents)->toBe($scopeCents)
        ->and($approved->totalCents())->toBe($scopeCents)
        ->and((int) $deposits)->toBe($depositCents)
        ->and((int) $deposits)->not->toBe($scopeCents);
});

test('subsequent approval of changed work on an approved scope records cumulative authorization', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $diagnostic, $brakes] = presentedEstimateForAuthorization();
    $brakes->update(['disposition' => RepairOrderConcernDisposition::Deferred]);
    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));

    $firstCents = app(EstimateTotalsCalculator::class)
        ->recommendedTotalsForRead($repairOrder->fresh(['lines.concern']))
        ->totalCents();

    expect($firstCents)->toBeGreaterThan(0);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => number_format($firstCents / 100, 2, '.', ''),
    ])->assertRedirect();

    $added = RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $diagnostic->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Additional follow-up labor',
        'quantity' => '1.00',
        'unit_price_cents' => 6500,
        'subtotal_cents' => 6500,
        'total_cents' => 6500,
    ]);

    app(EstimateTotalsCalculator::class)->recalculateRepairOrder($repairOrder->fresh(['lines.concern']));
    $repairOrder = $repairOrder->fresh(['concerns', 'lines.concern', 'customer']);

    $workAuthorization = app(WorkCompletionAuthorization::class);
    $outside = $workAuthorization->workOutsideApprovedSalesCents($repairOrder);
    expect($outside)->toBeGreaterThan(0);

    $requiredCents = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder)->totalCents() + $outside;

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::Phone->value,
        'approved_by' => 'Morgan Brown',
        'approved_amount' => number_format($requiredCents / 100, 2, '.', ''),
        \App\Ark\Operations\RepairOrders\RepairOrderAuthorizationStoreController::PRESENTED_CHANGES_FIELD => $workAuthorization->pendingChangesFingerprint($repairOrder),
    ])->assertRedirect();

    $events = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->orderBy('id')->get();
    $approved = app(EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder->fresh(['lines.concern']));

    expect($events)->toHaveCount(2)
        ->and($events[0]->approved_amount_cents)->toBe($firstCents)
        ->and($events[1]->approved_amount_cents)->toBe($requiredCents)
        ->and($approved->totalCents())->toBe($requiredCents)
        ->and(app(WorkCompletionAuthorization::class)->customerApprovalCovers($added->fresh(['concern'])))->toBeTrue()
        ->and($brakes->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Deferred);
});

test('advisor cannot record authorization when nothing on the estimate is recommended or approved', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();
    $recommendedConcern->update(['disposition' => RepairOrderConcernDisposition::Declined]);
    $approvedConcern->update(['disposition' => RepairOrderConcernDisposition::Deferred]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder->fresh()), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
    ])->assertSessionHasErrors('authorization');

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0);
});

test('recording customer authorization does not grant access to staff who cannot manage repair orders', function () {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $this->actingAs($technician);

    [$repairOrder] = presentedEstimateForAuthorization();

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
    ])->assertForbidden();

    expect(ApprovalEvent::query()->where('visit_id', $repairOrder->id)->count())->toBe(0);

    auth()->logout();

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::InPerson->value,
        'approved_by' => 'Morgan Brown',
    ])->assertRedirect(route('login'));
});

test('advisor can revoke customer authorization and revert approved scopes', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    $recommendedConcern->update(['disposition' => RepairOrderConcernDisposition::Approved]);
    $repairOrder->update(['status' => RepairOrderStatus::Approved]);

    $this->post(route('operations.repair-orders.authorization.store', $repairOrder), [
        'source' => ApprovalSource::Phone->value,
        'approved_by' => 'Jean-Luc Martin',
        'approved_amount' => '3784.80',
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    $approval = ApprovalEvent::query()->where('visit_id', $repairOrder->id)->sole();

    $this->post(route('operations.repair-orders.authorization.revoke', [$repairOrder, $approval]), [
        'source' => ApprovalSource::Phone->value,
        'revoked_by' => 'Jean-Luc Martin',
        'notes' => 'Customer called to cancel approved work.',
        'concern_ids' => [$recommendedConcern->id, $approvedConcern->id],
        'revert_disposition' => RepairOrderConcernDisposition::Recommended->value,
    ])->assertRedirect(route('operations.repair-orders.show', $repairOrder).'#authorization-rail');

    $repairOrder->refresh();
    $recommendedConcern->refresh();
    $approvedConcern->refresh();
    $approval->load('revocation');

    expect($approval->isRevoked())->toBeTrue()
        ->and($approval->revocation->revoked_by)->toBe('Jean-Luc Martin')
        ->and($recommendedConcern->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($approvedConcern->disposition)->toBe(RepairOrderConcernDisposition::Recommended)
        ->and($repairOrder->status->is(RepairOrderStatus::WaitingApproval))->toBeTrue();

    $this->get(route('operations.repair-orders.show', $repairOrder))
        ->assertOk()
        ->assertSee('Revoked', false)
        ->assertSee('Customer called to cancel approved work.', false);
});

test('authorization cannot be revoked after final invoice is issued', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($advisor);

    $repairOrder = financialCloseoutRepairOrder(RepairOrderStatus::ReadyPickup);
    issueFinalInvoiceFor($repairOrder);

    $approval = ApprovalEvent::query()->create([
        'visit_id' => $repairOrder->id,
        'approval_type' => ApprovalType::Repair,
        'approved_amount_cents' => 15000,
        'source' => ApprovalSource::Phone,
        'approved_by' => 'Customer',
        'approved_at' => now(),
    ]);

    $concern = $repairOrder->concerns()->first();

    $this->post(route('operations.repair-orders.authorization.revoke', [$repairOrder, $approval]), [
        'source' => ApprovalSource::Phone->value,
        'revoked_by' => 'Customer',
        'concern_ids' => [$concern->id],
        'revert_disposition' => RepairOrderConcernDisposition::Recommended->value,
    ])->assertSessionHasErrors('authorization');

    expect($approval->fresh()->isRevoked())->toBeFalse();
});

test('staff authorization type resolves from scope dispositions', function () {
    $this->seed(ArkAuthorizationSeeder::class);

    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    $resolver = app(ResolveStaffAuthorizationType::class);

    expect($resolver->fromRepairOrder($repairOrder->fresh()))->toBe(ApprovalType::Partial);

    $recommendedConcern->update(['disposition' => RepairOrderConcernDisposition::Approved]);

    expect($resolver->fromRepairOrder($repairOrder->fresh()))->toBe(ApprovalType::Repair);

    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Deferred coolant hose',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 3,
    ]);

    expect($resolver->fromRepairOrder($repairOrder->fresh()))->toBe(ApprovalType::Partial);

    $approvedConcern->update(['recommendation_intent' => 'diagnostic']);
    $repairOrder->concerns()->whereKey($recommendedConcern->id)->delete();

    expect($resolver->fromRepairOrder($repairOrder->fresh()))->toBe(ApprovalType::Diagnostic);
});

test('estimate pdf includes per-concern customer decision marks only', function () {
    $snapshot = app(EstimateSnapshotBuilder::class)->build(repairOrderForCustomerAuthorization()[0]);

    $presented = app(DocumentPdfPresenter::class)->prepareForCustomer($snapshot);
    $html = view('operations.documents.pdf.document', [
        'snapshot' => $presented,
    ])->render();

    expect($html)
        ->toContain('Customer decision')
        ->toContain('Approve')
        ->toContain('Defer')
        ->toContain('footer-decision-area')
        ->toContain('footer-decision-heading')
        ->not->toContain('I approve all recommended repairs listed above')
        ->not->toContain('Per-concern selections control authorized scope');

    $pendingScope = (string) Str::of($html)->after('A/C performance diagnostic')->before('</article>');

    expect($pendingScope)->toContain('Customer decision');

    $footer = app(DocumentFooterPresenter::class)->present($presented);

    expect($footer)->not->toHaveKey('show_approve_all_recommended');
});

test('estimate pdf scope header uses service title, status pills, and service total', function () {
    [$repairOrder, $recommendedConcern, $approvedConcern] = repairOrderForCustomerAuthorization();

    $recommendedConcern->update(['recommendation_intent' => 'diagnostic']);
    $approvedConcern->update(['recommendation_intent' => 'immediate_attention']);

    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Deferred coolant hose',
        'recommendation_intent' => 'plan_soon',
        'disposition' => RepairOrderConcernDisposition::Deferred,
        'position' => 3,
    ]);

    RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Draft overheating diagnostic',
        'recommendation_intent' => 'diagnostic',
        'disposition' => RepairOrderConcernDisposition::Draft,
        'position' => 4,
    ]);

    $snapshot = app(EstimateSnapshotBuilder::class)->build($repairOrder->fresh(['concerns.lines']));
    $presented = app(DocumentPdfPresenter::class)->prepareForCustomer($snapshot);

    $html = view('operations.documents.pdf.document', [
        'snapshot' => $presented,
    ])->render();

    expect($html)
        ->toContain('A/C performance diagnostic')
        ->toContain('concern-status-pill')
        ->toContain('concern-priority-badge--must_do">Must Do</p>')
        ->toContain('concern-priority-badge--should_do">Should Do</p>')
        ->toContain('concern-status-pill--approved')
        ->toContain('concern-status-pill--deferred')
        ->toContain('concern-status-pill--recommended')
        ->toContain('concern-header-status')
        ->toContain('Work subtotal')
        ->toContain('identity-band')
        ->not->toContain('document-title-row')
        ->not->toContain('document-status-pill')
        ->not->toContain('concern-intent-group')
        ->not->toContain('Draft overheating diagnostic')
        ->not->toContain('concern-header-decision">Draft</span>')
        ->not->toContain('Estimated Work')
        ->not->toContain('Recommended Work')
        ->not->toContain('Approved Work</p>');

    $approvedScope = (string) Str::of($html)->after('Prior approved brake work')->before('</article>')->value();

    expect($approvedScope)
        ->toContain('concern-header-status')
        ->toContain('concern-status-pill--approved')
        ->toContain('Work subtotal')
        ->not->toContain('Customer decision')
        ->not->toContain('concern-header-intent">Must Do</span>');

    $pendingScope = (string) Str::of($html)->after('A/C performance diagnostic')->before('</article>');

    expect($pendingScope)
        ->toContain('concern-status-pill--recommended')
        ->toContain('Pending')
        ->not->toContain('concern-header-decision--recommended">Recommended')
        ->toContain('Customer decision');

    expect($html)->toContain('If this recommendation is approved');
    expect($html)->toContain('Approved total');
    expect($html)->toContain('Pending total');
});

/**
 * @return array{0: RepairOrder, 1: RepairOrderConcern, 2: RepairOrderConcern}
 */
function repairOrderForCustomerAuthorization(): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Morgan',
        'last_name' => 'Brown',
        'phone' => '555-0144',
        'customer_type' => 'Retail',
    ]);

    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2013,
        'make' => 'Chevrolet',
        'model' => 'Tahoe',
    ]);

    $repairOrder = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::WaitingApproval,
        'concern_summary' => 'A/C not cold',
    ]);

    $recommendedConcern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'A/C not cold',
        'disposition' => RepairOrderConcernDisposition::Recommended,
        'position' => 1,
    ]);

    $approvedConcern = RepairOrderConcern::query()->create([
        'repair_order_id' => $repairOrder->id,
        'summary' => 'Prior approved brake work',
        'disposition' => RepairOrderConcernDisposition::Approved,
        'position' => 2,
    ]);

    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $recommendedConcern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'A/C performance diagnostic',
        'quantity' => '1.00',
        'unit_price_cents' => 15593,
    ]);

    RepairOrderLine::query()->create([
        'repair_order_id' => $repairOrder->id,
        'repair_order_concern_id' => $approvedConcern->id,
        'type' => RepairOrderLineType::Labor,
        'description' => 'Brake inspection',
        'quantity' => '1.00',
        'unit_price_cents' => 9900,
    ]);

    return [$repairOrder->fresh(['customer', 'concerns.lines']), $recommendedConcern, $approvedConcern];
}

/**
 * @return array{0: RepairOrder, 1: RepairOrderConcern, 2: RepairOrderConcern}
 */
function presentedEstimateForAuthorization(): array
{
    [$repairOrder, $first, $second] = repairOrderForCustomerAuthorization();

    $second->update(['disposition' => RepairOrderConcernDisposition::Recommended]);

    return [
        $repairOrder->fresh(['customer', 'concerns.lines', 'lines']),
        $first->fresh('lines'),
        $second->fresh('lines'),
    ];
}
