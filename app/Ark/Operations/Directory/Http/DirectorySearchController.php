<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\Directory\Queries\DirectorySearchQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Picker endpoint: GET /app/directory/search?q=&type=&kind=&organization_id=&limit=&offset= */
class DirectorySearchController
{
    public function __invoke(Request $request, DirectorySearchQuery $search): JsonResponse
    {
        $page = $search->page([
            'q' => trim((string) $request->query('q', '')),
            'type' => in_array($request->query('type'), ['person', 'organization'], true) ? (string) $request->query('type') : 'all',
            'kind' => OrganizationKind::tryFrom((string) $request->query('kind', ''))?->value,
            'tag' => trim((string) $request->query('tag', '')),
            'organization_id' => $request->filled('organization_id') ? $request->integer('organization_id') : null,
            'offset' => max(0, $request->integer('offset', 0)),
        ], max(1, min(50, $request->integer('limit', 25))));

        $results = $page['results'];

        return response()->json([
            'results' => $results->all(),
            'people' => $results->where('type', 'person')->values()->all(),
            'organizations' => $results->where('type', 'organization')->values()->all(),
            'has_more' => $page['has_more'],
            'next_offset' => $page['next_offset'],
        ]);
    }
}
