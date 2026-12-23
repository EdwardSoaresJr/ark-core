@php
    $money = fn (int $cents): string => \Brick\Money\Money::ofMinor($cents, 'USD')->formatTo('en_US');
    $suggestedCents = (int) ($financial['depositSuggestedCents'] ?? $financial['suggestedDepositCents'] ?? 0);
    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
    $receivedCents = (int) ($financial['depositReceivedCents'] ?? 0);
    $outstandingCents = (int) ($financial['depositOutstandingRequiredCents'] ?? 0);
    $approvedCents = (int) ($financial['depositApprovedCents'] ?? 0);
    $eligibleCents = (int) ($financial['depositEligibleCollectionCents'] ?? 0);
    $waived = (bool) ($financial['depositWaived'] ?? false);
    $primaryCents = $requestedCents > 0 ? $requestedCents : $suggestedCents;
    $primaryLabel = $requestedCents > 0 ? 'Requested deposit' : 'Suggested deposit';
    $policyLabel = (string) ($financial['depositPolicyLabel'] ?? 'Manually requested');
    $inherited = (bool) ($financial['depositPolicyInherited'] ?? true);
    $showCollect = ($financial['canRecordManualDeposit'] ?? false) || ($financial['canTakePaymentCapture'] ?? false);
    $collectInDepositSection = $showCollect && ! ($financial['canRecordPayment'] ?? false);
    $showEligible = $eligibleCents > 0 && $eligibleCents !== $primaryCents;
    $showDetails = $receivedCents > 0 || $outstandingCents > 0 || $approvedCents > 0 || $showEligible;
@endphp

<div class="border rounded p-2" data-deposit-summary>
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
            <div class="subheader mb-0">Deposit</div>
            <div class="small text-secondary">
                {{ $policyLabel }}{{ $inherited ? ' · shop default' : ' · this repair order' }}
            </div>
            <div class="small text-secondary">{{ $financial['depositStatusLabel'] ?? ($waived ? 'Waived' : 'Not requested') }}</div>
        </div>
        @if ($primaryCents > 0 && ! $waived)
            <div class="text-end">
                <div class="small text-secondary">{{ $primaryLabel }}</div>
                <div class="fw-bold ark-money" data-suggested-deposit-amount="{{ $repairOrder->repair_order_id }}">{{ $money($primaryCents) }}</div>
            </div>
        @endif
    </div>

    @if ($showDetails)
        <dl class="row small mt-2 mb-2">
            @if ($receivedCents > 0)
                <dt class="col-7">Payments received</dt>
                <dd class="col-5 text-end mb-1">{{ $money($receivedCents) }}</dd>
            @endif
            @if ($outstandingCents > 0)
                <dt class="col-7">Outstanding deposit</dt>
                <dd class="col-5 text-end mb-1">{{ $money($outstandingCents) }}</dd>
            @endif
            @if ($approvedCents > 0)
                <dt class="col-7">Authorized balance</dt>
                <dd class="col-5 text-end mb-1">{{ $financial['depositApproved'] ?? $money($approvedCents) }}</dd>
            @endif
            @if ($showEligible)
                <dt class="col-7">Eligible collection</dt>
                <dd class="col-5 text-end mb-0">{{ $financial['depositEligibleCollection'] ?? $money($eligibleCents) }}</dd>
            @endif
        </dl>
    @endif

    <div class="d-flex flex-column gap-2">
        @if ($collectInDepositSection)
            @include('operations.repair-orders.partials.financial-payment-workspace', [
                'repairOrder' => $repairOrder,
                'financial' => $financial,
                'estimateVersion' => $estimateVersion,
            ])
        @endif
        @if ($requestedCents > 0 && ! $waived)
            @include('operations.repair-orders.partials.financial-deposit-link-actions', [
                'repairOrder' => $repairOrder,
                'financial' => $financial,
            ])
        @else
            <button
                type="button"
                class="btn btn-outline-primary btn-sm"
                data-ops-deposit-manage-open="deposit-manage-template-{{ $repairOrder->repair_order_id }}"
            >
                Manage deposit
            </button>
        @endif
    </div>
</div>
