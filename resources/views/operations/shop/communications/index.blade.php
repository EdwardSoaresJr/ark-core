@php
    /** @var array<string, mixed> $shop */
    $phoneProvisioningAvailable = (bool) ($phoneProvisioningAvailable ?? false);

    $postureLabel = match ($shop['voice_posture']) {
        'setup' => 'Setup in progress',
        'certify' => 'Ready to connect',
        default => $shop['readiness_label'],
    };

    $postureTone = match ($shop['voice_posture']) {
        'setup' => 'muted',
        'certify' => 'success',
        default => $shop['readiness_tone'],
    };

    $postureStatus = match ($postureTone) {
        'success' => 'status-green',
        'warning' => 'status-yellow',
        'danger' => 'status-red',
        default => 'status-secondary',
    };

    $subtitle = $phoneProvisioningAvailable
        ? match ($shop['voice_posture']) {
            'setup' => 'Name the places where work happens - then plug in phones.',
            'certify' => 'Station setup is ready. Connect the device on the bench.',
            default => $shop['operator_question'],
        }
        : 'Name the places where work happens. Phone device provisioning belongs to ARK Shop.';
@endphp

<x-operations.app title="Stations &amp; Phones" ui="tabler">
    <x-tabler.page layout="focused" title="Phone System" pretitle="Stations & Phones" :subtitle="$subtitle">
        @if ($phoneProvisioningAvailable)
        <x-slot:actions>
            <span class="status {{ $postureStatus }}" data-shop-comms-posture="{{ $shop['voice_posture'] }}">
                <span class="status-dot" aria-hidden="true"></span>
                {{ $postureLabel }}
            </span>
        </x-slot:actions>
        @endif

        <p class="text-secondary d-md-none">{{ $subtitle }}</p>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->has('device') || $errors->has('mac_address') || $errors->has('name') || $errors->has('model') || $errors->has('extension'))
            <div class="alert alert-danger" role="alert">
                @foreach (['device', 'mac_address', 'name', 'model', 'workstation_id', 'extension'] as $field)
                    @error($field)
                        <div>{{ $message }}</div>
                    @enderror
                @endforeach
            </div>
        @endif

        @if ($phoneProvisioningAvailable && filled($shop['business_number_display']))
            <p class="text-secondary mb-3">
                Customer line <span class="fw-bold text-body">{{ $shop['business_number_display'] }}</span>
            </p>
        @endif

        <div class="d-flex flex-column gap-3" data-shop-extensions>
            <div class="btn-list" aria-label="Phone system sections">
                <span class="btn btn-sm">Overview</span>
                <span class="btn btn-sm btn-primary">Extensions</span>
            </div>
            @php
                $extensionRows = collect($shop['workstations'] ?? []);
                $readyCount = $extensionRows->filter(fn ($station) => $station->isReady)->count();
                $needsDeviceCount = $extensionRows->filter(fn ($station) => $station->deviceCount === 0)->count();
            @endphp
            <div class="row g-2" data-shop-extension-counts>
                <div class="col-6 col-md-3">
                    <div class="card"><div class="card-body"><div class="text-secondary">Total stations</div><div class="h2 mb-0">{{ $extensionRows->count() }}</div></div></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card"><div class="card-body"><div class="text-secondary">Ready</div><div class="h2 mb-0">{{ $readyCount }}</div></div></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card"><div class="card-body"><div class="text-secondary">Needs device</div><div class="h2 mb-0">{{ $needsDeviceCount }}</div></div></div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="card"><div class="card-body"><div class="text-secondary">On a call</div><div class="h2 mb-0">Not recorded</div></div></div>
                </div>
            </div>
            @if (! $phoneProvisioningAvailable)
                <div class="alert alert-secondary" role="status">
                    Physical workstations stay in Core. Hosted phone devices, SIP provisioning, and call routing belong to ARK Shop.
                </div>
                @include('operations.shop.communications.partials.stations-list', ['shop' => $shop])
            @elseif ($shop['voice_posture'] === 'setup')
                @include('operations.shop.communications.partials.voice-setup-workspace', ['shop' => $shop])
            @elseif ($shop['voice_posture'] === 'certify')
                @include('operations.shop.communications.partials.voice-certify-workspace', ['shop' => $shop])
            @else
                @include('operations.shop.communications.partials.voice-operate-workspace', ['shop' => $shop])
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
