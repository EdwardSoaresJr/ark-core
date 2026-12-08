<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cycle-free, tenant-scoped canonical redirect resolution.
 * Historical messages stay on the storage conversation; authority follows the redirect chain.
 */
final class ConversationCanonical
{
    public function enabled(): bool
    {
        return (bool) config('ark-communications.canonical_authority', true);
    }

    public function resolve(Conversation $conversation): Conversation
    {
        if (! $this->enabled() || $conversation->canonical_conversation_id === null) {
            return $conversation;
        }

        $seen = [(int) $conversation->id];
        $current = $conversation;

        while ($current->canonical_conversation_id !== null) {
            $nextId = (int) $current->canonical_conversation_id;
            if (in_array($nextId, $seen, true)) {
                throw new RuntimeException('Conversation canonical redirect cycle detected at #'.$nextId);
            }
            $seen[] = $nextId;

            $next = Conversation::query()->find($nextId);
            if (! $next instanceof Conversation) {
                return $current;
            }
            $current = $next;
        }

        return $current;
    }

    /**
     * Point $from at $to as canonical authority. Both rows stay; messages are not moved.
     * Refuses cross-customer stamped ownership and self/cycles.
     */
    public function redirect(Conversation $from, Conversation $to, string $source = 'adoption'): Conversation
    {
        if (! $this->enabled()) {
            return $from;
        }

        $target = $this->resolve($to);

        if ((int) $from->id === (int) $target->id) {
            return $from;
        }

        return DB::transaction(function () use ($from, $target, $source): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->whereKey($from->id)->lockForUpdate()->firstOrFail();
            $canonical = $this->resolve(
                Conversation::query()->whereKey($target->id)->lockForUpdate()->firstOrFail()
            );

            if ((int) $locked->id === (int) $canonical->id) {
                return $locked;
            }

            if ($locked->customer_id !== null
                && $canonical->customer_id !== null
                && (int) $locked->customer_id !== (int) $canonical->customer_id) {
                return $locked;
            }

            // Never redirect a customer hub into an endpoint.
            if ($locked->contact_surface === ConversationContactSurface::Customer) {
                return $locked;
            }

            $locked->forceFill([
                'canonical_conversation_id' => $canonical->id,
            ])->save();

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Clear redirect so the endpoint may again be an unmatched authority (e.g. phone reassigned away).
     */
    public function clearRedirect(Conversation $conversation): Conversation
    {
        if ($conversation->canonical_conversation_id === null) {
            return $conversation;
        }

        $conversation->forceFill(['canonical_conversation_id' => null])->save();

        return $conversation->fresh() ?? $conversation;
    }
}
