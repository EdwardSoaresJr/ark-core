<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Correspondence;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use Illuminate\Support\Collection;

/**
 * Resolves a directory person or organization from a phone or email only when exactly one active
 * directory record owns that endpoint. A shared number or address stays ambiguous: it is offered to staff
 * as a choice, never linked automatically (same rule as UnambiguousCustomerLookup).
 */
final class UnambiguousDirectoryLookup
{
    public function forPhone(?string $phone): DirectoryPerson|DirectoryOrganization|null
    {
        return $this->only($this->candidates(EndpointChannel::Phone, $phone));
    }

    public function forEmail(?string $email): DirectoryPerson|DirectoryOrganization|null
    {
        return $this->only($this->candidates(EndpointChannel::Email, $email));
    }

    /** @return Collection<int, DirectoryPerson|DirectoryOrganization> */
    public function candidatesForPhone(?string $phone): Collection
    {
        return $this->candidates(EndpointChannel::Phone, $phone);
    }

    /** @return Collection<int, DirectoryPerson|DirectoryOrganization> */
    public function candidatesForEmail(?string $email): Collection
    {
        return $this->candidates(EndpointChannel::Email, $email);
    }

    /**
     * @return array{status: 'none'|'unambiguous'|'ambiguous', owner: DirectoryPerson|DirectoryOrganization|null, candidates: Collection<int, DirectoryPerson|DirectoryOrganization>}
     */
    public function suggestionFor(Conversation $conversation): array
    {
        $address = (string) $conversation->contact_address;
        $candidates = match ($conversation->contact_surface) {
            ConversationContactSurface::Phone => $this->candidates(EndpointChannel::Phone, $address),
            ConversationContactSurface::Email => $this->candidates(EndpointChannel::Email, $address),
            default => collect(),
        };

        return [
            'status' => match ($candidates->count()) {
                0 => 'none',
                1 => 'unambiguous',
                default => 'ambiguous',
            },
            'owner' => $candidates->count() === 1 ? $candidates->first() : null,
            'candidates' => $candidates,
        ];
    }

    /**
     * Distinct active owners holding this normalized endpoint.
     *
     * @return Collection<int, DirectoryPerson|DirectoryOrganization>
     */
    public function candidates(EndpointChannel $channel, ?string $value): Collection
    {
        $normalized = DirectoryEndpoint::normalize($channel, (string) $value);

        if ($normalized === null || $normalized === '') {
            return collect();
        }

        return DirectoryEndpoint::query()
            ->where('channel', $channel->value)
            ->where('normalized_value', $normalized)
            ->with('owner')
            ->get()
            ->map(fn (DirectoryEndpoint $endpoint) => $endpoint->owner)
            ->filter(fn ($owner): bool => ($owner instanceof DirectoryPerson || $owner instanceof DirectoryOrganization)
                && $owner->archived_at === null
                && $owner->merged_into_id === null)
            ->unique(fn ($owner): string => $owner->getMorphClass().':'.$owner->getKey())
            ->values();
    }

    /**
     * @param  Collection<int, DirectoryPerson|DirectoryOrganization>  $candidates
     */
    private function only(Collection $candidates): DirectoryPerson|DirectoryOrganization|null
    {
        return $candidates->count() === 1 ? $candidates->first() : null;
    }
}
