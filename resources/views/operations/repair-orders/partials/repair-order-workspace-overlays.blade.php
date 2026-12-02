{{--
    Repair order workspace overlays (Core #337). Included inside the worksheet root, outside the identity band.

    - #ro-history-overlay: the in-context vehicle history. Not a continuity panel, so an open overlay and its
      loaded tab survive worksheet saves (including "Add to estimate").
    - #ro-workspace-overlays: manage contacts, participants, log activity, correspondence. A continuity panel,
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
    $allParticipants = $repairOrder->participants()->with(['organization', 'person'])->orderBy('id')->get();
    $historyTabs = [
        'repairs' => ['label' => 'Repairs', 'count' => 'repairs'],
        'deferred' => ['label' => 'Deferred', 'count' => 'deferred'],
        'notes' => ['label' => 'Vehicle notes', 'count' => 'notes'],
        'inspections' => ['label' => 'Inspections', 'count' => 'inspections'],
        'other' => ['label' => 'Other', 'count' => 'warranty'],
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
        <div class="modal modal-blur" :class="{ 'show d-block': $store.roOverlay.is('contacts') }" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ro-contacts-title" x-cloak data-ro-modal="contacts" @keydown.escape.window="if ($store.roOverlay.is('contacts')) { $store.roOverlay.close() }">
            <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="ro-contacts-title">Contacts for {{ $repairOrder->customer->name }}</h5>
                        <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
                    </div>
                    <div class="modal-body">
                        @if (! $canUseDirectory)
                            <div class="alert alert-warning mb-0">You need directory access to assign contacts.</div>
                        @else
                            @if ($canManageCustomer)
                                @include('operations.customers.partials.contact-assignments', [
                                    'customer' => $repairOrder->customer,
                                    'submitMode' => 'worksheet',
                                    'currentVehicleId' => $repairOrder->vehicle_id,
                                ])
                            @endif
                            @if ($canManageRo)
                                @include('operations.repair-orders.partials.contact-overrides', ['repairOrder' => $repairOrder])
                            @endif
                        @endif
                    </div>
                    <div class="modal-footer"><button type="button" class="btn" @click="$store.roOverlay.close()">Done</button></div>
                </div>
            </div>
        </div>
    @endif

    {{-- Other participants --}}
    <div class="modal modal-blur" :class="{ 'show d-block': $store.roOverlay.is('participants') }" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ro-participants-title" x-cloak data-ro-modal="participants" @keydown.escape.window="if ($store.roOverlay.is('participants')) { $store.roOverlay.close() }">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="ro-participants-title">Participants on this visit</h5>
                    <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small" role="note">Participants are third parties on this visit. They never see the portal and are never shown on customer documents. Notes here are staff-only.</div>
                    @foreach ($allParticipants as $participant)
                        <div class="d-flex flex-wrap align-items-center gap-2 border rounded px-2 py-1 mb-1 small" data-ro-participant="{{ $participant->id }}">
                            <span class="badge bg-secondary-lt">{{ $participant->role->label() }}</span>
                            <span class="fw-medium">{{ $participant->displayLabel() }}</span>
                            @if (filled($participant->claim_reference))<span class="text-secondary">Claim {{ $participant->claim_reference }}</span>@endif
                            @if (filled($participant->authorization_reference))<span class="text-secondary">Auth {{ $participant->authorization_reference }}</span>@endif
                            @if (filled($participant->notes))<span class="text-secondary text-break">{{ $participant->notes }}</span>@endif
                            @if (in_array($participant->role, [RepairOrderParticipantRole::Warranty, RepairOrderParticipantRole::Adjuster], true))
                                <span class="ms-auto text-secondary">Managed in the Visit section</span>
                            @elseif ($canManageRo)
                                <form method="POST" action="{{ route('operations.repair-orders.participants.destroy', [$repairOrder, $participant]) }}" class="ms-auto" data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event)">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-ghost-danger">Remove</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                    @if ($allParticipants->isEmpty())
                        <p class="small text-secondary">No participants yet.</p>
                    @endif

                    @if ($canManageRo && $canUseDirectory)
                        <form method="POST" action="{{ route('operations.repair-orders.participants.store', $repairOrder) }}" class="border rounded p-2 mt-3" data-refresh-scope="worksheet" @submit.prevent="arkRoOverlaySubmit($event)" data-participant-form>
                            @csrf
                            <div class="subheader mb-2">Add a participant</div>
                            <div class="row g-2">
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="participant-role">Role</label>
                                    <select class="form-select" id="participant-role" name="role" required>
                                        @foreach ([RepairOrderParticipantRole::Supplier, RepairOrderParticipantRole::Driver, RepairOrderParticipantRole::Other] as $role)
                                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    @include('operations.directory.partials.ro-picker', ['type' => 'organization', 'field' => 'organization_id', 'label' => 'Company', 'placeholder' => 'Search companies', 'kind' => ''])
                                </div>
                                <div class="col-12 col-md-4">
                                    @include('operations.directory.partials.ro-picker', ['type' => 'person', 'field' => 'person_id', 'label' => 'Person', 'placeholder' => 'Search people'])
                                </div>
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="participant-auth">Reference</label>
                                    <input class="form-control" id="participant-auth" name="authorization_reference" maxlength="120" placeholder="PO, auth, or ticket #">
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="form-label" for="participant-notes">Staff note</label>
                                    <input class="form-control" id="participant-notes" name="notes" maxlength="2000" placeholder="Internal only">
                                </div>
                            </div>
                            <div class="text-end mt-2"><button type="submit" class="btn btn-primary btn-sm">Add participant</button></div>
                        </form>
                    @endif
                </div>
                <div class="modal-footer"><button type="button" class="btn" @click="$store.roOverlay.close()">Done</button></div>
            </div>
        </div>
    </div>

    {{-- Log activity with a participant: same log every other repair order entry uses. Nothing is sent. --}}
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
                                @foreach ($allParticipants as $participant)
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

    {{-- Correspondence: third-party activity already logged for this repair order. --}}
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
                                <span class="fw-medium text-reset">{{ $entryParticipant?->displayLabel() ?? 'Third party' }}</span>
                                <span>{{ $entry->occurred_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}</span>
                                <span class="text-capitalize">{{ str_replace('_', ' ', $entry->channel?->value ?? '') }} · {{ $entry->direction?->value }}</span>
                            </div>
                            <div class="text-break" style="white-space: pre-wrap;">{{ $entry->summary }}</div>
                        </div>
                    @empty
                        <p class="text-secondary mb-0">Nothing logged with warranty companies or other participants yet.</p>
                    @endforelse
                </div>
                <div class="modal-footer"><button type="button" class="btn" @click="$store.roOverlay.close()">Close</button></div>
            </div>
        </div>
    </div>

    <div class="modal-backdrop fade show" x-show="$store.roOverlay.active && $store.roOverlay.active !== 'history'" x-cloak @click="$store.roOverlay.close()"></div>
</div>
