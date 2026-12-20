<?php

use App\Ark\Operations\Communications\CommunicationWorkboardProjection;
use App\Ark\Operations\Communications\CommunicationsNeedsYou;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Leads\LeadState;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config()->set('services.twilio.auth_token', 'test-token');
    config()->set('services.twilio.account_sid', 'ACtestaccount');
    config()->set('broadcasting.default', 'null');
});

function workboardInboundSms(string $sid, string $from, string $body): void
{
    signedTwilioPost(route('webhooks.communications.twilio.messaging.incoming'), [
        'MessageSid' => $sid,
        'From' => $from,
        'To' => '+17195559999',
        'Body' => $body,
        'NumMedia' => '0',
    ])->assertOk();
}

test('unknown sms lead appears on needs attention', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    workboardInboundSms('SMwbunknown01', '+13035551234', 'My AC is not cold.');

    $conversation = Conversation::query()->sole();
    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['new_opportunities'])->toBe(1)
        ->and($projection['new_opportunities'][0]['source'])->toBe('sms');

    $this->actingAs($advisor)
        ->get(route('operations.communications.workboard'))
        ->assertRedirect(CommunicationsNeedsYou::url());

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url(['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('My AC is not cold.', false)
        ->assertSee('SMS', false);
});

test('known customer inbound sms appears in needs shop not new opportunities', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Customer::query()->create([
        'first_name' => 'Jane',
        'last_name' => 'Driver',
        'phone' => '7195551234',
        'customer_type' => 'Retail',
    ]);

    workboardInboundSms('SMwbknown01', '+17195551234', 'Vehicle ready yet?');

    expect(Lead::query()->count())->toBe(0);

    $conversation = Conversation::query()->sole();

    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->status)->toBe(ConversationStatus::Open);

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['new_opportunities'])->toBe(0)
        ->and($projection['counts']['needs_shop'])->toBe(1)
        ->and($projection['needs_shop'][0]['headline'] ?? '')->toContain('Jane');

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url(['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('Vehicle ready yet?', false)
        ->assertSee('Jane', false);
});

test('unknown conversation without lead appears in needs shop safety net', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Lead::query()->create([
        'source' => LeadSource::Sms,
        'state' => LeadState::Lost,
        'concern' => 'Old concern',
        'contact_phone' => '3035559999',
    ]);

    workboardInboundSms('SMwbsafety01', '+13035559999', 'Can you look at my brakes?');

    Lead::query()->where('contact_phone', '3035559999')->where('state', LeadState::Received)->delete();

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['needs_shop'])->toBeGreaterThanOrEqual(1);

    $conversation = Conversation::query()->sole();

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url(['conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('Can you look at my brakes?', false);
});

test('outbound reply sets owner and keeps Needs attention', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Customer::query()->create([
        'first_name' => 'Ben',
        'last_name' => 'Customer',
        'phone' => '7195554321',
        'customer_type' => 'Retail',
    ]);

    workboardInboundSms('SMposturein01', '+17195554321', 'My AC is not cold.');

    $conversation = Conversation::query()->sole();

    bindFakeOutboundSms('SMpostureout01');
    Http::fake([
        'https://api.twilio.com/*' => Http::response([
            'sid' => 'SMpostureout01',
            'status' => 'queued',
        ], 201),
    ]);

    config()->set('services.twilio.auth_token', 'test-token');
    config()->set('services.twilio.account_sid', 'ACtest');

    ShopSettings::current()->update([
        'telephony_inbound_number' => '7195559999',
    ]);

    $this->actingAs($advisor)
        ->postJson(route('operations.conversations.messages.store', $conversation), [
            'idempotency_key' => 'test-send-31',
            'body' => 'Bring it by tomorrow morning.',
        ])
        ->assertOk();

    $conversation->refresh();

    expect($conversation->owned_by_user_id)->toBe($advisor->id)
        ->and($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop);

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['needs_shop'])->toBe(1)
        ->and($projection['counts']['waiting_customer'])->toBe(0);
});

test('resolve conversation moves thread to recently resolved', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Customer::query()->create([
        'first_name' => 'Molly',
        'last_name' => 'Driver',
        'phone' => '7195559876',
        'customer_type' => 'Retail',
    ]);

    workboardInboundSms('SMresolve01', '+17195559876', 'All set, thanks.');

    $conversation = Conversation::query()->sole();

    $this->actingAs($advisor)
        ->post(route('operations.conversations.resolve', $conversation))
        ->assertRedirect();

    $conversation->refresh();

    expect($conversation->status)->toBe(ConversationStatus::Resolved)
        ->and($conversation->resolved_at)->not->toBeNull();

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['needs_shop'])->toBe(0)
        ->and($projection['counts']['recently_resolved'])->toBe(1);

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'resolved', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('All set, thanks.', false);
});

test('inbound on resolved conversation reopens and needs shop', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Customer::query()->create([
        'first_name' => 'Reopen',
        'last_name' => 'Test',
        'phone' => '7195551111',
        'customer_type' => 'Retail',
    ]);

    workboardInboundSms('SMreopen01', '+17195551111', 'First message');

    $conversation = Conversation::query()->sole();

    $this->actingAs($advisor)
        ->post(route('operations.conversations.resolve', $conversation))
        ->assertRedirect();

    workboardInboundSms('SMreopen02', '+17195551111', 'Actually one more question');

    $conversation->refresh();

    expect($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->reopen_count)->toBe(1);
});

test('spam lead does not appear in new opportunities', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    Lead::query()->create([
        'source' => LeadSource::Website,
        'state' => LeadState::Spam,
        'concern' => 'Casino bonus',
        'contact_phone' => '7195550001',
        'spam_signals' => ['too_fast'],
    ]);

    Lead::query()->create([
        'source' => LeadSource::Sms,
        'state' => LeadState::Received,
        'concern' => 'Real brakes noise',
        'contact_phone' => '7195550002',
    ]);

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['new_opportunities'])->toBe(1)
        ->and(collect($projection['new_opportunities'])->pluck('concern')->all())->not->toContain('Casino bonus');

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url())
        ->assertOk()
        ->assertDontSee('Casino bonus', false);
});

test('advisor can open the communications workspace from the legacy workboard', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.workboard'))
        ->assertRedirect(CommunicationsNeedsYou::url());

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url())
        ->assertOk()
        ->assertSee('Communications', false);
});

test('unauthenticated user cannot access communications workboard', function (): void {
    $this->get(route('operations.communications.workboard'))
        ->assertRedirect(route('login'));
});

test('sms lead conversation includes intake access', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    workboardInboundSms('SMwblinks01', '+13035558888', 'Need an oil change quote');

    $lead = Lead::query()->sole();

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url(['conversation' => $lead->conversation_id]))
        ->assertOk()
        ->assertSee('Need an oil change quote', false)
        ->assertSee('Check In', false)
        ->assertSee(route('operations.intake.create'), false);
});

test('lead pressure open count agrees with workboard sms open leads', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    workboardInboundSms('SMwbcount01', '+13035557777', 'First SMS lead');
    workboardInboundSms('SMwbcount02', '+13035556666', 'Second SMS lead');

    $projection = app(CommunicationWorkboardProjection::class)->resolve($advisor);

    expect($projection['counts']['sms_open_leads'])->toBe(2)
        ->and($projection['counts']['lead_pressure_open'])->toBe(2)
        ->and($projection['counts']['new_opportunities'])->toBe(2);

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url())
        ->assertOk()
        ->assertSee('First SMS lead', false)
        ->assertSee('Second SMS lead', false);
});

test('communications workboard fragment returns lane html and signature', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    workboardInboundSms('SMwbfrag01', '+13035557777', 'Fragment refresh lead');

    $response = $this->actingAs($advisor)
        ->getJson(route('operations.communications.workboard.fragment'))
        ->assertOk();

    $response->assertJsonStructure([
        'counts' => ['calls_waiting', 'new_opportunities', 'needs_shop', 'waiting_customer', 'total_actionable'],
        'signature',
        'lanes' => ['calls', 'new', 'needs_shop', 'waiting_customer', 'recently_resolved'],
    ]);

    expect($response->json('counts.new_opportunities'))->toBeGreaterThan(0)
        ->and($response->json('lanes.new'))->toContain('Fragment refresh lead')
        ->and($response->json('lanes.new'))->toContain('ops-comms-lane-new');
});

test('legacy workboard redirect lands on the needs attention workspace', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.communications.workboard'))
        ->assertRedirect(CommunicationsNeedsYou::url());

    $this->actingAs($advisor)
        ->get(CommunicationsNeedsYou::url())
        ->assertOk()
        ->assertSee('Needs attention', false);
});

test('call queue api exposes nav pressure for live communications badge', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    workboardInboundSms('SMnavpressure1', '+13035558888', 'Nav badge SMS lead');

    $response = $this->actingAs($advisor)
        ->getJson(route('operations.telephony.call-queue'))
        ->assertOk();

    expect($response->json('nav_pressure_count'))->toBeGreaterThan(0)
        ->and($response->json('workboard_counts.new_opportunities'))->toBeGreaterThan(0);
});

test('operations layout exposes communications nav pressure hook', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);

    $this->actingAs($advisor)
        ->get(route('operations.repair-orders.index'))
        ->assertOk()
        ->assertSee('data-ops-comms-nav-link', false);
});
