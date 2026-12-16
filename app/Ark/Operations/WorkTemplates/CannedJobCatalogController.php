<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use App\Ark\Ui\Collection\CollectionSortState;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CannedJobCatalogController
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        abort_unless(CannedJobCatalogAccess::canBrowse($request->user()), 403);

        $canManage = CannedJobCatalogAccess::canManage($request->user());
        $term = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'active');
        $categoryQuery = $request->query('category', 'all');
        $category = is_string($categoryQuery) ? trim($categoryQuery) : 'all';

        if (! in_array($status, ['active', 'retired', 'all'], true)) {
            $status = 'active';
        }

        if (in_array($status, ['retired', 'all'], true)) {
            abort_unless($canManage, 403);
        }

        $schemaReady = WorkTemplateCategoryCatalog::schemaReady();
        $categories = $schemaReady ? WorkTemplateCategoryCatalog::filterOptions() : [];
        $categoryKeys = collect($categories)->pluck('key')->all();

        if ($category !== 'all' && $category !== 'uncategorized' && ! in_array($category, $categoryKeys, true)) {
            $category = 'all';
        }

        $sort = CollectionSortState::fromRequest(
            $request,
            ['name', 'category', 'updated', 'shop_order'],
            'name',
            ['name' => 'asc', 'category' => 'asc', 'updated' => 'desc', 'shop_order' => 'asc'],
            [
                'name' => function ($query, string $dir): void {
                    $query->orderBy('title', $dir)->orderBy('id', $dir);
                },
                'category' => function ($query, string $dir) use ($schemaReady): void {
                    if ($schemaReady) {
                        $query->orderBy(
                            WorkTemplateCategory::query()
                                ->select('name')
                                ->whereColumn('work_template_categories.id', 'work_templates.category_id')
                                ->limit(1),
                            $dir,
                        );
                    }
                    $query->orderBy('title')->orderBy('id');
                },
                'updated' => function ($query, string $dir): void {
                    $query->orderBy('updated_at', $dir)->orderBy('id', $dir);
                },
                'shop_order' => function ($query, string $dir): void {
                    $query->orderBy('position', $dir)->orderBy('title')->orderBy('id');
                },
            ],
        );

        $templates = WorkTemplate::query()
            ->when($schemaReady, fn ($query) => $query->with('category'))
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'retired', fn ($query) => $query->whereNotNull('retired_at'))
            ->when($schemaReady && $category === 'uncategorized', fn ($query) => $query->whereNull('category_id'))
            ->when($schemaReady && $category !== 'all' && $category !== 'uncategorized', function ($query) use ($category): void {
                $query->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('key', $category));
            })
            ->librarySearch($term)
            ->tap(fn ($query) => $sort->apply($query))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $filterQuery = array_filter([
            'q' => $term !== '' ? $term : null,
            'category' => $category !== 'all' ? $category : null,
            'status' => $status !== 'active' ? $status : null,
            'sort' => $sort->key !== 'name' ? $sort->key : null,
            'dir' => ($sort->key !== 'name' || $sort->dir !== 'asc') ? $sort->dir : null,
        ], static fn ($value) => $value !== null && $value !== '');

        return view('operations.canned-jobs.index', [
            'templates' => $templates,
            'term' => $term,
            'status' => $status,
            'category' => $category,
            'categories' => $categories,
            'schemaReady' => $schemaReady,
            'collectionSort' => $sort,
            'filterQuery' => $filterQuery,
            'clearUrl' => route('operations.canned-jobs.index'),
            'hasFilters' => $term !== '' || $category !== 'all' || $status !== 'active',
            'canCreate' => CannedJobCatalogAccess::canCreate($request->user()),
            'canManage' => $canManage,
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
            'activeCategories' => $schemaReady ? WorkTemplateCategoryCatalog::activeOptions() : [],
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        $review = app(CannedJobCreateReview::class);
        $draft = null;
        if ($request->boolean('resume')) {
            $review->abandonReview($request);
            $draft = $review->draft($request, CannedJobCatalogAccess::canPrice($request->user()));
        }

        return view('operations.canned-jobs.create', [
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
            'requiresReview' => CannedJobCatalogAccess::requiresCreateReview($request->user()),
            'schemaReady' => WorkTemplateCategoryCatalog::schemaReady(),
            'activeCategories' => WorkTemplateCategoryCatalog::activeOptions(),
            'draft' => $draft,
        ]);
    }

    public function show(Request $request, WorkTemplate $workTemplate): View
    {
        abort_unless(CannedJobCatalogAccess::canBrowse($request->user()), 403);

        if ($workTemplate->isRetired()) {
            abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        }

        $schemaReady = WorkTemplateCategoryCatalog::schemaReady();
        $relations = ['lines'];
        if ($schemaReady) {
            $relations[] = 'category';
        }
        $workTemplate->loadMissing($relations);
        $activeCategories = $schemaReady ? WorkTemplateCategoryCatalog::activeOptions() : [];
        $duplicateCategoryId = $schemaReady
            ? WorkTemplateCategoryCatalog::defaultDuplicateCategory($workTemplate->category)
            : null;
        if ($schemaReady && $request->exists('duplicate_category')) {
            app(CannedJobCreateReview::class)->abandonReview($request);
            $requested = $request->query('duplicate_category');
            try {
                $duplicateCategoryId = $requested === null || $requested === ''
                    ? null
                    : WorkTemplateCategoryCatalog::nullableId($requested);
            } catch (ValidationException) {
                abort(422, 'Choose an existing category.');
            }
            if ($duplicateCategoryId !== null) {
                $allowed = collect($activeCategories)->contains(
                    fn (WorkTemplateCategory $category): bool => (int) $category->id === $duplicateCategoryId,
                );
                if (! $allowed) {
                    $duplicateCategoryId = WorkTemplateCategoryCatalog::defaultDuplicateCategory($workTemplate->category);
                }
            }
        }

        return view('operations.canned-jobs.show', [
            'template' => $workTemplate,
            'canCreate' => CannedJobCatalogAccess::canCreate($request->user()),
            'canManage' => CannedJobCatalogAccess::canManage($request->user()),
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
            'schemaReady' => $schemaReady,
            'activeCategories' => $activeCategories,
            'duplicateCategoryId' => $duplicateCategoryId,
        ]);
    }
}
