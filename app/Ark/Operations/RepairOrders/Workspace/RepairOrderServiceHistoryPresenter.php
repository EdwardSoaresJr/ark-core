<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Support\Collection;

/**
 * Data for the repair-order header's fourth section (Service History) and the Visit section's warranty and
 * participant controls. Counts are real queries from ServiceHistoryScope - never estimated or placeholder.
 */
final class RepairOrderServiceHistoryPresenter
{
    /** @var \WeakMap<RepairOrder, array<string, mixed>>|null Per model instance, so one render never queries twice. */
    private static ?\WeakMap $memo = null;

    /** @return mixed */
    private static function remember(RepairOrder $repairOrder, string $key, \Closure $resolve): mixed
    {
        self::$memo ??= new \WeakMap;
        $bucket = self::$memo[$repairOrder] ?? [];

        if (! array_key_exists($key, $bucket)) {
            $bucket[$key] = $resolve();
            self::$memo[$repairOrder] = $bucket;
        }

        return $bucket[$key];
    }

    /**
     * @return array{
     *     counts: array<string, int>,
     *     has_vehicle: bool,
     * }
     */
    public static function history(RepairOrder $repairOrder): array
    {
        return self::remember($repairOrder, 'history', fn (): array => self::buildHistory($repairOrder));
    }

    private static function buildHistory(RepairOrder $repairOrder): array
    {
        $scope = ServiceHistoryScope::make($repairOrder, ServiceHistoryScope::VEHICLE);

        return [
            'counts' => $repairOrder->vehicle_id ? $scope->counts() : [
                'repairs' => 0, 'deferred' => 0, 'notes' => 0, 'pinned_notes' => 0, 'inspections' => 0, 'warranty' => 0,
            ],
            'has_vehicle' => (bool) $repairOrder->vehicle_id,
        ];
    }

    /**
     * Warranty assignment, adjuster choices, other participants, and contact summary for the Visit/Customer sections.
     *
     * @return array<string, mixed>
     */
    public static function visit(RepairOrder $repairOrder): array
    {
        return self::remember($repairOrder, 'visit', fn (): array => self::buildVisit($repairOrder));
    }

    /** @return array<string, mixed> */
    private static function buildVisit(RepairOrder $repairOrder): array
    {
        $repairOrder->loadMissing(['warrantyOrganization.endpoints', 'warrantyOrganization.people.endpoints', 'warrantyAdjuster.endpoints']);

        $organization = $repairOrder->warrantyOrganization;
        $adjuster = $repairOrder->warrantyAdjuster;

        $participants = RepairOrderParticipant::query()
            ->with(['organization.endpoints', 'person.endpoints'])
            ->where('repair_order_id', $repairOrder->id)
            ->orderBy('id')
            ->get();

        $others = $participants->reject(fn (RepairOrderParticipant $participant): bool => in_array($participant->role, [
            RepairOrderParticipantRole::Warranty,
            RepairOrderParticipantRole::Adjuster,
        ], true))->values();

        $warrantyParticipant = $participants->first(fn (RepairOrderParticipant $participant): bool => $participant->role === RepairOrderParticipantRole::Warranty);
        $adjusterParticipant = $participants->first(fn (RepairOrderParticipant $participant): bool => $participant->role === RepairOrderParticipantRole::Adjuster);

        $contactEndpoints = collect([$adjuster, $organization])->filter();
        $email = self::firstValue($contactEndpoints, EndpointChannel::Email);
        $phone = self::firstValue($contactEndpoints, EndpointChannel::Phone);

        return [
            'organization' => $organization,
            'adjuster' => $adjuster,
            'claim_reference' => $repairOrder->warranty_claim_reference,
            'adjuster_options' => $organization ? $organization->people->filter(fn ($person) => ! $person->isArchived())->values() : collect(),
            'participants' => $others,
            'email' => $email,
            'phone' => $phone,
            'warranty_participant' => $warrantyParticipant,
            'adjuster_participant' => $adjusterParticipant,
            'activity' => self::activity($repairOrder, $participants),
        ];
    }

    /**
     * Third-party activity logged against this repair order: log entries whose stored context names a participant.
     *
     * @param  Collection<int, RepairOrderParticipant>  $participants
     * @return Collection<int, \Illuminate\Database\Eloquent\Model>
     */
    private static function activity(RepairOrder $repairOrder, Collection $participants): Collection
    {
        if ($participants->isEmpty() && $repairOrder->warranty_organization_id === null) {
            return collect();
        }

        return $repairOrder->communicationEvents()
            ->with('conversationMessage')
            ->limit(200)
            ->get()
            ->filter(fn ($event): bool => ($event->conversationMessage?->metadata['third_party'] ?? false) === true)
            ->take(25)
            ->values();
    }

    /**
     * Customer-level contact assignments for the "Contacts" summary on the Customer section.
     *
     * @return array{count: int, roles: list<string>}
     */
    public static function contacts(RepairOrder $repairOrder): array
    {
        return self::remember($repairOrder, 'contacts', fn (): array => self::buildContacts($repairOrder));
    }

    /** @return array{count: int, roles: list<string>} */
    private static function buildContacts(RepairOrder $repairOrder): array
    {
        $assignments = $repairOrder->customer->contactAssignments()->get(['id', 'role']);

        return [
            'count' => $assignments->count(),
            'roles' => $assignments
                ->map(fn ($assignment): string => $assignment->role instanceof CustomerContactRole ? $assignment->role->label() : '')
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ];
    }

    /** @param Collection<int, \Illuminate\Database\Eloquent\Model> $owners */
    private static function firstValue(Collection $owners, EndpointChannel $channel): ?string
    {
        foreach ($owners as $owner) {
            $endpoint = $owner->endpoints
                ->filter(fn (DirectoryEndpoint $endpoint): bool => $endpoint->channel === $channel && filled($endpoint->value))
                ->sortByDesc('is_primary')
                ->first();

            if ($endpoint instanceof DirectoryEndpoint) {
                return trim((string) $endpoint->value);
            }
        }

        return null;
    }
}
