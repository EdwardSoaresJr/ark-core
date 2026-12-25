@php
    /** @var \App\Ark\Operations\Timeline\OperationalEventEntry $event */
    use App\Ark\Operations\Conversations\ConversationMessage;
    use App\Ark\Operations\Telephony\CallSession;
    use App\Ark\Operations\Timeline\OperationalEventKind;
    use App\Ark\Operations\Timeline\OperationalEventSource;

    $message = $event->subject instanceof ConversationMessage ? $event->subject : null;
    $body = filled($event->body) && $event->body !== '(attachment)' ? $event->body : null;
    $isWorkflowActivity = in_array($event->source, [
        OperationalEventSource::OperationalEvent,
        OperationalEventSource::Approval,
    ], true);
    $channelLabel = trim((string) ($event->metadata['channel_label'] ?? ''));
    if (! $isWorkflowActivity && $channelLabel === '') {
        $channelLabel = match ($event->kind) {
            OperationalEventKind::Sms => 'SMS',
            OperationalEventKind::Email => 'Email',
            OperationalEventKind::Messenger => 'Messenger',
            OperationalEventKind::Call,
            OperationalEventKind::MissedCall,
            OperationalEventKind::Voicemail,
            OperationalEventKind::SessionActivity,
            OperationalEventKind::Recording => 'Phone',
            OperationalEventKind::Portal,
            OperationalEventKind::PortalActivity,
            OperationalEventKind::EstimateViewed,
            OperationalEventKind::EstimateSent,
            OperationalEventKind::Approval,
            OperationalEventKind::Inspection,
            OperationalEventKind::Payment => 'Portal',
            OperationalEventKind::InternalNote => 'Internal',
            default => match ((string) ($event->metadata['hub_filter'] ?? '')) {
                'text' => 'SMS',
                'email' => 'Email',
                'call' => 'Phone',
                'portal' => 'Portal',
                'messenger' => 'Messenger',
                default => '',
            },
        };
    }
    if ($isWorkflowActivity) {
        $channelLabel = '';
    }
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
    $visitAbout = filled($event->metadata['visit_label'] ?? null)
        ? 'About '.$event->metadata['visit_label'].(filled($event->metadata['visit_vehicle_label'] ?? null) ? ' · '.$event->metadata['visit_vehicle_label'] : '')
        : null;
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
    $providerSid = $message?->providerMessageSid();
    $providerDetail = filled($delivery['detail'] ?? null) ? (string) $delivery['detail'] : null;
    $providerGuidance = filled($delivery['guidance'] ?? null) ? (string) $delivery['guidance'] : null;
    $deliveryFailed = (bool) ($delivery['failed'] ?? false);
    $failureDetail = $deliveryFailed
        ? (filled($providerDetail) ? $providerDetail : (filled($providerGuidance) ? $providerGuidance : null))
        : null;
    // Details only for information that is not already on the compact metadata line.
    // A provider SID alone must never open an accordion on ordinary SMS/MMS.
    // Workflow activity never uses a Technical details accordion for visit attribution.
    $detailLines = ($isInternalNote || $isWorkflowActivity)
        ? []
        : array_values(array_filter([
            $kindLabel !== null && $attachmentCount > 0
                ? $kindLabel.' with '.$attachmentCount.' '.str('attachment')->plural($attachmentCount)
                : ($kindLabel !== null && filled($documentLabel) ? $kindLabel : null),
            filled($documentLabel) ? 'Document: '.$documentLabel : null,
            filled($recipient) ? 'To '.$recipient : null,
            filled($event->metadata['context_label'] ?? null) ? (string) $event->metadata['context_label'] : null,
            $visitAbout,
            filled($event->metadata['imported_label'] ?? null) ? 'Imported from earlier records' : null,
            $failureDetail,
            // SID is diagnostic context for failures / other meaningful extras only.
            ($failureDetail !== null || filled($documentLabel) || filled($recipient) || filled($visitAbout) || ($event->links ?? []) !== [])
                && filled($providerSid)
                    ? 'Provider SID '.$providerSid
                    : null,
        ]));
    $hasExtraDetails = $detailLines !== [] || (! $isWorkflowActivity && ($event->links ?? []) !== []);
    $directionWord = match ($tone) {
        'shop' => 'Outgoing',
        'customer' => 'Incoming',
        default => null,
    };
    $compactActivityHeadline = ! $isWorkflowActivity
        && $body === null
        && $message === null
        && filled($event->headline)
        && ! in_array($tone, ['internal', 'system'], true);
    $metaParts = $isWorkflowActivity
        ? array_values(array_filter([
            $event->headline,
            $occurredLabel,
            filled($event->actor) ? 'by '.(string) $event->actor : null,
        ], fn (?string $part): bool => filled($part)))
        : array_values(array_filter([
            $channelLabel !== '' ? $channelLabel : null,
            $directionWord,
            $occurredLabel,
            $tone === 'shop' && filled($event->actor) ? 'by '.(string) $event->actor : null,
            $tone === 'shop' && is_array($delivery) ? (string) ($delivery['label'] ?? '') : null,
            filled($event->metadata['imported_label'] ?? null) ? (string) $event->metadata['imported_label'] : null,
        ], fn (?string $part): bool => filled($part)));
    $viewer = auth()->user();
    $tombstone = $message !== null
        ? \App\Ark\Operations\Conversations\ConversationMessageTombstone::present($message, $viewer)
        : ['is_deleted' => false, 'is_purged' => false, 'label' => '', 'show_reason' => false, 'reason' => null, 'can_restore' => false, 'can_request_purge' => false];
    $canSoftDelete = $message !== null
        && ! ($tombstone['is_deleted'] ?? false)
        && $viewer !== null
        && $viewer->can(\App\Ark\Runtime\Authorization\ArkCapability::CommunicationsSoftDelete->value);
@endphp


@if ($event->subject instanceof CallSession)
    @include('operations.timeline.partials.call-event-bubble', ['event' => $event])
@else
    @php
        $direction = match (true) {
            $isWorkflowActivity => 'workflow',
            $event->tone->value === 'shop' => 'outbound',
            in_array($event->tone->value, ['internal', 'system'], true) => 'internal',
            default => 'inbound',
        };
    @endphp

    <div
        @class([
            'ark-comms-event-row d-flex min-w-0 w-100',
            'justify-content-end' => $direction === 'outbound',
            'justify-content-center' => in_array($direction, ['internal', 'workflow'], true),
        ])
        @if (filled($event->metadata['message_id'] ?? null))
            data-message-id="{{ $event->metadata['message_id'] }}"
            id="msg-{{ $event->metadata['message_id'] }}"
        @endif
        @if (filled($event->metadata['platform_message_public_id'] ?? null))
            data-platform-message-id="{{ $event->metadata['platform_message_public_id'] }}"
        @endif
    >
        <div @class(['ark-comms-bubble-wrap d-flex flex-column min-w-0', 'align-items-end' => $direction === 'outbound', 'align-items-center' => $direction === 'workflow'])>
        <article
            @class([
                'chat-bubble px-3 py-2 min-w-0',
                'chat-bubble-me' => $direction === 'outbound',
                'border border-yellow' => $direction === 'internal',
                'bg-yellow-lt' => $direction === 'internal',
                'border bg-secondary-lt' => $direction === 'workflow',
            ])
            data-comms-bubble="{{ $direction }}"
            @if (filled($event->metadata['message_id'] ?? null)) data-comms-message-id="{{ $event->metadata['message_id'] }}" @endif
            @if ($direction === 'internal') data-comms-internal-note @endif
            @if ($direction === 'workflow') data-comms-workflow-activity @endif
            @if ($direction === 'internal') style="--tblr-bg-surface: var(--tblr-yellow-lt, rgba(247, 183, 49, 0.12));" @endif
        >
            <div @class(['chat-bubble-title small text-secondary text-wrap', 'text-danger' => $direction === 'outbound' && ($delivery['failed'] ?? false)]) data-comms-meta>
                @if ($tombstone['is_deleted'] ?? false)
                    <span class="badge bg-secondary-lt text-secondary me-1" data-comms-tombstone-badge>{{ ($tombstone['is_purged'] ?? false) ? 'Purged' : 'Deleted' }}</span>
                    {{ $occurredLabel }}
                @elseif ($direction === 'internal')
                    {{-- Match Add internal note (btn-yellow): solid amber + high-contrast fg --}}
                    <span class="badge bg-yellow text-yellow-fg me-1" data-comms-internal-badge>Staff only</span>
                    <span data-comms-internal-kind>{{ $kindLabel ?? 'Internal note' }}</span>
                    · {{ $occurredLabel }}
                    · by <span data-comms-internal-author>{{ $authorLabel }}</span>
                @else
                    {{ implode(' · ', $metaParts) }}
                    @if ($direction === 'outbound' && is_array($delivery))
                        <span class="visually-hidden" data-comms-delivery="{{ $delivery['status'] }}"></span>
                        @if (($delivery['status'] ?? '') === 'demo_simulated')
                            <span class="badge bg-azure-lt text-azure ms-1" data-comms-demo-simulated="1">Simulated</span>
                        @endif
                    @endif
                @endif
            </div>
            <div @class(['chat-bubble-body', 'text-body' => in_array($direction, ['internal', 'workflow'], true)])>
                @if ($tombstone['is_deleted'] ?? false)
                    @include('operations.communications.partials.message-deletion-controls', [
                        'message' => $message,
                        'tombstone' => $tombstone,
                        'canSoftDelete' => false,
                    ])
                @else
                    @if ($subject !== '')
                        <div class="fw-bold mb-1" data-comms-email-subject>{{ $subject }}</div>
                    @endif
                    @if (filled($body))
                        <p class="mb-0 text-body text-break" style="white-space: pre-wrap; overflow-wrap: anywhere;">{{ $body }}</p>
                    @elseif ($compactActivityHeadline)
                        <p class="mb-0 small text-body" data-comms-activity-headline>{{ $event->headline }}</p>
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
                    @if ($isWorkflowActivity && filled($visitAbout))
                        <div class="mt-1 small text-secondary" data-comms-visit-about>{{ $visitAbout }}</div>
                    @endif
                    @if (! in_array($direction, ['internal', 'workflow'], true) && $hasExtraDetails)
                        <details class="mt-1 small" data-comms-details>
                            <summary class="text-secondary">{{ ($delivery['failed'] ?? false) ? 'Delivery details' : 'Technical details' }}</summary>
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
                @endif
            </div>
        </article>
        @if (! ($tombstone['is_deleted'] ?? false))
            @include('operations.communications.partials.message-deletion-controls', [
                'message' => $message,
                'tombstone' => $tombstone,
                'canSoftDelete' => $canSoftDelete,
            ])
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
