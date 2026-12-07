<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\UnifiedCustomerConversationProjection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\EnsureCustomerConversationHub;
use App\Ark\Operations\Conversations\ReconcileCustomerConversationHubs;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create();
    $this->advisor->assignRole(ArkRole::Advisor->value);
});

function hubFor(Customer $customer): ?Conversation
{
    return Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Customer)
        ->where(function ($query) use ($customer): void {
            $query->where('customer_id', $customer->id)
                ->orWhere('contact_address', 'customer:'.$customer->id);
        })
        ->first();
}

test('linking a phone conversation to a customer with email provisions the hub for Email compose', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Link',
        'last_name' => 'Email',
        'phone' => '7195553210',
        'email' => 'link.email@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553210',
        'status' => ConversationStatus::Open,
    ]);

    expect(hubFor($customer))->toBeNull();

    app(ConversationLinker::class)->link($phone, $customer);

    $hub = hubFor($customer);
    expect($hub)->toBeInstanceOf(Conversation::class);

    $targets = app(UnifiedCustomerConversationProjection::class)->composeTargets($customer, $phone);
    $email = collect($targets)->where('channel', 'email');
    expect($email)->toHaveCount(1)
        ->and($email->first()['conversation_id'])->toBe($hub->id)
        ->and($email->first()['destination'])->toBe('link.email@example.test');

    // Repeated linking is idempotent.
    $before = Conversation::query()->where('contact_surface', ConversationContactSurface::Customer)->count();
    app(ConversationLinker::class)->link($phone, $customer);
    expect(Conversation::query()->where('contact_surface', ConversationContactSurface::Customer)->count())->toBe($before)
        ->and(ConversationLink::query()
            ->where('conversation_id', $phone->id)
            ->where('linkable_type', $customer->getMorphClass())
            ->where('linkable_id', $customer->id)
            ->count())->toBe(1);
});

test('adding an email after phone contact provisions the hub without Inbox reads', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Later',
        'last_name' => 'Mail',
        'phone' => '7195553211',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553211',
        'status' => ConversationStatus::Open,
    ]);
    app(ConversationLinker::class)->link($phone, $customer);
    expect(hubFor($customer))->toBeNull();

    $customer->forceFill(['email' => 'later.mail@example.test'])->save();
    app(EnsureCustomerConversationHub::class)->whenEligibleEmailPresent($customer->fresh());

    $hub = hubFor($customer);
    expect($hub)->toBeInstanceOf(Conversation::class);

    $targets = app(UnifiedCustomerConversationProjection::class)->composeTargets($customer->fresh(), $phone);
    expect(collect($targets)->firstWhere('channel', 'email')['destination'] ?? null)
        ->toBe('later.mail@example.test');
});

test('changed email destinations use the current address and ignore historical email endpoints', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Change',
        'last_name' => 'Mail',
        'phone' => '7195553212',
        'email' => 'old.change@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553212',
        'status' => ConversationStatus::Open,
    ]);
    $historical = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'old.change@example.test',
        'status' => ConversationStatus::Open,
    ]);
    app(ConversationLinker::class)->link($phone, $customer);
    ConversationLink::query()->firstOrCreate([
        'conversation_id' => $historical->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    $customer->forceFill(['email' => 'new.change@example.test'])->save();
    app(EnsureCustomerConversationHub::class)->whenEligibleEmailPresent($customer->fresh());

    $targets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($customer->fresh(), $phone);
    $email = collect($targets)->where('channel', 'email');

    expect($email)->toHaveCount(1)
        ->and($email->first()['destination'])->toBe('new.change@example.test')
        ->and($email->first()['conversation_id'])->toBe(hubFor($customer)->id);
});

test('existing dedicated email endpoints remain preferred over the hub for Email compose', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Dedicated',
        'last_name' => 'Mail',
        'phone' => '7195553213',
        'email' => 'dedicated.mail@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553213',
        'status' => ConversationStatus::Open,
    ]);
    $emailEndpoint = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'dedicated.mail@example.test',
        'status' => ConversationStatus::Open,
        'customer_id' => $customer->id,
    ]);
    app(ConversationLinker::class)->link($phone, $customer);
    app(ConversationLinker::class)->link($emailEndpoint, $customer);

    $targets = app(UnifiedCustomerConversationProjection::class)->composeTargets($customer, $phone);
    $email = collect($targets)->where('channel', 'email');

    expect($email)->toHaveCount(1)
        ->and($email->first()['conversation_id'])->toBe($emailEndpoint->id)
        ->and(hubFor($customer))->toBeInstanceOf(Conversation::class);
});

test('shared phone numbers do not attach the wrong customer hub', function (): void {
    $owner = Customer::query()->create([
        'first_name' => 'Owner',
        'last_name' => 'Shared',
        'phone' => '7195553214',
        'email' => 'owner.shared@example.test',
    ]);
    $other = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'Shared',
        'phone' => '7195553214',
        'email' => 'other.shared@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553214',
        'status' => ConversationStatus::Open,
    ]);

    app(ConversationLinker::class)->link($phone, $owner);

    expect(hubFor($owner))->toBeInstanceOf(Conversation::class)
        ->and(hubFor($other))->toBeNull()
        ->and(ConversationLink::query()
            ->where('conversation_id', $phone->id)
            ->where('linkable_type', $other->getMorphClass())
            ->where('linkable_id', $other->id)
            ->exists())->toBeFalse();
});

test('resolved phone conversations still receive a hub without being reopened', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Resolved',
        'last_name' => 'Phone',
        'phone' => '7195553215',
        'email' => 'resolved.phone@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553215',
        'status' => ConversationStatus::Resolved,
    ]);

    app(ConversationLinker::class)->link($phone, $customer);

    expect($phone->fresh()->status)->toBe(ConversationStatus::Resolved)
        ->and(hubFor($customer))->toBeInstanceOf(Conversation::class);
});

test('Inbox reads remain mutation-free when a hub is already missing', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Read',
        'last_name' => 'Only',
        'phone' => '7195553216',
        'email' => 'read.only.hub@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553216',
        'status' => ConversationStatus::Open,
    ]);
    // Bypass linker to simulate a legacy missing-hub row.
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);

    $before = Conversation::query()->count();
    $this->actingAs($this->advisor);
    $method = (new ReflectionClass(\App\Ark\Operations\Communications\CommunicationsWorkspaceProjection::class))
        ->getMethod('conversationThread');
    $method->setAccessible(true);
    $method->invoke(app(\App\Ark\Operations\Communications\CommunicationsWorkspaceProjection::class), (int) $phone->id, 'inbox');
    $method->invoke(app(\App\Ark\Operations\Communications\CommunicationsWorkspaceProjection::class), (int) $phone->id, 'inbox');

    expect(Conversation::query()->count())->toBe($before)
        ->and(hubFor($customer))->toBeNull();
});

test('shared email never lets address match override an explicitly owned email conversation', function (): void {
    $owner = Customer::query()->create([
        'first_name' => 'Owner',
        'last_name' => 'SharedMail',
        'phone' => '7195553220',
        'email' => 'shared.owned@example.test',
    ]);
    $other = Customer::query()->create([
        'first_name' => 'Other',
        'last_name' => 'SharedMail',
        'phone' => '7195553221',
        'email' => 'shared.owned@example.test',
    ]);
    $ownedEmail = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'shared.owned@example.test',
        'customer_id' => $owner->id,
        'status' => ConversationStatus::Open,
    ]);

    expect($ownedEmail->isWithCustomer($owner))->toBeTrue()
        ->and($ownedEmail->isWithCustomer($other))->toBeFalse();

    $ownerTargets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($owner, $ownedEmail);
    $otherPhone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553221',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $otherPhone->id,
        'linkable_type' => $other->getMorphClass(),
        'linkable_id' => $other->id,
    ]);
    $otherTargets = app(UnifiedCustomerConversationProjection::class)
        ->composeTargets($other, $otherPhone);

    expect(collect($ownerTargets)->where('channel', 'email')->pluck('conversation_id')->all())
        ->toContain($ownedEmail->id)
        ->and(collect($otherTargets)->where('channel', 'email')->pluck('conversation_id')->all())
        ->not->toContain($ownedEmail->id);
});

test('reconciliation dry-run reports missing hubs and apply is idempotent', function (): void {
    $missing = Customer::query()->create([
        'first_name' => 'Missing',
        'last_name' => 'Hub',
        'phone' => '7195553217',
        'email' => 'missing.hub@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553217',
        'status' => ConversationStatus::Open,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $missing->getMorphClass(),
        'linkable_id' => $missing->id,
    ]);

    $sharedA = Customer::query()->create([
        'first_name' => 'Share',
        'last_name' => 'A',
        'phone' => '7195553218',
        'email' => 'shared.ambiguous@example.test',
    ]);
    $sharedB = Customer::query()->create([
        'first_name' => 'Share',
        'last_name' => 'B',
        'phone' => '7195553219',
        'email' => 'shared.ambiguous@example.test',
    ]);
    foreach ([$sharedA, $sharedB] as $index => $customer) {
        $thread = Conversation::query()->create([
            'contact_surface' => ConversationContactSurface::Phone,
            'contact_address' => (string) $customer->phone,
            'status' => ConversationStatus::Open,
        ]);
        ConversationLink::query()->create([
            'conversation_id' => $thread->id,
            'linkable_type' => $customer->getMorphClass(),
            'linkable_id' => $customer->id,
        ]);
    }

    $dry = app(ReconcileCustomerConversationHubs::class)->run(dryRun: true);
    expect($dry['would_create'])->toBeGreaterThanOrEqual(1)
        ->and($dry['would_create_ids'])->toContain((int) $missing->id)
        ->and($dry['would_claim_endpoints'])->toBeGreaterThanOrEqual(1)
        ->and(collect($dry['would_claim'])->pluck('conversation_id')->all())->toContain((int) $phone->id)
        ->and($dry['skipped_ambiguous'])->toBeGreaterThanOrEqual(2)
        ->and(hubFor($missing))->toBeNull()
        ->and($phone->fresh()->customer_id)->toBeNull();

    $exit = Artisan::call('communications:reconcile-customer-hubs', ['--dry-run' => true]);
    $commandOutput = Artisan::output();
    expect($exit)->toBe(0)
        ->and($commandOutput)->toContain('Dry run')
        ->and($commandOutput)->toContain('Historical endpoints that would be claimed');

    $applied = app(ReconcileCustomerConversationHubs::class)->run(dryRun: false);
    expect($applied['created'])->toBeGreaterThanOrEqual(1)
        ->and(hubFor($missing))->toBeInstanceOf(Conversation::class)
        ->and($applied['claimed_endpoints'])->toBeGreaterThanOrEqual(1);

    $again = app(ReconcileCustomerConversationHubs::class)->run(dryRun: false);
    expect($again['created'])->toBe(0)
        ->and($again['already_had_hub'])->toBeGreaterThanOrEqual(1);
});

test('reconciliation never overwrites foreign ownership or conversation work state', function (): void {
    $customer = Customer::query()->create([
        'first_name' => 'Safe',
        'last_name' => 'Reconcile',
        'phone' => '7195553222',
        'email' => 'safe.reconcile@example.test',
    ]);
    $foreign = Customer::query()->create([
        'first_name' => 'Foreign',
        'last_name' => 'Owner',
        'phone' => '7195553223',
        'email' => 'foreign.owner@example.test',
    ]);
    $phone = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195553222',
        'status' => ConversationStatus::Resolved,
        'owned_by_user_id' => $this->advisor->id,
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $customer->getMorphClass(),
        'linkable_id' => $customer->id,
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2018,
        'make' => 'Honda',
        'model' => 'Civic',
    ]);
    $ro = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::InProgress,
        'concern_summary' => 'Reconcile RO',
    ]);
    ConversationLink::query()->create([
        'conversation_id' => $phone->id,
        'linkable_type' => $ro->getMorphClass(),
        'linkable_id' => $ro->id,
    ]);
    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $phone->id,
        'participant_type' => ConversationParticipantType::Customer,
        'customer_id' => $customer->id,
        'display_name' => 'Safe Reconcile',
    ]);
    $message = ConversationMessage::query()->create([
        'conversation_id' => $phone->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => 'Keep this message',
        'occurred_at' => now()->subHour(),
    ]);
    $foreignEmail = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'safe.reconcile@example.test',
        'customer_id' => $foreign->id,
        'status' => ConversationStatus::Open,
    ]);

    $dry = app(ReconcileCustomerConversationHubs::class)->run(dryRun: true);
    expect(collect($dry['would_claim'])->where('conversation_id', $foreignEmail->id))->toBeEmpty();

    app(ReconcileCustomerConversationHubs::class)->run(dryRun: false);

    expect($phone->fresh()->status)->toBe(ConversationStatus::Resolved)
        ->and((int) $phone->fresh()->owned_by_user_id)->toBe((int) $this->advisor->id)
        ->and($message->fresh()->body)->toBe('Keep this message')
        ->and((int) $foreignEmail->fresh()->customer_id)->toBe((int) $foreign->id)
        ->and(ConversationLink::query()
            ->where('conversation_id', $phone->id)
            ->where('linkable_type', $ro->getMorphClass())
            ->where('linkable_id', $ro->id)
            ->exists())->toBeTrue()
        ->and(hubFor($customer))->toBeInstanceOf(Conversation::class);
});
