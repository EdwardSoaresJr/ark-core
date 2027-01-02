{{-- One tab of the in-context vehicle history overlay. Rendered by RepairOrderHistoryOverlayController as JSON html. --}}
@php
    use App\Ark\Operations\RepairOrders\RepairOrderLineType;

    $money = fn (?int $cents): string => '$'.number_format(((int) $cents) / 100, 2);
    $canSeeFinancials = (bool) ($canSeeFinancials ?? auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::FinancialView->value));
    $canViewEstimates = (bool) ($canViewEstimates ?? auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value));
    $isCustomerScope = $scope->isCustomerScope();
    $paginator = $rows;
    $hasFilters = collect($filters ?? [])->contains(fn ($value): bool => $value !== null);
    $emptySuffix = $q !== '' ? ' match that search' : ($hasFilters ? ' match those filters' : '');
@endphp

<div data-history-body data-history-tab="{{ $tab }}" tabindex="-1" style="outline: none;">
    @if ($tab === 'repairs')
        @forelse ($paginator as $row)
            @php($prior = $row['repair_order'])
            <details class="border rounded mb-2" data-history-repair="{{ $prior->repair_order_id }}">
                <summary class="px-3 py-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="fw-bold">RO #{{ $prior->repair_order_id }}</span>
                        <span class="text-secondary small" data-history-date>{{ $prior->opened_at?->timezone(config('app.timezone'))->format('M j, Y') ?? 'No date' }}</span>
                        <span class="text-secondary small" data-history-mileage>{{ $row['mileage_in'] !== null ? number_format($row['mileage_in']).' mi' : 'No mileage' }}</span>
                        @if ($isCustomerScope && $prior->vehicle)
                            <span class="badge bg-secondary-lt">{{ $prior->vehicle->display_name }}</span>
                        @endif
                        <span class="badge bg-secondary-lt">{{ $prior->statusDisplayLabel() }}</span>
                        @if ($canSeeFinancials)
                        <span class="ms-auto small fw-medium" data-history-total title="Approved work total{{ $row['estimate_total_cents'] !== $row['approved_total_cents'] ? '; estimate total '.$money($row['estimate_total_cents']) : '' }}">
                            {{ $money($row['approved_total_cents'] > 0 ? $row['approved_total_cents'] : $row['estimate_total_cents']) }}
                        </span>
                        @endif
                    </div>
                    <div class="small text-secondary text-truncate" data-history-summary>{{ \Illuminate\Support\Str::limit($prior->visit_reason ?: $prior->concern_summary, 140) ?: 'No summary' }}</div>
                </summary>
                <div class="px-3 pb-3 small">
                    <div class="d-flex flex-wrap gap-2 mb-2" data-history-documents>
                        <a class="btn btn-sm" href="{{ route('operations.repair-orders.show', $prior) }}" target="_blank" rel="noopener">Open RO in New Tab</a>
                        @if ($canViewEstimates)
                        @forelse ($row['estimates'] as $estimate)
                            <a class="btn btn-sm" href="{{ $estimate['view_url'] }}" target="_blank" rel="noopener">View Estimate</a>
                            <a class="btn btn-sm" href="{{ $estimate['print_url'] }}" target="_blank" rel="noopener">Print Estimate</a>
                        @empty
                            <span class="text-secondary align-self-center">No estimate document</span>
                        @endforelse
                        @forelse ($row['invoices'] as $invoice)
                            <a class="btn btn-sm" href="{{ $invoice['view_url'] }}" target="_blank" rel="noopener">View Invoice</a>
                            <a class="btn btn-sm" href="{{ $invoice['print_url'] }}" target="_blank" rel="noopener">Print Invoice</a>
                        @empty
                            <span class="text-secondary align-self-center">No invoice</span>
                        @endforelse
                        @endif
                    </div>
                    <div class="text-secondary mb-2">
                        Mileage in {{ $row['mileage_in'] !== null ? number_format($row['mileage_in']) : '-' }}
                        · out {{ $row['mileage_out'] !== null ? number_format($row['mileage_out']) : '-' }}
                        @if ($canSeeFinancials)
                        · Estimate {{ $money($row['estimate_total_cents']) }}
                        · Approved {{ $money($row['approved_total_cents']) }}
                        @endif
                    </div>
                    @forelse ($prior->concerns as $concern)
                        <div class="mb-2" data-history-job>
                            <div class="fw-medium">{{ $concern->summary !== '' ? $concern->summary : 'Work' }}
                                <span class="badge bg-secondary-lt ms-1">{{ $concern->disposition?->value ?? '' }}</span>
                            </div>
                            @if (filled($concern->verified_findings) || filled($concern->recommendation))
                                <div class="text-secondary">{{ \Illuminate\Support\Str::limit(trim(($concern->verified_findings ?? '').' '.($concern->recommendation ?? '')), 240) }}</div>
                            @endif
                            @if ($concern->lines->isNotEmpty())
                                <ul class="list-unstyled mb-0 mt-1">
                                    @foreach ($concern->lines as $line)
                                        <li class="d-flex gap-2">
                                            <span class="text-secondary text-capitalize" style="min-width: 4rem;">{{ $line->type instanceof RepairOrderLineType ? $line->type->value : $line->type }}</span>
                                            <span class="flex-fill">{{ $line->description }}</span>
                                            @if ($canSeeFinancials)
                                                <span>{{ $money($line->total_cents) }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @empty
                        <div class="text-secondary">No jobs recorded on this repair order.</div>
                    @endforelse
                    @if (count($row['notes']) > 0)
                        <div class="mt-2" data-history-ro-notes>
                            <div class="subheader mb-1">Notes on This Visit</div>
                            @foreach ($row['notes'] as $noteBody)
                                <div class="text-break border-start ps-2 mb-1" style="white-space: pre-wrap;">{{ $noteBody }}</div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </details>
        @empty
            <div class="empty"><p class="empty-title">No previous repairs{{ $emptySuffix }}.</p></div>
        @endforelse

    @elseif ($tab === 'deferred')
        @if ($canAddToEstimate && $paginator->count() > 0)
            <div class="d-flex align-items-center gap-2 mb-2">
                <button type="button" class="btn btn-primary btn-sm" data-history-add-selected>Add Selected to Current Estimate</button>
                <span class="small text-secondary">Adds as a recommendation the customer still has to approve; it does not authorize, resolve, or dismiss anything. Review the price after adding.</span>
            </div>
        @elseif (! $canAddToEstimate)
            <div class="alert alert-secondary small">This repair order can't take new work, so deferred items are read-only here.</div>
        @endif
        <div class="list-group" role="list">
            @forelse ($paginator as $item)
                <div class="list-group-item d-flex align-items-start gap-2" role="listitem" data-history-deferred="{{ $item['key'] }}">
                    @if ($item['addable'])
                        <input class="form-check-input mt-1" type="checkbox" value="history-add-{{ $item['key'] }}" data-history-deferred-select aria-label="Select {{ $item['title'] }}">
                    @else
                        <span style="width: 1rem;"></span>
                    @endif
                    <div class="flex-fill min-w-0">
                        <div class="fw-medium">
                            {{ $item['title'] }}
                            @if ($item['safety'])<span class="badge bg-red-lt ms-1">Safety</span>@endif
                        </div>
                        <div class="small text-secondary">
                            {{ implode(' · ', array_values(array_filter([$item['detail'], $isCustomerScope ? $item['vehicle_label'] : null, $canSeeFinancials && $item['amount_cents'] > 0 ? 'Was '.$money($item['amount_cents']) : null]))) }}
                        </div>
                        @if ($canSeeFinancials && $item['price_differs'])
                            <div class="small text-warning-emphasis" data-history-price-differs>Price differs: {{ $money($item['current_amount_cents']) }} on this estimate vs {{ $money($item['amount_cents']) }} when deferred. Review before sending.</div>
                        @endif
                    </div>
                    @if ($item['on_estimate'])
                        <span class="badge bg-green-lt">On This Estimate</span>
                    @elseif ($item['addable'])
                        <button type="button" class="btn btn-sm" data-history-add="history-add-{{ $item['key'] }}">Add to Estimate</button>
                        <form id="history-add-{{ $item['key'] }}" method="POST" action="{{ $item['add_url'] }}" class="d-none" data-refresh-scope="worksheet">@csrf</form>
                    @elseif ($canAddToEstimate)
                        <span class="badge bg-secondary-lt" title="Only work for this vehicle can be added to this estimate.">Other Vehicle</span>
                    @endif
                </div>
            @empty
                <div class="empty"><p class="empty-title">No deferred services{{ $q !== '' ? ' match that search' : '' }}.</p></div>
            @endforelse
        </div>

    @elseif ($tab === 'notes')
        @if ($canManage && $repairOrder->vehicle_id)
            <form method="POST" action="{{ route('operations.repair-orders.scoped-notes.store', $repairOrder) }}" class="border rounded p-2 mb-3" data-history-json-form data-history-note-form>
                @csrf
                <input type="hidden" name="scope" value="vehicle">
                <label class="form-label" for="history-note-body">Add a Vehicle Note</label>
                <textarea id="history-note-body" name="body" rows="2" maxlength="5000" class="form-control" required placeholder="Stays with the vehicle. Internal only - never shown to the customer."></textarea>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="pinned" value="1"><span class="form-check-label small">PIN</span></label>
                    @unless ($repairOrder->isTerminal())
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="link_to_repair_order" value="1"><span class="form-check-label small">Also Add to This Repair Order</span></label>
                    @endunless
                    <button type="submit" class="btn btn-sm btn-primary ms-auto">Save Note</button>
                </div>
            </form>
        @endif

        @if ($canManage && ! $repairOrder->isTerminal() && $paginator->count() > 0)
            <form method="POST" action="{{ route('operations.repair-orders.scoped-notes.link', [$repairOrder, '__NOTE__']) }}" class="d-flex flex-wrap align-items-center gap-3 mb-2" data-history-json-form data-history-link-notes>
                @csrf
                <button type="submit" class="btn btn-sm">Add Selected to This Repair Order</button>
                <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="snapshot" value="1"><span class="form-check-label small">Keep a Text Snapshot on the Repair Order</span></label>
            </form>
        @endif

        <div class="list-group" role="list">
            @forelse ($paginator as $note)
                @php($onRo = in_array($note->id, $linkedNoteIds, true))
                <div class="list-group-item d-flex align-items-start gap-2" role="listitem" data-history-note="{{ $note->id }}">
                    @if ($canManage && ! $repairOrder->isTerminal())
                        <input class="form-check-input mt-1" type="checkbox" value="{{ $note->id }}" data-history-note-select aria-label="Select Note">
                    @endif
                    <div class="flex-fill min-w-0">
                        <div class="text-break" style="white-space: pre-wrap;">{{ $note->body }}</div>
                        <div class="small text-secondary">
                            {{ $note->createdBy?->name ?? 'Staff' }} · {{ $note->created_at?->timezone(config('app.timezone'))->format('M j, Y') }}
                            · {{ $note->scope_type->label() }} note · Internal
                        </div>
                    </div>
                    @if ($note->pinned)<span class="badge bg-yellow-lt" title="Pinned">Pinned</span>@endif
                    @if ($onRo)
                        <span class="badge bg-green-lt">On This RO</span>
                        @if ($canManage && ! $repairOrder->isTerminal())
                            <button type="button" class="btn btn-sm btn-ghost-secondary" data-history-unlink="{{ route('operations.repair-orders.history.notes.unlink', [$repairOrder, $note]) }}">Remove</button>
                        @endif
                    @endif
                </div>
            @empty
                <div class="empty"><p class="empty-title">No vehicle notes{{ $q !== '' ? ' match that search' : '' }}.</p></div>
            @endforelse
        </div>

    @elseif ($tab === 'inspections')
        @forelse ($paginator as $inspection)
            @php($detail = $inspection->getAttribute('history_detail') ?? ['findings' => []])
            <details class="border rounded mb-2" data-history-inspection="{{ $inspection->id }}">
                <summary class="d-flex flex-wrap align-items-center gap-2 px-3 py-2">
                    <span class="fw-medium">{{ $inspection->template?->name ?? 'Inspection' }}</span>
                    <span class="small text-secondary">RO #{{ $inspection->repairOrder?->repair_order_id }} · {{ ($inspection->completed_at ?? $inspection->started_at ?? $inspection->created_at)?->timezone(config('app.timezone'))->format('M j, Y') }}</span>
                    <span class="badge {{ $inspection->completed_at ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ $inspection->completed_at ? 'Completed' : 'In progress' }}</span>
                    <span class="small text-secondary ms-auto">{{ count($detail['findings']) }} {{ count($detail['findings']) === 1 ? 'finding' : 'findings' }}</span>
                </summary>
                <div class="px-3 pb-3 small">
                    @if ($inspection->repairOrder)
                        <div class="mb-2">
                            <a class="btn btn-sm" href="{{ route('operations.repair-orders.inspection.print', $inspection->repairOrder) }}" target="_blank" rel="noopener">View / Print Inspection</a>
                        </div>
                    @endif
                    @forelse ($detail['findings'] as $finding)
                        <div class="border-top py-2" data-history-finding="{{ $finding['id'] }}">
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <span class="fw-medium">{{ $finding['label'] }}</span>
                                <span class="badge bg-secondary-lt">{{ $finding['state'] }}</span>
                                <span class="text-secondary">{{ $finding['category'] }}</span>
                            </div>
                            @if (filled($finding['notes']))
                                <div class="text-break" style="white-space: pre-wrap;">{{ $finding['notes'] }}</div>
                            @endif
                            @if (count($finding['measurements']) > 0)
                                <ul class="list-unstyled mb-1 text-secondary" data-history-measurements>
                                    @foreach ($finding['measurements'] as $measurement)
                                        <li>{{ $measurement['name'] }}: <span class="text-reset fw-medium">{{ $measurement['value'] }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if (count($finding['photos']) > 0)
                                <div class="d-flex flex-wrap gap-2 mt-1" data-history-photos>
                                    @foreach ($finding['photos'] as $photo)
                                        <a href="{{ $photo['url'] }}" target="_blank" rel="noopener" title="{{ $photo['purpose'] }}">
                                            <img src="{{ $photo['url'] }}" alt="{{ $finding['label'] }} photo" loading="lazy" class="rounded border" style="height: 4.5rem; width: 6rem; object-fit: cover;">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="text-secondary">No findings were recorded on this inspection.</div>
                    @endforelse
                </div>
            </details>
        @empty
            <div class="empty"><p class="empty-title">No inspections{{ $emptySuffix }}.</p></div>
        @endforelse

    @else
        <div class="list-group" role="list">
            @forelse ($paginator as $prior)
                <div class="list-group-item" role="listitem" data-history-other="{{ $prior->repair_order_id }}">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <a class="fw-bold" href="{{ route('operations.repair-orders.show', $prior) }}" target="_blank" rel="noopener">RO #{{ $prior->repair_order_id }}</a>
                        <span class="small text-secondary">{{ $prior->opened_at?->timezone(config('app.timezone'))->format('M j, Y') }}</span>
                    </div>
                    <ul class="list-unstyled small mb-0 mt-1">
                        @foreach ($prior->participants as $participant)
                            <li>
                                <span class="badge bg-secondary-lt">{{ $participant->role->label() }}</span>
                                {{ $participant->displayLabel() }}
                                @if (filled($participant->claim_reference)) · Claim {{ $participant->claim_reference }} @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="empty"><p class="empty-title">No warranty history{{ $q !== '' ? ' matches that search' : '' }}.</p></div>
            @endforelse
        </div>
    @endif

    @if ($paginator->lastPage() > 1)
        <div class="d-flex align-items-center justify-content-between mt-3" data-history-pagination>
            <button type="button" class="btn btn-sm" data-history-page="{{ max(1, $paginator->currentPage() - 1) }}" @disabled($paginator->currentPage() <= 1)>Previous</button>
            <span class="small text-secondary">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }} · {{ $paginator->total() }} total</span>
            <button type="button" class="btn btn-sm" data-history-page="{{ min($paginator->lastPage(), $paginator->currentPage() + 1) }}" @disabled($paginator->currentPage() >= $paginator->lastPage())>Next</button>
        </div>
    @endif
</div>
