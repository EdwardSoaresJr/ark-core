<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Actions\MergeDirectoryRecords;
use App\Ark\Operations\Directory\Actions\UpsertDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryMergeEvent;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DirectoryPersonController
{
    public function create(Request $request): View
    {
        return view('operations.directory.people.form', [
            'person' => new DirectoryPerson,
            'organizations' => $this->organizations(),
            'selectedOrganizationId' => $request->integer('organization_id') ?: null,
        ]);
    }

    public function store(Request $request, UpsertDirectoryPerson $upsert): RedirectResponse
    {
        $person = $upsert->handle($request->validate(DirectoryInput::personRules()));

        return redirect()->route('operations.directory.people.show', $person)->with('status', 'Contact created.');
    }

    public function show(DirectoryPerson $person): View
    {
        $person->load(['endpoints', 'linkedCustomer', 'mergedInto', 'memberships.organization', 'customerAssignments.customer']);

        return view('operations.directory.people.show', [
            'person' => $person,
            'participantCount' => RepairOrderParticipant::query()->where('person_id', $person->id)->count(),
            'organizations' => $this->organizations()->whereNotIn('id', $person->memberships->pluck('organization_id'))->values(),
            'mergeTargets' => DirectoryPerson::query()->active()->whereKeyNot($person->id)->orderBy('last_name')->orderBy('first_name')->limit(300)->get(),
            'mergeEvents' => DirectoryMergeEvent::query()
                ->where('subject_type', MergeDirectoryRecords::SUBJECT_PERSON)
                ->where('target_id', $person->id)->latest('occurred_at')->limit(10)->get(),
        ]);
    }

    public function edit(DirectoryPerson $person): View
    {
        $person->load(['endpoints', 'memberships']);

        return view('operations.directory.people.form', [
            'person' => $person,
            'organizations' => $this->organizations(),
            'selectedOrganizationId' => null,
        ]);
    }

    public function update(Request $request, DirectoryPerson $person, UpsertDirectoryPerson $upsert): RedirectResponse
    {
        $upsert->handle($request->validate(DirectoryInput::personRules()), $person);

        return redirect()->route('operations.directory.people.show', $person)->with('status', 'Contact saved.');
    }

    public function archive(DirectoryPerson $person, UpsertDirectoryPerson $upsert): RedirectResponse
    {
        $upsert->archive($person);

        return redirect()->route('operations.directory.index')->with('status', $person->name().' archived.');
    }

    public function restore(DirectoryPerson $person, UpsertDirectoryPerson $upsert): RedirectResponse
    {
        $upsert->restore($person);

        return redirect()->route('operations.directory.people.show', $person)->with('status', 'Contact restored.');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, DirectoryOrganization> */
    private function organizations(): \Illuminate\Database\Eloquent\Collection
    {
        return DirectoryOrganization::query()->active()->orderBy('name')->limit(500)->get(['id', 'name']);
    }
}
