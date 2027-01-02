@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $proposedCents = $proposedConcern ? $totals->concernSubtotalCents($proposedConcern->id) : 0;
    $approvedCents = $approvedTotals->subtotalBeforeTaxCents();
    $finding = $recommendation->originatingInspectionItem;
    $findingPhoto = $finding?->photos?->first(fn ($photo) => $photo->isImage());
    $findingPhotoUrl = $findingPhoto
        ? route('operations.repair-orders.inspection.photos.show', [$repairOrder, $findingPhoto])
        : null;
@endphp
<x-operations.app :title="'Estimate add-on · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Estimate add-on" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation])" icon="arrow-left" label="Advisor review" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-addon>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ route('operations.repair-orders.recommendations.finding-review', [$repairOrder, $recommendation]) }}" class="ark-ro-addon__back" data-addon-back>Advisor review</a>
            <h2 class="ark-ro-addon__title">Estimate add-on</h2>
            <p class="mb-1"><span class="badge bg-secondary-lt">{{ $proposedConcern ? 'On estimate' : 'Draft' }}</span></p>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary" data-addon-visit>RO #{{ $repairOrder->repair_order_id }} · {{ $repairOrder->resolvedMileageIn() ? number_format($repairOrder->resolvedMileageIn()).' mi' : 'Mileage not recorded' }}</p>
            <p class="text-secondary">Proposed work stays separate from approved work until the customer decides.</p>

            <section class="card mb-2" data-addon-work>
                <div class="card-header">
                    <h2 class="card-title">{{ $recommendation->title }}</h2>
                    @if ($proposedConcern)
                        <div class="card-actions">
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $proposedConcern, 'edit' => 1]) }}" class="btn btn-sm">Edit</a>
                        </div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($findingPhotoUrl)
                        <img src="{{ $findingPhotoUrl }}" alt="{{ $recommendation->title }}" width="96" height="72" class="mb-2">
                    @endif
                    @if (filled($recommendation->customer_description))
                        <p class="mb-0">{{ $recommendation->customer_description }}</p>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @if ($proposedConcern)
                        @foreach ($proposedConcern->lines as $line)
                            <div class="list-group-item d-flex justify-content-between gap-3">
                                <span>{{ $line->description }}</span>
                                @if ($canSeeFinancials)
                                    <span>{{ $money((int) $line->total_cents) }}</span>
                                @endif
                            </div>
                        @endforeach
                        @if ($canSeeFinancials)
                            <div class="list-group-item d-flex justify-content-between fw-bold">
                                <span>Add-on subtotal</span>
                                <span>{{ $money($proposedCents) }}</span>
                            </div>
                        @endif
                    @else
                        <div class="list-group-item text-secondary">This recommendation is not on the estimate yet.</div>
                    @endif
                </div>
            </section>

            @if ($canSeeFinancials)
            <section class="card mb-2" data-addon-summary>
                <div class="card-header">
                    <h2 class="card-title">RO summary</h2>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Already approved</span>
                        <span data-addon-approved>{{ $money($approvedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Proposed work</span>
                        <span data-addon-proposed>{{ $money($proposedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Proposed subtotal</span>
                        <span>{{ $money($proposedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Subtotal if approved</span>
                        <span>{{ $money($approvedCents + $proposedCents) }}</span>
                    </div>
                    <div class="list-group-item d-flex justify-content-between">
                        <span>Estimate tax</span>
                        <span>{{ $money($totals->taxCents()) }}</span>
                    </div>
                    <div class="list-group-item text-secondary">Before taxes and fees. Approved work stays at {{ $money($approvedCents) }} until the customer authorizes the add-on.</div>
                </div>
            </section>
            @endif

            <div class="btn-list">
                @if ($canEdit && ! $row['on_current_estimate'])
                    <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $recommendation]) }}">
                        @csrf
                        <input type="hidden" name="return_to" value="flow">
                        @if ($concern)
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                        @endif
                        <button type="submit" class="btn btn-primary">Add to estimate</button>
                    </form>
                @endif
                @if ($proposedConcern)
                    <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $proposedConcern, 'edit' => 1]) }}" class="btn">Edit parts and labor</a>
                @endif
                @if (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value))
                    <a href="{{ route('operations.repair-orders.customer-preview', $repairOrder) }}" class="btn">Customer preview</a>
                @endif
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
