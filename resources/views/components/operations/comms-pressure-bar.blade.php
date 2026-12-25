@props([
    'pressure',
    'ui' => 'tabler',
])

@php
    $count = (int) ($pressure['count'] ?? 0);
    $summary = is_array($pressure['summary'] ?? null) ? $pressure['summary'] : [];
    $url = (string) ($pressure['attention_url'] ?? route('operations.index'));
    $live = (bool) ($pressure['has_live_calls'] ?? false);
@endphp

{{-- Ordinary attention is already in the header Inbox and the sidebar count; a page-level alert is for a live call. --}}
@if ($count > 0 && $live)
    <div class="container-fluid pt-3">
        <div class="alert alert-danger mb-0" role="status" aria-live="polite" data-ops-comms-pressure-bar="live">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="flex-fill">
                    <strong>Live call now</strong>
                    @if (($summary['breakdown_label'] ?? '') !== '')
                        <span class="text-secondary">· {{ $summary['breakdown_label'] }}</span>
                    @endif
                </div>
                <a href="{{ $url }}" class="btn btn-sm">Open Communications</a>
            </div>
        </div>
    </div>
@endif
