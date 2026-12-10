<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\MessengerCustomerResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Messaging\Messenger\MessengerContactAddress;
use App\Ark\Operations\Messaging\Messenger\MessengerResponseWindow;
use App\Ark\Operations\Messaging\NotConfiguredOutboundMessengerTransport;
use App\Ark\Operations\Messaging\OutboundMessengerTransport;
use App\Ark\Operations\Messaging\SendOutboundMessengerAction;
use App\Ark\Operations\PhoneNumber;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
});

test('messenger contact address encodes page and psid', function () {
    $address = MessengerContactAddress::fromParts('page-1', 'psid-9');
    expect($address?->encoded())->toBe('page-1:psid-9')
        ->and(MessengerContactAddress::parse('page-1:psid-9')?->psid)->toBe('psid-9')
        ->and(MessengerContactAddress::parse('legacy-psid', 'page-1')?->encoded())->toBe('page-1:legacy-psid')
        ->and(MessengerContactAddress::parse('legacy-psid'))->toBeNull();
});

test('core messenger transport stays unconfigured', function () {
    expect(app(OutboundMessengerTransport::class))->toBeInstanceOf(NotConfiguredOutboundMessengerTransport::class)
        ->and(app(OutboundMessengerTransport::class)->isConfigured())->toBeFalse();
});

test('messenger customer match requires page when stamped and never uses display name', function () {
    $page = '111222333';
    $psid = 'psid-match-1';
    Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'Person',
        'phone' => PhoneNumber::normalize('7195559001'),
        'messenger_psid' => $psid,
        'messenger_page_id' => '999888777',
    ]);
    $mine = Customer::query()->create([
        'first_name' => 'Shop',
        'last_name' => 'Customer',
        'phone' => PhoneNumber::normalize('7195559002'),
        'messenger_psid' => $psid,
        'messenger_page_id' => $page,
    ]);

    $resolver = app(MessengerCustomerResolver::class);
    expect($resolver->forPsid($psid, $page)?->is($mine))->toBeTrue()
        ->and($resolver->forPsid($psid, '999888777')?->messenger_page_id)->toBe('999888777')
        ->and($resolver->forPsid($psid, 'no-such-page'))->toBeNull();
});

test('inbound messenger with page id uses composite contact address', function () {
    $recorder = app(ConversationRecorder::class);
    $message = $recorder->recordInboundMessenger(
        'psid-compose-1',
        'Need brakes',
        'mid.compose.1',
        null,
        'Messenger Guest',
        null,
        'page-compose-1',
    );

    $thread = Conversation::query()->findOrFail($message->conversation_id);
    expect($thread->contact_surface)->toBe(ConversationContactSurface::Messenger)
        ->and($thread->contact_address)->toBe('page-compose-1:psid-compose-1')
        ->and($message->metadata['page_id'] ?? null)->toBe('page-compose-1');
});

test('response window opens only within 24 hours of inbound messenger', function () {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $window = app(MessengerResponseWindow::class);
    $thread = $resolver->forContactKey(ConversationContactSurface::Messenger, 'page-w:psid-w');

    expect($window->isOpen($thread))->toBeFalse();

    $recorder->record(
        $thread,
        app(ConversationParticipantResolver::class)->customer($thread, null, 'Guest'),
        OperationalCommunicationChannel::Messenger,
        OperationalCommunicationDirection::Inbound,
        'Hi',
        occurredAt: now()->subHours(2),
    );

    expect($window->isOpen($thread->fresh()))->toBeTrue();

    $this->travel(23)->hours();
    expect($window->isOpen($thread->fresh()))->toBeFalse();
});

test('outbound messenger refuses when transport is not configured', function () {
    $advisor = actingAsLearnCurrentAdvisor();
    $customer = Customer::query()->create([
        'first_name' => 'Meta',
        'last_name' => 'Guest',
        'phone' => PhoneNumber::normalize('7195559010'),
        'messenger_psid' => 'psid-out-1',
        'messenger_page_id' => 'page-out-1',
    ]);

    expect(fn () => app(SendOutboundMessengerAction::class)->execute(
        customer: $customer,
        actor: $advisor,
        body: 'Hello',
    ))->toThrow(RuntimeException::class, 'Messenger outbound is not configured.');
});
