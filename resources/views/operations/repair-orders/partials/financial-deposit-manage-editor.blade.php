@php
    $breakdown = $financial['suggestedDepositBreakdown'] ?? [];
    $partLines = collect($breakdown)->where('line_kind', 'part')->values();
    $laborLines = collect($breakdown)->where('line_kind', 'labor')->values();
    $suggestedCents = (int) ($financial['depositSuggestedCents'] ?? 0);
    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
    $receivedCents = (int) ($financial['depositReceivedCents'] ?? 0);
    $outstandingCents = (int) ($financial['depositOutstandingRequiredCents'] ?? 0);
    $approvedCents = (int) ($financial['depositApprovedCents'] ?? 0);
    $eligibleCents = (int) ($financial['depositEligibleCollectionCents'] ?? 0);
    $initialAction = filled($repairOrder->deposit_parts_percent) || filled($repairOrder->deposit_labor_percent)
        ? 'custom_percent'
        : (($repairOrder->deposit_amount_kind === 'fixed' || filled($repairOrder->deposit_fixed_cents))
            ? 'custom_fixed'
            : (filled($repairOrder->deposit_policy_override) ? $repairOrder->deposit_policy_override : 'shop'));
    if ($repairOrder->deposit_policy_override === 'none') {
        $initialAction = 'waive';
    }
    $requestAmount = $requestedCents > 0
        ? number_format($requestedCents / 100, 2, '.', '')
        : ($suggestedCents > 0 ? number_format($suggestedCents / 100, 2, '.', '') : '');
    $requestVerb = $requestedCents > 0 ? 'Update deposit' : 'Request deposit';
    $fixedAmount = $repairOrder->deposit_fixed_cents !== null
        ? number_format($repairOrder->deposit_fixed_cents / 100, 2, '.', '')
        : $requestAmount;
    $showEligible = $eligibleCents > 0 && $eligibleCents !== $suggestedCents && $eligibleCents !== $requestedCents;
@endphp

<form
    method="POST"
    action="{{ route('operations.repair-orders.deposit-policy.update', $repairOrder) }}"
    class="ops-deposit-manage-editor"
    data-deposit-manage-editor
    data-repair-order-id="{{ $repairOrder->repair_order_id }}"
    x-data="{ action: @js($initialAction === 'none' ? 'waive' : $initialAction) }"
>
    @csrf
    @method('PATCH')
    <input type="hidden" name="deposit_intent" value="save" data-deposit-intent>
    <input type="hidden" name="deposit_action" value="{{ $initialAction === 'none' ? 'waive' : $initialAction }}" data-deposit-action-field>

    <div class="ops-deposit-manage-editor__grid">
        <div class="ops-deposit-manage-editor__controls">
            <div class="small text-secondary mb-2">
                {{ $financial['depositPolicyLabel'] ?? 'Manually requested' }}
                · {{ ($financial['depositPolicyInherited'] ?? true) ? 'shop default' : 'this repair order' }}
                · {{ $financial['depositCalculationSummary'] ?? '' }}
            </div>

            <fieldset class="mb-3">
                <legend class="form-label">Calculation</legend>
                <label class="form-check">
                    <input type="radio" class="form-check-input" name="deposit_mode_choice" value="shop" x-model="action" @checked($initialAction === 'shop' || $initialAction === '')>
                    <span class="form-check-label">Shop default / line selection</span>
                </label>
                <label class="form-check">
                    <input type="radio" class="form-check-input" name="deposit_mode_choice" value="custom_percent" x-model="action" @checked($initialAction === 'custom_percent')>
                    <span class="form-check-label">Custom parts and labor percentages</span>
                </label>
                <div x-show="action === 'custom_percent'" x-cloak class="row g-2 ms-4 mb-2">
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-parts-percent-{{ $repairOrder->id }}">Parts %</label>
                        <input id="ro-deposit-parts-percent-{{ $repairOrder->id }}" type="number" min="0" max="100" step="1" name="deposit_parts_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_parts_percent ?? 100 }}" data-deposit-parts-percent>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-0" for="ro-deposit-labor-percent-{{ $repairOrder->id }}">Labor %</label>
                        <input id="ro-deposit-labor-percent-{{ $repairOrder->id }}" type="number" min="0" max="100" step="1" name="deposit_labor_percent" class="form-control form-control-sm" value="{{ $repairOrder->deposit_labor_percent ?? 0 }}" data-deposit-labor-percent>
                    </div>
                </div>
                <label class="form-check">
                    <input type="radio" class="form-check-input" name="deposit_mode_choice" value="custom_fixed" x-model="action" @checked($initialAction === 'custom_fixed')>
                    <span class="form-check-label">Custom fixed-dollar amount</span>
                </label>
                <div x-show="action === 'custom_fixed'" x-cloak class="ms-4 mb-2">
                    <label class="form-label small mb-0" for="ro-requested-deposit-{{ $repairOrder->id }}">Amount</label>
                    <input id="ro-requested-deposit-{{ $repairOrder->id }}" type="number" min="0" step="0.01" name="requested_deposit" class="form-control form-control-sm" value="{{ $fixedAmount }}" data-deposit-fixed-amount>
                </div>
                <label class="form-check">
                    <input type="radio" class="form-check-input" name="deposit_mode_choice" value="waive" x-model="action" @checked($initialAction === 'waive')>
                    <span class="form-check-label">Waive deposit</span>
                </label>
            </fieldset>

            <fieldset>
                <legend class="form-label">Workflow requirements</legend>
                @foreach (($financial['depositWorkflowRequirements'] ?? []) as $requirement)
                    <label class="form-label small mb-0" for="ro-{{ $requirement['field'] }}-{{ $repairOrder->id }}">
                        {{ $requirement['label'] }}
                        <span class="text-secondary">· {{ $requirement['effective'] ? 'Required' : 'Not required' }}{{ $requirement['inherited'] ? ' from shop' : '' }}</span>
                    </label>
                    <select id="ro-{{ $requirement['field'] }}-{{ $repairOrder->id }}" name="{{ $requirement['field'] }}" class="form-select form-select-sm mb-2">
                        <option value="shop" @selected($requirement['override'] === 'shop')>Use shop setting</option>
                        <option value="1" @selected($requirement['override'] === '1')>Yes</option>
                        <option value="0" @selected($requirement['override'] === '0')>No</option>
                    </select>
                @endforeach
            </fieldset>
        </div>

        <div class="ops-deposit-manage-editor__preview">
            <dl class="row small mb-2">
                <dt class="col-7">Deposit preview</dt>
                <dd class="col-5 text-end mb-1 ark-money" data-deposit-breakdown-total>{{ $financial['depositSuggested'] ?? $financial['suggestedDeposit'] }}</dd>
                <dt class="col-7">Requested deposit</dt>
                <dd class="col-5 text-end mb-1">{{ $requestedCents > 0 ? ($financial['depositRequested'] ?? '') : 'Not requested' }}</dd>
                @if ($receivedCents > 0)
                    <dt class="col-7">Payments received</dt>
                    <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositReceived'] }}</dd>
                @endif
                @if ($outstandingCents > 0)
                    <dt class="col-7">Outstanding deposit</dt>
                    <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositOutstandingRequired'] }}</dd>
                @endif
                @if ($approvedCents > 0)
                    <dt class="col-7">Authorized balance</dt>
                    <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositApproved'] }}</dd>
                @else
                    <dt class="col-7">Recommended total</dt>
                    <dd class="col-5 text-end mb-1 ark-money">{{ $financial['depositRecommended'] ?? '' }} · not authorized</dd>
                @endif
                @if ($showEligible)
                    <dt class="col-7">Eligible collection</dt>
                    <dd class="col-5 text-end mb-0 ark-money">{{ $financial['depositEligibleCollection'] }}</dd>
                @endif
            </dl>

            @if (count($breakdown) > 0)
                <div class="ops-deposit-manage-lines">
                    <table class="table table-sm table-vcenter card-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col" class="w-1"><span class="visually-hidden">Include</span></th>
                                <th scope="col">Line</th>
                                <th scope="col" class="text-end">Sell</th>
                                <th scope="col" class="text-end">Discount</th>
                                <th scope="col" class="text-end">Tax</th>
                                <th scope="col" class="text-end">Fee</th>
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
            @endif
        </div>
    </div>

    <div class="ops-deposit-manage-editor__footer">
        <button type="submit" class="btn btn-outline-primary" data-deposit-save>
            Save changes
        </button>
        @if (! ($financial['depositWaived'] ?? false))
            <button
                type="button"
                class="btn btn-primary"
                data-deposit-request-suggested
                data-suggested-amount="{{ $requestAmount }}"
                data-deposit-requested="{{ $requestedCents > 0 ? '1' : '0' }}"
            >
                <span data-deposit-request-verb>{{ $requestVerb }}</span>
                <span data-deposit-request-amount>{{ $requestAmount !== '' ? '$'.$requestAmount : '' }}</span>
            </button>
        @endif
    </div>
</form>
