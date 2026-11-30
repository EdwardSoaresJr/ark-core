@php
    /** @var \Illuminate\Support\Collection<int, \App\Ark\Operations\Timeline\OperationalEventEntry> $timelineEvents */
    $timelineEvents = collect($timelineEvents ?? []);
    $hasConversationHistory = (bool) ($hasConversationHistory ?? false);
    $teamConversation = $teamConversation ?? null;
    $canPostInternalNote = (bool) ($canPostInternalNote ?? false);
    $commsMode = in_array(($commsMode ?? 'customer'), ['customer', 'team', 'all'], true) ? $commsMode : 'customer';
    $focusMessageId = (int) ($focusMessageId ?? 0);
    $viewer = auth()->user();
    $openConversations = $viewer !== null
        ? app(\App\Ark\Operations\Conversations\ConversationCollaborationAccess::class)
            ->viewableConversationsForRepairOrder($viewer, $repairOrder)
        : collect();
    $primaryConversation = $teamConversation ?? $openConversations->first();
@endphp

<div
    id="communication-rail"
    class="d-flex flex-column gap-3"
    data-comms-panel
    data-ro-comms-modes
    data-comms-mode="{{ $commsMode }}"
    @if ($focusMessageId > 0) data-focus-message-id="{{ $focusMessageId }}" @endif
    x-data="arkRoCommsModes(@js($commsMode))"
>
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
        <div>
            <h3 class="card-title mb-1">Communications</h3>
            <p class="small text-secondary mb-0">Customer outreach and staff-only discussion for this repair order.</p>
        </div>
        @if ($primaryConversation !== null && $viewer !== null)
            @php
                $inboxUrl = app(\App\Ark\Operations\Conversations\ConversationCollaborationAccess::class)->hasFullInbox($viewer)
                    ? \App\Ark\Operations\Communications\CommunicationsInbox::url(['conversation' => $primaryConversation->id])
                    : route('operations.communications.involved', ['conversation' => $primaryConversation->id]);
            @endphp
            <a href="{{ $inboxUrl }}" class="btn btn-sm">Open in Inbox</a>
        @endif
    </div>

    <div class="btn-group w-100" role="tablist" aria-label="Communications mode">
        <button type="button" class="btn" :class="mode === 'customer' ? 'btn-primary' : ''" role="tab" :aria-selected="mode === 'customer'" @click="setMode('customer')" data-ro-comms-mode-tab="customer">Customer</button>
        <button type="button" class="btn" :class="mode === 'team' ? 'btn-yellow' : ''" role="tab" :aria-selected="mode === 'team'" @click="setMode('team')" data-ro-comms-mode-tab="team">Team</button>
        <button type="button" class="btn" :class="mode === 'all' ? 'btn-secondary' : ''" role="tab" :aria-selected="mode === 'all'" @click="setMode('all')" data-ro-comms-mode-tab="all">All Activity</button>
    </div>

    <div x-show="mode === 'customer'" x-cloak data-ro-comms-panel="customer">
        @if ($repairOrder->customer)
            <div class="border rounded overflow-hidden" data-comms-composer>
                <x-operations.conversation-quick-reply
                    :customer="$repairOrder->customer"
                    :repair-order="$repairOrder"
                    :repair-order-id="$repairOrder->repair_order_id"
                    :is-terminal="$isTerminal ?? false"
                    :send-estimate-url="route('operations.repair-orders.conversation-actions.send-estimate', $repairOrder)"
                    :send-payment-url="route('operations.repair-orders.conversation-actions.send-payment', $repairOrder)"
                    :send-deposit-url="route('operations.repair-orders.conversation-actions.send-deposit', $repairOrder)"
                    :send-inspection-url="route('operations.repair-orders.conversation-actions.send-inspection', $repairOrder)"
                    :has-conversation-history="$hasConversationHistory"
                    :messages-list-ids="['conversation-messages-ro']"
                    :messenger-always-open="filled($repairOrder->customer->messenger_psid)"
                    ui="tabler"
                />
            </div>
        @else
            <div class="alert alert-info mb-0">Add a customer to send SMS or email from this repair order.</div>
        @endif
    </div>

    <div x-show="mode === 'team'" x-cloak data-ro-comms-panel="team">
        @if ($canPostInternalNote)
            <div class="card card-sm border-yellow">
                <div class="card-header py-2">
                    <span class="badge bg-yellow text-yellow-fg me-1">Staff only</span>
                    <span class="small text-secondary">Never sent to the customer</span>
                </div>
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.communications.internal-note', $repairOrder) }}"
                    data-comms-mention-picker
                    @if ($primaryConversation !== null)
                        x-data="arkCommsMentionPicker(@js(route('operations.communications.conversations.mentionable-staff', $primaryConversation)))"
                        x-init="load()"
                    @else
                        x-data="arkCommsMentionPicker('')"
                    @endif
                >
                    @csrf
                    @if ($primaryConversation !== null)
                        <input type="hidden" name="conversation_id" value="{{ $primaryConversation->id }}">
                    @endif
                    <div class="card-body py-2">
                        <template x-for="person in selected" :key="person.id">
                            <input type="hidden" name="mentioned_user_ids[]" :value="person.id">
                        </template>
                        <div class="d-flex flex-wrap gap-1 mb-1" x-show="selected.length > 0" x-cloak data-comms-mention-chips>
                            <template x-for="person in selected" :key="'chip-'+person.id">
                                <span class="badge bg-azure-lt text-azure d-inline-flex align-items-center gap-1">
                                    <span x-text="'@' + person.name"></span>
                                    <button type="button" class="btn-close btn-close-sm" style="font-size: 0.55rem;" :aria-label="'Remove @' + person.name" @click="remove(person.id)"></button>
                                </span>
                            </template>
                        </div>
                        <label class="visually-hidden" for="ro-team-note-body">Internal note</label>
                        <div class="position-relative">
                            <textarea
                                id="ro-team-note-body"
                                name="body"
                                rows="3"
                                required
                                maxlength="2000"
                                class="form-control"
                                placeholder="Internal note — type @ to mention staff"
                                x-ref="body"
                                x-model="body"
                                @keydown="onKeydown($event)"
                                @input="onInput()"
                                data-ro-team-note-body
                            ></textarea>
                            <div
                                class="dropdown-menu show w-100 mt-1"
                                x-show="open && filtered.length > 0"
                                x-cloak
                                style="max-height: 12rem; overflow-y: auto;"
                                role="listbox"
                            >
                                <template x-for="(person, index) in filtered" :key="person.id">
                                    <button
                                        type="button"
                                        class="dropdown-item d-flex justify-content-between"
                                        :class="{ active: index === activeIndex }"
                                        role="option"
                                        @mousedown.prevent="choose(person)"
                                    >
                                        <span x-text="'@' + person.name"></span>
                                        <span class="small text-secondary" x-text="person.reason || ''"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <div class="form-hint mt-1 mb-0">Type <kbd>@</kbd> to mention authorized staff.</div>
                    </div>
                    <div class="card-footer d-flex justify-content-end py-2">
                        <button type="submit" class="btn btn-yellow" data-ro-post-internal-note>
                            Post Internal Note
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="alert alert-secondary mb-0">You can review staff notes here, but posting requires collaborate access on a linked conversation.</div>
        @endif
    </div>

    @include('operations.repair-orders.partials.repair-order-comms-workflow-log', [
        'repairOrder' => $repairOrder,
        'estimateVersion' => $estimateVersion,
        'isTerminal' => $isTerminal ?? false,
    ])

    @include('operations.repair-orders.partials.repair-order-commitments', [
        'repairOrder' => $repairOrder,
        'isTerminal' => $isTerminal ?? false,
    ])

    <div class="card card-sm">
        <div class="card-header">
            <div>
                <h3 class="card-title" x-text="mode === 'team' ? 'Team notes' : (mode === 'customer' ? 'Customer conversation' : 'All activity')"></h3>
                <p class="card-subtitle mb-0">Evidence linked to this repair order.</p>
            </div>
        </div>
        <div
            id="conversation-messages-ro"
            class="card-body chat-bubbles gap-2 p-2"
            data-timeline-refresh="comms-tab"
            aria-label="Conversation"
        >
            @forelse ($timelineEvents as $event)
                @php
                    $isInternal = in_array($event->tone->value, ['internal', 'system'], true);
                    $messageId = (int) ($event->metadata['message_id'] ?? 0);
                @endphp
                <div
                    @class(['ark-ro-comms-event' => true])
                    data-ro-event-kind="{{ $isInternal ? 'internal' : 'customer' }}"
                    x-show="mode === 'all' || (mode === 'team' && {{ $isInternal ? 'true' : 'false' }}) || (mode === 'customer' && {{ $isInternal ? 'false' : 'true' }})"
                    @if ($messageId > 0 && $messageId === $focusMessageId) data-ro-comms-focus @endif
                >
                    @include('operations.timeline.partials.event-bubble', ['event' => $event])
                </div>
            @empty
                <div data-conversation-empty class="text-secondary small">
                    No communications linked to this repair order yet.
                </div>
            @endforelse
        </div>
    </div>
</div>
