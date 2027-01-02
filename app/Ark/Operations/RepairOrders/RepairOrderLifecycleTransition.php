<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\Financial\GenerateInvoiceSnapshotAction;
use App\Ark\Operations\Financial\RepairOrderCloseoutAuthority;
use App\Ark\Operations\RepairOrders\Status\RepairOrderStatusCatalog;
use App\Ark\Operations\Staff\SoloShopOperations;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RepairOrderLifecycleTransition
{
    public function __construct(
        private readonly EstimateDocumentService $documents,
        private readonly OperationalEventRecorder $events,
        private readonly RepairOrderCloseoutAuthority $closeout,
        private readonly SoloShopOperations $soloShop,
        private readonly RepairOrderStatusCatalog $statusCatalog,
        private readonly WorkCompletionAuthorization $workAuthorization,
        private readonly RepairOrderOperationalCloseoutAcknowledgment $operationalCloseout,
        private readonly RepairOrderOperationalOutstandingWork $operationalOutstanding,
    ) {}

    public function blockingReason(
        RepairOrder $repairOrder,
        RepairOrderStatus|RepairOrderWorkflowStatus|string $toStatus,
        ?User $actor = null,
        ?string $closeVariantKey = null,
        ?RepairOrderLifecycleSelectCache $selectCache = null,
        ?string $operationalCloseoutReason = null,
        ?string $operationalCloseoutFingerprint = null,
        bool $includeOperationalCloseout = true,
    ): ?string {
        $toStatusSlug = RepairOrderWorkflowStatus::from($toStatus)->value;
        $roleNames = $selectCache?->actorRoleNames();

        if (! $this->statusCatalog->canTransitionSlug($repairOrder->status->value, $toStatusSlug, $actor, $closeVariantKey, $roleNames)) {
            return 'That lifecycle move is not available from the current repair order state.';
        }

        $lacksEstimateLines = $selectCache !== null
            ? $selectCache->lacksEstimateLines()
            : $this->lacksEstimateLines($repairOrder);

        if (
            $this->requiresEstimateLines($toStatusSlug)
            && $lacksEstimateLines
            && ! (
                $toStatusSlug === RepairOrderStatus::Closed->value
                && $this->statusCatalog->closeVariantBypassesRules($closeVariantKey)
            )
        ) {
            return 'Add estimate lines before moving this repair order forward.';
        }

        if ($this->statusCatalog->isTerminalSlug($toStatusSlug)) {
            try {
                app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class)->assertNoOpenCollection($repairOrder);
            } catch (\RuntimeException $exception) {
                return $exception->getMessage();
            }
        }

        if ($toStatusSlug === RepairOrderStatus::Closed->value) {
            if ($closeVariantKey === null && $this->statusCatalog->requiresCloseVariant($toStatusSlug)) {
                return 'Choose how this repair order closed - Paid or Lost - before continuing.';
            }

            if ($selectCache !== null && ! $this->statusCatalog->closeVariantBypassesRules($closeVariantKey)) {
                $closeReason = $selectCache->standardCloseBlockingReason($closeVariantKey);
            } else {
                $closeReason = $this->closeout->blockingReason($repairOrder, $closeVariantKey);
            }

            if ($closeReason !== null) {
                return $closeReason;
            }

            // Paid and on-account close still enforce unauthorized-work hard blocks, then documented
            // operational unfinished-work acknowledgment (not a hard completion gate).
            if ($closeVariantKey === 'paid' || $closeVariantKey === 'on_account') {
                $authorizationReason = $this->workAuthorization->lifecycleBlockedReason($repairOrder, $toStatusSlug);

                if ($authorizationReason !== null) {
                    return $authorizationReason;
                }

                $currentStatus = $this->statusCatalog->definitionForSlug($repairOrder->status->value);
                if ($currentStatus?->requires_mileage_out && $repairOrder->mileage_out === null) {
                    return 'Enter mileage out before moving to '.$this->statusCatalog->labelForSlug($toStatusSlug).'.';
                }

                if (! $includeOperationalCloseout) {
                    return null;
                }

                return $this->operationalCloseoutBlockingReason(
                    $repairOrder,
                    $toStatusSlug,
                    $closeVariantKey,
                    $operationalCloseoutReason,
                    $operationalCloseoutFingerprint,
                );
            }

            return null;
        }

        $requiresTechnicianAssignment = $selectCache !== null
            ? $selectCache->requiresTechnicianAssignment()
            : $this->soloShop->requiresTechnicianAssignment();

        // RO assigned_technician_id is transitional - Repair Action owners are the
        // production ownership authority. Either satisfies the In Progress gate.
        if (
            $toStatusSlug === RepairOrderStatus::InProgress->value
            && $requiresTechnicianAssignment
            && $repairOrder->assigned_technician_id === null
            && ! $repairOrder->hasRepairActionOwner()
        ) {
            return 'Assign a technician first.';
        }

        $hasUnresolvedApprovedParts = $selectCache !== null
            ? $selectCache->hasUnresolvedApprovedParts()
            : $repairOrder->hasUnresolvedApprovedParts();

        // Parts pressure only blocks Ready for Work, and only for Approved scopes.
        // Draft / Recommended / Deferred parts must never block In Progress.
        if (
            $toStatusSlug === RepairOrderStatus::ReadyForWork->value
            && $hasUnresolvedApprovedParts
        ) {
            $detail = $selectCache !== null
                ? $selectCache->partsBlockerSummary()
                : $repairOrder->partsBlockerSummary();

            return $detail !== null
                ? "Approved parts are not ready yet ({$detail}). Receive or install parts before moving to {$this->statusCatalog->labelForSlug($toStatusSlug)}, or set status to Waiting Parts."
                : 'Approved parts are not ready yet. Receive or install parts before moving forward, or set status to Waiting Parts.';
        }

        $authorizationReason = $this->workAuthorization->lifecycleBlockedReason($repairOrder, $toStatusSlug);

        if ($authorizationReason !== null) {
            return $authorizationReason;
        }

        $mileageReason = $this->mileageBlockingReason($repairOrder, $toStatusSlug);

        if ($mileageReason !== null) {
            return $mileageReason;
        }

        if (! $includeOperationalCloseout) {
            return null;
        }

        return $this->operationalCloseoutBlockingReason(
            $repairOrder,
            $toStatusSlug,
            $closeVariantKey,
            $operationalCloseoutReason,
            $operationalCloseoutFingerprint,
        );
    }

    /**
     * @return array{
     *     required: bool,
     *     fingerprint: string,
     *     items: list<array{key: string, kind: string, title: string, detail: string}>,
     *     message: string|null,
     *     reason?: string
     * }|null
     */
    public function operationalCloseoutChallenge(
        RepairOrder $repairOrder,
        RepairOrderStatus|RepairOrderWorkflowStatus|string $toStatus,
        ?string $closeVariantKey = null,
        ?string $operationalCloseoutReason = null,
        ?string $operationalCloseoutFingerprint = null,
    ): ?array {
        $toStatusSlug = RepairOrderWorkflowStatus::from($toStatus)->value;

        return $this->operationalCloseout->challenge(
            $repairOrder,
            $toStatusSlug,
            $closeVariantKey,
            $operationalCloseoutReason,
            $operationalCloseoutFingerprint,
        );
    }

    private function operationalCloseoutBlockingReason(
        RepairOrder $repairOrder,
        string $toStatusSlug,
        ?string $closeVariantKey,
        ?string $operationalCloseoutReason,
        ?string $operationalCloseoutFingerprint,
    ): ?string {
        $challenge = $this->operationalCloseout->challenge(
            $repairOrder,
            $toStatusSlug,
            $closeVariantKey,
            $operationalCloseoutReason,
            $operationalCloseoutFingerprint,
        );

        if ($challenge === null) {
            return null;
        }

        if (($challenge['required'] ?? false) === true) {
            return $challenge['message'] ?? RepairOrderOperationalCloseoutAcknowledgment::MISSING_REASON;
        }

        return null;
    }

    private function mileageBlockingReason(RepairOrder $repairOrder, string $toStatusSlug): ?string
    {
        $definition = $this->statusCatalog->definitionForSlug($toStatusSlug);

        if ($definition === null) {
            return null;
        }

        $needsIn = $definition->requires_mileage_in && $repairOrder->mileage_in === null;
        $needsOut = $definition->requires_mileage_out && $repairOrder->mileage_out === null;

        if (! $needsIn && ! $needsOut) {
            return null;
        }

        $missing = match (true) {
            $needsIn && $needsOut => 'mileage in and mileage out',
            $needsIn => 'mileage in',
            default => 'mileage out',
        };

        return 'Enter '.$missing.' before moving to '.$this->statusCatalog->labelForSlug($toStatusSlug).'.';
    }

    public function move(
        RepairOrder $repairOrder,
        RepairOrderStatus|RepairOrderWorkflowStatus|string $toStatus,
        ?User $actor = null,
        ?string $closeVariantKey = null,
        ?RepairOrderLostReason $lostReason = null,
        ?string $lostReasonNote = null,
        ?bool $reviewRequestSent = null,
        ?string $reviewNotRequestedReason = null,
        ?string $operationalCloseoutReason = null,
        ?string $operationalCloseoutFingerprint = null,
    ): RepairOrder {
        $repairOrder->ensureOpenForEditing();

        $toStatusSlug = RepairOrderWorkflowStatus::from($toStatus)->value;
        $fromStatus = $repairOrder->status->value;

        abort_if(
            ($reason = $this->blockingReason(
                $repairOrder,
                $toStatusSlug,
                $actor,
                $closeVariantKey,
                operationalCloseoutReason: $operationalCloseoutReason,
                operationalCloseoutFingerprint: $operationalCloseoutFingerprint,
            )) !== null,
            422,
            $reason,
        );

        $operationalChallenge = $this->operationalCloseout->challenge(
            $repairOrder,
            $toStatusSlug,
            $closeVariantKey,
            $operationalCloseoutReason,
            $operationalCloseoutFingerprint,
        );

        $operationalDates = app(RepairOrderOperationalDates::class);

        $attributes = ['status' => $toStatusSlug];

        if ($toStatusSlug === RepairOrderStatus::Closed->value) {
            $attributes['close_variant_key'] = $closeVariantKey;

            if ($closeVariantKey === 'lost') {
                $attributes['lost_reason_key'] = $lostReason?->value;
                $attributes['lost_reason_note'] = $lostReasonNote;
                $attributes['lost_reason_recorded_at'] = now();
                $attributes['lost_reason_recorded_by'] = $actor?->id;
            }

            if ($closeVariantKey === 'paid' && $reviewRequestSent !== null) {
                $attributes['review_request_sent'] = $reviewRequestSent;
                $attributes['review_not_requested_reason'] = $reviewRequestSent ? null : $reviewNotRequestedReason;
                $attributes['review_request_recorded_at'] = now();
                $attributes['review_request_recorded_by'] = $actor?->id;
            }
        }

        $applyMove = function () use ($repairOrder, $attributes, $toStatusSlug, $fromStatus, $actor, $closeVariantKey, $lostReason, $reviewRequestSent, $operationalDates, $operationalChallenge): ?EstimateDocument {
            if (
                is_array($operationalChallenge)
                && ($operationalChallenge['required'] ?? true) === false
                && filled($operationalChallenge['reason'] ?? null)
            ) {
                $this->operationalCloseout->record(
                    $repairOrder,
                    $toStatusSlug,
                    $closeVariantKey,
                    (string) $operationalChallenge['reason'],
                    (string) $operationalChallenge['fingerprint'],
                    $operationalChallenge['items'] ?? [],
                    $actor,
                );
            }
            $repairOrder->update($attributes);

            if ($toStatusSlug === RepairOrderStatus::ReadyPickup->value || $this->statusCatalog->isTerminalSlug($toStatusSlug)) {
                $operationalDates->applyClose($repairOrder->fresh());
            }

            if ($toStatusSlug === RepairOrderStatus::ReadyPickup->value) {
                $this->issueFinalInvoiceIfEligible($repairOrder->fresh(), $actor);
            }

            $finalDocument = null;

            if ($this->statusCatalog->isTerminalSlug($toStatusSlug)) {
                $finalDocument = $this->documents->createOrRefresh($repairOrder->fresh(), $actor);
            } else {
                $this->documents->markDirtyForRepairOrder($repairOrder);
            }

            if ($toStatusSlug === RepairOrderStatus::Closed->value && $closeVariantKey === 'paid') {
                app(RepairOrderPosting::class)->postWhenReady($repairOrder->fresh(), $actor);
            }

            if ($toStatusSlug === RepairOrderStatus::Closed->value && $closeVariantKey === 'on_account') {
                // Must stay inside this transaction: a posting failure rolls back the close
                // so we never leave a closed RO with an unposted collectible invoice.
                $posted = app(\App\Ark\Operations\Financial\PostRepairOrderToReceivablesAction::class)
                    ->execute($repairOrder->fresh(), $actor);

                if ($posted->posted_to_receivables_at === null) {
                    throw new \RuntimeException('On-account close requires the invoice to be posted to Accounts Receivable.');
                }
            }

            $this->events->record(
                OperationalEventName::RepairOrderLifecycleChanged,
                $repairOrder,
                actor: $actor,
                payload: [
                    'from_status' => $fromStatus,
                    'to_status' => $toStatusSlug,
                    'close_variant_key' => $closeVariantKey,
                    'lost_reason_key' => $lostReason?->value,
                    'review_request_sent' => $reviewRequestSent,
                ],
            );

            return $finalDocument;
        };

        // Ready for Pickup issues the invoice, which renders its PDF, so only terminal
        // moves open a transaction here. The final PDF renders outside it, and a
        // rendering failure must not undo the close.
        $finalDocument = $this->statusCatalog->isTerminalSlug($toStatusSlug)
            ? DB::transaction($applyMove)
            : $applyMove();

        if ($finalDocument !== null) {
            $this->documents->generateFinalPdf($finalDocument);
        }

        if ($this->statusCatalog->isTerminalSlug($toStatusSlug)) {
            $this->documents->refreshFinalInvoicePdfAtClose($repairOrder->fresh());
        }

        return $repairOrder->refresh();
    }

    private function requiresEstimateLines(string $statusSlug): bool
    {
        return ! in_array($statusSlug, [
            RepairOrderStatus::Draft->value,
            RepairOrderStatus::Estimate->value,
        ], true);
    }

    private function lacksEstimateLines(RepairOrder $repairOrder): bool
    {
        if ($repairOrder->relationLoaded('lines')) {
            return $repairOrder->lines->isEmpty();
        }

        return $repairOrder->lines()->doesntExist();
    }

    private function issueFinalInvoiceIfEligible(RepairOrder $repairOrder, ?User $actor): void
    {
        try {
            app(GenerateInvoiceSnapshotAction::class)->execute($repairOrder, $actor);
        } catch (RuntimeException $exception) {
            Log::info('Final invoice was not auto-issued during ready pickup transition.', [
                'repair_order_id' => $repairOrder->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
