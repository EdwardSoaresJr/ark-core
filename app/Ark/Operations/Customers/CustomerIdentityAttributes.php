<?php

declare(strict_types=1);

namespace App\Ark\Operations\Customers;

use App\Ark\Operations\Leads\LeadContactNameParser;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Shared Individual vs Business field rules. Billing class stays independent.
 */
final class CustomerIdentityAttributes
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $intake = false): array
    {
        return [
            'identity_type' => ['nullable', Rule::enum(CustomerIdentityType::class)],
            'business_name' => ['nullable', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
        ] + ($intake ? [] : []);
    }

    public static function afterValidation(): \Closure
    {
        return function (Validator $validator): void {
            $data = $validator->getData();
            $type = CustomerIdentityType::tryFrom((string) ($data['identity_type'] ?? ''))
                ?? CustomerIdentityType::Individual;

            if ($type === CustomerIdentityType::Business) {
                if (! filled(trim((string) ($data['business_name'] ?? '')))) {
                    $validator->errors()->add('business_name', 'Enter the business name.');
                }

                return;
            }

            if (! filled(trim((string) ($data['first_name'] ?? '')))) {
                $validator->errors()->add('first_name', 'Enter a first name.');
            }

            $intake = filter_var($data['intake'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $intake && ! filled(trim((string) ($data['last_name'] ?? '')))) {
                $validator->errors()->add('last_name', 'Enter a last name.');
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        $type = CustomerIdentityType::tryFrom((string) ($data['identity_type'] ?? ''))
            ?? CustomerIdentityType::Individual;
        $data['identity_type'] = $type->value;

        if ($type === CustomerIdentityType::Business) {
            $business = trim((string) ($data['business_name'] ?? ''));
            $data['business_name'] = $business !== '' ? $business : null;
            $data['first_name'] = '';
            $data['last_name'] = $business !== '' ? $business : 'Business';

            return $data;
        }

        $data['business_name'] = null;
        $data['first_name'] = trim((string) ($data['first_name'] ?? ''));
        $data['last_name'] = LeadContactNameParser::normalizeLastName($data['last_name'] ?? null);

        return $data;
    }
}
