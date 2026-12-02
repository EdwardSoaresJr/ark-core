<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryMergeEvent;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryOrganizationMembership;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\RepairOrderContactOverride;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Staff-confirmed merge of two people or two organizations.
 *
 * The caller names both records; nothing here discovers duplicates. Everything the source owns is
 * re-pointed to the target, the source is archived with merged_into_id set, and one
 * DirectoryMergeEvent records what moved. Endpoints are never collapsed unless they are identical
 * (same channel and normalized value); anything else is carried over as its own row.
 */
final class MergeDirectoryRecords
{
    public const SUBJECT_PERSON = 'person';

    public const SUBJECT_ORGANIZATION = 'organization';

    public function people(DirectoryPerson $source, DirectoryPerson $target, ?User $actor = null): DirectoryMergeEvent
    {
        $this->guard($source, $target);

        return DB::transaction(function () use ($source, $target, $actor): DirectoryMergeEvent {
            $moved = [
                'memberships' => $this->moveMemberships('person_id', $source->id, $target->id),
                'customer_contact_assignments' => $this->moveAssignments($source->id, $target->id),
                'repair_order_participants' => RepairOrderParticipant::query()->where('person_id', $source->id)->update(['person_id' => $target->id]),
                'repair_order_warranty_adjusters' => $this->updateRepairOrders('warranty_adjuster_person_id', $source->id, $target->id),
                'repair_order_contact_overrides' => $this->moveContactOverrides('person_id', $source->id, $target->id),
                'endpoints' => $this->moveEndpoints($source, $target),
            ];

            $this->foldFields($source, $target, ['linked_customer_id']);

            return $this->finish(self::SUBJECT_PERSON, $source, $target, $actor, $moved);
        });
    }

    public function organizations(DirectoryOrganization $source, DirectoryOrganization $target, ?User $actor = null): DirectoryMergeEvent
    {
        $this->guard($source, $target);

        return DB::transaction(function () use ($source, $target, $actor): DirectoryMergeEvent {
            $moved = [
                'memberships' => $this->moveMemberships('organization_id', $source->id, $target->id),
                'repair_order_participants' => RepairOrderParticipant::query()->where('organization_id', $source->id)->update(['organization_id' => $target->id]),
                'repair_order_warranty_organizations' => $this->updateRepairOrders('warranty_organization_id', $source->id, $target->id),
                'repair_order_contact_overrides' => $this->moveContactOverrides('organization_id', $source->id, $target->id),
                'endpoints' => $this->moveEndpoints($source, $target),
            ];

            $this->foldFields($source, $target, ['linked_customer_id', 'website', 'account_reference']);

            return $this->finish(self::SUBJECT_ORGANIZATION, $source, $target, $actor, $moved);
        });
    }

    /**
     * Counts of what a merge would move, for the confirmation page.
     *
     * @return array<string, int>
     */
    public function impact(DirectoryPerson|DirectoryOrganization $source): array
    {
        $isPerson = $source instanceof DirectoryPerson;
        $column = $isPerson ? 'person_id' : 'organization_id';
        $type = $isPerson ? self::SUBJECT_PERSON : self::SUBJECT_ORGANIZATION;

        $impact = [
            'memberships' => DirectoryOrganizationMembership::query()->where($column, $source->id)->count(),
            'repair_order_participants' => RepairOrderParticipant::query()->where($column, $source->id)->count(),
            'repair_orders' => RepairOrder::query()
                ->where($isPerson ? 'warranty_adjuster_person_id' : 'warranty_organization_id', $source->id)
                ->count(),
            'endpoints' => DirectoryEndpoint::query()->where('owner_type', $type)->where('owner_id', $source->id)->count(),
        ];

        if ($isPerson) {
            $impact['customer_contact_assignments'] = CustomerContactAssignment::query()->where('person_id', $source->id)->count();
        }

        return $impact;
    }

    private function guard(Model $source, Model $target): void
    {
        if ($source->getKey() === $target->getKey()) {
            throw new DirectoryMergeException('Choose two different records to merge.');
        }
        if ($source->merged_into_id !== null || $target->merged_into_id !== null) {
            throw new DirectoryMergeException('A record that was already merged cannot be merged again.');
        }
        if ($target->archived_at !== null) {
            throw new DirectoryMergeException('The record you keep cannot be archived. Restore it first.');
        }
        if ($source instanceof DirectoryPerson && $target instanceof DirectoryPerson
            && $source->linked_customer_id !== null && $target->linked_customer_id !== null
            && (int) $source->linked_customer_id !== (int) $target->linked_customer_id) {
            throw new DirectoryMergeException('These contacts are linked to different customers. Unlink one before merging.');
        }
        if ($source instanceof DirectoryOrganization && $target instanceof DirectoryOrganization
            && $source->linked_customer_id !== null && $target->linked_customer_id !== null
            && (int) $source->linked_customer_id !== (int) $target->linked_customer_id) {
            throw new DirectoryMergeException('These organizations are linked to different customers. Unlink one before merging.');
        }
    }

    private function moveMemberships(string $ownerColumn, int $sourceId, int $targetId): int
    {
        $otherColumn = $ownerColumn === 'person_id' ? 'organization_id' : 'person_id';
        $moved = 0;

        DirectoryOrganizationMembership::query()->where($ownerColumn, $sourceId)->get()->each(
            function (DirectoryOrganizationMembership $membership) use ($ownerColumn, $otherColumn, $targetId, &$moved): void {
                $existing = DirectoryOrganizationMembership::query()
                    ->where($ownerColumn, $targetId)
                    ->where($otherColumn, $membership->{$otherColumn})
                    ->first();

                if ($existing === null) {
                    $membership->forceFill([$ownerColumn => $targetId])->save();
                } else {
                    $existing->forceFill([
                        'title' => $existing->title ?? $membership->title,
                        'is_primary_representative' => $existing->is_primary_representative || $membership->is_primary_representative,
                    ])->save();
                    $membership->delete();
                }
                $moved++;
            },
        );

        return $moved;
    }

    private function moveAssignments(int $sourceId, int $targetId): int
    {
        $moved = 0;

        CustomerContactAssignment::query()->where('person_id', $sourceId)->get()->each(
            function (CustomerContactAssignment $assignment) use ($targetId, &$moved): void {
                $duplicate = CustomerContactAssignment::query()
                    ->where('person_id', $targetId)
                    ->where('customer_id', $assignment->customer_id)
                    ->where('role', $assignment->role->value)
                    ->where('vehicle_id', $assignment->vehicle_id)
                    ->first();

                if ($duplicate === null) {
                    $assignment->forceFill(['person_id' => $targetId])->save();
                } else {
                    if ($assignment->is_default && ! $duplicate->is_default) {
                        $duplicate->forceFill(['is_default' => true])->save();
                    }
                    $assignment->delete();
                }
                $moved++;
            },
        );

        return $moved;
    }

    private function updateRepairOrders(string $column, int $sourceId, int $targetId): int
    {
        return RepairOrder::query()->where($column, $sourceId)->update([$column => $targetId]);
    }

    /**
     * Re-point RO recipient overrides. When the target already owns the same
     * repair_order_id + purpose, drop the source row so the unique key holds.
     */
    private function moveContactOverrides(string $column, int $sourceId, int $targetId): int
    {
        $moved = 0;

        RepairOrderContactOverride::query()
            ->where($column, $sourceId)
            ->orderBy('id')
            ->each(function (RepairOrderContactOverride $override) use ($column, $targetId, &$moved): void {
                $conflict = RepairOrderContactOverride::query()
                    ->where('repair_order_id', $override->repair_order_id)
                    ->where('purpose', $override->purpose)
                    ->where('id', '!=', $override->id)
                    ->exists();

                if ($conflict) {
                    $override->delete();
                } else {
                    $override->forceFill([$column => $targetId])->save();
                }
                $moved++;
            });

        return $moved;
    }

    private function moveEndpoints(Model $source, Model $target): int
    {
        $targetKeys = $target->endpoints()->get()
            ->mapWithKeys(fn (DirectoryEndpoint $endpoint): array => [$endpoint->channel->value.'|'.$endpoint->normalized_value => $endpoint])
            ->all();
        $targetPrimaryChannels = collect($targetKeys)
            ->filter(fn (DirectoryEndpoint $endpoint): bool => $endpoint->is_primary)
            ->map(fn (DirectoryEndpoint $endpoint): string => $endpoint->channel->value)
            ->all();

        $moved = 0;

        foreach ($source->endpoints()->get() as $endpoint) {
            $key = $endpoint->channel->value.'|'.$endpoint->normalized_value;

            if (isset($targetKeys[$key])) {
                $endpoint->delete();

                continue;
            }

            $endpoint->forceFill([
                'owner_type' => $target->getMorphClass(),
                'owner_id' => $target->getKey(),
                'is_primary' => $endpoint->is_primary && ! in_array($endpoint->channel->value, $targetPrimaryChannels, true),
            ])->save();
            $moved++;
        }

        return $moved;
    }

    /**
     * Union tags, keep both note blocks, and fill empty single-value fields on the target.
     *
     * @param  list<string>  $fillable
     */
    private function foldFields(Model $source, Model $target, array $fillable): void
    {
        $tags = collect(array_merge($target->tags ?? [], $source->tags ?? []))
            ->unique(fn ($tag): string => mb_strtolower((string) $tag))
            ->values()
            ->all();

        $notes = collect([$target->internal_notes, filled($source->internal_notes) ? '[Merged from #'.$source->getKey().'] '.$source->internal_notes : null])
            ->filter(fn ($note) => filled($note))
            ->implode("\n\n");

        $attributes = ['tags' => $tags === [] ? null : $tags, 'internal_notes' => $notes === '' ? null : $notes];
        foreach ($fillable as $field) {
            if (blank($target->{$field}) && filled($source->{$field})) {
                $attributes[$field] = $source->{$field};
            }
        }

        $target->forceFill($attributes)->save();
    }

    /**
     * @param  array<string, int>  $moved
     */
    private function finish(string $subject, Model $source, Model $target, ?User $actor, array $moved): DirectoryMergeEvent
    {
        $payload = [
            'source_label' => $source instanceof DirectoryPerson ? $source->name() : $source->displayName(),
            'target_label' => $target instanceof DirectoryPerson ? $target->name() : $target->displayName(),
            'moved' => $moved,
        ];

        // The customer link moves to the target (see foldFields), so the archived source no longer claims it.
        $source->forceFill(['merged_into_id' => $target->getKey(), 'archived_at' => now(), 'linked_customer_id' => null])->save();

        return DirectoryMergeEvent::query()->create([
            'subject_type' => $subject,
            'source_id' => $source->getKey(),
            'target_id' => $target->getKey(),
            'actor_user_id' => $actor?->id,
            'payload' => $payload,
            'occurred_at' => now(),
        ]);
    }
}
