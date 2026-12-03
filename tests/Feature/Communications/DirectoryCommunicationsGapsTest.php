<?php

require_once __DIR__.'/../RepairOrders/Workspace/WorkspaceFixtures.php';

use App\Ark\Operations\Communications\CommunicationsHistoryQuery;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Illuminate\Http\Request;

// Inbound is recorded straight into the conversation tables. No SMS or email transport is used or mocked here,
// so nothing can be sent.

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $this->tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
});

function gapsPerson(string $first, string $last, array $endpoints): DirectoryPerson
{
    return app(UpsertDirectoryPerson::class)->handle(['first_name' => $first, 'last_name' => $last, 'endpoints' => $endpoints]);
}

function gapsOrg(string $name, array $endpoints = []): DirectoryOrganization
{
    return app(UpsertDirectoryOrganization::class)->handle(['name' => $name, 'kind' => 'warranty', 'endpoints' => $endpoints]);
}

function gapsInboundSms(string $phone, string $body = 'Hello from the other side'): Conversation
{
    $message = app(ConversationRecorder::class)->recordInboundSms(PhoneNumber::normalize($phone), $body, 'SM'.uniqid());

    return $message->conversation;
}

function gapsDirectoryLinks(Conversation $conversation): int
{
    return ConversationLink::query()->where('conversation_id', $conversation->id)->whereIn('linkable_type', ['person', 'organization'])->count();
}

test('inbound SMS auto-links the one directory person who owns the number, audited as auto, once', function () {
    $dana = gapsPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '(719) 555-2000']]);

    $conversation = gapsInboundSms('7195552000');
    gapsInboundSms('7195552000', 'Second message');

    expect(ConversationLink::query()->where('conversation_id', $conversation->id)->where('linkable_type', 'person')->pluck('linkable_id')->all())->toBe([$dana->id])
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'directory_linked')->count())->toBe(1)
        ->and(ConversationCollaborationEvent::query()->where('event_type', 'directory_linked')->first()->payload['via'] ?? null)->toBe('auto');
});

test('inbound SMS auto-links an organization that owns the number', function () {
    $org = gapsOrg('Acme Warranty', [['channel' => 'phone', 'value' => '719-555-2100']]);

    $conversation = gapsInboundSms('7195552100');

    expect(ConversationLink::query()->where('conversation_id', $conversation->id)->where('linkable_type', 'organization')->pluck('linkable_id')->all())->toBe([$org->id]);
});

test('inbound email threads auto-link only when the address is unambiguous', function () {
    $dana = gapsPerson('Dana', 'Adjuster', [['channel' => 'email', 'value' => 'Dana@Acme.test']]);
    $thread = app(ConversationResolver::class)->forEmail('dana@acme.test');
    $recorder = app(ConversationRecorder::class);
    $participant = app(ConversationParticipantResolver::class)->customer($thread, null, displayName: 'Dana');

    $recorder->record($thread, $participant, OperationalCommunicationChannel::Email, OperationalCommunicationDirection::Inbound, 'Claim approved.');
    expect(ConversationLink::query()->where('conversation_id', $thread->id)->where('linkable_type', 'person')->pluck('linkable_id')->all())->toBe([$dana->id]);

    gapsPerson('Other', 'Person', [['channel' => 'email', 'value' => 'shared@acme.test']]);
    gapsOrg('Acme Shared', [['channel' => 'email', 'value' => 'shared@acme.test']]);
    $shared = app(ConversationResolver::class)->forEmail('shared@acme.test');
    $sharedParticipant = app(ConversationParticipantResolver::class)->customer($shared, null, displayName: 'Shared');
    $recorder->record($shared, $sharedParticipant, OperationalCommunicationChannel::Email, OperationalCommunicationDirection::Inbound, 'Hi');

    expect(gapsDirectoryLinks($shared))->toBe(0);
});

test('inbound never auto-links an ambiguous number, an unknown number, an archived record, or an outbound message', function () {
    gapsPerson('Pat', 'Lee', [['channel' => 'phone', 'value' => '7195553000']]);
    gapsOrg('Peak Insurance', [['channel' => 'phone', 'value' => '7195553000']]);
    expect(gapsDirectoryLinks(gapsInboundSms('7195553000')))->toBe(0);

    expect(gapsDirectoryLinks(gapsInboundSms('7195553999')))->toBe(0);

    $archived = gapsPerson('Old', 'Contact', [['channel' => 'phone', 'value' => '7195554000']]);
    $archived->forceFill(['archived_at' => now()])->save();
    expect(gapsDirectoryLinks(gapsInboundSms('7195554000')))->toBe(0);

    gapsPerson('Sam', 'Supplier', [['channel' => 'phone', 'value' => '7195555000']]);
    $thread = app(ConversationResolver::class)->forPhone('7195555000');
    $participant = app(ConversationParticipantResolver::class)->customer($thread, null, displayName: 'Staff');
    app(ConversationRecorder::class)->record($thread, $participant, OperationalCommunicationChannel::Sms, OperationalCommunicationDirection::Outbound, 'We called.');
    expect(gapsDirectoryLinks($thread))->toBe(0);
});

test('a customer hub keeps its identity: inbound to a known customer is not auto-linked to a directory record', function () {
    $customer = \App\Ark\Operations\Customers\Customer::query()->create(['first_name' => 'Casey', 'last_name' => 'Hub', 'phone' => '7195556000']);
    gapsPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195556000']]);

    $message = app(ConversationRecorder::class)->recordInboundSms(PhoneNumber::normalize('7195556000'), 'Hi', 'SM'.uniqid(), $customer);

    expect($message->conversation->customer_id)->toBe($customer->id)
        ->and(gapsDirectoryLinks($message->conversation))->toBe(0);
});

test('inbox, history, and thread header show the linked directory name, then customer, then the endpoint', function () {
    gapsPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195557000']]);
    $named = gapsInboundSms('7195557000', 'Need the authorization number');
    $plain = gapsInboundSms('7195557999', 'Who is this');

    $inbox = $this->actingAs($this->advisor)->get(route('operations.communications.inbox', ['filter' => 'needs', 'conversation' => $named->id]))->assertOk()->getContent();
    expect($inbox)->toContain('Dana Adjuster')
        ->and($inbox)->toContain(PhoneNumber::display(PhoneNumber::normalize('7195557999')));

    $history = $this->actingAs($this->advisor)->get(route('operations.communications.history', ['q' => 'authorization number', 'conversation' => $named->id]))->assertOk()->getContent();
    expect($history)->toContain('Dana Adjuster');

    $items = collect(app(CommunicationsHistoryQuery::class)->conversationMatches(historySearch($this->advisor, '7195557')));
    expect($items->firstWhere('key', 'conversation:'.$named->id)['headline'])->toBe('Dana Adjuster')
        ->and($items->firstWhere('key', 'conversation:'.$named->id)['subtitle'])->toBe(PhoneNumber::display(PhoneNumber::normalize('7195557000')))
        ->and($items->firstWhere('key', 'conversation:'.$plain->id)['headline'])->toBe(PhoneNumber::display(PhoneNumber::normalize('7195557999')));
});

test('call list items in history take the directory name from the phone thread and batch the lookup', function () {
    gapsPerson('Dana', 'Adjuster', [['channel' => 'phone', 'value' => '7195557000']]);
    gapsInboundSms('7195557000');

    $sessions = collect(range(1, 3))->map(fn () => \App\Ark\Operations\Telephony\CallSession::query()->create([
        'provider' => \App\Ark\Operations\Telephony\TelephonyProviderType::Fake,
        'provider_call_sid' => 'CA'.uniqid(),
        'direction' => \App\Ark\Operations\Telephony\CallSessionDirection::Inbound,
        'status' => \App\Ark\Operations\Telephony\CallSessionStatus::Completed,
        'from_number' => '+17195557000',
        'to_number' => '+17195559999',
        'normalized_from' => PhoneNumber::normalize('7195557000'),
        'started_at' => now(),
    ]));

    \Illuminate\Support\Facades\DB::enableQueryLog();
    $items = app(CommunicationsHistoryQuery::class)->presentCallListItems($sessions);
    $nameQueries = collect(\Illuminate\Support\Facades\DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'conversation_links'))->count();
    \Illuminate\Support\Facades\DB::disableQueryLog();

    expect(collect($items)->pluck('headline')->unique()->all())->toBe(['Dana Adjuster'])
        ->and($nameQueries)->toBe(1);
});

function historySearch(User $user, string $q): Request
{
    $request = Request::create('/app/communications/history', 'GET', ['q' => $q]);
    $request->setUserResolver(fn () => $user);

    return $request;
}

test('history search matches organization, representative, claim, RO number, phone, email, and message body', function () {
    $org = gapsOrg('Peak Insurance', [['channel' => 'email', 'value' => 'claims@peak.test']]);
    $rep = gapsPerson('Pat', 'Representative', [['channel' => 'phone', 'value' => '7195558100']]);
    $resolver = app(ConversationResolver::class);
    $linker = app(\App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker::class);

    $orgThread = $resolver->forEmail('claims@peak.test');
    $linker->link($orgThread, $org, $this->advisor);
    $repThread = gapsInboundSms('7195558100', 'Please send the teardown photos');
    $bodyThread = gapsInboundSms('7195558200', 'The torque converter shudders at highway speed');

    $ro = workspaceRepairOrder();
    $ro->forceFill(['warranty_claim_reference' => 'WC-77120'])->save();
    $claimThread = $resolver->forPhone('7195558300');
    app(\App\Ark\Operations\Conversations\ConversationLinker::class)->link($claimThread, $ro->fresh());

    $search = fn (User $user, string $q): array => collect(app(CommunicationsHistoryQuery::class)->conversationMatches(historySearch($user, $q)))
        ->pluck('key')->sort()->values()->all();
    $key = fn (Conversation $conversation): string => 'conversation:'.$conversation->id;

    expect($search($this->advisor, 'Peak Insurance'))->toBe([$key($orgThread)])
        ->and($search($this->advisor, 'Pat Representative'))->toBe([$key($repThread)])
        ->and($search($this->advisor, 'WC-77120'))->toBe([$key($claimThread)])
        ->and($search($this->advisor, 'RO '.$ro->repair_order_id))->toContain($key($claimThread))
        ->and($search($this->advisor, '7195558100'))->toBe([$key($repThread)])
        ->and($search($this->advisor, 'claims@peak.test'))->toBe([$key($orgThread)])
        ->and($search($this->advisor, 'torque converter'))->toBe([$key($bodyThread)])
        // Message text is searchable, but only on threads the searcher may view.
        ->and($search($this->tech, 'torque converter'))->toBe([])
        ->and($search($this->tech, 'Peak Insurance'))->toBe([])
        ->and($search($this->tech, 'WC-77120'))->toBe([]);
});

test('RO header Message is a compose deep link that ties only the repair order to the thread', function () {
    $this->actingAs($this->advisor);
    $ro = workspaceRepairOrder();
    $acme = workspaceWarrantyOrg();
    $this->post(route('operations.repair-orders.warranty.update', $ro), ['action' => 'assign', 'organization_id' => $acme->id])->assertRedirect();

    $page = $this->get(route('operations.repair-orders.show', $ro))->assertOk()->getContent();
    expect($page)->toContain('data-ro-warranty-compose')
        ->toContain('action="'.route('operations.communications.compose').'"')
        ->toContain('name="repair_order_id" value="'.$ro->id.'"')
        ->toContain('value="claims@acme-warranty.test"')
        ->not->toContain('href="mailto:claims@acme-warranty.test"')
        ->toContain('data-ro-warranty-call')
        ->toContain('href="tel:')
        ->toContain('data-ro-warranty-log')
        ->toContain('data-ro-warranty-correspondence')
        ->not->toContain('data-ro-warranty-threads');

    $response = $this->post(route('operations.communications.compose'), ['email' => 'claims@acme-warranty.test', 'repair_order_id' => $ro->id]);
    $conversation = Conversation::query()->where('contact_address', 'claims@acme-warranty.test')->firstOrFail();
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('conversation='.$conversation->id)->toContain('compose=1')->toContain('repair_order='.$ro->id);

    expect(ConversationLink::query()->where('conversation_id', $conversation->id)->pluck('linkable_type')->all())->toBe([$ro->getMorphClass()]);
});

test('compose without repair order context links nothing, and a technician cannot attach a repair order', function () {
    $ro = workspaceRepairOrder();
    $this->actingAs($this->advisor)->post(route('operations.communications.compose'), ['email' => 'solo@acme.test'])->assertRedirect();
    $solo = Conversation::query()->where('contact_address', 'solo@acme.test')->firstOrFail();
    expect(ConversationLink::query()->where('conversation_id', $solo->id)->count())->toBe(0);

    $this->actingAs($this->tech)->post(route('operations.communications.compose'), ['email' => 'tech@acme.test', 'repair_order_id' => $ro->id])->assertForbidden();
});

test('warranty threads link to a repair order only by explicit staff action, one repair order at a time', function () {
    $acme = gapsOrg('Acme Warranty', [['channel' => 'email', 'value' => 'claims@acme.test']]);
    $thread = gapsInboundSms('7195559100');
    $emailThread = app(ConversationResolver::class)->forEmail('claims@acme.test');
    $linker = app(\App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker::class);
    $linker->link($emailThread, $acme, $this->advisor);

    $first = workspaceRepairOrder();
    $second = workspaceRepairOrder();
    $first->forceFill(['warranty_organization_id' => $acme->id])->save();
    $second->forceFill(['warranty_organization_id' => $acme->id])->save();

    // Warranty on the RO and an org link alone never attach the thread to the RO.
    expect(ConversationLink::query()->where('conversation_id', $emailThread->id)->where('linkable_type', $first->getMorphClass())->exists())->toBeFalse();

    $this->actingAs($this->advisor)
        ->post(route('operations.directory.contact-links.repair-order.store', $emailThread), ['repair_order_id' => $first->id])
        ->assertRedirect();

    $page = fn (RepairOrder $ro, bool $only = false) => $this->actingAs($this->advisor)
        ->get(route('operations.directory.organizations.correspondence', ['organization' => $acme, 'repair_order' => $ro->id] + ($only ? ['only' => 1] : [])))
        ->assertOk();

    $page($first)->assertSee('data-org-thread-ro-linked', false)->assertSee('Unlink from RO '.$first->repair_order_id);
    // The second repair order with the same company stays separate: the thread is not linked to it.
    $page($second)->assertDontSee('data-org-thread-ro-linked', false)->assertSee('Link to RO '.$second->repair_order_id);
    $page($second, only: true)->assertDontSee('data-org-thread="'.$emailThread->id.'"', false);
    // Only the repair order is linked: no customer or vehicle comes with it.
    expect(ConversationLink::query()->where('conversation_id', $emailThread->id)->whereNotIn('linkable_type', ['organization', $first->getMorphClass()])->count())->toBe(0);

    $this->actingAs($this->advisor)
        ->delete(route('operations.directory.contact-links.repair-order.destroy', [$emailThread, $first]))
        ->assertRedirect();
    expect(ConversationLink::query()->where('conversation_id', $emailThread->id)->where('linkable_type', $first->getMorphClass())->exists())->toBeFalse();

    $this->actingAs($this->tech)
        ->post(route('operations.directory.contact-links.repair-order.store', $emailThread), ['repair_order_id' => $first->id])
        ->assertForbidden();
});

test('organization and person correspondence pages log activity with organization, person, and repair order context', function () {
    $this->actingAs($this->advisor);
    $ro = workspaceRepairOrder();
    $acme = workspaceWarrantyOrg();
    $adjuster = workspaceAdjuster($acme);
    $this->post(route('operations.repair-orders.warranty.update', $ro), ['action' => 'assign', 'organization_id' => $acme->id])->assertRedirect();
    $this->post(route('operations.repair-orders.warranty.update', $ro), ['action' => 'update', 'adjuster_person_id' => $adjuster->id])->assertRedirect();

    $this->get(route('operations.directory.organizations.correspondence', $acme))->assertOk()->assertSee('data-directory-log-activity', false);
    $this->get(route('operations.directory.people.correspondence', $adjuster))->assertOk()->assertSee('data-directory-log-activity', false)->assertSee('data-person-correspondence', false);
    $this->get(route('operations.directory.people.show', $adjuster))->assertOk()->assertSee(route('operations.directory.people.correspondence', $adjuster), false);

    $this->post(route('operations.directory.log-activity'), [
        'repair_order_id' => $ro->id,
        'organization_id' => $acme->id,
        'person_id' => $adjuster->id,
        'channel' => 'phone',
        'direction' => 'outbound',
        'summary' => 'Adjuster confirmed the authorization number.',
    ])->assertRedirect();

    $metadata = json_decode(\Illuminate\Support\Facades\DB::table('conversation_messages')->where('body', 'like', '%authorization number%')->sole()->metadata, true);
    expect($metadata)->toMatchArray(['repair_order_id' => $ro->id, 'organization_id' => $acme->id, 'person_id' => $adjuster->id]);

    $this->post(route('operations.directory.log-activity'), ['repair_order_id' => $ro->id, 'channel' => 'phone', 'direction' => 'outbound', 'summary' => 'No contact'])
        ->assertSessionHasErrors();

    $this->actingAs($this->tech)->post(route('operations.directory.log-activity'), [
        'repair_order_id' => $ro->id, 'organization_id' => $acme->id, 'channel' => 'phone', 'direction' => 'outbound', 'summary' => 'x',
    ])->assertForbidden();
});

test('the RO log activity modal stores organization, person, and repair order from the chosen participant', function () {
    $this->actingAs($this->advisor);
    $ro = workspaceRepairOrder();
    $acme = workspaceWarrantyOrg();
    $adjuster = workspaceAdjuster($acme);
    $this->post(route('operations.repair-orders.warranty.update', $ro), ['action' => 'assign', 'organization_id' => $acme->id])->assertRedirect();
    $this->post(route('operations.repair-orders.warranty.update', $ro), ['action' => 'update', 'adjuster_person_id' => $adjuster->id])->assertRedirect();
    $participant = RepairOrderParticipant::query()->where('repair_order_id', $ro->id)->where('role', 'adjuster')->sole();

    $this->post(route('operations.repair-orders.communications.store', $ro), [
        'communication_type' => 'advisor_note', 'channel' => 'phone', 'direction' => 'outbound',
        'summary' => 'Modal log with adjuster', 'participant_id' => $participant->id,
    ])->assertRedirect();

    $metadata = json_decode(\Illuminate\Support\Facades\DB::table('conversation_messages')->where('body', 'like', '%Modal log with adjuster%')->sole()->metadata, true);
    expect($metadata)->toMatchArray(['repair_order_id' => $ro->id, 'person_id' => $adjuster->id, 'organization_id' => $acme->id]);
});
