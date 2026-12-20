<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Conversations\InboundConversationPayload;
use App\Ark\Operations\Messaging\InboundSmsConversationIngress;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);

    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_inbox', true);
    config()->set('services.ark_platform.communications_core_mirror', false);

    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);
});

test('inbound customer message opens Needs attention and outbound send does not close it', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Avairee Foote')->customer;
    $customer->forceFill(['phone' => '7195550101'])->save();
    $phone = PhoneNumber::normalize((string) $customer->phone);
    $work = app(ConversationWork::class);

    $conversation = $work->ensureForPhone($phone, $customer);
    $work->markNeedsAttention($conversation);
    $work->recordOutboundOwner($conversation->fresh(), $advisor);

    $conversation->refresh();

    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->owned_by_user_id)->toBe($advisor->id)
        ->and($work->lane($conversation))->toBe('needs');

    $work->followUp($conversation, $advisor, now()->addDay());
    expect($work->lane($conversation->fresh()))->toBe('waiting')
        ->and($conversation->fresh()->waiting_on)->toBe(ConversationWaitingOn::Customer);

    $conversation->forceFill(['follow_up_due_at' => now()->subHour()])->save();
    expect($work->lane($conversation->fresh()))->toBe('needs');

    $work->resolve($conversation->fresh(), $advisor);
    expect($work->lane($conversation->fresh()))->toBe('resolved')
        ->and($conversation->fresh()->status)->toBe(ConversationStatus::Resolved);
});

test('platform inbound without core mirror still marks the conversation Needs attention', function () {
    $customer = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Jack Richards')->customer;
    $customer->forceFill(['phone' => '7195550102'])->save();
    $phone = PhoneNumber::normalize((string) $customer->phone);

    $result = app(InboundSmsConversationIngress::class)->ingest(new InboundConversationPayload(
        contactSurface: ConversationContactSurface::Phone,
        contactKey: $phone,
        providerMessageId: 'SM-action-inbox-1',
        channel: OperationalCommunicationChannel::Sms,
        body: 'Is there an update?',
    ));

    expect($result['message'])->not->toBeNull()
        ->and($result['message']->body)->toBe('Is there an update?');

    $conversation = findConversationForPhone($phone);

    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and(app(ConversationWork::class)->lane($conversation))->toBe('needs');
});

test('action inbox classifies Core threads from durable conversation work', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Avairee Foote');
    $customer = $repairOrder->customer;
    $customer->forceFill(['phone' => '7195557700'])->save();
    $phone = PhoneNumber::normalize((string) $customer->phone);
    $work = app(ConversationWork::class);
    $conversation = $work->markNeedsAttention($work->ensureForPhone($phone, $customer));
    app(InboundSmsConversationIngress::class)->ingest(new InboundConversationPayload(
        contactSurface: ConversationContactSurface::Phone,
        contactKey: $phone,
        providerMessageId: 'SM-action-inbox-classify',
        channel: OperationalCommunicationChannel::Sms,
        body: 'Is there an update?',
    ));

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Needs attention')
        ->assertSee('Waiting')
        ->assertSee('Resolved')
        ->assertSee('Avairee Foote')
        ->assertSee('Is there an update?')
        ->assertSee('Assign')
        ->assertSee('Follow-up')
        ->assertSee('Resolve');

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'waiting']))
        ->assertOk()
        ->assertSee('No conversations match your current filters.', false)
        ->assertSee('Waiting');
});
test('owner H-08: staff send and internal note leave posture, explicit Waiting holds, and a customer reply reactivates', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Hana Posture')->customer;
    $customer->forceFill(['phone' => '7195558810'])->save();
    $phone = PhoneNumber::normalize((string) $customer->phone);
    $work = app(ConversationWork::class);
    $conversation = $work->ensureForPhone($phone, $customer);
    $work->markNeedsAttention($conversation);

    Http::fake([
        'https://cloud.test/api/v1/services/sms/messages/conversation' => Http::response([
            'ok' => true,
            'message_id' => 'plat-h08',
            'provider_message_id' => 'SMh08reply1',
            'status' => 'queued',
        ], 200),
    ]);
    bindFakeOutboundSms('SMh08reply1');
    $this->actingAs($advisor)
        ->postJson(route('operations.conversations.messages.store', $conversation), [
            'idempotency_key' => 'h08-staff-sms',
            'body' => 'We can look at it this afternoon.',
        ])
        ->assertOk();

    $conversation->refresh();
    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($work->lane($conversation))->toBe('needs');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.internal-note', $conversation), [
            'body' => 'Parts are on the shelf.',
            'section' => 'inbox',
        ])
        ->assertRedirect();

    $conversation->refresh();
    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($work->lane($conversation))->toBe('needs');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), [
            'action' => 'follow_up',
            'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'posture_changed_at' => $conversation->fresh()->posture_changed_at?->utc()->toIso8601String(),
        ])
        ->assertRedirect();

    $conversation->refresh();
    $waiting = $conversation->only(['status', 'waiting_on', 'follow_up_due_at', 'owned_by_user_id']);
    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($work->lane($conversation))->toBe('waiting');

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.internal-note', $conversation), [
            'body' => 'Still waiting on the customer.',
            'section' => 'inbox',
        ])
        ->assertRedirect();

    expect($conversation->fresh()->only(array_keys($waiting)))->toEqual($waiting);

    bindFakeOutboundSms('SMh08reply2');
    $this->actingAs($advisor)
        ->postJson(route('operations.conversations.messages.store', $conversation), [
            'idempotency_key' => 'h08-staff-sms-while-waiting',
            'body' => 'Just checking whether Thursday still works.',
        ])
        ->assertOk();

    $conversation->refresh();
    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($work->lane($conversation))->toBe('waiting');

    ShopSettings::current()->update([
        'telephony_inbound_number' => '7195559999',
    ]);
    config()->set('services.twilio.auth_token', 'test-token');
    signedTwilioPost(route('webhooks.communications.twilio.messaging.incoming'), [
        'MessageSid' => 'SMh08customer1',
        'From' => '+17195558810',
        'To' => '+17195559999',
        'Body' => 'Thursday morning works.',
        'NumMedia' => '0',
    ])->assertOk();

    $conversation->refresh();
    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Shop)
        ->and($conversation->status)->toBe(ConversationStatus::Open)
        ->and($conversation->follow_up_due_at)->toBeNull()
        ->and($work->lane($conversation))->toBe('needs');
});

test('follow-up moves a Core thread to Waiting', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Jack Richards')->customer;
    $customer->forceFill(['phone' => '7195558800'])->save();
    $phone = PhoneNumber::normalize((string) $customer->phone);
    $conversation = app(ConversationWork::class)->ensureForPhone($phone, $customer);

    $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), [
            'action' => 'follow_up',
            'due_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ])
        ->assertRedirect();

    $conversation = $conversation->fresh();

    expect($conversation->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($conversation->owned_by_user_id)->toBe($advisor->id)
        ->and($conversation->follow_up_due_at)->not->toBeNull()
        ->and(app(ConversationWork::class)->lane($conversation))->toBe('waiting');
});

test('resolving a platform thread stays on the queue being worked', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $customer = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Nora Queue')->customer;
    $customer->forceFill(['phone' => '7195558801'])->save();

    Http::fake([
        'https://cloud.test/api/v1/services/communications/conversations*' => Http::response([
            'ok' => true,
            'conversation' => [
                'public_id' => 'pc_nora',
                'contact_address' => '+17195558801',
                'core_customer_id' => null,
            ],
            'messages' => [],
        ], 200),
    ]);

    $phone = PhoneNumber::normalize((string) $customer->phone);
    $conversation = app(ConversationWork::class)->ensureForPhone($phone, $customer);

    $response = $this->actingAs($advisor)
        ->post(route('operations.communications.conversations.work', $conversation), [
            'action' => 'resolve',
            'filter' => 'needs',
        ]);

    $conversation = $conversation->fresh();

    $response
        ->assertRedirect(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertSessionHas('status', 'Conversation resolved.');

    expect($conversation->status)->toBe(ConversationStatus::Resolved)
        ->and(app(ConversationWork::class)->lane($conversation))->toBe('resolved');
});
