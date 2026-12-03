<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Correspondence;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAudit;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Associates directory people and organizations with conversations through the existing conversation_links
 * morph (ConversationLinker). No directory-specific link table exists, and no message is ever copied: a link
 * is a pointer from the conversation to the record.
 */
final class DirectoryContactLinker
{
    public function __construct(
        private readonly ConversationLinker $linker,
        private readonly ConversationCollaborationAudit $audit,
        private readonly UnambiguousDirectoryLookup $lookup,
    ) {}

    /** Returns true when a new link was made, false when it already existed. Audited only when new. */
    public function link(Conversation $conversation, DirectoryPerson|DirectoryOrganization $owner, ?User $actor = null, string $via = 'staff'): bool
    {
        $link = $this->linker->link($conversation, $owner);

        if (! $link->wasRecentlyCreated) {
            return false;
        }

        $this->audit->record($conversation, 'directory_linked', $actor, $owner, [
            'name' => $this->nameOf($owner),
            'via' => $via,
        ]);

        return true;
    }

    /** Removes only the directory link. The conversation, its messages, and customer links are untouched. */
    public function unlink(Conversation $conversation, DirectoryPerson|DirectoryOrganization $owner, ?User $actor = null): bool
    {
        $deleted = ConversationLink::query()
            ->where('conversation_id', $conversation->id)
            ->where('linkable_type', $owner->getMorphClass())
            ->where('linkable_id', $owner->getKey())
            ->delete();

        if ($deleted === 0) {
            return false;
        }

        $this->audit->record($conversation, 'directory_unlinked', $actor, $owner, [
            'name' => $this->nameOf($owner),
        ]);

        return true;
    }

    /** @return Collection<int, DirectoryPerson|DirectoryOrganization> */
    public function linkedFor(Conversation $conversation): Collection
    {
        return ConversationLink::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('linkable_type', ['person', 'organization'])
            ->with('linkable')
            ->get()
            ->map(fn (ConversationLink $link) => $link->linkable)
            ->filter()
            ->values();
    }

    /**
     * Link historical conversations whose phone or email thread belongs to this record. An endpoint that
     * another active record also holds is ambiguous and is skipped and counted, never linked. Safe to repeat.
     *
     * @return array{linked: int, already_linked: int, skipped_ambiguous: int}
     */
    public function claimHistorical(DirectoryPerson|DirectoryOrganization $owner, ?User $actor = null): array
    {
        $result = ['linked' => 0, 'already_linked' => 0, 'skipped_ambiguous' => 0];

        DB::transaction(function () use ($owner, $actor, &$result): void {
            foreach ($owner->endpoints()->whereIn('channel', [EndpointChannel::Phone->value, EndpointChannel::Email->value])->get() as $endpoint) {
                /** @var DirectoryEndpoint $endpoint */
                $normalized = (string) $endpoint->normalized_value;
                if ($normalized === '') {
                    continue;
                }

                $surface = $endpoint->channel === EndpointChannel::Phone ? ConversationContactSurface::Phone : ConversationContactSurface::Email;
                $conversations = Conversation::query()
                    ->where('contact_surface', $surface)
                    ->where('contact_address', $normalized)
                    ->get();

                if ($conversations->isEmpty()) {
                    continue;
                }

                if ($this->lookup->candidates($endpoint->channel, $normalized)->count() > 1) {
                    $result['skipped_ambiguous'] += $conversations->count();

                    continue;
                }

                foreach ($conversations as $conversation) {
                    $this->link($conversation, $owner, $actor, 'claim_history')
                        ? $result['linked']++
                        : $result['already_linked']++;
                }
            }
        });

        return $result;
    }

    /**
     * Conversations tied to an organization, across threads: linked to the organization itself, or to one of
     * its member contacts (reported with the contact's name). Newest activity first.
     *
     * @return Collection<int, array{conversation: Conversation, via: string|null}>
     */
    public function correspondenceFor(DirectoryOrganization $organization): Collection
    {
        $organization->loadMissing('people');
        $people = $organization->people->keyBy('id');

        $links = ConversationLink::query()
            ->where(function ($query) use ($organization, $people): void {
                $query->where(fn ($q) => $q->where('linkable_type', 'organization')->where('linkable_id', $organization->id));
                if ($people->isNotEmpty()) {
                    $query->orWhere(fn ($q) => $q->where('linkable_type', 'person')->whereIn('linkable_id', $people->keys()->all()));
                }
            })
            ->get();

        $conversations = Conversation::query()
            ->whereIn('id', $links->pluck('conversation_id')->unique()->all())
            ->orderByDesc('updated_at')
            ->get()
            ->keyBy('id');

        return $conversations->map(function (Conversation $conversation) use ($links, $people): array {
            $mine = $links->where('conversation_id', $conversation->id);
            $direct = $mine->contains(fn (ConversationLink $link): bool => $link->linkable_type === 'organization');
            $via = $direct ? null : $mine->map(fn (ConversationLink $link) => $people->get((int) $link->linkable_id)?->name())->filter()->first();

            return ['conversation' => $conversation, 'via' => $via];
        })->values();
    }

    /**
     * Conversations linked directly to one person, newest activity first.
     *
     * @return Collection<int, array{conversation: Conversation, via: string|null}>
     */
    public function correspondenceForPerson(DirectoryPerson $person): Collection
    {
        $ids = ConversationLink::query()
            ->where('linkable_type', 'person')
            ->where('linkable_id', $person->id)
            ->pluck('conversation_id');

        return Conversation::query()
            ->whereIn('id', $ids->all())
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Conversation $conversation): array => ['conversation' => $conversation, 'via' => null])
            ->values();
    }

    private function nameOf(DirectoryPerson|DirectoryOrganization $owner): string
    {
        return $owner instanceof DirectoryPerson ? $owner->name() : $owner->displayName();
    }
}
