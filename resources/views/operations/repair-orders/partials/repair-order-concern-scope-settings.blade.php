@php
    $scopePositionLoop = $loop;
@endphp
<div class="d-flex flex-wrap flex-lg-nowrap flex-fill align-items-center justify-content-between gap-2" data-scope-settings data-ro-job-policies>
    <div class="d-flex flex-wrap flex-lg-nowrap align-items-center gap-1 gap-lg-2" data-concern-status-controls>
        @if ($concern->shouldSurfaceRecommendationStatus())
            @include('operations.repair-orders.partials.repair-order-concern-recommendation-intent-control', [
                'repairOrder' => $repairOrder,
                'concern' => $concern,
                'isTerminal' => $isTerminal,
                'estimateVersion' => $estimateVersion,
            ])
        @endif
        {{-- A decision save refreshes this region; Deferred and Declined take the scope out of production. --}}
        <div id="concern-disposition-{{ $concern->id }}" class="d-flex flex-wrap flex-lg-nowrap align-items-center gap-1 gap-lg-2 flex-shrink-0" data-continuity-region="concern-authorization">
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
            'concernBillingOptions' => $concernBillingOptions ?? null,
            'concernBillingPresentations' => $concernBillingPresentations ?? null,
            'canAuthorRepairOrder' => $canAuthorRepairOrder ?? null,
        ])
        @unless ($isTerminal ?? false)
            @php
                $concernFinancialOptions = app(\App\Ark\Operations\EstimatePricing\LineFinancialOptionsPresenter::class)
                    ->forLine(
                        $repairOrder,
                        $concern,
                        null,
                        mayCustomize: $concernFinancialMayCustomize ?? (
                            \App\Ark\Runtime\Authorization\PricingAuthority::allows(auth()->user())
                            || auth()->user()?->can('settings.manage')
                        ),
                    );
                $concernTaxChip = collect($concernFinancialOptions['tax_options'] ?? [])
                    ->firstWhere('value', $concernFinancialOptions['selected_tax_value'] ?? 'inherit');
                $concernTaxChipLabel = (string) ($concernTaxChip['label'] ?? 'Tax and shop fee');
                $concernTreatment = \App\Ark\Operations\EstimatePricing\FinancialTreatment::fromStored($concern->financial_treatment ?? null);
                $concernTaxOverride = $concernTreatment->isTaxOverride() || $concernTreatment->isShopFeeOverride();
            @endphp
            <div class="dropdown flex-shrink-0" data-concern-financial-controls>
                <button
                    type="button"
                    @class(['btn', 'btn-sm', 'dropdown-toggle', 'btn-ghost-secondary' => ! $concernTaxOverride, 'btn-outline-warning' => $concernTaxOverride])
                    data-bs-toggle="dropdown"
                    data-bs-auto-close="outside"
                    aria-expanded="false"
                    aria-label="Tax and shop fee for {{ $concern->summary }}"
                    title="{{ $concernTaxChipLabel }}"
                    data-tax-override="{{ $concernTaxOverride ? '1' : '0' }}"
                    data-policy-override="{{ $concernTaxOverride ? '1' : '0' }}"
                >
                    <span class="fw-medium">Tax &amp; Fee</span>
                    @if ($concernTaxOverride)
                        <span class="badge bg-yellow-lt ms-1">Override</span>
                    @endif
                </button>
                <div class="dropdown-menu dropdown-menu-card p-3" style="min-width: min(28rem, 92vw); width: min(32rem, 92vw); max-width: 92vw;">
                    <form
                        method="POST"
                        action="{{ route('operations.repair-orders.concerns.financial-treatment', [$repairOrder, $concern]) }}"
                        data-refresh-scope="worksheet"
                        @submit.prevent="submitWorksheetForm($event)"
                    >
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                        @include('operations.repair-orders.partials.repair-order-line-financial-controls', [
                            'financialOptions' => $concernFinancialOptions,
                            'totals' => $totals ?? null,
                            'repairOrder' => $repairOrder,
                            'concern' => $concern,
                            'line' => null,
                            'lineType' => 'part',
                            'controlId' => 'concern-fin-'.$concern->id,
                        ])
                        <div class="d-flex justify-content-end mt-2">
                            <button type="submit" class="btn btn-sm btn-primary">Apply to Concern</button>
                        </div>
                    </form>
                </div>
            </div>
        @endunless
        @include('operations.repair-orders.partials.repair-order-concern-warranty-control', [
            'repairOrder' => $repairOrder,
            'concern' => $concern,
            'isTerminal' => $isTerminal,
            'estimateVersion' => $estimateVersion,
        ])
    </div>
    <div class="d-flex flex-nowrap align-items-center gap-1 flex-shrink-0">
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
                    ? ('Open ' + partsCatalogSelected().label + ' for This Scope.')
                    : ''"
            >
                <span x-text="partsCatalogSelected()?.label">{{ $selectedPartsCatalog['label'] ?? '' }}</span>
            </button>
        @endif
        <div class="dropdown" data-concern-overflow-menu>
            <button
                type="button"
                class="btn btn-sm btn-icon btn-ghost-secondary dropdown-toggle"
                data-bs-toggle="dropdown"
                data-bs-auto-close="outside"
                aria-expanded="false"
                aria-label="More Concern Actions"
                title="Move, reorder, or delete this concern"
            >
                <x-tabler.icon name="dots" />
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <form method="POST" action="{{ route('operations.repair-orders.concerns.move', [$repairOrder, $concern]) }}" data-refresh-scope="worksheet" data-continuity-focus="#concern-{{ $concern->id }} [data-concern-overflow-menu]" @submit.prevent="submitWorksheetForm($event)">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <input type="hidden" name="direction" value="up">
                    <button type="submit" name="move-up" @disabled($scopePositionLoop->first) class="dropdown-item" @disabled($scopePositionLoop->first)>
                        Move Up
                    </button>
                </form>
                <form method="POST" action="{{ route('operations.repair-orders.concerns.move', [$repairOrder, $concern]) }}" data-refresh-scope="worksheet" data-continuity-focus="#concern-{{ $concern->id }} [data-concern-overflow-menu]" @submit.prevent="submitWorksheetForm($event)">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
                    <input type="hidden" name="direction" value="down">
                    <button type="submit" name="move-down" @disabled($scopePositionLoop->last) class="dropdown-item">
                        Move Down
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
                            <button type="submit" class="dropdown-item" title="Move this complete scope onto a new draft repair order">
                                Move to New RO
                            </button>
                        </form>
                    @endcan
                @endif
                @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersDestructive->value)
                    @php
                        $concernDeletionBlockedReason = app(App\Ark\Operations\RepairOrders\WorkCompletionAuthorization::class)
                            ->concernDeletionBlockedReason($concern);
                    @endphp
                    <div class="dropdown-divider"></div>
                    @if ($concernDeletionBlockedReason === null)
                        <div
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
                                    class="dropdown-item text-danger"
                                    aria-label="Delete Concern"
                                    title="Remove This Unlinked Concern (Requires Confirmation)"
                                    @click="armDelete()"
                                >
                                    Delete Concern
                                </button>
                                <button
                                    type="submit"
                                    x-show="confirmDelete"
                                    x-cloak
                                    class="dropdown-item text-danger fw-bold"
                                    aria-label="Confirm Delete Concern"
                                >
                                    Confirm Delete
                                </button>
                                <button
                                    type="button"
                                    x-show="confirmDelete"
                                    x-cloak
                                    class="dropdown-item"
                                    aria-label="Cancel Delete Concern"
                                    @click="cancelDelete()"
                                >
                                    Cancel
                                </button>
                            </form>
                        </div>
                    @else
                        <button
                            type="button"
                            class="dropdown-item disabled"
                            disabled
                            aria-disabled="true"
                            aria-label="Cannot Delete Concern"
                            title="{{ $concernDeletionBlockedReason }}"
                        >
                            Cannot Delete
                        </button>
                    @endif
                @endcan
            </div>
        </div>
    </div>
</div>
