@php
    $concernDefaultPartPricingMode = $concern->billing_posture->prefersManualPartPricing() ? 'manual' : 'matrix';
    $concernPartsMatrixKey = $concern->defaultPartsMatrix($partstechShopSettings, $repairOrder->customer)['key'];
    $concernLaborDefaults = $partstechShopSettings->laborDefaultsForConcern(
        $concern->billing_posture,
        $repairOrder->customer,
    );
    $concernDefaultLaborRate = $concernLaborDefaults['rate'];
    $concernDefaultLaborCategoryKey = $concernLaborDefaults['category_key'];
    $concernLaborCategories = $partstechShopSettings->laborCategoriesForBillingPosture($concern->billing_posture);
    $workGroupLaborCount = $workGroup
        ? \App\Ark\Operations\RepairOrders\LaborDescriptionPresentation::laborCountInGroup($workGroup->lines)
        : null;
    $suppressLaborDescription = $workGroup !== null
        && $workGroupLaborCount !== null
        && \App\Ark\Operations\RepairOrders\LaborDescriptionPresentation::shouldSuppressWorksheetDescription(
            $line,
            $workGroup->title,
            (int) $workGroupLaborCount,
        );
    $cancelUrl = route('operations.repair-orders.show', $repairOrder);
@endphp

@if ($line->type->isNote())
    @include('operations.repair-orders.partials.repair-order-note-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'estimateVersion' => $estimateVersion,
        'cancelUrl' => $cancelUrl,
        'privacyInputId' => 'workspace-note-private-edit-'.$line->id,
        'workspaceModalForm' => 'edit-line',
        'hideInlineChrome' => true,
    ])
@elseif ($line->type->isLabor())
    @include('operations.repair-orders.partials.repair-order-labor-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'concern' => $concern,
        'estimateVersion' => $estimateVersion,
        'cancelUrl' => $cancelUrl,
        'totals' => $totals,
        'defaultLaborRate' => $concernDefaultLaborRate,
        'laborCategories' => $concernLaborCategories,
        'defaultLaborCategoryKey' => $concernDefaultLaborCategoryKey,
        'partsMatrices' => $partsMatrices,
        'defaultPartsMatrixKey' => $concernPartsMatrixKey,
        'suppressLaborDescription' => $suppressLaborDescription,
        'workGroupTitle' => $workGroup?->title,
        'workspaceModalForm' => 'edit-line',
        'hideInlineChrome' => true,
    ])
@elseif ($line->type->isPart())
    @include('operations.repair-orders.partials.repair-order-part-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'concern' => $concern,
        'estimateVersion' => $estimateVersion,
        'totals' => $totals,
        'partsMatrices' => $partsMatrices,
        'partstechShopSettings' => $partstechShopSettings,
        'defaultLaborRate' => $defaultLaborRate,
        'cancelUrl' => $cancelUrl,
    ])
@elseif ($line->type->isSublet())
    @include('operations.repair-orders.partials.repair-order-sublet-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'concern' => $concern,
        'estimateVersion' => $estimateVersion,
        'totals' => $totals,
        'partsMatrices' => $partsMatrices,
        'concernPartsMatrixKey' => $concernPartsMatrixKey,
        'defaultLaborRate' => $defaultLaborRate,
        'cancelUrl' => $cancelUrl,
    ])
@elseif ($line->type->isPackage())
    @include('operations.repair-orders.partials.repair-order-package-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'concern' => $concern,
        'estimateVersion' => $estimateVersion,
        'totals' => $totals,
        'partsMatrices' => $partsMatrices,
        'concernPartsMatrixKey' => $concernPartsMatrixKey,
        'defaultLaborRate' => $defaultLaborRate,
    ])
@else
    {{-- Fee and other flat amount lines --}}
    @include('operations.repair-orders.partials.repair-order-fee-line-edit', [
        'line' => $line,
        'repairOrder' => $repairOrder,
        'concern' => $concern,
        'estimateVersion' => $estimateVersion,
        'totals' => $totals,
        'partsMatrices' => $partsMatrices,
        'concernPartsMatrixKey' => $concernPartsMatrixKey,
        'defaultLaborRate' => $defaultLaborRate,
    ])
@endif

@can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersDestructive->value)
    @unless ($isTerminal ?? false)
        <form
            method="POST"
            action="{{ route('operations.repair-orders.lines.destroy', [$repairOrder, $line]) }}"
            data-workspace-modal-delete-line
            data-worksheet-continuity
            data-refresh-scope="worksheet"
            data-continuity-focus="#estimate-lines"
            data-saving-label="Removing…"
            class="visually-hidden"
            tabindex="-1"
            aria-hidden="true"
        >
            @csrf
            @method('DELETE')
            <input type="hidden" name="{{ App\Ark\Operations\RepairOrders\RepairOrderConcurrency::FIELD }}" value="{{ $estimateVersion }}">
        </form>
    @endunless
@endcan
