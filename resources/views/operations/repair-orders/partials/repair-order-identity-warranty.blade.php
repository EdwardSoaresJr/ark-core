{{--
    Visit section: warranty company, claim, adjuster, and other participants.
    Warranty is third-party bookkeeping only. It never changes billing posture, scope warranty billing, or the customer's bill.
--}}
@php
    $warrantyOrg = $visitParties['organization'];
    $warrantyAdjuster = $visitParties['adjuster'];
    $warrantyEmail = $visitParties['email'];
    $warrantyPhone = $visitParties['phone'];
    $otherParticipants = $visitParties['participants'];
    // Log activity is available as soon as a warranty company (or other participant) is on this visit.
    $canLogActivity = $canManageRepairOrder && ! $repairOrder->isTerminal()
        && ($warrantyOrg !== null || $visitParties['warranty_participant'] !== null || $otherParticipants->isNotEmpty());
    $submitWorksheet = 'data-refresh-scope="worksheet" @submit.prevent="window.arkWorksheetFormSubmit($event)"';
@endphp

<div class="mt-2 pt-2 border-top" data-ro-warranty>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
        <span class="text-secondary small">Warranty</span>
        @if ($warrantyOrg)
            <span class="fw-bold small" data-ro-warranty-name>
                @if ($canUseDirectory)
                    <a href="{{ route('operations.directory.organizations.show', $warrantyOrg) }}" class="text-reset" target="_blank" rel="noopener">{{ $warrantyOrg->displayName() }}</a>
                @else
                    {{ $warrantyOrg->displayName() }}
                @endif
            </span>
        @elseif (! $canManageRepairOrder)
            <span class="small fw-medium">None</span>
        @endif
    </div>

    @if ($warrantyOrg)
        @if ($canManageRepairOrder)
            <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="small" {!! $submitWorksheet !!} data-ro-warranty-update x-data="{ addAdjuster: false }">
                @csrf
                <input type="hidden" name="action" value="update">
                <div class="row g-1 align-items-end">
                    <div class="col-12">
                        <label class="form-label mb-0 small" for="ro-warranty-claim">Claim #</label>
                        <input type="text" class="form-control form-control-sm" id="ro-warranty-claim" name="claim_reference" maxlength="120" value="{{ $repairOrder->warranty_claim_reference }}" placeholder="Claim or authorization #">
                    </div>
                    <div class="col-12">
                        <label class="form-label mb-0 small" for="ro-warranty-adjuster">Adjuster</label>
                        <select class="form-select form-select-sm" id="ro-warranty-adjuster" name="adjuster_person_id" :disabled="addAdjuster">
                            <option value="">No adjuster</option>
                            @foreach ($visitParties['adjuster_options'] as $adjusterOption)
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
                    <div class="col-12 d-flex gap-2 mt-1">
                        <button type="submit" class="btn btn-sm btn-primary">Save claim</button>
                    </div>
                </div>
            </form>
            <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="mt-1" {!! $submitWorksheet !!} data-ro-warranty-clear-form>
                @csrf
                <input type="hidden" name="action" value="clear">
                <button type="submit" class="btn btn-link btn-sm p-0 text-danger" data-ro-warranty-clear>Clear warranty company</button>
            </form>
        @else
            <dl class="row g-0 small mb-1">
                <dt class="col-4 text-secondary fw-normal">Claim #</dt>
                <dd class="col-8 fw-medium">{{ $repairOrder->warranty_claim_reference ?: 'None' }}</dd>
                <dt class="col-4 text-secondary fw-normal">Adjuster</dt>
                <dd class="col-8 fw-medium">{{ $warrantyAdjuster?->name() ?? 'None' }}</dd>
            </dl>
        @endif

        <div class="small text-secondary mt-2 mb-1" data-ro-warranty-next-steps>
            After the company is assigned: save claim # and adjuster above, then Message / Call / Log activity below.
        </div>
        <div class="d-flex flex-wrap gap-2 small mt-1" data-ro-warranty-actions>
            @if ($warrantyEmail || $warrantyPhone)
                {{-- Opens Communications compose (new tab, worksheet stays put) and ties the thread to this repair order only. --}}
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
                <button type="button" class="btn btn-sm btn-outline-primary" data-ro-warranty-log @click="{{ $openOverlay('activity') }}">Log activity</button>
            @endif
            <button type="button" class="btn btn-sm" data-ro-warranty-correspondence @click="{{ $openOverlay('correspondence') }}">
                Correspondence{{ $visitParties['activity']->isNotEmpty() ? ' ('.$visitParties['activity']->count().')' : '' }}
            </button>
            @if ($canUseDirectory)
                <a class="btn btn-sm" href="{{ route('operations.directory.organizations.correspondence', ['organization' => $warrantyOrg, 'repair_order' => $repairOrder->id]) }}" target="_blank" rel="noopener" data-ro-warranty-threads>Threads</a>
            @endif
        </div>
    @elseif ($canManageRepairOrder)
        @if ($canUseDirectory)
            <form method="POST" action="{{ route('operations.repair-orders.warranty.update', $repairOrder) }}" class="small" {!! $submitWorksheet !!} data-ro-warranty-assign>
                @csrf
                <input type="hidden" name="action" value="assign">
                @include('operations.directory.partials.ro-picker', ['type' => 'organization', 'field' => 'organization_id', 'kind' => 'warranty', 'placeholder' => 'Assign a warranty company', 'label' => null])
                <div class="d-flex gap-2 mt-1">
                    <input type="text" class="form-control form-control-sm" name="claim_reference" maxlength="120" placeholder="Claim # (optional)" aria-label="Claim number">
                    <button type="submit" class="btn btn-sm btn-primary">Assign</button>
                </div>
                <p class="form-hint mb-0 mt-1">Assign opens claim #, adjuster, Message, Call, and Log activity for this visit.</p>
            </form>
        @else
            <p class="small text-secondary mb-0">Directory access is needed to assign a warranty company.</p>
        @endif
    @endif

    <div class="small mt-2" data-ro-participants-summary>
        <span class="text-secondary">Other participants:</span>
        <span class="fw-medium">{{ $otherParticipants->count() }}</span>
        @if ($canManageRepairOrder || $otherParticipants->isNotEmpty())
            <button type="button" class="btn btn-link btn-sm p-0 ms-1" data-ro-participants-manage @click="{{ $openOverlay('participants') }}">{{ $canManageRepairOrder ? 'Manage' : 'View' }}</button>
        @endif
    </div>
</div>
