<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Actions\DirectoryMergeException;
use App\Ark\Operations\Directory\Actions\MergeDirectoryRecords;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Two steps, both staff-driven: GET shows source, target, and what would move; POST needs the
 * confirmation checkbox and the same two ids echoed back from that page.
 */
class DirectoryMergeController
{
    public function review(Request $request, MergeDirectoryRecords $merge): View|RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in([MergeDirectoryRecords::SUBJECT_PERSON, MergeDirectoryRecords::SUBJECT_ORGANIZATION])],
            'source' => ['required', 'integer'],
            'target' => ['required', 'integer', 'different:source'],
        ]);

        $model = $data['subject'] === MergeDirectoryRecords::SUBJECT_PERSON ? DirectoryPerson::class : DirectoryOrganization::class;
        $source = $model::query()->findOrFail($data['source']);
        $target = $model::query()->findOrFail($data['target']);

        return view('operations.directory.merge', [
            'subject' => $data['subject'],
            'source' => $source,
            'target' => $target,
            'impact' => $merge->impact($source),
        ]);
    }

    public function store(Request $request, MergeDirectoryRecords $merge): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', Rule::in([MergeDirectoryRecords::SUBJECT_PERSON, MergeDirectoryRecords::SUBJECT_ORGANIZATION])],
            'source_id' => ['required', 'integer', 'different:target_id'],
            'target_id' => ['required', 'integer'],
            'confirm_source_id' => ['required', 'integer', 'same:source_id'],
            'confirm_target_id' => ['required', 'integer', 'same:target_id'],
            'confirmed' => ['accepted'],
        ]);

        $isPerson = $data['subject'] === MergeDirectoryRecords::SUBJECT_PERSON;
        $model = $isPerson ? DirectoryPerson::class : DirectoryOrganization::class;
        $source = $model::query()->findOrFail($data['source_id']);
        $target = $model::query()->findOrFail($data['target_id']);

        try {
            $isPerson
                ? $merge->people($source, $target, $request->user())
                : $merge->organizations($source, $target, $request->user());
        } catch (DirectoryMergeException $exception) {
            return back()->withErrors(['merge' => $exception->getMessage()]);
        }

        return redirect()
            ->route($isPerson ? 'operations.directory.people.show' : 'operations.directory.organizations.show', $target)
            ->with('status', 'Records merged. The merged record is archived and points to this one.');
    }
}
