<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use Illuminate\Validation\Rule;

/** Validation rules shared by the directory forms and the inline JSON creates. */
final class DirectoryInput
{
    /** @return array<string, mixed> */
    public static function endpointRules(): array
    {
        return [
            'endpoints' => ['nullable', 'array', 'max:30'],
            'endpoints.*.channel' => ['nullable', Rule::in(EndpointChannel::values())],
            'endpoints.*.label' => ['nullable', 'string', 'max:40'],
            'endpoints.*.value' => ['nullable', 'string', 'max:255'],
            'endpoints.*.is_primary' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function organizationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['nullable', Rule::in(OrganizationKind::values())],
            'website' => ['nullable', 'string', 'max:255'],
            'account_reference' => ['nullable', 'string', 'max:120'],
            'tags' => ['nullable'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            ...self::endpointRules(),
        ];
    }

    /** @return array<string, mixed> */
    public static function personRules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'tags' => ['nullable'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'organization_id' => ['nullable', 'integer', 'exists:directory_organizations,id'],
            'title' => ['nullable', 'string', 'max:120'],
            ...self::endpointRules(),
        ];
    }
}
