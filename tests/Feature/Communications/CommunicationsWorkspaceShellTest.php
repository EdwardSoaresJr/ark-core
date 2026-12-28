<?php

use App\Ark\Operations\Communications\CommunicationDevice;
use App\Ark\Operations\Communications\CommunicationDeviceProvider;
use App\Ark\Operations\Communications\CommunicationDeviceStatus;
use App\Ark\Operations\Communications\CommunicationsInbox;
use App\Ark\Operations\Communications\CommunicationsNeedsYou;
use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\InternalChannel;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\InternalChannelSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(InternalChannelSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
});

test('communications index redirects to attention workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.index'))
        ->assertRedirect(CommunicationsInbox::url());
});

test('advisor can open attention and internal workspace shells', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url())
        ->assertOk()
        ->assertSee('data-comms-workspace', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee('Needs attention', false)
        ->assertSee('Waiting', false)
        ->assertSee('Resolved', false)
        ->assertDontSee('Mark handled', false)
        ->assertDontSee('aria-label="Advisor filter"', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.internal'))
        ->assertOk()
        ->assertSee('General', false)
        ->assertSee('Management', false);
});

test('attention workspace thread renders inbound mms image attachments', function (): void {
    \Illuminate\Support\Facades\Http::fake();
    \Illuminate\Support\Facades\Storage::fake('local');
    config()->set('services.twilio.auth_token', 'test-token');
    config()->set('broadcasting.default', 'null');

    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    \App\Ark\Operations\Customers\Customer::query()->create([
        'first_name' => 'Photo',
        'last_name' => 'Customer',
        'phone' => '7196416535',
        'customer_type' => 'Retail',
    ]);

    signedTwilioPost(route('webhooks.communications.twilio.messaging.incoming'), [
        'MessageSid' => 'SMworkspacemms001',
        'From' => '+17196416535',
        'To' => '+17195559999',
        'Body' => '',
        'NumMedia' => '1',
        'MediaUrl0' => 'https://api.twilio.com/2010-04-01/Accounts/ACtest/Messages/MM123/Media/ME456',
        'MediaContentType0' => 'image/jpeg',
    ])->assertOk();

    $conversation = \App\Ark\Operations\Conversations\Conversation::query()->sole();
    $message = \App\Ark\Operations\Conversations\ConversationMessage::query()->sole();
    $attachment = \App\Ark\Operations\Conversations\ConversationMessageAttachment::query()->sole();

    // Core displays a stored attachment. Provider media retrieval stays with the hosted adapter.
    $storagePath = 'mms-inbound/workspace-photo.jpg';
    \Illuminate\Support\Facades\Storage::disk('local')->put($storagePath, 'image-bytes');
    $attachment->forceFill([
        'storage_path' => $storagePath,
        'provider_url' => null,
        'byte_size' => strlen('image-bytes'),
    ])->save();

    $attachmentUrl = route('operations.conversation-attachments.show', [
        'conversation' => $conversation,
        'message' => $message,
        'attachment' => $attachment,
    ]);

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url(['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee($attachmentUrl, false)
        ->assertSee('alt="Attachment"', false)
        ->assertDontSee('api.twilio.com', false)
        ->assertDontSee('Attachment unavailable', false);

    $this->actingAs($advisor)
        ->get($attachmentUrl)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
});

test('internal channel workspace shows read only thread shell', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $channel = InternalChannel::query()->where('slug', 'general')->firstOrFail();

    $this->actingAs($advisor)
        ->get(route('operations.communications.internal.channel', $channel))
        ->assertOk()
        ->assertSee('General', false)
        ->assertSee('Internal only', false);
});

test('technician can open internal workspace but not attention inbox', function (): void {
    $technician = User::factory()->create()->assignRole(ArkRole::Technician->value);

    $this->actingAs($technician)
        ->get(route('operations.communications.inbox'))
        ->assertForbidden();

    $this->actingAs($technician)
        ->get(CommunicationsNeedsYou::url())
        ->assertForbidden();

    $this->actingAs($technician)
        ->get(route('operations.communications.internal'))
        ->assertOk()
        ->assertSee('Internal channels', false);

    expect($technician->can(ArkCapability::CommunicationsInternalView->value))->toBeTrue()
        ->and($technician->can(ArkCapability::OperationsAccess->value))->toBeFalse();
});

test('legacy workboard redirects to attention workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.workboard'))
        ->assertRedirect(CommunicationsNeedsYou::url());
});

function commsTablerFakeHttp(): void
{
    Http::fake();
}

function commsTablerAdvisor(): User
{
    return User::factory()->create()->assignRole(ArkRole::Advisor->value);
}

function commsTablerAdmin(): User
{
    return User::factory()->create(['is_master_admin' => true])->assignRole(ArkRole::Admin->value);
}

function commsTablerConversation(): Conversation
{
    $customer = Customer::query()->create([
        'first_name' => 'Tabler',
        'last_name' => 'Inbox',
        'phone' => '7195553401',
        'email' => 'tabler.inbox@example.test',
    ]);

    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553401',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Customer,
        'posture_changed_at' => now()->subHour(),
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
    ]);

    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Outbound,
        'body' => 'Your estimate is ready.',
        'occurred_at' => now()->subHour(),
    ]);

    return $conversation->fresh();
}

/** The page's own markup: the shell's header islands sit outside <main>. */
function commsTablerMain(string $html): string
{
    expect(preg_match('/<main>(.*)<\/main>/s', $html, $match))->toBe(1);

    return $match[1];
}

/** Class attributes left once every .ark-legacy island is removed. */
function commsTablerClassesOutsideIslands(string $markup): string
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><div>'.$markup.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($document);
    foreach (iterator_to_array($xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' ark-legacy ')]")) as $island) {
        $island->parentNode?->removeChild($island);
    }

    $classes = [];
    foreach ($xpath->query('//*[@class]') as $node) {
        $classes[] = $node->getAttribute('class');
    }

    return implode("\n", $classes);
}

function commsTablerSection(string $html, string $from, string $to): string
{
    $start = strpos($html, $from);
    expect($start)->toBeInt();
    $end = strpos($html, $to, $start);
    expect($end)->toBeInt();

    return substr($html, $start, $end - $start);
}

test('the inbox renders in the Tabler shell with the split workspace and its hooks', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();
    commsTablerConversation();

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'waiting']))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('class="d-flex flex-column flex-fill ark-split"', false)
        ->assertSee('data-comms-workspace', false)
        ->assertSee('threadOpen: false', false)
        ->assertSee('id="ops-comms-workspace-live"', false)
        ->assertSee('data-fragment-url="', false)
        ->assertSee('data-poll-signature="', false)
        ->assertSee('id="ops-comms-workspace-list"', false)
        ->assertSee('id="ops-comms-workspace-list-body"', false)
        ->assertSee('id="ops-comms-workspace-thread"', false)
        ->assertSee('id="ops-comms-workspace-context"', false)
        ->assertSee('id="comms-workspace-thread-messages"', false)
        ->assertSee('data-comms-list-items', false)
        ->assertSee('data-comms-list-row', false)
        ->assertSee('data-comms-switch', false)
        ->assertSee('aria-label="Channel Filter"', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertDontSee('aria-label="Advisor filter"', false)
        ->assertSee('data-ops-global-search-open', false)
        ->assertSee(route('operations.communications.inbox', ['filter' => 'needs']), false)
        ->assertSee(route('operations.communications.calls'), false)
        ->assertSee(route('operations.communications.history'), false)
        ->getContent();

    $main = commsTablerMain($html);

    expect($main)->not->toContain('ark-legacy')
        ->and(commsTablerClassesOutsideIslands($main))->not->toMatch('/(^|\s)ops-/m');

    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $xpath = new DOMXPath($document);
    $live = $xpath->query('//*[@id="ops-comms-workspace-live"]')->item(0);
    $container = $live?->parentNode;

    expect($live)->not->toBeNull()
        ->and($container)->toBeInstanceOf(DOMElement::class)
        ->and($container->getAttribute('class'))->toContain('container-fluid')
        ->and($container->parentNode)->toBeInstanceOf(DOMElement::class)
        ->and($container->parentNode->getAttribute('class'))->toContain('page-body');

    $css = str_replace("\r\n", "\n", (string) file_get_contents(resource_path('css/tabler.css')));
    expect($css)->toContain(".ark-split.ark-comms-thread-open [data-comms-section-nav] {\n        display: none !important;\n    }")
        ->and($css)->toContain("@media (max-height: 640px) {\n    .ark-split [data-comms-composer],\n    .ark-split [data-comms-composer-idle] {\n        flex: 0 1 auto;\n        min-height: 7rem;\n        max-height: 42%;\n        overflow-y: auto;\n    }");
});

test('an open inbox thread keeps the composer, forms, and event bubble islands', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();
    $conversation = commsTablerConversation();

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'waiting',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('threadOpen: true', false)
        ->assertSee('data-comms-list-row', false)
        ->assertSee('aria-current="true"', false)
        ->assertSee('id="comms-thread-composer"', false)
        ->assertSee('role="tab"', false)
        ->assertSee('aria-controls="comms-composer-panel-internal"', false)
        ->assertSee('action="'.route('operations.communications.conversations.internal-note', $conversation).'"', false)
        ->assertSee('data-comms-context-toggle', false)
        ->assertSee('@click="contextOpen = ! contextOpen"', false)
        ->assertSee('Tabler Inbox', false)
        ->getContent();

    expect($html)->toMatch('/data-ark-conversation-composer|data-comms-sms-unavailable-input|data-comms-texting-unavailable/');

    $main = commsTablerMain($html);
    $islands = substr_count($main, 'ark-legacy');

    expect($islands)->toBe(0)
        ->and(commsTablerClassesOutsideIslands($main))->not->toMatch('/(^|\s)ops-/m')
        ->and($main)->toContain('data-comms-bubble=');
});

test('the workspace fragment returns Tabler list, thread, and context panels', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();
    $conversation = commsTablerConversation();

    $payload = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'filter' => 'waiting',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->json();

    expect($payload['list'] ?? '')->toContain('data-comms-list-items')
        ->and($payload['list'] ?? '')->toContain('data-comms-list-row')
        ->and($payload['thread'] ?? '')->toContain('data-comms-thread-card')
        ->and($payload['thread'] ?? '')->toContain('data-comms-thread-body')
        ->and($payload['thread'] ?? '')->toContain('data-comms-switch')
        ->and($payload['context'] ?? '')->toContain('data-comms-context-card')
        ->and(commsTablerClassesOutsideIslands($payload['list'] ?? ''))->not->toMatch('/(^|\s)ops-/m')
        ->and(commsTablerClassesOutsideIslands($payload['thread'] ?? ''))->not->toMatch('/(^|\s)ops-/m')
        ->and(commsTablerClassesOutsideIslands($payload['context'] ?? ''))->not->toMatch('/(^|\s)ops-/m');
});

test('history and internal render in the Tabler shell and keep the history filter fields', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.history'))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('ark-split', false)
        ->assertSee('id="ops-comms-workspace"', false)
        ->assertSee('data-comms-history-filters', false)
        ->assertSee('action="'.route('operations.communications.history').'"', false)
        ->getContent();

    $form = commsTablerSection($html, 'data-comms-history-filters', '</form>');
    preg_match_all('/name="([a-z_]+)"/', $form, $names);

    expect($names[1])->toBe(['q', 'from', 'to', 'media'])
        ->and(commsTablerMain($html))->not->toContain('ark-legacy');

    $internal = $this->actingAs($advisor)
        ->get(route('operations.communications.internal'))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('ark-split', false)
        ->getContent();

    expect(commsTablerMain($internal))->not->toContain('ark-legacy');
});

test('calls and voicemail renders in the Tabler shell with the same filters and player hooks', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAtablercalls01',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195553402',
        'to_number' => '+17195559999',
        'normalized_from' => '7195553402',
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinutes(30),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.calls'))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('id="ops-call-library"', false)
        ->assertSee('data-call-library', false)
        ->assertSee("document.querySelector('[data-call-library]')", false)
        ->assertSee('aria-label="Communications Sections"', false)
        ->assertSee('aria-current="page"', false)
        ->assertSee('Calls & VM', false)
        ->assertSee('data-call-row', false)
        ->getContent();

    $form = commsTablerSection($html, 'aria-label="Filter Calls"', '</form>');
    preg_match_all('/name="([a-z_]+)"/', $form, $names);

    expect($names[1])->toBe(['filter', 'handled', 'from', 'to', 'q'])
        ->and($html)->toContain('<form method="get" action="'.route('operations.communications.calls').'" role="search" aria-label="Filter Calls">')
        ->and(commsTablerMain($html))->not->toContain('ark-legacy')
        ->and(commsTablerClassesOutsideIslands(commsTablerMain($html)))->not->toMatch('/(^|\s)ops-/m');
});

test('stations and phones pages render in the Tabler shell with their forms', function (): void {
    commsTablerFakeHttp();
    $admin = commsTablerAdmin();
    ShopSettings::forgetCurrent();
    \Tests\Support\FakeStanclTenancy::enable();
    config()->set('voice-transport.sip_registrar', 'example.sip.twilio.com');

    $setup = $this->actingAs($admin)
        ->get(route('operations.shop.communications'))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('Stations &amp; Phones', false)
        ->assertSee('data-shop-comms-setup-steps', false)
        ->assertSee('action="'.route('operations.shop.workstations.store').'"', false)
        ->assertSee('name="location_label"', false)
        ->getContent();

    expect(commsTablerMain($setup))->not->toContain('ark-legacy')
        ->and(commsTablerClassesOutsideIslands(commsTablerMain($setup)))->not->toMatch('/(^|\s)ops-/m');

    $workstation = Workstation::query()->create([
        'name' => 'Front Counter',
        'location_label' => 'Front desk',
    ]);
    $device = CommunicationDevice::query()->create([
        'shop_settings_id' => ShopSettings::reloadCurrent()->id,
        'workstation_id' => $workstation->id,
        'name' => 'Front Counter phone',
        'assigned_user_id' => $admin->id,
        'provider' => CommunicationDeviceProvider::ShopPhone,
        'status' => CommunicationDeviceStatus::Connected,
        'capabilities' => ['voice'],
    ]);

    $deviceHtml = $this->actingAs($admin)
        ->get(route('operations.shop.devices.show', $device))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('id="first-contact"', false)
        ->assertSee('action="'.route('operations.shop.devices.destroy', $device).'"', false)
        ->assertSee('name="_method" value="DELETE"', false)
        ->getContent();

    expect(commsTablerMain($deviceHtml))->not->toContain('ark-legacy')
        ->and(commsTablerClassesOutsideIslands(commsTablerMain($deviceHtml)))->not->toMatch('/(^|\s)ops-/m');

    $personHtml = $this->actingAs($admin)
        ->get(route('operations.shop.people.show', $admin))
        ->assertOk()
        ->assertSee('navbar navbar-vertical', false)
        ->assertSee('action="'.route('operations.shop.devices.store').'"', false)
        ->assertSee('name="assigned_user_id" value="'.$admin->id.'"', false)
        ->assertSee('name="provider"', false)
        ->getContent();

    expect(commsTablerMain($personHtml))->not->toContain('ark-legacy');

    $this->actingAs($admin);
    $required = view('operations.shop.communications.setup-required', ['missing' => ['communication_device_models table']])->render();

    expect($required)->toContain('navbar navbar-vertical')
        ->and($required)->toContain('communication_device_models table')
        ->and(commsTablerMain($required))->not->toContain('ark-legacy');
});

test('the customer hub work and comms tabs render the shared communication components in Tabler', function (): void {
    commsTablerFakeHttp();
    $advisor = commsTablerAdvisor();
    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Hub Comms Tabler');
    $customer = $repairOrder->customer;

    $message = app(ConversationRecorder::class)->recordAdvisorLog(
        $repairOrder,
        $advisor,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Is my truck ready?',
    );

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAtablerhub01',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+17195551000',
        'to_number' => '+17195559999',
        'normalized_from' => '7195551000',
        'status' => CallSessionStatus::Completed,
        'customer_id' => $customer->id,
        'started_at' => now()->subMinutes(10),
    ]);

    $html = $this->actingAs($advisor)
        ->get(route('operations.customers.show', $customer))
        ->assertOk()
        ->getContent();

    $work = commsTablerSection($html, 'id="customer-work"', "x-show=\"tab === 'vehicles'\"");
    $comms = commsTablerSection($html, "x-show=\"tab === 'comms'\"", "x-show=\"tab === 'visits'\"");

    expect($work)->toContain('data-conversation-context')
        ->and($work)->toContain('id="open-repair-orders"')
        ->and($work)->toContain('Active Work')
        ->and(commsTablerClassesOutsideIslands($work))->not->toMatch('/(^|\s)ops-/m')
        ->and(substr_count($work, 'class="ark-legacy'))->toBe(substr_count($work, 'class="ark-legacy flex-shrink-0"') + substr_count($work, 'class="ark-legacy bg-white text-dark rounded mt-2"'));

    expect($comms)->not->toContain('ark-legacy')
        ->and($comms)->toContain('x-data="arkCustomerHubComms(')
        ->and($comms)->toContain('data-ark-conversation-composer')
        ->and($comms)->toContain('x-data="arkConversationQuickReply(')
        ->and($comms)->toContain('id="conversation-messages-relationship"')
        ->and($comms)->toContain('data-conversation-row')
        ->and($comms)->toContain('data-conversation-message-id="'.$message->id.'"')
        ->and($comms)->toContain('Is my truck ready?')
        ->and($comms)->toContain('badge bg-azure-lt">Call</span>')
        ->and(commsTablerClassesOutsideIslands($comms))->not->toMatch('/(^|\s)ops-/m');
});

test('caller lookup and the repair order communications tab use the Tabler conversation components', function (): void {
    commsTablerFakeHttp();
    $this->actingAs(actingAsLearnCurrentAdvisor());

    app(ConversationRecorder::class)->recordInboundSms(
        normalizedPhone: '7195553403',
        body: 'Can you look at my brakes?',
        providerMessageSid: 'SM_tabler_legacy_consumer',
    );

    $this->get(route('operations.caller-lookup', ['phone' => '719-555-3403']))
        ->assertOk()
        ->assertSee('data-conversation-context', false)
        ->assertSee('Can you look at my brakes?')
        ->assertDontSee('ops-index-results-head', false);

    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Legacy Rail Customer');

    $this->get(route('operations.repair-orders.workspace-tabs.show', ['repairOrder' => $repairOrder, 'tab' => 'comms']))
        ->assertOk()
        ->assertSee('id="communication-rail"', false)
        ->assertSee('data-ark-conversation-composer', false)
        ->assertDontSee('class="ark-legacy bg-white text-dark border rounded overflow-hidden" data-comms-composer', false);
});

function inboxUxMessage(Conversation $conversation, OperationalCommunicationChannel $channel, string $body, int $minutesAgo): void
{
    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
    ]);
    ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => $channel,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => $body,
        'occurred_at' => now()->subMinutes($minutesAgo),
    ]);
}

/**
 * @return array{sms: Conversation, email: Conversation}
 */
function inboxUxConversations(): array
{
    $work = app(ConversationWork::class);
    $sms = $work->ensureForPhone('7195553001');
    inboxUxMessage($sms, OperationalCommunicationChannel::Sms, 'Is my truck ready?', 5);
    $work->markNeedsAttention($sms);

    $email = app(ConversationResolver::class)->forEmail('pat.synthetic@example.test');
    inboxUxMessage($email, OperationalCommunicationChannel::Email, 'Question about my estimate', 3);
    $work->markNeedsAttention($email);

    return ['sms' => $sms->fresh(), 'email' => $email->fresh()];
}

test('the inbox has one Inbox heading, a compact channel filter, neutral counts and a channel label on each row', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    inboxUxConversations();

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee('<h2 class="page-title">Inbox</h2>', false)
        ->assertSee('aria-label="Channel Filter"', false)
        ->assertSee('data-comms-row-channel="sms"', false)
        ->assertSee('data-comms-row-channel="email"', false)
        ->assertSee('data-comms-list-total', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertDontSee('data-comms-row-urgent', false)
        ->assertDontSee('ops-comms-channel-strip', false)
        ->assertDontSee('aria-label="Advisor filter"', false)
        ->getContent();

    // Inside Needs attention each row's badge would only repeat the lane; red appears nowhere.
    expect($html)->not->toContain('badge bg-primary-lt">Needs attention</span>')
        ->and($html)->not->toMatch('/class="badge[^"]*\bbg-red\b/')
        ->and(substr_count($html, 'data-comms-channel-option='))->toBe(5)
        ->and(substr_count($html, 'data-ark-inbox-menu'))->toBe(1)
        ->and(substr_count($html, 'data-comms-channel-nav'))->toBe(1);
});

test('choosing a channel filters the list, keeps the lane and advisor filters, and survives a live refresh', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    inboxUxConversations();

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs', 'channel' => 'sms']))
        ->assertOk()
        ->assertSee('data-comms-channel-option="sms"', false)
        ->assertSee('data-comms-row-channel="sms"', false)
        ->assertDontSee('data-comms-row-channel="email"', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee(e(route('operations.communications.inbox', ['channel' => 'sms', 'filter' => 'waiting'])), false)
        ->assertSee('data-comms-owner-filter="mine"', false);

    $fragment = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', ['section' => 'inbox', 'filter' => 'needs', 'channel' => 'email']))
        ->assertOk()
        ->json();
    expect($fragment['list'])->toContain('data-comms-row-channel="email"')
        ->and($fragment['list'])->not->toContain('data-comms-row-channel="sms"')
        ->and($fragment['nav'])->toContain('data-comms-channel-nav');

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs', 'channel' => 'portal']))
        ->assertOk()
        ->assertSee('No conversations match your current filters.', false)
        ->assertSee('Show All Conversations', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs', 'channel' => 'not-a-channel']))
        ->assertOk()
        ->assertSee('data-comms-channel-option="all"', false)
        ->assertSee('data-comms-row-channel="email"', false)
        ->assertSee('data-comms-row-channel="sms"', false);
});

test('unread is counted apart from the total, and red is kept for an overdue follow-up', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    ['sms' => $sms, 'email' => $email] = inboxUxConversations();
    DB::table('conversation_reads')->insert([
        'conversation_id' => $email->id,
        'user_id' => $advisor->id,
        'read_through_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee('data-comms-list-total', false)
        ->assertSee('data-comms-list-unread', false)
        ->assertSee('1 Unread', false);

    app(ConversationWork::class)->followUp($sms, $advisor, now()->subHour());

    $html = $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('data-comms-row-urgent', false)
        ->assertSee('Follow-up overdue', false)
        ->getContent();

    expect(substr_count($html, 'data-comms-row-urgent'))->toBeGreaterThanOrEqual(1);
});

test('all inbox keeps resolved waiting needs and unmatched discoverable', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $needs = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557001',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinutes(3),
        'updated_at' => now()->subMinutes(3),
    ]);
    $waiting = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557002',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Customer,
        'posture_changed_at' => now()->subMinutes(2),
        'updated_at' => now()->subMinutes(2),
    ]);
    $resolved = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557003',
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);
    $unmatched = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557099',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
        'updated_at' => now(),
    ]);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        null,
        null,
        null,
        listFilter: 'all',
    );

    $keys = collect($all['list_items'])->pluck('key')->all();
    expect($keys)->toContain('conversation:'.$needs->id)
        ->and($keys)->toContain('conversation:'.$waiting->id)
        ->and($keys)->toContain('conversation:'.$resolved->id)
        ->and($keys)->toContain('conversation:'.$unmatched->id)
        ->and($all['list_filter'])->toBe('all')
        ->and($all['filter_counts']['all'])->toBeGreaterThanOrEqual(4);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('Inbox', false)
        ->assertSee('(719) 555-7003', false)
        ->assertSee('Filters', false)
        ->assertSee('All', false)
        ->assertSee('SMS', false)
        ->assertSee('Calls &amp; VM', false)
        ->assertSee('data-comms-compact-toolbar', false)
        ->assertSee('data-comms-folder-scroll', false)
        ->assertSee('data-comms-folder="archived"', false)
        ->assertSee('data-comms-folder="spam"', false)
        ->assertSee('Calls Library', false)
        ->assertSee('History', false);
});

test('empty inbox filter redirects to all not needs', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox'))
        ->assertRedirect(route('operations.communications.inbox', ['filter' => 'all']));
});

test('resolving keeps conversation in all inbox list membership', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557010',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'all',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'resolved')
        ->assertJsonPath('in_list', true);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
    );
    expect(collect($all['list_items'])->pluck('key'))->toContain('conversation:'.$conversation->id);
});

test('primary communications inbox helper opens all not needs', function (): void {
    expect(CommunicationsInbox::params())->toBe(['filter' => 'all'])
        ->and(CommunicationsNeedsYou::params())->toBe(['filter' => 'needs']);
});

test('staff communications page uses filters menu not prominent status lanes', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557201',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557202',
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now()->subDay(),
    ]);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee('All', false)
        ->assertDontSee('data-comms-status-filter', false)
        ->assertSee('(719) 555-7202', false)
        ->assertSee('need attention', false);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'needs']))
        ->assertOk()
        ->assertSee('Clear Filters / Show All', false)
        ->assertSee('data-comms-clear-filters', false)
        ->assertSee('(719) 555-7201', false)
        ->assertDontSee('(719) 555-7202', false);
});

test('resolving under needs filter keeps selection and marks out of filter', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557210',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'needs',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'resolved')
        ->assertJsonPath('in_list', false)
        ->assertJsonPath('leave', false);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $conversation->id,
        null,
        null,
        listFilter: 'needs',
    );

    expect($workspace['selected']['key'] ?? null)->toBe('conversation:'.$conversation->id)
        ->and($workspace['selected']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['show_in_all_url'] ?? null)->toContain('filter=all');
});

test('waiting and resolve remain visible after status transitions on all', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557220',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'wait',
            'filter' => 'all',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->fresh()->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('in_list', true);

    $conversation->refresh();

    $this->actingAs($advisor)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'all',
            'owner' => 'everyone',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('lane', 'resolved')
        ->assertJsonPath('in_list', true);

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $advisor,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
    );

    expect(collect($all['list_items'])->pluck('key'))->toContain('conversation:'.$conversation->id)
        ->and($all['selected']['out_of_filter'] ?? false)->toBeFalse();
});

test('empty filtered inbox explains filters and offers show all', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'resolved']))
        ->assertOk()
        ->assertSee('No conversations match your current filters.', false)
        ->assertSee('Show All Conversations', false)
        ->assertSee('data-comms-clear-filters', false);
});

test('inbox has no permanent assignment selector and shows ownership on rows', function (): void {
    $edward = User::factory()->create(['name' => 'Edward Soares'])->assignRole(ArkRole::Advisor->value);
    $molly = User::factory()->create(['name' => 'Molly Advisor'])->assignRole(ArkRole::Advisor->value);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557301',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Customer,
        'owned_by_user_id' => $edward->id,
        'posture_changed_at' => now(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557302',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $molly->id,
        'posture_changed_at' => now()->subMinute(),
    ]);
    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557303',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => null,
        'posture_changed_at' => now()->subMinutes(2),
    ]);

    $this->actingAs($edward)
        ->get(route('operations.communications.inbox', ['filter' => 'all']))
        ->assertOk()
        ->assertDontSee('aria-label="Advisor filter"', false)
        ->assertSee('data-comms-filters-menu', false)
        ->assertSee('All Assignments', false)
        ->assertSee('Assigned to Me', false)
        ->assertSee('Assigned to Edward Soares', false)
        ->assertSee('Assigned to Molly Advisor', false)
        ->assertSee('data-comms-row-assignment', false)
        ->assertSee('Unassigned', false);

    expect(CommunicationsInbox::params(['owner' => 'mine', 'channel' => 'sms']))
        ->toBe(['filter' => 'all']);
});

test('reassignment under mine filter keeps selection and offers show in all', function (): void {
    $edward = User::factory()->create(['name' => 'Edward Soares'])->assignRole(ArkRole::Advisor->value);
    $molly = User::factory()->create(['name' => 'Molly Advisor'])->assignRole(ArkRole::Advisor->value);
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557310',
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
        'owned_by_user_id' => $edward->id,
        'posture_changed_at' => now(),
    ]);

    $this->actingAs($edward)
        ->postJson(route('operations.communications.conversations.work', $conversation), [
            'action' => 'assign',
            'assign_to' => 'user',
            'user_id' => $molly->id,
            'filter' => 'all',
            'owner' => 'mine',
            'posture_changed_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
        ])
        ->assertOk()
        ->assertJsonPath('in_list', false)
        ->assertJsonPath('leave', false);

    $workspace = app(CommunicationsWorkspaceProjection::class)->inbox(
        $edward,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
        ownerFilter: 'mine',
    );

    expect($workspace['selected']['key'] ?? null)->toBe('conversation:'.$conversation->id)
        ->and($workspace['selected']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['out_of_filter'] ?? false)->toBeTrue()
        ->and($workspace['thread']['show_in_all_url'] ?? null)->toContain('filter=all');

    $all = app(CommunicationsWorkspaceProjection::class)->inbox(
        $edward,
        $conversation->id,
        null,
        null,
        listFilter: 'all',
        ownerFilter: 'everyone',
    );

    $row = collect($all['list_items'])->firstWhere('key', 'conversation:'.$conversation->id);

    expect($row)->not->toBeNull()
        ->and($row['assigned_label'] ?? null)->toBe('Assigned to Molly Advisor')
        ->and($all['selected']['out_of_filter'] ?? false)->toBeFalse();
});
