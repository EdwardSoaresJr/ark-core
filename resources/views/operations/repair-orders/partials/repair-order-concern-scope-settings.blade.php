@php
    $scopePositionLoop = $loop;
@endphp
<div class="d-flex flex-wrap flex-fill align-items-center justify-content-between gap-2" data-scope-settings>
    <div class="d-flex flex-wrap align-items-center gap-2" data-concern-status-controls>
        @if ($concern->shouldSurfaceRecommendationStatus())
            @include('operations.repair-orders.partials.repair-order-concern-recommendation-intent-control', [
                'repairOrder' => $repairOrder,
                'concern' => $concern,
                'isTerminal' => $isTerminal,
                'estimateVersion' => $estimateVersion,
            ])
        @endif
        {{-- A decision save refreshes this region; Deferred and Declined take the scope out of production. --}}
        <div id="concern-disposition-{{ $concern->id }}" class="d-flex flex-wrap align-items-center gap-2" data-continuity-region="concern-authorization">
            @include('operations.repair-orders.partials.repair-order-concern-disposition-control', [
                'repairOrder' => $repairOrder,
                'concern' => $concern,
                'isTerminal' => $isTerminal,
                'estimateVersion' => $estimateVersion,
            ])
            @include('operations.repair-orders.partials.repair-order-concern-production-status-control', [
                'repairOrder' => $repairOrder,
                'concern' => $concern,
                'isTerminal' => $isTerminal,
                'estimateVersion' => $estimateVersion,
            ])
        </div>
        @include('operations.repair-orders.partials.repair-order-concern-billing-control', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'isTerminal' => $isTerminal,
            'estimateVersion' => $estimateVersion,
            'laborRate' => $concernDefaultLaborRate ?? $laborRate ?? null,
        ])
        @unless ($isTerminal ?? false)
            <details class="w-100" data-concern-financial-controls>
                <summary class="btn btn-sm btn-ghost-secondary">Tax &amp; shop fee</summary>
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.concerns.financial-treatment', [$repairOrder, $concern]) }}"
                    class="mt-2 p-2 border rounded"
                    data-refresh-scope="worksheet"
                    @submit.prevent="submitWorksheetForm($event)"
                >
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    @include('operations.repair-orders.partials.repair-order-line-financial-controls', [
                        'financialOptions' => app(\App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter::class)
                            ->forLine($repairOrder, $concern, null, mayCustomize: \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user()) || auth()->user()?->can('settings.manage')),
                        'totals' => $totals ?? null,
                        'repairOrder' => $repairOrder,
                        'concern' => $concern,
                        'line' => null,
                        'lineType' => 'part',
                        'controlId' => 'concern-fin-'.$concern->id,
                    ])
                    <div class="d-flex justify-content-end mt-2">
                        <button type="submit" class="btn btn-sm btn-primary">Apply to concern</button>
                    </div>
                </form>
            </details>
        @endunless
        @include('operations.repair-orders.partials.repair-order-concern-warranty-control', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'isTerminal' => $isTerminal,
            'estimateVersion' => $estimateVersion,
        ])
    </div>
    <div class="d-flex flex-wrap align-items-center gap-1">
        @if (($partsCatalogs ?? []) !== [])
            @php
                $selectedPartsCatalog = collect($partsCatalogs)->firstWhere('key', $partsCatalogDefault ?? null)
                    ?? ($partsCatalogs[0] ?? null);
            @endphp
            <button
                type="button"
                class="btn btn-sm btn-ghost-azure"
                data-scope-parts-catalog
                @click="openPartsCatalog(partsCatalogSelected()?.key, false, {{ $concern->id }})"
                :disabled="partsCatalogSelected()?.kind === 'partstech'
                    ? (partstechCatalogOpening || partstechPullLoading || ! partsCatalogSelected()?.can_open)
                    : ! partsCatalogSelected()?.can_open"
                :title="partsCatalogSelected()
                    ? ('Open ' + partsCatalogSelected().label + ' for this scope.')
                    : ''"
            >
                <span x-text="partsCatalogSelected()?.label">{{ $selectedPartsCatalog['label'] ?? '' }}</span>
            </button>
        @endif
        <form method="POST" action="{{ route('operations.repair-orders.concerns.move', [$repairOrder, $concern]) }}" data-refresh-scope="worksheet" data-continuity-focus="#concern-{{ $concern->id }} button[name='move-up']" @submit.prevent="submitWorksheetForm($event)">
            @csrf
            @method('PATCH')
            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
            <input type="hidden" name="direction" value="up">
            <button type="submit" name="move-up" @disabled($scopePositionLoop->first) class="btn btn-sm btn-icon btn-ghost-secondary" aria-label="Move scope up">
                <x-tabler.icon name="arrow-up" />
            </button>
        </form>
        <form method="POST" action="{{ route('operations.repair-orders.concerns.move', [$repairOrder, $concern]) }}" data-refresh-scope="worksheet" data-continuity-focus="#concern-{{ $concern->id }} button[name='move-down']" @submit.prevent="submitWorksheetForm($event)">
            @csrf
            @method('PATCH')
            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
            <input type="hidden" name="direction" value="down">
            <button type="submit" name="move-down" @disabled($scopePositionLoop->last) class="btn btn-sm btn-icon btn-ghost-secondary" aria-label="Move scope down">
                <x-tabler.icon name="arrow-down" />
            </button>
        </form>
        @if (($canMoveScopeToNewRo ?? false) && ! $isTerminal)
            @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
                <form
                    method="POST"
                    action="{{ route('operations.repair-orders.concerns.move-to-new-ro', [$repairOrder, $concern]) }}"
                    onsubmit="return confirm('Move this entire scope and all its lines to a new draft repair order for the same vehicle?')"
                >
                    @csrf
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <button
                        type="submit"
                        class="btn btn-sm btn-ghost-secondary"
                        title="Move this complete scope onto a new draft repair order"
                    >
                        Move to new RO
                    </button>
                </form>
            @endcan
        @endif
        @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersDestructive->value)
            @php
                $concernDeletionBlockedReason = app(App\Ark\Operations\RepairOrders\WorkCompletionAuthorization::class)
                    ->concernDeletionBlockedReason($concern);
            @endphp
            @if ($concernDeletionBlockedReason === null)
                <div
                    class="d-flex flex-wrap align-items-center gap-1"
                    x-data="{
                        confirmDelete: false,
                        confirmTimer: null,
                        armDelete() {
                            this.confirmDelete = true;
                            this.clearDeleteTimer();
                            this.confirmTimer = setTimeout(() => {
                                this.confirmDelete = false;
                                this.confirmTimer = null;
                            }, 3000);
                        },
                        cancelDelete() {
                            this.clearDeleteTimer();
                            this.confirmDelete = false;
                        },
                        clearDeleteTimer() {
                            if (this.confirmTimer) {
                                clearTimeout(this.confirmTimer);
                                this.confirmTimer = null;
                            }
                        },
                        worksheetController() {
                            const root = this.$el.closest('[data-worksheet-root]');
                            if (! root || typeof window.Alpine?.$data !== 'function') {
                                return null;
                            }
                            return window.Alpine.$data(root);
                        },
                        async submitDelete(event) {
                            if (! this.confirmDelete) {
                                event.preventDefault();
                                this.armDelete();
                                return;
                            }
                            this.clearDeleteTimer();
                            const worksheet = this.worksheetController();
                            if (typeof worksheet?.submitWorksheetForm !== 'function') {
                                if (typeof worksheet?.surfaceWorksheetMessage === 'function') {
                                    worksheet.surfaceWorksheetMessage(
                                        'Could not update this repair order. Refresh and try again.',
                                        { tone: 'error' },
                                    );
                                } else if (typeof window.arkOpsToast === 'function') {
                                    window.arkOpsToast('Could not update this repair order. Refresh and try again.');
                                }
                                return;
                            }
                            await worksheet.submitWorksheetForm(event);
                        },
                    }"
                >
                    <form
                        method="POST"
                        action="{{ route('operations.repair-orders.concerns.destroy', [$repairOrder, $concern]) }}"
                        data-refresh-scope="worksheet"
                        data-continuity-focus="#concern-store [name='summary']"
                        @submit.prevent="submitDelete($event)"
                    >
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                        <button
                            type="button"
                            x-show="! confirmDelete"
                            class="btn btn-sm btn-ghost-danger"
                            aria-label="Delete concern"
                            title="Remove this unlinked concern (requires confirmation)"
                            @click="armDelete()"
                        >
                            Delete concern
                        </button>
                        <button
                            type="submit"
                            x-show="confirmDelete"
                            x-cloak
                            class="btn btn-sm btn-danger"
                            aria-label="Confirm delete concern"
                        >
                            Confirm delete
                        </button>
                        <button
                            type="button"
                            x-show="confirmDelete"
                            x-cloak
                            class="btn btn-sm"
                            aria-label="Cancel delete concern"
                            @click="cancelDelete()"
                        >
                            Cancel
                        </button>
                    </form>
                </div>
            @else
                <button
                    type="button"
                    class="btn btn-sm btn-ghost-secondary"
                    disabled
                    aria-disabled="true"
                    aria-label="Cannot delete concern"
                    title="{{ $concernDeletionBlockedReason }}"
                >
                    Cannot delete
                </button>
                <span class="text-secondary small text-wrap" style="max-width: 16rem;">{{ $concernDeletionBlockedReason }}</span>
            @endif
        @endcan
    </div>
</div>
