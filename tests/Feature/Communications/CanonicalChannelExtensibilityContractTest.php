<?php

/**
 * Stage 3 channel integration contracts (not full channel products).
 * A new channel must resolve identity, record an event, and advance the canonical
 * conversation without inventing a second Inbox identity, pagination, or ownership model.
 */

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('conversations', 'canonical_conversation_id')) {
        test()->markTestSkipped('Stage 1 schema required.');
    }
});

it('attaches inbound email to one unmatched email conversation without a second list identity', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $email = 'parts@supplier-channel-contract.test';

    $first = $resolver->forEmail($email);
    $recorder->record(
        $first,
        app(ConversationParticipantResolver::class)->customer($first, null, 'Supplier'),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'PO confirmation',
    );

    $second = $resolver->forEmail($email);
    $recorder->record(
        $second,
        app(ConversationParticipantResolver::class)->customer($second, null, 'Supplier'),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'Tracking update',
    );

    expect($second->id)->toBe($first->id)
        ->and(
            Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Email)
                ->where('contact_address', $email)
                ->whereNull('canonical_conversation_id')
                ->count()
        )->toBe(1)
        ->and($first->fresh()->last_communication_at)->not->toBeNull();
});

it('attaches Messenger events to one PSID conversation then associates a customer without splitting', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $psid = 'messenger-psid-contract-9001';

    $message = $recorder->recordInboundMessenger(
        $psid,
        'Need an appointment',
        'mid.contract.1',
        null,
        'Messenger Guest',
    );

    $thread = $resolver->forContactKey(ConversationContactSurface::Messenger, $psid);
    expect((int) $message->conversation_id)->toBe((int) $thread->id)
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Messenger);

    $customer = Customer::query()->create([
        'first_name' => 'Messenger',
        'last_name' => 'Linked',
        'email' => 'messenger-linked@example.test',
        'phone' => PhoneNumber::normalize('7195558801'),
        'messenger_psid' => $psid,
    ]);
    $hub = $resolver->forCustomer($customer);
    $thread->refresh();

    // Unambiguous Messenger claim redirects the PSID endpoint onto the customer hub.
    expect((int) ($thread->canonical_conversation_id ?? $thread->id))->toBe((int) $hub->id);

    $followUp = $recorder->recordInboundMessenger(
        $psid,
        'Still waiting',
        'mid.contract.2',
        $customer,
        $customer->name,
    );

    $authorityId = (int) (
        Conversation::query()->find($followUp->conversation_id)?->canonical_conversation_id
        ?? $followUp->conversation_id
    );

    expect($authorityId)->toBe((int) $hub->id)
        ->and(
            Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Messenger)
                ->where('contact_address', $psid)
                ->whereNull('canonical_conversation_id')
                ->count()
        )->toBe(0);
});

it('records authenticated portal messaging on the customer hub without a competing portal inbox', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $customer = Customer::query()->create([
        'first_name' => 'Portal',
        'last_name' => 'Customer',
        'email' => 'portal-customer@example.test',
        'phone' => PhoneNumber::normalize('7195558802'),
    ]);
    $hub = $resolver->forCustomer($customer);

    $message = $recorder->record(
        $hub,
        app(ConversationParticipantResolver::class)->customer($hub, $customer),
        OperationalCommunicationChannel::Website,
        OperationalCommunicationDirection::Inbound,
        'Portal: approve the estimate?',
        metadata: ['portal' => true, 'source' => 'customer_portal'],
    );

    expect((int) $message->conversation_id)->toBe((int) $hub->id)
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Website)
        ->and(
            Conversation::query()
                ->where('customer_id', $customer->id)
                ->whereNull('canonical_conversation_id')
                ->count()
        )->toBe(1)
        ->and($hub->fresh()->last_communication_at)->not->toBeNull();
});

it('lets an additional provider SMS reuse the same phone authority and activity clock', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $phone = PhoneNumber::normalize('7195558803');

    $thread = $resolver->forPhone($phone);
    $recorder->record(
        $thread,
        app(ConversationParticipantResolver::class)->customer($thread, null, 'Provider Guest'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'From existing provider',
        metadata: ['provider' => 'twilio', 'provider_message_sid' => 'SM-contract-1'],
    );

    $again = $resolver->forPhone($phone);
    $second = $recorder->record(
        $again,
        app(ConversationParticipantResolver::class)->customer($again, null, 'Provider Guest'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'From additional provider path',
        metadata: ['provider' => 'alternate_sms', 'provider_message_sid' => 'ALT-contract-2'],
    );

    expect($again->id)->toBe($thread->id)
        ->and((int) $second->conversation_id)->toBe((int) $thread->id)
        ->and(
            Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Phone)
                ->where('contact_address', $phone)
                ->whereNull('canonical_conversation_id')
                ->count()
        )->toBe(1);
});
