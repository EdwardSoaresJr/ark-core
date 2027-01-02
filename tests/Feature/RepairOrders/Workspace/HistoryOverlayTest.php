<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Inspections\InspectionTemplate;
use App\Ark\Operations\Recommendations\Recommendation;
use App\Ark\Operations\Recommendations\RecommendationLifecycle;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->actingAs($this->advisor);
});

function historyFragment($test, $repairOrder, array $query = []): array
{
    return $test->getJson(route('operations.repair-orders.history-overlay', array_merge(['repairOrder' => $repairOrder], $query)))
        ->assertOk()
        ->json();
}

test('the overlay returns each tab as a fragment without leaving the repair order', function () {
    $current = workspaceRepairOrder();
    [$prior] = workspacePriorVisitWithDeferred($current);
    app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $current->vehicle_id, 'Pinned wheel lock key', pinned: true);
    $template = InspectionTemplate::query()->create(['name' => 'Multi-point']);
    Inspection::query()->create(['repair_order_id' => $prior->id, 'inspection_template_id' => $template->id, 'completed_at' => now()->subMonths(3)]);

    $repairs = historyFragment($this, $current, ['tab' => 'repairs']);
    expect($repairs['html'])->toContain('RO #'.$prior->repair_order_id)->toContain('Rear pad labor')->not->toContain('RO #'.$current->repair_order_id)
        ->and($repairs['counts'])->toMatchArray(['repairs' => 1, 'deferred' => 1, 'notes' => 1, 'pinned_notes' => 1, 'inspections' => 1]);

    expect(historyFragment($this, $current, ['tab' => 'notes'])['html'])->toContain('Pinned wheel lock key')->toContain('Pinned')
        ->and(historyFragment($this, $current, ['tab' => 'inspections'])['html'])->toContain('Multi-point')
        ->and(historyFragment($this, $current, ['tab' => 'other'])['html'])->toContain('No warranty history');

    // Search narrows the tab.
    expect(historyFragment($this, $current, ['tab' => 'repairs', 'q' => 'nothing-matches-this'])['html'])->toContain('No previous repairs match that search');
});

test('customer scope shows other vehicles on the account and labels them, same vehicle scope does not', function () {
    $current = workspaceRepairOrder();
    $fleetVehicle = Vehicle::query()->create(['customer_id' => $current->customer_id, 'year' => 2020, 'make' => 'Ram', 'model' => 'ProMaster', 'plate' => 'FLT001']);
    $fleetRo = workspaceRepairOrder(vehicle: $fleetVehicle, customer: $current->customer);
    [, $fleetDeferred] = workspacePriorVisitWithDeferred($fleetRo, 'Fleet van wiper motor');

    expect(historyFragment($this, $current, ['tab' => 'repairs', 'scope' => 'vehicle'])['html'])->not->toContain('RO #'.$fleetRo->repair_order_id);

    $fleet = historyFragment($this, $current, ['tab' => 'repairs', 'scope' => 'customer']);
    expect($fleet['html'])->toContain('RO #'.$fleetRo->repair_order_id)->toContain('Ram ProMaster')
        ->and($fleet['scope'])->toBe('customer');

    // Fleet deferred work from another vehicle is visible but cannot be added to this vehicle's estimate.
    $deferred = historyFragment($this, $current, ['tab' => 'deferred', 'scope' => 'customer'])['html'];
    expect($deferred)->toContain('Fleet van wiper motor')->toContain('Other Vehicle');
});

test('deferred work from the overlay is added through the existing action once and never duplicates', function () {
    $current = workspaceRepairOrder();
    [, $deferred] = workspacePriorVisitWithDeferred($current);

    $before = historyFragment($this, $current, ['tab' => 'deferred']);
    expect($before['html'])->toContain('Rear pads near minimum')->toContain('Add to Estimate')
        ->and($before['html'])->toContain(route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $deferred]));

    $url = route('operations.repair-orders.deferred-work.add-to-estimate', [$current, $deferred]);
    $this->post($url)->assertRedirect()->assertSessionHas('status', fn (string $status): bool => str_starts_with($status, 'Added to this estimate'));
    $this->post($url)->assertRedirect()->assertSessionHas('status', 'Already on this estimate.');

    expect(RepairOrderConcern::query()->where('repair_order_id', $current->id)->where('summary', 'Rear pads near minimum')->count())->toBe(1)
        // The source deferred concern is untouched: adding does not resolve it.
        ->and($deferred->fresh()->disposition)->toBe(RepairOrderConcernDisposition::Deferred);

    $after = historyFragment($this, $current->fresh(), ['tab' => 'deferred']);
    expect($after['html'])->toContain('On This Estimate')->not->toContain('Add to Estimate')
        ->and($after['counts']['deferred'])->toBe(0);
});

test('open recommendations can be added from the overlay and stay open', function () {
    $current = workspaceRepairOrder();
    $recommendation = Recommendation::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'title' => 'Serpentine belt cracking',
        'lifecycle' => RecommendationLifecycle::Open,
        'discovered_at' => now()->subMonth(),
        'source_kind' => 'advisor',
    ]);

    expect(historyFragment($this, $current, ['tab' => 'deferred'])['html'])->toContain('Serpentine belt cracking')
        ->and(historyFragment($this, $current, ['tab' => 'deferred'])['counts']['deferred'])->toBe(1);

    $url = route('operations.repair-orders.recommendations.add-to-estimate', [$current, $recommendation]);
    $this->post($url)->assertRedirect();
    $this->post($url)->assertRedirect()->assertSessionHas('status', 'Already on this estimate.');

    expect(RepairOrderConcern::query()->where('repair_order_id', $current->id)->count())->toBe(1)
        ->and($recommendation->fresh()->lifecycle)->toBe(RecommendationLifecycle::Open)
        ->and(historyFragment($this, $current->fresh(), ['tab' => 'deferred'])['counts']['deferred'])->toBe(0);
});

test('vehicle notes from the overlay are written once and linked, never copied', function () {
    $current = workspaceRepairOrder();

    $created = $this->postJson(route('operations.repair-orders.scoped-notes.store', $current), [
        'scope' => 'vehicle',
        'body' => 'Customer prefers OEM filters.',
        'pinned' => '1',
    ])->assertCreated()->json('note');

    $this->postJson(route('operations.repair-orders.scoped-notes.link', [$current, $created['id']]), ['snapshot' => '1'])->assertOk();
    $this->postJson(route('operations.repair-orders.scoped-notes.link', [$current, $created['id']]))->assertOk();

    expect(ScopedNote::query()->count())->toBe(1)
        ->and(ScopedNoteLink::query()->where('repair_order_id', $current->id)->count())->toBe(1)
        ->and(ScopedNoteLink::query()->first()->snapshot_body)->toBe('Customer prefers OEM filters.');

    $html = historyFragment($this, $current, ['tab' => 'notes'])['html'];
    expect($html)->toContain('Customer prefers OEM filters.')->toContain('On This RO')->toContain('Pinned');

    $this->deleteJson(route('operations.repair-orders.history.notes.unlink', [$current, $created['id']]))->assertOk();
    expect(ScopedNoteLink::query()->count())->toBe(0)->and(ScopedNote::query()->count())->toBe(1);
});

test('the overlay is staff only and respects permissions', function () {
    $current = workspaceRepairOrder();

    auth()->logout();
    $this->getJson(route('operations.repair-orders.history-overlay', $current))->assertUnauthorized();

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->getJson(route('operations.repair-orders.history-overlay', $current))->assertForbidden();

    $note = app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $current->vehicle_id, 'Staff note');
    $this->actingAs($outsider)->deleteJson(route('operations.repair-orders.history.notes.unlink', [$current, $note->id]))->assertForbidden();
});

test('a technician can open history without estimate amounts or document links', function () {
    $current = workspaceRepairOrder();
    [$prior] = workspacePriorVisitWithDeferred($current);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $html = $this->actingAs($technician)
        ->getJson(route('operations.repair-orders.history-overlay', ['repairOrder' => $current, 'tab' => 'repairs']))
        ->assertOk()
        ->json('html');

    expect($html)
        ->toContain('RO #'.$prior->repair_order_id)
        ->toContain('Rear pad labor')
        ->not->toContain('$260.00')
        ->not->toContain('View Estimate')
        ->not->toContain('Print Estimate')
        ->not->toContain('View Invoice');
});

test('a technician can open recommendations without estimated amounts', function () {
    $current = workspaceRepairOrder();
    $recommendation = Recommendation::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'title' => 'Serpentine belt cracking',
        'lifecycle' => RecommendationLifecycle::Open,
        'discovered_at' => now()->subMonth(),
        'source_kind' => 'advisor',
    ]);
    \App\Ark\Operations\Recommendations\RecommendationEvent::query()->create([
        'recommendation_id' => $recommendation->id,
        'type' => \App\Ark\Operations\Recommendations\RecommendationEventType::Presented,
        'occurred_at' => now()->subWeek(),
        'amount_cents' => 26000,
        'repair_order_id' => $current->id,
    ]);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $advisorHtml = $this->actingAs($this->advisor)
        ->get(route('operations.repair-orders.workspace-tabs.show', ['repairOrder' => $current, 'tab' => 'recommendations']))
        ->assertOk()
        ->getContent();
    $technicianHtml = $this->actingAs($technician)
        ->get(route('operations.repair-orders.workspace-tabs.show', ['repairOrder' => $current, 'tab' => 'recommendations']))
        ->assertOk()
        ->getContent();

    expect($advisorHtml)->toContain('Serpentine belt cracking')->toContain('$260.00')
        ->and($technicianHtml)
        ->toContain('Serpentine belt cracking')
        ->not->toContain('$260.00')
        ->not->toContain('previously estimated');
});

test('a technician can open authorization history without the approved amount', function () {
    $current = workspaceRepairOrder();
    \App\Ark\Operations\Approvals\ApprovalEvent::query()->create([
        'visit_id' => $current->id,
        'approval_type' => \App\Ark\Operations\Approvals\ApprovalType::Repair,
        'approved_amount_cents' => 58516,
        'source' => \App\Ark\Operations\Approvals\ApprovalSource::Phone,
        'approved_by' => 'Customer',
        'approved_at' => now(),
    ]);
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.repair-orders.workspace-tabs.show', ['repairOrder' => $current, 'tab' => 'auth']))
        ->assertOk()
        ->assertSee('Authorization History')
        ->assertDontSee('$585.16');
});

test('pagination keeps pages small and reports totals', function () {
    $current = workspaceRepairOrder();
    foreach (range(1, 10) as $i) {
        app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $current->vehicle_id, "Note number {$i}");
    }

    $page1 = historyFragment($this, $current, ['tab' => 'notes', 'page' => 1])['html'];
    $page2 = historyFragment($this, $current, ['tab' => 'notes', 'page' => 2])['html'];

    expect(substr_count($page1, 'data-history-note="'))->toBe(8)
        ->and(substr_count($page2, 'data-history-note="'))->toBe(2)
        ->and($page1)->toContain('Page 1 of 2')->toContain('10 total');
});
