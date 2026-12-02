@php
    use Illuminate\Support\Str;

    /** Quiet staff-only chips for pinned scoped notes. Never rendered on portal, PDF, or customer documents. */
    $pinnedAlerts = isset($repairOrder)
        ? app(\App\Ark\Operations\ScopedNotes\Queries\ScopedNotesQuery::class)->pinnedAlertsForRepairOrder($repairOrder)
        : collect();
@endphp
@if ($pinnedAlerts->isNotEmpty())
    <div class="card-footer py-2" data-scoped-note-alerts>
        <div class="d-flex flex-wrap align-items-start gap-2">
            <span class="subheader d-inline-flex align-items-center gap-1 flex-shrink-0">
                <x-tabler.icon name="pin" />
                Pinned notes
            </span>
            @foreach ($pinnedAlerts as $entry)
                <span
                    class="badge bg-secondary-lt text-wrap text-start fw-normal"
                    title="{{ $entry->originLabel() }}"
                    data-scoped-note-alert="{{ $entry->note->id }}"
                >
                    <span class="fw-bold">{{ $entry->originLabel() }}:</span>
                    {{ Str::limit(preg_replace('/\s+/u', ' ', $entry->body()), 140) }}
                </span>
            @endforeach
        </div>
    </div>
@endif
