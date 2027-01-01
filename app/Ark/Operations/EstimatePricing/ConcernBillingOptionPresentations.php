<?php

namespace App\Ark\Operations\EstimatePricing;

use App\Ark\Operations\Labor\LaborAuthority;
use App\Ark\Operations\RepairOrders\ConcernBillingPosture;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderReadCache;
use App\Ark\Operations\Settings\ShopSettings;

/**
 * Billing option labels, rates, and fee summaries for one repair order.
 * The same presentations are reused for every concern on the page.
 */
final class ConcernBillingOptionPresentations
{
    /**
     * @param  list<array{key: string, label: string, labor_column_key: string}>  $options
     * @return array<string, array{label: string, title: string, rate: string, matrix_name: string, shop_fee_summary: string}>
     */
    public static function forRepairOrder(RepairOrder $repairOrder, ShopSettings $settings, array $options): array
    {
        $keys = [];
        foreach ($options as $option) {
            $keys[] = (string) $option['labor_column_key'];
        }
        $keys[] = ConcernBillingPosture::CustomerPay->value;
        $keys[] = ConcernBillingPosture::Default->value;
        $keys = array_values(array_unique($keys));

        return app(RepairOrderReadCache::class)->remember(
            'concern-billing-presentations:'.$repairOrder->id.':'.implode(',', $keys),
            function () use ($repairOrder, $settings, $keys): array {
                $presentations = [];
                $category = (string) $settings->defaultLaborCategory()['key'];
                $labor = app(LaborAuthority::class);

                foreach ($keys as $laborColumn) {
                    $posture = ConcernBillingPosture::tryFrom($laborColumn)
                        ?? ConcernBillingPosture::fromStored($settings->customLaborBillingClass($laborColumn)['base_posture'] ?? null);
                    $presentation = $settings->billingPostureOptionPresentation($posture, $repairOrder);
                    $presentation['rate'] = number_format(
                        $labor->policyRateCentsFor(
                            $category,
                            $laborColumn === ConcernBillingPosture::CustomerPay->value
                                ? ConcernBillingPosture::Default
                                : $laborColumn,
                            $settings,
                        ) / 100,
                        2,
                        '.',
                        '',
                    );
                    $presentations[$laborColumn] = $presentation;
                }

                return $presentations;
            },
        );
    }

    /**
     * @param  array<string, array{label: string, title: string, rate: string, matrix_name: string, shop_fee_summary: string}>  $presentations
     * @return array{label: string, title: string, rate: string, matrix_name: string, shop_fee_summary: string}
     */
    public static function forLaborColumn(
        array $presentations,
        string $laborColumn,
        RepairOrder $repairOrder,
        ShopSettings $settings,
    ): array {
        if (isset($presentations[$laborColumn])) {
            return $presentations[$laborColumn];
        }

        return self::forRepairOrder($repairOrder, $settings, [[
            'key' => $laborColumn,
            'label' => $laborColumn,
            'labor_column_key' => $laborColumn,
        ]])[$laborColumn];
    }
}
