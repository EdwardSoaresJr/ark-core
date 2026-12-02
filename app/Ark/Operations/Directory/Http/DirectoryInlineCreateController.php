<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Create from inside another workflow (for example a warranty company or adjuster picked on a repair order).
 * Returns the same row shape as the picker search so the caller can select it immediately.
 */
class DirectoryInlineCreateController
{
    public function organization(Request $request, UpsertDirectoryOrganization $upsert): JsonResponse
    {
        $data = $request->validate(DirectoryInput::organizationRules());
        // Opened from a repair order, the usual new organization is the warranty company.
        $data['kind'] ??= OrganizationKind::Warranty->value;

        $organization = $upsert->handle($data);
        $organization->load('endpoints');

        return response()->json([
            'type' => 'organization',
            'id' => $organization->id,
            'name' => $organization->displayName(),
            'subtitle' => $organization->kind->label(),
            'kind' => $organization->kind->value,
            'url' => route('operations.directory.organizations.show', $organization),
        ], 201);
    }

    public function person(Request $request, UpsertDirectoryPerson $upsert): JsonResponse
    {
        $person = $upsert->handle($request->validate(DirectoryInput::personRules()));
        $person->load(['endpoints', 'organizations']);

        return response()->json([
            'type' => 'person',
            'id' => $person->id,
            'name' => $person->name(),
            'subtitle' => $person->organizations->pluck('name')->implode(', '),
            'organization_id' => $person->organizations->first()?->id,
            'url' => route('operations.directory.people.show', $person),
        ], 201);
    }
}
