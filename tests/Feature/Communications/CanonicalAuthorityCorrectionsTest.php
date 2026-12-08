<?php

use App\Ark\Operations\Communications\CommunicationsWorkspaceRedirect;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationAddressReassignment;
use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationChannelBinding;
use App\Ark\Operations\Conversations\ConversationChannelBindings;
use App\Ark\Operations\Conversations\ConversationCommunicationActivity;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationTimeline;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('conversation_channel_bindings', 'active_slot')) {
        test()->markTestSkipped('active_slot migration required');
    }
});

it('keeps historical timeline on the releasing customer after phone reassignment and opens a fresh unmatched thread', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $participants = app(ConversationParticipantResolver::class);
    $timeline = app(ConversationTimeline::class);
    $phone = PhoneNumber::normalize('7195554001');

    $endpoint = $resolver->forPhone($phone);
    $recorder->record(
        $endpoint,
        $participants->customer($endpoint, null, 'Pat'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'history before customer',
    );

    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Keep',
        'phone' => $phone,
        'email' => 'pat-keep@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);
    $endpoint->refresh();

    $bodiesBefore = $timeline->forConversation($hub)->pluck('body')->all();
    expect($bodiesBefore)->toContain('history before customer')
        ->and((int) $endpoint->canonical_conversation_id)->toBe((int) $hub->id);

    app(ConversationAddressReassignment::class)->customerPhoneChanged(
        $customer,
        $phone,
        PhoneNumber::normalize('7195554999'),
    );
    $customer->forceFill(['phone' => PhoneNumber::normalize('7195554999')])->save();

    $endpoint->refresh();
    $hub->refresh();

    $bodiesAfter = $timeline->forConversation($hub)->pluck('body')->all();
    expect($bodiesAfter)->toContain('history before customer')
        ->and((int) $endpoint->canonical_conversation_id)->toBe((int) $hub->id)
        ->and((string) $endpoint->contact_address)->toContain('#hist:')
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hub->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeFalse();

    $fresh = $resolver->forPhone($phone);
    expect($fresh->id)->not->toBe($hub->id)
        ->and($fresh->id)->not->toBe($endpoint->id)
        ->and($fresh->isAuthority())->toBeTrue()
        ->and($timeline->forConversation($fresh)->pluck('body')->all())->not->toContain('history before customer');
});

it('does not let forCustomer steal a foreign active binding', function (): void {
    $phone = PhoneNumber::normalize('7195554002');
    $owner = Customer::query()->create([
        'first_name' => 'Owner',
        'last_name' => 'One',
        'phone' => $phone,
        'email' => 'owner-one@example.test',
    ]);
    $hubOwner = app(ConversationResolver::class)->forCustomer($owner);

    $intruder = Customer::query()->create([
        'first_name' => 'Intruder',
        'last_name' => 'Two',
        'phone' => null,
        'email' => 'intruder-two@example.test',
    ]);
    // Stale phone on intruder must not steal the active binding.
    $intruder->forceFill(['phone' => $phone])->save();
    $hubIntruder = app(ConversationResolver::class)->forCustomer($intruder);

    expect(app(ConversationChannelBindings::class)->activeOwner(
        ConversationContactSurface::Phone,
        $phone,
    )?->id)->toBe($hubOwner->id)
        ->and($hubIntruder->id)->not->toBe($hubOwner->id)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hubIntruder->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->exists()
        )->toBeFalse();
});

it('adopts unmatched self-binding onto a new customer hub', function (): void {
    $phone = PhoneNumber::normalize('7195554003');
    $resolver = app(ConversationResolver::class);
    $endpoint = $resolver->forPhone($phone);
    expect(app(ConversationChannelBindings::class)->activeOwner(
        ConversationContactSurface::Phone,
        $phone,
    )?->id)->toBe($endpoint->id);

    $customer = Customer::query()->create([
        'first_name' => 'New',
        'last_name' => 'Profile',
        'phone' => $phone,
        'email' => 'new-profile@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);

    expect($resolver->forPhone($phone)->id)->toBe($hub->id)
        ->and((int) $endpoint->fresh()->canonical_conversation_id)->toBe((int) $hub->id)
        ->and(
            ConversationChannelBinding::query()
                ->where('conversation_id', $hub->id)
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->where('active_slot', 1)
                ->exists()
        )->toBeTrue();
});

it('advances last_communication_at atomically and never backwards', function (): void {
    $conversation = app(ConversationResolver::class)->forPhone(PhoneNumber::normalize('7195554004'));
    $activity = app(ConversationCommunicationActivity::class);

    $activity->touch($conversation, now()->subMinutes(5));
    $first = $conversation->fresh()->last_communication_at;
    $activity->touch($conversation, now()->subMinutes(10));
    $second = $conversation->fresh()->last_communication_at;

    expect($second?->equalTo($first))->toBeTrue();

    DB::table('conversations')->where('id', $conversation->id)->update([
        'last_communication_at' => now()->subHour(),
    ]);
    $activity->touch($conversation, now()->subMinutes(2));
    expect($conversation->fresh()->last_communication_at?->greaterThan(now()->subMinutes(5)))->toBeTrue();
});

it('routes resolve assign and deep links from redirected endpoints to the canonical hub', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $phone = PhoneNumber::normalize('7195554005');
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $endpoint = $resolver->forPhone($phone);
    $recorder->record(
        $endpoint,
        app(ConversationParticipantResolver::class)->customer($endpoint, null, 'Dee'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'ping',
    );
    $customer = Customer::query()->create([
        'first_name' => 'Dee',
        'last_name' => 'Link',
        'phone' => $phone,
        'email' => 'dee-link@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);
    $endpoint->refresh();

    $work = app(ConversationWork::class);
    $resolved = $work->resolve($endpoint, $advisor);
    expect($resolved->id)->toBe($hub->id)
        ->and($hub->fresh()->status)->toBe(ConversationStatus::Resolved)
        ->and($endpoint->fresh()->status)->not->toBe(ConversationStatus::Resolved);

    $assigned = $work->assign($endpoint, $advisor, $advisor);
    expect($assigned->id)->toBe($hub->id)
        ->and((int) $hub->fresh()->owned_by_user_id)->toBe((int) $advisor->id);

    $redirect = CommunicationsWorkspaceRedirect::forConversationId((int) $endpoint->id);
    expect($redirect->getTargetUrl())->toContain('conversation='.$hub->id);
});

it('still honors redirects for reads when the write gate is disabled', function (): void {
    $phone = PhoneNumber::normalize('7195554006');
    $resolver = app(ConversationResolver::class);
    $endpoint = $resolver->forPhone($phone);
    $customer = Customer::query()->create([
        'first_name' => 'Gate',
        'last_name' => 'Off',
        'phone' => $phone,
        'email' => 'gate-off@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);
    $endpoint->refresh();

    config(['ark-communications.canonical_authority' => false]);

    expect(app(ConversationCanonical::class)->resolve($endpoint->fresh())->id)->toBe($hub->id)
        ->and($resolver->forPhone($phone)->id)->toBe($hub->id);
});

it('keeps historical email timeline on the releasing customer and frees the address', function (): void {
    $resolver = app(ConversationResolver::class);
    $recorder = app(ConversationRecorder::class);
    $timeline = app(ConversationTimeline::class);
    $email = 'hist-email@example.test';

    $endpoint = $resolver->forEmail($email);
    $recorder->record(
        $endpoint,
        app(ConversationParticipantResolver::class)->customer($endpoint, null, 'Em'),
        OperationalCommunicationChannel::Email,
        OperationalCommunicationDirection::Inbound,
        'warranty history',
    );

    $customer = Customer::query()->create([
        'first_name' => 'Em',
        'last_name' => 'Mail',
        'phone' => PhoneNumber::normalize('7195554010'),
        'email' => $email,
    ]);
    $hub = $resolver->forCustomer($customer);

    expect($timeline->forConversation($hub)->pluck('body')->all())->toContain('warranty history');

    app(ConversationAddressReassignment::class)->customerEmailChanged(
        $customer,
        $email,
        'em-mail-new@example.test',
    );
    $customer->forceFill(['email' => 'em-mail-new@example.test'])->save();

    $endpoint->refresh();
    expect($timeline->forConversation($hub)->pluck('body')->all())->toContain('warranty history')
        ->and((int) $endpoint->canonical_conversation_id)->toBe((int) $hub->id)
        ->and((string) $endpoint->contact_address)->toContain('#hist:');

    $fresh = $resolver->forEmail($email);
    expect($fresh->id)->not->toBe($hub->id)
        ->and($fresh->id)->not->toBe($endpoint->id)
        ->and($timeline->forConversation($fresh)->pluck('body')->all())->not->toContain('warranty history');
});

it('does not advance last_communication_at on administrative resolve or assign', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = app(ConversationResolver::class)->forPhone(PhoneNumber::normalize('7195554007'));
    app(ConversationCommunicationActivity::class)->touch($conversation, now()->subHour());
    $before = $conversation->fresh()->last_communication_at;

    app(ConversationWork::class)->resolve($conversation, $advisor);
    app(ConversationWork::class)->assign($conversation, $advisor, $advisor);

    expect($conversation->fresh()->last_communication_at?->equalTo($before))->toBeTrue();
});

it('preserves endpoint activity onto the hub when adopting unmatched history', function (): void {
    $phone = PhoneNumber::normalize('7195554008');
    $endpoint = app(ConversationResolver::class)->forPhone($phone);
    $occurred = now()->subMinutes(30)->startOfSecond();
    app(ConversationCommunicationActivity::class)->touch($endpoint, $occurred);

    $customer = Customer::query()->create([
        'first_name' => 'Adopt',
        'last_name' => 'Clock',
        'phone' => $phone,
        'email' => 'adopt-clock@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);

    expect($hub->fresh()->last_communication_at)->not->toBeNull()
        ->and(abs($hub->fresh()->last_communication_at->diffInSeconds($occurred)))->toBeLessThan(2)
        ->and($hub->fresh()->last_communication_at->lessThan(now()->subMinutes(5)))->toBeTrue();
});

it('refuses concurrent second active binding for the same address', function (): void {
    $phone = PhoneNumber::normalize('7195554009');
    $a = Customer::query()->create([
        'first_name' => 'Conc',
        'last_name' => 'A',
        'phone' => $phone,
        'email' => 'conc-a@example.test',
    ]);
    $hubA = app(ConversationResolver::class)->forCustomer($a);

    $b = Customer::query()->create([
        'first_name' => 'Conc',
        'last_name' => 'B',
        'phone' => null,
        'email' => 'conc-b@example.test',
    ]);
    $hubB = app(ConversationResolver::class)->forCustomer($b);

    $stolen = app(ConversationChannelBindings::class)->bind(
        $hubB,
        ConversationContactSurface::Phone,
        $phone,
        'customer',
    );

    expect($stolen)->toBeNull()
        ->and(app(ConversationChannelBindings::class)->activeOwner(
            ConversationContactSurface::Phone,
            $phone,
        )?->id)->toBe($hubA->id)
        ->and(
            ConversationChannelBinding::query()
                ->where('normalized_address', $phone)
                ->whereNull('valid_to')
                ->where('active_slot', 1)
                ->count()
        )->toBe(1);
});
