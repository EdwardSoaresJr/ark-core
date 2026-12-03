<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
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
        $data = $request->validate(array_merge(DirectoryInput::organizationRules(), [
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ]));
        // Opened from a repair order, the usual new organization is the warranty company.
        $data['kind'] ??= OrganizationKind::Warranty->value;

        $name = trim((string) ($data['name'] ?? ''));
        $kind = OrganizationKind::tryFrom((string) $data['kind']) ?? OrganizationKind::Warranty;

        if ($name !== '' && ! ($data['confirm_duplicate'] ?? false)) {
            $matches = DirectoryOrganization::query()
                ->active()
                ->where('kind', $kind->value)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->orderBy('name')
                ->limit(8)
                ->get()
                ->map(fn (DirectoryOrganization $organization): array => [
                    'type' => 'organization',
                    'id' => $organization->id,
                    'name' => $organization->displayName(),
                    'subtitle' => $organization->kind->label(),
                    'kind' => $organization->kind->value,
                    'url' => route('operations.directory.organizations.show', $organization),
                ])
                ->values()
                ->all();

            if ($matches !== []) {
                return response()->json([
                    'message' => 'A company with this name already exists. Use the existing record or confirm to create another.',
                    'errors' => [
                        'name' => ['A company with this name already exists. Use the existing record or confirm to create another.'],
                    ],
                    'matches' => $matches,
                ], 422);
            }
        }

        unset($data['confirm_duplicate']);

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
        $data = $request->validate(array_merge(DirectoryInput::personRules(), [
            'confirm_duplicate' => ['sometimes', 'boolean'],
        ]));

        $first = trim((string) ($data['first_name'] ?? ''));
        $last = trim((string) ($data['last_name'] ?? ''));
        $organizationId = filled($data['organization_id'] ?? null) ? (int) $data['organization_id'] : null;

        if ($first !== '' && ! ($data['confirm_duplicate'] ?? false)) {
            $matches = DirectoryPerson::query()
                ->active()
                ->with('organizations')
                ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($first)])
                ->when($last !== '', fn ($query) => $query->whereRaw('LOWER(last_name) = ?', [mb_strtolower($last)]))
                ->when($organizationId !== null, fn ($query) => $query->whereHas(
                    'memberships',
                    fn ($memberships) => $memberships->where('organization_id', $organizationId)
                ))
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->limit(8)
                ->get()
                ->map(fn (DirectoryPerson $person): array => [
                    'type' => 'person',
                    'id' => $person->id,
                    'name' => $person->name(),
                    'subtitle' => $person->organizations->pluck('name')->implode(', '),
                    'organization_id' => $person->organizations->first()?->id,
                    'url' => route('operations.directory.people.show', $person),
                ])
                ->values()
                ->all();

            if ($matches !== []) {
                return response()->json([
                    'message' => 'A matching contact already exists. Use the existing record or confirm to create another.',
                    'errors' => [
                        'first_name' => ['A matching contact already exists. Use the existing record or confirm to create another.'],
                    ],
                    'matches' => $matches,
                ], 422);
            }
        }

        unset($data['confirm_duplicate']);

        $person = $upsert->handle($data);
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
