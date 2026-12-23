@php
    $money = fn (int $cents): string => \Brick\Money\Money::ofMinor($cents, 'USD')->formatTo('en_US');
    $suggestedCents = (int) ($financial['depositSuggestedCents'] ?? $financial['suggestedDepositCents'] ?? 0);
    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
    $receivedCents = (int) ($financial['depositReceivedCents'] ?? 0);
    $outstandingCents = (int) ($financial['depositOutstandingRequiredCents'] ?? 0);
    $remainingCents = (int) ($financial['depositRemainingCollectibleCents'] ?? 0);
    $approvedCents = (int) ($financial['depositApprovedCents'] ?? 0);
    $policyLabel = (string) ($financial['depositPolicyLabel'] ?? 'Manually requested');
    $inherited = (bool) ($financial['depositPolicyInherited'] ?? true);
@endphp

<div class="border rounded p-2" data-deposit-summary>
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <div class="subheader mb-0">Deposit</div>
            <div class="small text-secondary">
                {{ $policyLabel }}{{ $inherited ? ' · shop default' : ' · this repair order' }}
            </div>
            @if (! empty($financial['depositCalculationSummary']))
                <div class="small text-secondary">{{ $financial['depositCalculationSummary'] }}</div>
            @endif
        </div>
        @if ($suggestedCents > 0)
            <div class="text-end">
                <div class="small text-secondary">Suggested deposit</div>
                <div class="fw-bold ark-money" data-suggested-deposit-amount="{{ $repairOrder->repair_order_id }}">{{ $money($suggestedCents) }}</div>
            </div>
        @endif
    </div>

    <dl class="row small mt-2 mb-2">
        @if ($requestedCents > 0)
            <dt class="col-7">Requested deposit</dt>
            <dd class="col-5 text-end mb-1">{{ $money($requestedCents) }}</dd>
        @endif
        @if ($receivedCents > 0)
            <dt class="col-7">Deposit received</dt>
            <dd class="col-5 text-end mb-1">{{ $money($receivedCents) }}</dd>
        @endif
        @if ($outstandingCents > 0)
            <dt class="col-7">Outstanding required deposit</dt>
            <dd class="col-5 text-end mb-1">{{ $money($outstandingCents) }}</dd>
        @elseif ($requestedCents === 0 && $suggestedCents > 0)
            <dt class="col-7">Required deposit</dt>
            <dd class="col-5 text-end mb-1">Not requested</dd>
        @endif
        @if ($remainingCents > 0)
            <dt class="col-7">Remaining collectible</dt>
            <dd class="col-5 text-end mb-0">{{ $money($remainingCents) }}</dd>
        @elseif ($approvedCents === 0 && $suggestedCents > 0)
            <dt class="col-7">Remaining collectible</dt>
            <dd class="col-5 text-end mb-0">Awaiting approval</dd>
        @endif
    </dl>

    @if ($approvedCents === 0 && $remainingCents > 0)
        <p class="small text-secondary mb-2">Recommended work is not approved yet. Remaining collectible is the recommended balance, not a required deposit.</p>
    @elseif ($outstandingCents === 0 && $remainingCents > 0)
        <p class="small text-secondary mb-2">No required deposit is outstanding. The remaining collectible balance is still due for the approved work.</p>
    @endif

    <div class="d-flex flex-column gap-2">
        @if (count($financial['suggestedDepositBreakdown'] ?? []) > 0)
            <button
                type="button"
                class="btn btn-outline-secondary btn-sm"
                data-ops-deposit-breakdown-open="deposit-breakdown-template-{{ $repairOrder->repair_order_id }}"
            >
                View breakdown
            </button>
        @endif
        <button
            type="button"
            class="btn btn-primary btn-sm"
            data-ops-deposit-manage-open="deposit-manage-template-{{ $repairOrder->repair_order_id }}"
        >
            Manage Deposit
        </button>
    </div>
</div>
