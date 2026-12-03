{{--
    In-context warranty management for the current RO. Opened from the compact Visit control.
    Keeps claim, adjuster, messaging, and correspondence together so the header stays short.
--}}
@php
    $warrantyOrg = $visitData['organization'];
    $warrantyAdjuster = $visitData['adjuster'];
    $warrantyEmail = $visitData['email'];
    $warrantyPhone = $visitData['phone'];
    $otherParticipants = $visitData['participants'];
    $canLogActivity = $canManageRo && ! $repairOrder->isTerminal()
        && ($warrantyOrg !== null || $visitData['warranty_participant'] !== null || $otherParticipants->isNotEmpty());
    $submitWorksheet = 'data-refresh-scope="worksheet" @submit.prevent="window.arkWorksheetFormSubmit($event)"';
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
    @keydown.escape.window="if ($store.roOverlay.is('warranty')) { $store.roOverlay.close() }"
>
    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
        <div class="modal-content" data-ro-warranty-modal>
            <div class="modal-header">
                <h5 class="modal-title" id="ro-warranty-title">Warranty for this visit</h5>
                <button type="button" class="btn-close" aria-label="Close" @click="$store.roOverlay.close()"></button>
            </div>
            <div class="modal-body">
                <p class="small text-secondary mb-3">
                    Warranty assignment is visit bookkeeping only. It does not change billing class, tax, authorization, or who pays.
                </p>

                @if ($warrantyOrg)
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
                        <div>
                            <div class="text-secondary small">Warranty company</div>
                            <div class="fw-medium" data-ro-warranty-name>
                                @if ($canUseDirectory)
                                    <a href="{{ route('operations.directory.organizations.show', $warrantyOrg) }}" class="text-reset" target="_blank" rel="noopener">{{ $warrantyOrg->displayName() }}</a>
                                @else
                                    {{ $warrantyOrg->displayName() }}
                                @endif
                            </div>
                            @if ($warrantyEmail || $warrantyPhone)
                                <div class="small text-secondary mt-1">
                                    @if ($warrantyPhone)<span>{{ $warrantyPhone }}</span>@endif
                                    @if ($warrantyPhone && $warrantyEmail)<span class="mx-1">·</span>@endif
                                    @if ($warrantyEmail)<span>{{ $warrantyEmail }}</span>@endif
                                </div>
                            @endif
                        </div>
                        @if ($canManageRo)
                            <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" {!! $submitWorksheet !!} data-ro-warranty-clear-form>
                                @csrf
                                <input type="hidden" name="action" value="clear">
                                <button type="submit" class="btn btn-sm btn-outline-danger" data-ro-warranty-clear>Remove company</button>
                            </form>
                        @endif
                    </div>

                    @if ($canManageRo)
                        <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="border rounded p-3 mb-3" {!! $submitWorksheet !!} data-ro-warranty-update x-data="{ addAdjuster: false }">
                            @csrf
                            <input type="hidden" name="action" value="update">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-5">
                                    <label class="form-label" for="ro-warranty-claim">Claim #</label>
                                    <input type="text" class="form-control" id="ro-warranty-claim" name="claim_reference" maxlength="120" value="{{ $repairOrder->warranty_claim_reference }}" placeholder="Claim or authorization #">
                                </div>
                                <div class="col-12 col-md-5">
                                    <label class="form-label" for="ro-warranty-adjuster">Adjuster</label>
                                    <select class="form-select" id="ro-warranty-adjuster" name="adjuster_person_id" :disabled="addAdjuster">
                                        <option value="">No adjuster</option>
                                        @foreach ($visitData['adjuster_options'] as $adjusterOption)
                                            <option value="{{ $adjusterOption->id }}" @selected((int) $repairOrder->warranty_adjuster_person_id === (int) $adjusterOption->id)>{{ $adjusterOption->name() }}</option>
                                        @endforeach
                                    </select>
                                    @if ($canUseDirectory)
                                        <button type="button" class="btn btn-link btn-sm p-0 mt-1" @click="addAdjuster = ! addAdjuster" x-text="addAdjuster ? 'Pick an existing adjuster' : 'New adjuster'"></button>
                                        <template x-if="addAdjuster">
                                            <div class="mt-1">
                                                @include('operations.directory.partials.ro-picker', ['type' => 'person', 'field' => 'adjuster_person_id', 'placeholder' => 'Adjuster name', 'organizationId' => $warrantyOrg->id])
                                            </div>
                                        </template>
                                    @endif
                                </div>
                                <div class="col-12 col-md-2">
                                    <button type="submit" class="btn btn-primary w-100" data-ro-warranty-save>Save</button>
                                </div>
                            </div>
                        </form>
                    @else
                        <dl class="row g-1 small mb-3">
                            <dt class="col-4 text-secondary fw-normal">Claim #</dt>
                            <dd class="col-8 fw-medium">{{ $repairOrder->warranty_claim_reference ?: 'None' }}</dd>
                            <dt class="col-4 text-secondary fw-normal">Adjuster</dt>
                            <dd class="col-8 fw-medium">{{ $warrantyAdjuster?->name() ?? 'None' }}</dd>
                        </dl>
                    @endif

                    <div class="d-flex flex-wrap gap-2 mb-1" data-ro-warranty-actions>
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
                            <button type="button" class="btn btn-sm btn-outline-primary" data-ro-warranty-log @click="$store.roOverlay.open('activity')">Log activity</button>
                        @endif
                        <button type="button" class="btn btn-sm" data-ro-warranty-correspondence @click="$store.roOverlay.open('correspondence')">
                            Correspondence{{ $visitData['activity']->isNotEmpty() ? ' ('.$visitData['activity']->count().')' : '' }}
                        </button>
                    </div>
                @elseif ($canManageRo)
                    @if ($canUseDirectory)
                        <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="border rounded p-3" {!! $submitWorksheet !!} data-ro-warranty-assign>
                            @csrf
                            <input type="hidden" name="action" value="assign">
                            @include('operations.directory.partials.ro-picker', ['type' => 'organization', 'field' => 'organization_id', 'kind' => 'warranty', 'placeholder' => 'Search warranty companies', 'label' => 'Warranty company'])
                            <div class="mt-2">
                                <label class="form-label" for="ro-warranty-claim-assign">Claim # <span class="text-secondary fw-normal">(optional)</span></label>
                                <input type="text" class="form-control" id="ro-warranty-claim-assign" name="claim_reference" maxlength="120" placeholder="Claim or authorization #">
                            </div>
                            <div class="text-end mt-3">
                                <button type="submit" class="btn btn-primary" data-ro-warranty-assign-submit>Assign company</button>
                            </div>
                        </form>
                    @else
                        <p class="small text-secondary mb-0">Directory access is needed to assign a warranty company.</p>
                    @endif
                @else
                    <p class="small text-secondary mb-0">No warranty company on this visit.</p>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn" @click="$store.roOverlay.close()">Done</button>
            </div>
        </div>
    </div>
</div>
