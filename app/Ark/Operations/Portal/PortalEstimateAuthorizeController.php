<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Approvals\ApprovalSource;
use App\Ark\Operations\Approvals\ApprovalType;
use App\Ark\Operations\Approvals\RecordCustomerAuthorizationAction;
use App\Ark\Operations\Communications\CommunicationEventRecorder;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\OperationalCommunicationType;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RepairOrderDefaultDepositCalculator;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Support\Facades\DB;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use Brick\Money\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PortalEstimateAuthorizeController
{
    public function __invoke(
        Request $request,
        string $token,
        ResolveEstimateAccessTokenAction $resolve,
        PortalEstimateAuthorization $authorization,
        RecordCustomerAuthorizationAction $recordAuthorization,
        EstimateTotalsCalculator $totalsCalculator,
        RepairOrderDefaultDepositCalculator $defaultDepositCalculator,
        CommunicationEventRecorder $communicationEvents,
        BillableWorkReadiness $billableWorkReadiness,
        CustomerEstimatePresentation $presentation,
    ): RedirectResponse {
        $accessToken = $resolve->execute($token, touchViewed: false);

        abort_unless($accessToken !== null, 404);

        $repairOrder = $accessToken->repairOrder()
            ->with(['customer', 'concerns', 'lines'])
            ->firstOrFail();

        // Re-check live worksheet readiness — token creation alone is insufficient.
        try {
            $billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('portal.estimates.show', ['token' => $token])
                ->withErrors([
                    'authorization' => $e->errors()['estimate'][0]
                        ?? 'This estimate has incomplete pricing and cannot be authorized yet.',
                ]);
        }

        $signatureRequired = ShopSettings::current()->portalSignatureRequired();

        $identity = $request->validate([
            'confirmed_name' => ['required', 'string', 'max:255'],
            'presentation_revision_id' => ['required', 'integer'],
            'presentation_fingerprint' => ['required', 'string', 'size:64'],
            'concern_dispositions' => ['sometimes', 'array'],
            'concern_dispositions.*' => ['required', Rule::enum(RepairOrderConcernDisposition::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $replayDispositions = collect($identity['concern_dispositions'] ?? [])
            ->mapWithKeys(fn (string $disposition, string|int $concernId): array => [(int) $concernId => $disposition])
            ->all();

        if (! $accessToken->fresh()?->isUsable()) {
            abort(404);
        }

        if ($presentation->isIdempotentAuthorizationReplay(
            $repairOrder,
            $identity['presentation_revision_id'],
            $identity['presentation_fingerprint'],
            $replayDispositions,
        )) {
            $approval = $repairOrder->approvalEvents()->latest('id')->first();
            if ($approval !== null) {
                return redirect()
                    ->route('portal.estimates.show', ['token' => $token])
                    ->with('portal_authorization', [
                        'approval_id' => $approval->id,
                        'approved_amount_cents' => $approval->approved_amount_cents,
                        'approved_amount' => Money::ofMinor($approval->approved_amount_cents, 'USD')->formatTo('en_US'),
                        'deposit_amount_cents' => 0,
                        'deposit_amount' => Money::ofMinor(0, 'USD')->formatTo('en_US'),
                        'approved_by' => $approval->approved_by,
                        'approved_at_label' => ShopDisplayTimezone::format($approval->approved_at, 'M j, Y \a\t g:i A'),
                        'source' => $approval->source->value,
                    ]);
            }
        }

        if (! $presentation->canCustomerAuthorize($repairOrder)) {
            return redirect()
                ->route('portal.estimates.show', ['token' => $token])
                ->withErrors(['authorization' => 'This estimate is no longer waiting for your approval.']);
        }

        $data = $request->validate([
            'confirmed_name' => ['required', 'string', 'max:255'],
            'presentation_revision_id' => ['required', 'integer'],
            'presentation_fingerprint' => ['required', 'string', 'size:64'],
            'concern_dispositions' => ['required', 'array'],
            'concern_dispositions.*' => ['required', Rule::enum(RepairOrderConcernDisposition::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...($signatureRequired ? [
                'signature_data' => ['required', 'string', 'max:500000'],
                'authorization_acknowledged' => ['accepted'],
            ] : []),
        ]);

        if (! $presentation->submittedRevisionMatches(
            $repairOrder,
            $data['presentation_revision_id'],
            $data['presentation_fingerprint'],
        )) {
            return redirect()
                ->route('portal.estimates.show', ['token' => $token])
                ->withErrors(['authorization' => 'This estimate changed after it was presented. Review the current presented revision before authorizing.']);
        }

        $pendingConcerns = $presentation->pendingPresentedConcerns($repairOrder);
        $pendingIds = $pendingConcerns->pluck('id')->all();
        $revision = $presentation->currentRevision($repairOrder);
        abort_unless($revision !== null, 409);

        $submittedIds = collect($data['concern_dispositions'] ?? [])
            ->mapWithKeys(fn (string $disposition, string|int $concernId): array => [(int) $concernId => $disposition]);

        foreach ($submittedIds->keys() as $concernId) {
            if (! in_array((int) $concernId, $pendingIds, true) || ! in_array((int) $concernId, $revision->concernIds(), true)) {
                return redirect()
                    ->route('portal.estimates.show', ['token' => $token])
                    ->withErrors(['authorization' => 'Authorization included work that was not in the presented revision.']);
            }
        }

        $concernDispositions = $submittedIds->all();

        if (count($concernDispositions) !== count($pendingIds)) {
            return back()
                ->withErrors(['concern_dispositions' => 'Choose Approve, Defer, or Decline for each repair.'])
                ->withInput();
        }

        foreach ($concernDispositions as $disposition) {
            if (! in_array($disposition, [
                RepairOrderConcernDisposition::Approved->value,
                RepairOrderConcernDisposition::Deferred->value,
                RepairOrderConcernDisposition::Declined->value,
            ], true)) {
                return back()
                    ->withErrors(['concern_dispositions' => 'Each repair must be approved, deferred, or declined.'])
                    ->withInput();
            }
        }

        $approvedCount = collect($concernDispositions)
            ->filter(fn (string $disposition): bool => $disposition === RepairOrderConcernDisposition::Approved->value)
            ->count();

        $deferredCount = collect($concernDispositions)
            ->filter(fn (string $disposition): bool => $disposition === RepairOrderConcernDisposition::Deferred->value)
            ->count();

        $declinedCount = collect($concernDispositions)
            ->filter(fn (string $disposition): bool => $disposition === RepairOrderConcernDisposition::Declined->value)
            ->count();

        $approvalType = match (true) {
            $approvedCount === 0 => ApprovalType::Partial,
            $approvedCount === count($pendingIds) => ApprovalType::Repair,
            default => ApprovalType::Partial,
        };

        $approvedConcernIds = collect($concernDispositions)
            ->filter(fn (string $disposition): bool => $disposition === RepairOrderConcernDisposition::Approved->value)
            ->keys()
            ->map(fn (int|string $id): int => (int) $id)
            ->values()
            ->all();

        $presentedAmountCents = $presentation->presentedAuthorizedAmountCents($revision, $approvedConcernIds);
        $accessTokenId = $accessToken->id;

        $approval = DB::transaction(function () use (
            $repairOrder,
            $presentation,
            $data,
            $recordAuthorization,
            $approvalType,
            $presentedAmountCents,
            $concernDispositions,
            $revision,
            $accessTokenId,
            $billableWorkReadiness,
        ) {
            $locked = RepairOrder::query()->whereKey($repairOrder->id)->lockForUpdate()->firstOrFail();
            $lockedToken = EstimateAccessToken::query()->whereKey($accessTokenId)->lockForUpdate()->first();
            if ($lockedToken === null || ! $lockedToken->isUsable()) {
                return 'revoked';
            }

            $locked->load([
                'concerns' => fn ($query) => $query->lockForUpdate(),
                'concerns.lines' => fn ($query) => $query->lockForUpdate(),
                'lines' => fn ($query) => $query->lockForUpdate(),
            ]);
            $presentation->forgetCurrentRevision($locked);

            if ($locked->isTerminal()) {
                return null;
            }

            try {
                $billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($locked);
            } catch (\Illuminate\Validation\ValidationException) {
                return null;
            }

            if (! $presentation->submittedRevisionMatches(
                $locked,
                $data['presentation_revision_id'],
                $data['presentation_fingerprint'],
            )) {
                return null;
            }

            if ($presentation->isIdempotentAuthorizationReplay(
                $locked,
                $data['presentation_revision_id'],
                $data['presentation_fingerprint'],
                $concernDispositions,
            )) {
                return $locked->approvalEvents()->latest('id')->first();
            }

            $current = $presentation->currentRevision($locked);
            if ($current === null) {
                return null;
            }

            $pendingIds = $presentation->pendingPresentedConcerns($locked)
                ->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->sort()
                ->values()
                ->all();
            $submittedIds = collect($concernDispositions)
                ->keys()
                ->map(fn (int|string $id): int => (int) $id)
                ->sort()
                ->values()
                ->all();

            if ($pendingIds === [] || $submittedIds !== $pendingIds) {
                return null;
            }

            $approvedConcernIds = collect($concernDispositions)
                ->filter(fn (string $disposition): bool => $disposition === RepairOrderConcernDisposition::Approved->value)
                ->keys()
                ->map(fn (int|string $id): int => (int) $id)
                ->values()
                ->all();
            $presentedAmountCents = $presentation->presentedAuthorizedAmountCents($current, $approvedConcernIds);
            $approvedCount = count($approvedConcernIds);
            $approvalType = $approvedCount === count($pendingIds) && $approvedCount > 0
                ? ApprovalType::Repair
                : ApprovalType::Partial;

            $authorizedSnapshot = is_array($current->snapshot_json) ? $current->snapshot_json : [];
            $authorizedSnapshot['authorization_request'] = [
                'concern_dispositions' => $concernDispositions,
            ];

            return $recordAuthorization->execute(
                repairOrder: $locked,
                approvalType: $approvalType,
                source: ApprovalSource::Portal,
                approvedBy: trim($data['confirmed_name']),
                approvedAmountCents: $presentedAmountCents,
                notes: filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                concernDispositions: $concernDispositions,
                signatureDataUrl: filled($data['signature_data'] ?? null) ? trim($data['signature_data']) : null,
                presentationRevisionId: $current->id,
                presentationFingerprint: $current->fingerprint,
                authorizedSnapshot: $authorizedSnapshot,
            );
        });

        if ($approval === 'revoked') {
            abort(404);
        }

        if ($approval === null) {
            return redirect()
                ->route('portal.estimates.show', ['token' => $token])
                ->withErrors(['authorization' => 'This estimate changed after it was presented. Review the current presented revision before authorizing.']);
        }

        $totalsCalculator->recalculateRepairOrder($repairOrder->fresh());

        $approvedAmountCents = $approval->approved_amount_cents;
        $depositAmountCents = $defaultDepositCalculator->portalDepositCents(
            $repairOrder->fresh(),
            $approvedAmountCents,
        );

        $communicationEvents->record(
            $repairOrder->fresh(),
            OperationalCommunicationType::ApprovalFollowUp,
            OperationalCommunicationChannel::Website,
            OperationalCommunicationDirection::Inbound,
            sprintf(
                'Customer responded via portal (%d approved, %d deferred, %d declined).',
                $approvedCount,
                $deferredCount,
                $declinedCount,
            ),
        );

        return redirect()
            ->route('portal.estimates.show', ['token' => $token])
            ->with('portal_authorization', [
                'approval_id' => $approval->id,
                'approved_amount_cents' => $approvedAmountCents,
                'approved_amount' => Money::ofMinor($approvedAmountCents, 'USD')->formatTo('en_US'),
                'deposit_amount_cents' => $depositAmountCents,
                'deposit_amount' => Money::ofMinor($depositAmountCents, 'USD')->formatTo('en_US'),
                'approved_by' => $approval->approved_by,
                'approved_at_label' => ShopDisplayTimezone::format($approval->approved_at, 'M j, Y \a\t g:i A'),
                'source' => $approval->source->value,
            ]);
    }
}
