<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\StaffNotificationDeepLink;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);
    Http::fake();
    config(['ark-communications.canonical_authority' => true]);

    if (! Schema::hasColumn('conversations', 'canonical_conversation_id')) {
        test()->markTestSkipped('Stage 1 schema required for Stage 3 mention deep links.');
    }
});

it('stores mention notifications on the canonical hub when the note is posted on a redirected endpoint', function (): void {
    $advisor = User::factory()->create(['name' => 'Ada Advisor'])->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create(['name' => 'Tom Tech'])->assignRole(ArkRole::Technician->value);
    $phone = PhoneNumber::normalize('7195555001');

    $endpoint = app(ConversationResolver::class)->forPhone($phone);
    app(ConversationRecorder::class)->record(
        $endpoint,
        app(ConversationParticipantResolver::class)->customer($endpoint, null, 'Pat'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'before',
    );

    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Mention',
        'phone' => $phone,
        'email' => 'pat-mention@example.test',
    ]);
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $endpoint->refresh();

    expect((int) $endpoint->canonical_conversation_id)->toBe((int) $hub->id);

    app(ConversationRecorder::class)->recordInternalNote(
        $endpoint,
        $advisor,
        '@Tom please check the brakes',
        [$technician->id],
    );

    $notification = StaffNotification::query()
        ->where('user_id', $technician->id)
        ->where('kind', 'mention')
        ->sole();

    expect((int) $notification->conversation_id)->toBe((int) $hub->id)
        ->and(
            Conversation::query()
                ->whereKey($notification->conversation_id)
                ->whereNull('canonical_conversation_id')
                ->exists()
        )->toBeTrue();

    $url = app(StaffNotificationDeepLink::class)->forNotification($notification, $technician);
    expect($url)->toContain('conversation='.$hub->id)
        ->and($url)->not->toContain('conversation='.$endpoint->id)
        ->and($url)->toContain('message=');
});

it('opens a durable canonical deep link when acknowledging a mention notification', function (): void {
    $advisor = User::factory()->create(['name' => 'Ada Advisor'])->assignRole(ArkRole::Advisor->value);
    $technician = User::factory()->create(['name' => 'Tom Tech'])->assignRole(ArkRole::Technician->value);
    $phone = PhoneNumber::normalize('7195555002');
    $conversation = app(ConversationResolver::class)->forPhone($phone);

    app(ConversationRecorder::class)->recordInternalNote(
        $conversation,
        $advisor,
        'Need a second set of eyes',
        [$technician->id],
    );

    $notification = StaffNotification::query()
        ->where('user_id', $technician->id)
        ->where('kind', 'mention')
        ->sole();

    $this->actingAs($technician)
        ->post(route('operations.staff-notifications.read', $notification))
        ->assertRedirect();

    $response = $this->actingAs($technician)
        ->post(route('operations.staff-notifications.read', $notification));

    // Second click still lands on the conversation (already read).
    expect($response->headers->get('Location'))->toContain('conversation='.$conversation->id);

    $notification->refresh();
    expect($notification->read_at)->not->toBeNull();
});

it('keeps internal notes out of customer-facing sms message bodies', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $conversation = app(ConversationResolver::class)->forPhone(PhoneNumber::normalize('7195555003'));

    app(ConversationRecorder::class)->recordInternalNote(
        $conversation,
        $advisor,
        'SECRET_STAFF_ONLY_NOTE',
        [],
    );

    $customerFacing = ConversationMessage::query()
        ->where('conversation_id', $conversation->id)
        ->get()
        ->filter(fn (ConversationMessage $message): bool => ! ($message->is_internal ?? false)
            && ! str_contains(strtolower((string) ($message->channel?->value ?? $message->channel ?? '')), 'internal')
            && (string) ($message->metadata['visibility'] ?? '') !== 'staff'
            && ! ($message->metadata['internal'] ?? false));

    // Internal note exists for staff, but must not be a customer/SMS channel row.
    expect(ConversationMessage::query()->where('conversation_id', $conversation->id)->count())->toBeGreaterThan(0);

    $bodies = ConversationMessage::query()
        ->where('conversation_id', $conversation->id)
        ->get()
        ->filter(fn (ConversationMessage $message): bool => ($message->channel?->value ?? (string) $message->channel) === OperationalCommunicationChannel::Sms->value)
        ->pluck('body')
        ->all();

    expect($bodies)->not->toContain('SECRET_STAFF_ONLY_NOTE');
});
