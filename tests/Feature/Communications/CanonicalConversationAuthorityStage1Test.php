<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationChannelBinding;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('conversations', 'canonical_conversation_id')
        || ! Schema::hasTable('conversation_channel_bindings')
        || ! Schema::hasColumn('call_sessions', 'conversation_id')) {
        test()->markTestSkipped('Stage 1 canonical authority migration not applied in this database.');
    }
});

it('keeps unmatched sms call and mms on one phone conversation', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $phone = PhoneNumber::normalize('7195552001');

    $smsConversation = $resolver->forPhone($phone);
    $participant = $participants->customer($smsConversation, null, 'Caller');
    $recorder->record(
        $smsConversation,
        $participant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'hello',
    );

    $call = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-stage1-1',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinute(),
        'ended_at' => now(),
    ]);

    $mmsConversation = $resolver->forPhone($phone);
    $recorder->record(
        $mmsConversation,
        $participants->customer($mmsConversation, null, 'Caller'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'photo',
        metadata: ['mms' => true],
    );

    $call->refresh();

    expect($smsConversation->id)->toBe($mmsConversation->id)
        ->and((int) $call->conversation_id)->toBe((int) $smsConversation->id)
        ->and($smsConversation->fresh()->last_communication_at)->not->toBeNull()
        ->and(Conversation::query()->authorities()->where('contact_address', $phone)->count())->toBe(1);
});

it('associates unmatched phone history to a new customer via redirect without moving messages', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $phone = PhoneNumber::normalize('7195552002');

    $endpoint = $resolver->forPhone($phone);
    $recorder->record(
        $endpoint,
        $participants->customer($endpoint, null, 'Pat'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'before customer',
    );

    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'New',
        'phone' => $phone,
        'email' => 'pat-new@example.test',
    ]);

    $hub = $resolver->forCustomer($customer);
    $endpoint->refresh();

    expect($hub->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and((int) $endpoint->canonical_conversation_id)->toBe((int) $hub->id)
        ->and($endpoint->messages()->count())->toBe(1)
        ->and($hub->messages()->count())->toBe(0)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hub->id)
                ->where('channel_surface', ConversationContactSurface::Phone)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeTrue()
        ->and($resolver->forPhone($phone)->id)->toBe($hub->id)
        ->and(app(ConversationWork::class)->applyLane(Conversation::query(), 'all')->whereKey($endpoint->id)->exists())->toBeFalse();
});

it('does not let a reassigned phone inherit prior customer history', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $phone = PhoneNumber::normalize('7195552003');

    $customerA = Customer::query()->create([
        'first_name' => 'A',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'a-owner@example.test',
    ]);
    $hubA = $resolver->forCustomer($customerA);
    $recorder->record(
        $hubA,
        $participants->customer($hubA, $customerA),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'owned by A',
    );

    // Simulate phone change away from A.
    app(\App\Ark\Operations\Conversations\ConversationAddressReassignment::class)
        ->customerPhoneChanged($customerA, $phone, PhoneNumber::normalize('7195552999'));
    $customerA->forceFill(['phone' => PhoneNumber::normalize('7195552999')])->save();

    $customerB = Customer::query()->create([
        'first_name' => 'B',
        'last_name' => 'Next',
        'phone' => $phone,
        'email' => 'b-next@example.test',
    ]);
    $hubB = $resolver->forCustomer($customerB);

    expect($hubB->id)->not->toBe($hubA->id)
        ->and($resolver->forPhone($phone)->id)->toBe($hubB->id)
        ->and($hubA->fresh()->messages()->count())->toBe(1)
        ->and($hubB->messages()->count())->toBe(0)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hubA->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeFalse();
});

it('keeps warranty email threads without a customer record', function (): void {
    $conversation = app(ConversationResolver::class)->forEmail('warranty@supplier.example');

    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Email)
        ->and($conversation->customer_id)->toBeNull()
        ->and($conversation->isAuthority())->toBeTrue();
});

it('allows optional directory link without splitting conversation authority', function (): void {
    $resolver = app(ConversationResolver::class);
    $phone = PhoneNumber::normalize('7195552004');
    $conversation = $resolver->forPhone($phone);

    $person = app(UpsertDirectoryPerson::class)->handle([
        'first_name' => 'Dir',
        'last_name' => 'Person',
        'display_name' => 'Dir Person',
        'endpoints' => [
            ['channel' => 'phone', 'value' => $phone],
        ],
    ]);

    app(DirectoryContactLinker::class)->link($conversation, $person, User::factory()->create());

    expect($resolver->forPhone($phone)->id)->toBe($conversation->id)
        ->and($conversation->links()->count())->toBeGreaterThan(0);
});

it('refuses automatic claim for shared ambiguous phones', function (): void {
    $phone = PhoneNumber::normalize('7195552005');
    Customer::query()->create([
        'first_name' => 'One',
        'last_name' => 'Share',
        'phone' => $phone,
        'email' => 'one-share@example.test',
    ]);
    Customer::query()->create([
        'first_name' => 'Two',
        'last_name' => 'Share',
        'phone' => $phone,
        'email' => 'two-share@example.test',
    ]);

    $conversation = app(ConversationResolver::class)->forPhone($phone);

    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Phone)
        ->and($conversation->customer_id)->toBeNull();
});
