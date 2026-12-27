@props(['ui' => 'tabler'])

@can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
@if ($ui === 'tabler')
    {{-- x-show sits on a wrapper because .d-block (!important) would override Alpine's inline display: none. --}}
    <div x-data="arkCommsInterrupt()" data-ark-comms-interrupt data-conversation-url-template="{{ Route::has('operations.communications.inbox') ? route('operations.communications.inbox', ['conversation' => '__CONVERSATION__', 'filter' => 'all']) : '' }}" data-waiting-url="{{ Route::has('operations.communications.inbox') ? route('operations.communications.inbox', ['filter' => 'all']) : '' }}">
        <div x-show="activeCall !== null" x-cloak>
            <div
                x-ref="callInterruptDialog"
                class="modal d-block"
                role="alertdialog"
                aria-modal="true"
                aria-live="assertive"
                tabindex="-1"
                @mousedown="steerInterruptFocus($event)"
                @keydown.enter.prevent="activateInterruptPrimary($event)"
            >
                <div x-show="attentionGateEnabled()" class="modal-backdrop show z-0" aria-hidden="true"></div>
                <template x-if="activeCall">
                    <div class="modal-dialog modal-dialog-centered modal-sm">
                        <div class="modal-content">
                            <div class="modal-status bg-green"></div>
                            <div class="modal-body">
                                <div class="d-flex align-items-start gap-2">
                                    <div class="flex-fill overflow-hidden">
                                        <div class="small fw-bold text-uppercase text-green" x-text="callEyebrow()"></div>
                                        <template x-if="activeCall.matched">
                                            <div class="h3 mb-0 text-truncate" x-text="activeCall.customer_name"></div>
                                        </template>
                                        <template x-if="! activeCall.matched">
                                            <div class="h3 mb-0">Unknown Caller</div>
                                        </template>
                                        <div class="text-secondary" x-text="activeCall.display_phone"></div>
                                        <template x-if="activeCall.owned_by_name">
                                            <div class="small text-secondary mt-1" x-text="ownerLabel()"></div>
                                        </template>
                                    </div>
                                    <button type="button" class="btn btn-sm" @click="dismissCall()">Dismiss</button>
                                </div>

                                <template x-if="activeCall.matched">
                                    <div class="mt-2">
                                        <div class="small fw-medium text-truncate" x-text="vehicleSummary()"></div>
                                        <div class="small text-secondary" x-text="openRoSummary()"></div>
                                    </div>
                                </template>

                                <template x-if="activeCall?.orientation?.situation">
                                    <div class="border-start border-3 border-primary ps-2 mt-2">
                                        <div class="subheader">Current Situation</div>
                                        <div class="fw-medium" x-text="activeCall.orientation.situation"></div>
                                        <div class="small text-secondary" x-text="activeCall.orientation.progress_stopped_because"></div>
                                        <template x-if="activeCall.orientation.next_action">
                                            <div class="small mt-1">
                                                <span class="fw-bold">Next:</span>
                                                <span x-text="activeCall.orientation.next_action"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="activeCall.matched && previewOpenRos().length > 0">
                                    <div class="list-group mt-2">
                                        <template x-for="openRepairOrder in previewOpenRos()" :key="openRepairOrder.repair_order_id">
                                            <a
                                                :href="openRepairOrder.url"
                                                class="list-group-item list-group-item-action d-flex align-items-center gap-2 small"
                                                @click="markCallHandledForId(activeCall.call_session_id)"
                                            >
                                                <span class="fw-bold text-nowrap" x-text="'RO #' + openRepairOrder.repair_order_id"></span>
                                                <span class="flex-fill text-truncate text-secondary" x-text="openRepairOrder.vehicle_name"></span>
                                                <span class="text-secondary text-nowrap" x-text="openRepairOrder.status_label"></span>
                                            </a>
                                        </template>
                                        <template x-if="extraOpenRoCount() > 0 && activeCall.customer_url">
                                            <a :href="activeCall.customer_url" class="list-group-item list-group-item-action small" @click="markCallHandledForId(activeCall.call_session_id)">
                                                +<span x-text="extraOpenRoCount()"></span> More on Customer Hub
                                            </a>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="lastConversationSnippet()">
                                    <p class="small text-secondary mt-2 mb-0" x-text="lastConversationSnippet()"></p>
                                </template>
                            </div>

                            <div class="modal-footer flex-wrap">
                                <button
                                    x-show="! ownedByOther() && activeCall.show_callback_action"
                                    type="button"
                                    data-comms-interrupt-primary
                                    class="btn btn-primary"
                                    @click="window.arkInitiateTelephonyCallback?.({
                                        customerId: activeCall.callback_customer_id,
                                        phone: activeCall.callback_phone,
                                        callSessionId: activeCall.call_session_id,
                                        button: $event.currentTarget,
                                    }); activeCall = null;"
                                >Callback</button>

                                <a
                                    x-show="! ownedByOther() && activeCall.matched && activeCall.customer_url"
                                    :href="activeCall.customer_url"
                                    class="btn"
                                    @click="markCallHandledForId(activeCall.call_session_id)"
                                >Open Customer</a>

                                <a
                                    x-show="! ownedByOther() && ! activeCall.matched && activeCall.create_contact_url"
                                    :href="activeCall.create_contact_url"
                                    class="btn btn-primary"
                                    @click="markCallHandledForId(activeCall.call_session_id)"
                                >Create Contact</a>

                                <a
                                    x-show="! ownedByOther() && ! activeCall.matched"
                                    :href="activeCall.intake_url"
                                    class="btn"
                                    @click="markCallHandledForId(activeCall.call_session_id)"
                                >Start Check In</a>

                                <a
                                    x-show="! ownedByOther()"
                                    :href="activeCall.lookup_url"
                                    class="btn"
                                    @click="markCallHandledForId(activeCall.call_session_id)"
                                >Caller Lookup</a>

                                <button
                                    x-show="! ownedByOther()"
                                    type="button"
                                    class="btn btn-ghost-secondary"
                                    @click="markCallHandled()"
                                >Mark Handled</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <div x-show="activeMessage !== null && activeCall === null" x-cloak>
            <div
                x-ref="messageInterruptDialog"
                class="modal d-block"
                role="alertdialog"
                aria-modal="true"
                aria-live="assertive"
                tabindex="-1"
                @mousedown="steerInterruptFocus($event)"
                @keydown.enter.prevent="activateInterruptPrimary($event)"
            >
                <div x-show="attentionGateEnabled()" class="modal-backdrop show z-0" aria-hidden="true"></div>
                <template x-if="activeMessage">
                    <div class="modal-dialog modal-dialog-centered modal-sm">
                        <div class="modal-content">
                            <div class="modal-status bg-azure"></div>
                            <div class="modal-body">
                                <div class="small fw-bold text-uppercase text-azure" x-text="channelLabel()"></div>
                                <div class="h3 mb-0 text-truncate" x-text="activeMessage.headline ?? 'Unknown'"></div>
                                <div class="text-secondary" x-text="activeMessage.display_phone"></div>

                                <p
                                    class="fw-medium text-break mt-2 mb-0"
                                    x-show="snippetPreview() !== ''"
                                    x-text="snippetPreview()"
                                ></p>
                                <a
                                    x-show.important="moreCount > 0 && waitingUrl() !== ''"
                                    :href="waitingUrl()"
                                    class="d-inline-block small mt-2"
                                    data-comms-interrupt-more
                                    x-text="moreLabel()"
                                ></a>
                                <template x-if="activeMessage?.orientation?.situation">
                                    <div class="border-start border-3 border-primary ps-2 mt-2">
                                        <div class="subheader">Current Situation</div>
                                        <div class="fw-medium" x-text="activeMessage.orientation.situation"></div>
                                        <div class="small text-secondary" x-text="activeMessage.orientation.progress_stopped_because"></div>
                                        <template x-if="activeMessage.orientation.next_action">
                                            <div class="small mt-1">
                                                <span class="fw-bold">Next:</span>
                                                <span x-text="activeMessage.orientation.next_action"></span>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <template x-if="messageAttachments().length > 0">
                                    <div class="d-grid gap-2 mt-2">
                                        <template x-for="attachment in messageAttachments()" :key="attachment.id">
                                            <template x-if="attachment.is_image && attachment.url">
                                                <button
                                                    type="button"
                                                    class="btn p-0 border-0 w-100"
                                                    :data-ops-lightbox="attachment.url"
                                                    data-ops-lightbox-alt="Message attachment"
                                                    aria-label="View Attachment"
                                                >
                                                    <img
                                                        :src="attachment.url"
                                                        alt="Attachment"
                                                        class="w-100 rounded border object-fit-cover"
                                                        style="max-height: 9rem"
                                                    >
                                                </button>
                                            </template>
                                            <template x-if="attachment.is_video && attachment.url">
                                                <video
                                                    controls
                                                    class="w-100 rounded border"
                                                    style="max-height: 9rem"
                                                    preload="metadata"
                                                >
                                                    <source :src="attachment.url" :type="attachment.content_type">
                                                </video>
                                            </template>
                                            <template x-if="attachment.is_audio && attachment.url">
                                                <audio
                                                    controls
                                                    class="w-100"
                                                    preload="metadata"
                                                >
                                                    <source :src="attachment.url" :type="attachment.content_type">
                                                </audio>
                                            </template>
                                            <template x-if="! attachment.is_image && ! attachment.is_video && ! attachment.is_audio && attachment.url">
                                                <a
                                                    :href="attachment.url"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="btn btn-sm"
                                                    x-text="attachment.is_pdf ? 'PDF attachment' : 'Download attachment'"
                                                ></a>
                                            </template>
                                        </template>
                                    </div>
                                </template>
                                <p
                                    class="small text-secondary mt-2 mb-0"
                                    x-show="activeMessage.context_summary"
                                    x-text="activeMessage.context_summary"
                                ></p>
                            </div>

                            <div class="modal-footer flex-wrap">
                                <a
                                    x-show="activeMessage?.kind === 'website_lead' && activeMessage?.intake_url"
                                    :href="activeMessage.intake_url"
                                    data-comms-interrupt-primary
                                    class="btn btn-primary"
                                    @click="openWebsiteLeadIntake($event)"
                                >Check In</a>
                                <a
                                    x-show="activeMessage?.kind === 'portal' && activeMessage?.repair_order_url"
                                    :href="activeMessage.repair_order_url"
                                    data-comms-interrupt-primary
                                    class="btn btn-primary"
                                    @click="activeMessage?.show_mark_read_action ? markMessageRead() : dismissPortal()"
                                >Open RO</a>
                                <a
                                    x-show="(activeMessage?.kind === 'sms' || activeMessage?.kind === 'mms') && conversationUrl() !== ''"
                                    :href="conversationUrl()"
                                    data-comms-interrupt-primary
                                    data-comms-interrupt-open
                                    class="btn btn-primary"
                                    @click="openConversation($event)"
                                >Open Conversation</a>
                                <a
                                    x-show="activeMessage?.kind !== 'portal' && activeMessage?.direction === 'inbound' && activeMessage?.reply_url"
                                    :href="activeMessage.reply_url"
                                    data-comms-interrupt-primary
                                    class="btn btn-primary"
                                    @click="replyToMessage($event)"
                                >Reply</a>
                                <a
                                    x-show="activeMessage?.matched && activeMessage?.customer_url"
                                    :href="activeMessage.customer_url"
                                    class="btn"
                                >Open Customer</a>
                                <a
                                    x-show="! activeMessage?.matched && activeMessage?.create_contact_url && activeMessage?.kind !== 'website_lead'"
                                    :href="activeMessage.create_contact_url"
                                    data-comms-interrupt-primary
                                    class="btn btn-primary"
                                >Create Contact</a>
                                <a
                                    x-show="activeMessage?.kind === 'website_lead' && ! activeMessage?.matched && activeMessage?.create_contact_url"
                                    :href="activeMessage.create_contact_url"
                                    class="btn"
                                    @click="dismissWebsiteLead()"
                                >Create Contact</a>
                                <a
                                    x-show="! activeMessage?.matched && activeMessage?.intake_url && ! activeMessage?.reply_url && activeMessage?.kind !== 'website_lead'"
                                    :href="activeMessage.intake_url"
                                    class="btn"
                                >Start Check In</a>
                                <a
                                    x-show="activeMessage?.lookup_url"
                                    :href="activeMessage.lookup_url"
                                    class="btn"
                                >Lookup</a>
                                <button
                                    type="button"
                                    class="btn btn-ghost-secondary"
                                    @click="activeMessage?.kind === 'website_lead'
                                        ? dismissWebsiteLead()
                                        : (activeMessage?.kind === 'portal' ? dismissPortal() : dismissMessage())"
                                >Dismiss</button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
@endif
@endcan
