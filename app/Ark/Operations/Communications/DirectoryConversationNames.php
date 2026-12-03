<?php

declare(strict_types=1);

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;

/**
 * The directory name a Communications row shows instead of a raw phone or email: the linked person, else
 * the linked organization, from conversation_links. Batch only (two or three queries for any page of rows).
 */
final class DirectoryConversationNames
{
    /** @var array<int, string|null> Request-local conversation id => directory name (null = looked up, none). */
    private array $conversationCache = [];

    /** @var array<string, string|null> Request-local normalized phone => directory name (null = looked up, none). */
    private array $phoneCache = [];

    /**
     * @param  iterable<int|string>  $conversationIds
     * @return array<int, string> conversation id => directory name
     */
    public function forConversations(iterable $conversationIds): array
    {
        $ids = collect($conversationIds)->map(fn ($id): int => (int) $id)->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $missing = $ids->reject(fn (int $id): bool => array_key_exists($id, $this->conversationCache))->values();

        if ($missing->isNotEmpty()) {
            foreach ($this->resolveConversationNames($missing->all()) as $conversationId => $name) {
                $this->conversationCache[$conversationId] = $name;
            }

            foreach ($missing as $conversationId) {
                $this->conversationCache[$conversationId] ??= null;
            }
        }

        $names = [];
        foreach ($ids as $conversationId) {
            $name = $this->conversationCache[$conversationId] ?? null;
            if (is_string($name) && $name !== '') {
                $names[$conversationId] = $name;
            }
        }

        return $names;
    }

    /**
     * Calls have no conversation row of their own: use the phone thread for the same number.
     *
     * @param  iterable<string|null>  $normalizedPhones
     * @return array<string, string> normalized phone => directory name
     */
    public function forPhones(iterable $normalizedPhones): array
    {
        $phones = collect($normalizedPhones)->filter(fn ($phone): bool => is_string($phone) && $phone !== '')->unique()->values();

        if ($phones->isEmpty()) {
            return [];
        }

        $missing = $phones->reject(fn (string $phone): bool => array_key_exists($phone, $this->phoneCache))->values();

        if ($missing->isNotEmpty()) {
            $conversations = Conversation::query()
                ->where('contact_surface', ConversationContactSurface::Phone)
                ->whereIn('contact_address', $missing->all())
                ->get(['id', 'contact_address']);
            $names = $this->forConversations($conversations->pluck('id'));

            foreach ($conversations as $conversation) {
                $phone = (string) $conversation->contact_address;
                $this->phoneCache[$phone] = $names[(int) $conversation->id] ?? null;
            }

            foreach ($missing as $phone) {
                $this->phoneCache[$phone] ??= null;
            }
        }

        $byPhone = [];
        foreach ($phones as $phone) {
            $name = $this->phoneCache[$phone] ?? null;
            if (is_string($name) && $name !== '') {
                $byPhone[$phone] = $name;
            }
        }

        return $byPhone;
    }

    /**
     * @param  list<int>  $conversationIds
     * @return array<int, string>
     */
    private function resolveConversationNames(array $conversationIds): array
    {
        $links = ConversationLink::query()
            ->whereIn('conversation_id', $conversationIds)
            ->whereIn('linkable_type', ['person', 'organization'])
            ->orderBy('id')
            ->get(['conversation_id', 'linkable_type', 'linkable_id']);

        if ($links->isEmpty()) {
            return [];
        }

        $people = DirectoryPerson::query()->active()
            ->whereIn('id', $links->where('linkable_type', 'person')->pluck('linkable_id')->unique()->all())
            ->get()->keyBy('id');
        $organizations = DirectoryOrganization::query()->active()
            ->whereIn('id', $links->where('linkable_type', 'organization')->pluck('linkable_id')->unique()->all())
            ->get()->keyBy('id');

        $names = [];
        foreach ($links->groupBy('conversation_id') as $conversationId => $rows) {
            $person = $rows->where('linkable_type', 'person')->map(fn ($row) => $people->get((int) $row->linkable_id))->filter()->first();
            $organization = $rows->where('linkable_type', 'organization')->map(fn ($row) => $organizations->get((int) $row->linkable_id))->filter()->first();
            $name = $person instanceof DirectoryPerson ? $person->name() : ($organization instanceof DirectoryOrganization ? $organization->displayName() : '');

            if (trim($name) !== '') {
                $names[(int) $conversationId] = $name;
            }
        }

        return $names;
    }
}
