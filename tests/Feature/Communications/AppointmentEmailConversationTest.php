<?php

use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Installation\Mail\InstallationMailTransportFactory;
use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentEmailDelivery;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    ShopSettings::current()->persistTrusted([
        'shop_name' => 'Appointment Mail Shop',
        'installation_mail_mode' => InstallationMailConfiguration::MODE_SHOP,
        'installation_mail_enabled' => true,
        'installation_mail_mailer' => 'smtp',
        'installation_mail_host' => '127.0.0.1',
        'installation_mail_port' => 587,
        'installation_mail_from_address' => 'shop@example.test',
        'cloud_status' => 'disconnected',
        'ark_mail_from_email' => null,
    ]);

    $this->sent = [];
    $transport = Mockery::mock(TransportInterface::class);
    $transport->shouldReceive('send')->andReturnUsing(function (RawMessage $message) {
        $this->sent[] = $message;

        return null;
    });
    app()->instance(InstallationMailTransportFactory::class, new class($transport) extends InstallationMailTransportFactory
    {
        public function __construct(private TransportInterface $transport) {}

        public function make(array $config): TransportInterface
        {
            return $this->transport;
        }
    });
});

test('appointment confirmation email is recorded on the customer conversation', function (): void {
    $appointment = Appointment::query()->create([
        'starts_at' => now()->addDay()->setTime(9, 0),
        'ends_at' => now()->addDay()->setTime(10, 0),
        'status' => AppointmentStatus::Scheduled,
        'concern' => 'Oil change',
        'contact_name' => 'Casey Vendor',
        'contact_email' => 'casey.appointment@example.test',
    ]);

    app(AppointmentEmailDelivery::class)->sendConfirmation($appointment);
    app(AppointmentEmailDelivery::class)->sendConfirmation($appointment);

    $conversation = Conversation::query()->where('contact_address', 'casey.appointment@example.test')->first();
    $message = ConversationMessage::query()->where('conversation_id', $conversation?->id)->sole();

    expect($this->sent)->toHaveCount(1)
        ->and($conversation)->not->toBeNull()
        ->and($message->channel)->toBe(OperationalCommunicationChannel::Email)
        ->and($message->metadata['source'])->toBe('appointment_email')
        ->and($message->metadata['appointment_id'])->toBe($appointment->id)
        ->and($message->metadata['idempotency_key'])->toBe('appointment-'.$appointment->id.'-confirmation')
        ->and($message->metadata['subject'])->not->toBeEmpty()
        ->and($message->body)->toContain('Oil change');

    $this->actingAs($this->advisor)
        ->get(route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]))
        ->assertOk()
        ->assertSee('casey.appointment@example.test')
        ->assertSee($message->body);
});
