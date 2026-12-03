<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Events\OperationalEventName;

/**
 * Applies appointment status changes with arrival / no-show evidence rules.
 *
 * arrived_at and no_show_at are evidence, not current state.
 * Never mutates RepairOrder workflow status.
 */
final class ApplyAppointmentStatus
{
    public function __construct(private readonly RecordAppointmentFact $facts) {}

    /** @param  ?string  $recipientEmail  Only an explicitly chosen recipient for the cancellation email; null keeps the booking email. */
    public function execute(Appointment $appointment, AppointmentStatus $status, ?\App\Models\User $actor = null, ?string $recipientEmail = null): void
    {
        $from = $appointment->status;
        $attributes = [
            'status' => $status,
            'canceled_at' => $status === AppointmentStatus::Canceled ? ($appointment->canceled_at ?? now()) : $appointment->canceled_at,
        ];

        if ($status === AppointmentStatus::Arrived && $appointment->arrived_at === null) {
            $attributes['arrived_at'] = now();
        }

        if ($status === AppointmentStatus::NoShow && $appointment->no_show_at === null) {
            $attributes['no_show_at'] = now();
        }

        $appointment->forceFill($attributes)->save();

        $this->facts->execute($appointment, $this->eventName($status), $actor, [
            'from_appointment_status' => $from->value,
        ]);

        if ($status === AppointmentStatus::Canceled) {
            $email = app(AppointmentEmailDelivery::class);
            if ($email->canSend($appointment, $recipientEmail)) {
                try {
                    $email->sendCanceled($appointment, $recipientEmail);
                } catch (\Throwable $exception) {
                    \Illuminate\Support\Facades\Log::warning('appointment_canceled_email_failed', [
                        'appointment_id' => $appointment->getKey(),
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        }
    }

    private function eventName(AppointmentStatus $status): OperationalEventName
    {
        return match ($status) {
            AppointmentStatus::Scheduled => OperationalEventName::AppointmentScheduled,
            AppointmentStatus::Confirmed => OperationalEventName::AppointmentConfirmed,
            AppointmentStatus::Arrived => OperationalEventName::AppointmentArrived,
            AppointmentStatus::Canceled => OperationalEventName::AppointmentCanceled,
            AppointmentStatus::NoShow => OperationalEventName::AppointmentNoShow,
            AppointmentStatus::Completed => OperationalEventName::AppointmentCompleted,
        };
    }
}
