<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Personal and shop-wide pin preferences. Ordering overlay — not conversation state.
 * Shop pins use user_id = 0 so MySQL unique indexes stay singular.
 */
final class ConversationPinning
{
    public const SHOP_USER_ID = 0;

    public function __construct(private readonly ConversationCollaborationAudit $audit) {}

    public function pinPersonal(Conversation $conversation, User $actor): ConversationPin
    {
        return ConversationPin::query()->updateOrCreate(
            [
                'conversation_id' => $conversation->id,
                'scope' => ConversationPin::SCOPE_PERSONAL,
                'user_id' => $actor->id,
            ],
            [
                'pinned_by_user_id' => $actor->id,
                'pinned_at' => now(),
            ],
        );
    }

    public function unpinPersonal(Conversation $conversation, User $actor): void
    {
        ConversationPin::query()
            ->where('conversation_id', $conversation->id)
            ->where('scope', ConversationPin::SCOPE_PERSONAL)
            ->where('user_id', $actor->id)
            ->delete();
    }

    public function pinShop(Conversation $conversation, User $actor): ConversationPin
    {
        $pin = ConversationPin::query()->updateOrCreate(
            [
                'conversation_id' => $conversation->id,
                'scope' => ConversationPin::SCOPE_SHOP,
                'user_id' => self::SHOP_USER_ID,
            ],
            [
                'pinned_by_user_id' => $actor->id,
                'pinned_at' => now(),
            ],
        );

        $this->audit->record($conversation, 'shop_pinned', $actor);

        return $pin;
    }

    public function unpinShop(Conversation $conversation, User $actor): void
    {
        $deleted = ConversationPin::query()
            ->where('conversation_id', $conversation->id)
            ->where('scope', ConversationPin::SCOPE_SHOP)
            ->where('user_id', self::SHOP_USER_ID)
            ->delete();

        if ($deleted > 0) {
            $this->audit->record($conversation, 'shop_unpinned', $actor);
        }
    }

    public function isPinnedPersonal(Conversation $conversation, User $actor): bool
    {
        return ConversationPin::query()
            ->where('conversation_id', $conversation->id)
            ->where('scope', ConversationPin::SCOPE_PERSONAL)
            ->where('user_id', $actor->id)
            ->exists();
    }

    public function isPinnedShop(Conversation $conversation): bool
    {
        return ConversationPin::query()
            ->where('conversation_id', $conversation->id)
            ->where('scope', ConversationPin::SCOPE_SHOP)
            ->where('user_id', self::SHOP_USER_ID)
            ->exists();
    }

    /**
     * @return list<int>
     */
    public function effectivePinnedConversationIds(User $viewer): array
    {
        return ConversationPin::query()
            ->where(function ($query) use ($viewer): void {
                $query->where(function ($personal) use ($viewer): void {
                    $personal->where('scope', ConversationPin::SCOPE_PERSONAL)
                        ->where('user_id', $viewer->id);
                })->orWhere(function ($shop): void {
                    $shop->where('scope', ConversationPin::SCOPE_SHOP)
                        ->where('user_id', self::SHOP_USER_ID);
                });
            })
            ->distinct()
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $conversationIds
     * @return array<int, array{personal: bool, shop: bool}>
     */
    public function pinStateFor(User $viewer, array $conversationIds): array
    {
        if ($conversationIds === []) {
            return [];
        }

        $rows = ConversationPin::query()
            ->whereIn('conversation_id', $conversationIds)
            ->where(function ($query) use ($viewer): void {
                $query->where(function ($personal) use ($viewer): void {
                    $personal->where('scope', ConversationPin::SCOPE_PERSONAL)
                        ->where('user_id', $viewer->id);
                })->orWhere(function ($shop): void {
                    $shop->where('scope', ConversationPin::SCOPE_SHOP)
                        ->where('user_id', self::SHOP_USER_ID);
                });
            })
            ->get(['conversation_id', 'scope']);

        $state = [];
        foreach ($conversationIds as $id) {
            $state[(int) $id] = ['personal' => false, 'shop' => false];
        }

        foreach ($rows as $row) {
            $id = (int) $row->conversation_id;
            if ($row->scope === ConversationPin::SCOPE_PERSONAL) {
                $state[$id]['personal'] = true;
            }
            if ($row->scope === ConversationPin::SCOPE_SHOP) {
                $state[$id]['shop'] = true;
            }
        }

        return $state;
    }

    /**
     * Active Inbox pinned conversations for the viewer (excludes Archive/Spam).
     *
     * @return Collection<int, Conversation>
     */
    public function activePinnedConversations(User $viewer, int $limit = 100): Collection
    {
        $ids = $this->effectivePinnedConversationIds($viewer);
        if ($ids === []) {
            return collect();
        }

        return Conversation::query()
            ->whereIn('id', $ids)
            ->whereIn('status', [
                ConversationStatus::Open->value,
                ConversationStatus::Resolved->value,
            ])
            ->orderByDesc('posture_changed_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }
}
