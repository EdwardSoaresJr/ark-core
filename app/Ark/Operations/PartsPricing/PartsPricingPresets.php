<?php

namespace App\Ark\Operations\PartsPricing;

/**
 * Named starting curves. Loading a preset never activates it.
 * Shop-specific acceptance examples stay presets, not calculator defaults.
 */
final class PartsPricingPresets
{
    public const LUGSNPLUGS_RECOMMENDED = 'lugsnplugs-recommended';

    /**
     * @return array<string, array{key: string, name: string, points: list<array{cost: string, sell: string}>}>
     */
    public static function all(): array
    {
        return [
            self::LUGSNPLUGS_RECOMMENDED => [
                'key' => self::LUGSNPLUGS_RECOMMENDED,
                'name' => 'Recommended progressive curve',
                'points' => [
                    ['cost' => '0.00', 'sell' => '0.00'],
                    ['cost' => '1.00', 'sell' => '4.00'],
                    ['cost' => '2.00', 'sell' => '7.00'],
                    ['cost' => '5.00', 'sell' => '14.00'],
                    ['cost' => '10.00', 'sell' => '24.00'],
                    ['cost' => '25.00', 'sell' => '52.00'],
                    ['cost' => '50.00', 'sell' => '98.00'],
                    ['cost' => '100.00', 'sell' => '185.00'],
                    ['cost' => '200.00', 'sell' => '355.00'],
                    ['cost' => '500.00', 'sell' => '795.00'],
                    ['cost' => '1000.00', 'sell' => '1480.00'],
                    ['cost' => '2500.00', 'sell' => '3500.00'],
                    ['cost' => '5000.00', 'sell' => '6800.00'],
                ],
            ],
        ];
    }

    /**
     * @return array{key: string, name: string, points: list<array{cost: string, sell: string}>}|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
