<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Queries;

use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use App\Ark\Operations\PhoneNumber;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One address-book search across people and organizations.
 *
 * Text matches names, organization names and account references, a person's organizations,
 * and any endpoint value (phone numbers by digits, so formatting never matters).
 */
final class DirectorySearchQuery
{
    public const TYPE_ALL = 'all';

    public const TYPE_PERSON = 'person';

    public const TYPE_ORGANIZATION = 'organization';

    /**
     * @param  array{q?: ?string, type?: ?string, kind?: ?string, tag?: ?string, include_archived?: bool, organization_id?: int|null, offset?: int}  $filters
     * @return array{results: Collection<int, array<string, mixed>>, has_more: bool, next_offset: int}
     */
    public function page(array $filters = [], int $limit = 50): array
    {
        $limit = max(1, min(50, $limit));
        $offset = max(0, (int) ($filters['offset'] ?? 0));
        // Fetch one extra row so the picker can offer "Load more" without a separate count query.
        $rows = $this->handle($filters, $limit + 1, $offset);
        $hasMore = $rows->count() > $limit;
        $results = $rows->take($limit)->values();

        return [
            'results' => $results,
            'has_more' => $hasMore,
            'next_offset' => $offset + $results->count(),
        ];
    }

    /**
     * @param  array{q?: ?string, type?: ?string, kind?: ?string, tag?: ?string, include_archived?: bool, organization_id?: int|null}  $filters
     * @return Collection<int, array<string, mixed>>
     */
    public function handle(array $filters = [], int $limit = 50, int $offset = 0): Collection
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $type = (string) ($filters['type'] ?? self::TYPE_ALL);
        $kind = OrganizationKind::tryFrom((string) ($filters['kind'] ?? ''));
        $tag = trim((string) ($filters['tag'] ?? ''));
        $includeArchived = (bool) ($filters['include_archived'] ?? false);
        $organizationId = filled($filters['organization_id'] ?? null) ? (int) $filters['organization_id'] : null;
        $offset = max(0, $offset);
        $limit = max(1, min(50, $limit));

        $results = collect();

        $typed = in_array($type, [self::TYPE_PERSON, self::TYPE_ORGANIZATION], true);
        $sqlOffset = $typed ? $offset : 0;
        $sqlLimit = $typed ? $limit : max($limit, $limit + $offset);

        // A kind filter only describes organizations.
        if (in_array($type, [self::TYPE_ALL, self::TYPE_ORGANIZATION], true) && $organizationId === null) {
            $organizations = DirectoryOrganization::query()
                ->with(['endpoints'])
                ->withCount('people')
                ->when(! $includeArchived, fn (Builder $query) => $query->active())
                ->when($kind !== null, fn (Builder $query) => $query->where('kind', $kind->value))
                ->when($tag !== '', fn (Builder $query) => $query->whereJsonContains('tags', $tag))
                ->when($q !== '', fn (Builder $query) => $this->constrainOrganizations($query, $q))
                ->orderBy('name')
                ->offset($sqlOffset)
                ->limit($sqlLimit)
                ->get();

            $results = $results->concat($organizations->map(fn (DirectoryOrganization $organization): array => $this->organizationRow($organization)));
        }

        if ($kind === null && in_array($type, [self::TYPE_ALL, self::TYPE_PERSON], true)) {
            $people = DirectoryPerson::query()
                ->with(['endpoints', 'organizations'])
                ->when(! $includeArchived, fn (Builder $query) => $query->active())
                ->when($organizationId !== null, fn (Builder $query) => $query->whereHas(
                    'memberships',
                    fn (Builder $memberships) => $memberships->where('organization_id', $organizationId)
                ))
                ->when($tag !== '', fn (Builder $query) => $query->whereJsonContains('tags', $tag))
                ->when($q !== '', fn (Builder $query) => $this->constrainPeople($query, $q))
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->offset($sqlOffset)
                ->limit($sqlLimit)
                ->get();

            $results = $results->concat($people->map(fn (DirectoryPerson $person): array => $this->personRow($person)));
        }

        // Mixed "all" searches sort across types; typed browse keeps SQL order + offset for Load more.
        if (! $typed) {
            return $results
                ->sortBy(fn (array $row): string => mb_strtolower((string) $row['name']))
                ->skip($offset)
                ->take($limit)
                ->values();
        }

        return $results->take($limit)->values();
    }

    private function constrainOrganizations(Builder $query, string $q): void
    {
        $like = '%'.$q.'%';

        $query->where(function (Builder $scope) use ($like, $q): void {
            DatabaseDialect::whereFoldedLike($scope, 'name', $like);
            DatabaseDialect::orWhereFoldedLike($scope, 'account_reference', $like);
            DatabaseDialect::orWhereFoldedLike($scope, 'website', $like);
            $scope->orWhereHas('people', fn (Builder $people) => $this->constrainPeopleName($people, $q))
                ->orWhereHas('endpoints', fn (Builder $endpoints) => $this->constrainEndpoints($endpoints, $q));
        });
    }

    private function constrainPeople(Builder $query, string $q): void
    {
        $like = '%'.$q.'%';

        $query->where(function (Builder $scope) use ($like, $q): void {
            $scope->where(fn (Builder $name) => $this->constrainPeopleName($name, $q));
            $scope->orWhereHas('organizations', function (Builder $organizations) use ($like): void {
                DatabaseDialect::whereFoldedLike($organizations, 'directory_organizations.name', $like);
            });
            $scope->orWhereHas('endpoints', fn (Builder $endpoints) => $this->constrainEndpoints($endpoints, $q));
        });
    }

    private function constrainPeopleName(Builder $query, string $q): void
    {
        $like = '%'.$q.'%';
        $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $query->where(function (Builder $scope) use ($like, $terms): void {
            DatabaseDialect::whereFoldedLike($scope, 'first_name', $like);
            DatabaseDialect::orWhereFoldedLike($scope, 'last_name', $like);
            DatabaseDialect::orWhereFoldedLike($scope, 'display_name', $like);

            // "Jane Smith" matches first + last even though no single column holds both.
            if (count($terms) >= 2) {
                $scope->orWhere(function (Builder $both) use ($terms): void {
                    foreach ($terms as $term) {
                        $termLike = '%'.$term.'%';
                        $both->where(function (Builder $each) use ($termLike): void {
                            DatabaseDialect::whereFoldedLike($each, 'first_name', $termLike);
                            DatabaseDialect::orWhereFoldedLike($each, 'last_name', $termLike);
                        });
                    }
                });
            }
        });
    }

    private function constrainEndpoints(Builder $endpoints, string $q): void
    {
        $like = '%'.$q.'%';
        $digits = PhoneNumber::digits($q);

        $endpoints->where(function (Builder $scope) use ($like, $digits, $q): void {
            $scope->where(function (Builder $textual) use ($like): void {
                $textual->where('channel', '!=', EndpointChannel::Phone->value);
                DatabaseDialect::whereFoldedLike($textual, 'value', $like);
            });

            // Phone numbers match on digits only, and only when the search looks like a number.
            if (strlen($digits) >= 3 && strlen($digits) >= strlen(preg_replace('/[\s()+.\-]/', '', $q) ?? '')) {
                $normalized = PhoneNumber::normalize($q) ?? $digits;
                $scope->orWhere(function (Builder $phone) use ($normalized): void {
                    $phone->where('channel', EndpointChannel::Phone->value)->whereLike('normalized_value', '%'.$normalized.'%');
                });
            }
        });
    }

    /** @return array<string, mixed> */
    private function personRow(DirectoryPerson $person): array
    {
        $organizations = $person->organizations->pluck('name')->all();

        return [
            'type' => self::TYPE_PERSON,
            'id' => $person->id,
            'name' => $person->name(),
            'subtitle' => implode(', ', $organizations),
            'kind' => null,
            'organizations' => $organizations,
            'phones' => $this->endpointValues($person->endpoints, EndpointChannel::Phone),
            'emails' => $this->endpointValues($person->endpoints, EndpointChannel::Email),
            'tags' => $person->tags ?? [],
            'archived' => $person->isArchived(),
            'linked_customer_id' => $person->linked_customer_id,
            'url' => route('operations.directory.people.show', $person),
        ];
    }

    /** @return array<string, mixed> */
    private function organizationRow(DirectoryOrganization $organization): array
    {
        return [
            'type' => self::TYPE_ORGANIZATION,
            'id' => $organization->id,
            'name' => $organization->displayName(),
            'subtitle' => $organization->kind->label(),
            'kind' => $organization->kind->value,
            'organizations' => [],
            'phones' => $this->endpointValues($organization->endpoints, EndpointChannel::Phone),
            'emails' => $this->endpointValues($organization->endpoints, EndpointChannel::Email),
            'tags' => $organization->tags ?? [],
            'archived' => $organization->isArchived(),
            'linked_customer_id' => $organization->linked_customer_id,
            'people_count' => (int) ($organization->people_count ?? 0),
            'url' => route('operations.directory.organizations.show', $organization),
        ];
    }

    /**
     * @param  Collection<int, DirectoryEndpoint>  $endpoints
     * @return list<string>
     */
    private function endpointValues(Collection $endpoints, EndpointChannel $channel): array
    {
        return $endpoints
            ->filter(fn (DirectoryEndpoint $endpoint): bool => $endpoint->channel === $channel)
            ->sortByDesc('is_primary')
            ->pluck('value')
            ->values()
            ->all();
    }
}
