<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class PresentEstimateAction
{
    public function __construct(
        private readonly PresentedEstimateSnapshotBuilder $snapshots,
        private readonly CustomerEstimatePresentation $presentation,
        private readonly BillableWorkReadiness $billableWorkReadiness,
        private readonly PresentedEstimatePdfGenerator $pdfs,
    ) {}

    public function execute(RepairOrder $repairOrder, ?User $actor = null): EstimatePresentationRevision
    {
        if ($repairOrder->isTerminal()) {
            $current = $this->presentation->currentRevision($repairOrder);
            if ($current instanceof EstimatePresentationRevision) {
                return $current;
            }

            throw new RuntimeException('Terminal repair orders cannot be changed.');
        }

        $repairOrder->ensureOpenForEditing();
        $repairOrder->loadMissing(['customer', 'concerns.lines', 'lines']);

        if ($repairOrder->customer === null) {
            throw new RuntimeException('Repair order does not have a customer.');
        }

        if ($repairOrder->outgoingEstimateIsDraftOnly()) {
            throw new RuntimeException(RepairOrder::ESTIMATE_SEND_DRAFT_ONLY_MESSAGE);
        }

        $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);

        if ($actor === null) {
            throw new RuntimeException('Staff presentation requires an authenticated actor.');
        }

        return DB::transaction(function () use ($repairOrder, $actor): EstimatePresentationRevision {
            $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();

            if ($locked->isTerminal()) {
                $current = $this->presentation->currentRevision($locked);
                if ($current instanceof EstimatePresentationRevision) {
                    return $current;
                }

                throw new RuntimeException('Terminal repair orders cannot be changed.');
            }

            $locked->ensureOpenForEditing();
            $locked->load([
                'customer',
                'vehicle',
                'concerns' => fn ($query) => $query->lockForUpdate(),
                'concerns.lines' => fn ($query) => $query->lockForUpdate(),
                'lines' => fn ($query) => $query->lockForUpdate(),
            ]);

            if ($locked->customer === null) {
                throw new RuntimeException('Repair order does not have a customer.');
            }

            if ($locked->outgoingEstimateIsDraftOnly()) {
                throw new RuntimeException(RepairOrder::ESTIMATE_SEND_DRAFT_ONLY_MESSAGE);
            }

            $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($locked);

            $concernIds = $this->snapshots->presentableConcernIds($locked);
            if ($concernIds === []) {
                throw new RuntimeException('There is no eligible estimate scope to present.');
            }

            $snapshot = $this->snapshots->buildPresentedSnapshot($locked, $concernIds);
            $fingerprint = $this->presentation->fingerprint($snapshot);
            $current = $this->presentation->currentRevision($locked);

            if ($current instanceof EstimatePresentationRevision
                && hash_equals($current->fingerprint, $fingerprint)
                && $this->presentation->revisionIsEligibleForAuthorization($locked, $current)
            ) {
                if (! filled($current->pdf_path) || ! Storage::disk('local')->exists($current->pdf_path)) {
                    $this->pdfs->generate($current->fresh());
                }

                $current = $current->fresh();
                $this->assertPresentedPdfReady($current);

                return $current;
            }

            $nextNumber = (int) EstimatePresentationRevision::query()
                ->where('repair_order_id', $locked->id)
                ->max('revision_number') + 1;

            $revision = EstimatePresentationRevision::query()->create([
                'repair_order_id' => $locked->id,
                'revision_number' => $nextNumber,
                'fingerprint' => $fingerprint,
                'snapshot_json' => $snapshot,
                'presented_concern_ids' => $concernIds,
                'presented_line_ids' => $this->snapshots->lineIdsForConcerns($snapshot, $concernIds),
                'presented_at' => now(),
                'presented_by_user_id' => $actor?->id,
            ]);

            if ($current instanceof EstimatePresentationRevision) {
                $current->forceFill([
                    'superseded_at' => now(),
                    'superseded_by_id' => $revision->id,
                ])->save();
            }

            $locked->forceFill([
                'current_presentation_revision_id' => $revision->id,
                'presentation_review_required' => false,
                'presentation_review_reason' => null,
            ])->save();

            $this->snapshots->forgetCurrentRevision($locked);
            $this->pdfs->generate($revision->fresh());

            $revision = $revision->fresh();
            $this->assertPresentedPdfReady($revision);

            return $revision;
        });
    }

    private function assertPresentedPdfReady(?EstimatePresentationRevision $revision): void
    {
        if (! $revision instanceof EstimatePresentationRevision
            || ! filled($revision->pdf_path)
            || ! Storage::disk('local')->exists($revision->pdf_path)
        ) {
            throw new RuntimeException('Presented estimate PDF could not be generated.');
        }
    }
}
