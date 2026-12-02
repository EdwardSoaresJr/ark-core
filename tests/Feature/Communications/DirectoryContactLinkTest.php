<?php

use App\Ark\Operations\Communications\CommunicationsHistoryQuery;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\Directory\Correspondence\UnambiguousDirectoryLookup;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
});

function linkPerson(string $first, string $last, array $endpoints): DirectoryPerson
{
    return app(UpsertDirectoryPerson::class)->handle(['first_name' => $first, 'last_name' => $last, 'endpoints' => $endpoints]);
}

function linkOrg(string $name, array $endpoints = []): DirectoryOrganization
{
    return app(UpsertDirectoryOrganization::class)->handle(['name' => $name, 'kind' => 'warranty', 'endpoints' => $endpoints]);
}

test('conversations reuse conversation_links and no directory specific link table exists', function () {
    expect(Schema::hasTable('conversation_directory_links'))->toBeFalse()
        ->and(Schema::hasTable('conversation_links'))->toBeTrue();
});

test('lookup suggests only when exactly one active directory record owns the endpoint', function () {
    $dana = linkPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '(719) 555-2000'], ['channel' => 'email', 'value' => 'Dana@Acme.test']]);
    $lookup = app(UnambiguousDirectoryLookup::class);

    expect($lookup->forPhone('719-555-2000')?->is($dana))->toBeTrue()
        ->and($lookup->forEmail(' dana@acme.TEST ')?->is($dana))->toBeTrue()
        ->and($lookup->forPhone('719-555-9999'))->toBeNull();

    $other = linkOrg('Acme Warranty', [['channel' => 'phone', 'value' => '719.555.2000']]);
    expect($lookup->forPhone('7195552000'))->toBeNull()
        ->and($lookup->candidatesForPhone('7195552000'))->toHaveCount(2);

    $other->forceFill(['archived_at' => now()])->save();
    expect($lookup->forPhone('7195552000')?->is($dana))->toBeTrue();

    $conversation = app(ConversationResolver::class)->forPhone('7195552000');
    expect($lookup->suggestionFor($conversation))->toMatchArray(['status' => 'unambiguous']);
});

test('staff link and unlink a person to a thread idempotently with audit and without touching the thread', function () {
    $person = linkPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195552000']]);
    $conversation = app(ConversationResolver::class)->forPhone('7195552000');

    $this->actingAs($this->advisor)
        ->post(route('operations.directory.contact-links.store', $conversation), ['type' => 'person', 'id' => $person->id])
        ->assertRedirect();
    $this->actingAs($this->advisor)
        ->postJson(route('operations.directory.contact-links.store', $conversation), ['type' => 'person', 'id' => $person->id])
        ->assertOk()->assertJsonPath('linked', false);

    expect(ConversationLink::query()->where('conversation_id', $conversation->id)->where('linkable_type', 'person')->count())->toBe(1)
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'directory_linked')->count())->toBe(1);

    $this->actingAs($this->advisor)
        ->delete(route('operations.directory.contact-links.destroy', [$conversation, 'person', $person->id]))
        ->assertRedirect();

    expect(ConversationLink::query()->where('linkable_type', 'person')->count())->toBe(0)
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'directory_unlinked')->count())->toBe(1)
        ->and(Conversation::query()->whereKey($conversation->id)->exists())->toBeTrue();

    $this->actingAs($this->advisor)
        ->deleteJson(route('operations.directory.contact-links.destroy', [$conversation, 'person', $person->id]))
        ->assertOk()->assertJsonPath('unlinked', false);
    expect(ConversationCollaborationEvent::query()->where('event_type', 'directory_unlinked')->count())->toBe(1);
});

test('linking requires directory access', function () {
    $person = linkPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195552000']]);
    $conversation = app(ConversationResolver::class)->forPhone('7195552000');

    $this->actingAs($this->tech)
        ->postJson(route('operations.directory.contact-links.store', $conversation), ['type' => 'person', 'id' => $person->id])
        ->assertForbidden();
});

test('unknown sender can become a directory contact linked to the thread, but never a duplicate', function () {
    $conversation = app(ConversationResolver::class)->forPhone('7195553000');

    $this->actingAs($this->advisor)
        ->postJson(route('operations.directory.contact-links.new-person', $conversation), ['first_name' => 'Sam', 'last_name' => 'Supplier'])
        ->assertCreated();

    $person = DirectoryPerson::query()->where('first_name', 'Sam')->firstOrFail();
    expect($person->endpoints->pluck('normalized_value')->all())->toContain(\App\Ark\Operations\PhoneNumber::normalize('7195553000'))
        ->and(app(DirectoryContactLinker::class)->linkedFor($conversation)->pluck('id')->all())->toBe([$person->id]);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.directory.contact-links.new-person', $conversation), ['first_name' => 'Sam Again'])
        ->assertUnprocessable();
    expect(DirectoryPerson::query()->count())->toBe(1);
});

test('historical claim links matching threads once, copies no messages, and skips shared endpoints', function () {
    $resolver = app(ConversationResolver::class);
    $phoneThread = $resolver->forPhone('7195554000');
    $emailThread = $resolver->forEmail('claims@peak.test');
    $sharedThread = $resolver->forPhone('7195555000');

    $person = linkPerson('Pat', 'Lee', [
        ['channel' => 'phone', 'value' => '7195554000'],
        ['channel' => 'email', 'value' => 'claims@peak.test'],
        ['channel' => 'phone', 'value' => '7195555000'],
    ]);
    linkPerson('Other', 'Person', [['channel' => 'phone', 'value' => '7195555000']]);

    $linker = app(DirectoryContactLinker::class);
    $messagesBefore = \Illuminate\Support\Facades\DB::table('conversation_messages')->count();

    expect($linker->claimHistorical($person, $this->advisor))->toBe(['linked' => 2, 'already_linked' => 0, 'skipped_ambiguous' => 1])
        ->and($linker->claimHistorical($person, $this->advisor))->toBe(['linked' => 0, 'already_linked' => 2, 'skipped_ambiguous' => 1]);

    expect(ConversationLink::query()->where('linkable_type', 'person')->pluck('conversation_id')->sort()->values()->all())
        ->toBe(collect([$phoneThread->id, $emailThread->id])->sort()->values()->all())
        ->and(ConversationLink::query()->where('conversation_id', $sharedThread->id)->where('linkable_type', 'person')->exists())->toBeFalse()
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'directory_linked')->count())->toBe(2)
        ->and(\Illuminate\Support\Facades\DB::table('conversation_messages')->count())->toBe($messagesBefore);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.directory.contact-links.claim-history', ['type' => 'person', 'id' => $person->id]))
        ->assertOk()->assertJsonPath('linked', 0);
});

test('organization correspondence aggregates linked threads and member contact threads without merging them', function () {
    $resolver = app(ConversationResolver::class);
    $organization = linkOrg('Peak Insurance');
    $adjuster = linkPerson('Pat', 'Lee', [['channel' => 'phone', 'value' => '7195556000']]);
    $organization->people()->attach($adjuster->id);

    $direct = $resolver->forEmail('claims@peak.test');
    $viaPerson = $resolver->forPhone('7195556000');
    $unrelated = $resolver->forPhone('7195557000');

    $linker = app(DirectoryContactLinker::class);
    $linker->link($direct, $organization, $this->advisor);
    $linker->link($viaPerson, $adjuster, $this->advisor);

    $threads = $linker->correspondenceFor($organization->fresh());
    expect($threads->pluck('conversation.id')->sort()->values()->all())->toBe(collect([$direct->id, $viaPerson->id])->sort()->values()->all())
        ->and($threads->firstWhere('conversation.id', $viaPerson->id)['via'])->toBe('Pat Lee')
        ->and($threads->firstWhere('conversation.id', $direct->id)['via'])->toBeNull();

    $page = $this->actingAs($this->advisor)->get(route('operations.directory.organizations.correspondence', $organization));
    $page->assertOk()
        ->assertSee('data-org-thread="'.$direct->id.'"', false)
        ->assertSee('data-org-thread="'.$viaPerson->id.'"', false)
        ->assertDontSee('data-org-thread="'.$unrelated->id.'"', false);

    $this->actingAs($this->tech)->get(route('operations.directory.organizations.correspondence', $organization))->assertForbidden();
});

test('history search finds linked threads by directory name and claim reference within permissions', function () {
    $resolver = app(ConversationResolver::class);
    $organization = linkOrg('Peak Insurance');
    $byName = $resolver->forEmail('claims@peak.test');
    app(DirectoryContactLinker::class)->link($byName, $organization, $this->advisor);

    $ro = repairOrderForCommunication(status: RepairOrderStatus::Estimate)->fresh();
    RepairOrderParticipant::query()->create([
        'repair_order_id' => $ro->id,
        'role' => RepairOrderParticipantRole::cases()[0]->value,
        'organization_id' => $organization->id,
        'claim_reference' => 'CLM-884422',
    ]);
    $byClaim = $resolver->forPhone('7195558000');
    app(\App\Ark\Operations\Conversations\ConversationLinker::class)->link($byClaim, $ro);

    $search = function (User $user, string $q): array {
        $request = Request::create('/app/communications/history', 'GET', ['q' => $q]);
        $request->setUserResolver(fn () => $user);

        return collect(app(CommunicationsHistoryQuery::class)->conversationMatches($request))->pluck('key')->sort()->values()->all();
    };

    expect($search($this->advisor, 'Peak Insurance'))->toBe(['conversation:'.$byName->id])
        ->and($search($this->advisor, 'CLM-884422'))->toBe(['conversation:'.$byClaim->id])
        ->and($search($this->advisor, '7195558000'))->toBe(['conversation:'.$byClaim->id])
        // Technicians hold neither directory.manage nor inbox access: no directory-derived results.
        ->and($search($this->tech, 'Peak Insurance'))->toBe([])
        ->and($search($this->tech, 'CLM-884422'))->toBe([]);
});

test('the link panel offers a suggestion, shows linked records, and unlink controls', function () {
    $person = linkPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195552000']]);
    $conversation = app(ConversationResolver::class)->forPhone('7195552000');
    $this->actingAs($this->advisor);

    $suggest = view('operations.directory.partials.contact-link-panel', ['conversationId' => $conversation->id])->render();
    expect($suggest)->toContain('data-directory-suggestion="unambiguous"')->toContain('Dana Adjuster')->not->toContain('Create contact from this');

    app(DirectoryContactLinker::class)->link($conversation, $person, $this->advisor);
    $linked = view('operations.directory.partials.contact-link-panel', ['conversationId' => $conversation->id])->render();
    expect($linked)->toContain('data-directory-linked="person:'.$person->id.'"')->toContain('Unlink')->not->toContain('data-directory-suggestion');

    $unknown = app(ConversationResolver::class)->forPhone('7195559000');
    $create = view('operations.directory.partials.contact-link-panel', ['conversationId' => $unknown->id])->render();
    expect($create)->toContain('Create contact from this phone');
});
