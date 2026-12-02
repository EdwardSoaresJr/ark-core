<?php

namespace App\Ark\Mobile\Http;

use App\Ark\Mobile\MobileAppointmentRowProjection;
use App\Ark\Mobile\MobileStaffAccess;
use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\ValidatesAppointments;
use App\Ark\Operations\OperationsFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MobileAppointmentUpdateController
{
    use ValidatesAppointments;

    public function __invoke(
        Request $request,
        Appointment $appointment,
        MobileStaffAccess $access,
        MobileAppointmentRowProjection $rows,
    ): JsonResponse {
        abort_unless($access->canManageAppointments($request->user()), 403);
        abort_unless(OperationsFeatures::appointmentsEnabled(), 404);

        if ($appointment->status === AppointmentStatus::Canceled) {
            abort(422, 'Canceled appointments cannot be edited.');
        }

        [$data, ] = $this->normalizeAppointmentInput(
            $this->validatedAppointment($request, $appointment),
            $request,
            $appointment,
        );

        unset($data['status'], $data['canceled_at'], $data['arrived_at']);

        $appointment->fill($data)->save();
        $appointment->load(['customer', 'vehicle', 'advisor', 'repairOrder']);

        return response()->json([
            'appointment' => $rows->present($appointment->fresh(), $request->user()),
            'message' => 'Appointment updated.',
        ]);
    }
}