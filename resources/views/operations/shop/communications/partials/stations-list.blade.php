@php
    /** @var array<string, mixed> $shop */
    $statusText = static fn (string $tone): string => match ($tone) {
        'success' => 'text-success',
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        default => 'text-secondary',
    };
    $activeStep = $shop['active_setup_step'] ?? null;
    $editStationId = (int) old('edit_workstation_id', 0);
@endphp

<section class="card" aria-labelledby="shop-comms-stations" data-shop-comms-stations>
    <div class="card-header">
        <h2 class="card-title" id="shop-comms-stations">Extensions</h2>
        <div class="card-actions text-secondary">{{ $shop['workstation_count'] ?? 0 }}</div>
    </div>

    @error('workstation')
        <div class="alert alert-danger m-2 mb-0" role="alert">{{ $message }}</div>
    @enderror

    <div class="card-body border-bottom">
        <label class="form-label" for="shop-extension-search">Search name or extension</label>
        <input id="shop-extension-search" type="search" class="form-control" placeholder="Search name or extension" disabled>
        <div class="small text-secondary mt-1">Extension search is not recorded on this page yet.</div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th>Ext.</th>
                    <th>Name</th>
                    <th>Status</th>
                    <th>Device</th>
                    <th>Ring group</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($shop['workstations'] as $station)
                    @php
                        $stationSummary = $station->currentOperatorLabel
                            ? $station->currentOperatorLabel.($station->primaryDeviceName ? ' · '.$station->primaryDeviceName : '')
                            : ($station->primaryDeviceName ?: 'No device attached');
                    @endphp
                    <tr>
                        <td>{{ $station->extensionNumber ?: 'Extension not recorded' }}</td>
                        <td>
                            @if ($station->primaryDeviceId)
                                <a href="{{ route('operations.shop.devices.show', $station->primaryDeviceId) }}">{{ $station->name }}</a>
                            @else
                                <div class="fw-bold">{{ $station->name }}</div>
                            @endif
                            <div class="small text-secondary">{{ $stationSummary }}</div>
                        </td>
                        <td class="{{ $statusText($station->stationStatusTone) }}">{{ $station->stationStatusLabel }}</td>
                        <td>{{ $station->primaryDeviceName ?: 'No device attached' }}</td>
                        <td>Ring group not recorded</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-secondary">No stations yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-body text-secondary">
        Showing {{ $shop['workstation_count'] ?? 0 }} {{ ($shop['workstation_count'] ?? 0) === 1 ? 'station' : 'stations' }}.
        Extension numbering not recorded.
    </div>

    @if ($activeStep !== 'workstation' || ($shop['workstation_count'] ?? 0) === 0)
        <details class="border-top">
            <summary class="card-body py-2 fw-medium">Add a Station</summary>
            <form method="POST" action="{{ route('operations.shop.workstations.store') }}" class="card-body pt-0">
                @csrf
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="visually-hidden" for="shop-add-station-name">Station Name</label>
                        <input
                            id="shop-add-station-name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            required
                            placeholder="Front Counter"
                            @class(['form-control', 'is-invalid' => $errors->has('name') && ! $editStationId])
                        >
                        @error('name')
                            @if (! $editStationId)
                                <div class="invalid-feedback">{{ $message }}</div>
                            @endif
                        @enderror
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="visually-hidden" for="shop-add-station-location">Location</label>
                        <input id="shop-add-station-location" type="text" name="location_label" value="{{ old('location_label') }}" placeholder="Location (Optional)" class="form-control">
                    </div>
                </div>
                <button type="submit" class="btn btn-sm mt-2">Add Station</button>
            </form>
        </details>
    @endif
</section>

<section class="card" data-shop-edit-extension>
    <div class="card-header">
        <h2 class="card-title">Edit extension</h2>
    </div>
    <div class="card-body">
        @if (($shop['workstation_count'] ?? 0) === 0)
            <p class="mb-2">No station is recorded, so the edit drawer cannot open.</p>
        @else
            <p class="mb-2">Station name and location stay on this page. Hosted extension details belong to ARK Shop.</p>
        @endif
        <dl class="datagrid mb-0">
            <div class="datagrid-item">
                <dt class="datagrid-title">Assigned employee</dt>
                <dd class="datagrid-content">Assigned employee not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Extension</dt>
                <dd class="datagrid-content">Extension not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Connected device</dt>
                <dd class="datagrid-content">Connected device not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Call settings</dt>
                <dd class="datagrid-content">Call settings not recorded</dd>
            </div>
        </dl>
    </div>
</section>

<section class="card" data-shop-extension-devices>
    <div class="card-header">
        <h2 class="card-title">Devices</h2>
    </div>
    <div class="card-body">
        @if (($shop['workstation_count'] ?? 0) === 0)
            <p class="mb-2">No station is recorded, so assigned devices cannot open.</p>
        @else
            <p class="mb-2">Attached station devices stay on the station page. Hosted desk-phone registration, browser calling, and voicemail sharing belong to ARK Shop.</p>
        @endif
        <dl class="datagrid mb-0">
            <div class="datagrid-item">
                <dt class="datagrid-title">Assigned devices</dt>
                <dd class="datagrid-content">Assigned devices not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Device registration</dt>
                <dd class="datagrid-content">Device registration not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">MAC address</dt>
                <dd class="datagrid-content">MAC address not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Browser calling</dt>
                <dd class="datagrid-content">Browser calling not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Incoming ring</dt>
                <dd class="datagrid-content">Incoming ring not recorded</dd>
            </div>
        </dl>
    </div>
</section>

<section class="card" data-shop-extension-call-handling>
    <div class="card-header">
        <h2 class="card-title">Call handling</h2>
    </div>
    <div class="card-body">
        @if (($shop['workstation_count'] ?? 0) === 0)
            <p class="mb-2">No station is recorded, so call handling cannot open.</p>
        @else
            <p class="mb-2">Station names stay on this page. Hosted ring duration, forwarding, voicemail routing, and working-hours call handling belong to ARK Shop.</p>
        @endif
        <dl class="datagrid mb-0">
            <div class="datagrid-item">
                <dt class="datagrid-title">Ring devices</dt>
                <dd class="datagrid-content">Ring devices not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Ring duration</dt>
                <dd class="datagrid-content">Ring duration not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Forward all calls</dt>
                <dd class="datagrid-content">Forward all calls not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">No answer</dt>
                <dd class="datagrid-content">No answer routing not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Busy</dt>
                <dd class="datagrid-content">Busy routing not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">All devices offline</dt>
                <dd class="datagrid-content">Offline routing not recorded</dd>
            </div>
            <div class="datagrid-item">
                <dt class="datagrid-title">Working hours</dt>
                <dd class="datagrid-content">Working hours not recorded</dd>
            </div>
        </dl>
    </div>
</section>

@if (($shop['workstation_count'] ?? 0) > 0)
    <details class="card" data-shop-comms-station-names>
        <summary class="card-header">
            <span class="card-title">Manage Station Names</span>
        </summary>
        <div class="list-group list-group-flush">
            @foreach ($shop['workstations'] as $station)
                <details class="list-group-item" @if ($editStationId === $station->workstationId) open @endif>
                    <summary class="fw-medium">
                        {{ $station->name }}
                    </summary>
                    <form
                        method="POST"
                        action="{{ route('operations.shop.workstations.update', $station->workstationId) }}"
                        class="mt-2"
                    >
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="edit_workstation_id" value="{{ $station->workstationId }}">
                        <div class="mb-2">
                            <label class="form-label" for="shop-station-{{ $station->workstationId }}-name">Name</label>
                            <input
                                id="shop-station-{{ $station->workstationId }}-name"
                                type="text"
                                name="name"
                                value="{{ old('edit_workstation_id') == $station->workstationId ? old('name', $station->name) : $station->name }}"
                                required
                                class="form-control"
                            >
                        </div>
                        <div class="mb-2">
                            <label class="form-label" for="shop-station-{{ $station->workstationId }}-location">Location <span class="text-secondary fw-normal">(optional)</span></label>
                            <input
                                id="shop-station-{{ $station->workstationId }}-location"
                                type="text"
                                name="location_label"
                                value="{{ old('edit_workstation_id') == $station->workstationId ? old('location_label', $station->rawLocationLabel) : ($station->rawLocationLabel ?? '') }}"
                                class="form-control"
                            >
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
                </details>
            @endforeach
        </div>
    </details>
@endif
