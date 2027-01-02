@props([
    'totals',
    'taxLabel',
    'financial' => null,
    'repairOrder' => null,
    'approvalForecast' => null,
    'linesNeedingAuthorization' => null,
    'taxJurisdictionInteractive' => false,
])

@php
    $hasFinancial = is_array($financial);
    $hasIssuedInvoice = $hasFinancial && ($financial['hasIssuedInvoice'] ?? false);
    $unappliedDepositsCents = $hasFinancial ? (int) ($financial['unappliedDepositsCents'] ?? 0) : 0;
    $depositsAppliedCents = $hasFinancial ? (int) ($financial['depositsAppliedCents'] ?? 0) : 0;
    $paymentsAppliedCents = $hasFinancial ? (int) ($financial['paymentsAppliedCents'] ?? 0) : 0;
    $creditsAppliedCents = $hasFinancial ? (int) ($financial['creditsAppliedCents'] ?? 0) : 0;
    $showPreInvoiceSettlement = $hasFinancial && ! $hasIssuedInvoice && $unappliedDepositsCents > 0;
    $showPostInvoiceSettlement = $hasFinancial && $hasIssuedInvoice;
    $showSuggestedDeposit = $hasFinancial
        && ($financial['canRecordDeposit'] ?? false)
        && count($financial['suggestedDepositBreakdown'] ?? []) > 0;
    $depositBreakdownTemplateId = $repairOrder
        ? 'deposit-breakdown-template-'.$repairOrder->repair_order_id
        : null;
    $showDepositPartsRow = $showSuggestedDeposit
        && ($financial['suggestedDepositParts'] ?? null)
        && ($financial['suggestedDepositDiagnostics'] ?? null);
    $showDepositDiagnosticsRow = $showDepositPartsRow;
    $linesNeedingAuthorization = collect($linesNeedingAuthorization ?? []);
    $workAuthorization = $repairOrder ? app(\App\Ark\Operations\RepairOrders\WorkCompletionAuthorization::class) : null;
    $approvedBeforeIncrease = $workAuthorization?->approvedSubtotalsBeforeIncrease($repairOrder) ?? [];
    $removedSinceApproval = $workAuthorization?->approvedLinesRemoved($repairOrder) ?? [];
    $pendingCentsFor = fn ($line): int => $workAuthorization
        ? $workAuthorization->pendingApprovalCents($repairOrder, $line)
        : (int) ($line->total_cents ?? 0);
    $needsAuthorizationCents = (int) $linesNeedingAuthorization->sum($pendingCentsFor);
    $hasAddedLines = $linesNeedingAuthorization->contains(fn ($line): bool => ! isset($approvedBeforeIncrease[(int) $line->id]));
    $hasCloseout = isset($closeout) && trim($closeout) !== '';
    $approvedTotals = $repairOrder
        ? app(\App\Ark\Operations\Financial\EstimateTotalsCalculator::class)->approvedTotalsForRead($repairOrder)
        : null;
    $balanceDueLabel = $hasFinancial
        ? ($financial['projectedBalance'] ?? $financial['balanceDue'] ?? $financial['estimatedDueAtPickup'] ?? null)
        : null;
    $canSeeProfitability = \App\Ark\Operations\RepairOrders\RepairOrderLineItemPresentation::canSeeLineFinancials(auth()->user());
    $profitability = ($canSeeProfitability && $repairOrder)
        ? \App\Ark\Operations\RepairOrders\RepairOrderProfitabilityPresentation::forRepairOrder($repairOrder, $totals)
        : null;
@endphp

<div
    {{ $attributes->class(['card']) }}
    @if ($hasCloseout)
        x-data="{ totalsTab: window.location.hash === '#financial-rail' ? 'closeout' : 'estimate' }"
        @ops-show-closeout.window="totalsTab = 'closeout'"
        @hashchange.window="if (window.location.hash === '#financial-rail') totalsTab = 'closeout'"
    @endif
>
    <div class="card-header">
        @if ($hasCloseout)
            <ul class="nav nav-tabs card-header-tabs" role="tablist" aria-label="Estimate Money">
                <li class="nav-item" role="presentation">
                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-totals-tab="estimate"
                        :class="{ active: totalsTab === 'estimate' }"
                        :aria-selected="totalsTab === 'estimate'"
                        @click="totalsTab = 'estimate'; if (window.location.hash === '#financial-rail') history.replaceState(null, '', window.location.pathname + window.location.search)"
                    >Order summary<span class="visually-hidden">Estimate Total</span></button>
                </li>
                <li class="nav-item" role="presentation">
                    <button
                        type="button"
                        class="nav-link"
                        role="tab"
                        data-totals-tab="closeout"
                        :class="{ active: totalsTab === 'closeout' }"
                        :aria-selected="totalsTab === 'closeout'"
                        @click="totalsTab = 'closeout'; history.replaceState(null, '', '#financial-rail')"
                    >Closeout</button>
                </li>
            </ul>
        @else
            <h3 class="card-title">Order summary</h3>
            <span class="visually-hidden">Estimate Total</span>
        @endif
    </div>

    @if ($hasCloseout && $financial)
        {{-- Shown only while the rail scrolls on its own (tabler.css), pinned under the tabs so Closeout keeps its totals in view. Its own financial-position region, so every refresh that moves those figures replaces it. --}}
        <dl id="rail-closeout-summary" class="ops-rail-summary card-body py-2 border-bottom mb-0 small" x-show="totalsTab === 'closeout'" data-continuity-region="financial-position" data-rail-summary>
            @if ($financial['hasIssuedInvoice'] ?? false)
                <div>
                    <dt class="fw-normal text-secondary">Invoice total</dt>
                    <dd class="mb-0 fw-semibold ark-money">{{ $financial['invoiceTotal'] }}</dd>
                </div>
                @if ($financial['invoiceOverpaid'] ?? null)
                    <div class="text-end text-danger">
                        <dt class="fw-normal">Credit due</dt>
                        <dd class="mb-0 fw-bold ark-money">{{ $financial['invoiceOverpaid'] }}</dd>
                    </div>
                @else
                    <div class="text-end">
                        <dt class="fw-normal text-secondary">Settlement balance</dt>
                        <dd class="mb-0 fw-bold ark-money">{{ $financial['settlementBalanceDue'] ?? $financial['balanceDue'] }}</dd>
                    </div>
                @endif
            @else
                <div>
                    <dt class="fw-normal text-secondary">Estimate total</dt>
                    <dd class="mb-0 fw-semibold ark-money">{{ $financial['estimateTotal'] }}</dd>
                </div>
                <div class="text-end">
                    <dt class="fw-normal text-secondary">Owe today</dt>
                    <dd class="mb-0 fw-bold ark-money">{{ $financial['oweToday'] ?? $financial['projectedBalance'] }}</dd>
                </div>
            @endif
        </dl>
    @endif

    <div @if ($hasCloseout) x-show="totalsTab === 'estimate'" @endif>
    <div id="authorized-money" data-continuity-region="authorized-money">
        @include('operations.repair-orders.partials.repair-order-approval-forecast', [
            'approvalForecast' => $approvalForecast,
        ])
    </div>

    <div id="estimate-totals-region" data-continuity-region="totals">
        <dl class="card-body mb-0">
            @if ($repairOrder)
                <div class="mb-1">
                    @include('operations.repair-orders.partials.repair-order-billing-minimum-summary', [
                        'repairOrder' => $repairOrder,
                    ])
                </div>
            @endif
            <div class="d-flex justify-content-between align-items-baseline gap-3 border-bottom pb-2 mb-1" data-total-row="final">
                <dt class="h3 mb-0">Estimate total</dt>
                <dd class="h3 mb-0 ark-money">{{ $totals->format($totals->totalCents()) }}</dd>
            </div>
            @if ($needsAuthorizationCents > 0)
                <div class="d-flex justify-content-between align-items-baseline gap-3 py-1" data-total-row="pending">
                    <dt class="fw-semibold mb-0">Pending approvals</dt>
                    <dd class="mb-0 fw-bold ark-money">{{ $totals->format($needsAuthorizationCents) }}</dd>
                </div>
            @endif
            @if ($approvedTotals)
                <div class="d-flex justify-content-between align-items-baseline gap-3 py-1 ark-ro-approved-subtotal" data-total-row="approved-subtotal">
                    <dt class="fw-semibold mb-0">
                        Approved subtotal
                        <span class="d-block small fw-normal text-secondary">Before tax</span>
                    </dt>
                    <dd class="mb-0 fw-bold ark-money">{{ $totals->format($approvedTotals->subtotalBeforeTaxCents()) }}</dd>
                </div>
            @endif
            <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                <dt class="fw-normal text-secondary">Labor</dt>
                <dd class="mb-0 fw-semibold ark-money">{{ $totals->format($totals->laborCents()) }}</dd>
            </div>
            <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                <dt class="fw-normal text-secondary">Parts</dt>
                <dd class="mb-0 fw-semibold ark-money">{{ $totals->format($totals->partsCents()) }}</dd>
            </div>
            <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                <dt class="fw-normal text-secondary">Fees</dt>
                <dd class="mb-0 fw-semibold ark-money">{{ $totals->format($totals->feesCents()) }}</dd>
            </div>
            @if ($totals->standingDiscountCents() > 0)
                @php
                    $standingDiscountLabel = $repairOrder
                        ? \App\Ark\Operations\Financial\StandingDiscountPresentation::label(
                            $repairOrder->customer?->customer_type,
                            $totals->standingDiscountCents(),
                        ) ?? 'Discount'
                        : 'Discount';
                @endphp
                <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                    <dt class="fw-normal text-secondary">{{ $standingDiscountLabel }}</dt>
                    <dd class="mb-0 fw-semibold text-green ark-money">−{{ $totals->format($totals->standingDiscountCents()) }}</dd>
                </div>
            @endif
            @php
                use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
                use App\Ark\Operations\Settings\ShopSettings;

                $taxStamp = is_array($repairOrder?->tax_profile) ? $repairOrder->tax_profile : [];
                $taxRowLabel = 'Sales Tax';
                $taxProfileLabel = trim((string) ($taxStamp['profile_name'] ?? ''));
                $genericTaxNames = ['tax', 'sales tax'];
                $catalogProfiles = collect(ShopTaxCatalog::profilesFromShopSettings(ShopSettings::current()));
                // Stamp "label" is the tax line name (often "Tax"), not the jurisdiction.
                if ($taxProfileLabel === '' || in_array(strtolower($taxProfileLabel), $genericTaxNames, true)) {
                    $taxProfileKey = trim((string) ($taxStamp['profile_key'] ?? ''));
                    $catalogMatch = $taxProfileKey !== ''
                        ? $catalogProfiles->first(fn (array $profile): bool => (string) ($profile['key'] ?? '') === $taxProfileKey)
                        : null;
                    if (! is_array($catalogMatch)) {
                        $catalogMatch = $catalogProfiles->first(fn (array $profile): bool => (bool) ($profile['is_default'] ?? false))
                            ?? $catalogProfiles->first();
                    }
                    $taxProfileLabel = trim((string) ($catalogMatch['name'] ?? ''));
                }
                if ($taxProfileLabel === '') {
                    $shopTaxLabel = trim((string) ($taxLabel ?? ''));
                    if ($shopTaxLabel !== '' && ! in_array(strtolower($shopTaxLabel), $genericTaxNames, true)) {
                        $taxProfileLabel = $shopTaxLabel;
                    }
                }
                $taxRateLabel = isset($taxStamp['rate']) ? rtrim(rtrim((string) $taxStamp['rate'], '0'), '.').'%' : '';
                $taxRowInteractive = (bool) ($taxJurisdictionInteractive ?? false);
            @endphp
            <div class="d-flex justify-content-between align-items-baseline gap-3 py-1" data-tax-summary-row>
                <dt class="fw-normal text-secondary mb-0">
                    @if ($taxRowInteractive)
                        <button
                            type="button"
                            class="ops-tax-jurisdiction-trigger"
                            data-tax-jurisdiction-trigger
                            aria-haspopup="dialog"
                            aria-controls="ro-tax-jurisdiction-modal"
                            title="Click to view or change tax jurisdiction."
                            data-bs-toggle="tooltip"
                            data-bs-placement="left"
                            data-bs-title="Click to view or change tax jurisdiction."
                            @click="window.dispatchEvent(new CustomEvent('ark-open-tax-jurisdiction'))"
                        >
                            <span>{{ $taxRowLabel }}</span>
                            @if ($taxProfileLabel !== '')
                                <span class="ops-tax-jurisdiction-label"> · {{ $taxProfileLabel }}</span>
                            @endif
                            @if ($taxRateLabel !== '')
                                <span> · {{ $taxRateLabel }}</span>
                            @endif
                        </button>
                    @else
                        {{ $taxRowLabel }}
                        @if ($taxProfileLabel !== '')
                            <span> · {{ $taxProfileLabel }}</span>
                        @endif
                        @if ($taxRateLabel !== '')
                            <span> · {{ $taxRateLabel }}</span>
                        @endif
                    @endif
                </dt>
                <dd class="mb-0 fw-semibold ark-money">{{ $totals->format($totals->taxCents()) }}</dd>
            </div>
            @if (filled($balanceDueLabel) && ! $showPreInvoiceSettlement && ! $showPostInvoiceSettlement)
                <div class="d-flex justify-content-between align-items-baseline gap-3 py-1" data-total-row="balance-due">
                    <dt class="fw-semibold mb-0">Balance Due</dt>
                    <dd class="mb-0 fw-bold ark-money">{{ $balanceDueLabel }}</dd>
                </div>
            @endif
        </dl>
        @if ($profitability)
            <details class="card-body border-top" data-ro-profitability>
                <summary class="fw-semibold">Profitability</summary>
                <dl class="mt-2 mb-0">
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Sales before tax</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['sales'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Parts cost</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['parts_cost'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Parts gross profit</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['parts_gross_profit'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Parts margin</dt>
                        <dd class="mb-0 fw-semibold">{{ $profitability['parts_margin'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Labor cost</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['labor_cost'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Labor gross profit</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['labor_gross_profit'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Gross profit</dt>
                        <dd class="mb-0 fw-semibold ark-money">{{ $profitability['gross_profit'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Gross margin</dt>
                        <dd class="mb-0 fw-semibold">{{ $profitability['gross_margin'] }}</dd>
                    </div>
                </dl>
                @if ($profitability['incomplete'])
                    <p class="small text-secondary mt-2 mb-0">Missing cost stays unknown. It is not treated as zero.</p>
                @endif
            </details>
        @endif
    </div>

    <div id="authorized-lines" data-continuity-region="authorized-money">
        @if ($linesNeedingAuthorization->isNotEmpty())
            <div class="card-body border-top bg-yellow-lt">
                <div class="d-flex justify-content-between align-items-baseline gap-3">
                    <span class="fw-semibold">Needs authorization</span>
                    <span class="fw-semibold ark-money">{{ $totals->format($needsAuthorizationCents) }}</span>
                </div>
                <ul class="list-unstyled small mt-1 mb-0">
                    @foreach ($linesNeedingAuthorization as $unauthorizedLine)
                        @php($approvedSubtotal = $approvedBeforeIncrease[(int) $unauthorizedLine->id] ?? null)
                        <li class="d-flex justify-content-between align-items-baseline gap-3" @if ($approvedSubtotal !== null) data-approved-line-increase="{{ $unauthorizedLine->id }}" @endif>
                            <span style="min-width: 0">
                                {{ $unauthorizedLine->description }}
                                @if ($approvedSubtotal !== null)
                                    <span class="d-block text-secondary">Increase · approved at {{ $totals->format($approvedSubtotal) }}</span>
                                @endif
                            </span>
                            <span class="ark-money">{{ $approvedSubtotal !== null ? '+' : '' }}{{ $totals->format($pendingCentsFor($unauthorizedLine)) }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($hasAddedLines)
                    <p class="small mt-1 mb-0">On the estimate. Not in approved sales until the customer approves these lines.</p>
                @endif
                @if ($approvedBeforeIncrease !== [])
                    <p class="small mt-1 mb-0">Approved lines priced above the customer's approval. Approved sales and the invoice count the approved amount until the customer approves the increase.</p>
                @endif
            </div>
        @endif
        @if ($removedSinceApproval !== [])
            <div class="card-body border-top" data-approved-lines-removed>
                <span class="fw-semibold">Removed after approval</span>
                <ul class="list-unstyled small mt-1 mb-0">
                    @foreach ($removedSinceApproval as $removedLine)
                        <li class="d-flex justify-content-between align-items-baseline gap-3">
                            <span class="text-decoration-line-through" style="min-width: 0">{{ $removedLine['description'] }}</span>
                            <span class="ark-money">{{ $totals->format($removedLine['subtotal_cents']) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="small text-secondary mt-1 mb-0">Approved earlier and no longer on the estimate. The approval stays on file.</p>
            </div>
        @endif
    </div>

    <div id="estimate-balance-region" data-continuity-region="totals">
        @if ($showSuggestedDeposit || $showPreInvoiceSettlement || $showPostInvoiceSettlement)
            <dl class="card-body border-top mb-0">
                @if ($showSuggestedDeposit)
                    @if ($showDepositPartsRow)
                        <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                            <dt class="fw-normal text-secondary">Deposit · parts</dt>
                            <dd class="mb-0 fw-semibold ark-money">{{ $financial['suggestedDepositParts'] }}</dd>
                        </div>
                    @endif
                    @if ($showDepositDiagnosticsRow)
                        <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                            <dt class="fw-normal text-secondary">Deposit · diagnostics</dt>
                            <dd class="mb-0 fw-semibold ark-money">{{ $financial['suggestedDepositDiagnostics'] }}</dd>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">
                            Suggested deposit
                            <span class="d-block small">Shop policy quote - not collected</span>
                        </dt>
                        <dd class="mb-0 d-flex align-items-center gap-2 fw-semibold ark-money">
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0"
                                data-ops-deposit-breakdown-open="{{ $depositBreakdownTemplateId }}"
                            >
                                Breakdown
                            </button>
                            <span data-suggested-deposit-amount="{{ $repairOrder->repair_order_id }}">{{ $financial['suggestedDeposit'] }}</span>
                        </dd>
                    </div>
                @endif
                @if ($showPreInvoiceSettlement)
                    <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                        <dt class="fw-normal text-secondary">Deposit on file</dt>
                        <dd class="mb-0 fw-semibold ark-money">−{{ $financial['unappliedDeposits'] }}</dd>
                    </div>
                    <div class="d-flex justify-content-between align-items-baseline gap-3 border-top pt-2 mt-1">
                        <dt>Balance Due</dt>
                        <dd class="mb-0 fw-bold ark-money">{{ $financial['projectedBalance'] ?? $financial['estimatedDueAtPickup'] }}</dd>
                    </div>
                @elseif ($showPostInvoiceSettlement)
                    @if ($depositsAppliedCents > 0)
                        <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                            <dt class="fw-normal text-secondary">Deposits</dt>
                            <dd class="mb-0 fw-semibold ark-money">−{{ $financial['depositsApplied'] }}</dd>
                        </div>
                    @endif
                    @if ($paymentsAppliedCents > 0)
                        <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                            <dt class="fw-normal text-secondary">Payments</dt>
                            <dd class="mb-0 fw-semibold text-green ark-money">−{{ $financial['paymentsApplied'] }}</dd>
                        </div>
                    @endif
                    @if ($creditsAppliedCents > 0)
                        <div class="d-flex justify-content-between align-items-baseline gap-3 py-1">
                            <dt class="fw-normal text-secondary">Store credit</dt>
                            <dd class="mb-0 fw-semibold ark-money">−{{ $financial['creditsApplied'] }}</dd>
                        </div>
                    @endif
                    <div class="d-flex justify-content-between align-items-baseline gap-3 border-top pt-2 mt-1">
                        <dt>Balance Due</dt>
                        <dd class="mb-0 fw-bold ark-money">{{ $financial['projectedBalance'] ?? $financial['balanceDue'] }}</dd>
                    </div>
                @endif
            </dl>
        @endif
    </div>
    </div>

    @if (trim($slot ?? '') !== '')
        <div class="card-body border-top">
            {{ $slot }}
        </div>
    @endif

    @if ($hasCloseout)
        <div x-show="totalsTab === 'closeout'" x-cloak>
            {{ $closeout }}
        </div>
    @endif

    @if ($showSuggestedDeposit && $depositBreakdownTemplateId)
        @include('operations.repair-orders.partials.financial-suggested-deposit-template', [
            'financial' => $financial,
            'depositBreakdownTemplateId' => $depositBreakdownTemplateId,
            'repairOrder' => $repairOrder,
        ])
    @endif
</div>
