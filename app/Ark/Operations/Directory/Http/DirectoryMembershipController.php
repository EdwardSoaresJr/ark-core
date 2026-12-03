<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\DirectoryOrganizationMembership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DirectoryMembershipController
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:directory_organizations,id'],
            'person_id' => ['required', 'integer', 'exists:directory_people,id'],
            'title' => ['nullable', 'string', 'max:120'],
            'is_primary_representative' => ['nullable', 'boolean'],
        ]);

        DirectoryOrganizationMembership::query()->updateOrCreate(
            ['organization_id' => $data['organization_id'], 'person_id' => $data['person_id']],
            [
                'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
                'is_primary_representative' => $request->boolean('is_primary_representative'),
            ],
        );

        return back()->with('status', 'Membership saved.');
    }

    public function destroy(DirectoryOrganizationMembership $membership): RedirectResponse
    {
        $membership->delete();

        return back()->with('status', 'Membership removed.');
    }
}
