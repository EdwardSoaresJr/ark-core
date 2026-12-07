<?php

/**
 * Synthetic fixtures for Communications Inbox composer/email eligibility review.
 * Disposable review DB only — no production customer data.
 */

use App\Ark\Operations\Communications\CommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

(new ArkAuthorizationSeeder)->run();

$advisor = User::query()->firstOrNew(['email' => 'advisor@comms-inbox-fix.test']);
$advisor->forceFill([
    'name' => 'Review Advisor',
    'password' => Hash::make('password'),
    'password_set_at' => now(),
    'operator_pin_hash' => Hash::make('1234'),
    'email_verified_at' => now(),
])->save();
$advisor->syncRoles([ArkRole::Advisor->value]);

$participants = app(ConversationParticipantResolver::class);
$recorder = app(ConversationRecorder::class);

// Long-history customer with email (composer overflow + email eligibility).
$mark = Customer::query()->updateOrCreate(
    ['email' => 'fixture.mark.wilson@example.test'],
    [
        'first_name' => 'Fixture',
        'last_name' => 'MarkWilson',
        'phone' => '7195551864',
    ],
);
$markVehicle = Vehicle::query()->updateOrCreate(
    ['customer_id' => $mark->id, 'vin' => 'FIXMARKWILSON001'],
    ['year' => 2017, 'make' => 'Subaru', 'model' => 'Forester'],
);
$markRo = RepairOrder::query()->firstOrCreate(
    ['customer_id' => $mark->id, 'concern_summary' => 'Fixture RO 1864'],
    [
        'vehicle_id' => $markVehicle->id,
        'status' => RepairOrderStatus::InProgress,
    ],
);
$markPhone = Conversation::query()->updateOrCreate(
    [
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195551864',
    ],
    ['status' => ConversationStatus::Open],
);
ConversationLink::query()->firstOrCreate([
    'conversation_id' => $markPhone->id,
    'linkable_type' => $mark->getMorphClass(),
    'linkable_id' => $mark->id,
]);
ConversationLink::query()->firstOrCreate([
    'conversation_id' => $markPhone->id,
    'linkable_type' => $markRo->getMorphClass(),
    'linkable_id' => $markRo->id,
]);
if ($markPhone->messages()->count() < 40) {
    $customerParticipant = $participants->customer($markPhone, $mark);
    $advisorParticipant = $participants->advisor($markPhone, $advisor);
    for ($i = 0; $i < 48; $i++) {
        $recorder->record(
            $markPhone,
            $i % 2 === 0 ? $customerParticipant : $advisorParticipant,
            OperationalCommunicationChannel::Sms,
            $i % 2 === 0
                ? OperationalCommunicationDirection::Inbound
                : OperationalCommunicationDirection::Outbound,
            'Fixture history '.$i.' '.str_repeat('message body ', 8),
            occurredAt: Carbon::parse('2026-11-01 09:00:00')->addMinutes($i * 3),
            metadata: ['repair_order_id' => $markRo->id, 'demo_synthetic' => true],
        );
    }
}

// Short history customer with email (composer already visible control).
$steven = Customer::query()->updateOrCreate(
    ['email' => 'fixture.steven.posson@example.test'],
    [
        'first_name' => 'Fixture',
        'last_name' => 'StevenPosson',
        'phone' => '7195551807',
    ],
);
$stevenPhone = Conversation::query()->updateOrCreate(
    [
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195551807',
    ],
    ['status' => ConversationStatus::Open],
);
ConversationLink::query()->firstOrCreate([
    'conversation_id' => $stevenPhone->id,
    'linkable_type' => $steven->getMorphClass(),
    'linkable_id' => $steven->id,
]);
if ($stevenPhone->messages()->count() === 0) {
    $recorder->record(
        $stevenPhone,
        $participants->customer($stevenPhone, $steven),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Short fixture thread',
        metadata: ['demo_synthetic' => true],
    );
}

// Host email replies for review (Core alone has no managed email URL).
app()->instance(CommunicationsWorkspaceSignals::class, new class implements CommunicationsWorkspaceSignals
{
    public function deliveries(iterable $messages): array
    {
        return [];
    }

    public function contactPermission($conversation, $customer): ?array
    {
        return null;
    }

    public function messageNotes(iterable $messages): array
    {
        return [];
    }

    public function notices(): array
    {
        return ['Review fixture: managed email replies are simulated locally.'];
    }

    public function emailReplyUrl($conversation): ?string
    {
        if (! in_array($conversation->contact_surface, [
            ConversationContactSurface::Email,
            ConversationContactSurface::Customer,
        ], true)) {
            return null;
        }

        return 'https://ark-comms-inbox-fix.test/review/email-reply/'.$conversation->id;
    }

    public function signature(?int $conversationId): string
    {
        return 'review';
    }

    public function liveEvents(): array
    {
        return [];
    }
});

// Ensure hubs exist so Email compose targets resolve.
$markHub = app(ConversationResolver::class)->forCustomer($mark);
$stevenHub = app(ConversationResolver::class)->forCustomer($steven);

echo json_encode([
    'advisor_email' => $advisor->email,
    'password' => 'password',
    'mark_conversation_id' => $markPhone->id,
    'mark_hub_id' => $markHub->id,
    'steven_conversation_id' => $stevenPhone->id,
    'steven_hub_id' => $stevenHub->id,
    'mark_url' => 'https://ark-comms-inbox-fix.test/app/communications/inbox?filter=all&conversation='.$markPhone->id,
    'steven_url' => 'https://ark-comms-inbox-fix.test/app/communications/inbox?filter=all&conversation='.$stevenPhone->id,
], JSON_PRETTY_PRINT).PHP_EOL;
