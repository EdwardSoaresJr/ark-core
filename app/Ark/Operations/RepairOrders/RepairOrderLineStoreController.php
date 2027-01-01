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
use App\Ark\Runtime\Authorization\PricingAuthority;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderLineStoreController
{
    use RecordsRepairOrderEstimateMutation;
    public function __invoke(Request $request, RepairOrder $repairOrder, EstimateTotalsCalculator $calculator, EstimateDocumentService $documents, OperationalEventRecorder $events, RepairOrderLifecycleTransition $lifecycle, RepairOrderLinePricing $pricing, RepairOrderConcurrency $concurrency, RefreshCustomerInvoiceAction $refreshInvoice, CustomerPartDescriptionAttributes $customerDescriptions, SynchronizeRepairOrderBillingMinimums $billingMinimums): RedirectResponse
    {
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);
        $this->prepareLaborLineRequest($request);

        $idempotencyKey = WorksheetMutationIdempotency::keyFrom($request);
        $cached = WorksheetMutationIdempotency::recall($repairOrder, 'line.store', $idempotencyKey);
        if (is_array($cached) && isset($cached['line_id'])) {
            $existing = RepairOrderLine::query()
                ->where('repair_order_id', $repairOrder->id)
                ->whereKey($cached['line_id'])
                ->first();

            if ($existing !== null) {
                if ($request->input('return_to') === 'job' && $existing->repair_order_concern_id) {
                    return redirect()
                        ->route('operations.repair-orders.jobs.show', [$repairOrder, $existing->repair_order_concern_id])
                        ->with('status', 'Saved')
                        ->with('ark_line_id', $existing->id)
                        ->withHeaders(['X-ARK-Line-Id' => (string) $existing->id]);
                }

                if (RepairOrderBuilderReturn::wants($request)) {
                    return RepairOrderBuilderReturn::redirect($repairOrder)
                        ->with('ark_line_id', $existing->id)
                        ->withHeaders(['X-ARK-Line-Id' => (string) $existing->id]);
                }

                $fragment = $existing->repair_order_work_group_id
                    ? 'repair-action-'.$existing->repair_order_work_group_id
                    : 'estimate-lines';

                return redirect()
                    ->route('operations.repair-orders.show', $repairOrder)
                    ->withFragment($fragment)
                    ->with('status', 'Saved')
                    ->with('ark_line_id', $existing->id)
                    ->with(WorksheetContinuity::SESSION_SCOPE, WorksheetContinuity::LINES)
                    ->withHeaders(['X-ARK-Line-Id' => (string) $existing->id]);
            }
        }

        $validator = validator($request->all(), RepairOrderLineRequestRules::forWeb($request, $repairOrder));

        RepairOrderWorkGroupLineValidator::validateConcernAlignment($validator, $request);
        $data = $validator->validate();

        $data = RepairOrderLineType::from($data['type'])->applyInputDefaults($data);
        $lineType = RepairOrderLineType::from($data['type']);

        $pricingAttributes = $pricing->attributesFor($data, $repairOrder);
        $this->authorizePricingAuthority($request, $pricingAttributes);

        $quantity = $pricingAttributes['quantity'] ?? $data['quantity'];
        $readiness = $lineType->isPart()
            ? app(SyncLinePricingReadiness::class)->attributesForNewPart(
                $pricingAttributes['part_cost_cents'] ?? null,
                array_key_exists('unit_price', $data) || array_key_exists('unit_price_cents', $pricingAttributes)
                    ? (int) ($pricingAttributes['unit_price_cents'] ?? 0)
                    : null,
                SyncLinePricingReadiness::intentionalZeroSellForPart(
                    $data['part_source'] ?? null,
                    (int) ($pricingAttributes['unit_price_cents'] ?? 0),
                    $request->boolean('intentional_zero_sell'),
                ),
                $request->boolean('cost_is_estimated'),
            )
            : [
                'acquisition_cost_basis' => AcquisitionCostBasis::NotApplicable->value,
                'selling_price_basis' => SellingPriceBasis::Established->value,
                'fitment_status' => FitmentStatus::NotApplicable->value,
                'unknown_cost_acknowledged_at' => null,
                'unknown_cost_acknowledged_by_user_id' => null,
            ];
        $explicitCustomerDescription = $lineType->isPart()
            ? ($data['customer_description'] ?? null)
            : null;

        if ($lineType->isPart() && ! \App\Ark\Operations\Settings\ShopSettings::current()->customerPartAllowDescriptionOverride()) {
            $explicitCustomerDescription = null;
        }

        $customerDescription = $lineType->isPart()
            ? $customerDescriptions->forCreate(
                inventoryDescription: (string) $data['description'],
                explicitCustomerDescription: $explicitCustomerDescription,
            )
            : [
                'customer_description' => null,
                'customer_description_source' => null,
            ];

        $line = $repairOrder->lines()->create([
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
            'procurement_state' => RepairOrderLinePartMetadata::initialProcurementState($data, $lineType->isPart()),
            ...$lineType->isPart()
                ? RepairOrderLine::resolvedPartPullFlags(
                    $request->boolean('has_core'),
                    $request->boolean('save_old_part'),
                )
                : ['has_core' => false, 'save_old_part' => false],
            ...NoteAudience::fromRequest($request, $lineType)->persistenceAttributes(),
            'is_overridden' => $pricingAttributes['is_overridden'],
            ...RepairOrderLineLaborInput::persistenceAttributes($pricingAttributes),
            'financial_treatment' => (function () use ($request): ?array {
                $settings = \App\Ark\Operations\Settings\ShopSettings::current();
                $treatment = \App\Ark\Operations\EstimatePricing\FinancialTreatment::fromRequest($request)
                    ->forPersist($settings);
                $mayCustom = \App\Ark\Runtime\Authorization\PricingAuthority::allows($request->user())
                    || $request->user()?->can('settings.manage') === true;
                $treatment->assertAuthorizedCustom($mayCustom);
                $treatment->assertValidForPersist($settings);

                return $treatment->toStoredOverrides();
            })(),
            'subtotal_cents' => $calculator->laborOrLineSubtotalCents([
                ...$pricingAttributes,
                'type' => $data['type'],
            ], $quantity),
        ]);

        $calculator->recalculateRepairOrder($repairOrder);

        if ($lineType === RepairOrderLineType::Labor) {
            $billingMinimums->execute($repairOrder);
        }

        $workflowMoved = false;

        if (RepairOrderWorkflowStatus::from($repairOrder->status)->is(RepairOrderStatus::Draft)) {
            $lifecycle->move($repairOrder, RepairOrderStatus::Estimate, $request->user());
            $workflowMoved = true;
        }

        $documents->markDirtyForRepairOrder($repairOrder);

        $line->refresh();
        $events->record(
            OperationalEventName::EstimateLineAdded,
            $repairOrder,
            actor: $request->user(),
            payload: [
                'line_id' => $line->id,
                'concern_id' => $line->repair_order_concern_id,
                'type' => $line->type->value,
                'subtotal_cents' => $line->subtotal_cents,
                'total_cents' => $line->total_cents,
            ],
        );

        $this->recordRepairOrderEstimateMutation($repairOrder, $request->user());

        // Issued Final Invoice is the billed total - keep it aligned when approved work changes.
        $refreshInvoice->executeIfNeeded(
            $repairOrder->fresh(['concerns', 'lines.concern', 'customer']),
            $request->user(),
            'line_added',
        );

        $fragment = filled($data['repair_order_work_group_id'] ?? null)
            ? 'repair-action-'.($data['repair_order_work_group_id'])
            : 'estimate-lines';

        WorksheetMutationIdempotency::remember($repairOrder, 'line.store', $idempotencyKey, [
            'line_id' => $line->id,
        ]);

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
            ->withFragment($fragment)
            ->with('status', 'Saved')
            ->with('ark_line_id', $line->id)
            ->with(WorksheetContinuity::SESSION_SCOPE, $workflowMoved
                ? WorksheetContinuity::declare(WorksheetContinuity::LINES, WorksheetContinuity::WORKFLOW)
                : WorksheetContinuity::LINES)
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
