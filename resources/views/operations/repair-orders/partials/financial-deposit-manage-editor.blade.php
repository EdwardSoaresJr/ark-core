@php
    $breakdown = $financial['suggestedDepositBreakdown'] ?? [];
    $partLines = collect($breakdown)->where('line_kind', 'part')->values();
    $laborLines = collect($breakdown)->where('line_kind', 'labor')->values();
    $suggestedCents = (int) ($financial['depositSuggestedCents'] ?? 0);
    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
@endphp

<div class="d-flex flex-column gap-3" data-deposit-manage-editor data-repair-order-id="{{ $repairOrder->repair_order_id }}">
    <p class="small text-secondary mb-0">
        {{ $financial['depositPolicyLabel'] ?? 'Manually requested' }}
        {{ ($financial['depositPolicyInherited'] ?? true) ? 'from shop settings' : 'overridden on this repair order' }}.
        {{ $financial['depositCalculationSummary'] ?? '' }}
        Changing line selections updates the suggested deposit preview. Requesting a deposit is a separate action.
    </p>

    <dl class="row small mb-0">
        <dt class="col-7">Suggested deposit</dt>
        <dd class="col-5 text-end mb-1 ark-money" data-deposit-breakdown-total>{{ $financial['depositSuggested'] ?? $financial['suggestedDeposit'] }}</dd>
        <dt class="col-7">Requested deposit</dt>
        <dd class="col-5 text-end mb-1 ark-money">{{ $requestedCents > 0 ? ($financial['depositRequested'] ?? '') : 'Not requested' }}</dd>
        @if (($financial['depositReceivedCents'] ?? 0) > 0)
            <dt class="col-7">Deposit received</dt>
            <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositReceived'] }}</dd>
        @endif
        @if (($financial['depositOutstandingRequiredCents'] ?? 0) > 0)
            <dt class="col-7">Outstanding required deposit</dt>
            <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositOutstandingRequired'] }}</dd>
        @endif
        <dt class="col-7">Remaining collectible</dt>
        <dd class="col-5 text-end mb-0 ark-money">{{ $financial['depositRemainingCollectible'] ?? '$0.00' }}</dd>
    </dl>

    @if (count($breakdown) > 0)
        <div class="table-responsive">
            <table class="table table-vcenter card-table mb-0">
                <thead>
                    <tr>
                        <th scope="col" class="w-1"><span class="visually-hidden">Include</span></th>
                        <th scope="col">Line</th>
                        <th scope="col">Type</th>
                        <th scope="col" class="text-end">Sell</th>
                        <th scope="col" class="text-end">Tax</th>
                        <th scope="col" class="text-end">Shop fee</th>
                        <th scope="col" class="text-end">Deposit</th>
                    </tr>
                </thead>
                <tbody>
                    @if ($partLines->isNotEmpty())
                        <tr class="bg-secondary-lt">
                            <td colspan="7" class="subheader">Parts</td>
                        </tr>
                        @foreach ($partLines as $line)
                            @include('operations.repair-orders.partials.financial-suggested-deposit-template-line', ['line' => $line])
                        @endforeach
                    @endif
                    @if ($laborLines->isNotEmpty())
                        <tr class="bg-secondary-lt">
                            <td colspan="7" class="subheader">Labor</td>
                        </tr>
                        @foreach ($laborLines as $line)
                            @include('operations.repair-orders.partials.financial-suggested-deposit-template-line', ['line' => $line])
                        @endforeach
                    @endif
                </tbody>
            </table>
        </div>
        <p class="small text-secondary mb-0">Preview only. Unsaved line selections do not change a requested deposit.</p>
    @endif

    <form method="POST" action="{{ route('operations.repair-orders.deposit-policy.update', $repairOrder) }}" class="d-flex flex-column gap-2" x-data="{ action: @js(filled($repairOrder->deposit_parts_percent) || filled($repairOrder->deposit_labor_percent) ? 'custom_percent' : (filled($repairOrder->deposit_policy_override) ? $repairOrder->deposit_policy_override : 'shop')) }">
        @csrf
        @method('PATCH')
        <div class="d-flex flex-wrap gap-2">
            @if ($suggestedCents > 0 && $requestedCents === 0)
                <button
                    type="button"
                    class="btn btn-outline-primary btn-sm"
                    data-deposit-request-suggested
                    data-suggested-amount="{{ number_format($suggestedCents / 100, 2, '.', '') }}"
                >
                    Request suggested deposit
                </button>
            @endif
        </div>
        <details class="border rounded p-2">
            <summary class="small fw-semibold">Adjust or waive this repair order</summary>
            <div class="d-flex flex-column gap-2 mt-2">
                <label class="form-label small mb-0" for="ro-deposit-action-{{ $repairOrder->id }}">Repair order deposit</label>
                <select id="ro-deposit-action-{{ $repairOrder->id }}" name="deposit_action" class="form-select form-select-sm" x-model="action">
                    <option value="shop">Use the shop default policy</option>
                    <option value="custom_fixed">Request a custom fixed-dollar deposit</option>
                    <option value="custom_percent">Specify custom parts and labor percentages</option>
                    <option value="waive">Waive the deposit</option>
                    <option value="restore">Restore the shop default</option>
                </select>
                <div x-show="action === 'custom_fixed'" x-cloak>
                    <label class="form-label small mb-0" for="ro-requested-deposit-{{ $repairOrder->id }}">Requested deposit</label>
                    <input id="ro-requested-deposit-{{ $repairOrder->id }}" type="number" min="0" step="0.01" name="requested_deposit" class="form-control form-control-sm" value="{{ $repairOrder->requested_deposit_cents !== null ? number_format($repairOrder->requested_deposit_cents / 100, 2, '.', '') : ($suggestedCents > 0 ? number_format($suggestedCents / 100, 2, '.', '') : '') }}">
                </div>
                <div x-show="action === 'custom_percent'" x-cloak class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-parts-percent-{{ $repairOrder->id }}">Parts %</label>
                        <input id="ro-deposit-parts-percent-{{ $repairOrder->id }}" type="number" min="0" max="100" step="0.01" name="deposit_parts_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_parts_percent ?? 0 }}">
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-labor-percent-{{ $repairOrder->id }}">Labor %</label>
                        <input id="ro-deposit-labor-percent-{{ $repairOrder->id }}" type="number" min="0" max="100" step="0.01" name="deposit_labor_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_labor_percent ?? 0 }}">
                    </div>
                </div>
                <details class="border rounded p-2">
                    <summary class="small fw-semibold">Workflow requirements</summary>
                    <div class="d-flex flex-column gap-2 mt-2">
                        @foreach ([
                            'deposit_required_before_scheduling' => 'Require deposit before scheduling',
                            'deposit_required_before_ordering_parts' => 'Require deposit before ordering parts',
                            'deposit_required_before_starting_repairs' => 'Require deposit before beginning repairs',
                        ] as $field => $label)
                            <label class="form-label small mb-0" for="ro-{{ $field }}-{{ $repairOrder->id }}">{{ $label }}</label>
                            <select id="ro-{{ $field }}-{{ $repairOrder->id }}" name="{{ $field }}" class="form-select form-select-sm">
                                <option value="shop" @selected($repairOrder->{$field} === null)>Use shop setting</option>
                                <option value="1" @selected($repairOrder->{$field} === true)>Yes</option>
                                <option value="0" @selected($repairOrder->{$field} === false)>No</option>
                            </select>
                        @endforeach
                    </div>
                </details>
                <button type="submit" class="btn btn-primary btn-sm">Save deposit changes</button>
            </div>
        </details>
    </form>
</div>
