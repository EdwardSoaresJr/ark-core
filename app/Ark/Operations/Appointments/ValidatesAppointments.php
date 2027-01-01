<?php

namespace App\Ark\Operations\Appointments;

use App\Ark\Operations\Booking\ServiceAddress;
use App\Ark\Operations\Booking\ServiceLocationType;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

trait ValidatesAppointments
{
    /**
     * @return array<string, mixed>
     */
    protected function appointmentRules(?Appointment $appointment = null): array
    {
        return [
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'advisor_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'technician_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'workstation_id' => ['nullable', 'integer', 'exists:workstations,id'],
            'service_truck_id' => ['nullable', 'integer', 'exists:service_trucks,id'],
            'repair_order_id' => ['nullable', 'integer', 'exists:repair_orders,id'],
            'repair_order_shop_number' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'starts_date' => ['nullable', 'date'],
            'starts_time' => ['nullable', 'date_format:H:i'],
            'ends_date' => ['nullable', 'date'],
            'ends_time' => ['nullable', 'date_format:H:i'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'estimated_labor_hours' => ['nullable', 'numeric', 'min:0.25', 'max:24'],
            'concern' => array_merge($appointment === null ? ['required'] : ['sometimes', 'required'], ['string', 'max:1000']),
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::enum(AppointmentStatus::class)],
            'service_location_type' => ['nullable', Rule::enum(ServiceLocationType::class)],
            'service_address' => ['nullable', 'array'],
            'service_address.line1' => ['nullable', 'string', 'max:255'],
            'service_address.line2' => ['nullable', 'string', 'max:255'],
            'service_address.city' => ['nullable', 'string', 'max:255'],
            'service_address.state' => ['nullable', 'string', 'max:32'],
            'service_address.postal_code' => ['nullable', 'string', 'max:32'],
            'service_address.notes' => ['nullable', 'string', 'max:500'],
            'service_address_line1' => ['nullable', 'string', 'max:255'],
            'service_address_line2' => ['nullable', 'string', 'max:255'],
            'service_address_city' => ['nullable', 'string', 'max:255'],
            'service_address_state' => ['nullable', 'string', 'max:32'],
            'service_address_postal_code' => ['nullable', 'string', 'max:32'],
            'service_address_notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatedAppointment(Request $request, ?Appointment $appointment = null): array
    {
        return $request->validate($this->appointmentRules($appointment));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    protected function normalizeAppointmentInput(array $data, Request $request, ?Appointment $appointment = null): array
    {
        if ($appointment !== null) {
            $data['starts_at'] ??= $appointment->starts_at?->toIso8601String();
            $data['ends_at'] ??= $appointment->ends_at?->toIso8601String();
            $data['concern'] ??= $appointment->concern;
        }

        $data = $this->mergeSplitDatetimes($data);

        if (! empty($data['repair_order_id'])) {
            $repairOrder = RepairOrder::query()->findOrFail((int) $data['repair_order_id']);
            $data['customer_id'] ??= $repairOrder->customer_id;
            $data['vehicle_id'] ??= $repairOrder->vehicle_id;
            unset($data['repair_order_shop_number']);
        } elseif (isset($data['repair_order_shop_number'])) {
            $repairOrder = RepairOrder::query()
                ->where('repair_order_id', $data['repair_order_shop_number'])
                ->firstOrFail();
            $data['repair_order_id'] = $repairOrder->id;
            unset($data['repair_order_shop_number']);
            $data['customer_id'] ??= $repairOrder->customer_id;
            $data['vehicle_id'] ??= $repairOrder->vehicle_id;
        } else {
            unset($data['repair_order_shop_number']);
        }

        unset($data['starts_date'], $data['starts_time'], $data['ends_date'], $data['ends_time'], $data['duration_minutes']);

        $customer = null;
        if (filled($data['customer_id'] ?? null)) {
            $customer = Customer::query()->find((int) $data['customer_id']);
        }

        if ($appointment !== null) {
            $snapshots = AppointmentBookingIdentity::snapshotForUpdate(
                $data,
                $appointment,
                $request->exists('contact_name'),
                $request->exists('contact_phone'),
                $request->exists('contact_email'),
            );
        } else {
            $snapshots = AppointmentBookingIdentity::snapshotForCreate($data, $customer);
        }

        $data['contact_name'] = $snapshots['contact_name'];
        $data['contact_phone'] = $snapshots['contact_phone'];
        $data['contact_email'] = $snapshots['contact_email'];

        if (! filled($data['customer_id'] ?? null)) {
            $data['customer_id'] = null;
        }

        if (! filled($data['lead_id'] ?? null)) {
            unset($data['lead_id']);
        }

        AppointmentBookingIdentity::assertValid($data, $customer);

        if (isset($data['vehicle_id'], $data['customer_id']) && filled($data['customer_id'])) {
            Vehicle::query()
                ->whereKey($data['vehicle_id'])
                ->where('customer_id', $data['customer_id'])
                ->firstOrFail();
        }

        if (! isset($data['status'])) {
            $data['status'] = AppointmentStatus::Scheduled;
        } elseif (is_string($data['status'])) {
            $data['status'] = AppointmentStatus::from($data['status']);
        }

        $data = app(AppointmentScheduleGuard::class)->assertSchedulable($data, $appointment);
        $warnings = $data['_schedule_warnings'] ?? [];
        unset($data['_schedule_warnings']);

        $data = $this->normalizeServiceLocation($data, $request, $appointment);

        return [$data, $warnings];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeServiceLocation(array $data, Request $request, ?Appointment $appointment = null): array
    {
        $touched = $request->exists('service_location_type')
            || $request->exists('service_address')
            || $request->hasAny([
                'service_address_line1',
                'service_address_line2',
                'service_address_city',
                'service_address_state',
                'service_address_postal_code',
                'service_address_notes',
            ]);

        if (! $touched) {
            if ($appointment !== null) {
                unset($data['service_location_type'], $data['service_address']);
            }

            foreach ([
                'service_address_line1',
                'service_address_line2',
                'service_address_city',
                'service_address_state',
                'service_address_postal_code',
                'service_address_notes',
            ] as $key) {
                unset($data[$key]);
            }

            return $data;
        }

        $address = is_array($data['service_address'] ?? null) ? $data['service_address'] : [];
        foreach ([
            'line1' => 'service_address_line1',
            'line2' => 'service_address_line2',
            'city' => 'service_address_city',
            'state' => 'service_address_state',
            'postal_code' => 'service_address_postal_code',
            'notes' => 'service_address_notes',
        ] as $key => $input) {
            if (array_key_exists($input, $data)) {
                $address[$key] = $data[$input];
            }
        }

        foreach ([
            'service_address_line1',
            'service_address_line2',
            'service_address_city',
            'service_address_state',
            'service_address_postal_code',
            'service_address_notes',
        ] as $key) {
            unset($data[$key]);
        }
        unset($data['service_address']);

        $type = $data['service_location_type'] ?? null;
        if ($type === null || $type === '') {
            $type = null;
        } elseif (is_string($type)) {
            $type = ServiceLocationType::from($type);
        }

        if ($type === null || $type === ServiceLocationType::Shop) {
            $data['service_location_type'] = $type === ServiceLocationType::Shop ? ServiceLocationType::Shop : null;
            $data['service_address'] = null;

            return $data;
        }

        $normalizedAddress = ServiceAddress::normalize($address);
        if ($normalizedAddress === null || trim((string) ($normalizedAddress['line1'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'service_address_line1' => 'Street is required for on-site service.',
                'service_address.line1' => 'Street is required for on-site service.',
            ]);
        }

        $data['service_location_type'] = $type;
        $data['service_address'] = $normalizedAddress;

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeSplitDatetimes(array $data): array
    {
        if (filled($data['starts_date'] ?? null) && filled($data['starts_time'] ?? null) && trim((string) $data['starts_time']) !== '') {
            $data['starts_at'] = $data['starts_date'].'T'.$data['starts_time'];
        }

        if (filled($data['ends_date'] ?? null) && filled($data['ends_time'] ?? null)) {
            $data['ends_at'] = $data['ends_date'].'T'.$data['ends_time'];
        }

        if (! filled($data['starts_at'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'starts_at' => 'Appointment day and time are required.',
                'starts_time' => 'Choose an exact appointment time.',
            ]);
        }

        $durationMinutes = isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null;
        if ($durationMinutes !== null && $durationMinutes > 0) {
            $durationMinutes = AppointmentSlotMinutes::snapDurationMinutes($durationMinutes);
            $start = \Illuminate\Support\Carbon::parse((string) $data['starts_at']);
            $data['ends_at'] = $start->copy()->addMinutes($durationMinutes)->format('Y-m-d\TH:i');
        }

        if (! filled($data['ends_at'] ?? null)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'duration_minutes' => 'Suggested appointment length is required.',
            ]);
        }

        if (strtotime((string) $data['ends_at']) <= strtotime((string) $data['starts_at'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'duration_minutes' => 'Suggested length must be greater than zero.',
            ]);
        }

        return $data;
    }
}
