<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Email the appointment confirmation. Goes to the booking email unless staff explicitly choose the suggested
 * scheduling contact (`recipient=suggested`); nothing is swapped silently. Email only - no text is sent here.
 */
class AppointmentConfirmationEmailController
{
    public function __invoke(
        Request $request,
        Appointment $appointment,
        AppointmentEmailDelivery $email,
        RecipientRoutingResolver $recipients,
    ): RedirectResponse {
        $suggested = $recipients->requestedSuggestion($request, $appointment, RoutingPurpose::Appointment);

        try {
            $email->sendConfirmation($appointment, $suggested?->email);
        } catch (RuntimeException $exception) {
            return redirect()
                ->route('operations.appointments.show', $appointment)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('operations.appointments.show', $appointment)
            ->with('status', 'Confirmation emailed to '.($suggested?->emailPreview() ?? AppointmentBookingIdentity::displayEmail($appointment)).'.');
    }
}
