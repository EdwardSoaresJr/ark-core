<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\Directory\Queries\DirectorySearchQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Picker endpoint: GET /app/directory/search?q=&type=&kind=&limit= */
class DirectorySearchController
{
    public function __invoke(Request $request, DirectorySearchQuery $search): JsonResponse
    {
        $results = $search->handle([
            'q' => trim((string) $request->query('q', '')),
            'type' => in_array($request->query('type'), ['person', 'organization'], true) ? (string) $request->query('type') : 'all',
            'kind' => OrganizationKind::tryFrom((string) $request->query('kind', ''))?->value,
            'tag' => trim((string) $request->query('tag', '')),
        ], max(1, min(50, $request->integer('limit', 20))));

        return response()->json([
            'results' => $results->all(),
            'people' => $results->where('type', 'person')->values()->all(),
            'organizations' => $results->where('type', 'organization')->values()->all(),
        ]);
    }
}
