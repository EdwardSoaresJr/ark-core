<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Runtime\Http\SameOriginUrl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AppointmentStatusController
{
    public function __invoke(
        Request $request,
        Appointment $appointment,
        ApplyAppointmentStatus $applyStatus,
        RecipientRoutingResolver $recipients,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', Rule::enum(AppointmentStatus::class)],
        ]);

        $status = AppointmentStatus::from($data['status']);
        // Only an explicit `recipient=suggested` redirects the cancellation email; checked before anything changes.
        $suggested = $status === AppointmentStatus::Canceled
            ? $recipients->requestedSuggestion($request, $appointment, RoutingPurpose::Appointment)
            : null;
        $applyStatus->execute($appointment, $status, $request->user(), $suggested?->email);

        return redirect()
            ->to(SameOriginUrl::resolve(
                $request->input('redirect'),
                route('operations.appointments.show', $appointment),
            ))
            ->with('status', 'Appointment marked '.$status->label().'.');
    }
}
