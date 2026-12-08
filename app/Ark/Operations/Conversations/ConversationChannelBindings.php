<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Bind normalized channel addresses to a canonical Conversation.
 * Active bindings are the ownership source for reads — not mutable Customer fields.
 */
final class ConversationChannelBindings
{
    public function __construct(
        private readonly ConversationCanonical $canonical,
        private readonly ConversationContactKey $keys,
    ) {}

    public function enabled(): bool
    {
        return $this->canonical->enabled();
    }

    public function bind(
        Conversation $conversation,
        ConversationContactSurface $surface,
        string $address,
        string $source = 'resolver',
        ?Carbon $validFrom = null,
    ): ?ConversationChannelBinding {
        if (! $this->enabled()) {
            return null;
        }

        if (! in_array($surface, [
            ConversationContactSurface::Phone,
            ConversationContactSurface::Email,
            ConversationContactSurface::Messenger,
            ConversationContactSurface::Website,
        ], true)) {
            return null;
        }

        $normalized = $this->keys->normalize($surface, $address);
        if ($normalized === null) {
            return null;
        }

        $authority = $this->canonical->resolve($conversation);

        return DB::transaction(function () use ($authority, $surface, $normalized, $source, $validFrom): ConversationChannelBinding {
            $active = ConversationChannelBinding::query()
                ->where('channel_surface', $surface)
                ->where('normalized_address', $normalized)
                ->whereNull('valid_to')
                ->lockForUpdate()
                ->first();

            if ($active instanceof ConversationChannelBinding
                && (int) $active->conversation_id === (int) $authority->id) {
                return $active;
            }

            // Adoption / customer association may move an unmatched self-binding onto the hub.
            if ($active instanceof ConversationChannelBinding
                && in_array($source, ['adoption', 'customer', 'reassign'], true)) {
                $active->forceFill(['valid_to' => now()])->save();
            } elseif ($active instanceof ConversationChannelBinding) {
                // Ordinary binds never steal another conversation's active address.
                return $active;
            }

            return ConversationChannelBinding::query()->create([
                'conversation_id' => $authority->id,
                'channel_surface' => $surface,
                'normalized_address' => $normalized,
                'valid_from' => $validFrom ?? now(),
                'valid_to' => null,
                'source' => $source,
            ]);
        });
    }

    /**
     * Move active ownership of an address onto $to (ends prior binding first).
     */
    public function transferTo(
        Conversation $to,
        ConversationContactSurface $surface,
        string $address,
        string $source = 'reassign',
    ): ?ConversationChannelBinding {
        return $this->bind($to, $surface, $address, $source);
    }

    /**
     * End active binding for an address on a conversation (contact info change / reassignment).
     */
    public function end(
        Conversation $conversation,
        ConversationContactSurface $surface,
        string $address,
        ?Carbon $endedAt = null,
    ): void {
        if (! $this->enabled()) {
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
            ->update(['valid_to' => $endedAt ?? now()]);
    }

    public function activeOwner(
        ConversationContactSurface $surface,
        string $address,
    ): ?Conversation {
        if (! $this->enabled()) {
            return null;
        }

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
}
