<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AddDeferredConcernToEstimateAction
{
    use RecordsRepairOrderEstimateMutation;

    public function __construct(
        private readonly EstimateTotalsCalculator $calculator,
        private readonly RepairOrderLifecycleTransition $lifecycle,
        private readonly RepriceHistoricalLine $reprice,
    ) {}

    /**
     * @return array{concern: RepairOrderConcern, created: bool, price_review: bool}
     */
    public function handle(RepairOrderConcern $source, RepairOrder $repairOrder, User $actor): array
    {
        $repairOrder->ensureOpenForEditing();
        $source->loadMissing(['repairOrder.customer', 'repairOrder.vehicle', 'lines', 'workGroups.lines']);

        $sourceOrder = $source->repairOrder;

        if ($sourceOrder === null) {
            throw ValidationException::withMessages([
                'concern' => 'That deferred work is missing its repair order.',
            ]);
        }

        if ($source->disposition !== RepairOrderConcernDisposition::Deferred) {
            throw ValidationException::withMessages([
                'concern' => 'Only deferred work can be added this way.',
            ]);
        }

        if ((int) $sourceOrder->id === (int) $repairOrder->id) {
            throw ValidationException::withMessages([
                'concern' => 'That work is already on this repair order.',
            ]);
        }

        if ((int) $sourceOrder->vehicle_id !== (int) $repairOrder->vehicle_id
            || (int) $sourceOrder->customer_id !== (int) $repairOrder->customer_id) {
            throw ValidationException::withMessages([
                'concern' => 'That deferred work does not belong to this vehicle.',
            ]);
        }

        $existing = $repairOrder->concerns
            ->first(function (RepairOrderConcern $concern) use ($source): bool {
                return trim((string) $concern->summary) === trim((string) $source->summary)
                    && trim((string) $concern->recommendation) === trim((string) $source->recommendation);
            });

        if ($existing instanceof RepairOrderConcern) {
            return [
                'concern' => $existing,
                'created' => false,
                'price_review' => false,
            ];
        }

        return DB::transaction(function () use ($source, $sourceOrder, $repairOrder, $actor): array {
            $repairOrder->loadMissing('customer');
            $position = ((int) $repairOrder->concerns()->max('position')) + 1;
            $concern = RepairOrderConcern::query()->create([
                'repair_order_id' => $repairOrder->id,
                'summary' => $source->summary,
                'customer_states' => $source->customer_states,
                'verified_findings' => $source->verified_findings,
                'dtcs_summary' => $source->dtcs_summary,
                'recommendation' => $source->recommendation,
                'disposition' => RepairOrderConcernDisposition::Recommended,
                'production_status' => ScopeProductionStatus::Pending,
                ...$source->billingAttributesToCopy(),
                ...$source->recommendationAttributes(),
                'position' => max(1, $position),
            ]);

            $review = $this->copyWork($source, $concern, $repairOrder);

            if ($review['priced']) {
                $this->reprice->recordReview(
                    $concern,
                    $repairOrder,
                    HistoricalPriceNotice::totalCents($source->lines),
                    $sourceOrder,
                    $review['unpriced'],
                );
            }

            $this->calculator->recalculateRepairOrder($repairOrder);

            if (RepairOrderWorkflowStatus::from($repairOrder->status)->is(RepairOrderStatus::Draft)) {
                $this->lifecycle->move($repairOrder, RepairOrderStatus::Estimate, $actor);
            }

            $this->recordRepairOrderEstimateMutation($repairOrder, $actor);

            return [
                'concern' => $concern->fresh(['lines', 'workGroups.lines']) ?? $concern,
                'created' => true,
                'price_review' => $review['priced'],
            ];
        });
    }

    /**
     * @return array{priced: bool, unpriced: bool}
     */
    private function copyWork(RepairOrderConcern $source, RepairOrderConcern $target, RepairOrder $repairOrder): array
    {
        $review = ['priced' => false, 'unpriced' => false];

        foreach ($source->workGroups as $group) {
            $newGroup = $target->workGroups()->create([
                'title' => $group->title,
                'position' => $group->position,
                'owner_type' => RepairActionOwnerType::Technician,
                'owner_user_id' => null,
                'status' => RepairActionStatus::Pending,
                'latest_update' => null,
                'created_from_template_id' => null,
            ]);

            foreach ($group->lines as $line) {
                $this->copyLine($line, $target, $repairOrder, $newGroup->id, $review);
            }
        }

        foreach ($source->lines->whereNull('repair_order_work_group_id') as $line) {
            $this->copyLine($line, $target, $repairOrder, null, $review);
        }

        return $review;
    }

    /**
     * @param  array{priced: bool, unpriced: bool}  $review
     */
    private function copyLine(
        RepairOrderLine $source,
        RepairOrderConcern $target,
        RepairOrder $repairOrder,
        ?int $workGroupId,
        array &$review,
    ): void {
        $copy = $this->reprice->copy($source, $target, $repairOrder, $workGroupId);

        if (in_array($source->type, [
            RepairOrderLineType::Labor,
            RepairOrderLineType::Part,
            RepairOrderLineType::Sublet,
            RepairOrderLineType::Package,
        ], true)) {
            $review['priced'] = true;
        }

        $review['unpriced'] = $review['unpriced'] || $copy['review_required'];
    }
}
