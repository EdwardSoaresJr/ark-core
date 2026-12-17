<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Active canned-job search for the repair order picker.
 * Returns a page of summaries. Preview loads one job.
 */
final class WorkTemplateSearchController
{
    public const PER_PAGE = 25;

    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        $page = max(1, (int) $request->query('page', 1));
        $categoryQuery = $request->query('category', 'all');
        $category = is_string($categoryQuery) ? trim($categoryQuery) : '';
        $schemaReady = WorkTemplateCategoryCatalog::schemaReady();
        $categories = $this->categoryOptions($schemaReady);

        $filter = $this->resolveFilter($category, $schemaReady, $categories);
        if ($filter['state'] !== 'ok') {
            return response()->json([
                'templates' => [],
                'page' => $page,
                'per_page' => self::PER_PAGE,
                'has_more' => false,
                'filter' => $filter,
                'categories' => $categories,
            ]);
        }

        $query = WorkTemplate::query()
            ->active()
            ->librarySearch($term)
            ->orderBy('position')
            ->orderBy('title')
            ->orderBy('id');

        if ($schemaReady) {
            $query->with('category');
        }

        if ($schemaReady && $filter['category'] === 'uncategorized') {
            $query->whereNull('category_id');
        } elseif ($schemaReady && $filter['category'] !== 'all') {
            $query->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('key', $filter['category']));
        }

        $rows = $query
            ->forPage($page, self::PER_PAGE + 1)
            ->get();

        $hasMore = $rows->count() > self::PER_PAGE;
        $templates = $rows
            ->take(self::PER_PAGE)
            ->map(fn (WorkTemplate $template): array => [
                'id' => (int) $template->id,
                'title' => (string) $template->title,
                'category_label' => $template->categoryLabel(),
                'category_key' => $schemaReady ? $template->category?->key : null,
                'category_archived' => $schemaReady && $template->category?->isArchived() === true,
            ])
            ->values()
            ->all();

        return response()->json([
            'templates' => $templates,
            'page' => $page,
            'per_page' => self::PER_PAGE,
            'has_more' => $hasMore,
            'filter' => $filter,
            'categories' => $categories,
        ]);
    }

    /**
     * @param  list<array{key: string, label: string, archived: bool}>  $categories
     * @return array{state: string, category: string, message: ?string}
     */
    private function resolveFilter(string $category, bool $schemaReady, array $categories): array
    {
        if ($category === '' || $category === 'all') {
            return ['state' => 'ok', 'category' => 'all', 'message' => null];
        }

        if (! $schemaReady) {
            return [
                'state' => 'unavailable',
                'category' => $category,
                'message' => 'Category filter is not available.',
            ];
        }

        if ($category === 'uncategorized') {
            return ['state' => 'ok', 'category' => 'uncategorized', 'message' => null];
        }

        foreach ($categories as $option) {
            if ($option['key'] === $category) {
                return ['state' => 'ok', 'category' => $category, 'message' => null];
            }
        }

        return [
            'state' => 'invalid',
            'category' => $category,
            'message' => 'That category is not available.',
        ];
    }

    /**
     * @return list<array{key: string, label: string, archived: bool}>
     */
    private function categoryOptions(bool $schemaReady): array
    {
        if (! $schemaReady) {
            return [];
        }

        return collect(WorkTemplateCategoryCatalog::filterOptions())
            ->map(fn (WorkTemplateCategory $category): array => [
                'key' => (string) $category->key,
                'label' => $category->isArchived() ? $category->name.' (Archived)' : (string) $category->name,
                'archived' => $category->isArchived(),
            ])
            ->values()
            ->all();
    }
}
