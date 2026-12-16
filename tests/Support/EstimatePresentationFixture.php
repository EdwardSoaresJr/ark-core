<?php

use App\Ark\Operations\Presentation\EstimatePresentationRevision;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;

function presentCustomerEstimate(RepairOrder $repairOrder, ?User $actor = null): EstimatePresentationRevision
{
    $actor ??= User::factory()->create();

    return app(PresentEstimateAction::class)->execute($repairOrder->fresh(['customer', 'concerns.lines', 'lines']), $actor);
}

/**
 * @return array{presentation_revision_id: int|null, presentation_fingerprint: string|null}
 */
function portalPresentationFields(?RepairOrder $repairOrder = null): array
{
    $repairOrder ??= RepairOrder::query()->orderByDesc('id')->first();
    $repairOrder?->refresh();
    $revision = $repairOrder === null
        ? null
        : app(\App\Ark\Operations\Presentation\CustomerEstimatePresentation::class)->currentRevision($repairOrder);

    return [
        'presentation_revision_id' => $revision?->id,
        'presentation_fingerprint' => $revision?->fingerprint,
    ];
}
