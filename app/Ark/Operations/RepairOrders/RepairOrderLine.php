<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Parts\DealerQuoteLine;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'legacy_arksms_line_id',
    'repair_order_id',
    'repair_order_concern_id',
    'repair_order_work_group_id',
    'type',
    'system_line_kind',
    'system_line_scope',
    'description',
    'customer_description',
    'customer_description_source',
    'quantity',
    'unit_price_cents',
    'selling_price_basis',
    'part_cost_cents',
    'acquisition_cost_basis',
    'unknown_cost_acknowledged_at',
    'unknown_cost_acknowledged_by_user_id',
    'matrix_suggested_price_cents',
    'parts_pricing_provenance',
    'fitment_status',
    'pricing_mode',
    'pricing_matrix_key',
    'pricing_matrix_name',
    'matrix_applied',
    'vendor_name',
    'vendor_id',
    'part_number',
    'dealer_quote_line_id',
    'parts_cart_source_key',
    'parts_cart_snapshot',
    'is_private',
    'visible_to_advisor',
    'visible_to_technician',
    'visible_to_customer',
    'procurement_state',
    'sourcing_notes',
    'part_source',
    'part_classification',
    'part_warranty_impact',
    'has_core',
    'save_old_part',
    'subtotal_cents',
    'tax_cents',
    'shop_fee_cents',
    'standing_discount_cents',
    'total_cents',
    'financial_treatment',
    'is_overridden',
    'labor_category_key',
    'operation_id',
    'labor_category_name',
    'labor_entered_hours',
    'labor_adjustment',
    'labor_adjustment_factor',
    'labor_adjustment_reason',
    'labor_billed_hours',
    'labor_hours_overridden',
    'labor_override_reason',
    'labor_minimum_applied',
    'labor_rate_cents',
    'policy_resolved_labor_rate_cents',
    'resolved_from_posture',
    'resolved_from_operation_class',
    'labor_policy_id',
    'labor_policy_version',
    'labor_rate_override_reason',
    'labor_rate_overridden_at',
    'labor_rate_overridden_by_user_id',
])]
class RepairOrderLine extends Model
{
    protected $touches = ['repairOrder'];

    protected function casts(): array
    {
        return [
            'type' => RepairOrderLineType::class,
            'customer_description_source' => \App\Ark\Operations\Parts\CustomerDescriptionSource::class,
            'part_source' => PartLineSource::class,
            'part_classification' => PartLineClassification::class,
            'part_warranty_impact' => PartLineWarrantyImpact::class,
            'procurement_state' => PartProcurementState::class,
            'quantity' => 'decimal:2',
            'labor_entered_hours' => 'decimal:2',
            'labor_adjustment_factor' => 'decimal:2',
            'labor_billed_hours' => 'decimal:2',
            'labor_hours_overridden' => 'boolean',
            'labor_minimum_applied' => 'boolean',
            'labor_rate_cents' => 'integer',
            'policy_resolved_labor_rate_cents' => 'integer',
            'labor_policy_id' => 'integer',
            'labor_policy_version' => 'integer',
            'operation_id' => 'integer',
            'labor_rate_overridden_at' => 'datetime',
            'labor_rate_overridden_by_user_id' => 'integer',
            'financial_treatment' => 'array',
            'unit_price_cents' => 'integer',
            'selling_price_basis' => SellingPriceBasis::class,
            'part_cost_cents' => 'integer',
            'acquisition_cost_basis' => AcquisitionCostBasis::class,
            'unknown_cost_acknowledged_at' => 'datetime',
            'unknown_cost_acknowledged_by_user_id' => 'integer',
            'matrix_suggested_price_cents' => 'integer',
            'parts_pricing_provenance' => 'array',
            'fitment_status' => FitmentStatus::class,
            'matrix_applied' => 'boolean',
            'is_private' => 'boolean',
            'visible_to_advisor' => 'boolean',
            'visible_to_technician' => 'boolean',
            'visible_to_customer' => 'boolean',
            'has_core' => 'boolean',
            'save_old_part' => 'boolean',
            'subtotal_cents' => 'integer',
            'tax_cents' => 'integer',
            'shop_fee_cents' => 'integer',
            'standing_discount_cents' => 'integer',
            'total_cents' => 'integer',
            'is_overridden' => 'boolean',
            'legacy_approved_amounts' => 'array',
            'parts_cart_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn (self $line) => LegacyApprovalCeiling::captureBeforeIncrease($line));
    }

    protected function description(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => RepairOrderFreeText::normalize($value),
            set: fn (?string $value): string => RepairOrderFreeText::normalize($value),
        );
    }

    protected function customerDescription(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?string => $value === null ? null : RepairOrderFreeText::normalize($value),
            set: fn (?string $value): ?string => $value === null || trim((string) $value) === ''
                ? null
                : RepairOrderFreeText::normalize($value),
        );
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(\App\Ark\Operations\Vendors\Vendor::class);
    }

    /**
     * A labor rate kept on Warranty or RepairPal work that differs from that program's labor rate,
     * such as a saved-work menu price. The quoted rate stays; staff decide which rate to bill.
     *
     * @return array{quoted_cents: int, program_cents: int, billing: string}|null
     */
    public function programPricingConflict(?ConcernBillingPosture $posture = null): ?array
    {
        $posture ??= $this->relationLoaded('concern') ? $this->concern?->billing_posture : null;

        if ($posture === null
            || ! ($posture->isWarranty() || $posture->isProgramBilling())
            || ! $this->type->isLabor()
            || $this->pricing_mode === 'manual'
            || $this->policy_resolved_labor_rate_cents === null) {
            return null;
        }

        $quotedRateCents = $this->labor_rate_cents !== null
            ? (int) $this->labor_rate_cents
            : (int) $this->unit_price_cents;

        if ($quotedRateCents === (int) $this->policy_resolved_labor_rate_cents) {
            return null;
        }

        return [
            'quoted_cents' => $quotedRateCents,
            'program_cents' => (int) $this->policy_resolved_labor_rate_cents,
            'billing' => $posture->label(),
        ];
    }

    public function concern(): BelongsTo
    {
        return $this->belongsTo(RepairOrderConcern::class, 'repair_order_concern_id');
    }

    public function workGroup(): BelongsTo
    {
        return $this->belongsTo(RepairOrderWorkGroup::class, 'repair_order_work_group_id');
    }

    public function dealerQuoteLine(): BelongsTo
    {
        return $this->belongsTo(DealerQuoteLine::class, 'dealer_quote_line_id');
    }

    public function isPart(): bool
    {
        return $this->type->isPart();
    }

    public function procurementState(): PartProcurementState
    {
        return $this->procurement_state ?? PartProcurementState::None;
    }

    public function procurementStateLabel(): string
    {
        return $this->procurementState()->label($this->part_source);
    }

    public function procurementNextAction(): string
    {
        return $this->procurementState()->nextActionLabel($this->part_source);
    }

    public function isCustomerSupplied(): bool
    {
        return $this->part_source === PartLineSource::CustomerSupplied;
    }

    /**
     * @return list<PartProcurementState>
     */
    public function availableProcurementTransitions(): array
    {
        return PartProcurementTransitions::nextStates($this);
    }

    public function hasUnresolvedProcurement(): bool
    {
        return $this->isPart() && ! $this->procurementState()->isResolved();
    }

    public function procurementPressureLabel(): string
    {
        return $this->procurementState()->pressureLabel($this->part_source);
    }

    public function grossMarginPercentage(): ?string
    {
        if (! $this->isPart() || $this->part_cost_cents === null || $this->unit_price_cents <= 0) {
            return null;
        }

        if ($this->acquisition_cost_basis === AcquisitionCostBasis::Unknown) {
            return null;
        }

        return (string) (int) round((($this->unit_price_cents - $this->part_cost_cents) / $this->unit_price_cents) * 100);
    }

    public function profitabilityIsUnknown(): bool
    {
        return app(BillableWorkReadiness::class)->profitabilityIsUnknown($this);
    }

    public function matrixMarkupPercentage(): ?string
    {
        if (! $this->isPart() || $this->part_cost_cents === null || $this->matrix_suggested_price_cents === null || $this->part_cost_cents <= 0) {
            return null;
        }

        return rtrim(rtrim(number_format((($this->matrix_suggested_price_cents - $this->part_cost_cents) / $this->part_cost_cents) * 100, 2, '.', ''), '0'), '.');
    }

    public function isAllocatedShopFeeRollupLine(): bool
    {
        if ($this->type !== RepairOrderLineType::Fee) {
            return false;
        }

        return in_array(mb_strtolower(trim($this->description)), [
            'shop supplies',
            'shop supply',
            'shop hazmat',
            'shop/haz',
            'shop hazmat fee',
            'shop supplies fee',
            'shop/hazmat',
        ], true);
    }

    public function shouldDisplayOnEstimateWorksheet(): bool
    {
        if (! $this->isAllocatedShopFeeRollupLine()) {
            return true;
        }

        return ! ShopSettings::current()->shop_fee_enabled;
    }

    public function isPrivateNote(): bool
    {
        return $this->type->isNote() && ! $this->isVisibleToCustomer();
    }

    public function isVisibleToAdvisor(): bool
    {
        if (! $this->type->isNote()) {
            return false;
        }

        if ($this->hasExplicitNoteAudience()) {
            return (bool) $this->visible_to_advisor;
        }

        return true;
    }

    public function isVisibleToTechnician(): bool
    {
        if (! $this->type->isNote()) {
            return false;
        }

        if ($this->hasExplicitNoteAudience()) {
            return (bool) $this->visible_to_technician;
        }

        // Legacy staff notes (is_private only) appeared on the tech sheet.
        return true;
    }

    public function isVisibleToCustomer(): bool
    {
        if (! $this->type->isNote()) {
            return true;
        }

        if ($this->hasExplicitNoteAudience()) {
            return (bool) $this->visible_to_customer;
        }

        return ! (bool) $this->is_private;
    }

    public function noteAudience(): NoteAudience
    {
        return new NoteAudience(
            advisor: $this->isVisibleToAdvisor(),
            technician: $this->isVisibleToTechnician(),
            customer: $this->isVisibleToCustomer(),
        );
    }

    private function hasExplicitNoteAudience(): bool
    {
        return (bool) $this->visible_to_advisor
            || (bool) $this->visible_to_technician
            || (bool) $this->visible_to_customer;
    }

    /**
     * Core parts must be saved for return; save without core is allowed.
     *
     * @return array{has_core: bool, save_old_part: bool}
     */
    public static function resolvedPartPullFlags(bool $hasCore, bool $saveOldPart): array
    {
        return [
            'has_core' => $hasCore,
            'save_old_part' => $saveOldPart || $hasCore,
        ];
    }

    /** @return list<string> */
    public function partMetadataLabels(): array
    {
        if (! $this->type->isPart()) {
            return [];
        }

        $labels = [];

        if ($this->part_source === PartLineSource::CustomerSupplied) {
            $labels[] = $this->part_source->label();
        }

        if ($this->part_classification instanceof PartLineClassification) {
            $labels[] = $this->part_classification->label();
        }

        if ($this->part_warranty_impact !== PartLineWarrantyImpact::None) {
            $labels[] = 'Warranty: '.$this->part_warranty_impact->label();
        }

        return $labels;
    }

    /** @return list<string> */
    public function partPullFlagLabels(): array
    {
        if (! $this->type->isPart()) {
            return [];
        }

        $labels = [];

        if ($this->has_core) {
            $labels[] = 'Core';
        }

        if ($this->save_old_part) {
            $labels[] = 'Save';
        }

        return $labels;
    }
}
