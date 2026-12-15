<?php

namespace App\Ark\Operations\WorkTemplates;

/**
 * Deterministic proportional allocation of prepared historical hours across template labor lines.
 * Uses integer hundredths arithmetic to avoid floating-point drift.
 */
final class AllocateHistoricalLaborHours
{
    /**
     * @param  list<float>  $templateHours  labor defaults in template order (nonnegative)
     * @return list<float> allocated hours (2 decimal places), sum equals round(total, 2)
     */
    public function proportionally(array $templateHours, float $totalHours): array
    {
        $totalHundredths = (int) round(max(0, $totalHours) * 100);
        $weightHundredths = array_map(
            static fn (float $h): int => (int) round(max(0.0, $h) * 100),
            $templateHours,
        );
        $weightSum = array_sum($weightHundredths);

        if ($weightHundredths === [] || $weightSum <= 0) {
            return [];
        }

        if (count($weightHundredths) === 1) {
            return [$totalHundredths / 100];
        }

        $rawHundredths = [];
        $floored = [];
        foreach ($weightHundredths as $weight) {
            // Exact rational share in hundredths; keep fractional remainder for largest-remainder.
            $exact = ($totalHundredths * $weight) / $weightSum;
            $floor = (int) floor($exact);
            $rawHundredths[] = $exact;
            $floored[] = $floor;
        }

        $allocatedSum = array_sum($floored);
        $residual = $totalHundredths - $allocatedSum;

        $fractions = [];
        foreach ($rawHundredths as $index => $exact) {
            $fractions[$index] = $exact - $floored[$index];
        }
        arsort($fractions);

        $result = $floored;
        foreach (array_keys($fractions) as $index) {
            if ($residual <= 0) {
                break;
            }
            $result[$index]++;
            $residual--;
        }

        // Exact total guard (should already hold with integer arithmetic).
        $sum = array_sum($result);
        if ($sum !== $totalHundredths && $result !== []) {
            $last = array_key_last($result);
            $result[$last] += ($totalHundredths - $sum);
            if ($result[$last] < 0) {
                $result[$last] = 0;
            }
        }

        return array_map(static fn (int $h): float => round(max(0, $h) / 100, 2), $result);
    }
}
