<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use Illuminate\Support\Collection;

/**
 * One customer-facing presentation authority for estimate doorways.
 */
final class CustomerEstimatePresentation
{
    public function __construct(
        private readonly PresentedEstimateSnapshotBuilder $snapshots,
        private readonly EstimateCommercialFingerprint $fingerprint,
    ) {}

    public function currentRevision(RepairOrder $repairOrder): ?EstimatePresentationRevision
    {
        return $this->snapshots->currentRevision($repairOrder);
    }

    /**
     * @return array<string, mixed>
     */
    public function customerSnapshot(RepairOrder $repairOrder, bool $staffPreview = false): array
    {
        return $this->snapshots->customerSnapshot($repairOrder, $staffPreview);
    }

    public function revisionIsEligibleForAuthorization(RepairOrder $repairOrder, ?EstimatePresentationRevision $revision = null): bool
    {
        $revision ??= $this->currentRevision($repairOrder);

        if (! $revision instanceof EstimatePresentationRevision || ! $revision->isCurrent()) {
            return false;
        }

        if ($revision->fingerprint === '' || $revision->snapshot_json === []) {
            return false;
        }

        return hash_equals(
            $revision->fingerprint,
            $this->snapshots->liveFingerprintForPresentedScope($repairOrder, $revision),
        );
    }

    public function submittedRevisionMatches(
        RepairOrder $repairOrder,
        mixed $revisionId,
        mixed $fingerprint,
    ): bool {
        if (! is_numeric($revisionId) || ! is_string($fingerprint) || $fingerprint === '') {
            return false;
        }

        $revision = $this->currentRevision($repairOrder);

        if (! $revision instanceof EstimatePresentationRevision) {
            return false;
        }

        if ((int) $revision->id !== (int) $revisionId) {
            return false;
        }

        if (! hash_equals($revision->fingerprint, $fingerprint)) {
            return false;
        }

        return $this->revisionIsEligibleForAuthorization($repairOrder, $revision);
    }

    /**
     * @return Collection<int, RepairOrderConcern>
     */
    public function pendingPresentedConcerns(RepairOrder $repairOrder): Collection
    {
        if ((bool) config('ark.customer_estimate_emergency_restriction', false)) {
            return collect();
        }

        $revision = $this->currentRevision($repairOrder);
        if (! $revision instanceof EstimatePresentationRevision) {
            return collect();
        }

        $presented = array_flip($revision->concernIds());
        $repairOrder->loadMissing('concerns');

        return $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Recommended
                && isset($presented[(int) $concern->id]))
            ->sortBy('position')
            ->values();
    }

    public function canCustomerAuthorize(RepairOrder $repairOrder): bool
    {
        if ((bool) config('ark.customer_estimate_emergency_restriction', false)) {
            return false;
        }

        if ($repairOrder->isTerminal()) {
            return false;
        }

        return $this->revisionIsEligibleForAuthorization($repairOrder)
            && $this->pendingPresentedConcerns($repairOrder)->isNotEmpty();
    }

    /**
     * @param  array<int, string>  $concernDispositions
     */
    public function isIdempotentAuthorizationReplay(
        RepairOrder $repairOrder,
        mixed $revisionId,
        mixed $fingerprint,
        array $concernDispositions,
    ): bool {
        if (! is_numeric($revisionId) || ! is_string($fingerprint) || $fingerprint === '') {
            return false;
        }

        $latest = $repairOrder->approvalEvents()
            ->where('presentation_revision_id', (int) $revisionId)
            ->latest('id')
            ->first();

        if ($latest === null || ! is_string($latest->presentation_fingerprint)) {
            return false;
        }

        if (! hash_equals($latest->presentation_fingerprint, $fingerprint)) {
            return false;
        }

        $repairOrder->loadMissing('concerns');
        foreach ($concernDispositions as $concernId => $disposition) {
            $concern = $repairOrder->concerns->firstWhere('id', (int) $concernId);
            if ($concern === null || $concern->disposition?->value !== (string) $disposition) {
                return false;
            }
        }

        return $concernDispositions !== [];
    }

    public function customerMayReviewEstimate(RepairOrder $repairOrder): bool
    {
        if ($this->canCustomerAuthorize($repairOrder)) {
            return true;
        }

        return $this->snapshots->authorizedConcernIds($repairOrder) !== []
            || $this->currentRevision($repairOrder) instanceof EstimatePresentationRevision;
    }

    public function customerMayReceiveEstimatePdf(RepairOrder $repairOrder): bool
    {
        $revision = $this->currentRevision($repairOrder);

        return $revision instanceof EstimatePresentationRevision && filled($revision->pdf_path);
    }

    public function customerEstimateIsReady(RepairOrder $repairOrder): bool
    {
        try {
            app(\App\Ark\Operations\RepairOrders\BillableWorkReadiness::class)
                ->assertRepairOrderReadyForCustomerEstimate($repairOrder);

            return true;
        } catch (\Illuminate\Validation\ValidationException) {
            return false;
        }
    }

    public function reviewRequired(RepairOrder $repairOrder): bool
    {
        if ((bool) $repairOrder->presentation_review_required) {
            return true;
        }

        $repairOrder->loadMissing('concerns');
        $hasRecommended = $repairOrder->concerns->contains(
            fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Recommended,
        );

        return $hasRecommended && $this->currentRevision($repairOrder) === null;
    }

    public function reviewExplanation(RepairOrder $repairOrder): ?string
    {
        if (! $this->reviewRequired($repairOrder)) {
            return null;
        }

        if ($repairOrder->presentation_review_reason === 'ambiguous_historical_recommended') {
            return 'Customer visibility needs review. Existing send, view, token, or hub records cannot prove the commercial revision previously shown. Recommended work stays hidden until you present the selected scope.';
        }

        return 'Recommended work is not yet presented to the customer. Review the eligible scope and present it before sharing a customer link.';
    }

    /**
     * @return list<int>
     */
    public function presentedLineIds(RepairOrder $repairOrder): array
    {
        return $this->currentRevision($repairOrder)?->lineIds() ?? [];
    }

    public function presentedAuthorizedAmountCents(EstimatePresentationRevision $revision, array $approvedConcernIds): int
    {
        $snapshot = is_array($revision->snapshot_json) ? $revision->snapshot_json : [];
        $total = 0;

        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern)) {
                continue;
            }
            if (! in_array((int) ($concern['id'] ?? 0), $approvedConcernIds, true)) {
                continue;
            }
            $concernTotal = (int) ($concern['total_cents'] ?? $concern['subtotal_cents'] ?? 0);
            if ($concernTotal === 0) {
                $lines = is_array($concern['lines'] ?? null) ? $concern['lines'] : [];
                foreach ($concern['work_groups'] ?? [] as $group) {
                    if (is_array($group) && is_array($group['lines'] ?? null)) {
                        $lines = [...$lines, ...$group['lines']];
                    }
                }
                foreach ($lines as $line) {
                    if (! is_array($line) || ($line['type'] ?? '') === 'note') {
                        continue;
                    }
                    $concernTotal += (int) ($line['total_cents'] ?? $line['subtotal_cents'] ?? 0);
                }
            }
            $total += $concernTotal;
        }

        $presentedIds = $revision->concernIds();
        $allPresentedApproved = $approvedConcernIds !== []
            && count(array_diff($presentedIds, $approvedConcernIds)) === 0
            && count(array_diff($approvedConcernIds, $presentedIds)) === 0;

        if ($allPresentedApproved) {
            $documentTotal = (int) data_get($snapshot, 'totals.total_cents', 0);
            if ($documentTotal > 0) {
                return $documentTotal;
            }
        }

        if ($approvedConcernIds === []) {
            return 0;
        }

        return $total;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function fingerprint(array $snapshot): string
    {
        return $this->fingerprint->hash($snapshot);
    }

    /**
     * @return list<int>
     */
    public function presentableConcernIds(RepairOrder $repairOrder, ?EstimatePresentationRevision $current = null): array
    {
        return $this->snapshots->presentableConcernIds($repairOrder, $current);
    }
}
