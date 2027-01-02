<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Operations\Appointments\AppointmentStaffOptions;
use App\Ark\Operations\Scheduling\ScheduleBlock;
use App\Ark\Operations\Scheduling\ServiceOperationMode;
use App\Ark\Operations\Scheduling\ServiceTruck;
use App\Ark\Operations\Workstations\Workstation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServiceOperationsSettingsController
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'service_operation_mode' => ['required', Rule::enum(ServiceOperationMode::class)],
            'service_travel_buffer_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);

        $settings = ShopSettings::current();
        $settings->forceFill([
            'service_operation_mode' => $data['service_operation_mode'] instanceof ServiceOperationMode
                ? $data['service_operation_mode']->value
                : (string) $data['service_operation_mode'],
            'service_travel_buffer_minutes' => (int) $data['service_travel_buffer_minutes'],
        ])->save();
        ShopSettings::forgetCurrent();

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Service operations saved.');
    }

    public function updateDashboardSchedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_view' => ['required', 'string', 'max:40'],
            'groups' => ['required', 'array'],
            'groups.*.key' => ['required', 'string', 'max:40'],
            'groups.*.kind' => ['required', 'string', 'max:40'],
            'groups.*.label' => ['required', 'string', 'max:80'],
            'groups.*.visible' => ['nullable', 'boolean'],
            'groups.*.order' => ['required', 'integer', 'min:0', 'max:1000'],
            'custom_resources' => ['nullable', 'string', 'max:2000'],
        ]);

        $groups = [];
        foreach ($data['groups'] as $group) {
            $groups[] = [
                'key' => $group['key'],
                'kind' => $group['kind'],
                'label' => $group['label'],
                'visible' => (bool) ($group['visible'] ?? false),
                'order' => (int) $group['order'],
                'resources' => [],
            ];
        }
        $customNames = preg_split('/\r\n|\r|\n/', (string) ($data['custom_resources'] ?? '')) ?: [];
        foreach ($groups as $index => $group) {
            if ($group['kind'] === 'custom') {
                $groups[$index]['resources'] = array_values(array_filter(array_map('trim', $customNames)));
            }
        }

        \App\Ark\Operations\Scheduling\DashboardResourceSchedule::save([
            'default_view' => $data['default_view'],
            'groups' => $groups,
        ]);

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Dashboard schedule saved.');
    }

    public function storeTruck(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'travel_buffer_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
        ]);

        $locationsBefore = Workstation::query()->count();
        $settingsId = ShopSettings::current()->id;

        ServiceTruck::query()->create([
            'shop_settings_id' => $settingsId,
            'name' => trim($data['name']),
            'is_active' => true,
            'accepts_scheduled_work' => true,
            'travel_buffer_minutes' => array_key_exists('travel_buffer_minutes', $data) && $data['travel_buffer_minutes'] !== null
                ? (int) $data['travel_buffer_minutes']
                : null,
        ]);

        if (Workstation::query()->count() !== $locationsBefore) {
            abort(500, 'Adding a truck must not change shop locations.');
        }

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Truck added.');
    }

    public function updateTruck(Request $request, ServiceTruck $truck): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'accepts_scheduled_work' => ['nullable', 'boolean'],
            'travel_buffer_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
        ]);

        $truck->forceFill([
            'name' => trim($data['name']),
            'accepts_scheduled_work' => $request->boolean('accepts_scheduled_work'),
            'travel_buffer_minutes' => array_key_exists('travel_buffer_minutes', $data) && $data['travel_buffer_minutes'] !== null && $data['travel_buffer_minutes'] !== ''
                ? (int) $data['travel_buffer_minutes']
                : null,
        ])->save();

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Truck saved.');
    }

    public function storeBlock(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'resource_type' => ['required', Rule::in(['truck', 'bay', 'technician'])],
            'resource_id' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->assertBlockResource((string) $data['resource_type'], (int) $data['resource_id']);

        ScheduleBlock::query()->create([
            'shop_settings_id' => ShopSettings::current()->id,
            'resource_type' => $data['resource_type'],
            'resource_id' => (int) $data['resource_id'],
            'starts_at' => ShopDisplayTimezone::parseLocal((string) $data['starts_at'])->utc(),
            'ends_at' => ShopDisplayTimezone::parseLocal((string) $data['ends_at'])->utc(),
            'reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null,
        ]);

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Blocked time saved.');
    }

    public function destroyBlock(ScheduleBlock $block): RedirectResponse
    {
        $block->delete();

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'service-operations'])
            ->with('status', 'Blocked time removed.');
    }

    private function assertBlockResource(string $type, int $id): void
    {
        $mode = ShopSettings::current()->serviceOperationMode();
        $exists = match ($type) {
            'bay' => $mode->usesBays() && Workstation::query()
                ->whereKey($id)
                ->where('is_active', true)
                ->where('accepts_scheduled_work', true)
                ->exists(),
            'truck' => $mode->usesTrucks() && ServiceTruck::query()
                ->whereKey($id)
                ->where('is_active', true)
                ->exists(),
            'technician' => app(AppointmentStaffOptions::class)->technicians()
                ->contains(fn ($technician): bool => (int) $technician->id === $id),
            default => false,
        };

        if (! $exists) {
            throw ValidationException::withMessages([
                'resource_id' => 'Choose a bay, truck, or technician by name.',
            ]);
        }
    }
}
