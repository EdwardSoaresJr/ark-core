@php
    $mode = $settings->serviceOperationMode();
    $trucks = $serviceTrucks ?? collect();
    $blocks = $scheduleBlocks ?? collect();
    $bays = $scheduleBays ?? collect();
    $technicians = $scheduleTechnicians ?? collect();
@endphp

<form method="POST" action="{{ route('operations.settings.shop.service-operations.update') }}" class="mb-4" style="max-width: 40rem">
    @csrf
    @method('PATCH')
    <div class="mb-3">
        <label class="form-label" for="service-operation-mode">How this shop schedules work</label>
        <select id="service-operation-mode" name="service_operation_mode" class="form-select">
            @foreach (\App\Ark\Operations\Scheduling\ServiceOperationMode::cases() as $option)
                <option value="{{ $option->value }}" @selected(old('service_operation_mode', $mode->value) === $option->value)>{{ $option->label() }}</option>
            @endforeach
        </select>
        <div class="form-hint">Existing shops stay on bays until this is changed. A truck is a resource inside this shop.</div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="service-travel-buffer">Travel buffer between mobile stops (minutes)</label>
        <input id="service-travel-buffer" type="number" min="0" max="240" name="service_travel_buffer_minutes" value="{{ old('service_travel_buffer_minutes', $settings->travelBufferMinutes()) }}" class="form-control">
    </div>
    <button type="submit" class="btn btn-primary">Save service operations</button>
</form>

@php
    $dashboardSchedule = \App\Ark\Operations\Scheduling\DashboardResourceSchedule::current();
    $customNames = '';
    foreach ($dashboardSchedule['groups'] as $dashboardGroup) {
        if (($dashboardGroup['kind'] ?? '') === 'custom') {
            $customNames = implode("\n", array_column($dashboardGroup['resources'] ?? [], 'name'));
        }
    }
@endphp
<form method="POST" action="{{ route('operations.settings.shop.dashboard-schedule.update') }}" class="mb-4" style="max-width: 48rem">
    @csrf
    @method('PATCH')
    <h3 class="mb-2">Dashboard schedule</h3>
    <p class="text-secondary">Choose which resource groups appear on the shop dashboard. Existing bays and trucks stay in place until you hide a group.</p>
    <div class="mb-3">
        <label class="form-label" for="dashboard-default-view">Default dashboard view</label>
        <select id="dashboard-default-view" name="default_view" class="form-select">
            @foreach ($dashboardSchedule['groups'] as $dashboardGroup)
                <option value="{{ $dashboardGroup['key'] }}" @selected($dashboardSchedule['default_view'] === $dashboardGroup['key'])>{{ $dashboardGroup['label'] }}</option>
            @endforeach
        </select>
    </div>
    @foreach ($dashboardSchedule['groups'] as $index => $dashboardGroup)
        <input type="hidden" name="groups[{{ $index }}][key]" value="{{ $dashboardGroup['key'] }}">
        <input type="hidden" name="groups[{{ $index }}][kind]" value="{{ $dashboardGroup['kind'] }}">
        <div class="row g-2 align-items-end mb-2">
            <div class="col-sm-5">
                <label class="form-label" for="dashboard-group-label-{{ $index }}">Group name</label>
                <input id="dashboard-group-label-{{ $index }}" name="groups[{{ $index }}][label]" value="{{ $dashboardGroup['label'] }}" required maxlength="80" class="form-control">
            </div>
            <div class="col-sm-3">
                <label class="form-label" for="dashboard-group-order-{{ $index }}">Order</label>
                <input id="dashboard-group-order-{{ $index }}" name="groups[{{ $index }}][order]" type="number" min="0" max="1000" value="{{ $dashboardGroup['order'] }}" class="form-control">
            </div>
            <div class="col-sm-4">
                <input type="hidden" name="groups[{{ $index }}][visible]" value="0">
                <label class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="groups[{{ $index }}][visible]" value="1" @checked($dashboardGroup['visible'])>
                    <span class="form-check-label">Show on dashboard</span>
                </label>
            </div>
        </div>
    @endforeach
    <div class="mb-3">
        <label class="form-label" for="dashboard-custom-resources">Owner-defined resources, one name per line</label>
        <textarea id="dashboard-custom-resources" name="custom_resources" rows="3" class="form-control" placeholder="Alignment rack">{{ old('custom_resources', $customNames) }}</textarea>
        <div class="form-hint">Fleet customer accounts and vehicles stay separate from these schedulable resources.</div>
    </div>
    <button type="submit" class="btn btn-primary">Save dashboard schedule</button>
</form>

@if ($mode->usesTrucks())
    <h3 class="mb-2">Trucks</h3>
    <form method="POST" action="{{ route('operations.settings.shop.service-trucks.store') }}" class="row g-2 align-items-end mb-3" style="max-width: 40rem">
        @csrf
        <div class="col-sm-6">
            <label class="form-label" for="service-truck-name">Truck name</label>
            <input id="service-truck-name" name="name" required maxlength="120" class="form-control">
        </div>
        <div class="col-sm-3">
            <label class="form-label" for="service-truck-buffer">Buffer</label>
            <input id="service-truck-buffer" name="travel_buffer_minutes" type="number" min="0" max="240" class="form-control" placeholder="Shop default">
        </div>
        <div class="col-sm-3">
            <button type="submit" class="btn btn-outline-primary">Add truck</button>
        </div>
    </form>
    @forelse ($trucks as $truck)
        <form method="POST" action="{{ route('operations.settings.shop.service-trucks.update', $truck) }}" class="row g-2 align-items-end mb-2" style="max-width: 40rem">
            @csrf
            @method('PATCH')
            <div class="col-sm-5">
                <input name="name" value="{{ $truck->name }}" required maxlength="120" class="form-control" aria-label="Truck name">
            </div>
            <div class="col-sm-3">
                <input name="travel_buffer_minutes" type="number" min="0" max="240" value="{{ $truck->travel_buffer_minutes }}" class="form-control" aria-label="Travel buffer" placeholder="Shop default">
            </div>
            <div class="col-sm-2">
                <label class="form-check mb-0">
                    <input type="hidden" name="accepts_scheduled_work" value="0">
                    <input class="form-check-input" type="checkbox" name="accepts_scheduled_work" value="1" @checked($truck->accepts_scheduled_work)>
                    <span class="form-check-label">Scheduled</span>
                </label>
            </div>
            <div class="col-sm-2">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Save</button>
            </div>
        </form>
    @empty
        <p class="text-secondary">No trucks yet. Adding a truck does not create a location.</p>
    @endforelse
@endif

<h3 class="mb-2 mt-4">Blocked time</h3>
<form method="POST" action="{{ route('operations.settings.shop.schedule-blocks.store') }}" class="row g-2 align-items-end mb-3" style="max-width: 48rem">
    @csrf
    <div class="col-sm-3">
        <label class="form-label" for="block-resource-type">Resource</label>
        <select id="block-resource-type" name="resource_type" class="form-select">
            @if ($mode->usesBays())
                <option value="bay">Bay</option>
            @endif
            @if ($mode->usesTrucks())
                <option value="truck">Truck</option>
            @endif
            <option value="technician">Technician</option>
        </select>
    </div>
    <div class="col-sm-3">
        <label class="form-label" for="block-resource-id">Name</label>
        <select id="block-resource-id" name="resource_id" required class="form-select">
            <option value="">Choose a name</option>
            @if ($mode->usesBays())
                @foreach ($bays as $bay)
                    <option value="{{ $bay->id }}" data-resource-type="bay">{{ $bay->displayLocation() }}</option>
                @endforeach
            @endif
            @if ($mode->usesTrucks())
                @foreach ($trucks as $truck)
                    <option value="{{ $truck->id }}" data-resource-type="truck">{{ $truck->name }}</option>
                @endforeach
            @endif
            @foreach ($technicians as $technician)
                <option value="{{ $technician->id }}" data-resource-type="technician">{{ $technician->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-sm-3">
        <label class="form-label" for="block-starts">Starts</label>
        <input id="block-starts" name="starts_at" type="datetime-local" required class="form-control">
    </div>
    <div class="col-sm-3">
        <label class="form-label" for="block-ends">Ends</label>
        <input id="block-ends" name="ends_at" type="datetime-local" required class="form-control">
    </div>
    <div class="col-12">
        <label class="form-label" for="block-reason">Reason</label>
        <input id="block-reason" name="reason" maxlength="255" class="form-control">
    </div>
    <div class="col-12">
        <button type="submit" class="btn btn-outline-primary">Block time</button>
    </div>
</form>
@forelse ($blocks as $block)
    <div class="d-flex justify-content-between align-items-center border rounded px-3 py-2 mb-2" style="max-width: 48rem">
        <span>{{ $block->resourceLabel() }} · {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($block->starts_at, 'D g:ia') }} – {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($block->ends_at, 'g:ia') }}@if ($block->reason) · {{ $block->reason }}@endif</span>
        <form method="POST" action="{{ route('operations.settings.shop.schedule-blocks.destroy', $block) }}">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-sm btn-outline-secondary">Remove</button>
        </form>
    </div>
@empty
    <p class="text-secondary mb-0">No blocked time.</p>
@endforelse
<script>
    (() => {
        const type = document.getElementById('block-resource-type');
        const name = document.getElementById('block-resource-id');
        if (!type || !name) return;
        const sync = () => {
            const selected = type.value;
            [...name.options].forEach((option) => {
                if (!option.value) {
                    option.hidden = false;
                    return;
                }
                option.hidden = option.dataset.resourceType !== selected;
            });
            const current = name.selectedOptions[0];
            if (current && current.value && current.dataset.resourceType !== selected) {
                name.value = '';
            }
        };
        type.addEventListener('change', sync);
        sync();
    })();
</script>
