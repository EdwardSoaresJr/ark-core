<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

use App\Ark\Operations\Directory\DirectoryOrganizationMembership;
use App\Ark\Operations\Directory\DirectoryPerson;
use Illuminate\Support\Facades\DB;

final class UpsertDirectoryPerson
{
    use NormalizesDirectoryTags;

    public function __construct(private readonly SyncDirectoryEndpoints $endpoints) {}

    /**
     * @param  array<string, mixed>  $data  first_name, last_name, display_name, tags, internal_notes, linked_customer_id, endpoints,
     *                                      organization_id + title (optional first membership)
     */
    public function handle(array $data, ?DirectoryPerson $person = null): DirectoryPerson
    {
        return DB::transaction(function () use ($data, $person): DirectoryPerson {
            $person ??= new DirectoryPerson;

            $attributes = [];
            foreach (['first_name', 'last_name', 'display_name', 'internal_notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
                }
            }
            if (array_key_exists('last_name', $attributes)) {
                $attributes['last_name'] ??= '';
            }
            if (array_key_exists('tags', $data)) {
                $attributes['tags'] = $this->normalizeTags($data['tags']);
            }
            if (array_key_exists('linked_customer_id', $data)) {
                $attributes['linked_customer_id'] = filled($data['linked_customer_id']) ? (int) $data['linked_customer_id'] : null;
            }

            $person->fill($attributes)->save();

            if (array_key_exists('endpoints', $data)) {
                $this->endpoints->handle($person, (array) $data['endpoints']);
            }

            if (filled($data['organization_id'] ?? null)) {
                DirectoryOrganizationMembership::query()->updateOrCreate(
                    ['organization_id' => (int) $data['organization_id'], 'person_id' => $person->id],
                    array_filter(['title' => filled($data['title'] ?? null) ? trim((string) $data['title']) : null], fn ($v) => $v !== null),
                );
            }

            return $person->refresh();
        });
    }

    public function archive(DirectoryPerson $person): DirectoryPerson
    {
        if ($person->archived_at === null) {
            $person->forceFill(['archived_at' => now()])->save();
        }

        return $person;
    }

    public function restore(DirectoryPerson $person): DirectoryPerson
    {
        if ($person->merged_into_id === null) {
            $person->forceFill(['archived_at' => null])->save();
        }

        return $person;
    }
}
