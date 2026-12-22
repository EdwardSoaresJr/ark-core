<?php

namespace App\Ark\Operations\Approvals;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\AdvanceRepairOrderAfterCustomerAuthorizationAction;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RecordApprovedWorkScopeAction;
use App\Ark\Operations\RepairOrders\RecordsRepairOrderEstimateMutation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RetreatRepairOrderAfterAuthorizationRevocationAction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RecordCustomerAuthorizationAction
{
    use RecordsRepairOrderEstimateMutation;

    public function __construct(
        private readonly EstimateTotalsCalculator $totalsCalculator,
        private readonly EstimateDocumentService $documents,
        private readonly AdvanceRepairOrderAfterCustomerAuthorizationAction $advanceLifecycle,
        private readonly RetreatRepairOrderAfterAuthorizationRevocationAction $retreatLifecycle,
        private readonly StorePortalApprovalSignatureAction $signatures,
        private readonly RecordApprovedWorkScopeAction $approvedWorkScope,
        private readonly BillableWorkReadiness $billableWorkReadiness,
    ) {}

    /**
     * @param  array<int, string>  $concernDispositions  concern_id => disposition value
     */
    public function execute(
        RepairOrder $repairOrder,
        ApprovalType $approvalType,
        ApprovalSource $source,
        string $approvedBy,
        ?int $approvedAmountCents,
        ?string $notes,
        array $concernDispositions,
        ?string $signatureDataUrl = null,
        ?User $actor = null,
        ?int $presentationRevisionId = null,
        ?string $presentationFingerprint = null,
        ?array $authorizedSnapshot = null,
    ): ApprovalEvent {
        $repairOrder->ensureOpenForEditing();
        $repairOrder->loadMissing(['concerns', 'customer']);

        $signaturePath = filled($signatureDataUrl)
            ? $this->signatures->storePending($signatureDataUrl)
            : null;

        return DB::transaction(function () use (
            $repairOrder,
            $approvalType,
            $source,
            $approvedBy,
            $approvedAmountCents,
            $notes,
            $concernDispositions,
            $signaturePath,
            $actor,
            $presentationRevisionId,
            $presentationFingerprint,
            $authorizedSnapshot,
        ): ApprovalEvent {
            $this->applyConcernDispositions($repairOrder, $concernDispositions);
            $this->recordApprovedScopes($repairOrder, $concernDispositions, $actor);

            $this->totalsCalculator->recalculateRepairOrder($repairOrder);
            $repairOrder->refresh()->load('concerns');

            $resolvedAmountCents = $this->resolveApprovedAmountCents(
                $repairOrder,
                $approvedAmountCents,
            );

            $approval = ApprovalEvent::query()->create([
                'visit_id' => $repairOrder->id,
                'estimate_snapshot_reference' => $presentationRevisionId !== null
                    ? 'presentation-revision-'.$presentationRevisionId
                    : $this->estimateSnapshotReference($repairOrder),
                'approval_type' => $approvalType,
                'approved_amount_cents' => $resolvedAmountCents,
                'source' => $source,
                'approved_by' => $approvedBy,
                'approved_at' => now(),
                'notes' => $notes,
                'signature_path' => $signaturePath,
                'presentation_revision_id' => $presentationRevisionId,
                'presentation_fingerprint' => $presentationFingerprint,
                'authorized_snapshot_json' => $authorizedSnapshot,
            ]);

            $this->documents->markDirtyForRepairOrder($repairOrder);

            $repairOrder->refresh()->load(['concerns', 'lines.concern']);

            $this->advanceLifecycle->execute($repairOrder, $approval, $actor);
            $this->retreatLifecycle->execute(
                $repairOrder->fresh(['concerns', 'lines.concern']),
                $actor,
                'no_approved_work_after_authorization',
            );

            $this->recordRepairOrderEstimateMutation($repairOrder, $actor);

            app(\App\Ark\Operations\Financial\RepairOrderDepositPolicy::class)
                ->freezeRequiredDepositSnapshot($repairOrder->fresh(['customer', 'lines.concern']) ?? $repairOrder);

            return $approval;
        });
    }

    /**
     * @param  array<int, string>  $concernDispositions
     */
    private function applyConcernDispositions(RepairOrder $repairOrder, array $concernDispositions): void
    {
        foreach ($concernDispositions as $concernId => $disposition) {
            $concern = $repairOrder->concerns->firstWhere('id', (int) $concernId);

            if (! $concern instanceof RepairOrderConcern) {
                continue;
            }

            $nextDisposition = RepairOrderConcernDisposition::tryFrom((string) $disposition);

            if (! $nextDisposition instanceof RepairOrderConcernDisposition) {
                continue;
            }

            if ($concern->disposition === $nextDisposition) {
                continue;
            }

            if ($nextDisposition === RepairOrderConcernDisposition::Approved) {
                $this->billableWorkReadiness->assertConcernReadyForAuthorization($concern);
            }

            $concern->update(['disposition' => $nextDisposition]);
        }
    }

    /**
     * @param  array<int, string>  $concernDispositions
     */
    private function recordApprovedScopes(RepairOrder $repairOrder, array $concernDispositions, ?User $actor): void
    {
        $repairOrder->unsetRelation('concerns');
        $repairOrder->load('concerns.lines');

        // Price once for the whole approval batch so shared shop-fee pools (percent/flat/
        // per-concern) are stamped identically onto every scope. Repricing inside each
        // scope write can see a partially written ApprovedWorkScope set and freeze wrong fees.
        $this->totalsCalculator->recalculateRepairOrder($repairOrder->fresh(['lines', 'concerns', 'customer']));
        $repairOrder->unsetRelation('concerns');
        $repairOrder->load('concerns.lines');

        foreach ($concernDispositions as $concernId => $disposition) {
            if ((string) $disposition !== RepairOrderConcernDisposition::Approved->value) {
                continue;
            }

            $concern = $repairOrder->concerns->firstWhere('id', (int) $concernId);

            if ($concern instanceof RepairOrderConcern && $concern->disposition === RepairOrderConcernDisposition::Approved) {
                $this->approvedWorkScope->execute($concern, $actor, recalculate: false);
            }
        }
    }

    /**
     * No amount given: the approved total after this recording, from the approved scopes it just
     * recorded, whatever the approval type (a diagnostic approval is still an approval of an amount).
     */
    private function resolveApprovedAmountCents(
        RepairOrder $repairOrder,
        ?int $approvedAmountCents,
    ): int {
        return $approvedAmountCents
            ?? $this->totalsCalculator->totalsForApprovedWork($repairOrder)->totalCents();
    }

    private function estimateSnapshotReference(RepairOrder $repairOrder): ?string
    {
        $document = EstimateDocument::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('document_type', 'estimate')
            ->latest('id')
            ->first();

        if (! $document) {
            return null;
        }

        return 'estimate-document-'.$document->id;
    }
}
