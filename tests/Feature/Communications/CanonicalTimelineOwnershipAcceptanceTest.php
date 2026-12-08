<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationAddressReassignment;
use App\Ark\Operations\Conversations\ConversationChannelBinding;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationTimeline;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('call_sessions', 'conversation_id')
        || ! Schema::hasColumn('conversations', 'canonical_conversation_id')) {
        test()->markTestSkipped('Stage 1 schema required.');
    }
});

it('keeps original and new owners on separate timelines after phone reassignment', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $timeline = app(ConversationTimeline::class);
    $unified = app(UnifiedOperationalTimeline::class);
    $phone = PhoneNumber::normalize('7195556001');

    $customerA = Customer::query()->create([
        'first_name' => 'Orig',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'orig-owner@example.test',
    ]);
    $hubA = $resolver->forCustomer($customerA);
    $recorder->record(
        $hubA,
        app(ConversationParticipantResolver::class)->customer($hubA, $customerA),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'owned by A sms',
    );
    $callA = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-own-A',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinutes(5),
        'ended_at' => now()->subMinutes(4),
        'customer_id' => $customerA->id,
        'conversation_id' => $hubA->id,
    ]);

    DB::transaction(function () use ($customerA, $phone, $resolver): void {
        app(ConversationAddressReassignment::class)->customerPhoneChanged(
            $customerA,
            $phone,
            PhoneNumber::normalize('7195556999'),
        );
        $customerA->forceFill(['phone' => PhoneNumber::normalize('7195556999')])->save();
        $resolver->forCustomer($customerA->fresh());
    });

    $customerB = Customer::query()->create([
        'first_name' => 'Next',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'next-owner@example.test',
    ]);
    $hubB = $resolver->forCustomer($customerB);
    $recorder->record(
        $hubB,
        app(ConversationParticipantResolver::class)->customer($hubB, $customerB),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'owned by B sms',
    );
    $callB = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-own-B',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinute(),
        'ended_at' => now(),
        'customer_id' => $customerB->id,
        'conversation_id' => $hubB->id,
    ]);

    $bodiesA = $timeline->forConversation($hubA)->pluck('body')->all();
    $bodiesB = $timeline->forConversation($hubB)->pluck('body')->all();
    $eventsA = collect($unified->forConversationRelationship($hubA, 50)->all());
    $eventsB = collect($unified->forConversationRelationship($hubB, 50)->all());

    $callIdsA = $eventsA->map(fn ($event) => (int) ($event->metadata['call_session_id'] ?? 0))->filter()->values()->all();
    $callIdsB = $eventsB->map(fn ($event) => (int) ($event->metadata['call_session_id'] ?? 0))->filter()->values()->all();

    expect($bodiesA)->toContain('owned by A sms')
        ->and($bodiesA)->not->toContain('owned by B sms')
        ->and($bodiesB)->toContain('owned by B sms')
        ->and($bodiesB)->not->toContain('owned by A sms')
        ->and($callIdsA)->toContain($callA->id)
        ->and($callIdsA)->not->toContain($callB->id)
        ->and($callIdsB)->toContain($callB->id)
        ->and($callIdsB)->not->toContain($callA->id)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hubA->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeFalse()
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hubB->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeTrue();
});

it('does not attach foreign-owned phone calls to an unmatched authority timeline', function (): void {
    $phone = PhoneNumber::normalize('7195556002');
    $owner = Customer::query()->create([
        'first_name' => 'Keep',
        'last_name' => 'Calls',
        'phone' => $phone,
        'email' => 'keep-calls@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($owner);
    CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-foreign-owned',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subMinute(),
        'customer_id' => $owner->id,
        'conversation_id' => $hub->id,
    ]);

    // Release phone and open fresh unmatched thread.
    app(ConversationAddressReassignment::class)->customerPhoneChanged(
        $owner,
        $phone,
        PhoneNumber::normalize('7195556888'),
    );
    $owner->forceFill(['phone' => PhoneNumber::normalize('7195556888')])->save();

    $fresh = app(ConversationResolver::class)->forPhone($phone);
    $events = collect(app(UnifiedOperationalTimeline::class)->forConversationRelationship($fresh, 50)->all());
    $callSids = CallSession::query()->where('normalized_from', $phone)->pluck('provider_call_sid')->all();

    expect($fresh->id)->not->toBe($hub->id)
        ->and($callSids)->toContain('CA-foreign-owned');

    $freshCallIds = $events->map(fn ($e) => (int) ($e->metadata['call_session_id'] ?? 0))->filter()->values()->all();
    $foreignId = (int) CallSession::query()->where('provider_call_sid', 'CA-foreign-owned')->value('id');

    expect($freshCallIds)->not->toContain($foreignId);
});

it('keeps pre-migration customer-owned calls off a later unmatched phone thread', function (): void {
    $phone = PhoneNumber::normalize('7195556003');
    $owner = Customer::query()->create([
        'first_name' => 'Legacy',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'legacy-owner@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($owner);

    // Pre-migration shape: customer_id set, conversation_id null (no canonical association yet).
    $legacyCall = CallSession::query()->create([
        'provider' => TelephonyProviderType::Twilio,
        'provider_call_sid' => 'CA-pre-migration-customer-owned',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => $phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => PhoneNumber::normalize('7195550000'),
        'status' => CallSessionStatus::Completed,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subHour()->addMinutes(2),
        'customer_id' => $owner->id,
        'conversation_id' => null,
    ]);

    $ownedOnHub = app(\App\Ark\Operations\Telephony\CallSessionTimeline::class)->forAuthority(
        $hub,
        [(int) $hub->id],
        $phone,
        (int) $owner->id,
        20,
    );
    expect($ownedOnHub->pluck('id')->all())->toContain($legacyCall->id);

    // Phone moves to a new unmatched thread; historical customer ownership must still win.
    app(ConversationAddressReassignment::class)->customerPhoneChanged(
        $owner,
        $phone,
        PhoneNumber::normalize('7195556777'),
    );
    $owner->forceFill(['phone' => PhoneNumber::normalize('7195556777')])->save();

    $fresh = app(ConversationResolver::class)->forPhone($phone);
    $freshCalls = app(\App\Ark\Operations\Telephony\CallSessionTimeline::class)->forAuthority(
        $fresh,
        [(int) $fresh->id],
        $phone,
        null,
        20,
    );
    $freshEvents = collect(app(UnifiedOperationalTimeline::class)->forConversationRelationship($fresh, 50)->all());
    $freshCallIds = $freshEvents->map(fn ($e) => (int) ($e->metadata['call_session_id'] ?? 0))->filter()->values()->all();

    expect($fresh->id)->not->toBe($hub->id)
        ->and($freshCalls->pluck('id')->all())->not->toContain($legacyCall->id)
        ->and($freshCallIds)->not->toContain($legacyCall->id);

    // Older-history pagination on the fresh thread must also exclude the legacy row.
    $older = app(\App\Ark\Operations\Telephony\CallSessionTimeline::class)->forAuthority(
        $fresh,
        [(int) $fresh->id],
        $phone,
        null,
        20,
        now()->addMinute(),
    );
    expect($older->pluck('id')->all())->not->toContain($legacyCall->id);

    // Original customer relationship still sees the pre-migration call.
    $stillOwned = app(\App\Ark\Operations\Telephony\CallSessionTimeline::class)->forCustomer($owner, 20);
    expect($stillOwned->pluck('id')->all())->toContain($legacyCall->id);
});
