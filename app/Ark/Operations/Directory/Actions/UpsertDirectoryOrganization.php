<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use Illuminate\Support\Facades\DB;

final class UpsertDirectoryOrganization
{
    use NormalizesDirectoryTags;

    public function __construct(private readonly SyncDirectoryEndpoints $endpoints) {}

    /**
     * @param  array<string, mixed>  $data  name, kind, website, account_reference, tags, internal_notes, linked_customer_id, endpoints
     */
    public function handle(array $data, ?DirectoryOrganization $organization = null): DirectoryOrganization
    {
        return DB::transaction(function () use ($data, $organization): DirectoryOrganization {
            $organization ??= new DirectoryOrganization;

            $attributes = [];
            foreach (['name', 'website', 'account_reference', 'internal_notes'] as $field) {
                if (array_key_exists($field, $data)) {
                    $attributes[$field] = filled($data[$field]) ? trim((string) $data[$field]) : null;
                }
            }
            if (array_key_exists('kind', $data)) {
                $attributes['kind'] = OrganizationKind::tryFrom((string) $data['kind']) ?? OrganizationKind::General;
            }
            if (array_key_exists('tags', $data)) {
                $attributes['tags'] = $this->normalizeTags($data['tags']);
            }
            if (array_key_exists('linked_customer_id', $data)) {
                $attributes['linked_customer_id'] = filled($data['linked_customer_id']) ? (int) $data['linked_customer_id'] : null;
            }

            $organization->fill($attributes)->save();

            if (array_key_exists('endpoints', $data)) {
                $this->endpoints->handle($organization, (array) $data['endpoints']);
            }

            return $organization->refresh();
        });
    }

    public function archive(DirectoryOrganization $organization): DirectoryOrganization
    {
        if ($organization->archived_at === null) {
            $organization->forceFill(['archived_at' => now()])->save();
        }

        return $organization;
    }

    /** A record folded into another by a merge stays archived; only plain archives are restorable. */
    public function restore(DirectoryOrganization $organization): DirectoryOrganization
    {
        if ($organization->merged_into_id === null) {
            $organization->forceFill(['archived_at' => null])->save();
        }

        return $organization;
    }
}
