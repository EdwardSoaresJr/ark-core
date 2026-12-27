@php
    /** @var array<string, mixed> $composer */
    /** @var string $section */
    $kind = $composer['kind'] ?? null;
@endphp

<footer class="card-footer p-0 flex-shrink-0" data-comms-composer>
    @if ($kind === 'platform_conversation')
        @php
            $canSend = \App\Ark\Platform\Communications\ManagedCommunicationsGate::platformSend();
            $hasHistory = ($thread['events'] ?? []) !== [];
            $displayPhone = (string) ($composer['display_phone'] ?? '');
            $callHref = \App\Ark\Operations\PhoneNumber::telUri($displayPhone)
                ?? \App\Ark\Operations\PhoneNumber::telUri((string) ($composer['contact_address'] ?? ''));
            $composerCustomer = $composer['customer'] ?? null;
            $primaryRepairOrder = $composer['repair_order'] ?? null;
            $coreConversation = $composer['conversation'] ?? null;
            $scheduleHref = filled($displayPhone)
                ? \App\Ark\Operations\Appointments\ScheduleUrl::to(['q' => $displayPhone])
                : null;
        @endphp
        @if ($canSend && $composerCustomer instanceof \App\Ark\Operations\Customers\Customer)
            <x-operations.conversation-quick-reply
                :customer="$composerCustomer"
                :repair-order="$primaryRepairOrder"
                :repair-order-id="$primaryRepairOrder?->repair_order_id"
                :conversation="$coreConversation"
                :open-repair-orders="$composer['open_repair_orders'] ?? []"
                :send-url="$composer['send_url'] ?? null"
                :send-estimate-url="$coreConversation && $primaryRepairOrder
                    ? route('operations.communications.conversations.send-estimate', $coreConversation)
                    : ($primaryRepairOrder ? route('operations.repair-orders.conversation-actions.send-estimate', $primaryRepairOrder) : null)"
                :send-payment-url="$coreConversation && $primaryRepairOrder
                    ? route('operations.communications.conversations.send-payment', $coreConversation)
                    : ($primaryRepairOrder ? route('operations.repair-orders.conversation-actions.send-payment', $primaryRepairOrder) : null)"
                :send-deposit-url="$coreConversation && $primaryRepairOrder
                    ? route('operations.communications.conversations.send-deposit', $coreConversation)
                    : ($primaryRepairOrder ? route('operations.repair-orders.conversation-actions.send-deposit', $primaryRepairOrder) : null)"
                :send-inspection-url="$primaryRepairOrder
                    ? route('operations.repair-orders.conversation-actions.send-inspection', $primaryRepairOrder)
                    : null"
                :messages-list-ids="['comms-workspace-thread-messages']"
                :has-conversation-history="$hasHistory"
                always-open
                keep-open-after-send
                show-quick-replies
                actions-menu
                platform-backed
                ui="tabler"
                id="comms-thread-composer"
            />
        @elseif ($canSend)
            <div
                id="comms-thread-composer"
                data-ark-workspace-dirty="off"
                data-ark-conversation-composer
                data-platform-backed="1"
                x-data="arkConversationQuickReply(@js([
                    'sendUrl' => $composer['send_url'],
                    'messagesListIds' => ['comms-workspace-thread-messages'],
                    'hasConversationHistory' => $hasHistory,
                    'alwaysOpen' => true,
                    'keepOpenAfterSend' => true,
                    'customerPhoneDisplay' => $displayPhone,
                    'showSmsComposer' => true,
                    'platformBacked' => true,
                ]))"
            >
                <div class="px-3 py-2">
                    <label class="visually-hidden" for="comms-thread-composer-body">Message</label>
                    <textarea
                        id="comms-thread-composer-body"
                        x-ref="replyBody"
                        x-model="body"
                        rows="2"
                        :placeholder="composerPlaceholder()"
                        class="form-control"
                        @keydown.meta.enter.prevent="send()"
                        @keydown.ctrl.enter.prevent="send()"
                    ></textarea>
                    <div class="mt-2">
                        @include('operations.communications.workspace.partials.quick-replies')
                    </div>
                    <div class="small text-secondary text-truncate mt-1" x-show="attachmentLabel" x-text="attachmentLabel" x-cloak></div>
                    <div class="small text-danger fw-medium mt-1" x-show="error !== ''" x-text="error" x-cloak></div>
                </div>
                <div class="d-flex align-items-center justify-content-between gap-2 px-3 py-2 border-top" role="group" aria-label="Conversation Commands">
                    <details
                        class="position-relative"
                        x-ref="actionsMenu"
                        @toggle="onActionsMenuToggle($event)"
                        @click.outside="closeActionsMenu()"
                    >
                        <summary class="btn btn-sm">Actions</summary>
                        <div class="dropdown-menu show position-absolute bottom-100 mb-1" data-comms-actions-panel>
                            @if (filled($callHref))
                                <a href="{{ $callHref }}" class="dropdown-item">
                                    <x-tabler.icon name="phone" class="dropdown-item-icon" />
                                    Call
                                </a>
                            @endif
                            @if (filled($scheduleHref))
                                <a href="{{ $scheduleHref }}" class="dropdown-item">
                                    <x-tabler.icon name="calendar" class="dropdown-item-icon" />
                                    Schedule
                                </a>
                            @endif
                            <label class="dropdown-item">
                                <x-tabler.icon name="paperclip" class="dropdown-item-icon" />
                                Attach File
                                <input
                                    x-ref="attachmentInput"
                                    type="file"
                                    multiple
                                    class="d-none"
                                    accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime,application/pdf"
                                    @change="pickAttachment($event)"
                                >
                            </label>
                        </div>
                    </details>
                    <button
                        type="button"
                        @click="send()"
                        :disabled="sending"
                        class="btn btn-primary btn-sm"
                    >
                        <span x-show="! sending">Send</span>
                        <span x-show="sending" x-cloak>Sending…</span>
                    </button>
                </div>
            </div>
        @endif
    @elseif ($kind === 'conversation')
        @php
            $conversation = $composer['conversation'];
            $hasHistory = ($thread['events'] ?? []) !== [];
        @endphp

        @php
            $emailUrl = $composer['email_reply_url'] ?? null;
            $emailAddress = trim((string) ($composer['email_address'] ?? ''));
            $composeTargets = is_array($composer['compose_targets'] ?? null) ? $composer['compose_targets'] : [];
            $smsTargets = collect($composeTargets)->where('channel', 'sms')->values();
            $emailTargets = collect($composeTargets)->where('channel', 'email')->values();
            $smsDestinationLabel = $smsTargets->firstWhere('selected', true)['label']
                ?? $smsTargets->first()['label']
                ?? null;
            $emailDestinationLabel = $emailTargets->firstWhere('selected', true)['label']
                ?? $emailTargets->first()['label']
                ?? null;
            $smsNeedsDestinationChoice = $smsTargets->contains(fn (array $target): bool => ! empty($target['requires_selection']));
            $emailNeedsDestinationChoice = $emailTargets->contains(fn (array $target): bool => ! empty($target['requires_selection']));
            // Email stays enabled when the customer has an eligible address; destination choice
            // and send URL availability are handled inside the Email panel (same pattern as SMS).
            $emailReason = match (true) {
                $emailNeedsDestinationChoice => null,
                filled($emailUrl) => null,
                $emailTargets->isNotEmpty() || $emailAddress !== '' => 'Email replies are not set up for this shop.',
                default => 'No email address on file.',
            };
            $smsReason = $composer['sms_unavailable'] ?? null;
            $smsConversation = $composer['sms_conversation'] ?? null;
            $smsConversation = $smsConversation instanceof \App\Ark\Operations\Conversations\Conversation
                ? $smsConversation
                : $conversation;
            $permissionTexting = $thread['identity']['permission']['texting'] ?? null;
            $permissionDetail = trim((string) ($thread['identity']['permission']['detail'] ?? ''));
            if ($smsReason === null && in_array($permissionTexting, ['unavailable', 'opted_out'], true)) {
                $smsReason = $permissionDetail !== ''
                    ? $permissionDetail
                    : ($permissionTexting === 'opted_out'
                        ? 'This number has opted out of text messages (STOP). Call the customer or use email.'
                        : 'Texting unavailable for this number. This appears to be a landline or unsupported number that cannot receive SMS. Call the customer or use another available contact method.');
            }
            if (
                $smsReason === null
                && $smsConversation->contact_surface !== \App\Ark\Operations\Conversations\ConversationContactSurface::Phone
                && $conversation->contact_surface === \App\Ark\Operations\Conversations\ConversationContactSurface::Email
            ) {
                $smsReason = 'This conversation is by email. Text the customer from the Customer panel.';
            }
            $smsBlocked = filled($smsReason);
            // Staff who collaborate without Operations access (technicians) write internal notes only.
            $canReplyToCustomer = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value) ?? false;
            $tabs = [
                ['key' => 'reply', 'label' => 'SMS', 'icon' => 'message', 'reason' => null],
                ['key' => 'email', 'label' => 'Email', 'icon' => 'mail', 'reason' => $emailReason],
                ['key' => 'internal', 'label' => 'Internal note', 'icon' => 'file-text', 'reason' => null],
            ];
            if (! $canReplyToCustomer) {
                $tabs = [['key' => 'internal', 'label' => 'Internal note', 'icon' => 'file-text', 'reason' => null]];
            }
        @endphp
        @php
            $defaultTab = match (true) {
                ! $canReplyToCustomer => 'internal',
                filled($emailUrl) && (($composer['conversation']->contact_surface?->value ?? null) === 'email') => 'email',
                $smsBlocked => 'internal',
                default => 'reply',
            };
        @endphp
        <div x-data="{ tab: @js($defaultTab) }" data-comms-composer-tabs>
            <ul class="nav nav-tabs px-2 pt-1" role="tablist" aria-label="Reply, Email, or Note">
                @foreach ($tabs as $tab)
                    <li class="nav-item" role="presentation">
                        <button
                            type="button"
                            role="tab"
                            id="comms-composer-tab-{{ $tab['key'] }}"
                            aria-controls="comms-composer-panel-{{ $tab['key'] }}"
                            class="nav-link"
                            :class="{ active: tab === '{{ $tab['key'] }}' }"
                            :aria-selected="(tab === '{{ $tab['key'] }}').toString()"
                            @if ($tab['reason'] !== null)
                                disabled
                                title="{{ $tab['reason'] }}"
                                data-comms-composer-unavailable="{{ $tab['reason'] }}"
                            @else
                                @click="tab = '{{ $tab['key'] }}'"
                            @endif
                        >
                            <x-tabler.icon :name="$tab['icon']" />
                            {{ $tab['label'] }}
                        </button>
                    </li>
                @endforeach
            </ul>

            @if ($canReplyToCustomer)
            <div
                id="comms-composer-panel-reply"
                role="tabpanel"
                aria-labelledby="comms-composer-tab-reply"
                x-show="tab === 'reply'"
                x-cloak
            >
                @php
                    $composerCustomer = $composer['customer'] ?? $composer['repair_order']?->customer;
                    $primaryRepairOrder = $composer['repair_order'] ?? null;
                    // SMS may send from a phone endpoint or from the customer hub when that hub
                    // accepts SMS (phone on file, no dedicated phone row). Email-only threads stay out.
                    $textsThisThread = $smsConversation->acceptsSmsComposer();
                @endphp

                @if ($smsBlocked)
                    @php
                        $blockedPhone = (string) ($composer['display_phone'] ?? $conversation->contact_address ?? '');
                        $blockedTel = \App\Ark\Operations\PhoneNumber::telUri($blockedPhone);
                        $blockedScheduleConversationId = $smsConversation instanceof \App\Ark\Operations\Conversations\Conversation
                            ? $smsConversation->id
                            : $conversation->id;
                        $blockedSchedule = filled($blockedPhone)
                            ? \App\Ark\Operations\Appointments\ScheduleUrl::to(['q' => $blockedPhone, 'conversation' => $blockedScheduleConversationId])
                            : null;
                    @endphp
                    @if ($smsNeedsDestinationChoice)
                        <div class="px-3 pt-2" data-comms-compose-destination-choice="sms">
                            <div class="small text-secondary mb-1">Choose which phone number to text</div>
                            <div class="list-group list-group-flush">
                                @foreach ($smsTargets as $smsChoice)
                                    <a
                                        href="{{ route('operations.communications.inbox', ['filter' => request('filter', 'all'), 'conversation' => $smsChoice['conversation_id']]) }}"
                                        class="list-group-item list-group-item-action py-2 px-0"
                                        data-comms-compose-destination-option="sms"
                                    >{{ $smsChoice['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @elseif (filled($smsDestinationLabel))
                        <div class="px-3 pt-2 small text-secondary" data-comms-compose-destination="sms">{{ $smsDestinationLabel }}</div>
                    @endif
                    <div class="px-3 py-2" data-comms-sms-unavailable-input id="comms-thread-composer">
                        <label class="visually-hidden" for="comms-sms-unavailable-body">SMS Unavailable</label>
                        <textarea
                            id="comms-sms-unavailable-body"
                            class="form-control bg-dark text-light border-0"
                            rows="3"
                            readonly
                            aria-readonly="true"
                            data-comms-texting-unavailable
                            @if (in_array($permissionTexting, ['unavailable', 'opted_out'], true))
                                data-comms-texting="{{ $permissionTexting }}"
                            @endif
                            data-comms-composer-unavailable="{{ $smsReason }}"
                        >{{ $smsReason }}</textarea>
                        <div class="d-flex align-items-center justify-content-between gap-2 mt-2 flex-wrap">
                            <div class="btn-list">
                                @if (filled($blockedTel))
                                    <a href="{{ $blockedTel }}" class="btn btn-sm btn-ghost-secondary">Call</a>
                                @endif
                                @if (filled($blockedSchedule))
                                    <a href="{{ $blockedSchedule }}" class="btn btn-sm btn-ghost-secondary">Schedule</a>
                                @endif
                            </div>
                            <button type="button" class="btn btn-primary btn-sm" disabled aria-disabled="true">Send</button>
                        </div>
                        <div class="small text-secondary mt-1">SMS cannot be sent for this destination.</div>
                    </div>
                @elseif ($textsThisThread && $composerCustomer)
                    @if (filled($smsDestinationLabel))
                        <div class="px-3 pt-2 small text-secondary" data-comms-compose-destination="sms">{{ $smsDestinationLabel }}</div>
                    @endif
                    <x-operations.conversation-quick-reply
                        :customer="$composerCustomer"
                        :repair-order="$primaryRepairOrder"
                        :repair-order-id="$primaryRepairOrder?->repair_order_id"
                        :conversation="$smsConversation"
                        :open-repair-orders="$composer['open_repair_orders'] ?? []"
                        :send-estimate-url="$primaryRepairOrder ? route('operations.communications.conversations.send-estimate', $smsConversation) : null"
                        :send-payment-url="$primaryRepairOrder ? route('operations.communications.conversations.send-payment', $smsConversation) : null"
                        :send-deposit-url="$primaryRepairOrder ? route('operations.communications.conversations.send-deposit', $smsConversation) : null"
                        :send-inspection-url="$primaryRepairOrder ? route('operations.repair-orders.conversation-actions.send-inspection', $primaryRepairOrder) : null"
                        :messages-list-ids="['comms-workspace-thread-messages']"
                        :has-conversation-history="$hasHistory"
                        :nudge-key="$composer['nudge_key'] ?? null"
                        :entity-key="$composer['entity_key'] ?? null"
                        always-open
                        keep-open-after-send
                        show-quick-replies
                        actions-menu
                        ui="tabler"
                        id="comms-thread-composer"
                    />
                @elseif ($textsThisThread)
                    @if (filled($smsDestinationLabel))
                        <div class="px-3 pt-2 small text-secondary" data-comms-compose-destination="sms">{{ $smsDestinationLabel }}</div>
                    @endif
                    <x-operations.conversation-contact-quick-reply
                        :conversation="$smsConversation"
                        :display-phone="$composer['display_phone'] ?? ''"
                        messages-list-id="comms-workspace-thread-messages"
                        :has-conversation-history="$hasHistory"
                        :nudge-key="$composer['nudge_key'] ?? null"
                        :entity-key="$composer['entity_key'] ?? null"
                        actions-menu
                        id="comms-thread-composer"
                    />
                @endif
            </div>

            @endif

            @if ($canReplyToCustomer && ($emailNeedsDestinationChoice || filled($emailUrl)))
                <div
                    id="comms-composer-panel-email"
                    role="tabpanel"
                    aria-labelledby="comms-composer-tab-email"
                    x-show="tab === 'email'"
                    x-cloak
                    data-comms-email-composer
                >
                    @if ($emailNeedsDestinationChoice)
                        <div class="px-3 py-2" data-comms-compose-destination-choice="email">
                            <div class="small text-secondary mb-1">Choose which email address to use</div>
                            <div class="list-group list-group-flush">
                                @foreach ($emailTargets as $emailChoice)
                                    <a
                                        href="{{ route('operations.communications.inbox', ['filter' => request('filter', 'all'), 'conversation' => $emailChoice['conversation_id']]) }}"
                                        class="list-group-item list-group-item-action py-2 px-0"
                                        data-comms-compose-destination-option="email"
                                    >{{ $emailChoice['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <form method="POST" action="{{ $emailUrl }}" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <input type="hidden" name="return_to" value="{{ request()->fullUrl() }}">
                            <div class="px-3 py-2">
                                <div class="small text-secondary mb-1" data-comms-compose-destination="email">{{ $emailDestinationLabel ?: ('To '.$emailAddress) }}</div>
                                <label class="visually-hidden" for="comms-email-subject">Subject</label>
                                <input id="comms-email-subject" type="text" name="subject" maxlength="255" class="form-control mb-2" value="{{ old('subject', $composer['email_subject'] ?? '') }}" placeholder="Subject">
                                <div class="row g-2 mb-2">
                                    <div class="col-md-6">
                                        <label class="visually-hidden" for="comms-email-cc">Cc</label>
                                        <input id="comms-email-cc" type="text" name="cc" maxlength="1000" class="form-control" value="{{ old('cc', $composer['email_cc'] ?? '') }}" placeholder="Cc">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="visually-hidden" for="comms-email-bcc">Bcc</label>
                                        <input id="comms-email-bcc" type="text" name="bcc" maxlength="1000" class="form-control" value="{{ old('bcc') }}" placeholder="Bcc">
                                    </div>
                                </div>
                                <label class="visually-hidden" for="comms-email-body">Email</label>
                                <textarea id="comms-email-body" name="body" rows="4" required maxlength="20000" class="form-control" placeholder="Write an email reply">{{ old('body') }}</textarea>
                                <label class="form-label small text-secondary mt-2 mb-1" for="comms-email-attachments">Attachments</label>
                                <input id="comms-email-attachments" type="file" name="attachments[]" class="form-control" multiple>
                            </div>
                            <div class="d-flex justify-content-end px-3 py-2 border-top">
                                <button type="submit" class="btn btn-primary">
                                    <x-tabler.icon name="mail" />
                                    Send Email
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            @endif

            <form
                id="comms-composer-panel-internal"
                role="tabpanel"
                aria-labelledby="comms-composer-tab-internal"
                x-show="tab === 'internal'"
                x-cloak
                method="POST"
                action="{{ route('operations.communications.conversations.internal-note', $conversation) }}"
            >
                @csrf
                <input type="hidden" name="section" value="{{ $section }}">
                <div
                    class="px-3 py-2"
                    data-comms-mention-picker
                    x-data="arkCommsMentionPicker(@js(route('operations.communications.conversations.mentionable-staff', $conversation)))"
                    x-init="load()"
                >
                    <template x-for="person in selected" :key="person.id">
                        <input type="hidden" name="mentioned_user_ids[]" :value="person.id">
                    </template>
                    <div class="d-flex flex-wrap gap-1 mb-1" x-show.important="selected.length > 0" x-cloak data-comms-mention-chips>
                        <template x-for="person in selected" :key="'chip-'+person.id">
                            <span class="badge bg-azure-lt text-azure d-inline-flex align-items-center gap-1">
                                <span x-text="'@' + person.name"></span>
                                <button type="button" class="btn-close btn-close-sm" style="font-size: 0.55rem;" :aria-label="'Remove @' + person.name" @click="remove(person.id)"></button>
                            </span>
                        </template>
                    </div>
                    <label class="visually-hidden" for="comms-internal-note-body">Internal Note</label>
                    <div class="position-relative">
                        <textarea
                            id="comms-internal-note-body"
                            name="body"
                            rows="3"
                            required
                            maxlength="2000"
                            placeholder="Internal note — type @ to mention staff"
                            class="form-control"
                            x-ref="body"
                            x-model="body"
                            @keydown="onKeydown($event)"
                            @input="onInput()"
                            data-comms-internal-note-body
                        ></textarea>
                        <div
                            class="dropdown-menu show w-100 mt-1"
                            x-show="open && filtered.length > 0"
                            x-cloak
                            style="max-height: 12rem; overflow-y: auto;"
                            role="listbox"
                            data-comms-mention-results
                        >
                            <template x-for="(person, index) in filtered" :key="person.id">
                                <button
                                    type="button"
                                    class="dropdown-item d-flex justify-content-between"
                                    :class="{ active: index === activeIndex }"
                                    role="option"
                                    :aria-selected="index === activeIndex"
                                    @mousedown.prevent="choose(person)"
                                >
                                    <span x-text="'@' + person.name"></span>
                                    <span class="small text-secondary" x-text="person.reason || ''"></span>
                                </button>
                            </template>
                        </div>
                        <div
                            class="dropdown-menu show w-100 mt-1 px-3 py-2 small text-secondary"
                            x-show="open && filtered.length === 0 && query.length > 0"
                            x-cloak
                            data-comms-mention-empty
                        >No matching staff</div>
                    </div>
                    <div class="form-hint mt-1 mb-0">Type <kbd>@</kbd> to mention authorized staff. Mentions stay staff-only.</div>
                </div>
                <div class="d-flex justify-content-end px-3 py-2 border-top">
                    <button type="submit" class="btn btn-yellow">
                        <x-tabler.icon name="file-text" />
                        Add Internal Note
                    </button>
                </div>
            </form>
        </div>
    @elseif ($kind === 'call')
        <form
            id="comms-call-note-composer"
            method="POST"
            action="{{ route('operations.communications.calls.note', $composer['call_session_id']) }}"
        >
            @csrf
            <input type="hidden" name="section" value="{{ $section }}">
            <input type="hidden" name="entity_key" value="{{ $composer['entity_key'] ?? ('call:'.($composer['call_session_id'] ?? '')) }}">
            <input type="hidden" name="nudge_key" value="{{ $composer['nudge_key'] ?? 'call.log_note' }}">
            <div class="px-3 py-2">
                <label class="form-label" for="comms-call-note-body">Call Note</label>
                <textarea
                    id="comms-call-note-body"
                    name="body"
                    rows="2"
                    required
                    maxlength="2000"
                    placeholder="Log what happened on this call"
                    class="form-control"
                ></textarea>
            </div>
            <div class="d-flex justify-content-end px-3 py-2 border-top">
                <button type="submit" class="btn btn-primary btn-sm">Log Call Note</button>
            </div>
        </form>
    @endif
</footer>
