{{--
    Repair order workspace overlays (Core #337). Included inside the worksheet root, outside the identity band.

    - #ro-history-overlay: the in-context vehicle history. Not a continuity panel, so an open overlay and its
      loaded tab survive worksheet saves (including "Add to estimate").
    - #ro-workspace-overlays: manage contacts, warranty activity log, correspondence. A continuity panel,
      so its lists refresh in place after a save; which one is open lives in the Alpine "roOverlay" store.
--}}
@php
    use App\Ark\Operations\Directory\Enums\EndpointChannel;
    use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
    use App\Ark\Operations\RepairOrders\Workspace\RepairOrderServiceHistoryPresenter;
    use App\Ark\Runtime\Authorization\ArkCapability;

    $overlayUser = auth()->user();
    $canManageRo = (bool) $overlayUser?->can(ArkCapability::RepairOrdersManage->value);
    $canManageCustomer = (bool) $overlayUser?->can(ArkCapability::CustomersManage->value);
    $canUseDirectory = (bool) $overlayUser?->can(ArkCapability::DirectoryManage->value);
    $overlayOpen = ! $repairOrder->isTerminal();
    $historyData = RepairOrderServiceHistoryPresenter::history($repairOrder);
    $visitData = RepairOrderServiceHistoryPresenter::visit($repairOrder);
    // Warranty/adjuster rows still back Log activity and Correspondence; generic Other-participants UI is retired.
    $allParticipants = $visitData['all_participants'];
    $warrantyActivityParticipants = $allParticipants->filter(
        fn ($participant) => in_array($participant->role, [RepairOrderParticipantRole::Warranty, RepairOrderParticipantRole::Adjuster], true)
    );
    $historyTabs = [
        'repairs' => ['label' => 'Repairs', 'count' => 'repairs'],
        'deferred' => ['label' => 'Deferred', 'count' => 'deferred'],
        'notes' => ['label' => 'Vehicle notes', 'count' => 'notes'],
        'inspections' => ['label' => 'Inspections', 'count' => 'inspections'],
        'other' => ['label' => 'Warranty history', 'count' => 'warranty'],
    ];
@endphp

@if ($repairOrder->vehicle_id)
    <div
        id="ro-history-overlay"
        data-ro-history-overlay
        x-data="arkRoHistoryOverlay({ url: @js(route('operations.repair-orders.history-overlay', $repairOrder)), counts: @js($historyData['counts']) })"
        @keydown.escape.window="if (open) { close() }"
    >
        @csrf
        <div class="modal modal-blur" :class="{ 'show d-block': open }" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ro-history-title" x-bind:aria-hidden="open ? 'false' : 'true'" x-cloak @click.self="close()">
            <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header flex-wrap gap-2">
                        <div>
                            <h5 class="modal-title" id="ro-history-title">Vehicle history</h5>
                            <div class="small text-secondary" data-history-scope-label>
                                <span x-show="scope === 'vehicle'">This vehicle only: {{ $repairOrder->vehicle?->display_name }}</span>
                                <span x-show="scope === 'customer'" x-cloak>Customer account (fleet): every vehicle for {{ $repairOrder->customer->name }}</span>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                            <div class="btn-group" role="group" aria-label="History scope">
                                <button type="button" class="btn btn-sm" :class="{ 'btn-primary': scope === 'vehicle' }" @click="setScope('vehicle')" data-history-scope="vehicle">This vehicle</button>
                                <button type="button" class="btn btn-sm" :class="{ 'btn-primary': scope === 'customer' }" @click="setScope('customer')" data-history-scope="customer">Customer account (fleet)</button>
                            </div>
                            <input type="search" class="form-control form-control-sm" style="width: 14rem;" placeholder="Search this tab" aria-label="Search history" x-model="q" @input="searchChanged()">
                            <button type="button" class="btn-close" aria-label="Close history" @click="close()"></button>
                        </div>
                    </div>
                    <div class="modal-body">
                        <ul class="nav nav-tabs mb-3" role="tablist" aria-label="History sections">
                            @foreach ($historyTabs as $tabKey => $historyTab)
                                <li class="nav-item" role="presentation">
                                    <button type="button" class="nav-link" :class="{ active: tab === '{{ $tabKey }}' }" role="tab" @click="setTab('{{ $tabKey }}')" data-history-tab-button="{{ $tabKey }}">
                                        {{ $historyTab['label'] }}
                                        <span class="badge bg-secondary-lt ms-1" x-text="counts['{{ $historyTab['count'] }}'] ?? 0"></span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                        <div class="row g-2 align-items-end mb-3" x-show="filtersApply" x-cloak data-history-filters>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-0" for="history-from">From date</label>
                                <input type="date" class="form-control form-control-sm" id="history-from" x-model="from" @change="filtersChanged()">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label small mb-0" for="history-to">To date</label>
                                <input type="date" class="form-control form-control-sm" id="history-to" x-model="to" @change="filtersChanged()">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-0" for="history-mileage-min">Min mileage</label>
                                <input type="number" min="0" inputmode="numeric" class="form-control form-control-sm" id="history-mileage-min" x-model="mileageMin" @input="filtersChanged()">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label small mb-0" for="history-mileage-max">Max mileage</label>
                                <input type="number" min="0" inputmode="numeric" class="form-control form-control-sm" id="history-mileage-max" x-model="mileageMax" @input="filtersChanged()">
                            </div>
                            <div class="col-12 col-md-2">
                                <button type="button" class="btn btn-sm w-100" x-show="filtersActive" x-cloak @click="clearFilters()" data-history-clear-filters>Clear filters</button>
                            </div>
                        </div>
                        <div class="alert py-2 small" :class="'alert-' + messageTone" x-show="message" x-text="message" x-cloak role="status"></div>
                        <div class="text-secondary small mb-2" x-show="loading" x-cloak>Loading…</div>
                        <div x-ref="content" x-html="html" @click="onContentClick($event)" @submit="onContentSubmit($event)"></div>
                    </div>
                    <div class="modal-footer">
                        <span class="small text-secondary me-auto">Your repair order stays open behind this window.</span>
                        <button type="button" class="btn" @click="close()">Close</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-backdrop fade show" x-show="open" x-cloak @click="close()"></div>
    </div>
@endif

<div id="ro-workspace-overlays" data-ro-workspace-overlays>
    {{-- Manage customer contacts --}}
    @if ($canManageCustomer || $canManageRo)
        <div
            class="modal modal-blur"
            :class="{ 'show d-block': $store.roOverlay.is('contacts') }"
            tabindex="-1"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ro-contacts-title"
            x-cloak
            data-ro-modal="contacts"
            @keydown.escape.window="if ($store.roOverlay.is('contacts')) { $store.roOverlay.close() }"
            x-data="arkRoContactsModal({ url: @js(route('operations.repair-orders.contacts-modal', $repairOrder)) })"
        >
            <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ro-contacts-title">Contacts for {{ $repairOrder->customer->name }}</h5>
                        <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
                    </div>
                    <div class="modal-body" data-ro-contacts-modal-body>
                        <div class="text-secondary small" x-show="status === 'loading'">Loading contacts…</div>
                        <div class="alert alert-danger" x-show="status === 'error'" x-text="error" x-cloak></div>
                        <div x-ref="contactsBody" x-show="status === 'ready'"></div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn" @click="$store.roOverlay.close()">Done</button></div>
                </div>
            </div>
        </div>
    @endif

    {{-- Log activity with a warranty/adjuster participant: same log every other repair order entry uses. Nothing is sent. --}}
    @if ($canManageRo && $overlayOpen)
        <div class="modal modal-blur" :class="{ 'show d-block': $store.roOverlay.is('activity') }" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ro-activity-title" x-cloak data-ro-modal="activity" @keydown.escape.window="if ($store.roOverlay.is('activity')) { $store.roOverlay.close() }">
            <div class="modal-dialog" role="document">
                <form class="modal-content" method="POST" action="{{ route('operations.repair-orders.communications.store', $repairOrder) }}" data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event, { close: true })" data-activity-form>
                    @csrf
                    <input type="hidden" name="communication_type" value="advisor_note">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ro-activity-title">Log activity</h5>
                        <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-secondary">Records what happened. Nothing is sent from here.</p>
                        <div class="mb-2">
                            <label class="form-label" for="activity-participant">With</label>
                            {{-- The participant carries organization_id / person_id; the log stores them with this repair order. --}}
                            <select class="form-select" id="activity-participant" name="participant_id" required data-activity-participant>
                                @foreach ($warrantyActivityParticipants as $participant)
                                    <option value="{{ $participant->id }}" @selected((int) ($visitData['warranty_participant']?->id) === (int) $participant->id)>{{ $participant->role->label() }}: {{ $participant->displayLabel() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label" for="activity-channel">How</label>
                                <select class="form-select" id="activity-channel" name="channel" required>
                                    <option value="phone">Phone call</option>
                                    <option value="email">Email</option>
                                    <option value="in_person">In person</option>
                                    <option value="internal">Other</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="activity-direction">Direction</label>
                                <select class="form-select" id="activity-direction" name="direction" required>
                                    <option value="outbound">We contacted them</option>
                                    <option value="inbound">They contacted us</option>
                                </select>
                            </div>
                        </div>
                        <label class="form-label" for="activity-summary">What happened</label>
                        <textarea class="form-control" id="activity-summary" name="summary" rows="3" maxlength="1000" required placeholder="Claim approved up to $850, authorization # given."></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn" @click="$store.roOverlay.close()">Cancel</button>
                        <button type="submit" class="btn btn-primary">Log activity</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Correspondence: warranty activity already logged for this repair order. --}}
    <div class="modal modal-blur" :class="{ 'show d-block': $store.roOverlay.is('correspondence') }" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ro-correspondence-title" x-cloak data-ro-modal="correspondence" @keydown.escape.window="if ($store.roOverlay.is('correspondence')) { $store.roOverlay.close() }">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ro-correspondence-title">Correspondence on this repair order</h5>
                    <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
                </div>
                <div class="modal-body">
                    @forelse ($visitData['activity'] as $entry)
                        @php($entryParticipant = $allParticipants->firstWhere('id', (int) ($entry->conversationMessage?->metadata['participant_id'] ?? 0)))
                        <div class="border rounded px-2 py-1 mb-2 small" data-ro-correspondence="{{ $entry->id }}">
                            <div class="d-flex flex-wrap gap-2 text-secondary">
                                <span class="fw-medium text-reset">{{ $entryParticipant?->displayLabel() ?? 'Warranty contact' }}</span>
                                <span>{{ $entry->occurred_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</span>
                                <span class="text-capitalize">{{ str_replace('_', ' ', $entry->channel?->value ?? '') }} · {{ $entry->direction?->value }}</span>
                            </div>
                            <div class="text-break" style="white-space: pre-wrap;">{{ $entry->summary }}</div>
                        </div>
                    @empty
                        <p class="text-secondary mb-0">Nothing logged with warranty companies yet.</p>
                    @endforelse
                </div>
                <div class="modal-footer"><button type="button" class="btn" @click="$store.roOverlay.close()">Close</button></div>
            </div>
        </div>
    </div>

    @include('operations.repair-orders.partials.repair-order-warranty-modal', [
        'repairOrder' => $repairOrder,
        'visitData' => $visitData,
        'canManageRo' => $canManageRo,
        'canUseDirectory' => $canUseDirectory,
    ])

    <div class="modal-backdrop fade show" x-show="$store.roOverlay.active && $store.roOverlay.active !== 'history'" x-cloak @click="$store.roOverlay.close()"></div>
</div>
