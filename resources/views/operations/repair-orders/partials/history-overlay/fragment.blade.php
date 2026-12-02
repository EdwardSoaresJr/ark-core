{{-- One tab of the in-context vehicle history overlay. Rendered by RepairOrderHistoryOverlayController as JSON html. --}}
@php
    use App\Ark\Operations\RepairOrders\RepairOrderLineType;

    $money = fn (?int $cents): string => '$'.number_format(((int) $cents) / 100, 2);
    $isCustomerScope = $scope->isCustomerScope();
    $paginator = $rows;
@endphp

<div data-history-body data-history-tab="{{ $tab }}">
    @if ($tab === 'repairs')
        @forelse ($paginator as $prior)
            <details class="border rounded mb-2" data-history-repair="{{ $prior->repair_order_id }}">
                <summary class="d-flex flex-wrap align-items-center gap-2 px-3 py-2">
                    <span class="fw-bold">RO #{{ $prior->repair_order_id }}</span>
                    <span class="text-secondary small">{{ $prior->opened_at?->timezone(config('app.timezone'))->format('M j, Y') ?? 'No date' }}</span>
                    @if ($isCustomerScope && $prior->vehicle)
                        <span class="badge bg-secondary-lt">{{ $prior->vehicle->display_name }}</span>
                    @endif
                    <span class="badge bg-secondary-lt">{{ $prior->statusDisplayLabel() }}</span>
                    <span class="text-secondary small text-truncate">{{ \Illuminate\Support\Str::limit($prior->visit_reason ?: $prior->concern_summary, 80) }}</span>
                </summary>
                <div class="px-3 pb-3 small">
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <a class="btn btn-sm" href="{{ route('operations.repair-orders.show', $prior) }}" target="_blank" rel="noopener">Open RO in new tab</a>
                        @foreach ($prior->invoice_documents as $invoice)
                            <a class="btn btn-sm" href="{{ route('operations.repair-orders.estimate-documents.show', [$prior, $invoice]) }}" target="_blank" rel="noopener">View invoice</a>
                            <a class="btn btn-sm" href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$prior, $invoice]) }}" target="_blank" rel="noopener">Print invoice</a>
                        @endforeach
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
                                            <span>{{ $money($line->total_cents) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @empty
                        <div class="text-secondary">No jobs recorded on this repair order.</div>
                    @endforelse
                </div>
            </details>
        @empty
            <div class="empty"><p class="empty-title">No previous repairs{{ $q !== '' ? ' match that search' : '' }}.</p></div>
        @endforelse

    @elseif ($tab === 'deferred')
        @if ($canAddToEstimate && $paginator->count() > 0)
            <div class="d-flex align-items-center gap-2 mb-2">
                <button type="button" class="btn btn-primary btn-sm" data-history-add-selected>Add selected to current estimate</button>
                <span class="small text-secondary">Adding does not resolve or dismiss the recommendation.</span>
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
                            {{ implode(' · ', array_values(array_filter([$item['detail'], $isCustomerScope ? $item['vehicle_label'] : null, $item['amount_cents'] > 0 ? $money($item['amount_cents']) : null]))) }}
                        </div>
                    </div>
                    @if ($item['on_estimate'])
                        <span class="badge bg-green-lt">On this estimate</span>
                    @elseif ($item['addable'])
                        <button type="button" class="btn btn-sm" data-history-add="history-add-{{ $item['key'] }}">Add to estimate</button>
                        <form id="history-add-{{ $item['key'] }}" method="POST" action="{{ $item['add_url'] }}" class="d-none" data-refresh-scope="worksheet">@csrf</form>
                    @elseif ($canAddToEstimate)
                        <span class="badge bg-secondary-lt" title="Only work for this vehicle can be added to this estimate.">Other vehicle</span>
                    @endif
                </div>
            @empty
                <div class="empty"><p class="empty-title">No deferred services{{ $q !== '' ? ' match that search' : '' }}.</p></div>
            @endforelse
        </div>

    @elseif ($tab === 'notes')
        @if ($canManage && $repairOrder->vehicle_id)
            <form method="POST" action="{{ route('operations.repair-orders.scoped-notes.store', $repairOrder) }}" class="border rounded p-2 mb-3" data-history-json-form data-history-note-form data-link-url-template="{{ route('operations.repair-orders.scoped-notes.link', [$repairOrder, '__NOTE__']) }}">
                @csrf
                <input type="hidden" name="scope" value="vehicle">
                <label class="form-label" for="history-note-body">Add a vehicle note</label>
                <textarea id="history-note-body" name="body" rows="2" maxlength="5000" class="form-control" required placeholder="Stays with the vehicle. Internal only - never shown to the customer."></textarea>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                    <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="pinned" value="1"><span class="form-check-label small">Pin</span></label>
                    @unless ($repairOrder->isTerminal())
                        <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="link_to_repair_order" value="1"><span class="form-check-label small">Also add to this repair order</span></label>
                    @endunless
                    <button type="submit" class="btn btn-sm btn-primary ms-auto">Save note</button>
                </div>
            </form>
        @endif

        @if ($canManage && ! $repairOrder->isTerminal() && $paginator->count() > 0)
            <form method="POST" action="{{ route('operations.repair-orders.scoped-notes.link', [$repairOrder, '__NOTE__']) }}" class="d-flex flex-wrap align-items-center gap-3 mb-2" data-history-json-form data-history-link-notes>
                @csrf
                <button type="submit" class="btn btn-sm">Add selected to this repair order</button>
                <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="snapshot" value="1"><span class="form-check-label small">Keep a text snapshot on the repair order</span></label>
            </form>
        @endif

        <div class="list-group" role="list">
            @forelse ($paginator as $note)
                @php($onRo = in_array($note->id, $linkedNoteIds, true))
                <div class="list-group-item d-flex align-items-start gap-2" role="listitem" data-history-note="{{ $note->id }}">
                    @if ($canManage && ! $repairOrder->isTerminal())
                        <input class="form-check-input mt-1" type="checkbox" value="{{ $note->id }}" data-history-note-select aria-label="Select note">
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
                        <span class="badge bg-green-lt">On this RO</span>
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
        <div class="list-group" role="list">
            @forelse ($paginator as $inspection)
                <div class="list-group-item d-flex flex-wrap align-items-center gap-2" role="listitem" data-history-inspection="{{ $inspection->id }}">
                    <span class="fw-medium">{{ $inspection->template?->name ?? 'Inspection' }}</span>
                    <span class="small text-secondary">RO #{{ $inspection->repairOrder?->repair_order_id }} · {{ ($inspection->completed_at ?? $inspection->started_at ?? $inspection->created_at)?->timezone(config('app.timezone'))->format('M j, Y') }}</span>
                    <span class="badge {{ $inspection->completed_at ? 'bg-green-lt' : 'bg-yellow-lt' }}">{{ $inspection->completed_at ? 'Completed' : 'In progress' }}</span>
                    @if ($inspection->repairOrder)
                        <a class="btn btn-sm ms-auto" href="{{ route('operations.repair-orders.inspection.print', $inspection->repairOrder) }}" target="_blank" rel="noopener">View / print</a>
                    @endif
                </div>
            @empty
                <div class="empty"><p class="empty-title">No inspections{{ $q !== '' ? ' match that search' : '' }}.</p></div>
            @endforelse
        </div>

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
                <div class="empty"><p class="empty-title">No warranty or third-party history{{ $q !== '' ? ' matches that search' : '' }}.</p></div>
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
