<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only structural preview for one canned job.
 * Does not return catalog cost, sell price, or repair-order dollars.
 */
final class WorkTemplatePreviewController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        WorkTemplate $workTemplate,
        AppliedCannedJobDuplicates $duplicates,
    ): JsonResponse {
        abort_unless(! $workTemplate->isRetired(), 404);

        $workTemplate->loadMissing(['lines', 'category']);

        $concernId = $request->query('concern_id');
        $destination = [
            'kind' => 'new_concern',
            'label' => 'New concern',
        ];

        if (filled($concernId)) {
            $concern = RepairOrderConcern::query()->findOrFail((int) $concernId);
            abort_unless((int) $concern->repair_order_id === (int) $repairOrder->id, 404);
            $destination = [
                'kind' => 'existing_concern',
                'label' => (string) $concern->summary,
            ];
        }

        $lines = $workTemplate->lines->map(function (WorkTemplateLine $line): array {
            $part = $line->type === RepairOrderLineType::Part;

            return [
                'id' => (int) $line->id,
                'type' => $line->type->value,
                'type_label' => $line->type->documentLabel(),
                'description' => (string) $line->description,
                'quantity' => number_format((float) $line->quantity, 2, '.', ''),
                'hours' => $line->type->isLabor() ? number_format((float) $line->quantity, 2, '.', '') : null,
                'unknown_cost' => $part && $line->part_cost_cents === null,
                'unresolved_sell' => $part && $line->unit_price_cents === null,
            ];
        })->values()->all();

        return response()->json([
            'template_id' => (int) $workTemplate->id,
            'lock_version' => (int) ($workTemplate->lock_version ?? 0),
            'preview_fingerprint' => WorkTemplateApplyFingerprint::for($workTemplate),
            'preview' => [
                'title' => (string) $workTemplate->title,
                'description' => $workTemplate->description,
                'internal_note' => $workTemplate->internal_note,
                'category_label' => $workTemplate->categoryLabel(),
                'recommendation_intent' => $workTemplate->recommendationIntent()?->value,
                'recommendation_priority' => $workTemplate->recommendationPriority()?->value,
                'information_only' => $workTemplate->isInformationOnly(),
                'recommendation_posture' => $workTemplate->isInformationOnly()
                    ? 'information_only'
                    : $workTemplate->recommendationPriority()?->value,
                'destination' => $destination,
                'lines' => $lines,
            ],
            'duplicates' => $duplicates->preview($repairOrder, $workTemplate),
        ]);
    }
}
