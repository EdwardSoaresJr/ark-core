<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationChannelBinding;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationRead;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\InitializeCanonicalAuthorities;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('conversations', 'canonical_conversation_id')
        || ! Schema::hasTable('conversation_channel_bindings')) {
        test()->markTestSkipped('Canonical authority schema not migrated in this database.');
    }
});

function initCanonical(bool $dryRun = false): array
{
    return app(InitializeCanonicalAuthorities::class)->run(dryRun: $dryRun);
}

it('consolidates a stamped phone sibling onto the customer hub without moving messages', function (): void {
    $canonicalPhone = PhoneNumber::normalize('7195556101');
    $storedPhone = PhoneNumber::normalize('17195556101');

    $customer = Customer::query()->create([
        'first_name' => 'Stamped',
        'last_name' => 'Sibling',
        'phone' => $canonicalPhone,
        'email' => 'stamped.sibling@example.test',
    ]);

    $hub = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Resolved,
    ]);

    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $storedPhone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);

    $phoneParticipant = ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Stamped Sibling',
    ]);
    ConversationMessage::query()->create([
        'conversation_id' => $phone->id,
        'conversation_participant_id' => $phoneParticipant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'on phone storage',
        'occurred_at' => now()->subHour(),
    ]);

    $hubParticipant = ConversationParticipant::query()->create([
        'conversation_id' => $hub->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Stamped Sibling',
    ]);
    ConversationMessage::query()->create([
        'conversation_id' => $hub->id,
        'conversation_participant_id' => $hubParticipant->id,
        'channel' => OperationalCommunicationChannel::Email,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'on hub storage',
        'occurred_at' => now()->subMinutes(30),
    ]);

    $report = initCanonical(dryRun: false);

    $phone->refresh();
    $hub->refresh();

    expect($report['siblings_adopted'])->toBeGreaterThanOrEqual(1)
        ->and((int) $phone->canonical_conversation_id)->toBe((int) $hub->id)
        ->and($phone->messages()->count())->toBe(1)
        ->and($hub->messages()->count())->toBe(1)
        ->and(Conversation::query()->authorities()->where('customer_id', $customer->id)->count())->toBe(1)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hub->id)
                ->where('channel_surface', ConversationContactSurface::Phone)
                ->where('normalized_address', $storedPhone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeTrue();
});

it('reopens a resolved hub when a stamped phone sibling remains open', function (): void {
    $phone = PhoneNumber::normalize('7195556102');
    $customer = Customer::query()->create([
        'first_name' => 'Reopen',
        'last_name' => 'Hub',
        'phone' => $phone,
        'email' => 'reopen.hub@example.test',
    ]);

    $hub = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Customer,
        'resolved_at' => now()->subDay(),
    ]);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
        'waiting_on' => ConversationWaitingOn::Shop,
    ]);

    initCanonical(dryRun: false);

    $hub->refresh();

    expect($hub->status)->toBe(ConversationStatus::Open)
        ->and($hub->waiting_on)->toBe(ConversationWaitingOn::Customer)
        ->and($hub->resolved_at)->toBeNull();
});

it('keeps a resolved hub when all siblings are resolved', function (): void {
    $phone = PhoneNumber::normalize('7195556103');
    $customer = Customer::query()->create([
        'first_name' => 'Stay',
        'last_name' => 'Resolved',
        'phone' => $phone,
        'email' => 'stay.resolved@example.test',
    ]);

    $resolvedAt = now()->subDay();
    $hub = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Customer,
        'resolved_at' => $resolvedAt,
    ]);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Resolved,
        'waiting_on' => ConversationWaitingOn::Customer,
        'resolved_at' => $resolvedAt,
    ]);

    initCanonical(dryRun: false);

    $hub->refresh();

    expect($hub->status)->toBe(ConversationStatus::Resolved)
        ->and($hub->resolved_at?->toDateTimeString())->toBe($resolvedAt->toDateTimeString());
});

it('skips ambiguous shared phone authorities for review', function (): void {
    $shared = PhoneNumber::normalize('7195556104');
    Customer::query()->create([
        'first_name' => 'Shared',
        'last_name' => 'A',
        'phone' => $shared,
        'email' => 'shared.a@example.test',
    ]);
    Customer::query()->create([
        'first_name' => 'Shared',
        'last_name' => 'B',
        'phone' => $shared,
        'email' => 'shared.b@example.test',
    ]);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $shared,
        'status' => ConversationStatus::Open,
    ]);

    $report = initCanonical(dryRun: true);

    expect($report['skipped_ambiguous'])->toBeGreaterThanOrEqual(1)
        ->and(collect($report['skipped_ambiguous_details'])->contains(
            fn (array $row): bool => ($row['kind'] ?? '') === 'unmatched_endpoint'
        ))->toBeTrue();
});

it('is idempotent on a second apply', function (): void {
    $phone = PhoneNumber::normalize('7195556105');
    $customer = Customer::query()->create([
        'first_name' => 'Idem',
        'last_name' => 'Potent',
        'phone' => $phone,
        'email' => 'idem.potent@example.test',
    ]);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
    ]);

    Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
    ]);

    $first = initCanonical(dryRun: false);
    $second = initCanonical(dryRun: false);

    expect($first['siblings_adopted'])->toBeGreaterThanOrEqual(1)
        ->and($second['siblings_adopted'])->toBe(0)
        ->and($second['already_initialized'])->toBeGreaterThanOrEqual(1);
});

it('does not mutate data on dry run', function (): void {
    $phone = PhoneNumber::normalize('7195556106');
    $customer = Customer::query()->create([
        'first_name' => 'Dry',
        'last_name' => 'Run',
        'phone' => $phone,
        'email' => 'dry.run@example.test',
    ]);

    $phoneConversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
    ]);

    $bindingCount = ConversationChannelBinding::query()->count();
    $redirectCount = Conversation::query()->whereNotNull('canonical_conversation_id')->count();

    $report = initCanonical(dryRun: true);

    expect($report['would_adopt_siblings'])->toBeGreaterThanOrEqual(1)
        ->and($phoneConversation->fresh()->canonical_conversation_id)->toBeNull()
        ->and(ConversationChannelBinding::query()->count())->toBe($bindingCount)
        ->and(Conversation::query()->whereNotNull('canonical_conversation_id')->count())->toBe($redirectCount);
});

it('merges read cursors onto the hub without deleting sibling reads', function (): void {
    $phone = PhoneNumber::normalize('7195556107');
    $user = User::factory()->create();
    $customer = Customer::query()->create([
        'first_name' => 'Reads',
        'last_name' => 'Merge',
        'phone' => $phone,
        'email' => 'reads.merge@example.test',
    ]);

    $hub = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Customer,
        'contact_address' => 'customer:'.$customer->id,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
    ]);

    $phoneConversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'customer_id' => $customer->id,
        'status' => ConversationStatus::Open,
    ]);

    $older = now()->subDays(3);
    $newer = now()->subDay();

    ConversationRead::query()->create([
        'conversation_id' => $phoneConversation->id,
        'user_id' => $user->id,
        'read_through_at' => $newer,
    ]);

    initCanonical(dryRun: false);

    $hubRead = ConversationRead::query()
        ->where('conversation_id', $hub->id)
        ->where('user_id', $user->id)
        ->first();

    expect($hubRead)->not->toBeNull()
        ->and($hubRead->read_through_at?->toDateTimeString())->toBe($newer->toDateTimeString())
        ->and(ConversationRead::query()->where('conversation_id', $phoneConversation->id)->count())->toBe(1);
});

it('exposes the artisan command with dry-run as default', function (): void {
    $exit = Artisan::call('communications:initialize-canonical-authorities', ['--dry-run' => true]);

    expect($exit)->toBe(0)
        ->and(Artisan::output())->toContain('Dry run');
});