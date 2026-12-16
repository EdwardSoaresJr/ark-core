<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class CannedJobBulkCategoryController
{
    public function __invoke(Request $request): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'lock_versions' => ['required', 'array'],
            'category_id' => ['nullable'],
            'confirmed' => ['accepted'],
        ]);

        $ids = [];
        foreach ($data['ids'] as $rawId) {
            $ids[] = WorkTemplateCategoryCatalog::positiveInt(
                $rawId,
                'ids',
                'One or more selected canned jobs could not be updated.',
            );
        }
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages([
                'ids' => 'Each canned job may be selected only once.',
            ]);
        }

        $versions = [];
        foreach ($ids as $id) {
            if (! array_key_exists((string) $id, $data['lock_versions']) && ! array_key_exists($id, $data['lock_versions'])) {
                throw ValidationException::withMessages([
                    'lock_versions' => 'Each selected canned job needs a current version.',
                ]);
            }
            $raw = $data['lock_versions'][$id] ?? $data['lock_versions'][(string) $id];
            $versions[$id] = WorkTemplateCategoryCatalog::lockVersion($raw);
        }

        if (count($data['lock_versions']) !== count($ids)) {
            throw ValidationException::withMessages([
                'lock_versions' => 'The selected canned jobs do not match the submitted versions.',
            ]);
        }

        $destination = WorkTemplateCategoryCatalog::nullableId($request->input('category_id'));

        WorkTemplateCategoryCatalog::assignmentTransaction(function () use ($ids, $versions, $destination): void {
            $previews = WorkTemplate::query()->whereIn('id', $ids)->get(['id', 'category_id']);
            $lockedCategories = WorkTemplateCategoryCatalog::lockCategories([
                $destination,
                ...$previews->pluck('category_id')->all(),
            ]);
            $templates = WorkTemplateCategoryCatalog::lockTemplates($ids);

            WorkTemplateCategoryCatalog::assertLockedCategoryIds($lockedCategories, [
                $destination,
                ...$templates->pluck('category_id')->all(),
            ]);
            $resolved = WorkTemplateCategoryCatalog::resolveNewAssignment($destination);

            if ($templates->count() !== count($ids)) {
                throw ValidationException::withMessages([
                    'ids' => 'One or more selected canned jobs could not be updated.',
                ]);
            }

            foreach ($ids as $id) {
                $template = $templates->get($id);
                if (! $template instanceof WorkTemplate) {
                    throw ValidationException::withMessages([
                        'ids' => 'One or more selected canned jobs could not be updated.',
                    ]);
                }
                if ((int) $template->lock_version !== $versions[$id]) {
                    abort(409);
                }
            }

            foreach ($ids as $id) {
                WorkTemplateCategoryCatalog::touchTemplate($templates->get($id), $resolved);
            }
        });

        return redirect()
            ->route('operations.canned-jobs.index', $request->only(['q', 'category', 'status', 'sort', 'dir', 'page']))
            ->with('status', count($ids).' canned jobs moved.');
    }
}
