<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt;
use App\Ark\Operations\Payments\Capture\PaymentCaptureAttemptStatus;
use App\Ark\Operations\Payments\Capture\TerminalPaymentProgress;
use App\Ark\Operations\Payments\CardPresentCaptureProjection;
use App\Ark\Operations\Payments\PaymentGateway;
use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\RepairOrderCollectionReservation;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderPosting;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class RepairOrderFinancialPresenter
{
    public function __construct(
        private readonly BalanceDueCalculator $balanceDue,
        private readonly RepairOrderCloseoutAuthority $closeout,
        private readonly RepairOrderPosting $posting,
        private readonly EstimateTotalsCalculator $totalsCalculator,
        private readonly RepairOrderDefaultDepositCalculator $defaultDepositCalculator,
        private readonly RepairOrderDepositRecordingGuard $depositGuard,
        private readonly CardPresentCaptureProjection $cardCapture,
        private readonly RepairOrderCollectionReservation $reservation,
    ) {}

    /**
     * Two money axes (plus posted sales):
     * - Owe today - FinancialPositionProjection (operational / customer-facing position).
     * - Settlement - BalanceDueResult (issued-invoice paid state + pay/waive/close/post gates).
     * - Posted sales - repair_orders.posted_at (not a balance).
     *
     * Legacy balanceDue* keys alias settlement when an invoice is issued so payment forms
     * cannot silently collect against owe-today while gates use settlement.
     *
     * @return array<string, mixed>
     */
    public function for(
        RepairOrder $repairOrder,
        EstimateTotals $estimateTotals,
        ?RepairOrderBalanceProjection $balanceProjection = null,
    ): array {
        $repairOrder->loadMissing('customer');
        $balanceProjection ??= $this->balanceDue->projectForRepairOrder($repairOrder);
        $balance = $balanceProjection->balance;
        $invoice = $balanceProjection->invoice;
        $statusAllowsFinalInvoice = RepairOrderFinalInvoiceEligibility::statusAllows($repairOrder);
        $hasApprovedInvoiceableWork = $statusAllowsFinalInvoice
            && $this->totalsCalculator->hasApprovedInvoiceableWork($repairOrder);

        $workflowPosture = $this->workflowPosture($repairOrder, $balance);
        $ledgerEntries = $this->ledgerHistory($repairOrder);
        $defaultDeposit = $this->defaultDepositCalculator->forRepairOrder($repairOrder);
        $depositWorkspaceLines = $this->defaultDepositCalculator->workspaceLines($repairOrder);
        $closeoutBlockingReason = $this->closeout->blockingReason($repairOrder, balance: $balance, invoice: $invoice);
        $isPaid = $balance->isPaid();
        $postBlockingReason = $this->posting->blockingReason($repairOrder, balance: $balance, invoice: $invoice);
        $canPost = $postBlockingReason === null;

        $depositPolicy = app(RepairOrderDepositPolicy::class);
        $suggestedDepositCents = $depositPolicy->suggestedDepositCents($repairOrder);
        $requestedDepositCents = $depositPolicy->requiredDepositCents($repairOrder);
        $receivedDepositCents = $depositPolicy->collectedTowardDepositCents($repairOrder, $balance);
        $outstandingRequiredDepositCents = $depositPolicy->outstandingRequiredDepositCents($repairOrder, $balance);
        $approvedCollectibleCents = $this->depositGuard->remainingCollectableDepositCents($repairOrder, $balance);
        $recommendedTotalCents = $this->totalsCalculator->recommendedTotalsForRead($repairOrder)->totalCents();
        $collectedCents = max(0, $balance->unappliedDepositsCents + $balance->paymentsAppliedCents);
        $approvedWorkTotalCents = $this->totalsCalculator->approvedTotalsForRead($repairOrder)->totalCents();
        $remainingCollectibleBalanceCents = $approvedWorkTotalCents > 0
            ? $approvedCollectibleCents
            : max(0, $recommendedTotalCents - $collectedCents);

        $remainingSuggestedDepositCents = $this->depositGuard->remainingSuggestedDepositCents(
            $repairOrder,
            $balance,
        );
        $canRecordDeposit = $this->canRecordDeposit($repairOrder, $balance);
        $reservedCents = $this->reservation->reservedCents($repairOrder);
        $remainingCollectibleBalanceCents = max(0, $remainingCollectibleBalanceCents - $reservedCents);
        $depositAvailableCents = $canRecordDeposit
            ? max(0, $this->depositGuard->remainingAllowedDepositCents($repairOrder, $balance, $position = FinancialPositionProjection::for($repairOrder)) - $reservedCents)
            : 0;
        $paymentAvailableCents = $this->canRecordPayment($repairOrder, $balance)
            ? max(0, $balance->balanceDueCents - $reservedCents)
            : 0;
        // Satisfied is strictly "remaining computed and is zero" - reuse remaining; do not re-enter the guard.
        $suggestedDepositSatisfied = $remainingSuggestedDepositCents !== null
            && $remainingSuggestedDepositCents === 0;

        $captureAttempts = $this->paymentCaptureAttempts($repairOrder);
        $terminalWorkspaceHold = collect($captureAttempts)->contains(
            fn (array $attempt): bool => ($attempt['terminal']['blocks_form'] ?? false) === true,
        );
        $position = FinancialPositionProjection::for($repairOrder);
        $oweTodayCents = $position->customerOwesTodayCents;
        $settlementBalanceDueCents = $balance->balanceDueCents;
        $invoiceDriftCents = $balance->hasIssuedInvoice
            ? ($approvedWorkTotalCents - $balance->invoiceTotalCents)
            : 0;
        $invoiceNeedsRefresh = $balance->hasIssuedInvoice && $invoiceDriftCents !== 0;
        $invoiceRefreshBlockedBySettlement = $invoiceNeedsRefresh
            && (
                $balance->writeOffsCents > 0
                || $balance->refundsAppliedCents > 0
                || $balance->creditsAppliedCents > 0
                || $balance->creditDueToStoreCreditCents > 0
            );
        $canRefreshInvoice = $invoiceNeedsRefresh
            && ! $invoiceRefreshBlockedBySettlement
            && ! $repairOrder->isTerminal();
        $oweTodayDiffersFromSettlement = $balance->hasIssuedInvoice
            && $oweTodayCents !== $settlementBalanceDueCents;

        return [
            'workflowPosture' => $workflowPosture,
            'workflowLabel' => $this->workflowLabel($workflowPosture),
            'workflowHint' => $this->workflowHint($repairOrder, $balance, $workflowPosture),
            'hasIssuedInvoice' => $balance->hasIssuedInvoice,
            'invoice' => $invoice,
            'invoiceStatusLabel' => $balance->hasIssuedInvoice
                ? $balance->invoiceStatus->label()
                : 'Not issued',
            'estimateTotal' => $this->formatCents($estimateTotals->totalCents()),
            'invoiceTotal' => $balance->hasIssuedInvoice
                ? $this->formatCents($balance->invoiceTotalCents)
                : null,
            'depositsApplied' => $this->formatCents($balance->depositsAppliedCents),
            'paymentsApplied' => $this->formatCents($balance->paymentsAppliedCents),
            'refundsApplied' => $this->formatCents($balance->refundsAppliedCents),
            'creditsApplied' => $this->formatCents($balance->creditsAppliedCents),
            'adjustments' => $this->formatCents($balance->adjustmentsCents),
            'writeOffs' => $this->formatCents($balance->writeOffsCents),
            'writeOffsCents' => $balance->writeOffsCents,
            'collectedCents' => $balance->depositsAppliedCents + $balance->paymentsAppliedCents,
            'collected' => $this->formatCents($balance->depositsAppliedCents + $balance->paymentsAppliedCents),
            'wouldHaveCost' => $balance->hasIssuedInvoice
                ? $this->formatCents($balance->invoiceTotalCents)
                : null,
            'wouldHaveCostCents' => $balance->hasIssuedInvoice ? $balance->invoiceTotalCents : null,
            'waived' => $this->formatCents($balance->writeOffsCents),
            'waivedCents' => $balance->writeOffsCents,
            'collectionDisposition' => $this->collectionDisposition($repairOrder)->value,
            'collectionDispositionLabel' => $this->collectionDisposition($repairOrder)->label(),
            'collectionDispositionReason' => filled($repairOrder->collection_disposition_reason)
                ? (string) $repairOrder->collection_disposition_reason
                : null,
            'collectionWaiverLabel' => $this->collectionDisposition($repairOrder)->waiverCustomerLabel(),
            'excludesFromPostedSales' => $this->collectionDisposition($repairOrder)->excludesFromPostedSales(),
            // Owe today - FinancialPositionProjection
            'oweTodayCents' => $oweTodayCents,
            'oweToday' => $this->formatCents($oweTodayCents),
            'oweTodayDecimal' => $this->decimalCents($oweTodayCents),
            'oweTodayDiffersFromSettlement' => $oweTodayDiffersFromSettlement,
            // Settlement - BalanceDueResult (issued invoice contract)
            'settlementBalanceDueCents' => $settlementBalanceDueCents,
            'creditDueCents' => max(0, -$settlementBalanceDueCents) + max(0, (int) $balance->creditDueToStoreCreditCents),
            'creditDue' => $this->formatCents(max(0, -$settlementBalanceDueCents) + max(0, (int) $balance->creditDueToStoreCreditCents)),
            'settlementBalanceDue' => $balance->hasIssuedInvoice
                ? $this->formatCents($settlementBalanceDueCents)
                : null,
            'settlementBalanceDueDecimal' => $balance->hasIssuedInvoice
                ? $this->decimalCents($settlementBalanceDueCents)
                : null,
            'isPaid' => $isPaid,
            // Legacy aliases → settlement when invoice issued (payment / waive / strip)
            'balanceDue' => $balance->hasIssuedInvoice
                ? $this->formatCents($settlementBalanceDueCents)
                : null,
            'balanceDueCents' => $settlementBalanceDueCents,
            'balanceDueDecimal' => $balance->hasIssuedInvoice
                ? $this->decimalCents($settlementBalanceDueCents)
                : null,
            'unappliedDeposits' => $this->formatCents($balance->unappliedDepositsCents),
            'unappliedDepositsCents' => $balance->unappliedDepositsCents,
            'depositsAppliedCents' => $balance->depositsAppliedCents,
            'paymentsAppliedCents' => $balance->paymentsAppliedCents,
            'creditsAppliedCents' => $balance->creditsAppliedCents,
            'financialPosition' => $position->toArray(),
            'customerOwesTodayCents' => $oweTodayCents,
            'projectedBalance' => $position->projectedBalanceLabel(),
            'estimatedDueAtPickupCents' => ! $position->hasIssuedFinalInvoice()
                ? $oweTodayCents
                : null,
            'estimatedDueAtPickup' => ! $position->hasIssuedFinalInvoice() && $position->depositsCents > 0
                ? $position->projectedBalanceLabel()
                : null,
            'storeCreditBalance' => $this->formatCents((int) $repairOrder->customer->store_credit_balance_cents),
            'storeCreditBalanceCents' => (int) $repairOrder->customer->store_credit_balance_cents,
            'canGenerateInvoice' => $this->canGenerateInvoice($repairOrder, $balance, $hasApprovedInvoiceableWork),
            'invoiceBlockingReason' => $this->invoiceBlockingReason($repairOrder, $balance, $hasApprovedInvoiceableWork, $statusAllowsFinalInvoice),
            'canRecordDeposit' => $canRecordDeposit,
            'canRecordManualDeposit' => $depositAvailableCents > 0,
            'canRecordPayment' => $paymentAvailableCents > 0,
            'depositBlockingReason' => $this->depositBlockingReason($repairOrder, $balance, $canRecordDeposit, $position, $reservedCents, $depositAvailableCents),
            'paymentBlockingReason' => $this->paymentBlockingReason($repairOrder, $balance, $reservedCents, $paymentAvailableCents),
            'paymentWorkspaceMode' => $paymentAvailableCents > 0 ? 'invoice' : 'deposit',
            'paymentWorkspaceLabel' => $paymentAvailableCents > 0
                ? 'Pay invoice'
                : ($depositAvailableCents > 0
                    ? 'Collect deposit / advance'
                    : ($terminalWorkspaceHold ? 'Payment in progress' : '')),
            'canClose' => $closeoutBlockingReason === null,
            'closeoutBlockingReason' => $closeoutBlockingReason,
            'canPost' => $canPost,
            'isPosted' => $repairOrder->isPosted(),
            'postedAtLabel' => $repairOrder->posted_at?->timezone(config('app.display_timezone'))->format('M j, Y g:i A'),
            'postBlockingReason' => $postBlockingReason,
            'showFinancialRail' => $this->showFinancialRail($repairOrder, $balance),
            'financialRailReadOnly' => $repairOrder->isTerminal() && $balance->hasIssuedInvoice,
            'ledgerEntries' => $ledgerEntries,
            'hasStoreCreditIssuance' => $ledgerEntries->contains(
                fn (array $entry): bool => $entry['type'] === LedgerEntryType::StoreCreditIssuance->value,
            ),
            'paymentMethods' => [
                PaymentMethod::Cash,
                PaymentMethod::Card,
                PaymentMethod::Check,
            ],
            'square' => $this->cardCapture->publicConfig(),
            'canChargeWithSquare' => $paymentAvailableCents > 0 && (
                $this->cardCapture->terminalEnabled() || $this->cardCapture->keyedEnabled()
            ),
            'canChargeDepositWithSquare' => $depositAvailableCents > 0
                && (
                    $this->cardCapture->terminalEnabled() || $this->cardCapture->keyedEnabled()
                ),
            'canManageLedgerEntries' => $this->canManageLedgerEntries($repairOrder),
            'canRecordRefund' => $this->canRecordRefund($repairOrder, $balance),
            'canWaiveBalance' => $this->canWaiveBalance($repairOrder, $balance),
            'waiveDispositionOptions' => collect(RepairOrderCollectionDisposition::waiveOptions())
                ->map(fn (RepairOrderCollectionDisposition $case): array => [
                    'value' => $case->value,
                    'label' => $case->label(),
                ])
                ->values()
                ->all(),
            'canEmailInvoice' => $balance->hasIssuedInvoice,
            'invoiceNeedsRefresh' => $invoiceNeedsRefresh,
            'invoiceRefreshBlockedBySettlement' => $invoiceRefreshBlockedBySettlement,
            'canRefreshInvoice' => $canRefreshInvoice,
            'approvedWorkTotal' => $this->formatCents($approvedWorkTotalCents),
            'approvedWorkTotalCents' => $approvedWorkTotalCents,
            'invoiceDriftCents' => $invoiceDriftCents,
            'invoiceDrift' => $invoiceDriftCents !== 0 ? $this->formatCents(abs($invoiceDriftCents)) : null,
            'invoiceRevisionCount' => is_array($invoice?->snapshot_revisions_json)
                ? count($invoice->snapshot_revisions_json)
                : 0,
            'invoiceCustomerPresented' => $invoice?->wasPresentedToCustomer() ?? false,
            'invoiceCurrentRevision' => $invoice?->currentRevisionNumber(),
            'invoicePresentedAt' => $invoice?->customer_presented_at,
            'invoiceRevisions' => $invoice !== null ? $this->invoiceRevisions($invoice) : [],
            'invoiceOverpaidCents' => $balance->overpaidCents,
            'invoiceOverpaid' => $balance->hasOverpayment() ? $this->formatCents($balance->overpaidCents) : null,
            'defaultDepositEnabled' => $defaultDeposit->enabled,
            'suggestedDepositCents' => $defaultDeposit->totalCents,
            'suggestedDepositPartsCents' => $defaultDeposit->partsCents,
            'suggestedDepositDiagnosticsCents' => $defaultDeposit->diagnosticsCents,
            'suggestedDepositParts' => $defaultDeposit->partsCents > 0
                ? $this->formatCents($defaultDeposit->partsCents)
                : null,
            'suggestedDepositDiagnostics' => $defaultDeposit->diagnosticsCents > 0
                ? $this->formatCents($defaultDeposit->diagnosticsCents)
                : null,
            'suggestedDeposit' => $defaultDeposit->hasAmount()
                ? $this->formatCents($defaultDeposit->totalCents)
                : null,
            'suggestedDepositDecimal' => $defaultDeposit->enabled && $defaultDeposit->hasAmount()
                ? $this->decimalCents($defaultDeposit->totalCents)
                : null,
            'remainingSuggestedDepositCents' => $remainingSuggestedDepositCents,
            'remainingSuggestedDeposit' => $remainingSuggestedDepositCents !== null && $remainingSuggestedDepositCents > 0
                ? $this->formatCents($remainingSuggestedDepositCents)
                : null,
            'remainingSuggestedDepositDecimal' => $remainingSuggestedDepositCents !== null && $remainingSuggestedDepositCents > 0
                ? $this->decimalCents($remainingSuggestedDepositCents)
                : null,
            'remainingCollectableDepositCents' => $depositAvailableCents,
            'remainingCollectableDeposit' => $depositAvailableCents > 0
                ? $this->formatCents($depositAvailableCents)
                : null,
            'remainingCollectableDepositDecimal' => $depositAvailableCents > 0
                ? $this->decimalCents($depositAvailableCents)
                : null,
            'collectibleAvailableCents' => $paymentAvailableCents > 0 ? $paymentAvailableCents : $depositAvailableCents,
            'collectibleAvailableDecimal' => ($paymentAvailableCents > 0 ? $paymentAvailableCents : $depositAvailableCents) > 0
                ? $this->decimalCents($paymentAvailableCents > 0 ? $paymentAvailableCents : $depositAvailableCents)
                : null,
            'suggestedDepositSatisfied' => $suggestedDepositSatisfied,
            'suggestedDepositHint' => $this->suggestedDepositHint($defaultDeposit),
            'suggestedDepositBreakdown' => $this->depositWorkspaceBreakdown($depositWorkspaceLines),
            'depositPolicyLabel' => $depositPolicy->mode($repairOrder)->label(),
            'depositPolicyInherited' => $repairOrder->deposit_policy_override === null
                && $repairOrder->deposit_parts_percent === null
                && $repairOrder->deposit_labor_percent === null
                && $repairOrder->deposit_amount_kind === null
                && $repairOrder->deposit_fixed_cents === null,
            'depositCalculationSummary' => $this->depositCalculationSummary($repairOrder),
            'depositSuggestedCents' => $suggestedDepositCents,
            'depositSuggested' => $this->formatCents($suggestedDepositCents),
            'depositRequestedCents' => $requestedDepositCents,
            'depositRequested' => $this->formatCents($requestedDepositCents),
            'depositReceivedCents' => $receivedDepositCents,
            'depositReceived' => $this->formatCents($receivedDepositCents),
            'depositOutstandingRequiredCents' => $outstandingRequiredDepositCents,
            'depositOutstandingRequired' => $this->formatCents($outstandingRequiredDepositCents),
            'depositRemainingCollectibleCents' => $remainingCollectibleBalanceCents,
            'depositRemainingCollectible' => $this->formatCents($remainingCollectibleBalanceCents),
            'depositApprovedCents' => $approvedWorkTotalCents,
            'depositApproved' => $this->formatCents($approvedWorkTotalCents),
            'depositRecommendedCents' => $recommendedTotalCents,
            'depositRecommended' => $this->formatCents($recommendedTotalCents),
            'depositEligibleCollectionCents' => $depositAvailableCents,
            'depositEligibleCollection' => $this->formatCents($depositAvailableCents),
            'depositWaived' => $repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value,
            'depositStatusLabel' => $this->depositStatusLabel(
                $repairOrder,
                $requestedDepositCents,
                $receivedDepositCents,
                $outstandingRequiredDepositCents,
            ),
            'depositWorkflowRequirements' => $this->depositWorkflowRequirements($repairOrder, $depositPolicy),
            'depositReservedCents' => $reservedCents,
            'canTakePaymentCapture' => $paymentAvailableCents > 0 || $depositAvailableCents > 0 || $terminalWorkspaceHold,
            'paymentCaptureAttempts' => $captureAttempts,
        ];
    }

    /**
     * @param  list<RepairOrderDefaultDepositLine>  $lines
     * @return list<array{line_id: int, line_kind: string, description: string, category: string, category_label: string, amount: string, amount_cents: int, included_by_default: bool, sell: string, sell_cents: int, discount: string|null, discount_cents: int, tax: string|null, tax_cents: int, shop_fee: string|null, shop_fee_cents: int, percent: int, include_tax_and_fees: bool, composition: string}>
     */
    private function depositWorkspaceBreakdown(array $lines): array
    {
        if ($lines === []) {
            return [];
        }

        return collect($lines)
            ->map(fn (RepairOrderDefaultDepositLine $line): array => [
                'line_id' => $line->lineId,
                'line_kind' => $line->category === 'part' ? 'part' : 'labor',
                'description' => $line->description,
                'category' => $line->category,
                'category_label' => $line->categoryLabel,
                'amount_cents' => $line->amountCents,
                'amount' => $this->formatCents($line->amountCents),
                'included_by_default' => $line->includedByDefault,
                'sell' => $this->formatCents($line->sellSubtotalCents),
                'sell_cents' => $line->sellSubtotalCents,
                'discount' => $line->discountCents > 0 ? $this->formatCents($line->discountCents) : null,
                'discount_cents' => $line->discountCents,
                'tax' => $line->taxCents > 0 ? $this->formatCents($line->taxCents) : null,
                'tax_cents' => $line->taxCents,
                'shop_fee' => $line->shopFeeCents > 0 ? $this->formatCents($line->shopFeeCents) : null,
                'shop_fee_cents' => $line->shopFeeCents,
                'percent' => $line->percent,
                'include_tax_and_fees' => $line->includeTaxAndFees,
                'composition' => $this->depositLineComposition($line),
            ])
            ->values()
            ->all();
    }

    private function depositStatusLabel(
        RepairOrder $repairOrder,
        int $requestedCents,
        int $receivedCents,
        int $outstandingCents,
    ): string {
        if ($repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value) {
            return 'Waived';
        }

        if ($requestedCents <= 0) {
            return 'Not requested';
        }

        if ($outstandingCents <= 0 && $receivedCents > 0) {
            return 'Received';
        }

        if ($receivedCents > 0) {
            return 'Partially received';
        }

        return 'Requested';
    }

    /**
     * @return list<array{field: string, label: string, override: string, effective: bool, inherited: bool}>
     */
    private function depositWorkflowRequirements(RepairOrder $repairOrder, RepairOrderDepositPolicy $depositPolicy): array
    {
        return [
            [
                'field' => 'deposit_required_before_scheduling',
                'label' => 'Scheduling',
                'override' => $repairOrder->deposit_required_before_scheduling === null ? 'shop' : ($repairOrder->deposit_required_before_scheduling ? '1' : '0'),
                'effective' => $depositPolicy->requiredBeforeScheduling($repairOrder),
                'inherited' => $repairOrder->deposit_required_before_scheduling === null,
            ],
            [
                'field' => 'deposit_required_before_ordering_parts',
                'label' => 'Ordering parts',
                'override' => $repairOrder->deposit_required_before_ordering_parts === null ? 'shop' : ($repairOrder->deposit_required_before_ordering_parts ? '1' : '0'),
                'effective' => $depositPolicy->requiredBeforeOrderingParts($repairOrder),
                'inherited' => $repairOrder->deposit_required_before_ordering_parts === null,
            ],
            [
                'field' => 'deposit_required_before_starting_repairs',
                'label' => 'Beginning repairs',
                'override' => $repairOrder->deposit_required_before_starting_repairs === null ? 'shop' : ($repairOrder->deposit_required_before_starting_repairs ? '1' : '0'),
                'effective' => $depositPolicy->requiredBeforeStartingRepairs($repairOrder),
                'inherited' => $repairOrder->deposit_required_before_starting_repairs === null,
            ],
        ];
    }

    private function depositCalculationSummary(RepairOrder $repairOrder): string
    {
        $settings = ShopSettings::current();
        $partsPercent = $repairOrder->deposit_parts_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_parts_percent))
            : $settings->depositCalculationPartsPercent();
        $laborPercent = $repairOrder->deposit_labor_percent !== null
            ? max(0, min(100, (int) $repairOrder->deposit_labor_percent))
            : $settings->depositCalculationLaborPercent();
        $taxNote = $settings->depositCalculationIncludeTaxAndFees()
            ? 'applicable tax and fees included'
            : 'tax and fees excluded';
        $diagnosticNote = $settings->defaultDepositIncludeDiagnostics()
            ? ', diagnostic labor included'
            : '';

        if ($repairOrder->deposit_amount_kind === ShopDepositAmountKind::Fixed->value
            && $repairOrder->deposit_fixed_cents !== null
        ) {
            return 'Fixed '.$this->formatCents((int) $repairOrder->deposit_fixed_cents);
        }

        if ($repairOrder->deposit_parts_percent === null
            && $repairOrder->deposit_labor_percent === null
            && $settings->depositAmountKind() === ShopDepositAmountKind::Fixed
            && $settings->depositFixedCents() > 0
        ) {
            return 'Fixed '.$this->formatCents($settings->depositFixedCents()).', '.$taxNote.$diagnosticNote;
        }

        return $partsPercent.'% parts, '.$laborPercent.'% labor, '.$taxNote.$diagnosticNote;
    }

    private function depositLineComposition(RepairOrderDefaultDepositLine $line): string
    {
        $segments = [$line->categoryLabel.' sell '.$this->formatCents($line->sellSubtotalCents)];

        if ($line->taxCents > 0) {
            $segments[] = 'tax '.$this->formatCents($line->taxCents);
        }

        if ($line->shopFeeCents > 0) {
            $segments[] = 'shop fee '.$this->formatCents($line->shopFeeCents);
        }

        return implode(' · ', $segments);
    }

    private function suggestedDepositHint(RepairOrderDefaultDepositResult $defaultDeposit): ?string
    {
        if (! $defaultDeposit->enabled || ! $defaultDeposit->hasAmount()) {
            return null;
        }

        $parts = [];
        if ($defaultDeposit->partsCents > 0) {
            $parts[] = 'parts';
        }
        if ($defaultDeposit->diagnosticsCents > 0) {
            $parts[] = 'diagnostics';
        }

        if ($parts === []) {
            return null;
        }

        return 'Shop policy quote from estimate '.implode(' + ', $parts).' - not money collected until you record payment below.';
    }

    private function workflowHint(RepairOrder $repairOrder, BalanceDueResult $balance, string $workflowPosture): string
    {
        if ($repairOrder->isPosted()) {
            if ($this->collectionDisposition($repairOrder)->excludesFromPostedSales()) {
                return $this->collectionDisposition($repairOrder)->label()
                    .' · the invoice stays in posted invoice sales. The write-off is separate.';
            }

            return 'Posted '.$repairOrder->posted_at?->timezone(config('app.display_timezone'))->format('M j, g:i A').' · included in posted invoice sales.';
        }

        if ($balance->hasIssuedInvoice && $balance->writeOffsCents > 0) {
            $label = $this->collectionDisposition($repairOrder)->label();

            return match ($workflowPosture) {
                'paid_ready_to_close' => $label.' balance waived · ready to close. Invoice total is what this would have cost.',
                'closed' => $label.' · Would have cost '.$this->formatCents($balance->invoiceTotalCents)
                    .' · Collected '.$this->formatCents($balance->depositsAppliedCents + $balance->paymentsAppliedCents)
                    .' · Waived '.$this->formatCents($balance->writeOffsCents).'.',
                default => $label.' write-off on file.',
            };
        }

        return match ($workflowPosture) {
            'pre_invoice' => 'Collect deposits or the full authorized advance anytime. Final invoice issues at Completed or Ready for Pickup — receiving money does not mark work done.',
            'pre_invoice_with_deposits' => 'Deposits are on file and will apply when the final invoice is issued. The customer can still pay more toward the remaining authorized balance now.',
            'ready_for_final_invoice' => 'Generate the final invoice to collect payment against approved work.',
            'ready_for_final_invoice_with_deposits' => 'Generate the final invoice to apply deposits and collect the remaining balance.',
            'invoice_issued' => 'Collect payment before vehicle release. Or waive the remaining balance as courtesy / trade.',
            'partially_paid' => 'Balance remains due before closeout. Or waive the remaining balance as courtesy / trade.',
            'paid_ready_to_close' => $repairOrder->pickupHandoffLabel(),
            'closed' => 'Repair order closed.',
            default => '',
        };
    }

    private function collectionDisposition(RepairOrder $repairOrder): RepairOrderCollectionDisposition
    {
        return RepairOrderCollectionDisposition::tryFromMixed($repairOrder->collection_disposition);
    }

    private function showFinancialRail(RepairOrder $repairOrder, BalanceDueResult $balance): bool
    {
        if (! $repairOrder->isTerminal()) {
            return true;
        }

        return $balance->hasIssuedInvoice;
    }

    private function canGenerateInvoice(RepairOrder $repairOrder, BalanceDueResult $balance, bool $hasApprovedInvoiceableWork): bool
    {
        return RepairOrderFinalInvoiceEligibility::statusAllows($repairOrder)
            && ! $balance->hasIssuedInvoice
            && $hasApprovedInvoiceableWork;
    }

    private function invoiceBlockingReason(
        RepairOrder $repairOrder,
        BalanceDueResult $balance,
        bool $hasApprovedInvoiceableWork,
        bool $statusAllowsFinalInvoice,
    ): ?string {
        if ($balance->hasIssuedInvoice) {
            return null;
        }

        if (! $statusAllowsFinalInvoice) {
            return RepairOrderFinalInvoiceEligibility::blockingReason($repairOrder);
        }

        if ($hasApprovedInvoiceableWork) {
            return null;
        }

        return 'Approve at least one concern with billable lines before the final invoice can be issued.';
    }

    private function depositBlockingReason(
        RepairOrder $repairOrder,
        BalanceDueResult $balance,
        bool $canRecordDeposit,
        FinancialPositionProjection $position,
        int $reservedCents = 0,
        int $depositAvailableCents = 0,
    ): ?string {
        if ($depositAvailableCents > 0) {
            return null;
        }

        if ($canRecordDeposit && $reservedCents > 0 && $this->depositGuard->remainingAllowedDepositCents($repairOrder, $balance, $position) > 0) {
            return 'A payment is already in progress.';
        }

        if ($repairOrder->isTerminal()) {
            return 'This repair order is closed. Collect remaining balances through Accounts Receivable when applicable.';
        }

        if ($balance->hasIssuedInvoice) {
            if ($balance->balanceDueCents <= 0) {
                return null;
            }

            if (! $repairOrder->allowsAccountsReceivableCollection()) {
                return 'This repair order does not allow further collection on the invoice.';
            }

            return 'Final invoice is issued. Use Pay invoice for settlement, not deposits.';
        }

        if ($position->customerOwesTodayCents <= 0) {
            $suggested = $this->depositGuard->remainingSuggestedDepositCents($repairOrder, $balance);
            if ($suggested !== null && $suggested === 0) {
                return 'Authorized work and the suggested deposit are already covered. Void a history entry if a deposit was recorded in error.';
            }

            return 'No authorized balance to collect yet. Approve billable work, or record a suggested parts/diagnostics advance when shop policy offers one.';
        }

        return 'Nothing left to collect as a deposit on this repair order.';
    }

    private function paymentBlockingReason(
        RepairOrder $repairOrder,
        BalanceDueResult $balance,
        int $reservedCents = 0,
        int $paymentAvailableCents = 0,
    ): ?string {
        if ($paymentAvailableCents > 0) {
            return null;
        }

        if (! $balance->hasIssuedInvoice) {
            return null;
        }

        if ($balance->balanceDueCents <= 0) {
            return 'This invoice is paid in full.';
        }

        if (! $repairOrder->allowsAccountsReceivableCollection()) {
            return 'This repair order does not allow further collection on the invoice.';
        }

        if ($reservedCents > 0) {
            return 'A payment is already in progress.';
        }

        return null;
    }

    private function canRecordDeposit(RepairOrder $repairOrder, BalanceDueResult $balance): bool
    {
        return ! $repairOrder->isTerminal()
            && ! $balance->hasIssuedInvoice;
    }

    private function canRecordPayment(RepairOrder $repairOrder, BalanceDueResult $balance): bool
    {
        return $balance->hasIssuedInvoice
            && $balance->balanceDueCents > 0
            && $repairOrder->allowsAccountsReceivableCollection();
    }

    private function canManageLedgerEntries(RepairOrder $repairOrder): bool
    {
        return $repairOrder->allowsAccountsReceivableCollection();
    }

    private function canRecordRefund(RepairOrder $repairOrder, BalanceDueResult $balance): bool
    {
        return ! $repairOrder->isTerminal()
            && $balance->hasIssuedInvoice
            && $balance->paymentsAppliedCents > 0;
    }

    private function canWaiveBalance(RepairOrder $repairOrder, BalanceDueResult $balance): bool
    {
        return ! $repairOrder->isTerminal()
            && $balance->hasIssuedInvoice
            && $balance->balanceDueCents > 0;
    }

    private function workflowPosture(RepairOrder $repairOrder, BalanceDueResult $balance): string
    {
        if ($repairOrder->status->is(RepairOrderStatus::Closed)) {
            return 'closed';
        }

        if ($balance->hasIssuedInvoice) {
            if ($balance->balanceDueCents === 0) {
                return 'paid_ready_to_close';
            }

            if ($balance->invoiceStatus === InvoiceStatus::PartiallyPaid) {
                return 'partially_paid';
            }

            return 'invoice_issued';
        }

        if (RepairOrderFinalInvoiceEligibility::statusAllows($repairOrder)) {
            return $balance->unappliedDepositsCents > 0
                ? 'ready_for_final_invoice_with_deposits'
                : 'ready_for_final_invoice';
        }

        return $balance->unappliedDepositsCents > 0
            ? 'pre_invoice_with_deposits'
            : 'pre_invoice';
    }

    private function workflowLabel(string $workflowPosture): string
    {
        return match ($workflowPosture) {
            'pre_invoice' => 'Pre-invoice',
            'pre_invoice_with_deposits' => 'Deposits on file',
            'ready_for_final_invoice' => 'Ready for final invoice',
            'ready_for_final_invoice_with_deposits' => 'Ready for final invoice',
            'invoice_issued' => 'Invoice issued',
            'partially_paid' => 'Partially paid',
            'paid_ready_to_close' => 'Paid / ready to close',
            'closed' => 'Closed',
            default => 'Financial posture',
        };
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function ledgerHistory(RepairOrder $repairOrder): Collection
    {
        return RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->active()
            ->with('recordedBy:id,name')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->get()
            ->map(function (RepairOrderLedgerEntry $entry): array {
                $capture = PaymentCaptureAttempt::query()
                    ->where('ledger_entry_id', $entry->id)
                    ->where('status', PaymentCaptureAttemptStatus::Succeeded->value)
                    ->orderByDesc('id')
                    ->first();

                $refundableCents = 0;
                $canProcessorRefund = false;
                if ($capture !== null
                    && ! $entry->isVoided()
                    && in_array($entry->entry_type, [LedgerEntryType::Deposit, LedgerEntryType::Payment], true)
                    && filled($capture->provider_payment_id)
                    && ! in_array(strtolower((string) $capture->provider), ['', 'record'], true)
                ) {
                    $refs = is_array($capture->provider_refs) ? $capture->provider_refs : [];
                    $prior = is_array($refs['refunds'] ?? null) ? $refs['refunds'] : [];
                    $refunded = 0;
                    foreach ($prior as $row) {
                        if (! is_array($row)) {
                            continue;
                        }
                        $status = strtolower((string) ($row['status'] ?? ''));
                        if (in_array($status, ['succeeded', 'settled', 'completed'], true) && filled($row['provider_refund_id'] ?? null)) {
                            $refunded += (int) ($row['amount_cents'] ?? 0);
                        }
                    }
                    $refundableCents = max(0, (int) $capture->amount_cents - $refunded);
                    $canProcessorRefund = $refundableCents > 0;
                }

                return [
                    'id' => $entry->id,
                    'type' => $entry->entry_type->value,
                    'typeLabel' => $this->ledgerTypeLabel($entry->entry_type),
                    'method' => $this->ledgerMethodLabel($entry, $capture),
                    'amount' => $this->formatCents($entry->amount_cents),
                    'amountCents' => $entry->amount_cents,
                    'reference' => $entry->reference,
                    'notes' => $entry->notes,
                    'recordedAt' => $entry->recorded_at?->timezone(config('app.display_timezone'))->format('M j, g:i A'),
                    'recordedBy' => $entry->recordedBy?->name,
                    'isVoided' => $entry->isVoided(),
                    'canProcessorRefund' => $canProcessorRefund,
                    'refundableCents' => $refundableCents,
                    'refundableDecimal' => number_format($refundableCents / 100, 2, '.', ''),
                ];
            });
    }

    private function ledgerMethodLabel(RepairOrderLedgerEntry $entry, ?PaymentCaptureAttempt $capture): ?string
    {
        if ($capture !== null) {
            $provider = strtolower((string) $capture->provider);
            if (in_array($provider, ['forward', 'vizipay'], true)) {
                return 'ARK Pay · Card';
            }
            if ($provider === 'square') {
                return 'Square · Card';
            }
        }

        $gateway = PaymentGatewayAttempt::query()
            ->where('ledger_entry_id', $entry->id)
            ->where('status', PaymentGatewayAttemptStatus::Completed->value)
            ->orderByDesc('id')
            ->first();
        if ($gateway?->gateway === PaymentGateway::Square) {
            return 'Square · Card';
        }

        return ManualPaymentMethods::label($entry->payment_method);
    }

    private function ledgerTypeLabel(LedgerEntryType $type): string
    {
        return match ($type) {
            LedgerEntryType::Deposit => 'Deposit',
            LedgerEntryType::Payment => 'Payment',
            LedgerEntryType::Refund => 'Refund',
            LedgerEntryType::Adjustment => 'Adjustment',
            LedgerEntryType::WriteOff => 'Write-off',
            LedgerEntryType::StoreCreditIssuance => 'Store credit issued',
            LedgerEntryType::StoreCreditApplication => 'Store credit applied',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function paymentCaptureAttempts(RepairOrder $repairOrder): array
    {
        return PaymentCaptureAttempt::query()
            ->where('repair_order_id', $repairOrder->id)
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(function (PaymentCaptureAttempt $attempt): array {
                $terminal = TerminalPaymentProgress::payload($attempt);

                return [
                    'id' => $attempt->id,
                    'amount' => $terminal['amount'] ?? $this->formatCents($attempt->amount_cents),
                    'statusLabel' => $terminal['headline'] ?? $attempt->status->label(),
                    'context' => $attempt->context_kind->value,
                    'method' => $attempt->capture_method->value,
                    'needsReconciliation' => $attempt->status->isAmbiguous(),
                    'isOpen' => $attempt->status->isOpen(),
                    'publicId' => $attempt->public_id,
                    'reconcileUrl' => $attempt->status->isAmbiguous()
                        ? route('operations.repair-orders.payment-capture.reconcile', [$repairOrder, $attempt])
                        : null,
                    'terminal' => $terminal,
                ];
            })
            ->all();
    }

    /**
     * Earlier invoice versions, newest first, for Revision History.
     *
     * @return list<array<string, mixed>>
     */
    private function invoiceRevisions(EstimateDocument $invoice): array
    {
        $revisions = $invoice->priorRevisions();

        if ($revisions === []) {
            return [];
        }

        $actors = User::query()
            ->whereIn('id', array_filter(array_column($revisions, 'actor_user_id')))
            ->pluck('name', 'id');

        return array_reverse(array_map(fn (array $revision): array => [
            ...$revision,
            'total' => $this->formatCents($revision['invoice_total_cents']),
            'archived_at' => filled($revision['archived_at']) ? Carbon::parse($revision['archived_at']) : null,
            'presented_at' => filled($revision['presented_at']) ? Carbon::parse($revision['presented_at']) : null,
            'actor_name' => $revision['actor_user_id'] !== null ? ($actors[$revision['actor_user_id']] ?? null) : null,
            'has_pdf' => filled($revision['pdf_path']),
        ], $revisions));
    }

    private function formatCents(int $cents): string
    {
        return '$'.Money::ofMinor($cents, 'USD')->getAmount()->toScale(2)->__toString();
    }

    private function decimalCents(int $cents): string
    {
        return Money::ofMinor($cents, 'USD')->getAmount()->toScale(2)->__toString();
    }
}
