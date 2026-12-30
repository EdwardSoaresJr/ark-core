<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\RepairOrders\RecordsRepairOrderEstimateMutation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderLifecycleController
{
    use RecordsRepairOrderEstimateMutation;

    public const FINAL_PDF_FAILED = 'The final estimate PDF could not be generated. Open the estimate PDF from Print to try again. Check Chromium runtime support.';

    public function __invoke(Request $request, RepairOrder $repairOrder, RepairOrderLifecycleTransition $lifecycle, RepairOrderConcurrency $concurrency, EstimateDocumentService $documents): RedirectResponse
    {
        $concurrency->guard($request, $repairOrder);

        $requestedStatus = (string) $request->input('status');

        if ($requestedStatus === '') {
            return redirect()
                ->back()
                ->withErrors(['lifecycle' => 'Choose a lifecycle move before updating this repair order.']);
        }

        $closeVariantKey = null;

        if (str_contains($requestedStatus, ':')) {
            [$requestedStatus, $closeVariantKey] = explode(':', $requestedStatus, 2);
        }

        $toStatusSlug = RepairOrderWorkflowStatus::normalizeSlug($requestedStatus);

        $operationalCloseoutReason = trim((string) $request->input('operational_closeout_reason', ''));
        $operationalCloseoutFingerprint = trim((string) $request->input('operational_closeout_fingerprint', ''));
        $operationalCloseoutReason = $operationalCloseoutReason === '' ? null : $operationalCloseoutReason;
        $operationalCloseoutFingerprint = $operationalCloseoutFingerprint === '' ? null : $operationalCloseoutFingerprint;

        if (($reason = $lifecycle->blockingReason(
            $repairOrder,
            $toStatusSlug,
            $request->user(),
            $closeVariantKey,
            operationalCloseoutReason: $operationalCloseoutReason,
            operationalCloseoutFingerprint: $operationalCloseoutFingerprint,
        )) !== null) {
            $challenge = $lifecycle->operationalCloseoutChallenge(
                $repairOrder,
                $toStatusSlug,
                $closeVariantKey,
                $operationalCloseoutReason,
                $operationalCloseoutFingerprint,
            );

            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['lifecycle' => $reason])
                ->with('operational_closeout_challenge', $challenge);
        }

        $lostReason = null;
        $lostReasonNote = null;

        if ($toStatusSlug === RepairOrderStatus::Closed->value && $closeVariantKey === 'lost') {
            $validated = $request->validate([
                'lost_reason_key' => ['required', Rule::enum(RepairOrderLostReason::class)],
                'lost_reason_note' => ['nullable', 'string', 'max:500'],
            ], [
                'lost_reason_key.required' => 'Choose why this repair order closed lost before continuing.',
            ]);

            $lostReason = RepairOrderLostReason::from($validated['lost_reason_key']);
            $lostReasonNote = isset($validated['lost_reason_note']) ? trim((string) $validated['lost_reason_note']) : null;

            if ($lostReason->requiresNote() && ($lostReasonNote === null || $lostReasonNote === '')) {
                return redirect()
                    ->back()
                    ->withErrors(['lifecycle' => 'Add a short note when the lost reason is Other.']);
            }
        }

        $reviewRequestSent = null;
        $reviewNotRequestedReason = null;

        // Paid close no longer requires advisor bookkeeping ("did we ask?").
        // Review requests are a separate send action when the advisor chooses to send.

        $lifecycle->move(
            $repairOrder,
            $toStatusSlug,
            $request->user(),
            $closeVariantKey,
            $lostReason,
            $lostReasonNote,
            $reviewRequestSent,
            $reviewNotRequestedReason,
            $operationalCloseoutReason,
            $operationalCloseoutFingerprint,
        );

        $this->recordRepairOrderEstimateMutation($repairOrder, $request->user());

        $repairOrder = $repairOrder->fresh();

        $jobConcern = $this->jobReturnConcern($request, $repairOrder);

        if ($toStatusSlug === RepairOrderStatus::ReadyPickup->value) {
            $hasInvoice = app(BalanceDueCalculator::class)->issuedInvoice($repairOrder) !== null;
            $finalizingLabel = $repairOrder->statusDisplayLabel();
            $readyMessage = $hasInvoice
                ? 'RO moved to '.$finalizingLabel.'. Final invoice issued.'
                : 'RO moved to '.$finalizingLabel.'. Review Financial to issue the final invoice.';

            if ($jobConcern !== null) {
                return redirect()
                    ->route('operations.repair-orders.jobs.show', [$repairOrder, $jobConcern])
                    ->with('status', $readyMessage);
            }

            return redirect()
                ->to(route('operations.repair-orders.show', $repairOrder).'#financial-rail')
                ->with('status', $readyMessage);
        }

        $finalPdfWarning = $repairOrder->isTerminal() && $documents->hasFailedPdfForRepairOrder($repairOrder)
            ? ' '.self::FINAL_PDF_FAILED
            : '';

        if ($toStatusSlug === RepairOrderStatus::Closed->value) {
            $closedMessage = 'RO closed as '.$repairOrder->statusDisplayLabel().'.'.$finalPdfWarning;

            if ($jobConcern !== null) {
                return redirect()
                    ->route('operations.repair-orders.jobs.show', [$repairOrder, $jobConcern])
                    ->with('status', $closedMessage);
            }

            return redirect()
                ->back()
                ->with('status', $closedMessage);
        }

        if ($jobConcern !== null) {
            return redirect()
                ->route('operations.repair-orders.jobs.show', [$repairOrder, $jobConcern])
                ->with('status', 'RO moved to '.$repairOrder->statusDisplayLabel().'.'.$finalPdfWarning);
        }

        return redirect()
            ->back()
            ->with('status', 'RO moved to '.$repairOrder->statusDisplayLabel().'.'.$finalPdfWarning);
    }

    private function jobReturnConcern(Request $request, RepairOrder $repairOrder): ?RepairOrderConcern
    {
        if ($request->input('return_to') !== 'job' || ! $request->filled('concern_id')) {
            return null;
        }

        return RepairOrderConcern::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereKey($request->integer('concern_id'))
            ->first();
    }
}
