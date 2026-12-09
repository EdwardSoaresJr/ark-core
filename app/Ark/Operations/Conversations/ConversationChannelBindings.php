<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Bind normalized channel addresses to a canonical Conversation.
 * Active bindings are the ownership source for routing — not mutable Customer fields.
 * Source labels are audit metadata only and never authorize transfer.
 */
final class ConversationChannelBindings
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationContactKey $keys,
    ) {}

    public function writesEnabled(): bool
    {
        return $this->canonical->writesEnabled();
    }

    public function enabled(): bool
    {
        return $this->writesEnabled();
    }

    /**
     * Create or confirm an active binding on $conversation when no other active owner exists.
     * Never steals another conversation's active binding.
     */
    public function bind(
        Conversation $conversation,
        ConversationContactSurface $surface,
        string $address,
        string $source = 'resolver',
        ?Carbon $validFrom = null,
    ): ?ConversationChannelBinding {
        if (! $this->writesEnabled()) {
            return null;
        }

        if (! $this->isBindableSurface($surface)) {
            return null;
        }

        $normalized = $this->keys->normalize($surface, $address);
        if ($normalized === null) {
            return null;
        }

        $authority = $this->canonical->resolve($conversation);

        return DB::transaction(function () use ($authority, $surface, $normalized, $source, $validFrom): ?ConversationChannelBinding {
            $active = $this->lockActive($surface, $normalized);

            if ($active instanceof ConversationChannelBinding) {
                // Foreign active owner — never steal; source labels are not authorization.
                return (int) $active->conversation_id === (int) $authority->id
                    ? $active
                    : null;
            }

            return $this->createActive($authority, $surface, $normalized, $source, $validFrom);
        });
    }

    /**
     * Adopt an unmatched endpoint's self-binding onto the customer hub.
     * Allowed only when the active binding belongs to $fromEndpoint (the storage row being adopted).
     */
    public function adoptFromEndpoint(
        Conversation $hub,
        Conversation $fromEndpoint,
        ConversationContactSurface $surface,
        string $address,
        string $source = 'adoption',
    ): ?ConversationChannelBinding {
        if (! $this->writesEnabled()) {
            return null;
        }

        if (! $this->isBindableSurface($surface)) {
            return null;
        }

        $normalized = $this->keys->normalize($surface, $address);
        if ($normalized === null) {
            return null;
        }

        $authority = $this->canonical->resolve($hub);

        return DB::transaction(function () use ($authority, $fromEndpoint, $surface, $normalized, $source): ?ConversationChannelBinding {
            $active = $this->lockActive($surface, $normalized);

            if ($active instanceof ConversationChannelBinding) {
                if ((int) $active->conversation_id === (int) $authority->id) {
                    return $active;
                }

                // Only the unmatched endpoint being adopted may surrender its self-binding.
                if ((int) $active->conversation_id !== (int) $fromEndpoint->id) {
                    return null;
                }

                $active->forceFill([
                    'valid_to' => now(),
                    'active_slot' => null,
                ])->save();
            }

            return $this->createActive($authority, $surface, $normalized, $source, now());
        });
    }

    /**
     * End active binding for an address on a conversation (contact info change).
     * Does not clear historical redirects or move messages.
     */
    public function end(
        Conversation $conversation,
        ConversationContactSurface $surface,
        string $address,
        ?Carbon $endedAt = null,
    ): void {
        if (! $this->writesEnabled()) {
            return;
        }

        $normalized = $this->keys->normalize($surface, $address);
        if ($normalized === null) {
            return;
        }

        ConversationChannelBinding::query()
            ->where('conversation_id', $conversation->id)
            ->where('channel_surface', $surface)
            ->where('normalized_address', $normalized)
            ->whereNull('valid_to')
            ->update([
                'valid_to' => $endedAt ?? now(),
                'active_slot' => null,
            ]);
    }

    public function activeOwner(
        ConversationContactSurface $surface,
        string $address,
    ): ?Conversation {
        $normalized = $this->keys->normalize($surface, $address);
        if ($normalized === null) {
            return null;
        }

        $binding = ConversationChannelBinding::query()
            ->where('channel_surface', $surface)
            ->where('normalized_address', $normalized)
            ->whereNull('valid_to')
            ->orderBy('id')
            ->first();

        if (! $binding instanceof ConversationChannelBinding) {
            return null;
        }

        $conversation = Conversation::query()->find($binding->conversation_id);

        return $conversation instanceof Conversation
            ? $this->canonical->resolve($conversation)
            : null;
    }

    private function isBindableSurface(ConversationContactSurface $surface): bool
    {
        return in_array($surface, [
            ConversationContactSurface::Phone,
            ConversationContactSurface::Email,
            ConversationContactSurface::Messenger,
            ConversationContactSurface::Website,
        ], true);
    }

    private function lockActive(
        ConversationContactSurface $surface,
        string $normalized,
    ): ?ConversationChannelBinding {
        return ConversationChannelBinding::query()
            ->where('channel_surface', $surface)
            ->where('normalized_address', $normalized)
            ->whereNull('valid_to')
            ->lockForUpdate()
            ->first();
    }

    private function createActive(
        Conversation $authority,
        ConversationContactSurface $surface,
        string $normalized,
        string $source,
        ?Carbon $validFrom,
    ): ConversationChannelBinding {
        if (! is_string($source) || $source === '') {
            throw new InvalidArgumentException('Binding source is required for audit.');
        }

        return ConversationChannelBinding::query()->create([
            'conversation_id' => $authority->id,
            'channel_surface' => $surface,
            'normalized_address' => $normalized,
            'valid_from' => $validFrom ?? now(),
            'valid_to' => null,
            'active_slot' => 1,
            'source' => $source,
        ]);
    }
}
