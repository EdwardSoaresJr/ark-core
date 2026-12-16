<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\Portal\EstimateAccessToken;
use App\Ark\Operations\Portal\PortalEstimateSnapshot;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\Workspace\SyncRepairOrderWarranty;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\LinkScopedNoteToRepairOrder;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

const WORKSPACE_SECRET = 'ZX-WORKSPACE-SECRET-4410';

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    ShopSettings::current()->update(['portal_signature_required' => false]);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->ro = repairOrderForCommunication(status: RepairOrderStatus::WaitingApproval)->fresh();

    // Internal vehicle note linked with a snapshot, a warranty company with a claim, and a staff-only participant note.
    $note = app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $this->ro->vehicle_id, WORKSPACE_SECRET.'-note', pinned: true);
    app(LinkScopedNoteToRepairOrder::class)->handle($note, $this->ro, $this->advisor, snapshot: true);

    $org = workspaceWarrantyOrg(WORKSPACE_SECRET.'-Warranty Co');
    $adjuster = workspaceAdjuster($org, WORKSPACE_SECRET.'-Dana');
    app(SyncRepairOrderWarranty::class)->assign($this->ro, $org->id, WORKSPACE_SECRET.'-CLAIM', $adjuster->id);
    RepairOrderParticipant::query()->create([
        'repair_order_id' => $this->ro->id,
        'role' => RepairOrderParticipantRole::Supplier,
        'organization_id' => $org->id,
        'notes' => WORKSPACE_SECRET.'-participant-note',
    ]);
    $this->ro = $this->ro->fresh();
});

test('the customer portal estimate never shows internal scoped notes or third party participant details', function () {
    $plainToken = str_repeat('f', 64);
    presentCustomerEstimate($this->ro);
    EstimateAccessToken::createForPlainToken($this->ro, $plainToken);

    $page = $this->get(route('portal.estimates.show', ['token' => $plainToken]));
    $page->assertOk();
    $pdf = $this->get(route('portal.estimates.pdf.view', ['token' => $plainToken]));

    expect($page->getContent())->not->toContain(WORKSPACE_SECRET)
        ->and((string) $pdf->getContent())->not->toContain(WORKSPACE_SECRET);
});

test('the customer facing estimate snapshot carries no scoped notes or participant data', function () {
    $snapshot = json_encode(app(PortalEstimateSnapshot::class)->forRepairOrder($this->ro));

    expect($snapshot)->not->toContain(WORKSPACE_SECRET);
});

test('staff see the same participant and note data on the repair order', function () {
    $this->actingAs($this->advisor);

    $page = $this->get(route('operations.repair-orders.show', $this->ro))->assertOk()->getContent();

    expect($page)->toContain(WORKSPACE_SECRET.'-Warranty Co')->toContain(WORKSPACE_SECRET.'-CLAIM');

    $notes = $this->getJson(route('operations.repair-orders.history-overlay', ['repairOrder' => $this->ro, 'tab' => 'notes']))->assertOk()->json('html');
    expect($notes)->toContain(WORKSPACE_SECRET.'-note')->toContain('Internal');
});

test('a signed out visitor cannot reach the history overlay or any workspace route', function () {
    foreach ([
        ['get', route('operations.repair-orders.history-overlay', $this->ro)],
        ['post', route('operations.repair-orders.warranty.update', $this->ro)],
        ['post', route('operations.repair-orders.participants.store', $this->ro)],
    ] as [$method, $url]) {
        $this->{$method}($url)->assertRedirect();
    }
});
