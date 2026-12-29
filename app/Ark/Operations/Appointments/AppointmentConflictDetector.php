<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Scheduling\ScheduleBlock;
use App\Ark\Operations\Scheduling\ServiceTruck;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class AppointmentConflictDetector
{
    /**
     * Active appointments that overlap the same technician, workstation, or truck.
     *
     * @return Collection<int, Appointment>
     */
    public function conflicts(
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?int $technicianUserId,
        ?int $workstationId,
        ?int $ignoreAppointmentId = null,
        ?int $serviceTruckId = null,
    ): Collection {
        if ($technicianUserId === null && $workstationId === null && $serviceTruckId === null) {
            return collect();
        }

        $active = array_map(
            static fn (AppointmentStatus $status): string => $status->value,
            AppointmentStatus::activeToday(),
        );

        return Appointment::query()
            ->with('customer')
            ->whereIn('status', $active)
            ->when($ignoreAppointmentId !== null, fn ($query) => $query->whereKeyNot($ignoreAppointmentId))
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->where(function ($query) use ($technicianUserId, $workstationId, $serviceTruckId): void {
                $started = false;

                if ($technicianUserId !== null) {
                    $query->where('technician_user_id', $technicianUserId);
                    $started = true;
                }

                if ($workstationId !== null) {
                    if ($started) {
                        $query->orWhere('workstation_id', $workstationId);
                    } else {
                        $query->where('workstation_id', $workstationId);
                    }
                    $started = true;
                }

                if ($serviceTruckId !== null) {
                    if ($started) {
                        $query->orWhere('service_truck_id', $serviceTruckId);
                    } else {
                        $query->where('service_truck_id', $serviceTruckId);
                    }
                }
            })
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * Truck overlap, travel buffer, and blocked time are hard stops.
     * Existing bay and technician overlap stays a planning warning.
     */
    public function assertTruckAndBlocks(
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?int $technicianUserId,
        ?int $workstationId,
        ?int $serviceTruckId,
        ?int $ignoreAppointmentId = null,
    ): void {
        $errors = [];

        if ($serviceTruckId !== null) {
            $truck = ServiceTruck::query()->find($serviceTruckId);
            if ($truck === null || ! $truck->is_active || ! $truck->accepts_scheduled_work) {
                throw ValidationException::withMessages([
                    'service_truck_id' => 'Choose an active truck, or leave Unassigned.',
                ]);
            }

            $buffer = $truck->travelBufferMinutes();
            $windowStart = $startsAt->copy()->subMinutes($buffer);
            $windowEnd = $endsAt->copy()->addMinutes($buffer);

            $truckHits = Appointment::query()
                ->where('service_truck_id', $serviceTruckId)
                ->whereIn('status', array_map(
                    static fn (AppointmentStatus $status): string => $status->value,
                    AppointmentStatus::activeToday(),
                ))
                ->when($ignoreAppointmentId !== null, fn ($query) => $query->whereKeyNot($ignoreAppointmentId))
                ->where('starts_at', '<', $windowEnd)
                ->where('ends_at', '>', $windowStart)
                ->orderBy('starts_at')
                ->get();

            foreach ($truckHits as $hit) {
                $overlaps = $hit->starts_at < $endsAt && $hit->ends_at > $startsAt;
                $errors['service_truck_id'] = $overlaps
                    ? 'That truck is already booked at this time.'
                    : 'That truck needs '.$buffer.' minutes of travel time between stops.';
                break;
            }

            if ($this->blocked('truck', $serviceTruckId, $startsAt, $endsAt)) {
                $errors['service_truck_id'] = 'That truck is blocked at this time.';
            }
        }

        if ($workstationId !== null && $this->blocked('bay', $workstationId, $startsAt, $endsAt)) {
            $errors['workstation_id'] = 'That bay is blocked at this time.';
        }

        if ($technicianUserId !== null && $this->blocked('technician', $technicianUserId, $startsAt, $endsAt)) {
            $errors['technician_user_id'] = 'That technician is blocked at this time.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function blocked(string $type, int $resourceId, CarbonInterface $startsAt, CarbonInterface $endsAt): bool
    {
        if (! \App\Ark\Runtime\Database\SchemaPresence::hasTable('schedule_blocks')) {
            return false;
        }

        return ScheduleBlock::query()
            ->where('resource_type', $type)
            ->where('resource_id', $resourceId)
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt)
            ->exists();
    }
}
