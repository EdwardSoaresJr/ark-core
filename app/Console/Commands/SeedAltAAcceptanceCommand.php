<?php

namespace App\Console\Commands;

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
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Local Alternative A acceptance fixtures (Edward/Molly + lifecycle scenarios).
 * Hosted: php artisan tenants:run alt-a:seed-acceptance --tenants=<id>
 */
final class SeedAltAAcceptanceCommand extends Command
{
    protected $signature = 'alt-a:seed-acceptance';

    protected $description = 'Seed Alternative A unified communications acceptance fixtures (local only)';

    public function handle(
        ConversationResolver $resolver,
        ConversationRecorder $recorder,
        ConversationParticipantResolver $participants,
    ): int {
        config(['ark-communications.canonical_authority' => true]);

        $edward = $this->ensureUser('edward@alt-a-acceptance.test', 'Edward Soares', ArkRole::Advisor->value);
        $molly = $this->ensureUser('molly@alt-a-acceptance.test', 'Molly Advisor', ArkRole::Advisor->value);

        $knownPhone = PhoneNumber::normalize('7195557101');
        $known = Customer::query()->updateOrCreate(
            ['email' => 'known-multi@alt-a-acceptance.test'],
            ['first_name' => 'Known', 'last_name' => 'Multi', 'phone' => $knownPhone],
        );
        $knownHub = $resolver->forCustomer($known);
        $recorder->record(
            $knownHub,
            $participants->customer($knownHub, $known),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'SMS on known customer',
        );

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

        $warranty = $resolver->forEmail('warranty@supplier-alt-a.test');
        $recorder->record(
            $warranty,
            $participants->customer($warranty, null, 'Supplier Warranty'),
            OperationalCommunicationChannel::Email,
            OperationalCommunicationDirection::Inbound,
            'Warranty claim thread',
        );

        $adopted = Customer::query()->updateOrCreate(
            ['email' => 'adopted-unknown@alt-a-acceptance.test'],
            ['first_name' => 'Adopted', 'last_name' => 'Caller', 'phone' => $unknownPhone],
        );
        $adoptedHub = $resolver->forCustomer($adopted);

        $released = PhoneNumber::normalize('7195557303');
        $alpha = Customer::query()->updateOrCreate(
            ['email' => 'reassign-a@alt-a-acceptance.test'],
            ['first_name' => 'Reassign', 'last_name' => 'Alpha', 'phone' => $released],
        );
        $hubA = $resolver->forCustomer($alpha);
        $recorder->record(
            $hubA,
            $participants->customer($hubA, $alpha),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'History stays with Alpha',
        );
        app(ConversationAddressReassignment::class)->customerPhoneChanged(
            $alpha,
            $released,
            PhoneNumber::normalize('7195557399'),
        );
        $alpha->forceFill(['phone' => PhoneNumber::normalize('7195557399')])->save();

        $beta = Customer::query()->updateOrCreate(
            ['email' => 'reassign-b@alt-a-acceptance.test'],
            ['first_name' => 'Reassign', 'last_name' => 'Beta', 'phone' => $released],
        );
        $hubB = $resolver->forCustomer($beta);
        $recorder->record(
            $hubB,
            $participants->customer($hubB, $beta),
            OperationalCommunicationChannel::Sms,
            OperationalCommunicationDirection::Inbound,
            'New history for Beta only',
        );

        $this->line(json_encode([
            'edward' => $edward->email,
            'molly' => $molly->email,
            'password' => 'password',
            'known_hub_id' => $knownHub->id,
            'adopted_hub_id' => $adoptedHub->id,
            'warranty_id' => $warranty->id,
            'reassign_a_hub_id' => $hubA->id,
            'reassign_b_hub_id' => $hubB->id,
            'shop_inbox' => '/app/communications/inbox',
        ], JSON_PRETTY_PRINT));

        return self::SUCCESS;
    }

    private function ensureUser(string $email, string $name, string $role): User
    {
        $user = User::query()->where('email', $email)->first() ?? new User;
        $user->forceFill([
            'email' => $email,
            'name' => $name,
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'password_set_at' => now(),
            'is_active' => true,
        ])->save();

        try {
            $user->assignRole($role);
        } catch (\Throwable) {
            // Role catalogs differ across shops.
        }

        return $user->fresh() ?? $user;
    }
}

