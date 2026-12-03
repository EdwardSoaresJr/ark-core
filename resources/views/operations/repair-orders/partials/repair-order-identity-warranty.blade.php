{{--
    Visit section: compact warranty control. Full management lives in the warranty overlay.
    Warranty is third-party bookkeeping only. It never changes billing, tax, or the customer's bill.
--}}
@php
    $warrantyOrg = $visitParties['organization'];
    $warrantyAdjuster = $visitParties['adjuster'];
    $otherParticipants = $visitParties['participants'];
    $claim = trim((string) ($repairOrder->warranty_claim_reference ?? ''));
    $claimMissing = $warrantyOrg !== null && $claim === '';
    $adjusterMissing = $warrantyOrg !== null && $warrantyAdjuster === null;

    if ($warrantyOrg === null) {
        $warrantyState = 'none';
        $warrantyLabel = 'No warranty';
        $warrantyTitle = 'Assign a warranty company for this visit';
        $warrantyIcon = 'ti-shield-off';
    } elseif ($claimMissing || $adjusterMissing) {
        $warrantyState = 'incomplete';
        $parts = array_values(array_filter([
            $claimMissing ? 'claim #' : null,
            $adjusterMissing ? 'adjuster' : null,
        ]));
        $warrantyLabel = 'Warranty incomplete';
        $warrantyTitle = $warrantyOrg->displayName().' — missing '.implode(' and ', $parts);
        $warrantyIcon = 'ti-shield-exclamation';
    } else {
        $warrantyState = 'assigned';
        $warrantyLabel = \Illuminate\Support\Str::limit($warrantyOrg->displayName(), 28);
        $warrantyTitle = $warrantyOrg->displayName()
            .' · Claim '.$claim
            .' · '.$warrantyAdjuster->name();
        $warrantyIcon = 'ti-shield-check';
    }
@endphp

<div class="mt-2 pt-2 border-top" data-ro-warranty data-ro-warranty-state="{{ $warrantyState }}">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="text-secondary small">Warranty</span>
        <button
            type="button"
            class="btn btn-sm {{ $warrantyState === 'incomplete' ? 'btn-outline-warning' : 'btn-outline-secondary' }} d-inline-flex align-items-center gap-1"
            data-ro-warranty-open
            title="{{ $warrantyTitle }}"
            aria-label="{{ $warrantyTitle }}"
            @click="{{ $openOverlay('warranty') }}"
        >
            <i class="ti {{ $warrantyIcon }}" aria-hidden="true"></i>
            <span class="text-truncate" style="max-width: 11rem;" data-ro-warranty-label>{{ $warrantyLabel }}</span>
            @if ($warrantyState === 'incomplete')
                <span class="badge bg-warning-lt text-warning-fg">Needs info</span>
            @elseif ($warrantyState === 'assigned')
                <span class="badge bg-secondary-lt">Assigned</span>
            @endif
        </button>
    </div>

    <div class="small mt-2" data-ro-participants-summary>
        <span class="text-secondary">Other participants:</span>
        <span class="fw-medium">{{ $otherParticipants->count() }}</span>
        @if ($canManageRepairOrder || $otherParticipants->isNotEmpty())
            <button type="button" class="btn btn-link btn-sm p-0 ms-1" data-ro-participants-manage @click="{{ $openOverlay('participants') }}">{{ $canManageRepairOrder ? 'Manage' : 'View' }}</button>
        @endif
    </div>
</div>
