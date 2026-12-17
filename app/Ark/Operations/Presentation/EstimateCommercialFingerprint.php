<?php

namespace App\Ark\Operations\Presentation;

/**
 * Canonical fingerprint of the customer-visible commercial revision.
 * Volatile timestamps, actor display, and delivery facts are excluded.
 */
final class EstimateCommercialFingerprint
{
    /** @var list<string> */
    private const VOLATILE_KEYS = [
        'generated_at',
        'generated_at_display',
        'generated_by',
        'refreshed_at',
        'pdf_refreshed_at',
        'needs_pdf_refresh',
        'pdf_content_fingerprint',
        'pdf_approval_presentation',
        'communication_events',
        'timeline',
        'last_viewed_at',
        'presented_at',
        'presented_by',
        'presentation_revision_id',
        'presentation_fingerprint',
    ];

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function hash(array $snapshot): string
    {
        return hash('sha256', $this->canonicalJson($this->commercialPayload($snapshot)));
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public function commercialPayload(array $snapshot): array
    {
        $payload = [
            'customer' => $this->party($snapshot['customer'] ?? []),
            'vehicle' => $this->vehicle($snapshot['vehicle'] ?? []),
            'tax_profile' => $snapshot['tax_profile'] ?? null,
            'commercial_pricing_profile' => $this->withoutPrivatePricing($snapshot['commercial_pricing_profile'] ?? null),
            'concerns' => $this->concerns($snapshot['concerns'] ?? []),
            'totals' => $this->totals($snapshot['totals'] ?? []),
            'standing_discount' => $snapshot['standing_discount'] ?? $snapshot['discounts'] ?? null,
            'shop_fees' => $snapshot['shop_fees'] ?? $snapshot['fees'] ?? null,
            'currency' => 'USD',
            'rounding' => 'HALF_UP',
        ];

        return $this->canonicalize($payload);
    }

    /**
     * @param  mixed  $value
     */
    private function canonicalJson(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_is_list($value);
        $normalized = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array($key, self::VOLATILE_KEYS, true)) {
                continue;
            }

            $normalized[$key] = $this->canonicalize($item);
        }

        if (! $isList) {
            ksort($normalized);
        }

        return $normalized;
    }

    /**
     * @param  mixed  $customer
     * @return array<string, mixed>
     */
    private function party(mixed $customer): array
    {
        if (! is_array($customer)) {
            return [];
        }

        return [
            'name' => $customer['name'] ?? $customer['display_name'] ?? null,
            'customer_type' => $customer['customer_type'] ?? null,
        ];
    }

    /**
     * @param  mixed  $vehicle
     * @return array<string, mixed>
     */
    private function vehicle(mixed $vehicle): array
    {
        if (! is_array($vehicle)) {
            return [];
        }

        return [
            'display_name' => $vehicle['display_name'] ?? null,
            'year' => $vehicle['year'] ?? null,
            'make' => $vehicle['make'] ?? null,
            'model' => $vehicle['model'] ?? null,
            'plate' => $vehicle['plate'] ?? null,
            'vin' => $vehicle['vin'] ?? null,
        ];
    }

    /**
     * @param  mixed  $profile
     * @return mixed
     */
    private function withoutPrivatePricing(mixed $profile): mixed
    {
        if (! is_array($profile)) {
            return $profile;
        }

        unset(
            $profile['cost'],
            $profile['markup'],
            $profile['gross_profit'],
            $profile['technician_compensation'],
        );

        return $profile;
    }

    /**
     * @param  mixed  $concerns
     * @return list<array<string, mixed>>
     */
    private function concerns(mixed $concerns): array
    {
        if (! is_array($concerns)) {
            return [];
        }

        $rows = [];
        foreach ($concerns as $concern) {
            if (! is_array($concern)) {
                continue;
            }

            $rows[] = [
                'id' => (int) ($concern['id'] ?? 0),
                'summary' => $concern['summary'] ?? null,
                'customer_states' => $concern['customer_states'] ?? null,
                'findings' => $concern['findings'] ?? null,
                'recommendation' => $concern['recommendation'] ?? $concern['recommendation_text'] ?? null,
                'customer_visible_notes' => $concern['customer_visible_notes'] ?? $concern['customer_notes'] ?? null,
                'subtotal_cents' => (int) ($concern['subtotal_cents'] ?? 0),
                'total_cents' => (int) ($concern['total_cents'] ?? $concern['subtotal_cents'] ?? 0),
                'lines' => $this->lines($concern['lines'] ?? []),
                'work_groups' => $this->workGroups($concern['work_groups'] ?? []),
            ];
        }

        usort($rows, fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $rows;
    }

    /**
     * @param  mixed  $groups
     * @return list<array<string, mixed>>
     */
    private function workGroups(mixed $groups): array
    {
        if (! is_array($groups)) {
            return [];
        }

        $rows = [];
        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }

            $rows[] = [
                'id' => $group['id'] ?? null,
                'name' => $group['name'] ?? $group['title'] ?? null,
                'lines' => $this->lines($group['lines'] ?? []),
            ];
        }

        return $rows;
    }

    /**
     * @param  mixed  $lines
     * @return list<array<string, mixed>>
     */
    private function lines(mixed $lines): array
    {
        if (! is_array($lines)) {
            return [];
        }

        $rows = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }

            $rows[] = [
                'id' => (int) ($line['id'] ?? 0),
                'type' => $line['type'] ?? null,
                'description' => $line['customer_description'] ?? $line['description'] ?? null,
                'quantity' => (string) ($line['quantity'] ?? ''),
                'displayed_hours' => $line['displayed_hours'] ?? $line['hours'] ?? $line['labor_hours'] ?? null,
                'unit_price_cents' => (int) ($line['unit_price_cents'] ?? 0),
                'subtotal_cents' => (int) ($line['subtotal_cents'] ?? $line['line_total_cents'] ?? 0),
                'standing_discount_cents' => (int) ($line['standing_discount_cents'] ?? 0),
                'shop_fee_cents' => (int) ($line['shop_fee_cents'] ?? 0),
                'tax_cents' => (int) ($line['tax_cents'] ?? 0),
                'total_cents' => (int) ($line['total_cents'] ?? 0),
                'package' => $line['package'] ?? $line['package_key'] ?? null,
                'sublet' => $line['sublet'] ?? null,
            ];
        }

        usort($rows, fn (array $left, array $right): int => $left['id'] <=> $right['id']);

        return $rows;
    }

    /**
     * @param  mixed  $totals
     * @return array<string, mixed>
     */
    private function totals(mixed $totals): array
    {
        if (! is_array($totals)) {
            return [];
        }

        return [
            'subtotal_cents' => (int) ($totals['subtotal_cents'] ?? $totals['subtotal_before_tax_cents'] ?? 0),
            'discount_cents' => (int) ($totals['discount_cents'] ?? $totals['standing_discount_cents'] ?? 0),
            'shop_fee_cents' => (int) ($totals['shop_fee_cents'] ?? $totals['fees_cents'] ?? $totals['allocated_shop_fees_cents'] ?? 0),
            'tax_cents' => (int) ($totals['tax_cents'] ?? 0),
            'total_cents' => (int) ($totals['total_cents'] ?? 0),
        ];
    }
}
