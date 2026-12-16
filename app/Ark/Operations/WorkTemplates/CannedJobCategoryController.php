<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CannedJobCategoryController
{
    public function index(Request $request): View
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 404);

        $categories = WorkTemplateCategory::query()
            ->withCount('templates')
            ->ordered()
            ->get();

        return view('operations.canned-jobs.categories', [
            'categories' => $categories,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ])['name']);

        try {
            DB::transaction(function () use ($name): void {
                WorkTemplateCategoryCatalog::assertNameAvailable($name);
                $position = ((int) WorkTemplateCategory::query()->max('position')) + 1;
                WorkTemplateCategory::query()->create([
                    'key' => WorkTemplateCategoryCatalog::nextKey($name),
                    'name' => $name,
                    'position' => max(1, $position),
                    'is_system' => false,
                ]);
            });
        } catch (QueryException $exception) {
            WorkTemplateCategoryCatalog::rejectDuplicateName($exception);
        }

        return redirect()
            ->route('operations.canned-jobs.categories.index')
            ->with('status', 'Category saved.');
    }

    public function update(Request $request, WorkTemplateCategory $category): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        $name = trim((string) $request->validate([
            'name' => ['required', 'string', 'max:80'],
        ])['name']);

        try {
            DB::transaction(function () use ($category, $name): void {
                $locked = WorkTemplateCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
                WorkTemplateCategoryCatalog::assertNameAvailable($name, (int) $locked->id);
                $locked->forceFill(['name' => $name])->save();
            });
        } catch (QueryException $exception) {
            WorkTemplateCategoryCatalog::rejectDuplicateName($exception);
        }

        return redirect()
            ->route('operations.canned-jobs.categories.index')
            ->with('status', 'Category renamed.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        $direction = (string) $request->validate([
            'category_id' => ['required', 'integer', 'min:1'],
            'direction' => ['required', 'in:up,down'],
        ])['direction'];
        $categoryId = (int) $request->input('category_id');

        DB::transaction(function () use ($categoryId, $direction): void {
            $categories = WorkTemplateCategory::query()->ordered()->lockForUpdate()->get()->values();
            $index = $categories->search(fn (WorkTemplateCategory $category): bool => (int) $category->id === $categoryId);
            if ($index === false) {
                throw ValidationException::withMessages([
                    'category_id' => 'Choose an existing category.',
                ]);
            }

            $swapWith = $direction === 'up' ? $index - 1 : $index + 1;
            if ($swapWith < 0 || $swapWith >= $categories->count()) {
                return;
            }

            $current = $categories[$index];
            $neighbor = $categories[$swapWith];
            $currentPosition = (int) $current->position;
            $current->forceFill(['position' => (int) $neighbor->position])->save();
            $neighbor->forceFill(['position' => $currentPosition])->save();
        });

        return redirect()
            ->route('operations.canned-jobs.categories.index')
            ->with('status', 'Category order saved.');
    }

    public function archive(Request $request, WorkTemplateCategory $category): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        DB::transaction(function () use ($category): void {
            $locked = WorkTemplateCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at === null) {
                $locked->forceFill(['archived_at' => now()])->save();
            }
        });

        return redirect()
            ->route('operations.canned-jobs.categories.index')
            ->with('status', 'Category archived. Assigned canned jobs stay in this category and remain usable.');
    }

    public function restore(Request $request, WorkTemplateCategory $category): RedirectResponse
    {
        abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        abort_unless(WorkTemplateCategoryCatalog::schemaReady(), 409);

        DB::transaction(function () use ($category): void {
            $locked = WorkTemplateCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();
            WorkTemplateCategoryCatalog::assertNameAvailable($locked->name, (int) $locked->id);
            $locked->forceFill(['archived_at' => null])->save();
        });

        return redirect()
            ->route('operations.canned-jobs.categories.index')
            ->with('status', 'Category restored.');
    }
}
