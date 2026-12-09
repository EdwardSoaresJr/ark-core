<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\BackfillConversationActivityClocks;
use App\Ark\Operations\Conversations\ConversationCommunicationActivity;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config([
        'ark-communications.canonical_authority' => true,
        'ark-communications.canonical_authority_tenants' => [],
    ]);
});

it('dry-run reports stamps without writing and apply is idempotent', function (): void {
    $phone = PhoneNumber::normalize('7195558801');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    $participant = app(ConversationParticipantResolver::class)->customer($conversation, null, 'Clock');
    app(ConversationRecorder::class)->record(
        $conversation,
        $participant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'hello clock',
        occurredAt: now()->subDay(),
    );

    DB::table('conversations')->where('id', $conversation->id)->update(['last_communication_at' => null]);
    expect($conversation->fresh()->last_communication_at)->toBeNull();

    $dry = app(BackfillConversationActivityClocks::class)->run(dryRun: true);
    expect($dry['would_stamp'])->toBeGreaterThan(0)
        ->and($conversation->fresh()->last_communication_at)->toBeNull();

    $applied = app(BackfillConversationActivityClocks::class)->run(dryRun: false);
    expect($applied['stamped'])->toBeGreaterThan(0)
        ->and($conversation->fresh()->last_communication_at)->not->toBeNull();

    $again = app(BackfillConversationActivityClocks::class)->run(dryRun: false);
    expect($again['stamped'])->toBe(0)
        ->and($again['unchanged'] + $again['skipped_newer_present'] + $again['already_stamped'])->toBeGreaterThan(0);
});

it('does not invent activity for empty identities and never moves a newer clock backwards', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Empty',
        'last_name' => 'Clock',
        'phone' => '7195558802',
        'email' => 'empty-clock@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    expect(app(ConversationCommunicationActivity::class)->latestLegitimateAt($hub))->toBeNull();

    $phone = PhoneNumber::normalize('7195558803');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    $live = now()->subMinutes(2);
    DB::table('conversations')->where('id', $conversation->id)->update([
        'last_communication_at' => $live,
    ]);

    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CA-clock-old-'.uniqid(),
        'direction' => CallSessionDirection::Inbound,
        'status' => CallSessionStatus::Completed,
        'from_number' => '+1'.$phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => '7195550000',
        'started_at' => now()->subDays(30),
        'conversation_id' => $conversation->id,
    ]);

    $before = $conversation->fresh()->last_communication_at;
    app(BackfillConversationActivityClocks::class)->run(dryRun: false);
    expect($conversation->fresh()->last_communication_at?->equalTo($before))->toBeTrue();
});

it('includes bound call activity in the calculated clock', function (): void {
    $phone = PhoneNumber::normalize('7195558804');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    DB::table('conversations')->where('id', $conversation->id)->update(['last_communication_at' => null]);

    $started = Carbon::parse('2026-01-15 12:00:00');
    CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CA-clock-call-'.uniqid(),
        'direction' => CallSessionDirection::Inbound,
        'status' => CallSessionStatus::Completed,
        'from_number' => '+1'.$phone,
        'to_number' => '+17195550000',
        'normalized_from' => $phone,
        'normalized_to' => '7195550000',
        'started_at' => $started,
        'conversation_id' => $conversation->id,
    ]);

    $at = app(ConversationCommunicationActivity::class)->latestLegitimateAt($conversation);
    expect($at)->not->toBeNull()
        ->and($at?->equalTo($started))->toBeTrue();

    app(BackfillConversationActivityClocks::class)->run(dryRun: false);
    expect($conversation->fresh()->last_communication_at?->equalTo($started))->toBeTrue()
        ->and(app(ConversationCommunicationActivity::class)->needsHistoricalActivityFallback())->toBeFalse();
});

it('keeps historical fallback while incomplete null clocks remain', function (): void {
    $phone = PhoneNumber::normalize('7195558805');
    $conversation = app(ConversationResolver::class)->forPhone($phone);
    $participant = app(ConversationParticipantResolver::class)->customer($conversation, null, 'Fallback');
    app(ConversationRecorder::class)->record(
        $conversation,
        $participant,
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'needs fallback',
    );
    DB::table('conversations')->where('id', $conversation->id)->update(['last_communication_at' => null]);

    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Phone)
        ->and(app(ConversationCommunicationActivity::class)->needsHistoricalActivityFallback())->toBeTrue();
});
