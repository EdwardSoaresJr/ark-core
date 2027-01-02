{{--
    In-context warranty management for the current RO. Compact Visit control opens this modal.
--}}
@php
    $warrantyOrg = $visitData['organization'];
    $warrantyAdjuster = $visitData['adjuster'];
    $warrantyEmail = $visitData['email'];
    $warrantyPhone = $visitData['phone'];
    $canLogActivity = $canManageRo && ! $repairOrder->isTerminal()
        && ($warrantyOrg !== null || $visitData['warranty_participant'] !== null || $visitData['participants']->isNotEmpty());
    $submitWorksheet = 'data-refresh-scope="worksheet" @submit.prevent="window.arkWorksheetFormSubmit($event)"';
    $savedOrg = $warrantyOrg ? [
        'id' => $warrantyOrg->id,
        'name' => $warrantyOrg->displayName(),
        'phone' => $warrantyPhone,
        'email' => $warrantyEmail,
    ] : null;
    $savedAdjuster = $warrantyAdjuster ? [
        'id' => $warrantyAdjuster->id,
        'name' => $warrantyAdjuster->name(),
        'subtitle' => $warrantyOrg?->displayName() ?? '',
    ] : null;
@endphp

<div
    class="modal modal-blur"
    :class="{ 'show d-block': $store.roOverlay.is('warranty') }"
    tabindex="-1"
    role="dialog"
    aria-modal="true"
    aria-labelledby="ro-warranty-title"
    x-cloak
    data-ro-modal="warranty"
    data-ro-warranty-modal
    x-data="arkRoWarrantyModal({
        savedOrg: @js($savedOrg),
        savedClaim: @js($repairOrder->warranty_claim_reference),
        savedAdjusterId: @js($repairOrder->warranty_adjuster_person_id),
        canManage: @js((bool) $canManageRo),
    })"
    @keydown.escape.window="if ($store.roOverlay.is('warranty')) { requestClose() }"
    @directory-picked.window="onDirectoryPicked($event.detail)"
>
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title d-flex align-items-center gap-2" id="ro-warranty-title">
                    <span>Warranty</span>
                    <span
                        class="text-secondary"
                        data-bs-toggle="tooltip"
                        title="Visit bookkeeping only. Does not change billing class, tax, authorization, or who pays."
                        aria-label="Warranty Assignment Is Visit Bookkeeping Only"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" class="icon icon-tabler" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
                            <path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0" />
                            <path d="M12 9h.01" />
                            <path d="M11 12h1v4h1" />
                        </svg>
                    </span>
                </h5>
                <button type="button" class="btn-close" aria-label="Close" @click="requestClose()"></button>
            </div>

            <div class="modal-body">
                @if ($canManageRo && $canUseDirectory)
                    <form
                        method="POST"
                        action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}"
                        data-refresh-scope="worksheet"
                        data-ro-warranty-form
                        @submit.prevent="canSave && window.arkWorksheetFormSubmit($event)"
                    >
                        @csrf
                        <input type="hidden" name="action" :value="submitAction">
                        <input type="hidden" name="organization_id" :value="org ? org.id : ''">

                        {{-- Company summary or picker --}}
                        <div class="mb-3" x-show="org && ! changingCompany" x-cloak>
                            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-secondary small">Warranty Company</div>
                                    <div class="fw-medium text-truncate" data-ro-warranty-name x-text="org?.name"></div>
                                    <div class="small text-secondary mt-1" x-show="org?.phone || org?.email">
                                        <span x-show="org?.phone" x-text="org?.phone"></span>
                                        <span x-show="org?.phone && org?.email" class="mx-1">·</span>
                                        <span x-show="org?.email" x-text="org?.email"></span>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm" data-ro-warranty-change @click="startChangeCompany()">Change Company</button>
                            </div>
                        </div>

                        <div class="mb-3" x-show="! org || changingCompany" x-cloak>
                            @include('operations.directory.partials.ro-picker', [
                                'type' => 'organization',
                                'field' => 'picker_organization_id',
                                'kind' => 'warranty',
                                'label' => 'Warranty Company',
                                'placeholder' => 'Browse or search warranty companies',
                                'createLabel' => 'company',
                            ])
                        </div>

                        <div class="row g-3 align-items-start mb-3">
                            <div class="col-md-6">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-1" style="min-height: 1.5rem;">
                                    <label class="form-label mb-0" for="ro-warranty-claim">Claim #</label>
                                </div>
                                <input
                                    type="text"
                                    class="form-control"
                                    id="ro-warranty-claim"
                                    name="claim_reference"
                                    maxlength="120"
                                    x-model="claim"
                                    placeholder="Claim or authorization #"
                                    data-ro-warranty-claim
                                >
                            </div>
                            <div class="col-md-6">
                                <div x-show="org" x-cloak>
                                    @include('operations.directory.partials.ro-picker', [
                                        'type' => 'person',
                                        'field' => 'adjuster_person_id',
                                        'label' => 'Adjuster',
                                        'organizationId' => $warrantyOrg?->id,
                                        'placeholder' => 'Browse or search adjusters',
                                        'selected' => $warrantyAdjuster,
                                        'selectedSubtitle' => $warrantyOrg?->displayName(),
                                        'createLabel' => 'representative',
                                    ])
                                </div>
                                <template x-if="! org">
                                    <div>
                                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1" style="min-height: 1.5rem;">
                                            <label class="form-label mb-0">Adjuster</label>
                                        </div>
                                        <div class="form-control-plaintext text-secondary small py-2">
                                            Select a warranty company first.
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </form>

                    @if ($warrantyOrg)
                        <div class="d-flex flex-wrap gap-2" data-ro-warranty-actions>
                            @if ($warrantyEmail || $warrantyPhone)
                                <form method="POST" action="{{ route('operations.communications.compose') }}" target="_blank" class="d-inline" data-ro-warranty-compose>
                                    @csrf
                                    <input type="hidden" name="repair_order_id" value="{{ $repairOrder->id }}">
                                    @if ($warrantyEmail)
                                        <input type="hidden" name="email" value="{{ $warrantyEmail }}">
                                    @else
                                        <input type="hidden" name="phone" value="{{ $warrantyPhone }}">
                                    @endif
                                    <button type="submit" class="btn btn-sm" data-ro-warranty-message>Message</button>
                                </form>
                            @endif
                            @if ($warrantyPhone && ($telHref = \App\Ark\Operations\PhoneNumber::telUri($warrantyPhone)))
                                <a class="btn btn-sm" href="{{ $telHref }}" data-ro-warranty-call>Call</a>
                            @endif
                            @if ($canLogActivity)
                                <button type="button" class="btn btn-sm btn-outline-primary" data-ro-warranty-log @click="$store.roOverlay.open('activity')">Log Activity</button>
                            @endif
                            <button type="button" class="btn btn-sm" data-ro-warranty-correspondence @click="$store.roOverlay.open('correspondence')">
                                Correspondence{{ $visitData['activity']->isNotEmpty() ? ' ('.$visitData['activity']->count().')' : '' }}
                            </button>
                        </div>
                    @endif
                @elseif ($warrantyOrg)
                    <div class="mb-3">
                        <div class="text-secondary small">Warranty Company</div>
                        <div class="fw-medium" data-ro-warranty-name>{{ $warrantyOrg->displayName() }}</div>
                        @if ($warrantyEmail || $warrantyPhone)
                            <div class="small text-secondary mt-1">
                                @if ($warrantyPhone)<span>{{ $warrantyPhone }}</span>@endif
                                @if ($warrantyPhone && $warrantyEmail)<span class="mx-1">·</span>@endif
                                @if ($warrantyEmail)<span>{{ $warrantyEmail }}</span>@endif
                            </div>
                        @endif
                    </div>
                    <dl class="row g-1 small mb-0">
                        <dt class="col-4 text-secondary fw-normal">Claim #</dt>
                        <dd class="col-8 fw-medium">{{ $repairOrder->warranty_claim_reference ?: 'None' }}</dd>
                        <dt class="col-4 text-secondary fw-normal">Adjuster</dt>
                        <dd class="col-8 fw-medium">{{ $warrantyAdjuster?->name() ?? 'None' }}</dd>
                    </dl>
                @else
                    <p class="small text-secondary mb-0">
                        {{ $canManageRo ? 'Directory access is needed to assign a warranty company.' : 'No warranty company on this visit.' }}
                    </p>
                @endif
            </div>

            <div class="modal-footer flex-wrap gap-2">
                @if ($canManageRo && $canUseDirectory && $warrantyOrg)
                    <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="me-auto" {!! $submitWorksheet !!} data-ro-warranty-clear-form @submit="if (! confirm('Remove the warranty assignment from this visit? The company and history stay in the directory.')) { $event.preventDefault(); }">
                        @csrf
                        <input type="hidden" name="action" value="clear">
                        <button type="submit" class="btn btn-outline-danger" data-ro-warranty-clear>Remove Assignment</button>
                    </form>
                @endif

                <button type="button" class="btn" @click="requestClose()" data-ro-warranty-cancel>Cancel</button>
                @if ($canManageRo && $canUseDirectory)
                    <button type="button" class="btn btn-primary" data-ro-warranty-save :disabled="! canSave" @click="save()">Save Changes</button>
                @endif
            </div>
        </div>
    </div>
</div>
