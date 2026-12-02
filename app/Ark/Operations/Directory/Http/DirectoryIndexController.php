<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\Directory\Queries\DirectorySearchQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DirectoryIndexController
{
    public function __invoke(Request $request, DirectorySearchQuery $search): View
    {
        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'type' => in_array($request->query('type'), ['person', 'organization'], true) ? (string) $request->query('type') : 'all',
            'kind' => OrganizationKind::tryFrom((string) $request->query('kind', ''))?->value,
            'tag' => trim((string) $request->query('tag', '')),
            'include_archived' => $request->boolean('archived'),
        ];

        return view('operations.directory.index', [
            'results' => $search->handle($filters, 200),
            'filters' => $filters,
            'kinds' => OrganizationKind::cases(),
            'hasFilters' => collect($filters)->except('type')->filter(fn ($v) => filled($v) && $v !== false)->isNotEmpty() || $filters['type'] !== 'all',
        ]);
    }
}
