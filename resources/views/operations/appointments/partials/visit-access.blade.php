@if ($appointment->notes)
    <x-tabler.notice tone="warning" icon="info-circle" class="ark-notice--inset">{{ $appointment->notes }}</x-tabler.notice>
@else
    <x-tabler.notice tone="neutral" icon="info-circle" class="ark-notice--inset ark-notice--quiet">Access notes not recorded</x-tabler.notice>
@endif
