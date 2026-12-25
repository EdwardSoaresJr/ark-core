@php
    /** @var \App\Ark\Operations\Conversations\ConversationMessage $message */
@endphp

@if ($message->relationLoaded('attachments') && $message->attachments->isNotEmpty())
        <div class="d-flex flex-wrap align-items-start gap-2 mt-2">
            @foreach ($message->attachments as $attachment)
                @php
                    $attachmentUrl = route('operations.conversation-attachments.show', [
                        'conversation' => $message->conversation_id,
                        'message' => $message->id,
                        'attachment' => $attachment,
                    ]);
                @endphp
                @if ($attachment->isImage() && filled($attachment->storage_path))
                    <button
                        type="button"
                        data-ops-lightbox="{{ $attachmentUrl }}"
                        data-ops-lightbox-alt="Message attachment"
                        class="btn btn-ghost-secondary p-0"
                        aria-label="Open Attachment"
                    >
                        <img
                            src="{{ $attachmentUrl }}"
                            alt="Attachment"
                            class="rounded border object-cover"
                            width="96"
                            height="96"
                        >
                    </button>
                @elseif ($attachment->isVideo() && filled($attachment->storage_path))
                    <video controls class="rounded border mw-100" style="max-height: 12rem" preload="metadata">
                        <source src="{{ $attachmentUrl }}" type="{{ $attachment->content_type }}">
                    </video>
                @elseif ($attachment->isAudio() && filled($attachment->storage_path))
                    <audio controls preload="metadata" class="mw-100">
                        <source src="{{ $attachmentUrl }}" type="{{ $attachment->content_type }}">
                    </audio>
                @elseif ($attachment->isPdf() && filled($attachment->storage_path))
                    <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener" class="btn btn-sm">
                        <x-tabler.icon name="file-text" />
                        PDF Attachment
                    </a>
                @elseif (filled($attachment->storage_path))
                    <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener" class="btn btn-sm">
                        <x-tabler.icon name="paperclip" />
                        Download Attachment
                    </a>
                @else
                    <span class="text-secondary small">Attachment unavailable</span>
                @endif
            @endforeach
        </div>
@endif
