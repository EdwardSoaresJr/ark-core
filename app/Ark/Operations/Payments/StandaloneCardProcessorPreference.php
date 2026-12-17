<?php

namespace App\Ark\Operations\Payments;

use RuntimeException;

final class StandaloneCardProcessorPreference implements CardProcessorPreference
{
    public function current(): array
    {
        return [
            'available' => false,
            'preferred' => null,
            'preferred_label' => null,
            'recommended' => 'ark_pay',
            'recommended_label' => 'ARK Pay',
            'choices' => [],
        ];
    }

    public function choose(string $choice): void
    {
        throw new RuntimeException('Card processor preference is available only when card processing is connected.');
    }
}
