<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\EstimatePricing\SynchronizeRepairOrderBillingMinimums;
use App\Ark\Operations\Parts\CustomerPartDescriptionAttributes;
use App\Ark\Operations\RepairOrders\RecordsRepairOrderEstimateMutation;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RefreshCustomerInvoiceAction;
use App\Ark\Operations\LaborGuides\Rte\RteLaborObservationRecorder;
use App\Ark\Runtime\Authorization\PricingAuthority;
use RuntimeException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderLineUpdateController
{
    use RecordsRepairOrderEstimateMutation;
    public function __invoke(Request $request, RepairOrder $repairOrder, RepairOrderLine $line, EstimateTotalsCalculator $calculator, EstimateDocumentService $documents, OperationalEventRecorder $events, RteLaborObservationRecorder $rteObservations, RepairOrderLinePricing $pricing, RepairOrderConcurrency $concurrency, RefreshCustomerInvoiceAction $refreshInvoice, CustomerPartDescriptionAttributes $customerDescriptions, SynchronizeRepairOrderBillingMinimums $billingMinimums): RedirectResponse
    {
        abort_unless($line->repair_order_id === $repairOrder->id, 404);
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);
        $this->prepareLaborLineRequest($request);

        $prior = [
            'concern_id' => $line->repair_order_concern_id,
            'type' => $line->type->value,
            'total_cents' => $line->total_cents,
            'labor_hours_overridden' => (bool) $line->labor_hours_overridden,
            'labor_billed_hours' => $line->labor_billed_hours,
            'quantity' => $line->quantity,
        ];

        $validator = validator($request->all(), RepairOrderLineRequestRules::forWeb($request, $repairOrder, forUpdate: true));

        RepairOrderWorkGroupLineValidator::validateConcernAlignment($validator, $request);
        $data = $validator->validate();

        $data = RepairOrderLineType::from($data['type'])->applyInputDefaults($data);
        $lineType = RepairOrderLineType::from($data['type']);

        $pricingAttributes = $pricing->attributesFor($data, $repairOrder, $line);
        $this->authorizePricingAuthority($request, $pricingAttributes);

        $quantity = $pricingAttributes['quantity'] ?? $data['quantity'];
        $procurementState = RepairOrderLinePartMetadata::resolveProcurementStateUpdate($data, $line, $lineType->isPart());

        if ($lineType->isPart() && ! \App\Ark\Operations\Settings\ShopSettings::current()->customerPartAllowDescriptionOverride()) {
            unset($data['customer_description']);
        }

        $customerDescription = $lineType->isPart()
            ? $customerDescriptions->forUpdate($line, (string) $data['description'], $data)
            : [
                'customer_description' => null,
                'customer_description_source' => null,
            ];

        $readiness = $lineType->isPart()
            ? app(SyncLinePricingReadiness::class)->attributesForUpdatedPart(
                $line,
                $pricingAttributes['part_cost_cents'] ?? null,
                (int) ($pricingAttributes['unit_price_cents'] ?? 0),
                $request->boolean('confirm_fitment'),
                SyncLinePricingReadiness::intentionalZeroSellForPart(
                    $data['part_source'] ?? $line->part_source,
                    (int) ($pricingAttributes['unit_price_cents'] ?? 0),
                    $request->boolean('intentional_zero_sell'),
                ),
                $request->boolean('cost_is_estimated'),
                [
                    'previous_quantity' => $prior['quantity'] ?? $line->quantity,
                    'new_quantity' => $quantity,
                    'previous_unit_price_cents' => $line->unit_price_cents,
                    'previous_part_number' => $line->part_number,
                    'new_part_number' => $pricingAttributes['part_number'] ?? null,
                    'previous_description' => $line->description,
                    'new_description' => $data['description'] ?? $line->description,
                ],
            )
            : [
                'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
                'selling_price_basis' => SellingPriceBasis::Established->value,
                'fitment_status' => FitmentStatus::NotApplicable->value,
                'unknown_cost_acknowledged_at' => null,
                'unknown_cost_acknowledged_by_user_id' => null,
            ];

        $reservation = app(\App\Ark\Operations\Payments\RepairOrderCollectionReservation::class);
        try {
            $reservation->transaction(function () use ($reservation, $repairOrder, $line, $data, $quantity, $pricingAttributes, $lineType, $procurementState, $customerDescription, $request, $calculator, $billingMinimums, $readiness): void {
                $reservation->lock($repairOrder);
                $line->update([
            'repair_order_concern_id' => $data['repair_order_concern_id'],
            'repair_order_work_group_id' => $data['repair_order_work_group_id'] ?? null,
            'type' => $data['type'],
            'description' => $data['description'],
            'customer_description' => $customerDescription['customer_description'],
            'customer_description_source' => $customerDescription['customer_description_source'],
            'quantity' => $quantity,
            'unit_price_cents' => $pricingAttributes['unit_price_cents'],
            'part_cost_cents' => $pricingAttributes['part_cost_cents'],
            'matrix_suggested_price_cents' => $pricingAttributes['matrix_suggested_price_cents'],
            'pricing_mode' => $pricingAttributes['pricing_mode'],
            'pricing_matrix_key' => $pricingAttributes['pricing_matrix_key'],
            'pricing_matrix_name' => $pricingAttributes['pricing_matrix_name'],
            'matrix_applied' => $pricingAttributes['matrix_applied'],
            'parts_pricing_provenance' => $pricingAttributes['parts_pricing_provenance'] ?? null,
            'vendor_id' => $pricingAttributes['vendor_id'] ?? null,
            'vendor_name' => $pricingAttributes['vendor_name'],
            'part_number' => $pricingAttributes['part_number'],
            'sourcing_notes' => $pricingAttributes['sourcing_notes'],
            ...$readiness,
            ...RepairOrderLinePartMetadata::persistenceAttributes($data, $lineType->isPart()),
            ...$lineType->isPart()
                ? RepairOrderLine::resolvedPartPullFlags(
                    $request->boolean('has_core'),
                    $request->boolean('save_old_part'),
                )
                : ['has_core' => false, 'save_old_part' => false],
            ...NoteAudience::fromRequest($request, $lineType)->persistenceAttributes(),
            'subtotal_cents' => $calculator->laborOrLineSubtotalCents([
                ...$pricingAttributes,
                'type' => $data['type'] ?? $line->type,
            ], $quantity),
            'is_overridden' => $pricingAttributes['is_overridden'],
            ...RepairOrderLineLaborInput::persistenceAttributes($pricingAttributes),
            ...($procurementState instanceof PartProcurementState ? ['procurement_state' => $procurementState] : []),
            'financial_treatment' => (function () use ($request, $line): ?array {
                // Editors without financial controls (e.g. labor) must not wipe stored treatment.
                if (! $request->exists('financial_tax_selection')
                    && ! $request->exists('financial_tax_mode')
                    && ! $request->exists('financial_shop_fee_mode')) {
                    return is_array($line->financial_treatment) ? $line->financial_treatment : null;
                }

                $settings = \App\Ark\Operations\Settings\ShopSettings::current();
                $existing = \App\Ark\Operations\EstimatePricing\FinancialTreatment::fromStored($line->financial_treatment);
                $treatment = \App\Ark\Operations\EstimatePricing\FinancialTreatment::fromRequest($request)
                    ->forPersist($settings, $existing);
                $mayCustom = \App\Ark\Runtime\Authorization\PricingAuthority::allows($request->user())
                    || $request->user()?->can('settings.manage') === true;
                $treatment->assertAuthorizedCustom($mayCustom);
                $treatment->assertValidForPersist($settings);

                return $treatment->toStoredOverrides();
            })(),
        ]);

                $calculator->recalculateRepairOrder($repairOrder);

                if ($lineType === RepairOrderLineType::Labor) {
                    $billingMinimums->execute($repairOrder);
                }

                $reservation->assertReservedCapacityStillCollectible($repairOrder->fresh());
            });
        } catch (\RuntimeException $exception) {
            return redirect()
                ->back()
                ->withErrors(['line' => $exception->getMessage()]);
        }

        $documents->markDirtyForRepairOrder($repairOrder);

        $line->refresh();
        $events->record(
            OperationalEventName::EstimateLineUpdated,
            $repairOrder,
            actor: $request->user(),
            payload: [
                'line_id' => $line->id,
                'prior' => $prior,
                'new' => [
                    'concern_id' => $line->repair_order_concern_id,
                    'type' => $line->type->value,
                    'total_cents' => $line->total_cents,
                ],
            ],
        );

        if ($line->type === RepairOrderLineType::Labor
            && $line->labor_hours_overridden
            && ! ($prior['labor_hours_overridden'] ?? false)) {
            $originalHours = (float) ($prior['labor_billed_hours'] ?? $prior['quantity'] ?? 0);
            $overriddenHours = (float) ($line->quantity ?? 0);

            if (abs($overriddenHours - $originalHours) >= 0.005) {
                $rteObservations->recordRecommendationOverridden(
                    repairOrder: $repairOrder,
                    user: $request->user(),
                    line: $line,
                    originalHours: $originalHours,
                    overriddenHours: $overriddenHours,
                );
            }
        }

        $this->recordRepairOrderEstimateMutation($repairOrder, $request->user());

        $refreshInvoice->executeIfNeeded(
            $repairOrder->fresh(['concerns', 'lines.concern', 'customer']),
            $request->user(),
            'line_updated',
        );

        if ($request->input('return_to') === 'job' && $line->repair_order_concern_id) {
            return redirect()
                ->route('operations.repair-orders.jobs.show', [$repairOrder, $line->repair_order_concern_id])
                ->with('status', 'Saved')
                ->with('ark_line_id', $line->id)
                ->withHeaders(['X-ARK-Line-Id' => (string) $line->id]);
        }

        if (RepairOrderBuilderReturn::wants($request)) {
            return RepairOrderBuilderReturn::redirect($repairOrder)
                ->with('ark_line_id', $line->id)
                ->withHeaders(['X-ARK-Line-Id' => (string) $line->id]);
        }

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->withFragment('estimate-lines')
            ->with('status', 'Saved')
            ->with('ark_line_id', $line->id)
            ->with(WorksheetContinuity::SESSION_SCOPE, WorksheetContinuity::LINES)
            ->withHeaders(['X-ARK-Line-Id' => (string) $line->id]);
    }

    /**
     * @param  array<string, mixed>  $pricingAttributes
     */
    private function authorizePricingAuthority(Request $request, array $pricingAttributes): void
    {
        abort_if(
            ($pricingAttributes['is_overridden'] ?? false) && ! PricingAuthority::allows($request->user()),
            403,
            'Manual pricing overrides require pricing authority.',
        );
    }

    private function prepareLaborLineRequest(Request $request): void
    {
        if ($request->input('type') !== RepairOrderLineType::Labor->value || $request->filled('quantity')) {
            return;
        }

        $request->merge([
            'quantity' => $request->input('labor_entered_hours', '1.00'),
        ]);
    }

}
