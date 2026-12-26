@props([
    'callSessions',
    'timezone' => null,
])

@php
    $timezone = $timezone ?? \App\Ark\Operations\Settings\ShopDisplayTimezone::resolve();
    $recordingPlayback = app(\App\Ark\Operations\Telephony\CallRecordingPlayback::class);
@endphp

<div {{ $attributes->class(['list-group list-group-flush']) }}>
    @forelse ($callSessions as $callSession)
        <div class="list-group-item">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                <div>
                    <div class="fw-bold">
                        {{ $callSession->directionLabel() }}
                        @if ($callSession->repairOrder)
                            <span class="fw-normal text-secondary">· RO #{{ $callSession->repairOrder->repair_order_id }}</span>
                        @endif
                    </div>
                    <div class="small text-secondary">
                        {{ $callSession->started_at?->timezone($timezone)->format('M j, g:i A') ?? 'Unknown time' }}
                        · {{ $callSession->status->label() }}
                        @if ($callSession->owner)
                            · {{ $callSession->owner->name }}
                        @endif
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if ($recordingPlayback->urlFor($callSession, 'recording'))
                        <audio controls preload="none" style="max-width: 14rem">
                            <source src="{{ $recordingPlayback->urlFor($callSession, 'recording') }}" type="audio/mpeg">
                        </audio>
                    @elseif ($callSession->hasRecording())
                        <span class="small text-secondary">Recording on file</span>
                    @endif
                    @if ($recordingPlayback->urlFor($callSession, 'voicemail'))
                        <audio controls preload="none" style="max-width: 14rem">
                            <source src="{{ $recordingPlayback->urlFor($callSession, 'voicemail') }}" type="audio/mpeg">
                        </audio>
                    @elseif ($callSession->hasVoicemail())
                        <span class="small text-secondary">Voicemail on file</span>
                    @endif
                </div>
            </div>
            @if ($callSession->hasVoicemail() && ! $callSession->hasRecording())
                <p class="small text-warning mb-0 mt-1">Voicemail captured</p>
            @endif
        </div>
    @empty
        <div class="list-group-item text-secondary small">No calls recorded for this context yet.</div>
    @endforelse
</div>
