<?php

use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\ScopedNotes\Actions\ArchiveScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\CreateScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\LinkScopedNoteToRepairOrder;
use App\Ark\Operations\ScopedNotes\Actions\ResolveScopedNote;
use App\Ark\Operations\ScopedNotes\Actions\SetScopedNotePinned;
use App\Ark\Operations\ScopedNotes\Actions\UpdateScopedNote;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $this->ro = repairOrderForCommunication(status: RepairOrderStatus::Estimate);
});

function otherVehicleId(): int
{
    return \App\Ark\Operations\Vehicles\Vehicle::query()->create([
        'customer_id' => test()->ro->customer_id,
        'year' => 2015,
        'make' => 'Ford',
        'model' => 'F-150',
    ])->id;
}

function makeNote(ScopedNoteScope $scope, int $id, string $body = 'Gate code 4411', array $extra = []): ScopedNote
{
    return app(CreateScopedNote::class)->handle(
        $extra['actor'] ?? null,
        $scope,
        $id,
        $body,
        $extra['visibility'] ?? ScopedNoteVisibility::Internal,
        $extra['pinned'] ?? false,
        $extra['allow'] ?? false,
    );
}

test('notes default to internal and customer authorized needs explicit confirmation', function () {
    $note = makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id);

    expect($note->visibility)->toBe(ScopedNoteVisibility::Internal)
        ->and($note->isInternalOnly())->toBeTrue()
        ->and($note->pinned)->toBeFalse();

    expect(fn () => makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'x', ['visibility' => ScopedNoteVisibility::CustomerAuthorized]))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(UpdateScopedNote::class)->handle($note, null, null, ScopedNoteVisibility::CustomerAuthorized))
        ->toThrow(InvalidArgumentException::class);

    $explicit = makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'ok to share', [
        'visibility' => ScopedNoteVisibility::CustomerAuthorized,
        'allow' => true,
    ]);
    expect($explicit->isCustomerFacing())->toBeTrue();

    expect(fn () => makeNote(ScopedNoteScope::Vehicle, 999999))->toThrow(InvalidArgumentException::class);
});

test('update pin resolve and archive change state and drop from pinned alerts', function () {
    $note = makeNote(ScopedNoteScope::Customer, $this->ro->customer_id, 'Prefers text', ['actor' => $this->advisor]);

    app(UpdateScopedNote::class)->handle($note, $this->advisor, 'Prefers text, never calls');
    app(SetScopedNotePinned::class)->handle($note, $this->advisor);

    $query = app(ScopedNotesQuery::class);
    expect($note->fresh()->body)->toBe('Prefers text, never calls')
        ->and($query->pinnedAlertsForRepairOrder($this->ro)->pluck('note.id')->all())->toBe([$note->id]);

    app(ResolveScopedNote::class)->handle($note, $this->advisor);
    expect($query->pinnedAlertsForRepairOrder($this->ro))->toHaveCount(0)
        ->and($query->forCustomer($this->ro->customer_id))->toHaveCount(1);

    app(ResolveScopedNote::class)->handle($note, $this->advisor, false);
    expect($query->pinnedAlertsForRepairOrder($this->ro))->toHaveCount(1);

    app(ArchiveScopedNote::class)->handle($note, $this->advisor);
    expect($query->pinnedAlertsForRepairOrder($this->ro))->toHaveCount(0)
        ->and($query->forCustomer($this->ro->customer_id))->toHaveCount(0)
        ->and($note->fresh()->pinned)->toBeFalse();
});

test('queries gather vehicle customer repair order and participant notes with origin', function () {
    $organization = DirectoryOrganization::query()->create(['name' => 'Acme Warranty', 'kind' => 'warranty']);
    RepairOrderParticipant::query()->create([
        'repair_order_id' => $this->ro->id,
        'role' => RepairOrderParticipantRole::cases()[0]->value,
        'organization_id' => $organization->id,
    ]);

    $vehicle = makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'Aftermarket ECU');
    $customer = makeNote(ScopedNoteScope::Customer, $this->ro->customer_id, 'Net 30');
    $own = makeNote(ScopedNoteScope::RepairOrder, $this->ro->id, 'Waiting on adjuster');
    $org = makeNote(ScopedNoteScope::Organization, $organization->id, 'Requires pre-auth', ['pinned' => true]);
    makeNote(ScopedNoteScope::Vehicle, otherVehicleId(), 'Someone else');

    $entries = app(ScopedNotesQuery::class)->forRepairOrder($this->ro)->keyBy(fn ($entry) => $entry->note->id);

    expect($entries)->toHaveCount(4)
        ->and($entries[$vehicle->id]->origin)->toBe('vehicle')
        ->and($entries[$customer->id]->origin)->toBe('customer')
        ->and($entries[$own->id]->origin)->toBe('repair_order')
        ->and($entries[$org->id]->origin)->toBe('organization')
        ->and(app(ScopedNotesQuery::class)->forOrganization($organization->id)->pluck('id')->all())->toBe([$org->id])
        ->and(app(ScopedNotesQuery::class)->forVehicle($this->ro->vehicle_id)->pluck('id')->all())->toBe([$vehicle->id]);
});

test('linking is unique per note and repair order, snapshots wording, and rejects unrelated notes', function () {
    $note = makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'Original wording');
    $link = app(LinkScopedNoteToRepairOrder::class);

    $first = $link->handle($note, $this->ro, $this->advisor, snapshot: true);
    $second = $link->handle($note, $this->ro, $this->advisor, snapshot: false);

    expect($second->id)->toBe($first->id)
        ->and(ScopedNoteLink::query()->count())->toBe(1)
        ->and($first->snapshot_body)->toBe('Original wording');

    app(UpdateScopedNote::class)->handle($note, $this->advisor, 'Edited wording');
    $entry = app(ScopedNotesQuery::class)->forRepairOrder($this->ro)->first();
    expect($entry->origin)->toBe('linked')->and($entry->body())->toBe('Original wording');

    $unrelated = makeNote(ScopedNoteScope::Vehicle, otherVehicleId(), 'Not this car');
    expect(fn () => $link->handle($unrelated, $this->ro, $this->advisor))->toThrow(InvalidArgumentException::class);
});

test('repair order endpoints create vehicle scoped notes, link, and update over http', function () {
    $this->actingAs($this->advisor)
        ->post(route('operations.repair-orders.scoped-notes.store', $this->ro), [
            'target' => 'vehicle',
            'body' => 'Spare key in glovebox',
            'pinned' => '1',
        ])->assertRedirect();

    $note = ScopedNote::query()->firstOrFail();
    expect($note->scope_type)->toBe(ScopedNoteScope::Vehicle)
        ->and((int) $note->scope_id)->toBe((int) $this->ro->vehicle_id)
        ->and($note->visibility)->toBe(ScopedNoteVisibility::Internal)
        ->and($note->pinned)->toBeTrue()
        ->and($note->created_by_user_id)->toBe($this->advisor->id);

    $this->actingAs($this->advisor)
        ->post(route('operations.repair-orders.scoped-notes.store', $this->ro), ['scope' => 'repair_order', 'body' => 'Only this RO'])
        ->assertRedirect();
    expect(ScopedNote::query()->where('scope_type', 'repair_order')->value('scope_id'))->toEqual($this->ro->id);

    // A customer-authorized request without the explicit confirmation is refused.
    $this->actingAs($this->advisor)
        ->postJson(route('operations.repair-orders.scoped-notes.store', $this->ro), ['body' => 'x', 'visibility' => 'customer_authorized'])
        ->assertUnprocessable();
    expect(ScopedNote::query()->count())->toBe(2);

    $this->actingAs($this->advisor)->postJson(route('operations.repair-orders.scoped-notes.link', [$this->ro, $note]), ['snapshot' => true])->assertOk();
    $this->actingAs($this->advisor)->postJson(route('operations.repair-orders.scoped-notes.link', [$this->ro, $note]))->assertOk();
    expect(ScopedNoteLink::query()->count())->toBe(1);

    $this->actingAs($this->advisor)->putJson(route('operations.scoped-notes.update', $note), ['body' => 'Spare key moved'])->assertOk();
    $this->actingAs($this->advisor)->postJson(route('operations.scoped-notes.resolve', $note))->assertOk()->assertJsonPath('note.resolved', true);
    $this->actingAs($this->advisor)->postJson(route('operations.scoped-notes.archive', $note))->assertOk()->assertJsonPath('note.archived', true);
    $this->actingAs($this->advisor)->getJson(route('operations.scoped-notes.index', ['scope' => 'vehicle', 'scope_id' => $this->ro->vehicle_id]))
        ->assertOk()->assertJsonCount(0, 'notes');
});

test('organization and person notes need directory access and a participant on the order', function () {
    $organization = DirectoryOrganization::query()->create(['name' => 'Acme Warranty', 'kind' => 'warranty']);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.repair-orders.scoped-notes.store', $this->ro), ['target' => 'organization:'.$organization->id, 'body' => 'x'])
        ->assertUnprocessable();

    RepairOrderParticipant::query()->create([
        'repair_order_id' => $this->ro->id,
        'role' => RepairOrderParticipantRole::cases()[0]->value,
        'organization_id' => $organization->id,
    ]);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.repair-orders.scoped-notes.store', $this->ro), ['target' => 'organization:'.$organization->id, 'body' => 'Call before 9'])
        ->assertCreated();

    $this->actingAs($this->advisor)
        ->postJson(route('operations.scoped-notes.store'), ['scope' => 'organization', 'scope_id' => $organization->id, 'body' => 'Directory page note'])
        ->assertCreated();
});

test('users without manage capabilities cannot write notes', function () {
    $note = makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id);

    $this->actingAs($this->tech)
        ->postJson(route('operations.repair-orders.scoped-notes.store', $this->ro), ['body' => 'nope'])->assertForbidden();
    $this->actingAs($this->tech)->postJson(route('operations.scoped-notes.pin', $note))->assertForbidden();
    $this->actingAs($this->tech)->postJson(route('operations.repair-orders.scoped-notes.link', [$this->ro, $note]))->assertForbidden();
    expect($note->fresh()->pinned)->toBeFalse();
});

test('pinned alerts and the notes panel render on the repair order for staff', function () {
    makeNote(ScopedNoteScope::Vehicle, $this->ro->vehicle_id, 'Customer is allergic to fragrance', ['pinned' => true]);
    makeNote(ScopedNoteScope::Customer, $this->ro->customer_id, 'Ordinary unpinned remark');

    $html = view('operations.scoped-notes.partials.pinned-alerts', ['repairOrder' => $this->ro])->render();
    expect($html)->toContain('data-scoped-note-alerts')
        ->toContain('Customer is allergic to fragrance')
        ->not->toContain('Ordinary unpinned remark')
        ->not->toContain('alert-warning')
        ->not->toContain('alert-danger');

    $this->actingAs($this->advisor);
    $panel = view('operations.scoped-notes.partials.ro-notes-panel', ['repairOrder' => $this->ro])->render();
    expect($panel)->toContain('Ordinary unpinned remark')->toContain('data-scoped-note-form');
});
