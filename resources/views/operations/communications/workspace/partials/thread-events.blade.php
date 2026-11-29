@php
    $eventDeliveries = $eventDeliveries ?? [];
    $eventNotes = $eventNotes ?? [];
    $eventKeys = $eventKeys ?? [];
    $lastDate = null;
@endphp
@foreach ($events as $event)
    @php
        $occurred = $event instanceof \App\Ark\Operations\Timeline\OperationalEventEntry
            ? $event->occurredAt
            : null;
        if ($occurred === null && is_array($event) && filled($event['occurred_at'] ?? null)) {
            try {
                $occurred = \Illuminate\Support\Carbon::parse($event['occurred_at']);
            } catch (\Throwable) {
                $occurred = null;
            }
        }
        $dateKey = $occurred?->timezone(config('app.display_timezone'))->toDateString();
        $showDate = $dateKey !== null && $dateKey !== $lastDate;
        if ($dateKey !== null) {
            $lastDate = $dateKey;
        }
    @endphp
    @if ($showDate)
        <div class="text-center text-secondary small mt-1" data-comms-date="{{ $dateKey }}">{{ $occurred->timezone(config('app.display_timezone'))->format('D, M j, Y') }}</div>
    @endif
    <div data-comms-entry="{{ $eventKeys[$loop->index] ?? '' }}">
    @if (is_array($event) && ($event['kind'] ?? '') === 'website_request')
        @include('operations.communications.workspace.partials.website-request-card', ['event' => $event])
    @elseif (is_array($event) && filled($event['call_session_id'] ?? null))
        @include('operations.communications.workspace.partials.call-event-card', ['event' => $event])
    @elseif ($event instanceof \App\Ark\Operations\Timeline\OperationalEventEntry)
        @include('operations.timeline.partials.event-bubble', [
            'event' => $event,
            'delivery' => $eventDeliveries[$loop->index] ?? null,
            'notes' => $eventNotes[$loop->index] ?? [],
        ])
    @else
        @php
            $direction = $event['direction'] ?? 'inbound';
        @endphp
        <div @class([
            'ark-comms-event-row d-flex min-w-0 w-100',
            'justify-content-end' => $direction === 'outbound',
            'justify-content-center' => in_array($direction, ['internal', 'system'], true),
        ])>
            <article
                @class([
                    'ark-comms-bubble-wrap chat-bubble px-3 py-2 min-w-0',
                    'chat-bubble-me' => $direction === 'outbound',
                    'bg-yellow-lt' => in_array($direction, ['internal', 'system'], true),
                ])
                data-comms-bubble="{{ $direction }}"
            >
                <div class="chat-bubble-title small text-secondary text-break">
                    {{ $event['direction_label'] ?? 'Message' }}
                    @if (filled($event['channel_label'] ?? null)) · {{ $event['channel_label'] }} @endif
                    @if (filled($event['occurred_at_label'] ?? null)) · {{ $event['occurred_at_label'] }} @endif
                </div>
                <div class="chat-bubble-body">
                    @if (filled($event['body'] ?? null) && ($event['body'] ?? '') !== '(attachment)')
                        <p class="mb-0 text-break" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $event['body'] }}</p>
                    @endif
                    @include('operations.communications.workspace.partials.message-media', [
                        'attachments' => $event['attachments'] ?? [],
                        'mediaUi' => 'tabler',
                    ])
                    @if (filled($event['context_label'] ?? null))
                        <div class="mt-1 small text-secondary text-break">{{ $event['context_label'] }}</div>
                    @endif
                    @php
                        $arrayDelivery = $eventDeliveries[$loop->index] ?? null;
                    @endphp
                    @if (is_array($arrayDelivery))
                        <div @class(['ark-comms-delivery small mt-1 text-break', 'text-danger' => $arrayDelivery['failed'], 'text-secondary' => ! $arrayDelivery['failed']]) data-comms-delivery="{{ $arrayDelivery['status'] }}">
                            @if ($arrayDelivery['failed'] && filled($arrayDelivery['guidance'] ?? null))
                                <span class="fw-medium">{{ $arrayDelivery['label'] }}</span> — {{ $arrayDelivery['guidance'] }}
                            @else
                                {{ $arrayDelivery['label'] }}@if (filled($arrayDelivery['at_label'] ?? null)) · {{ $arrayDelivery['at_label'] }}@endif
                            @endif
                        </div>
                    @endif
                </div>
            </article>
        </div>
    @endif
    </div>
@endforeach
