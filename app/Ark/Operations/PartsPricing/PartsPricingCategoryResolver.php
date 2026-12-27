<?php

namespace App\Ark\Operations\PartsPricing;

use App\Ark\Operations\EstimatePricing\RepairOrderPricingContext;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;

/**
 * Resolves an automatic part price from the assigned matrix, then an active
 * category policy when one applies. Unconfigured categories keep matrix prices.
 */
class PartsPricingCategoryResolver
{
    public function __construct(
        private readonly PartsPricingCalculator $calculator,
        private readonly PartsPricingCommodityClassifier $classifier,
    ) {}

    /**
     * @param  array<string, mixed>  $assignedMatrix
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>|null
     */
    public function suggest(
        int $costCents,
        array $assignedMatrix,
        ?string $description = null,
        array $metadata = [],
        ?RepairOrder $repairOrder = null,
        ?ShopSettings $settings = null,
    ): ?array {
        $settings ??= ShopSettings::current();
        $policies = $this->policiesFor($repairOrder, $settings);
        $classified = $this->classifier->classify(
            isset($assignedMatrix['key']) ? (string) $assignedMatrix['key'] : null,
            $description,
            $metadata,
            $policies ?? [],
        );

        $matrix = $assignedMatrix;
        $applied = false;
        $policy = null;

        if (is_array($policies) && ($assignedMatrix['key'] ?? null) !== 'warranty-no-markup') {
            $policy = PartsPricingCategoryCatalog::keyed($policies)[$classified['category']] ?? null;
            if (is_array($policy) && ($policy['archived'] ?? false) !== true && PartsPricingCategoryCatalog::appliesOverlay($policy) && $this->confidenceApplies($classified, $policy)) {
                if (($policy['policy'] ?? '') === PartsPricingCategoryCatalog::POLICY_PRESERVE_HISTORICAL) {
                    $policy = null;
                } else {
                    $matrix = PartsPricingCategoryCatalog::calculatorMatrix($policy, $assignedMatrix);
                    $applied = true;
                }
            }
        }

        $suggestion = $this->calculator->suggest($costCents, $matrix);
        if ($suggestion === null) {
            return null;
        }

        return [
            ...$suggestion,
            'category' => $classified['category'],
            'category_confidence' => $classified['confidence'],
            'category_policy_applied' => $applied,
            'category_policy' => $applied ? ($policy['policy'] ?? null) : PartsPricingCategoryCatalog::POLICY_INHERIT,
        ];
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    public function policiesFor(?RepairOrder $repairOrder, ShopSettings $settings): ?array
    {
        if ($repairOrder === null) {
            return $settings->categoryPolicies();
        }

        $context = RepairOrderPricingContext::for($repairOrder, $settings);
        $stamped = is_array($repairOrder->commercial_pricing_profile) && $repairOrder->commercial_pricing_profile !== [];

        if ($stamped) {
            return $context->commercialProfile()?->partsCategoryPolicies;
        }

        return $settings->categoryPolicies();
    }

    /**
     * @param  array{category: string, confidence: string, reason: string}  $classified
     * @param  array<string, mixed>  $policy
     */
    private function confidenceApplies(array $classified, array $policy): bool
    {
        if (in_array($classified['confidence'], ['matrix', 'structured', 'high'], true)) {
            return $classified['category'] !== PartsPricingCommodityClassifier::UNCLASSIFIED;
        }

        return $classified['confidence'] === 'low' && ($policy['include_low_confidence'] ?? false) === true;
    }
}
