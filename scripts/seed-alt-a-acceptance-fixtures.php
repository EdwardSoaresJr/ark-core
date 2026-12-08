<?php

/**
 * Local acceptance fixtures for Alternative A unified communications (non-production).
 * Creates Edward + Molly staff, multi-channel customer, unmatched caller, warranty email,
 * and a reassignment scenario for browser demonstration.
 *
 * Usage (standalone Core):
 *   php scripts/seed-alt-a-acceptance-fixtures.php
 *
 * Usage (Stancl tenant):
 *   php artisan tenants:run "php scripts/seed-alt-a-acceptance-fixtures.php" --tenants=<id>
 */

use App\Ark\Install\InstallationState;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\ConversationAddressReassignment;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\TelephonyProviderType;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require dirname(__DIR__).'/vendor/autoload.php';

$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Development / local acceptance only. Never create known-password advisors in production.
$env = (string) $app->environment();
$allow = filter_var(env('ARK_ALLOW_ACCEPTANCE_SEED', false), FILTER_VALIDATE_BOOL);
if (in_array($env, ['production', 'prod'], true) || (! $allow && ! in_array($env, ['local', 'testing'], true))) {
    fwrite(STDERR, "Refusing alt-a acceptance seed outside local/testing (set ARK_ALLOW_ACCEPTANCE_SEED=true to override non-prod).\n");
    exit(1);
}

config(['ark-communications.canonical_authority' => true]);

$acceptancePassword = (string) env('ARK_ALT_A_ACCEPTANCE_PASSWORD', 'password');

$ensureUser = function (string $email, string $name, string $role) use ($acceptancePassword): User {
    $user = User::query()->where('email', $email)->first() ?? new User;
    $user->forceFill([
        'email' => $email,
        'name' => $name,
        'password' => Hash::make($acceptancePassword),
        'email_verified_at' => now(),
        'password_set_at' => now(),
        'is_active' => true,
    ])->save();
    if (method_exists($user, 'assignRole')) {
        try {
            $user->assignRole($role);
        } catch (Throwable) {
            // Hosted shops may use different role catalogs; login still works.
        }
    }

    return $user->fresh() ?? $user;
};

$edward = $ensureUser('edward@alt-a-acceptance.test', 'Edward Soares', ArkRole::Advisor->value);
$molly = $ensureUser('molly@alt-a-acceptance.test', 'Molly Advisor', ArkRole::Advisor->value);

$resolver = app(ConversationResolver::class);
$recorder = app(ConversationRecorder::class);
$participants = app(ConversationParticipantResolver::class);

// Known multi-channel customer.
$knownPhone = PhoneNumber::normalize('7195557101');
$known = Customer::query()->updateOrCreate(
    ['email' => 'known-multi@alt-a-acceptance.test'],
    [
        'first_name' => 'Known',
        'last_name' => 'Multi',
        'phone' => $knownPhone,
    ],
);
$knownHub = $resolver->forCustomer($known);
$recorder->record(
    $knownHub,
    $participants->customer($knownHub, $known),
    OperationalCommunicationChannel::Sms,
    OperationalCommunicationDirection::Inbound,
    'SMS on known customer',
);
$recorder->record(
    $resolver->forEmail((string) $known->email),
    $participants->customer($knownHub, $known),
    OperationalCommunicationChannel::Email,
    OperationalCommunicationDirection::Inbound,
    'Email on known customer',
);

// Unknown caller: repeated calls + SMS → one phone authority.
$unknownPhone = PhoneNumber::normalize('7195557202');
$unknown = $resolver->forPhone($unknownPhone);
$recorder->record(
    $unknown,
    $participants->customer($unknown, null, 'Unknown Caller'),
    OperationalCommunicationChannel::Sms,
    OperationalCommunicationDirection::Inbound,
    'First SMS from unknown',
);
foreach (['CA-alt-a-1', 'CA-alt-a-2'] as $sid) {
    CallSession::query()->updateOrCreate(
        ['provider_call_sid' => $sid],
        [
            'provider' => TelephonyProviderType::Twilio,
            'direction' => CallSessionDirection::Inbound,
            'from_number' => $unknownPhone,
            'to_number' => '+17195550000',
            'normalized_from' => $unknownPhone,
            'normalized_to' => PhoneNumber::normalize('7195550000'),
            'status' => CallSessionStatus::Completed,
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(9),
            'conversation_id' => $unknown->id,
        ],
    );
}
$recorder->record(
    $unknown,
    $participants->customer($unknown, null, 'Unknown Caller'),
    OperationalCommunicationChannel::Sms,
    OperationalCommunicationDirection::Inbound,
    'Second SMS from unknown',
);

// Warranty / supplier without customer.
$warranty = $resolver->forEmail('warranty@supplier-alt-a.test');
$recorder->record(
    $warranty,
    $participants->customer($warranty, null, 'Supplier Warranty'),
    OperationalCommunicationChannel::Email,
    OperationalCommunicationDirection::Inbound,
    'Warranty claim thread',
);

// Associate unknown → customer.
$adopted = Customer::query()->updateOrCreate(
    ['email' => 'adopted-unknown@alt-a-acceptance.test'],
    [
        'first_name' => 'Adopted',
        'last_name' => 'Caller',
        'phone' => $unknownPhone,
    ],
);
$adoptedHub = $resolver->forCustomer($adopted);

// Reassignment scenario: release adopted phone to a new owner.
$released = PhoneNumber::normalize('7195557303');
$reassignOwner = Customer::query()->updateOrCreate(
    ['email' => 'reassign-a@alt-a-acceptance.test'],
    [
        'first_name' => 'Reassign',
        'last_name' => 'Alpha',
        'phone' => $released,
    ],
);
$hubA = $resolver->forCustomer($reassignOwner);
$recorder->record(
    $hubA,
    $participants->customer($hubA, $reassignOwner),
    OperationalCommunicationChannel::Sms,
    OperationalCommunicationDirection::Inbound,
    'History stays with Alpha',
);
app(ConversationAddressReassignment::class)->customerPhoneChanged(
    $reassignOwner,
    $released,
    PhoneNumber::normalize('7195557399'),
);
$reassignOwner->forceFill(['phone' => PhoneNumber::normalize('7195557399')])->save();

$reassignB = Customer::query()->updateOrCreate(
    ['email' => 'reassign-b@alt-a-acceptance.test'],
    [
        'first_name' => 'Reassign',
        'last_name' => 'Beta',
        'phone' => $released,
    ],
);
$hubB = $resolver->forCustomer($reassignB);
$recorder->record(
    $hubB,
    $participants->customer($hubB, $reassignB),
    OperationalCommunicationChannel::Sms,
    OperationalCommunicationDirection::Inbound,
    'New history for Beta only',
);

fwrite(STDOUT, json_encode([
    'edward' => ['email' => $edward->email, 'password' => 'password', 'id' => $edward->id],
    'molly' => ['email' => $molly->email, 'password' => 'password', 'id' => $molly->id],
    'known_hub_id' => $knownHub->id,
    'adopted_hub_id' => $adoptedHub->id,
    'warranty_id' => $warranty->id,
    'reassign_a_hub_id' => $hubA->id,
    'reassign_b_hub_id' => $hubB->id,
    'canonical_authority' => (bool) config('ark-communications.canonical_authority'),
], JSON_PRETTY_PRINT).PHP_EOL);
