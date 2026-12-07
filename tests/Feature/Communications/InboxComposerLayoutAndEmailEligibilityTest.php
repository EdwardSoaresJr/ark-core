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
 * Long SMS history on a phone endpoint linked to a customer who also has email on file.
 *
 * @return array{customer: Customer, phone: Conversation}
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

    return compact('customer', 'phone');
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

test('customer with email on file gets an Email compose target from a phone-only thread', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 6);
    $this->actingAs($this->advisor);

    $method = (new ReflectionClass(CommunicationsWorkspaceProjection::class))->getMethod('conversationThread');
    $method->setAccessible(true);
    $payload = $method->invoke(
        app(CommunicationsWorkspaceProjection::class),
        (int) $fixture['phone']->id,
        'inbox',
    );

    $emailTargets = collect($payload['composer']['compose_targets'] ?? [])->where('channel', 'email');

    expect($payload)->not->toBeNull()
        ->and(collect($payload['composer']['compose_targets'])->pluck('channel')->all())->toContain('sms', 'email')
        ->and($emailTargets)->not->toBeEmpty()
        ->and($emailTargets->firstWhere('selected', true)['destination'] ?? null)
        ->toBe('mark.wilson.fixture@example.test')
        ->and($payload['composer']['email_conversation'])->toBeInstanceOf(Conversation::class)
        ->and($payload['composer']['email_conversation']->contact_surface)
        ->toBe(ConversationContactSurface::Customer);
});

test('Email composer tab is enabled on an SMS thread when a host provides emailReplyUrl for the customer hub', function (): void {
    $fixture = composerEligibilityFixture($this->advisor, 4);
    $hub = app(ConversationResolver::class)->forCustomer($fixture['customer']);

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
    // forCustomer claims/links the phone endpoint; do not create a duplicate link after.
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer, $phone);

    expect(collect($targets)->pluck('channel')->all())->toEqualCanonicalizing(['sms', 'email'])
        ->and(collect($targets)->firstWhere('channel', 'sms')['conversation_id'])->toBe($phone->id)
        ->and(collect($targets)->firstWhere('channel', 'email')['conversation_id'])->toBe($hub->id)
        ->and(collect($targets)->firstWhere('channel', 'email')['destination'])
        ->toBe('both.channels@example.test');
});
