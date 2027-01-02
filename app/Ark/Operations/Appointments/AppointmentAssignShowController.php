<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Settings\ShopDisplayTimezone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class AppointmentAssignShowController
{
    public function __invoke(Request $request, Appointment $appointment, SchedulingWorkspaceProjection $projection): View
    {
        $appointment->loadMissing(['customer', 'vehicle', 'technician', 'serviceTruck', 'workstation']);
        $day = ShopDisplayTimezone::present($appointment->starts_at)->startOfDay();
        $workspace = $projection->resolve(
            $day,
            'day',
            'agenda',
            $request->user(),
            false,
            null,
            null,
        );

        return view('operations.appointments.assign', [
            'appointment' => $appointment,
            'assignOptions' => $workspace['assign_options'] ?? ['technicians' => [], 'workstations' => [], 'trucks' => []],
            'dayCards' => $workspace['cards'] ?? [],
            'openTime' => $workspace['open_time'] ?? '08:00',
            'gridMinutes' => $workspace['grid_minutes'] ?? 540,
            'focusDate' => $workspace['focus_date'] ?? $day->toDateString(),
        ]);
    }
}
