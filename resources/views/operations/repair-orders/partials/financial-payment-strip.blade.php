@php
    $settlementBalanceDueCents = (int) ($financial['settlementBalanceDueCents'] ?? $financial['balanceDueCents'] ?? 0);
    $hasIssuedInvoice = (bool) ($financial['hasIssuedInvoice'] ?? false);
    $isPaid = (bool) ($financial['isPaid'] ?? ($hasIssuedInvoice && $settlementBalanceDueCents === 0));
    $hasSettlementDue = $hasIssuedInvoice && $settlementBalanceDueCents > 0;
    $oweTodayCents = (int) ($financial['oweTodayCents'] ?? $financial['customerOwesTodayCents'] ?? 0);
    $oweTodayDiffers = (bool) ($financial['oweTodayDiffersFromSettlement'] ?? false);
    $tone = match (true) {
        $hasSettlementDue => 'yellow',
        $hasIssuedInvoice && $isPaid => 'green',
        default => null,
    };
    $recentLedger = ($financial['ledgerEntries'] ?? collect())->reject(fn (array $entry): bool => $entry['isVoided'] ?? false)->take(3);
@endphp

<div id="financial-payment-panel" class="d-flex flex-column gap-2">
    <div id="financial-position" data-continuity-region="financial-position">
    @if ($hasIssuedInvoice)
        <div @class(['d-flex justify-content-between align-items-start gap-3 position-relative', 'ps-3' => $tone])>
            @if ($tone)
                <span class="card-status-start bg-{{ $tone }}"></span>
            @endif
            <div style="min-width: 0">
                <div class="subheader">
                    @if (($financial['waivedCents'] ?? 0) > 0)
                        Would have cost
                    @else
                        Settlement balance
                    @endif
                </div>
                <div class="h2 mb-0 ark-money">
                    @if (($financial['waivedCents'] ?? 0) > 0)
                        {{ $financial['wouldHaveCost'] }}
                    @else
                        {{ $financial['settlementBalanceDue'] ?? $financial['balanceDue'] }}
                    @endif
                </div>
                @if ($oweTodayDiffers)
                    <div class="subheader mt-1">Owe today</div>
                    <div class="fw-bold ark-money">{{ $financial['oweToday'] ?? $financial['projectedBalance'] }}</div>
                @endif
            </div>
            <div class="text-end small">
                @if (($financial['waivedCents'] ?? 0) > 0)
                    <div>Collected {{ $financial['collected'] }}</div>
                    <div class="text-orange">Waived {{ $financial['waived'] }} · {{ $financial['collectionDispositionLabel'] }}</div>
                    @if ($settlementBalanceDueCents > 0)
                        <div class="fw-bold">Settlement due {{ $financial['settlementBalanceDue'] ?? $financial['balanceDue'] }}</div>
                    @endif
                @else
                    <div>Invoice {{ $financial['invoiceTotal'] }}</div>
                    @if (($financial['paymentsApplied'] ?? '$0.00') !== '$0.00')
                        <div class="text-green">Paid {{ $financial['paymentsApplied'] }}</div>
                    @endif
                @endif
            </div>
        </div>
    @elseif (($financial['unappliedDepositsCents'] ?? 0) > 0)
        <div @class(['d-flex justify-content-between align-items-start gap-3 position-relative', 'ps-3' => $tone])>
            @if ($tone)
                <span class="card-status-start bg-{{ $tone }}"></span>
            @endif
            <div style="min-width: 0">
                <div class="subheader">Owe today</div>
                <div class="h2 mb-0 ark-money">{{ $financial['oweToday'] ?? $financial['projectedBalance'] }}</div>
            </div>
            <div class="text-end small">
                <div>Deposits {{ $financial['unappliedDeposits'] }}</div>
                <div>Invoice not issued</div>
            </div>
        </div>
        <p class="small mt-2 mb-0">
            Issue the final invoice at pickup to lock settlement. The customer can still pay more toward the remaining balance now.
        </p>
    @elseif ($oweTodayCents > 0)
        <div @class(['d-flex justify-content-between align-items-start gap-3 position-relative', 'ps-3' => $tone])>
            @if ($tone)
                <span class="card-status-start bg-{{ $tone }}"></span>
            @endif
            <div style="min-width: 0">
                <div class="subheader">Owe today</div>
                <div class="h2 mb-0 ark-money">{{ $financial['oweToday'] ?? $financial['projectedBalance'] }}</div>
            </div>
            <div class="text-end small">
                <div>Invoice not issued</div>
            </div>
        </div>
        <p class="small mt-2 mb-0">{{ $financial['workflowHint'] }}</p>
    @else
        <p class="small mb-0">{{ $financial['workflowHint'] }}</p>
    @endif
    </div>

    @error('invoice')
        <p class="small text-red mb-0">{{ $message }}</p>
    @enderror

    @if ($financial['invoiceBlockingReason'] ?? null)
        <p class="small text-orange mb-0" data-invoice-blocking-reason>{{ $financial['invoiceBlockingReason'] }}</p>
    @endif

    @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersCloseout->value)
        <div id="invoice-eligibility" data-continuity-region="settlement">
            @if ($financial['canGenerateInvoice'] ?? false)
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.invoice.store', $repairOrder) }}"
                    data-refresh-scope="rail"
                    @submit.prevent="submitWorksheetForm($event)"
                >
                    @csrf
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <button type="submit" class="btn btn-primary w-100">
                        Generate Final Invoice
                    </button>
                </form>
            @endif
        </div>

        @if (($financial['canRecordDeposit'] ?? false) && ! ($financial['canRecordManualDeposit'] ?? false) && ($financial['suggestedDepositSatisfied'] ?? false))
            <div id="settlement-deposit" data-continuity-region="settlement">
                <div class="alert alert-success mb-0">
                    <div class="fw-bold">Deposit on file</div>
                    <div>{{ $financial['depositBlockingReason'] ?? 'Remaining balance is already covered. Void a payment history entry if one was recorded in error.' }}</div>
                </div>
            </div>
        @elseif (! (($financial['canRecordManualDeposit'] ?? false) || ($financial['canRecordPayment'] ?? false) || ($financial['canTakePaymentCapture'] ?? false)))
            @if ($financial['depositBlockingReason'] ?? null)
                <p class="small text-secondary mb-0" data-deposit-blocking-reason>{{ $financial['depositBlockingReason'] }}</p>
            @endif
            @if ($financial['paymentBlockingReason'] ?? null)
                <p class="small text-secondary mb-0" data-payment-blocking-reason>{{ $financial['paymentBlockingReason'] }}</p>
            @endif
        @endif

        @if (($financial['canRecordManualDeposit'] ?? false) || ($financial['canRecordPayment'] ?? false) || ($financial['canTakePaymentCapture'] ?? false))
            @include('operations.repair-orders.partials.financial-payment-workspace', [
                'repairOrder' => $repairOrder,
                'financial' => $financial,
                'estimateVersion' => $estimateVersion,
            ])
        @endif

        @if ($financial['canWaiveBalance'] ?? false)
            <a href="#waive-balance" class="btn btn-outline-warning w-100" @click.prevent="$dispatch('ops-show-closeout'); $nextTick(() => document.getElementById('waive-balance')?.scrollIntoView({ block: 'start' }))">
                Waive balance
            </a>
        @endif

        @php
            $depositPolicy = app(\App\Ark\Operations\Financial\RepairOrderDepositPolicy::class);
            $calculatedDepositCents = $depositPolicy->calculatedDepositCents($repairOrder);
            $requestedDepositCents = $depositPolicy->requiredDepositCents($repairOrder);
            $receivedDepositCents = $depositPolicy->collectedTowardDepositCents($repairOrder);
            $outstandingDepositCents = $depositPolicy->outstandingRequiredDepositCents($repairOrder);
            $remainingCollectibleCents = app(\App\Ark\Operations\Financial\RepairOrderDepositRecordingGuard::class)
                ->remainingAllowedDepositCents($repairOrder);
            $money = fn (int $cents): string => \Brick\Money\Money::ofMinor($cents, 'USD')->formatTo('en_US');
        @endphp
        <details class="border rounded p-2">
            <summary class="small fw-semibold">Deposit policy for this repair order</summary>
            <dl class="row small mt-2 mb-2">
                <dt class="col-7">Calculated deposit</dt>
                <dd class="col-5 text-end mb-1">{{ $money($calculatedDepositCents) }}</dd>
                <dt class="col-7">Requested deposit</dt>
                <dd class="col-5 text-end mb-1">{{ $money($requestedDepositCents) }}</dd>
                <dt class="col-7">Amount received</dt>
                <dd class="col-5 text-end mb-1">{{ $money($receivedDepositCents) }}</dd>
                <dt class="col-7">Outstanding deposit</dt>
                <dd class="col-5 text-end mb-1">{{ $money($outstandingDepositCents) }}</dd>
                <dt class="col-7">Remaining collectible</dt>
                <dd class="col-5 text-end mb-0">{{ $money($remainingCollectibleCents) }}</dd>
            </dl>
            <form method="POST" action="{{ route('operations.repair-orders.deposit-policy.update', $repairOrder) }}" class="mt-2 d-flex flex-column gap-2" x-data="{ action: @js(filled($repairOrder->deposit_parts_percent) || filled($repairOrder->deposit_labor_percent) ? 'custom_percent' : (filled($repairOrder->deposit_policy_override) ? $repairOrder->deposit_policy_override : 'shop')) }">
                @csrf
                @method('PATCH')
                <label class="form-label small mb-0" for="ro-deposit-action">Repair order deposit</label>
                <select id="ro-deposit-action" name="deposit_action" class="form-select form-select-sm" x-model="action">
                    <option value="shop">Use the shop default policy</option>
                    <option value="custom_fixed">Request a custom fixed-dollar deposit</option>
                    <option value="custom_percent">Specify custom parts and labor percentages</option>
                    <option value="waive">Waive the deposit</option>
                    <option value="restore">Restore the shop default</option>
                </select>
                <div x-show="action === 'custom_fixed'" x-cloak>
                    <label class="form-label small mb-0" for="ro-requested-deposit">Requested deposit</label>
                    <input id="ro-requested-deposit" type="number" min="0" step="0.01" name="requested_deposit" class="form-control form-control-sm" value="{{ $repairOrder->requested_deposit_cents !== null ? number_format($repairOrder->requested_deposit_cents / 100, 2, '.', '') : '' }}">
                </div>
                <div x-show="action === 'custom_percent'" x-cloak class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-parts-percent">Parts %</label>
                        <input id="ro-deposit-parts-percent" type="number" min="0" max="100" step="0.01" name="deposit_parts_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_parts_percent ?? 0 }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-labor-percent">Labor %</label>
                        <input id="ro-deposit-labor-percent" type="number" min="0" max="100" step="0.01" name="deposit_labor_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_labor_percent ?? 0 }}">
                    </div>
                </div>
                @foreach ([
                    'deposit_required_before_scheduling' => 'Require deposit before scheduling',
                    'deposit_required_before_ordering_parts' => 'Require deposit before ordering parts',
                    'deposit_required_before_starting_repairs' => 'Require deposit before beginning repairs',
                ] as $field => $label)
                    <label class="form-label small mb-0" for="ro-{{ $field }}">{{ $label }}</label>
                    <select id="ro-{{ $field }}" name="{{ $field }}" class="form-select form-select-sm">
                        <option value="shop" @selected($repairOrder->{$field} === null)>Use shop setting</option>
                        <option value="1" @selected($repairOrder->{$field} === true)>Yes</option>
                        <option value="0" @selected($repairOrder->{$field} === false)>No</option>
                    </select>
                @endforeach
                <button type="submit" class="btn btn-outline-secondary btn-sm">Save repair order deposit policy</button>
            </form>
        </details>
    @endcan

    <div id="settlement-history" data-continuity-region="settlement">
        @if ($recentLedger->isNotEmpty())
            <div class="subheader">Recent payments</div>
            <div class="list-group list-group-flush">
                @foreach ($recentLedger as $entry)
                    <div class="list-group-item px-0 py-1 d-flex justify-content-between align-items-start gap-3 small">
                        <div style="min-width: 0">
                            <div class="fw-bold">
                                {{ $entry['typeLabel'] }}
                                @if ($entry['method'])
                                    · {{ $entry['method'] }}
                                @endif
                            </div>
                            <div class="text-secondary">{{ $entry['recordedAt'] ?? 'Pending' }}</div>
                        </div>
                        <div class="fw-bold ark-money">{{ $entry['amount'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <a href="#financial-rail" class="btn btn-ghost-secondary w-100" @click="$dispatch('ops-show-closeout')">
        Full ledger &amp; closeout
    </a>
</div>
