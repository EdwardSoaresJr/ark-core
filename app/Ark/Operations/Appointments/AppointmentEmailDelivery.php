<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Installation\Mail\CustomerOutboundMail;
use App\Ark\Mail\TransactionalMailOperation;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Settings\ShopSettings;
use App\Support\Mail\ShopMailBranding;
use RuntimeException;

/**
 * Customer appointment email via CustomerOutboundMail (Platform or installation SMTP).
 */
final class AppointmentEmailDelivery
{
    public function __construct(
        private readonly CustomerOutboundMail $mail,
        private readonly ConversationResolver $conversations,
        private readonly ConversationRecorder $recorder,
    ) {}

    public function canSend(Appointment $appointment, ?string $recipientEmail = null): bool
    {
        return $this->blockReason($appointment, $recipientEmail) === null;
    }

    /** @param  ?string  $recipientEmail  An explicitly chosen recipient (for example an accepted suggestion); null keeps the booking email. */
    public function blockReason(Appointment $appointment, ?string $recipientEmail = null): ?string
    {
        if (! $this->mail->canSend()) {
            return "Email isn't configured yet. Configure Email in Settings.";
        }

        $email = filled($recipientEmail) ? $recipientEmail : AppointmentBookingIdentity::displayEmail($appointment);

        if (! filled($email)) {
            return 'No email address on this appointment.';
        }

        return null;
    }

    public function sendConfirmation(Appointment $appointment, ?string $recipientEmail = null): void
    {
        if ($appointment->status === AppointmentStatus::Canceled) {
            throw new RuntimeException('Canceled appointments cannot send confirmation email.');
        }

        $this->send($appointment, AppointmentEmailCopy::confirmation($appointment), 'confirmation', $recipientEmail);
    }

    public function sendReminder(Appointment $appointment, string $type, ?string $recipientEmail = null): void
    {
        if ($appointment->status === AppointmentStatus::Canceled) {
            throw new RuntimeException('Canceled appointments cannot send reminder email.');
        }

        $copy = match ($type) {
            SendAppointmentReminderSmsAction::TYPE_DAY_BEFORE => AppointmentEmailCopy::dayBeforeReminder($appointment),
            SendAppointmentReminderSmsAction::TYPE_HOURS_BEFORE => AppointmentEmailCopy::hoursBeforeReminder(
                $appointment,
                max(1, (int) ($appointment->reminder_hours_before ?? 1)),
            ),
            default => throw new RuntimeException('Unknown reminder type.'),
        };

        $this->send($appointment, $copy, $type, $recipientEmail);
    }

    public function sendCanceled(Appointment $appointment, ?string $recipientEmail = null): void
    {
        $this->send($appointment, AppointmentEmailCopy::canceled($appointment), 'canceled', $recipientEmail);
    }

    public function sendRescheduled(Appointment $appointment, ?string $previousWhen = null, ?string $recipientEmail = null): void
    {
        $this->send($appointment, AppointmentEmailCopy::rescheduled($appointment, $previousWhen), 'rescheduled', $recipientEmail);
    }

    /**
     * @param  array{subject: string, intro: string, lines: list<string>, kind: string}  $copy
     */
    private function send(Appointment $appointment, array $copy, string $idempotencySuffix, ?string $recipientEmail = null): void
    {
        $reason = $this->blockReason($appointment, $recipientEmail);
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }

        $email = strtolower(trim((string) (filled($recipientEmail) ? $recipientEmail : AppointmentBookingIdentity::displayEmail($appointment))));
        $shop = ShopMailBranding::shopName();

        $operationKey = 'appointment-'.$appointment->getKey().'-'.$idempotencySuffix;
        $conversation = $this->conversations->forEmail($email);
        $body = trim($copy['intro']."\n\n".implode("\n", $copy['lines']));
        $existing = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('metadata->idempotency_key', $operationKey)
            ->first();
        if ($existing !== null) {
            $status = strtolower(trim((string) ($existing->metadata['delivery'] ?? '')));
            if ($status !== '' && $status !== 'failed') {
                return;
            }
        }

        $message = $existing ?? $this->recorder->recordSystemEmail(
            $conversation,
            $email,
            $body !== '' ? $body : $copy['subject'],
            metadata: [
                'source' => 'appointment_email',
                'appointment_id' => $appointment->getKey(),
                'appointment_email_kind' => $copy['kind'],
                'idempotency_key' => $operationKey,
                'subject' => $copy['subject'],
                'delivery' => 'pending',
                'delivery_status' => 'pending',
            ],
        );

        $result = $this->mail->send(
            operation: TransactionalMailOperation::AppointmentSend->value,
            recipientEmail: $email,
            variables: [
                'shop_name' => $shop !== '' ? $shop : (string) (ShopSettings::current()->shop_name ?? 'Your shop'),
                'kind' => $copy['kind'],
                'subject' => $copy['subject'],
                'intro' => $copy['intro'],
                'lines' => $copy['lines'],
                'appointment_id' => (string) $appointment->getKey(),
            ],
            idempotencyKey: $operationKey,
            domainObjectType: 'appointment',
            domainObjectId: (string) $appointment->getKey(),
        );

        $metadata = array_merge($message->metadata ?? [], [
            'delivery' => $result->ok() ? $result->status : 'failed',
            'delivery_status' => $result->ok() ? $result->status : 'failed',
        ]);
        $message->forceFill(['metadata' => $metadata])->saveQuietly();

        if (! $result->ok()) {
            throw new RuntimeException($result->message ?? 'Email could not be sent.');
        }
    }
}
