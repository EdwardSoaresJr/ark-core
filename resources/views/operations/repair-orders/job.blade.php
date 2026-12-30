@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $statusLabel = $concern->disposition?->label() ?? $repairOrder->statusDisplayLabel();
@endphp
<x-operations.app :title="$concern->summary.' · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" :title="$concern->summary" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:meta>
            <span class="badge bg-secondary-lt" data-job-status>{{ $statusLabel }}</span>
        </x-slot:meta>
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
            <x-tabler.page-action :href="route('operations.index')" icon="arrow-left" label="Shop Board" />
        </x-slot:actions>

        <div class="ark-ro-job" data-ro-job data-concern-id="{{ $concern->id }}">
            <p class="text-secondary mb-3">
                {{ $repairOrder->customer?->name }}
                @if ($vehicleLabel !== '')
                    · {{ $vehicleLabel }}
                @endif
                @if ($repairOrder->assignedTechnician)
                    · {{ $repairOrder->assignedTechnician->name }}
                @endif
            </p>

            @if (session('status'))
                <div class="alert alert-success" data-job-saved role="status">{{ session('status') }}</div>
            @endif

            <div class="card mb-3" data-job-details>
                <div class="card-header">
                    <h2 class="card-title">Job details</h2>
                    @if ($canEdit && ! $editing)
                        <div class="card-actions">
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]) }}" class="btn btn-sm" data-job-edit>Edit</a>
                        </div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($editing)
                        <form method="post" action="{{ route('operations.repair-orders.concerns.update', [$repairOrder, $concern]) }}" data-job-edit-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <div class="mb-3">
                                <label class="form-label" for="job-summary">Job</label>
                                <input id="job-summary" name="summary" class="form-control" value="{{ old('summary', $concern->summary) }}" required maxlength="2000">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-customer-states">Customer concern</label>
                                <textarea id="job-customer-states" name="customer_states" class="form-control" rows="3">{{ old('customer_states', $concern->customer_states) }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-findings">Verified findings</label>
                                <textarea id="job-findings" name="verified_findings" class="form-control" rows="3">{{ old('verified_findings', $concern->verified_findings) }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation">Recommendation</label>
                                <textarea id="job-recommendation" name="recommendation" class="form-control" rows="3">{{ old('recommendation', $concern->recommendation) }}</textarea>
                            </div>
                            <div class="btn-list">
                                <button type="submit" class="btn btn-primary" data-job-save>Save</button>
                                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn">Cancel</a>
                            </div>
                        </form>
                    @else
                        <p class="mb-2" data-job-summary>{{ $concern->summary }}</p>
                        @if (filled($concern->customer_states))
                            <div class="subheader">Customer concern</div>
                            <p class="mb-2">{{ $concern->customer_states }}</p>
                        @endif
                        @if (filled($concern->verified_findings))
                            <div class="subheader">Verified findings</div>
                            <p class="mb-2">{{ $concern->verified_findings }}</p>
                        @endif
                        @if (filled($concern->recommendation))
                            <div class="subheader">Recommendation</div>
                            <p class="mb-0">{{ $concern->recommendation }}</p>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-job-labor>
                <div class="card-header">
                    <h2 class="card-title">Labor</h2>
                    <div class="card-actions fw-bold">{{ $money($laborCents) }}</div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor) as $line)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    <div class="small text-secondary">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }} hrs</div>
                                </div>
                                <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                            </div>
                            @if ($canEdit)
                                <form method="post" action="{{ route('operations.repair-orders.lines.update', [$repairOrder, $line]) }}" class="mt-2" data-job-labor-edit="{{ $line->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                                    <input type="hidden" name="type" value="labor">
                                    <input type="hidden" name="return_to" value="job">
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <label class="form-label" for="labor-description-{{ $line->id }}">Description</label>
                                            <input id="labor-description-{{ $line->id }}" name="description" class="form-control" value="{{ $line->description }}" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="labor-hours-{{ $line->id }}">Billed hours</label>
                                            <input id="labor-hours-{{ $line->id }}" name="quantity" class="form-control" value="{{ $line->quantity }}" required>
                                            <input type="hidden" name="labor_entered_hours" value="{{ $line->labor_entered_hours ?? $line->quantity }}">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="labor-rate-{{ $line->id }}">Rate</label>
                                            <input id="labor-rate-{{ $line->id }}" name="unit_price" class="form-control" value="{{ number_format(((int) $line->unit_price_cents) / 100, 2, '.', '') }}">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm mt-2" data-job-labor-save="{{ $line->id }}">Save labor</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No labor lines on this job.</div>
                    @endforelse
                </div>
                @if ($canEdit)
                    <div class="card-body border-top">
                        <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" data-job-labor-add>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="type" value="labor">
                            <input type="hidden" name="return_to" value="job">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label" for="new-labor-description">Add labor</label>
                                    <input id="new-labor-description" name="description" class="form-control" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="new-labor-hours">Billed hours</label>
                                    <input id="new-labor-hours" name="quantity" class="form-control" value="1.00" required>
                                    <input type="hidden" name="labor_entered_hours" value="1.00">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="new-labor-rate">Rate</label>
                                    <input id="new-labor-rate" name="unit_price" class="form-control">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm mt-2">Add labor</button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="card mb-3" data-job-parts>
                <div class="card-header">
                    <h2 class="card-title">Parts</h2>
                    <div class="card-actions fw-bold">{{ $money($partsCents) }}</div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part) as $line)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    <div class="small text-secondary">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</div>
                                </div>
                                <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                            </div>
                            @if ($canEdit)
                                <form method="post" action="{{ route('operations.repair-orders.lines.update', [$repairOrder, $line]) }}" class="mt-2" data-job-part-edit="{{ $line->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                                    <input type="hidden" name="type" value="part">
                                    <input type="hidden" name="return_to" value="job">
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <label class="form-label" for="part-description-{{ $line->id }}">Description</label>
                                            <input id="part-description-{{ $line->id }}" name="description" class="form-control" value="{{ $line->description }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="part-qty-{{ $line->id }}">Qty</label>
                                            <input id="part-qty-{{ $line->id }}" name="quantity" class="form-control" value="{{ $line->quantity }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="part-cost-{{ $line->id }}">Cost</label>
                                            <input id="part-cost-{{ $line->id }}" name="part_cost" class="form-control" value="{{ $line->part_cost_cents === null ? '' : number_format(((int) $line->part_cost_cents) / 100, 2, '.', '') }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="part-price-{{ $line->id }}">Sell</label>
                                            <input id="part-price-{{ $line->id }}" name="unit_price" class="form-control" value="{{ number_format(((int) $line->unit_price_cents) / 100, 2, '.', '') }}">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm mt-2" data-job-part-save="{{ $line->id }}">Save part</button>
                                </form>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No part lines on this job.</div>
                    @endforelse
                </div>
                @if ($canEdit)
                    <div class="card-body border-top">
                        <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" data-job-part-add>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="type" value="part">
                            <input type="hidden" name="return_to" value="job">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label" for="new-part-description">Add part</label>
                                    <input id="new-part-description" name="description" class="form-control" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-part-qty">Qty</label>
                                    <input id="new-part-qty" name="quantity" class="form-control" value="1.00" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-part-cost">Cost</label>
                                    <input id="new-part-cost" name="part_cost" class="form-control">
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-part-price">Sell</label>
                                    <input id="new-part-price" name="unit_price" class="form-control">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm mt-2">Add part</button>
                        </form>
                    </div>
                @endif
            </div>

            @php
                $otherLines = $lines->reject(fn ($line) => in_array($line->type, [\App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor, \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part], true));
            @endphp
            @if ($otherLines->isNotEmpty())
                <div class="card mb-3" data-job-other-lines>
                    <div class="card-header">
                        <h2 class="card-title">Other lines</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($otherLines as $line)
                            <div class="list-group-item d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    <div class="small text-secondary">{{ $line->type->staffLabel() }}</div>
                                </div>
                                <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-subtotal>
                <div class="card-body d-flex justify-content-between">
                    <span class="fw-bold">Job subtotal</span>
                    <span class="fw-bold">{{ $money($jobSubtotalCents) }}</span>
                </div>
            </div>

            <div class="card mb-3" data-job-ro-totals>
                <div class="card-header">
                    <h2 class="card-title">Repair order totals</h2>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between"><span>Labor</span><span>{{ $money($totals->laborCents()) }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Parts</span><span>{{ $money($totals->partsCents()) }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Fees</span><span>{{ $money($totals->feesCents()) }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Discount</span><span>{{ $money($totals->standingDiscountCents()) }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Tax</span><span>{{ $money($totals->taxCents()) }}</span></div>
                    <div class="list-group-item d-flex justify-content-between fw-bold"><span>Total</span><span>{{ $money($totals->totalCents()) }}</span></div>
                </div>
            </div>

            @if ($canEdit)
                <div class="card mb-3" data-job-recommendation>
                    <div class="card-header">
                        <h2 class="card-title">Recommendation</h2>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.recommendations.store', $repairOrder) }}" data-job-recommendation-form>
                            @csrf
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation-title">Record recommendation</label>
                                <input id="job-recommendation-title" name="title" class="form-control" maxlength="180" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation-note">Customer description</label>
                                <textarea id="job-recommendation-note" name="customer_description" class="form-control" rows="2"></textarea>
                            </div>
                            <button type="submit" class="btn btn-sm">Save recommendation</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canEdit)
                <div class="card mb-3" data-job-disposition>
                    <div class="card-header">
                        <h2 class="card-title">Authorization</h2>
                        <div class="card-actions">{{ $concern->disposition?->label() ?? 'Draft' }}</div>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.concerns.disposition', [$repairOrder, $concern]) }}" data-job-disposition-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-disposition">Customer decision</label>
                            <select id="job-disposition" name="disposition" class="form-select mb-2">
                                @foreach (\App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::cases() as $disposition)
                                    <option value="{{ $disposition->value }}" @selected($concern->disposition === $disposition)>{{ $disposition->decisionLabel() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Save decision</button>
                        </form>
                    </div>
                </div>
            @endif

            @if (! $repairOrder->isTerminal() && (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) || auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::ProductionAccess->value)))
                <div class="card mb-3" data-job-production>
                    <div class="card-header">
                        <h2 class="card-title">Job progress</h2>
                        <div class="card-actions">{{ $concern->productionStatus()->label() }}</div>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $concern]) }}" data-job-complete-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-production-status">Production status</label>
                            <select id="job-production-status" name="production_status" class="form-select mb-2">
                                @foreach (\App\Ark\Operations\RepairOrders\ScopeProductionStatus::cases() as $productionStatus)
                                    <option value="{{ $productionStatus->value }}" @selected($concern->productionStatus() === $productionStatus)>{{ $productionStatus->label() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Update job progress</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-closeout>
                <div class="card-header">
                    <h2 class="card-title">Closeout</h2>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between"><span>Status</span><span>{{ $repairOrder->statusDisplayLabel() }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Invoice</span><span>{{ $balance->hasIssuedInvoice ? 'Issued' : 'Not issued' }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Balance due</span><span>{{ $money($balance->balanceDueCents) }}</span></div>
                </div>
                <div class="card-body">
                    <div class="btn-list mb-3">
                        <a href="{{ route('operations.repair-orders.estimate.pdf', $repairOrder) }}" class="btn btn-sm" data-job-print-estimate>Print estimate</a>
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#financial-rail" class="btn btn-sm">Open payment workspace</a>
                    </div>
                    @if ($canCloseout && ! $repairOrder->isTerminal())
                        @unless ($balance->hasIssuedInvoice)
                            <form method="post" action="{{ route('operations.repair-orders.deposit.update', $repairOrder) }}" class="mb-3" data-job-deposit-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="{{ \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ $financialIntent }}">
                                <input type="hidden" name="payment_method" value="cash">
                                <input type="hidden" name="deposit_confirmed" value="1">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <label class="form-label" for="job-deposit-amount">Record cash deposit</label>
                                <input id="job-deposit-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record deposit</button>
                            </form>
                            <form method="post" action="{{ route('operations.repair-orders.invoice.store', $repairOrder) }}" class="mb-3" data-job-invoice-form>
                                @csrf
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <button type="submit" class="btn btn-sm">Issue invoice</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('operations.repair-orders.payment.update', $repairOrder) }}" class="mb-3" data-job-payment-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="{{ \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ $financialIntent }}">
                                <input type="hidden" name="payment_method" value="cash">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <label class="form-label" for="job-payment-amount">Record cash payment</label>
                                <input id="job-payment-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record payment</button>
                            </form>
                            <form method="post" action="{{ route('operations.repair-orders.refund.store', $repairOrder) }}" class="mb-3" data-job-refund-form>
                                @csrf
                                <label class="form-label" for="job-refund-amount">Record refund</label>
                                <input id="job-refund-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record refund</button>
                            </form>
                        @endunless
                        @if ($lifecycleOptions !== [])
                            <form method="post" action="{{ route('operations.repair-orders.lifecycle.update', $repairOrder) }}" data-job-lifecycle-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <label class="form-label" for="job-lifecycle-status">Move status</label>
                                <select id="job-lifecycle-status" name="status" class="form-select mb-2">
                                    @foreach ($lifecycleOptions as $statusSlug)
                                        <option value="{{ $statusSlug }}">{{ \App\Ark\Operations\RepairOrders\RepairOrderStatus::tryFrom($statusSlug)?->label() ?? $statusSlug }}</option>
                                    @endforeach
                                    @foreach ($closeVariants as $variant)
                                        <option value="closed:{{ $variant->variant_key }}">Close · {{ $variant->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm">Update status</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-job-workflow>
                <div class="card-header">
                    <h2 class="card-title">Continue on this repair order</h2>
                </div>
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.inspection.show', $repairOrder) }}">Inspection</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#recommendations">Recommendations</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#auth">Approvals</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#builder">Estimate, deposits, payments, and invoice</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#history">History</a>
                </div>
            </div>

            <div class="btn-list">
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#concern-{{ $concern->id }}" class="btn" data-job-return-ro>Return to RO</a>
                <a href="{{ route('operations.index') }}" class="btn btn-primary" data-job-return-board>Return to Shop Board</a>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
