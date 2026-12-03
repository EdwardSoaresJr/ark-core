<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Actions\MergeDirectoryRecords;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DirectoryOrganizationController
{
    public function create(): View
    {
        return view('operations.directory.organizations.form', [
            'organization' => new DirectoryOrganization(['kind' => OrganizationKind::General]),
            'kinds' => OrganizationKind::cases(),
        ]);
    }

    public function store(Request $request, UpsertDirectoryOrganization $upsert): RedirectResponse
    {
        $organization = $upsert->handle($request->validate(DirectoryInput::organizationRules()));

        return redirect()->route('operations.directory.organizations.show', $organization)->with('status', 'Organization created.');
    }

    public function show(DirectoryOrganization $organization): View
    {
        $organization->load(['endpoints', 'linkedCustomer', 'mergedInto', 'memberships.person.endpoints']);

        return view('operations.directory.organizations.show', [
            'organization' => $organization,
            'participantCount' => RepairOrderParticipant::query()->where('organization_id', $organization->id)->count(),
            'addablePeople' => DirectoryPerson::query()->active()
                ->whereNotIn('id', $organization->memberships->pluck('person_id'))
                ->orderBy('last_name')->orderBy('first_name')->limit(300)->get(),
            'mergeTargets' => DirectoryOrganization::query()->active()->whereKeyNot($organization->id)->orderBy('name')->limit(300)->get(),
            'mergeEvents' => \App\Ark\Operations\Directory\DirectoryMergeEvent::query()
                ->where('subject_type', MergeDirectoryRecords::SUBJECT_ORGANIZATION)
                ->where('target_id', $organization->id)->latest('occurred_at')->limit(10)->get(),
        ]);
    }

    public function edit(DirectoryOrganization $organization): View
    {
        $organization->load('endpoints');

        return view('operations.directory.organizations.form', [
            'organization' => $organization,
            'kinds' => OrganizationKind::cases(),
        ]);
    }

    public function update(Request $request, DirectoryOrganization $organization, UpsertDirectoryOrganization $upsert): RedirectResponse
    {
        $upsert->handle($request->validate(DirectoryInput::organizationRules()), $organization);

        return redirect()->route('operations.directory.organizations.show', $organization)->with('status', 'Organization saved.');
    }

    public function archive(DirectoryOrganization $organization, UpsertDirectoryOrganization $upsert): RedirectResponse
    {
        $upsert->archive($organization);

        return redirect()->route('operations.directory.index')->with('status', $organization->name.' archived.');
    }

    public function restore(DirectoryOrganization $organization, UpsertDirectoryOrganization $upsert): RedirectResponse
    {
        $upsert->restore($organization);

        return redirect()->route('operations.directory.organizations.show', $organization)->with('status', 'Organization restored.');
    }
}
