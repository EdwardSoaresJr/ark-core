<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Booking\PendingAppointmentRequests;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Preferences\ScheduleBoardPreference;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AppointmentIndexController
{
    public function __invoke(Request $request): View
    {
        $timezone = ShopDisplayTimezone::resolve();
        $day = $request->filled('day')
            ? Carbon::parse((string) $request->string('day'), $timezone)->startOfDay()
            : ShopDisplayTimezone::now()->startOfDay();

        $view = ScheduleBoardPreference::resolve($request)->value;
        $lens = DayLens::parse($request->filled('lens') ? (string) $request->string('lens') : null);
        $allocate = WeekAllocate::parse($request->filled('allocate') ? (string) $request->string('allocate') : null);

        $usesBayColumns = $view === 'day' && ShopSettings::current()->serviceOperationMode()->usesBays();

        $workspace = app(SchedulingWorkspaceProjection::class)->resolve(
            $day,
            $view,
            $usesBayColumns ? 'workstation' : 'agenda',
            $request->user(),
            $usesBayColumns,
            $lens,
            $allocate,
        );

        $requestDayStatus = app(AppointmentRequestAvailabilityProjection::class)
            ->dayStatus($day->toDateString());

        return view('operations.appointments.index', [
            'workspace' => $workspace,
            'requestDayStatus' => $requestDayStatus,
            'bookingRequests' => app(PendingAppointmentRequests::class)->forSchedule($day),
        ]);
    }
}
