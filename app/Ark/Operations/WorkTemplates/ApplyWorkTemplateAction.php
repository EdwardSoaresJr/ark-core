<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\EstimatePricing\LaborRateOverrideReason;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\RefreshCustomerInvoiceAction;
use App\Ark\Operations\Parts\CustomerPartDescriptionAttributes;
use App\Ark\Operations\RepairOrders\AcquisitionCostBasis;
use App\Ark\Operations\RepairOrders\AssignRepairActionOwnerAction;
use App\Ark\Operations\RepairOrders\FitmentStatus;
use App\Ark\Operations\RepairOrders\NoteAudience;
use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RecommendationPriority;
use App\Ark\Operations\RepairOrders\RecordsRepairOrderEstimateMutation;
use App\Ark\Operations\RepairOrders\RepairActionOwnerType;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use App\Ark\Operations\RepairOrders\RepairOrderLifecycleTransition;
use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\RepairOrders\RepairOrderLineLaborInput;
use App\Ark\Operations\RepairOrders\RepairOrderLinePricing;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\RepairOrderWorkflowStatus;
use App\Ark\Operations\RepairOrders\RepairOrderWorkGroup;
use App\Ark\Operations\RepairOrders\SellingPriceBasis;
use App\Ark\Operations\Settings\ShopSettings;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Authors a Repair Action + ordinary lines from a Work Template, then detaches.
 * Template edit/retire after apply must never rewrite the RO.
 */
final class ApplyWorkTemplateAction
{
    use RecordsRepairOrderEstimateMutation;

    public function __construct(
        private readonly RepairOrderLinePricing $pricing,
        private readonly EstimateTotalsCalculator $calculator,
        private readonly EstimateDocumentService $documents,
        private readonly OperationalEventRecorder $events,
        private readonly RepairOrderLifecycleTransition $lifecycle,
        private readonly RefreshCustomerInvoiceAction $refreshInvoice,
        private readonly CustomerPartDescriptionAttributes $customerDescriptions,
    ) {}

    /**
     * @param  array{tier: string, hours_by_template_line_id: array<int, float>}|null  $laborOverride
     * @return array{work_group: RepairOrderWorkGroup, concern: RepairOrderConcern, line_ids: list<int>}
     */
    public function handle(
        RepairOrder $repairOrder,
        WorkTemplate $template,
        User $actor,
        ?RepairOrderConcern $attachToConcern = null,
        ?array $laborOverride = null,
        ?RecommendationIntent $newConcernIntent = null,
        ?RecommendationPriority $newConcernPriority = null,
        ?bool $newConcernInformationOnly = null,
        bool $acknowledgeUnknownPartCosts = false,
    ): array {
        $repairOrder->ensureOpenForEditing();

        if ($template->isRetired()) {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job has been retired.',
            ]);
        }

        $template->loadMissing('lines');

        if ($template->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job has no labor, parts, or fees to add.',
            ]);
        }

        foreach ($template->lines as $line) {
            if (! in_array($line->type, [
                RepairOrderLineType::Labor,
                RepairOrderLineType::Part,
                RepairOrderLineType::Fee,
                RepairOrderLineType::Note,
            ], true)) {
                throw new RuntimeException('Work templates may only author labor, part, fee, or note lines.');
            }
        }

        return DB::transaction(function () use ($repairOrder, $template, $actor, $attachToConcern, $laborOverride, $newConcernIntent, $newConcernPriority, $newConcernInformationOnly, $acknowledgeUnknownPartCosts): array {
            $repairOrder->loadMissing('customer');

            if ($attachToConcern !== null) {
                abort_unless((int) $attachToConcern->repair_order_id === (int) $repairOrder->id, 404);
                $concern = $attachToConcern;
            } else {
                $position = ((int) $repairOrder->concerns()->max('position')) + 1;
                $informationOnly = $newConcernInformationOnly ?? $template->isInformationOnly();
                $priority = $newConcernPriority ?? $template->recommendationPriority();

                if ($newConcernPriority instanceof RecommendationPriority) {
                    $informationOnly = false;
                }

                if ($informationOnly) {
                    $priority = null;
                }

                $semantic = $newConcernIntent ?? $template->recommendationIntent();
                $concern = RepairOrderConcern::query()->create([
                    'repair_order_id' => $repairOrder->id,
                    'summary' => $template->title,
                    'disposition' => RepairOrderConcernDisposition::Recommended,
                    ...RepairOrderConcern::inheritedBillingAttributes(),
                    'recommendation_intent' => $semantic?->value,
                    'recommendation_priority' => $priority?->value,
                    'information_only' => $informationOnly,
                    'position' => max(1, $position),
                ]);
            }

            $workGroup = $concern->workGroups()->create([
                'title' => $template->title,
                'position' => ((int) $concern->workGroups()->max('position')) + 1,
                'owner_type' => RepairActionOwnerType::Technician,
                'owner_user_id' => null,
                'created_from_template_id' => $template->id,
            ]);

            app(AssignRepairActionOwnerAction::class)->seedFromPrimaryTechnician(
                $workGroup,
                $repairOrder,
                $actor,
            );

            $lineIds = [];
            $settings = ShopSettings::current();
            $laborDefaults = $settings->laborDefaultsForConcern($concern->billing_posture, $repairOrder->customer);

            foreach ($template->lines as $blueprint) {
                $line = $this->createLineFromBlueprint(
                    $repairOrder,
                    $concern,
                    $workGroup,
                    $blueprint,
                    $laborDefaults,
                    $laborOverride,
                    $actor,
                    $acknowledgeUnknownPartCosts,
                );
                $lineIds[] = $line->id;

                $this->events->record(
                    OperationalEventName::EstimateLineAdded,
                    $repairOrder,
                    actor: $actor,
                    payload: [
                        'line_id' => $line->id,
                        'concern_id' => $line->repair_order_concern_id,
                        'type' => $line->type->value,
                        'subtotal_cents' => $line->subtotal_cents,
                        'total_cents' => $line->total_cents,
                        'from_work_template_id' => $template->id,
                        ...(($conflict = $line->programPricingConflict($concern->billing_posture)) !== null
                            ? ['program_price_conflict' => $conflict]
                            : []),
                        ...($blueprint->type->isLabor() && $laborOverride !== null
                            ? [
                                'labor_source' => 'historical_recall',
                                'historical_match_tier' => $laborOverride['tier'],
                                'historical_hours' => $laborOverride['hours_by_template_line_id'][(int) $blueprint->id] ?? null,
                            ]
                            : []),
                    ],
                );
            }

            if (filled($template->internal_note)) {
                $noteData = [
                    'type' => RepairOrderLineType::Note->value,
                    'description' => $template->internal_note,
                    'quantity' => '1.00',
                    'repair_order_concern_id' => $concern->id,
                    'repair_order_work_group_id' => $workGroup->id,
                    'visible_to_advisor' => true,
                    'visible_to_technician' => true,
                    'visible_to_customer' => false,
                ];
                $pricingAttributes = $this->pricing->attributesFor($noteData, $repairOrder);
                $note = $repairOrder->lines()->create([
                    'repair_order_concern_id' => $concern->id,
                    'repair_order_work_group_id' => $workGroup->id,
                    'type' => RepairOrderLineType::Note,
                    'description' => $template->internal_note,
                    'quantity' => '1.00',
                    'unit_price_cents' => 0,
                    'part_cost_cents' => null,
                    'matrix_suggested_price_cents' => null,
                    'pricing_mode' => null,
                    'pricing_matrix_key' => null,
                    'pricing_matrix_name' => null,
                    'matrix_applied' => false,
                    'vendor_name' => null,
                    'part_number' => null,
                    'sourcing_notes' => null,
                    'has_core' => false,
                    'save_old_part' => false,
                    'is_overridden' => false,
                    'subtotal_cents' => 0,
                    ...NoteAudience::fromLegacyPrivate(true)->persistenceAttributes(),
                    ...RepairOrderLineLaborInput::persistenceAttributes($pricingAttributes),
                ]);
                $lineIds[] = $note->id;
            }

            $this->calculator->recalculateRepairOrder($repairOrder);

            if (RepairOrderWorkflowStatus::from($repairOrder->status)->is(RepairOrderStatus::Draft)) {
                $this->lifecycle->move($repairOrder, RepairOrderStatus::Estimate, $actor);
            }

            $this->documents->markDirtyForRepairOrder($repairOrder);
            $this->recordRepairOrderEstimateMutation($repairOrder, $actor);
            $this->refreshInvoice->executeIfNeeded(
                $repairOrder->fresh(['concerns', 'lines.concern', 'customer']),
                $actor,
                'saved_work_applied',
            );

            return [
                'work_group' => $workGroup->fresh(),
                'concern' => $concern->fresh(),
                'line_ids' => $lineIds,
            ];
        });
    }

    /**
     * @param  array{category_key: string, rate: string}|array<string, mixed>  $laborDefaults
     * @param  array{tier: string, hours_by_template_line_id: array<int, float>}|null  $laborOverride
     */
    private function createLineFromBlueprint(
        RepairOrder $repairOrder,
        RepairOrderConcern $concern,
        RepairOrderWorkGroup $workGroup,
        WorkTemplateLine $blueprint,
        array $laborDefaults,
        ?array $laborOverride,
        User $actor,
        bool $acknowledgeUnknownPartCosts,
    ): RepairOrderLine {
        $type = $blueprint->type;
        $quantity = (string) $blueprint->quantity;

        $data = [
            'type' => $type->value,
            'description' => $blueprint->description,
            'quantity' => $quantity,
            'repair_order_concern_id' => $concern->id,
            'repair_order_work_group_id' => $workGroup->id,
        ];

        $acquisitionCostBasis = AcquisitionCostBasis::NotApplicable;
        $sellingPriceBasis = SellingPriceBasis::Established;
        $fitmentStatus = FitmentStatus::NotApplicable;
        $unknownCostAcknowledgedAt = null;
        $unknownCostAcknowledgedBy = null;

        if ($type->isLabor()) {
            $allocated = $laborOverride['hours_by_template_line_id'][(int) $blueprint->id] ?? null;
            if ($allocated !== null) {
                $quantity = number_format((float) $allocated, 2, '.', '');
                // Preserve exact prepared hundredths — shop category rounding must not rewrite I0 totals.
                $data['labor_hours_overridden'] = true;
                $data['labor_override_reason'] = 'historical_work_recall';
            }
            $data['labor_entered_hours'] = $quantity;
            $data['labor_category_key'] = $laborDefaults['category_key'] ?? null;
            $data['labor_adjustment'] = 'normal';
            $data['quantity'] = $quantity;
            if ($blueprint->unit_price_cents !== null) {
                $data['unit_price'] = number_format($blueprint->unit_price_cents / 100, 2, '.', '');
            }
            $sellingPriceBasis = SellingPriceBasis::Established;
        } elseif ($type->isPart()) {
            if ($blueprint->part_cost_cents !== null) {
                $data['part_cost'] = number_format($blueprint->part_cost_cents / 100, 2, '.', '');
                $acquisitionCostBasis = $blueprint->part_cost_cents === 0
                    ? AcquisitionCostBasis::IntentionalZero
                    : AcquisitionCostBasis::Verified;
            } else {
                // Keep cost unknown — do not coerce to zero COGS.
                $acquisitionCostBasis = AcquisitionCostBasis::Unknown;
            }

            if ($blueprint->unit_price_cents !== null) {
                $data['pricing_mode'] = 'manual';
                $data['unit_price'] = number_format($blueprint->unit_price_cents / 100, 2, '.', '');
                $data['unit_price_override'] = true;
                $sellingPriceBasis = $blueprint->unit_price_cents === 0
                    ? SellingPriceBasis::IntentionalZero
                    : SellingPriceBasis::Established;
            } else {
                $data['pricing_mode'] = $concern->billing_posture->prefersManualPartPricing() ? 'manual' : 'matrix';
                // Unresolved sell: do not submit a fake 0 as intentional priced sell.
                $data['unit_price'] = null;
                $sellingPriceBasis = SellingPriceBasis::Unresolved;
            }

            $fitmentStatus = FitmentStatus::Unknown;

            if ($acquisitionCostBasis === AcquisitionCostBasis::Unknown
                && $sellingPriceBasis === SellingPriceBasis::Established
                && $acknowledgeUnknownPartCosts) {
                $unknownCostAcknowledgedAt = now();
                $unknownCostAcknowledgedBy = $actor->id;
            }
        } elseif ($type === RepairOrderLineType::Fee) {
            $cents = $blueprint->unit_price_cents ?? 0;
            $data['unit_price'] = number_format($cents / 100, 2, '.', '');
            $data['quantity'] = $quantity !== '' ? $quantity : '1.00';
            $sellingPriceBasis = $cents === 0
                ? SellingPriceBasis::IntentionalZero
                : SellingPriceBasis::Established;
        } elseif ($type->isNote()) {
            $data['visible_to_advisor'] = true;
            $data['visible_to_technician'] = true;
            $data['visible_to_customer'] = true;
            $data['quantity'] = '1.00';
        }

        $data = $type->applyInputDefaults($data);
        $pricingAttributes = $this->pricing->attributesFor($data, $repairOrder);
        $resolvedQuantity = $pricingAttributes['quantity'] ?? $data['quantity'];
        $customerDescription = $type->isPart()
            ? $this->customerDescriptions->forCreate((string) $blueprint->description)
            : [
                'customer_description' => null,
                'customer_description_source' => null,
            ];

        if ($type->isLabor() && $blueprint->unit_price_cents !== null) {
            $pricingAttributes['unit_price_cents'] = $blueprint->unit_price_cents;
            $pricingAttributes['labor_rate_cents'] = $blueprint->unit_price_cents;
            $pricingAttributes['labor_rate_override_reason'] = LaborRateOverrideReason::MenuOrPackage->value;
        }

        if ($type->isPart()) {
            if ($blueprint->part_cost_cents !== null) {
                $pricingAttributes['part_cost_cents'] = $blueprint->part_cost_cents;
            } else {
                $pricingAttributes['part_cost_cents'] = null;
            }
            if ($blueprint->unit_price_cents !== null) {
                $pricingAttributes['unit_price_cents'] = $blueprint->unit_price_cents;
                $pricingAttributes['pricing_mode'] = 'manual';
            } elseif ($sellingPriceBasis === SellingPriceBasis::Unresolved) {
                // Persist 0 cents with unresolved basis — not intentional free part.
                $pricingAttributes['unit_price_cents'] = 0;
                $pricingAttributes['matrix_applied'] = false;
            }
        }

        if ($type === RepairOrderLineType::Fee && $blueprint->unit_price_cents !== null) {
            $pricingAttributes['unit_price_cents'] = $blueprint->unit_price_cents;
        }

        $unitPriceCents = (int) ($pricingAttributes['unit_price_cents'] ?? 0);

        return $repairOrder->lines()->create([
            'repair_order_concern_id' => $concern->id,
            'repair_order_work_group_id' => $workGroup->id,
            'type' => $type,
            'description' => $blueprint->description,
            'customer_description' => $customerDescription['customer_description'],
            'customer_description_source' => $customerDescription['customer_description_source'],
            'quantity' => $resolvedQuantity,
            'unit_price_cents' => $unitPriceCents,
            'selling_price_basis' => $sellingPriceBasis->value,
            'part_cost_cents' => $pricingAttributes['part_cost_cents'],
            'acquisition_cost_basis' => $acquisitionCostBasis->value,
            'unknown_cost_acknowledged_at' => $unknownCostAcknowledgedAt,
            'unknown_cost_acknowledged_by_user_id' => $unknownCostAcknowledgedBy,
            'matrix_suggested_price_cents' => $pricingAttributes['matrix_suggested_price_cents'],
            'pricing_mode' => $pricingAttributes['pricing_mode'],
            'pricing_matrix_key' => $pricingAttributes['pricing_matrix_key'],
            'pricing_matrix_name' => $pricingAttributes['pricing_matrix_name'],
            'matrix_applied' => $pricingAttributes['matrix_applied'],
            'parts_pricing_provenance' => $pricingAttributes['parts_pricing_provenance'] ?? null,
            'vendor_name' => $pricingAttributes['vendor_name'],
            'part_number' => $pricingAttributes['part_number'],
            'fitment_status' => $fitmentStatus->value,
            'sourcing_notes' => $pricingAttributes['sourcing_notes'],
            'has_core' => false,
            'save_old_part' => false,
            'is_overridden' => $pricingAttributes['is_overridden'],
            'subtotal_cents' => $this->calculator->lineTotalCents($resolvedQuantity, $unitPriceCents),
            ...($type->isNote()
                ? NoteAudience::fromLegacyPrivate(false)->persistenceAttributes()
                : NoteAudience::none()->persistenceAttributes()),
            ...RepairOrderLineLaborInput::persistenceAttributes($pricingAttributes),
        ]);
    }
}
