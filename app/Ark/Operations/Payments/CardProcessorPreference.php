<?php

namespace App\Ark\Operations\Payments;

/**
 * Shop choice of the processor used for a new card payment.
 * Standalone Core has no hosted processor preference.
 */
interface CardProcessorPreference
{
    /**
     * @return array{
     *   available: bool,
     *   preferred: ?string,
     *   preferred_label: ?string,
     *   recommended: string,
     *   recommended_label: string,
     *   choices: list<array{id: string, label: string, available: bool, recommended: bool}>
     * }
     */
    public function current(): array;

    public function choose(string $choice): void;
}
