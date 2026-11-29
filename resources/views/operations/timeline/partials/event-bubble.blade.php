@php
    /** @var \App\Ark\Operations\Timeline\OperationalEventEntry $event */
    use App\Ark\Operations\Conversations\ConversationMessage;
    use App\Ark\Operations\Telephony\CallSession;

    $message = $event->subject instanceof ConversationMessage ? $event->subject : null;
    $body = filled($event->body) && $event->body !== '(attachment)' ? $event->body : null;
    $channelLabel = $event->metadata['channel_label'] ?? '';
    if ($message !== null
        && $message->relationLoaded('attachments')
        && $message->attachments->isNotEmpty()
        && $channelLabel === 'SMS') {
        $channelLabel = 'MMS';
    }
    $occurredLabel = $event->occurredAt->timezone(config('app.display_timezone'))->format('M j, g:i A');
    $delivery = isset($delivery) && is_array($delivery) ? $delivery : null;
    $notes = isset($notes) && is_array($notes) ? $notes : [];
    $subject = trim((string) (($message?->metadata ?? [])['subject'] ?? ''));
    $tone = $event->tone->value;
    $attachmentCount = $message !== null && $message->relationLoaded('attachments') ? $message->attachments->count() : 0;
    $recipient = $event->metadata['recipient_email'] ?? null;
    $documentLabel = $event->metadata['document_label'] ?? null;
    $kindLabel = match (true) {
        in_array($tone, ['internal', 'system'], true) => 'Internal note',
        filled($documentLabel) && $channelLabel === 'Email' => 'Document emailed',
        $channelLabel === 'MMS' => 'Picture message',
        $channelLabel === 'SMS' => 'Text message',
        $channelLabel !== '' => $channelLabel,
        default => null,
    };
    $isInternalNote = in_array($tone, ['internal', 'system'], true);
    $authorLabel = filled($event->actor) ? (string) $event->actor : 'Former staff';
    $detailLines = $isInternalNote
        ? []
        : array_values(array_filter([
            $kindLabel !== null && $attachmentCount > 0 ? $kindLabel.' with '.$attachmentCount.' '.str('attachment')->plural($attachmentCount) : $kindLabel,
            match (true) {
                $tone === 'shop' => 'Sent '.$occurredLabel.(filled($event->actor) ? ' by '.$event->actor : ''),
                default => 'Received '.$occurredLabel.(filled($event->actor) ? ' from '.$event->actor : ''),
            },
            filled($documentLabel) ? 'Document: '.$documentLabel : null,
            filled($recipient) ? 'To '.$recipient : null,
            filled($event->metadata['visit_label'] ?? null)
                ? 'About '.$event->metadata['visit_label'].(filled($event->metadata['visit_vehicle_label'] ?? null) ? ' · '.$event->metadata['visit_vehicle_label'] : '')
                : null,
            filled($event->metadata['imported_label'] ?? null) ? 'Imported from earlier records' : null,
            ($delivery['failed'] ?? false) ? 'Delivery: '.$delivery['label'].(filled($delivery['error_code'] ?? null) ? ' · Carrier error '.$delivery['error_code'] : '') : null,
        ]));
@endphp

@if ($event->subject instanceof CallSession)
    @include('operations.timeline.partials.call-event-bubble', ['event' => $event])
@else
    @php
        $direction = match ($event->tone->value) {
            'shop' => 'outbound',
            'internal', 'system' => 'internal',
            default => 'inbound',
        };
    @endphp

    <div
        @class([
            'ark-comms-event-row d-flex min-w-0 w-100',
            'justify-content-end' => $direction === 'outbound',
            'justify-content-center' => $direction === 'internal',
        ])
        @if (filled($event->metadata['platform_message_public_id'] ?? null))
            data-platform-message-id="{{ $event->metadata['platform_message_public_id'] }}"
        @endif
    >
        <div @class(['ark-comms-bubble-wrap d-flex flex-column min-w-0', 'align-items-end' => $direction === 'outbound'])>
        <article
            @class([
                'chat-bubble px-3 py-2 min-w-0',
                'chat-bubble-me' => $direction === 'outbound',
                'border border-yellow' => $direction === 'internal',
                'bg-yellow-lt' => $direction === 'internal',
            ])
            data-comms-bubble="{{ $direction }}"
            @if ($direction === 'internal') data-comms-internal-note @endif
            @if ($direction === 'internal') style="--tblr-bg-surface: var(--tblr-yellow-lt, rgba(247, 183, 49, 0.12));" @endif
        >
            <div @class(['chat-bubble-title small text-secondary', 'text-wrap' => $direction === 'internal'])>
                @if ($direction === 'internal')
                    {{-- Match Add internal note (btn-yellow): solid amber + high-contrast fg --}}
                    <span class="badge bg-yellow text-yellow-fg me-1" data-comms-internal-badge>Staff only</span>
                    <span data-comms-internal-kind>{{ $kindLabel ?? 'Internal note' }}</span>
                    · {{ $occurredLabel }}
                    · by <span data-comms-internal-author>{{ $authorLabel }}</span>
                @else
                    @if ($channelLabel !== '')
                        <span class="badge bg-secondary-lt me-1" data-comms-channel>{{ $channelLabel }}</span>
                    @endif
                    {{ $event->headline }}
                    @if (filled($event->metadata['visit_label'] ?? null))
                        · {{ $event->metadata['visit_label'] }}
                        @if (filled($event->metadata['visit_vehicle_label'] ?? null))
                            · {{ $event->metadata['visit_vehicle_label'] }}
                        @endif
                    @endif
                    · {{ $occurredLabel }}
                    @if (filled($event->metadata['imported_label'] ?? null))
                        · <span class="fw-medium">{{ $event->metadata['imported_label'] }}</span>
                    @endif
                @endif
            </div>
            <div @class(['chat-bubble-body', 'text-body' => $direction === 'internal'])>
                @if ($subject !== '')
                    <div class="fw-bold mb-1" data-comms-email-subject>{{ $subject }}</div>
                @endif
                @if (filled($body))
                    <p class="mb-0 text-body text-break" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $body }}</p>
                @endif
                @if ($message !== null)
                    @include('operations.conversations.partials.message-attachments', [
                        'message' => $message,
                        'mediaUi' => 'tabler',
                    ])
                @endif
                @include('operations.communications.workspace.partials.message-media', [
                    'attachments' => $event->metadata['attachments'] ?? [],
                    'mediaUi' => 'tabler',
                ])
                @if (filled($event->metadata['context_label'] ?? null))
                    <div class="mt-1 small text-secondary">{{ $event->metadata['context_label'] }}</div>
                @endif
                @if ($direction !== 'internal' && ($detailLines !== [] || ($event->links ?? []) !== []))
                    <details class="mt-1 small" data-comms-details>
                        <summary class="text-secondary">Details</summary>
                        <ul class="list-unstyled mb-0 mt-1">
                            @foreach ($detailLines as $bit)
                                <li>{{ $bit }}</li>
                            @endforeach
                            @foreach ($event->links as $linkLabel => $linkUrl)
                                <li>
                                    <a href="{{ $linkUrl }}">{{ is_string($linkLabel) ? $linkLabel : 'Open' }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </div>
        </article>
        @if ($delivery !== null)
            <div @class(['ark-comms-delivery small mt-1 px-1 text-break', 'text-danger' => $delivery['failed'], 'text-secondary' => ! $delivery['failed']]) data-comms-delivery="{{ $delivery['status'] }}">
                <x-tabler.icon :name="match (true) { $delivery['failed'] => 'circle-x', in_array($delivery['status'], ['delivered', 'read'], true) => 'circle-check', $delivery['status'] === 'sent' => 'check', default => 'clock' }" />
                @if ($delivery['failed'] && filled($delivery['guidance'] ?? null))
                    <span class="fw-medium">{{ $delivery['label'] }}</span> — {{ $delivery['guidance'] }}
                @else
                    {{ $delivery['label'] }}@if (filled($delivery['at_label'] ?? null)) · {{ $delivery['at_label'] }}@endif
                @endif
            </div>
        @endif
        @if ($notes !== [])
            <div class="d-flex flex-wrap gap-1 mt-1 px-1">
                @foreach ($notes as $note)
                    <span class="badge bg-{{ $note['tone'] }}-lt" @if (filled($note['title'])) title="{{ $note['title'] }}" @endif data-comms-message-note>{{ $note['label'] }}</span>
                @endforeach
            </div>
        @endif
        </div>
    </div>
@endif
