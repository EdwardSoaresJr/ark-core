<?php

namespace App\Ark\Operations\WorkTemplates;

/**
 * Deterministic proportional allocation of prepared historical hours across template labor lines.
 */
final class AllocateHistoricalLaborHours
{
    /**
     * @param  list<float>  $templateHours  positive labor defaults in template order
     * @return list<float> allocated hours (2 decimal places), sum equals round(total, 2)
     */
    public function proportionally(array $templateHours, float $totalHours): array
    {
        $totalHours = round(max(0, $totalHours), 2);
        $weights = array_map(static fn (float $h): float => max(0.0, $h), $templateHours);
        $weightSum = array_sum($weights);

        if ($weights === [] || $weightSum <= 0.0) {
            return [];
        }

        if (count($weights) === 1) {
            return [$totalHours];
        }

        $raw = [];
        foreach ($weights as $weight) {
            $raw[] = $totalHours * ($weight / $weightSum);
        }

        $floored = array_map(static fn (float $h): float => floor($h * 100) / 100, $raw);
        $allocatedSum = array_sum($floored);
        $residualCents = (int) round(($totalHours - $allocatedSum) * 100);

        // Largest remainder: give leftover hundredths to lines with largest fractional parts.
        $fractions = [];
        foreach ($raw as $index => $value) {
            $fractions[$index] = $value - $floored[$index];
        }
        arsort($fractions);

        $result = $floored;
        foreach (array_keys($fractions) as $index) {
            if ($residualCents <= 0) {
                break;
            }
            $result[$index] = round($result[$index] + 0.01, 2);
            $residualCents--;
        }

        // Guard exact total (floating noise).
        $sum = round(array_sum($result), 2);
        if ($sum !== $totalHours && $result !== []) {
            $last = array_key_last($result);
            $result[$last] = round($result[$last] + ($totalHours - $sum), 2);
            if ($result[$last] < 0) {
                $result[$last] = 0.0;
            }
        }

        return array_map(static fn (float $h): float => round(max(0.0, $h), 2), $result);
    }
}
