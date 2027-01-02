@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $releaseJobs = $repairOrder->concerns
        ->filter(fn ($releaseJob) => $releaseJob->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)
        ->sortBy('position');
    if ($releaseJobs->isEmpty()) {
        $releaseJobs = $repairOrder->concerns->sortBy('position');
    }
    $releaseReadyCount = $releaseJobs->filter(fn ($releaseJob) => $releaseJob->productionStatus()->value === 'completed')->count();
    $invoicePaid = $balance->hasIssuedInvoice && $balance->balanceDueCents <= 0;
    $closeBlockers = $closeBlockers ?? [];
    $defaultCloseKey = $closeVariants[0]->variant_key ?? null;
    $defaultCloseBlocker = $defaultCloseKey !== null ? ($closeBlockers[$defaultCloseKey] ?? null) : null;
    $readyForPickup = $releaseJobs->isNotEmpty() && $releaseReadyCount === $releaseJobs->count() && $invoicePaid;
    $mileageLabel = $repairOrder->mileage_out !== null
        ? number_format((int) $repairOrder->mileage_out).' mi'
        : ($repairOrder->mileage_in !== null ? number_format((int) $repairOrder->mileage_in).' mi' : 'Mileage not recorded');
    $phoneHref = \App\Ark\Operations\PhoneNumber::telUri($repairOrder->customer?->phone);
@endphp
<x-operations.app :title="'Vehicle release · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Vehicle release" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:meta>
            <span class="badge {{ $readyForPickup ? 'bg-green-lt' : 'bg-secondary-lt' }}" data-release-status>
                {{ $readyForPickup ? 'Ready for pickup' : $repairOrder->statusDisplayLabel() }}
            </span>
        </x-slot:meta>
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="Back to RO #{{ $repairOrder->repair_order_id }}" />
        </x-slot:actions>

        <div class="ark-vehicle-release" data-vehicle-release>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'release',
            ])
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-vehicle-release__back" data-release-back>Back to RO #{{ $repairOrder->repair_order_id }}</a>
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif

            <div class="card mb-3 visually-hidden" data-release-identity>
                <div class="card-body d-flex justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-semibold">{{ $repairOrder->customer?->name ?? 'Customer' }}</div>
                        <div class="text-secondary">{{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle' }} · {{ $mileageLabel }}</div>
                    </div>
                    @if (filled($phoneHref))
                        <a href="{{ $phoneHref }}" class="btn btn-icon" data-release-call aria-label="Call {{ $repairOrder->customer?->name }}" title="Call">
                            <x-tabler.icon name="phone" />
                        </a>
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-release-quality>
                <div class="card-header">
                    <h2 class="card-title">Quality control</h2>
                    <div class="card-actions"><span class="badge {{ $releaseReadyCount === $releaseJobs->count() && $releaseJobs->isNotEmpty() ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $releaseReadyCount }}/{{ $releaseJobs->count() }}</span></div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($releaseJobs as $releaseJob)
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $releaseJob]) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                            <span>{{ $releaseJob->summary }}</span>
                            <span class="small text-secondary">{{ $releaseJob->productionStatus()->label() }} ›</span>
                        </a>
                    @empty
                        <div class="list-group-item text-secondary">No jobs on this repair order.</div>
                    @endforelse
                </div>
            </div>

            <div class="card mb-3" data-release-invoice>
                <div class="card-header">
                    <h2 class="card-title">Invoice</h2>
                    <div class="card-actions d-flex align-items-center gap-2">
                        <span class="badge {{ $invoicePaid ? 'bg-green-lt' : 'bg-secondary-lt' }}">{{ $invoicePaid ? 'Paid' : ($balance->hasIssuedInvoice ? 'Issued' : 'Not issued') }}</span>
                    </div>
                </div>
                <div class="card-body ark-vehicle-release__invoice-body">
                    @if ($canSeeFinancials)
                        <div class="d-flex justify-content-between gap-3">
                            <span>Balance due</span>
                            <span class="fw-semibold">{{ $money($balance->balanceDueCents) }}</span>
                        </div>
                    @endif
                    @if ($issuedInvoice && auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value))
                        <a href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $issuedInvoice]) }}" class="btn btn-sm mt-2">{{ $invoicePaid ? 'View receipt' : 'View invoice' }}</a>
                    @endif
                    @if ($canSeeFinancials)
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#financial-rail" class="btn btn-sm">Open payment workspace</a>
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-release-pickup>
                <div class="card-header">
                    <h2 class="card-title">Pickup checklist</h2>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <span>Customer identity confirmed</span>
                        <span class="small text-secondary">Not confirmed</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <span>Repairs reviewed with {{ $repairOrder->customer?->first_name ?: 'the customer' }}</span>
                        <span class="small text-secondary">Not confirmed</span>
                    </div>
                </div>
                <div class="card-body ark-vehicle-release__picked-up">
                    <label class="form-label" for="release-picked-up-by">Picked up by</label>
                    <input id="release-picked-up-by" class="form-control" value="{{ $repairOrder->customer?->name }}" readonly>
                    <div class="small text-secondary mt-1">Advisor · {{ $advisorName ?? 'Unassigned' }}</div>
                </div>
            </div>

            @if ($canManageMileage && $repairOrder->mileage_out === null)
                <div class="card mb-3" data-release-mileage>
                    <div class="card-header">
                        <h2 class="card-title">Mileage out</h2>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary" data-release-mileage-out-required>Enter mileage out before quality check or vehicle release.</p>
                        <form method="post" action="{{ route('operations.repair-orders.mileage.update', $repairOrder) }}" class="ark-vehicle-release__mileage-form">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="mileage_in" value="{{ $repairOrder->mileage_in }}">
                            <label class="form-label" for="release-mileage-out">Mileage out</label>
                            <input id="release-mileage-out" name="mileage_out" class="form-control mb-2" inputmode="numeric" value="{{ old('mileage_out', $repairOrder->mileage_out) }}">
                            <button type="submit" class="btn btn-sm">Save mileage out</button>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-release-confirm>
                <div class="card-body">
                    @if ($canCloseout && ! $repairOrder->isTerminal() && $closeVariants !== [])
                        <form method="post" action="{{ route('operations.repair-orders.lifecycle.update', $repairOrder) }}" data-release-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <label class="form-label" for="release-status">Release or close</label>
                            <select id="release-status" name="status" class="form-select mb-2">
                                @foreach ($closeVariants as $variant)
                                    <option value="closed:{{ $variant->variant_key }}">Close · {{ $variant->name }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="release-lost-reason">Lost reason</label>
                            <select id="release-lost-reason" name="lost_reason_key" class="form-select mb-2">
                                <option value="">Choose lost reason if closing lost</option>
                                @foreach (\App\Ark\Operations\RepairOrders\RepairOrderLostReason::options() as $option)
                                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="release-lost-note">Lost reason note</label>
                            <input id="release-lost-note" name="lost_reason_note" class="form-control mb-2" maxlength="500">
                            <div class="ark-vehicle-release__confirm">
                                <p class="text-secondary ark-vehicle-release__confirm-note" data-release-confirm-note>Confirm after handing over the keys. Payment and repair-order closure stay separate. Record payment before releasing the vehicle.</p>
                                @if ($errors->has('lifecycle'))
                                    <p class="text-danger ark-vehicle-release__confirm-note" data-release-blocker role="alert">{{ $errors->first('lifecycle') }}</p>
                                @else
                                    <p class="text-danger ark-vehicle-release__confirm-note" data-release-blocker role="status" @if (! filled($defaultCloseBlocker)) hidden @endif>{{ $defaultCloseBlocker }}</p>
                                @endif
                                <button type="submit" class="btn btn-primary w-100" data-release-confirm-button @disabled(filled($defaultCloseBlocker))>Confirm vehicle release</button>
                            </div>
                        </form>
                        <script type="application/json" data-release-close-blockers>{!! json_encode(((object) $closeBlockers), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
                        <script>
                            (() => {
                                const select = document.getElementById('release-status');
                                const button = document.querySelector('[data-release-confirm-button]');
                                const blocker = document.querySelector('[data-release-blocker]');
                                const source = document.querySelector('[data-release-close-blockers]');
                                if (! select || ! button || ! blocker || ! source) {
                                    return;
                                }
                                const blockers = JSON.parse(source.textContent || '{}');
                                const sync = () => {
                                    const key = (select.value || '').replace(/^closed:/, '');
                                    const reason = blockers[key] || '';
                                    blocker.textContent = reason;
                                    blocker.hidden = reason === '';
                                    button.disabled = reason !== '';
                                };
                                select.addEventListener('change', sync);
                                sync();
                            })();
                        </script>
                    @elseif ($repairOrder->isTerminal())
                        <p class="text-secondary" data-release-confirm-note>Confirm after handing over the keys. Payment and repair-order closure stay separate. Record payment before releasing the vehicle.</p>
                        <p class="mb-0">This repair order is already closed.</p>
                    @else
                        <p class="text-secondary" data-release-confirm-note>Confirm after handing over the keys. Payment and repair-order closure stay separate. Record payment before releasing the vehicle.</p>
                    @endif
                    <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-link mt-2 px-0">Back to RO</a>
                </div>
            </div>
        </div>
        @include('operations.repair-orders.partials.repair-order-persistent-footer', [
            'repairOrder' => $repairOrder,
        ])
    </x-tabler.page>
</x-operations.app>
