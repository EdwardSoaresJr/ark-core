<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\Documents\CustomerFacingDocumentBoundary;
use App\Ark\Operations\Documents\DocumentPdfPresenter;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentPdfSnapshot;
use App\Ark\Operations\Financial\CustomerEstimateStatusAwareTotalsPresentation;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\RepairOrders\ApprovedWorkScope;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\EstimateTotals;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class PresentedEstimateSnapshotBuilder
{
    public function __construct(
        private readonly EstimateDocumentPdfSnapshot $pdfSnapshot,
        private readonly EstimateTotalsCalculator $calculator,
        private readonly DocumentPdfPresenter $presenter,
        private readonly CustomerFacingDocumentBoundary $boundary,
        private readonly EstimateCommercialFingerprint $fingerprint,
        private readonly BillableWorkReadiness $billableWorkReadiness,
        private readonly CustomerEstimateStatusAwareTotalsPresentation $statusAwareTotals,
    ) {}

    /**
     * Customer-visible living representation built from existing financial authorities.
     *
     * @return array<string, mixed>
     */
    public function livingCustomerSnapshot(RepairOrder $repairOrder): array
    {
        // Authorization and presentation must price from current shop settings, not a worker-cached model.
        ShopSettings::reloadCurrent();
        $this->calculator->ensureFinancialTotalsAreCurrent($repairOrder);
        $repairOrder->loadMissing(['customer', 'vehicle', 'concerns.workGroups.lines', 'concerns.lines', 'lines']);

        $document = EstimateDocument::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('document_type', 'estimate')
            ->first() ?? new EstimateDocument([
                'repair_order_id' => $repairOrder->id,
                'document_type' => 'estimate',
                'snapshot_json' => [],
            ]);
        $document->setRelation('repairOrder', $repairOrder);

        return $this->presenter->prepareForCustomer(
            $this->pdfSnapshot->resolve($document),
        );
    }

    /**
     * Snapshot persisted at presentation time.
     *
     * @param  list<int>  $concernIds
     * @return array<string, mixed>
     */
    public function buildPresentedSnapshot(RepairOrder $repairOrder, array $concernIds): array
    {
        $living = $this->livingCustomerSnapshot($repairOrder);
        $snapshot = $this->filterConcerns($living, $concernIds);
        if ($this->snapshotConcernIds($snapshot) === $this->snapshotConcernIds($living)
            && is_array($living['totals'] ?? null)
        ) {
            $snapshot['totals'] = $living['totals'];
        } else {
            $snapshot = $this->rebuildPresentedTotals($snapshot);
        }
        $snapshot = $this->rebuildApprovalForecast($snapshot);
        $snapshot = $this->rebuildCustomerFinancialSummary($repairOrder, $snapshot);
        $snapshot = $this->stripPrivateKeys($snapshot);
        $snapshot['presentation'] = [
            'concern_ids' => array_values($concernIds),
            'currency' => 'USD',
            'rounding' => 'HALF_UP',
        ];

        return $this->boundary->sanitize($this->presenter->prepare($snapshot));
    }

    /**
     * @return array<string, mixed>
     */
    public function customerSnapshot(RepairOrder $repairOrder, bool $staffPreview = false): array
    {
        if ($staffPreview) {
            return $this->livingCustomerSnapshot($repairOrder);
        }

        if ((bool) config('ark.customer_estimate_emergency_restriction', false)) {
            return $this->authorizedHistorySnapshot($repairOrder);
        }

        try {
            $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);
        } catch (ValidationException) {
            return $this->authorizedHistorySnapshot($repairOrder);
        }

        $revision = $this->currentRevision($repairOrder);
        $authorizedIds = $this->authorizedConcernIds($repairOrder);

        if ($revision === null) {
            return $this->authorizedHistorySnapshot($repairOrder);
        }

        $presented = is_array($revision->snapshot_json) ? $revision->snapshot_json : [];
        $visibleIds = array_values(array_unique([...$revision->concernIds(), ...$authorizedIds]));
        $snapshot = $this->filterConcerns($presented, $visibleIds);
        $beforeOverlay = $this->commercialLineSignature($snapshot);
        $snapshot = $this->overlayAuthorizedHistory($repairOrder, $snapshot);
        $snapshot = $this->overlayLiveDispositions($repairOrder, $snapshot, $revision->concernIds());
        $visiblePresentedOnly = $this->snapshotConcernIds($snapshot) === $revision->concernIds();
        if ($visiblePresentedOnly
            && $beforeOverlay === $this->commercialLineSignature($snapshot)
            && is_array($presented['totals'] ?? null)
        ) {
            $snapshot['totals'] = $presented['totals'];
        } else {
            $snapshot = $this->rebuildPresentedTotals($snapshot);
        }
        $snapshot = $this->rebuildApprovalForecast($snapshot);
        $snapshot = $this->rebuildCustomerFinancialSummary($repairOrder, $snapshot);
        $snapshot['presentation_revision_id'] = $revision->id;
        $snapshot['presentation_fingerprint'] = $revision->fingerprint;
        $snapshot['presentation_presented_at'] = $revision->presented_at?->toIso8601String();
        $snapshot = $this->hideUnpresentedIntake($repairOrder, $snapshot);

        return $this->boundary->sanitize($this->presenter->prepare($snapshot));
    }

    /** @var array<int, EstimatePresentationRevision|null> */
    private array $currentRevisionMemo = [];

    public function currentRevision(RepairOrder $repairOrder): ?EstimatePresentationRevision
    {
        $repairOrderId = (int) $repairOrder->id;
        if (array_key_exists($repairOrderId, $this->currentRevisionMemo)) {
            return $this->currentRevisionMemo[$repairOrderId];
        }

        if ($repairOrder->current_presentation_revision_id) {
            $revision = EstimatePresentationRevision::query()->find($repairOrder->current_presentation_revision_id);
            if ($revision instanceof EstimatePresentationRevision && $revision->isCurrent()) {
                return $this->currentRevisionMemo[$repairOrderId] = $revision;
            }

            return $this->currentRevisionMemo[$repairOrderId] = EstimatePresentationRevision::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereNull('superseded_at')
                ->orderByDesc('revision_number')
                ->first();
        }

        // A route-bound repair order can still carry a null pointer after presentation in the same request.
        return $this->currentRevisionMemo[$repairOrderId] = EstimatePresentationRevision::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNull('superseded_at')
            ->orderByDesc('revision_number')
            ->first();
    }

    public function forgetCurrentRevision(RepairOrder $repairOrder): void
    {
        unset($this->currentRevisionMemo[(int) $repairOrder->id]);
    }

    public function liveFingerprintForPresentedScope(RepairOrder $repairOrder, EstimatePresentationRevision $revision): string
    {
        $live = $this->buildPresentedSnapshot($repairOrder, $revision->concernIds());

        return $this->fingerprint->hash($live);
    }

    /**
     * @return list<int>
     */
    public function authorizedConcernIds(RepairOrder $repairOrder): array
    {
        $repairOrder->loadMissing('concerns');

        return $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => $concern->disposition === RepairOrderConcernDisposition::Approved)
            ->map(fn (RepairOrderConcern $concern): int => (int) $concern->id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function presentableConcernIds(RepairOrder $repairOrder, ?EstimatePresentationRevision $current = null): array
    {
        $repairOrder->loadMissing('concerns');
        $current ??= $this->currentRevision($repairOrder);
        $previouslyPresented = $current?->concernIds() ?? [];

        return $repairOrder->concerns
            ->filter(function (RepairOrderConcern $concern) use ($previouslyPresented): bool {
                if ($concern->disposition === RepairOrderConcernDisposition::Draft) {
                    return false;
                }

                if ($concern->disposition === RepairOrderConcernDisposition::Recommended) {
                    return true;
                }

                if ($concern->disposition === RepairOrderConcernDisposition::Approved) {
                    return true;
                }

                return in_array((int) $concern->id, $previouslyPresented, true);
            })
            ->map(fn (RepairOrderConcern $concern): int => (int) $concern->id)
            ->values()
            ->all();
    }

    /**
     * @return list<int>
     */
    public function lineIdsForConcerns(array $snapshot, array $concernIds): array
    {
        $ids = [];
        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern) || ! in_array((int) ($concern['id'] ?? 0), $concernIds, true)) {
                continue;
            }
            foreach ($concern['lines'] ?? [] as $line) {
                if (is_array($line) && isset($line['id'])) {
                    $ids[] = (int) $line['id'];
                }
            }
            foreach ($concern['work_groups'] ?? [] as $group) {
                if (! is_array($group)) {
                    continue;
                }
                foreach ($group['lines'] ?? [] as $line) {
                    if (is_array($line) && isset($line['id'])) {
                        $ids[] = (int) $line['id'];
                    }
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<int>  $concernIds
     * @return array<string, mixed>
     */
    public function filterConcerns(array $snapshot, array $concernIds): array
    {
        $allowed = array_flip($concernIds);
        $concerns = [];

        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern)) {
                continue;
            }
            if (! isset($allowed[(int) ($concern['id'] ?? 0)])) {
                continue;
            }
            $concerns[] = $concern;
        }

        $snapshot['concerns'] = array_values($concerns);

        return $snapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function authorizedHistorySnapshot(RepairOrder $repairOrder): array
    {
        $living = $this->livingCustomerSnapshot($repairOrder);
        $snapshot = $this->filterConcerns($living, $this->authorizedConcernIds($repairOrder));
        $snapshot = $this->overlayAuthorizedHistory($repairOrder, $snapshot);
        $snapshot = $this->rebuildPresentedTotals($snapshot);
        $snapshot = $this->rebuildApprovalForecast($snapshot);
        $snapshot = $this->rebuildCustomerFinancialSummary($repairOrder, $snapshot);
        $snapshot = $this->hideUnpresentedIntake($repairOrder, $snapshot);

        return $this->boundary->sanitize($this->presenter->prepare($snapshot));
    }

    /**
     * Intake text must not repeat a concern title the customer is not allowed to see.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function hideUnpresentedIntake(RepairOrder $repairOrder, array $snapshot): array
    {
        $visible = array_flip($this->snapshotConcernIds($snapshot));
        $repairOrder->loadMissing('concerns');
        $hiddenTitles = $repairOrder->concerns
            ->filter(fn (RepairOrderConcern $concern): bool => ! isset($visible[(int) $concern->id]))
            ->map(fn (RepairOrderConcern $concern): string => trim((string) $concern->summary))
            ->filter()
            ->all();

        if ($hiddenTitles === []) {
            return $snapshot;
        }

        $intake = is_array($snapshot['intake'] ?? null) ? $snapshot['intake'] : [];
        foreach (['concern_summary', 'visit_reason'] as $key) {
            $value = trim((string) ($intake[$key] ?? ''));
            if ($value !== '' && in_array($value, $hiddenTitles, true)) {
                $intake[$key] = null;
            }
        }
        $snapshot['intake'] = $intake;

        if (is_array($snapshot['customer_visit'] ?? null)) {
            $visitConcern = trim((string) ($snapshot['customer_visit']['concern'] ?? ''));
            if ($visitConcern !== '' && in_array($visitConcern, $hiddenTitles, true)) {
                $snapshot['customer_visit']['concern'] = null;
            }
        }

        return $snapshot;
    }

    /**
     * Rebuild document cents from the presented concern/line commercial amounts.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function rebuildPresentedTotals(array $snapshot): array
    {
        $subtotal = 0;
        $tax = 0;
        $fees = 0;
        $discount = 0;
        $total = 0;
        $labor = 0;
        $parts = 0;

        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern)) {
                continue;
            }
            foreach ($this->linesFromConcern($concern) as $line) {
                if (($line['type'] ?? '') === 'note') {
                    continue;
                }
                $lineSubtotal = (int) ($line['subtotal_cents'] ?? $line['line_total_cents'] ?? 0);
                $subtotal += $lineSubtotal;
                $tax += (int) ($line['tax_cents'] ?? 0);
                $fees += (int) ($line['shop_fee_cents'] ?? 0);
                $discount += (int) ($line['standing_discount_cents'] ?? 0);
                $total += (int) ($line['total_cents'] ?? $line['subtotal_cents'] ?? 0);
                $type = (string) ($line['type'] ?? '');
                if (in_array($type, ['labor', 'sublet'], true)) {
                    $labor += $lineSubtotal;
                } else {
                    $parts += $lineSubtotal;
                }
            }
        }

        $totals = is_array($snapshot['totals'] ?? null) ? $snapshot['totals'] : [];
        $formatter = new EstimateTotals(new Collection, [], 0, 0, 0, 0);
        $totals['subtotal_cents'] = $subtotal;
        $totals['tax_cents'] = $tax;
        $totals['shop_fee_cents'] = $fees;
        $totals['fees_cents'] = $fees;
        $totals['discount_cents'] = $discount;
        $totals['standing_discount_cents'] = $discount;
        $totals['labor_cents'] = $labor;
        $totals['gross_labor_cents'] = $labor;
        $totals['parts_cents'] = $parts;
        $totals['gross_parts_cents'] = $parts;
        $totals['total_cents'] = $total;
        $totals['subtotal'] = $formatter->format($subtotal);
        $totals['labor'] = $formatter->format($labor);
        $totals['parts'] = $formatter->format($parts);
        $totals['tax'] = $formatter->format($tax);
        $totals['total'] = $formatter->format($total);
        $snapshot['totals'] = $totals;

        return $snapshot;
    }

    /**
     * Forecast only the concerns remaining on the customer-facing snapshot.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function rebuildApprovalForecast(array $snapshot): array
    {
        $approvedCents = 0;
        $pendingCents = 0;
        $pendingCount = 0;

        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern)) {
                continue;
            }
            $disposition = (string) ($concern['disposition'] ?? '');
            $cents = (int) ($concern['total_cents'] ?? $concern['subtotal_cents'] ?? 0);
            if ($cents === 0) {
                foreach ($this->linesFromConcern($concern) as $line) {
                    if (($line['type'] ?? '') === 'note') {
                        continue;
                    }
                    $cents += (int) ($line['total_cents'] ?? $line['subtotal_cents'] ?? 0);
                }
            }
            if ($disposition === RepairOrderConcernDisposition::Approved->value) {
                $approvedCents += $cents;
            }
            if ($disposition === RepairOrderConcernDisposition::Recommended->value) {
                $pendingCents += $cents;
                $pendingCount++;
            }
        }

        $formatter = new EstimateTotals(new Collection, [], 0, 0, 0, 0);
        $projected = $approvedCents + $pendingCents;
        $snapshot['approval_forecast'] = [
            'visible' => $pendingCents > 0 || $pendingCount > 0,
            'approved_cents' => $approvedCents,
            'approved_label' => $formatter->format($approvedCents),
            'needs_authorization_cents' => 0,
            'needs_authorization_label' => $formatter->format(0),
            'pending_cents' => $pendingCents,
            'pending_label' => $formatter->format($pendingCents),
            'pending_concern_count' => $pendingCount,
            'projected_cents' => $projected,
            'projected_label' => $formatter->format($projected),
            'breakdown_label' => 'Approved',
        ];

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function rebuildCustomerFinancialSummary(RepairOrder $repairOrder, array $snapshot): array
    {
        $snapshot['customer_financial_summary'] = $this->statusAwareTotals->forRepairOrderConcerns(
            $repairOrder,
            $this->snapshotConcernIds($snapshot),
        );

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $concern
     * @return list<array<string, mixed>>
     */
    private function linesFromConcern(array $concern): array
    {
        $lines = [];
        foreach ($concern['lines'] ?? [] as $line) {
            if (is_array($line)) {
                $lines[] = $line;
            }
        }
        foreach ($concern['work_groups'] ?? [] as $group) {
            if (! is_array($group)) {
                continue;
            }
            foreach ($group['lines'] ?? [] as $line) {
                if (is_array($line)) {
                    $lines[] = $line;
                }
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function overlayAuthorizedHistory(RepairOrder $repairOrder, array $snapshot): array
    {
        $scopes = ApprovedWorkScope::query()
            ->where('repair_order_id', $repairOrder->id)
            ->orderBy('id')
            ->get()
            ->keyBy('repair_order_concern_id');

        foreach ($snapshot['concerns'] as $index => $concern) {
            if (! is_array($concern)) {
                continue;
            }

            $scope = $scopes->get((int) ($concern['id'] ?? 0));
            if (! $scope instanceof ApprovedWorkScope) {
                continue;
            }

            $approved = collect($scope->approved_lines ?? [])->keyBy(fn (array $line): int => (int) ($line['id'] ?? 0));
            $concern['lines'] = $this->overlayApprovedLines($concern['lines'] ?? [], $approved);
            if (isset($concern['work_groups']) && is_array($concern['work_groups'])) {
                foreach ($concern['work_groups'] as $groupIndex => $group) {
                    if (! is_array($group)) {
                        continue;
                    }
                    $group['lines'] = $this->overlayApprovedLines($group['lines'] ?? [], $approved);
                    $concern['work_groups'][$groupIndex] = $group;
                }
            }
            $snapshot['concerns'][$index] = $concern;
        }

        return $snapshot;
    }

    /**
     * @param  mixed  $lines
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $approved
     * @return list<array<string, mixed>>
     */
    private function overlayApprovedLines(mixed $lines, $approved): array
    {
        if (! is_array($lines)) {
            return [];
        }

        $rows = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $stored = $approved->get((int) ($line['id'] ?? 0));
            if (is_array($stored)) {
                $line['quantity'] = $stored['quantity'] ?? $line['quantity'] ?? null;
                $line['unit_price_cents'] = (int) ($stored['unit_price_cents'] ?? $line['unit_price_cents'] ?? 0);
                $line['subtotal_cents'] = (int) ($stored['subtotal_cents'] ?? $line['subtotal_cents'] ?? 0);
                $line['standing_discount_cents'] = (int) ($stored['standing_discount_cents'] ?? $line['standing_discount_cents'] ?? 0);
                $line['shop_fee_cents'] = (int) ($stored['shop_fee_cents'] ?? $line['shop_fee_cents'] ?? 0);
                $line['tax_cents'] = (int) ($stored['tax_cents'] ?? $line['tax_cents'] ?? 0);
                $line['total_cents'] = (int) ($stored['total_cents'] ?? $line['total_cents'] ?? 0);
            }
            $rows[] = $line;
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  list<int>  $presentedIds
     * @return array<string, mixed>
     */
    private function overlayLiveDispositions(RepairOrder $repairOrder, array $snapshot, array $presentedIds): array
    {
        $repairOrder->loadMissing('concerns');
        $live = $repairOrder->concerns->keyBy('id');

        foreach ($snapshot['concerns'] as $index => $concern) {
            if (! is_array($concern)) {
                continue;
            }
            $id = (int) ($concern['id'] ?? 0);
            $model = $live->get($id);
            if (! $model instanceof RepairOrderConcern) {
                continue;
            }
            if (! in_array($id, $presentedIds, true) && $model->disposition !== RepairOrderConcernDisposition::Approved) {
                continue;
            }
            if (in_array($model->disposition, [
                RepairOrderConcernDisposition::Approved,
                RepairOrderConcernDisposition::Declined,
                RepairOrderConcernDisposition::Deferred,
            ], true)) {
                $concern['disposition'] = $model->disposition->value;
            }
            $snapshot['concerns'][$index] = $concern;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<int>
     */
    private function snapshotConcernIds(array $snapshot): array
    {
        $ids = [];
        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (is_array($concern) && isset($concern['id'])) {
                $ids[] = (int) $concern['id'];
            }
        }
        sort($ids);

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function commercialLineSignature(array $snapshot): string
    {
        $rows = [];
        foreach ($snapshot['concerns'] ?? [] as $concern) {
            if (! is_array($concern)) {
                continue;
            }
            foreach ($this->linesFromConcern($concern) as $line) {
                $rows[] = [
                    (int) ($line['id'] ?? 0),
                    (int) ($line['total_cents'] ?? $line['subtotal_cents'] ?? 0),
                    (string) ($line['quantity'] ?? ''),
                    (int) ($line['unit_price_cents'] ?? 0),
                ];
            }
        }

        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }

    private function stripPrivateKeys(array $snapshot): array
    {
        unset(
            $snapshot['internal_notes'],
            $snapshot['staff_notes'],
            $snapshot['gross_profit'],
            $snapshot['markup'],
            $snapshot['technician_compensation'],
        );

        $privateLineKeys = [
            'part_cost_cents',
            'part_cost',
            'gross_profit',
            'markup',
            'technician_compensation',
            'labor_rate_cents',
            'labor_rate',
            'labor_category_key',
            'labor_category_name',
            'labor_entered_hours',
            'labor_billed_hours',
        ];

        foreach ($snapshot['concerns'] ?? [] as $concernIndex => $concern) {
            if (! is_array($concern)) {
                continue;
            }
            unset($concern['internal_notes'], $concern['staff_notes'], $concern['notes']);
            foreach (['lines', 'work_groups'] as $bucket) {
                if ($bucket === 'lines' && isset($concern['lines']) && is_array($concern['lines'])) {
                    foreach ($concern['lines'] as $lineIndex => $line) {
                        if (! is_array($line)) {
                            continue;
                        }
                        foreach ($privateLineKeys as $key) {
                            unset($line[$key]);
                        }
                        $concern['lines'][$lineIndex] = $line;
                    }
                }
            }
            if (isset($concern['work_groups']) && is_array($concern['work_groups'])) {
                foreach ($concern['work_groups'] as $groupIndex => $group) {
                    if (! is_array($group) || ! isset($group['lines']) || ! is_array($group['lines'])) {
                        continue;
                    }
                    foreach ($group['lines'] as $lineIndex => $line) {
                        if (! is_array($line)) {
                            continue;
                        }
                        foreach ($privateLineKeys as $key) {
                            unset($line[$key]);
                        }
                        $group['lines'][$lineIndex] = $line;
                    }
                    $concern['work_groups'][$groupIndex] = $group;
                }
            }
            $snapshot['concerns'][$concernIndex] = $concern;
        }

        return $snapshot;
    }
}
