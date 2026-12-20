<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceProjection;
use App\Ark\Operations\Communications\CommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\UnifiedCustomerConversationProjection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Platform\Communications\PlatformCommunicationsInboxProjection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create();
    $this->advisor->assignRole(ArkRole::Advisor->value);
});

/**
 * Established customer: phone endpoint + customer hub (lifecycle), optional long SMS history.
 *
 * @return array{customer: Customer, phone: Conversation, hub: Conversation}
 */
function composerEligibilityFixture(User $advisor, int $messageCount = 40): array
{
    $customer = Customer::query()->create([
        'first_name' => 'Mark',
        'last_name' => 'Wilson',
        'phone' => '7195551864',
        'email' => 'mark.wilson.fixture@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195551864',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    // Hub creation belongs to the customer lifecycle, not Inbox reads.
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    $participants = app(ConversationParticipantResolver::class);
    $recorder = app(ConversationRecorder::class);
    $customerParticipant = $participants->customer($phone, $customer);
    $advisorParticipant = $participants->advisor($phone, $advisor);

    for ($i = 0; $i < $messageCount; $i++) {
        $recorder->record(
            $phone,
            $i % 2 === 0 ? $customerParticipant : $advisorParticipant,
            OperationalCommunicationChannel::Sms,
            $i % 2 === 0
                ? OperationalCommunicationDirection::Inbound
                : OperationalCommunicationDirection::Outbound,
            'Fixture message '.$i.' — '.str_repeat('history ', 12),
            occurredAt: Carbon::parse('2026-11-01 10:00:00')->addMinutes($i),
        );
    }

    return compact('customer', 'phone', 'hub');
}

function invokeConversationThread(int $conversationId, string $section = 'inbox'): ?array
{
    $method = (new ReflectionClass(CommunicationsWorkspaceProjection::class))->getMethod('conversationThread');
    $method->setAccessible(true);

    return $method->invoke(
        app(CommunicationsWorkspaceProjection::class),
        $conversationId,
        $section,
    );
}

test('thread card pins the composer with a column flex layout so long histories cannot clip Send', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 48);
    $this->actingAs($this->advisor);

    $html = (string) $this->get(route('operations.communications.inbox', [
        'filter' => 'all',
        'conversation' => $fixture['phone']->id,
    ]))->assertOk()->getContent();

    expect($html)->toContain('data-comms-thread-card')
        ->and($html)->toContain('card chat d-flex flex-column flex-fill overflow-hidden')
        ->and($html)->toContain('data-comms-composer')
        ->and($html)->toContain('flex-shrink-0" data-comms-composer')
        ->and($html)->toContain('id="comms-thread-composer"')
        ->and($html)->toContain('ark-comms-thread-wrap');
});

test('customer with email on file gets an Email compose target from a phone thread when the hub already exists', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 6);
    $this->actingAs($this->advisor);

    $payload = invokeConversationThread((int) $fixture['phone']->id);
    $emailTargets = collect($payload['composer']['compose_targets'] ?? [])->where('channel', 'email');

    expect($payload)->not->toBeNull()
        ->and(collect($payload['composer']['compose_targets'])->pluck('channel')->all())->toContain('sms', 'email')
        ->and($emailTargets)->not->toBeEmpty()
        ->and($emailTargets->firstWhere('selected', true)['destination'] ?? null)
        ->toBe('mark.wilson.fixture@example.test')
        ->and($payload['composer']['email_conversation'])->toBeInstanceOf(Conversation::class)
        ->and($payload['composer']['email_conversation']->id)->toBe($fixture['hub']->id)
        ->and($payload['composer']['email_conversation']->contact_surface)
        ->toBe(ConversationContactSurface::Customer);
});

test('opening a conversation thread does not create customer hubs or conversation links', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Read',
        'last_name' => 'Only',
        'phone' => '7195553333',
        'email' => 'read.only@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553333',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    $beforeConversations = Conversation::query()->count();
    $beforeLinks = ConversationLink::query()->count();
    $beforeHubs = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Customer)
        ->count();

    $this->actingAs($this->advisor);
    invokeConversationThread((int) $phone->id);
    invokeConversationThread((int) $phone->id);

    expect(Conversation::query()->count())->toBe($beforeConversations)
        ->and(ConversationLink::query()->count())->toBe($beforeLinks)
        ->and(Conversation::query()->where('contact_surface', ConversationContactSurface::Customer)->count())
        ->toBe($beforeHubs);
});

test('customer hub without a dedicated phone row still mounts SMS textarea and Send (Brandon Workman case)', function (): void {
    // Production: hub-only conversation with phone on the customer record, RO in the header,
    // Needs filter mismatch — SMS tab enabled but Blade previously required Phone surface.
    $customer = Customer::query()->create([
        'first_name' => 'Brandon',
        'last_name' => 'Workman',
        'phone' => '7196664669',
        'email' => 'bworks719@example.test',
    ]);
    $hub = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $hub->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    $this->actingAs($this->advisor);

    $payload = invokeConversationThread((int) $hub->id);
    expect($payload)->not->toBeNull()
        ->and($payload['composer']['sms_conversation'])->toBeInstanceOf(Conversation::class)
        ->and($payload['composer']['sms_conversation']->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and($payload['composer']['sms_conversation']->acceptsSmsComposer())->toBeTrue();

    // Open under Waiting while the hub is shop-turn → out_of_filter banner (Brandon production).
    $html = (string) $this->get(route('operations.communications.inbox', [
        'filter' => 'waiting',
        'conversation' => $hub->id,
    ]))->assertOk()->getContent();

    // Before the fix, Phone-surface gating left the SMS tab empty (tabs only, no input/Send).
    expect($html)->toContain('data-comms-composer-tabs')
        ->and($html)->toContain('id="comms-thread-composer"')
        ->and($html)->toMatch('/id="comms-(thread-composer-body|sms-unavailable-body)"/')
        ->and($html)->toContain('>Send<')
        ->and($html)->toContain('data-comms-out-of-filter')
        ->and($html)->not->toContain('data-comms-composer-unavailable="This conversation is not by phone.');
});

test('Luke-equivalent dedicated phone endpoint keeps SMS composer mounted', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 3);
    $this->actingAs($this->advisor);

    $html = (string) $this->get(route('operations.communications.inbox', [
        'filter' => 'all',
        'conversation' => $fixture['phone']->id,
    ]))->assertOk()->getContent();

    expect($html)->toContain('id="comms-thread-composer"')
        ->and($html)->toMatch('/id="comms-(thread-composer-body|sms-unavailable-body)"/')
        ->and($html)->toContain('>Send<');
});

test('hub-only customer SMS send uses captured transport through the conversation message endpoint', function (): void {
    $transport = bindFakeOutboundSms('SMhubbrandon0001');
    $customer = Customer::query()->create([
        'first_name' => 'Brandon',
        'last_name' => 'Send',
        'phone' => '7196664669',
        'email' => 'brandon.send@example.test',
    ]);
    $hub = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $hub->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    expect($hub->acceptsSmsComposer())->toBeTrue();

    $this->actingAs($this->advisor)
        ->postJson(route('operations.conversations.messages.store', $hub), [
            'body' => 'Hub SMS from Brandon-equivalent fixture',
            'idempotency_key' => 'hub-brandon-send-1',
        ])
        ->assertOk()
        ->assertJsonPath('provider_message_sid', 'SMhubbrandon0001');

    expect($transport->sent)->toHaveCount(1)
        ->and($transport->sent[0]['to'])->toBe('7196664669')
        ->and($transport->sent[0]['body'])->toBe('Hub SMS from Brandon-equivalent fixture')
        ->and($hub->messages()->where('body', 'Hub SMS from Brandon-equivalent fixture')->exists())->toBeTrue();
});

test('inbox customer-route SMS send succeeds for a hub-only conversation (Dec 8 ownership false-negative)', function (): void {
    // Production Communications workspace posts to customers/{id}/conversation-messages with the
    // opened hub conversation_id. The customer-route controller used to require Phone surface and
    // returned "This conversation is not with this customer" for legitimate hub-only SMS.
    $transport = bindFakeOutboundSms('SMhubcustomerroute0001');
    $customer = Customer::query()->create([
        'first_name' => 'Edward',
        'last_name' => 'Owner',
        'phone' => '7195550108',
        'email' => 'edward.hub.send@example.test',
    ]);
    $hub = Conversation::query()->create([
        'customer_id' => $customer->id,
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $hub->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.customers.conversation-messages.store', $customer), [
            'idempotency_key' => 'test-send-34',
            'channel' => 'sms',
            'body' => 'Hub SMS via customer conversation-messages route',
            'conversation_id' => $hub->id,
        ])
        ->assertOk()
        ->assertJsonPath('provider_message_sid', 'SMhubcustomerroute0001');

    expect($transport->sent)->toHaveCount(1)
        ->and($transport->sent[0]['to'])->toBe('7195550108')
        ->and($hub->messages()->where('body', 'Hub SMS via customer conversation-messages route')->exists())->toBeTrue();
});

test('customer-route SMS send still refuses a foreign customer hub', function (): void {
    bindFakeOutboundSms('SMhubforeignrefuse0001');
    $owner = Customer::query()->create([
        'first_name' => 'Owner',
        'last_name' => 'Customer',
        'phone' => '7195550201',
        'email' => 'owner.hub@example.test',
    ]);
    $other = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'Customer',
        'phone' => '7195550202',
        'email' => 'other.hub@example.test',
    ]);
    $foreignHub = Conversation::query()->create([
        'customer_id' => $other->id,
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$other->id,
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $foreignHub->id,
        'linkable_type' => $other->getMorphClass(),
        'linkable_id' => $other->id,
    ]);

    $this->actingAs($this->advisor)
        ->postJson(route('operations.customers.conversation-messages.store', $owner), [
            'idempotency_key' => 'test-send-35',
            'channel' => 'sms',
            'body' => 'Must not send on foreign hub',
            'conversation_id' => $foreignHub->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'This conversation is not with this customer. Reload it and try again.');
});

test('resolved conversation still mounts eligible SMS composer controls', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 2);
    $fixture['phone']->forceFill([
        'status' => ConversationStatus::Resolved,
        'waiting_on' => \App\Ark\Operations\Conversations\ConversationWaitingOn::Customer,
        'resolved_at' => now(),
    ])->save();

    $this->actingAs($this->advisor);

    $html = (string) $this->get(route('operations.communications.inbox', [
        'filter' => 'resolved',
        'conversation' => $fixture['phone']->id,
    ]))->assertOk()->getContent();

    expect($html)->toContain('data-comms-composer')
        ->and($html)->toContain('id="comms-thread-composer"')
        ->and($html)->toMatch('/id="comms-(thread-composer-body|sms-unavailable-body)"/');
});

test('switching between hub-only and phone threads keeps composer landmarks on each response', function (): void {
    $luke = composerEligibilityFixture($this->advisor, 2);
    $brandon = Customer::query()->create([
        'first_name' => 'Brandon',
        'last_name' => 'Switch',
        'phone' => '7196664001',
        'email' => 'brandon.switch@example.test',
    ]);
    $hub = Conversation::query()->create([
        'customer_id' => $brandon->id,
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$brandon->id,
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $hub->id,
        'linkable_type' => $brandon->getMorphClass(),
        'linkable_id' => $brandon->id,
    ]);

    $this->actingAs($this->advisor);

    foreach ([$hub->id, $luke['phone']->id, $hub->id] as $conversationId) {
        $html = (string) $this->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $conversationId,
        ]))->assertOk()->getContent();

        expect($html)->toContain('data-comms-composer')
            ->and($html)->toContain('id="comms-thread-composer"')
            ->and($html)->toMatch('/id="comms-(thread-composer-body|sms-unavailable-body)"/');
    }
});

test('Email composer tab is enabled on an SMS thread when a host provides emailReplyUrl for the customer hub', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 4);
    $hub = $fixture['hub'];

    app()->instance(CommunicationsWorkspaceSignals::class, new class($hub->id) implements CommunicationsWorkspaceSignals
    {
        public function __construct(private int $hubId) {}

        public function deliveries(iterable $messages): array
        {
            return [];
        }

        public function contactPermission(Conversation $conversation, ?Customer $customer): ?array
        {
            return null;
        }

        public function messageNotes(iterable $messages): array
        {
            return [];
        }

        public function notices(): array
        {
            return [];
        }

        public function emailReplyUrl(Conversation $conversation): ?string
        {
            return (int) $conversation->id === $this->hubId
                ? 'https://host.test/email-replies/'.$conversation->id
                : null;
        }

        public function signature(?int $conversationId): string
        {
            return '';
        }

        public function liveEvents(): array
        {
            return [];
        }
    });

    $html = (string) $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $fixture['phone']->id,
        ]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-comms-email-composer')
        ->and($html)->toContain('action="https://host.test/email-replies/'.$hub->id.'"')
        ->and($html)->not->toContain('Email the customer from the Customer panel.')
        ->and($html)->not->toContain('data-comms-composer-unavailable="This conversation is by text');

    preg_match('/id="comms-composer-tab-email"[^>]*>/', $html, $emailTab);
    expect($emailTab[0] ?? '')->not->toBe('')
        ->and($emailTab[0])->not->toContain('disabled')
        ->and($emailTab[0])->not->toContain('data-comms-composer-unavailable');
});

test('customer without email keeps Email disabled with an explicit reason', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'No',
        'last_name' => 'Email',
        'phone' => '7195559999',
        'email' => null,
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $recorder->record(
        $hub,
        $participants->customer($hub, $customer),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Hello',
    );

    $html = (string) $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'all',
            'conversation' => $hub->id,
        ]))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('data-comms-composer-unavailable="No email address on file."')
        ->and($html)->not->toContain('data-comms-email-composer');
});

test('composeTargets exposes hub email when a dedicated phone endpoint already covers SMS', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Both',
        'last_name' => 'Channels',
        'phone' => '7195557777',
        'email' => 'both.channels@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195557777',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer, $phone);

    expect(collect($targets)->pluck('channel')->all())->toEqualCanonicalizing(['sms', 'email'])
        ->and(collect($targets)->firstWhere('channel', 'sms')['conversation_id'])->toBe($phone->id)
        ->and(collect($targets)->firstWhere('channel', 'email')['conversation_id'])->toBe($hub->id)
        ->and(collect($targets)->firstWhere('channel', 'email')['destination'])
        ->toBe('both.channels@example.test');
});

test('customer email identity excludes a linked historical email that is not the customer address', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Primary',
        'last_name' => 'Mail',
        'phone' => '7195554444',
        'email' => 'primary.mail@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195554444',
        'status' => ConversationStatus::Open,
    ]);
    $historical = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'old.mail@example.test',
        'status' => ConversationStatus::Open,
    ]);
    foreach ([$phone, $historical] as $endpoint) {
        ConversationLink::query()->create([
            'conversation_id' => $endpoint->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    $endpoints = app(UnifiedCustomerConversationProjection::class)->endpointsForCustomer($customer);
    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer, $phone);
    $email = collect($targets)->where('channel', 'email');

    // Email-surface rows must match the customer address (isWithCustomer); old.mail stays isolated.
    expect($endpoints->contains(fn (Conversation $c): bool => (int) $c->id === (int) $historical->id))->toBeFalse()
        ->and($email)->toHaveCount(1)
        ->and($email->first()['destination'])->toBe('primary.mail@example.test')
        ->and($email->first()['conversation_id'])->toBe($hub->id)
        ->and($email->first()['selected'])->toBeTrue();
});

test('ambiguous email destinations keep email_reply_url null in Core and Platform', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Ambiguous',
        'last_name' => 'Mail',
        'phone' => '7195555555',
        // No single primary email — two stamped email endpoints require an explicit choice.
        'email' => null,
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195555555',
        'status' => ConversationStatus::Open,
        'customer_id' => $customer->id,
    ]);
    $emailA = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'a.mail@example.test',
        'status' => ConversationStatus::Open,
        'customer_id' => $customer->id,
    ]);
    $emailB = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'b.mail@example.test',
        'status' => ConversationStatus::Open,
        'customer_id' => $customer->id,
    ]);
    foreach ([$phone, $emailA, $emailB] as $endpoint) {
        ConversationLink::query()->create([
            'conversation_id' => $endpoint->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }
    app(ConversationResolver::class)->forCustomer($customer);

    $payload = invokeConversationThread((int) $phone->id);
    expect($payload)->not->toBeNull()
        ->and($payload['composer'])->toHaveKey('email_reply_url')
        ->and($payload['composer']['email_reply_url'])->toBeNull()
        ->and($payload['composer']['email_conversation'])->toBeNull()
        ->and(collect($payload['composer']['compose_targets'])->where('channel', 'email'))
        ->toHaveCount(2)
        ->and(collect($payload['composer']['compose_targets'])->where('channel', 'email')
            ->every(fn (array $t): bool => ! empty($t['requires_selection'])))->toBeTrue();

    app()->instance(CommunicationsWorkspaceSignals::class, new class implements CommunicationsWorkspaceSignals
    {
        public function deliveries(iterable $messages): array
        {
            return [];
        }

        public function contactPermission(Conversation $conversation, ?Customer $customer): ?array
        {
            return null;
        }

        public function messageNotes(iterable $messages): array
        {
            return [];
        }

        public function notices(): array
        {
            return [];
        }

        public function emailReplyUrl(Conversation $conversation): ?string
        {
            return 'https://host.test/email-replies/'.$conversation->id;
        }

        public function signature(?int $conversationId): string
        {
            return '';
        }

        public function liveEvents(): array
        {
            return [];
        }
    });

    // Simulate Platform overwrite path against a Customer-surface opened thread with selection required.
    $hub = Conversation::query()
        ->where('customer_id', $customer->id)
        ->where('contact_surface', ConversationContactSurface::Customer)
        ->firstOrFail();
    $thread = [
        'events' => [],
        'identity' => [],
        'composer' => [
            'conversation' => $hub,
            'customer' => $customer,
            'compose_targets' => $payload['composer']['compose_targets'],
            'email_conversation' => null,
            'email_reply_url' => null,
            'sms_unavailable' => null,
        ],
    ];

    $method = new ReflectionMethod(PlatformCommunicationsInboxProjection::class, 'applyWorkspaceSignals');
    $method->setAccessible(true);
    [$out] = $method->invoke(
        app(PlatformCommunicationsInboxProjection::class),
        $thread,
        null,
    );

    expect($out['composer'])->toHaveKey('email_reply_url')
        ->and($out['composer']['email_reply_url'])->toBeNull();
});

test('shared phone between two customers does not attach the wrong email destination', function (): void {
    $a = Customer::query()->create([
        'first_name' => 'Ada',
        'last_name' => 'One',
        'phone' => '7195556666',
        'email' => 'ada.one@example.test',
    ]);
    $b = Customer::query()->create([
        'first_name' => 'Bea',
        'last_name' => 'Two',
        'phone' => '7195556666',
        'email' => 'bea.two@example.test',
    ]);
    $shared = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195556666',
        'status' => ConversationStatus::Open,
    ]);

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($a, $shared, collect([$shared]));

    expect(collect($targets)->where('channel', 'email'))->toBeEmpty()
        ->and(collect($targets)->pluck('channel')->all())->toBe(['sms']);
});
