<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CannedJobCatalogController
{
    public function index(Request $request): View
    {
        abort_unless(CannedJobCatalogAccess::canBrowse($request->user()), 403);

        $term = trim((string) $request->query('q', ''));
        $includeRetired = CannedJobCatalogAccess::canManage($request->user())
            && $request->boolean('retired');

        $templates = WorkTemplate::query()
            ->with('lines')
            ->when(! $includeRetired, fn ($query) => $query->active())
            ->when($includeRetired, fn ($query) => $query->whereNotNull('retired_at'))
            ->search($term)
            ->orderByRaw('retired_at is not null')
            ->orderBy('position')
            ->orderBy('title')
            ->get();

        return view('operations.canned-jobs.index', [
            'templates' => $templates,
            'term' => $term,
            'includeRetired' => $includeRetired,
            'canCreate' => CannedJobCatalogAccess::canCreate($request->user()),
            'canManage' => CannedJobCatalogAccess::canManage($request->user()),
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless(CannedJobCatalogAccess::canCreate($request->user()), 403);

        return view('operations.canned-jobs.create', [
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
            'requiresReview' => CannedJobCatalogAccess::requiresCreateReview($request->user()),
        ]);
    }

    public function show(Request $request, WorkTemplate $workTemplate): View
    {
        abort_unless(CannedJobCatalogAccess::canBrowse($request->user()), 403);

        if ($workTemplate->isRetired()) {
            abort_unless(CannedJobCatalogAccess::canManage($request->user()), 403);
        }

        $workTemplate->loadMissing('lines');

        return view('operations.canned-jobs.show', [
            'template' => $workTemplate,
            'canCreate' => CannedJobCatalogAccess::canCreate($request->user()),
            'canManage' => CannedJobCatalogAccess::canManage($request->user()),
            'canPrice' => CannedJobCatalogAccess::canPrice($request->user()),
        ]);
    }
}
