<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Actions\DirectoryMergeException;
use App\Ark\Operations\Directory\Actions\EnsureCustomerDirectoryPerson;
use App\Ark\Operations\Directory\Actions\MergeDirectoryRecords;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryMergeEvent;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryOrganizationMembership;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
});

function directoryOrganization(string $name = 'Acme Warranty', array $extra = []): DirectoryOrganization
{
    return app(UpsertDirectoryOrganization::class)->handle(array_merge([
        'name' => $name,
        'kind' => 'warranty',
        'tags' => 'preferred, extended',
        'endpoints' => [
            ['channel' => 'phone', 'label' => 'claims', 'value' => '(555) 010-2000', 'is_primary' => true],
            ['channel' => 'email', 'label' => 'claims', 'value' => 'Claims@Acme.test'],
        ],
    ], $extra));
}

function directoryPerson(string $first = 'Dana', string $last = 'Adjuster', array $extra = []): DirectoryPerson
{
    return app(UpsertDirectoryPerson::class)->handle(array_merge([
        'first_name' => $first,
        'last_name' => $last,
    ], $extra));
}

test('staff with directory.manage can create an organization and person with endpoints over http', function () {
    $this->actingAs($this->advisor)
        ->post(route('operations.directory.organizations.store'), [
            'name' => 'Peak Insurance',
            'kind' => 'insurance',
            'tags' => 'priority',
            'endpoints' => [
                ['channel' => 'phone', 'label' => 'main', 'value' => '555-777-1212', 'is_primary' => '1'],
                ['channel' => 'email', 'label' => 'claims', 'value' => 'claims@peak.test'],
                ['channel' => 'phone', 'label' => '', 'value' => ''],
            ],
        ])
        ->assertRedirect();

    $organization = DirectoryOrganization::query()->where('name', 'Peak Insurance')->firstOrFail();
    expect($organization->kind->value)->toBe('insurance')
        ->and($organization->tags)->toBe(['priority'])
        ->and($organization->endpoints)->toHaveCount(2)
        ->and($organization->endpoints->firstWhere('channel.value', 'phone')->normalized_value)->toBe('5557771212');

    $this->actingAs($this->advisor)
        ->post(route('operations.directory.people.store'), [
            'first_name' => 'Pat',
            'last_name' => 'Lee',
            'organization_id' => $organization->id,
            'title' => 'Adjuster',
            'endpoints' => [['channel' => 'phone', 'label' => 'mobile', 'value' => '555-888-0000']],
        ])
        ->assertRedirect();

    $person = DirectoryPerson::query()->where('first_name', 'Pat')->firstOrFail();
    expect($person->organizations->pluck('id')->all())->toBe([$organization->id])
        ->and($person->memberships->first()->title)->toBe('Adjuster');

    $this->actingAs($this->advisor)->get(route('operations.directory.organizations.show', $organization))
        ->assertOk()->assertSee('Peak Insurance')->assertSee('Pat Lee');
    $this->actingAs($this->advisor)->get(route('operations.directory.people.show', $person))
        ->assertOk()->assertSee('Pat Lee')->assertSee('Peak Insurance');
});

test('directory is hidden from users without directory.manage', function () {
    $tech = User::factory()->create();

    $this->actingAs($tech)->get(route('operations.directory.index'))->assertForbidden();
    $this->actingAs($tech)->getJson(route('operations.directory.search', ['q' => 'a']))->assertForbidden();
});

test('re-saving endpoints keeps ids stable, collapses duplicates, and keeps one primary per channel', function () {
    $organization = directoryOrganization();
    $originalIds = $organization->endpoints->pluck('id', 'channel.value')->all();

    app(UpsertDirectoryOrganization::class)->handle([
        'name' => 'Acme Warranty',
        'endpoints' => [
            ['channel' => 'phone', 'label' => 'claims', 'value' => '555.010.2000', 'is_primary' => true],
            ['channel' => 'phone', 'label' => 'fax', 'value' => '555-010-2999', 'is_primary' => true],
        ],
    ], $organization);

    $endpoints = $organization->fresh()->endpoints;
    expect($endpoints)->toHaveCount(2)
        ->and($endpoints->firstWhere('channel.value', 'phone')->id)->toBe($originalIds['phone'])
        ->and($endpoints->where('is_primary', true))->toHaveCount(1)
        ->and($endpoints->where('is_primary', true)->first()->normalized_value)->toBe('5550102000');
});

test('search finds people and organizations by formatted phone, email, org name, tag and kind', function () {
    $organization = directoryOrganization();
    $person = directoryPerson('Dana', 'Adjuster', [
        'organization_id' => $organization->id,
        'tags' => ['field'],
        'endpoints' => [['channel' => 'phone', 'label' => 'mobile', 'value' => '+1 (555) 303-4040']],
    ]);
    directoryPerson('Unrelated', 'Person', [
        'endpoints' => [['channel' => 'phone', 'value' => '555-999-1111']],
    ]);

    $search = fn (array $filters) => $this->actingAs($this->advisor)
        ->getJson(route('operations.directory.search', $filters))->assertOk()->json();

    $byPhone = $search(['q' => '555 303 4040']);
    expect(collect($byPhone['people'])->pluck('id')->all())->toBe([$person->id])
        ->and($byPhone['organizations'])->toBe([]);

    expect(collect($search(['q' => 'claims@acme.test'])['organizations'])->pluck('id')->all())->toBe([$organization->id]);

    // A person is found through their organization's name.
    expect(collect($search(['q' => 'acme', 'type' => 'person'])['people'])->pluck('id')->all())->toBe([$person->id]);

    expect(collect($search(['q' => 'Dana Adjuster'])['people'])->pluck('id')->all())->toBe([$person->id]);
    expect(collect($search(['tag' => 'field'])['results'])->pluck('id')->all())->toBe([$person->id]);
    expect(collect($search(['kind' => 'warranty'])['results'])->pluck('type')->unique()->all())->toBe(['organization']);

    // Empty / whitespace browse returns directory rows without requiring a typed query.
    $browse = $search(['q' => '   ', 'type' => 'organization', 'kind' => 'warranty', 'limit' => 25]);
    expect($browse['results'])->not->toBeEmpty()
        ->and($browse)->toHaveKeys(['has_more', 'next_offset']);

    $byOrg = $search(['q' => '', 'type' => 'person', 'organization_id' => $organization->id]);
    expect(collect($byOrg['people'])->pluck('id')->all())->toBe([$person->id]);

    $this->actingAs($this->advisor)->get(route('operations.directory.index'))
        ->assertOk()
        ->assertSee('data-directory-guidance', false)
        ->assertSee('People and organizations: warranty companies, suppliers, adjusters, and the contacts behind customers.');

    $this->actingAs($this->advisor)->get(route('operations.directory.index', ['q' => '5553034040']))
        ->assertOk()->assertSee('Dana Adjuster')->assertDontSee('Unrelated Person');
});

test('archiving hides a record from search and the index until archived records are included, and restore reverses it', function () {
    $organization = directoryOrganization('Old Supplier');

    $this->actingAs($this->advisor)
        ->post(route('operations.directory.organizations.archive', $organization))
        ->assertRedirect(route('operations.directory.index'));

    expect($organization->fresh()->archived_at)->not->toBeNull();

    $this->actingAs($this->advisor)->getJson(route('operations.directory.search', ['q' => 'Old Supplier']))
        ->assertOk()->assertJsonCount(0, 'results');
    $this->actingAs($this->advisor)->get(route('operations.directory.index', ['q' => 'Old Supplier']))
        ->assertOk()->assertDontSee('badge bg-secondary-lt ms-1">Archived', false);
    $this->actingAs($this->advisor)->get(route('operations.directory.index', ['q' => 'Old Supplier', 'archived' => 1]))
        ->assertOk()->assertSee('Old Supplier')->assertSee('Archived');

    $this->actingAs($this->advisor)->post(route('operations.directory.organizations.restore', $organization))->assertRedirect();
    expect($organization->fresh()->archived_at)->toBeNull();
});

test('inline create endpoints return picker rows for a warranty organization and an adjuster', function () {
    $org = $this->actingAs($this->advisor)->postJson(route('operations.directory.inline.organizations.store'), [
        'name' => 'Inline Warranty Co',
        'endpoints' => [['channel' => 'phone', 'value' => '555-123-4567']],
    ])->assertCreated()->assertJsonPath('type', 'organization')->assertJsonPath('kind', 'warranty')->json();

    $this->actingAs($this->advisor)->postJson(route('operations.directory.inline.people.store'), [
        'first_name' => 'Ada',
        'last_name' => 'Claims',
        'organization_id' => $org['id'],
    ])->assertCreated()->assertJsonPath('type', 'person')->assertJsonPath('organization_id', $org['id']);

    $this->actingAs($this->advisor)->postJson(route('operations.directory.inline.people.store'), [])->assertUnprocessable();
});

test('inline organization create surfaces existing matches instead of silently duplicating', function () {
    directoryOrganization('Exact Match Warranty', ['kind' => 'warranty']);

    $blocked = $this->actingAs($this->advisor)->postJson(route('operations.directory.inline.organizations.store'), [
        'name' => 'Exact Match Warranty',
        'kind' => 'warranty',
    ])->assertUnprocessable()->json();

    expect($blocked['matches'])->not->toBeEmpty()
        ->and($blocked['matches'][0]['name'])->toBe('Exact Match Warranty');

    $this->actingAs($this->advisor)->postJson(route('operations.directory.inline.organizations.store'), [
        'name' => 'Exact Match Warranty',
        'kind' => 'warranty',
        'confirm_duplicate' => true,
    ])->assertCreated();
});

test('membership attach and detach', function () {
    $organization = directoryOrganization();
    $person = directoryPerson();

    $this->actingAs($this->advisor)->post(route('operations.directory.memberships.store'), [
        'organization_id' => $organization->id,
        'person_id' => $person->id,
        'title' => 'Manager',
    ])->assertRedirect();

    $membership = DirectoryOrganizationMembership::query()->firstOrFail();
    expect($membership->title)->toBe('Manager');

    $this->actingAs($this->advisor)->delete(route('operations.directory.memberships.destroy', $membership))->assertRedirect();
    expect(DirectoryOrganizationMembership::query()->count())->toBe(0);
});

test('merging people re-points memberships, participants, warranty fields and endpoints, and audits the merge', function () {
    $acme = directoryOrganization();
    $other = directoryOrganization('Other Co', ['endpoints' => []]);

    $source = directoryPerson('Dan', 'Adjustor', [
        'tags' => ['dup'],
        'endpoints' => [
            ['channel' => 'phone', 'value' => '555-303-4040', 'is_primary' => true],
            ['channel' => 'phone', 'value' => '555-303-9999'],
            ['channel' => 'email', 'value' => 'dan@acme.test'],
        ],
    ]);
    $target = directoryPerson('Dana', 'Adjuster', [
        'tags' => ['keep'],
        'endpoints' => [['channel' => 'phone', 'value' => '(555) 303-4040', 'is_primary' => true]],
    ]);

    DirectoryOrganizationMembership::query()->create(['organization_id' => $acme->id, 'person_id' => $source->id, 'title' => 'Adjuster']);
    DirectoryOrganizationMembership::query()->create(['organization_id' => $other->id, 'person_id' => $source->id]);
    DirectoryOrganizationMembership::query()->create(['organization_id' => $acme->id, 'person_id' => $target->id]);

    $repairOrder = repairOrderForEstimateWorkspace();
    $repairOrder->forceFill(['warranty_adjuster_person_id' => $source->id])->save();
    RepairOrderParticipant::query()->create([
        'repair_order_id' => $repairOrder->id,
        'role' => RepairOrderParticipantRole::cases()[0]->value,
        'person_id' => $source->id,
    ]);

    $review = $this->actingAs($this->advisor)
        ->get(route('operations.directory.merge.review', ['subject' => 'person', 'source' => $source->id, 'target' => $target->id]))
        ->assertOk()->assertSee('Dan Adjustor')->assertSee('Dana Adjuster');

    // Both ids must be echoed back and the box ticked.
    $this->actingAs($this->advisor)->post(route('operations.directory.merge.store'), [
        'subject' => 'person', 'source_id' => $source->id, 'target_id' => $target->id,
        'confirm_source_id' => $source->id, 'confirm_target_id' => $target->id + 999,
    ])->assertSessionHasErrors(['confirm_target_id', 'confirmed']);
    expect($source->fresh()->merged_into_id)->toBeNull();

    $this->actingAs($this->advisor)->post(route('operations.directory.merge.store'), [
        'subject' => 'person', 'source_id' => $source->id, 'target_id' => $target->id,
        'confirm_source_id' => $source->id, 'confirm_target_id' => $target->id, 'confirmed' => '1',
    ])->assertRedirect(route('operations.directory.people.show', $target));

    $source->refresh();
    $target->refresh();

    expect($source->merged_into_id)->toBe($target->id)
        ->and($source->archived_at)->not->toBeNull()
        ->and($target->archived_at)->toBeNull()
        ->and($target->tags)->toBe(['keep', 'dup']);

    // Memberships: the duplicate acme row collapsed, the unique one moved, title carried over.
    expect(DirectoryOrganizationMembership::query()->where('person_id', $source->id)->count())->toBe(0)
        ->and(DirectoryOrganizationMembership::query()->where('person_id', $target->id)->count())->toBe(2)
        ->and(DirectoryOrganizationMembership::query()->where('person_id', $target->id)->where('organization_id', $acme->id)->value('title'))->toBe('Adjuster');

    expect($repairOrder->fresh()->warranty_adjuster_person_id)->toBe($target->id)
        ->and(RepairOrderParticipant::query()->where('person_id', $target->id)->count())->toBe(1);

    // Identical phone collapsed; the different phone and the email are kept, never auto-collapsed.
    $endpoints = DirectoryEndpoint::query()->where('owner_type', 'person')->where('owner_id', $target->id)->get();
    expect($endpoints)->toHaveCount(3)
        ->and($endpoints->where('is_primary', true)->pluck('channel.value')->sort()->values()->all())->toBe(['email', 'phone'])
        ->and(DirectoryEndpoint::query()->where('owner_id', $source->id)->where('owner_type', 'person')->count())->toBe(0);

    $event = DirectoryMergeEvent::query()->firstOrFail();
    expect($event->subject_type)->toBe('person')
        ->and($event->source_id)->toBe($source->id)
        ->and($event->target_id)->toBe($target->id)
        ->and($event->actor_user_id)->toBe($this->advisor->id)
        ->and($event->payload['moved']['memberships'])->toBe(2);
});

test('merge refuses the same record, an already merged record, and records linked to different customers', function () {
    $merge = app(MergeDirectoryRecords::class);
    $a = directoryPerson('A', 'One');
    $b = directoryPerson('B', 'Two');
    $c = directoryPerson('C', 'Three');

    expect(fn () => $merge->people($a, $a))->toThrow(DirectoryMergeException::class);

    $merge->people($a, $b);
    expect(fn () => $merge->people($a->fresh(), $c))->toThrow(DirectoryMergeException::class);

    $one = Customer::query()->create(['first_name' => 'One', 'last_name' => 'Cust', 'phone' => '555-111-0001']);
    $two = Customer::query()->create(['first_name' => 'Two', 'last_name' => 'Cust', 'phone' => '555-111-0002']);
    $d = directoryPerson('D', 'Four', ['linked_customer_id' => $one->id]);
    $e = directoryPerson('E', 'Five', ['linked_customer_id' => $two->id]);

    expect(fn () => $merge->people($d, $e))->toThrow(DirectoryMergeException::class)
        ->and($d->fresh()->merged_into_id)->toBeNull();
});

test('merging organizations moves people, participants, warranty organization and endpoints', function () {
    $source = directoryOrganization('Acme Warranty Dup', ['endpoints' => [['channel' => 'phone', 'value' => '555-010-5555']]]);
    $target = directoryOrganization('Acme Warranty');
    $person = directoryPerson('Member', 'One', ['organization_id' => $source->id]);

    $repairOrder = repairOrderForEstimateWorkspace();
    $repairOrder->forceFill(['warranty_organization_id' => $source->id])->save();

    app(MergeDirectoryRecords::class)->organizations($source, $target, $this->advisor);

    expect($repairOrder->fresh()->warranty_organization_id)->toBe($target->id)
        ->and($person->fresh()->organizations->pluck('id')->all())->toBe([$target->id])
        ->and($target->endpoints()->count())->toBe(3)
        ->and($source->fresh()->merged_into_id)->toBe($target->id);
});

test('linking a customer creates one directory person without altering the customer and is idempotent', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Rosa',
        'last_name' => 'Garcia',
        'phone' => '555-0100',
        'email' => 'rosa@example.test',
    ]);
    $before = $customer->fresh()->toArray();

    $ensure = app(EnsureCustomerDirectoryPerson::class);
    $person = $ensure->handle($customer);
    $again = $ensure->handle($customer);

    expect($again->id)->toBe($person->id)
        ->and($person->linked_customer_id)->toBe($customer->id)
        ->and($person->endpoints->pluck('channel.value')->sort()->values()->all())->toBe(['email', 'phone'])
        ->and(DirectoryPerson::query()->count())->toBe(1)
        ->and($customer->fresh()->toArray())->toBe($before);
});

test('contacts nav item links the directory in Records for staff with directory.manage', function () {
    $this->actingAs($this->advisor)->get(route('operations.directory.index'))
        ->assertOk()->assertSee('Contacts')->assertSee(route('operations.directory.index'), false);
});
