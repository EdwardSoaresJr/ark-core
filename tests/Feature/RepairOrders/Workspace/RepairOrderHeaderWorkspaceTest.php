<?php

require_once __DIR__.'/WorkspaceFixtures.php';

use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\Inspections\Inspection;
use App\Ark\Operations\Inspections\InspectionTemplate;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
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

test('the repair order header renders four sections with real service history counts', function () {
    $current = workspaceRepairOrder();
    [$prior] = workspacePriorVisitWithDeferred($current);

    // A second prior visit (so "previous repairs" is 2 and excludes the current RO).
    RepairOrder::query()->create([
        'customer_id' => $current->customer_id,
        'vehicle_id' => $current->vehicle_id,
        'status' => RepairOrderStatus::Estimate,
        'concern_summary' => 'Older visit',
        'opened_at' => now()->subYear(),
    ]);

    // Another vehicle's history must not leak into this vehicle's counts.
    $otherRo = workspaceRepairOrder(customer: $current->customer);
    expect($otherRo->vehicle_id)->not->toBe($current->vehicle_id);

    app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $current->vehicle_id, 'Wheel lock key in glove box.', pinned: true);
    app(CreateScopedNote::class)->handle($this->advisor, ScopedNoteScope::Vehicle, $otherRo->vehicle_id, 'Other vehicle note.');

    $template = InspectionTemplate::query()->create(['name' => 'Multi-point']);
    Inspection::query()->create(['repair_order_id' => $prior->id, 'inspection_template_id' => $template->id, 'completed_at' => now()->subMonths(3)]);

    $html = $this->get(route('operations.repair-orders.show', $current))->assertOk()->getContent();

    expect($html)
        ->toContain('data-identity-present="customer"')
        ->toContain('data-identity-present="vehicle"')
        ->toContain('data-identity-present="visit"')
        ->toContain('data-identity-present="service-history"')
        ->toContain('col-12 col-md-6 col-lg-3');

    $counts = [];
    preg_match_all('/data-history-open="([a-z]+)"\s+data-history-count="(\d+)"/', $html, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
        $counts[$match[1]] = (int) $match[2];
    }

    expect($counts)->toMatchArray(['repairs' => 2, 'deferred' => 1, 'notes' => 1, 'inspections' => 1])
        ->and($html)->toContain('View full history')
        ->and($html)->toContain('Warranty history')
        ->and($html)->not->toContain('Other participants:')
        ->and($html)->not->toContain('data-ro-participants-manage')
        ->and($html)->not->toContain('data-ro-modal="participants"')
        ->and($html)->toContain('data-history-open="other"')
        ->and($html)->toContain('data-ro-contacts-manage')
        ->and($html)->toContain('id="ro-history-overlay"')
        ->and($html)->toContain('data-ro-warranty-state="none"')
        ->and($html)->toContain('data-ro-warranty-open')
        ->and($html)->toContain('data-ro-warranty-modal')
        ->and($html)->toContain('>Warranty</span>')
        ->and($html)->toContain('data-directory-new')
        ->and($html)->toContain('data-ro-warranty-save')
        ->and($html)->toContain('data-directory-menu')
        ->and($html)->toContain('>Adjuster</label>')
        ->and($html)->not->toContain('Save claim')
        ->and($html)->not->toContain('Warranty assignment is visit bookkeeping only. It does not change billing class');
});

test('warranty company can be assigned from the directory, changed, and cleared', function () {
    $current = workspaceRepairOrder();
    $acme = workspaceWarrantyOrg();
    $adjuster = workspaceAdjuster($acme);

    $this->post(route('operations.repair-orders.warranty.update', $current), [
        'action' => 'assign',
        'organization_id' => $acme->id,
        'claim_reference' => 'CLM-1001',
    ])->assertRedirect();

    $current->refresh();
    expect($current->warranty_organization_id)->toBe($acme->id)
        ->and($current->warranty_claim_reference)->toBe('CLM-1001')
        ->and($current->warranty_adjuster_person_id)->toBeNull()
        ->and(RepairOrderParticipant::query()->where('repair_order_id', $current->id)->where('role', 'warranty')->count())->toBe(1);

    $page = $this->get(route('operations.repair-orders.show', $current))->assertOk()->getContent();
    expect($page)->toContain('data-ro-warranty-open')
        ->toContain('data-ro-warranty-state="incomplete"')
        ->toContain('Acme Warranty Co')
        ->toContain('CLM-1001')
        ->toContain('data-ro-warranty-modal')
        ->toContain('data-ro-warranty-compose')
        ->toContain('value="claims@acme-warranty.test"')
        ->not->toContain('mailto:claims@acme-warranty.test')
        ->toContain('data-ro-warranty-call')
        ->toContain('data-ro-warranty-log')
        ->toContain('data-ro-warranty-correspondence')
        ->not->toContain('Assign opens claim #, adjuster, Message, Call, and Log activity');

    // Update: new claim number and an adjuster who works for the company.
    $this->post(route('operations.repair-orders.warranty.update', $current), [
        'action' => 'update',
        'claim_reference' => 'CLM-2002',
        'adjuster_person_id' => $adjuster->id,
    ])->assertRedirect();

    $current->refresh();
    expect($current->warranty_claim_reference)->toBe('CLM-2002')
        ->and($current->warranty_adjuster_person_id)->toBe($adjuster->id)
        ->and($current->warrantyAdjuster->name())->toBe('Dana Adjuster')
        ->and(RepairOrderParticipant::query()->where('repair_order_id', $current->id)->where('role', 'adjuster')->value('person_id'))->toBe($adjuster->id);

    $assignedPage = $this->get(route('operations.repair-orders.show', $current))->assertOk()->getContent();
    expect($assignedPage)
        ->toContain('data-ro-warranty-state="assigned"')
        ->toContain('Acme Warranty Co')
        ->not->toContain('Assign opens claim #');

    // Change company: the adjuster from the old company is rejected.
    $other = workspaceWarrantyOrg('Beta Protect');
    $this->post(route('operations.repair-orders.warranty.update', $current), [
        'action' => 'assign',
        'organization_id' => $other->id,
        'adjuster_person_id' => $adjuster->id,
    ])->assertSessionHasErrors('adjuster_person_id');

    $this->post(route('operations.repair-orders.warranty.update', $current), [
        'action' => 'assign',
        'organization_id' => $other->id,
        'claim_reference' => 'BP-9',
    ])->assertRedirect();
    expect($current->fresh()->warranty_organization_id)->toBe($other->id)
        ->and($current->fresh()->warranty_adjuster_person_id)->toBeNull();

    $this->post(route('operations.repair-orders.warranty.update', $current), ['action' => 'clear'])->assertRedirect();
    $current->refresh();
    expect($current->warranty_organization_id)->toBeNull()
        ->and($current->warranty_claim_reference)->toBeNull()
        ->and(RepairOrderParticipant::query()->where('repair_order_id', $current->id)->count())->toBe(0);
});

test('a warranty company can be created inline from the repair order and then assigned', function () {
    $current = workspaceRepairOrder();

    $created = $this->postJson(route('operations.directory.inline.organizations.store'), [
        'name' => 'Inline Warranty LLC',
        'kind' => 'warranty',
        'endpoints' => [['channel' => 'email', 'label' => 'claims', 'value' => 'claims@inline-warranty.test', 'is_primary' => true]],
    ])->assertCreated()->json();

    expect($created['kind'])->toBe('warranty');

    $this->get(route('operations.directory.search', ['q' => 'Inline Warranty', 'type' => 'organization', 'kind' => 'warranty']))
        ->assertOk()->assertJsonPath('organizations.0.id', $created['id']);

    $this->post(route('operations.repair-orders.warranty.update', $current), ['action' => 'assign', 'organization_id' => $created['id']])->assertRedirect();
    expect($current->fresh()->warrantyOrganization->name)->toBe('Inline Warranty LLC');
});

test('only warranty companies can be assigned as the warranty company', function () {
    $current = workspaceRepairOrder();
    $supplier = app(\App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization::class)->handle(['name' => 'Parts Supply', 'kind' => 'supplier']);

    $this->post(route('operations.repair-orders.warranty.update', $current), ['action' => 'assign', 'organization_id' => $supplier->id])
        ->assertSessionHasErrors('organization_id');
    expect($current->fresh()->warranty_organization_id)->toBeNull();
});

test('participant API remains available for data integrity without exposing Other participants UI', function () {
    $current = workspaceRepairOrder();
    $supplier = app(\App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization::class)->handle(['name' => 'Parts Supply', 'kind' => 'supplier']);

    $this->post(route('operations.repair-orders.participants.store', $current), [
        'role' => 'supplier',
        'organization_id' => $supplier->id,
        'authorization_reference' => 'PO-77',
        'notes' => 'Core return due Friday',
    ])->assertRedirect();

    $participant = RepairOrderParticipant::query()->where('repair_order_id', $current->id)->sole();
    expect($participant->notes)->toBe('Core return due Friday');

    $page = $this->get(route('operations.repair-orders.show', $current))->assertOk()->getContent();
    expect($page)
        ->not->toContain('Other participants:')
        ->not->toContain('data-ro-participants-manage')
        ->not->toContain('Participants on this visit')
        ->not->toContain('Core return due Friday');

    $this->post(route('operations.repair-orders.participants.store', $current), ['role' => 'supplier'])->assertSessionHasErrors('organization_id');
    $this->post(route('operations.repair-orders.participants.store', $current), ['role' => 'warranty', 'organization_id' => $supplier->id])->assertSessionHasErrors('role');

    $this->delete(route('operations.repair-orders.participants.destroy', [$current, $participant]))->assertRedirect();
    expect(RepairOrderParticipant::query()->count())->toBe(0);
});

test('activity logged with a participant reuses the conversation recorder and stores participant metadata', function () {
    $current = workspaceRepairOrder();
    $acme = workspaceWarrantyOrg();
    $this->post(route('operations.repair-orders.warranty.update', $current), ['action' => 'assign', 'organization_id' => $acme->id])->assertRedirect();
    $participant = RepairOrderParticipant::query()->where('role', 'warranty')->sole();

    $this->post(route('operations.repair-orders.communications.store', $current), [
        'communication_type' => 'advisor_note',
        'channel' => 'phone',
        'direction' => 'outbound',
        'summary' => 'Called warranty, claim approved to $850.',
        'participant_id' => $participant->id,
        'opened_estimate_version' => $current->estimate_version,
    ])->assertRedirect();

    $message = \Illuminate\Support\Facades\DB::table('conversation_messages')->where('body', 'like', '%claim approved%')->sole();
    expect(json_decode($message->metadata, true))->toMatchArray([
        'third_party' => true,
        'repair_order_id' => $current->id,
        'participant_id' => $participant->id,
        'organization_id' => $acme->id,
    ]);

    $this->get(route('operations.repair-orders.show', $current))
        ->assertOk()
        ->assertSee('Called warranty, claim approved to $850.')
        ->assertSee('Correspondence (1)', false);

    // A participant from another repair order is refused rather than stored.
    $other = workspaceRepairOrder();
    $this->post(route('operations.repair-orders.communications.store', $other), [
        'communication_type' => 'advisor_note',
        'channel' => 'phone',
        'direction' => 'outbound',
        'summary' => 'Wrong order',
        'participant_id' => $participant->id,
        'opened_estimate_version' => $other->estimate_version,
    ])->assertSessionHasErrors('participant_id');
});

test('an ordinary communication log without directory context is unchanged', function () {
    $current = workspaceRepairOrder();

    $this->post(route('operations.repair-orders.communications.store', $current), [
        'communication_type' => 'advisor_note',
        'channel' => 'phone',
        'direction' => 'outbound',
        'summary' => 'Left a note for the customer.',
        'opened_estimate_version' => $current->estimate_version,
    ])->assertRedirect();

    $message = \Illuminate\Support\Facades\DB::table('conversation_messages')->where('body', 'Left a note for the customer.')->sole();
    expect($message->metadata)->toBeNull();
});
