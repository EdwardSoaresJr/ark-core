<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cycle-free, tenant-scoped canonical redirect resolution.
 * Historical messages stay on the storage conversation; authority follows the redirect chain.
 *
 * Reads always honor existing redirects (even if the write gate is off) so ownership of
 * communications received while canonical authority was enabled is never compromised.
 */
final class ConversationCanonical
{
    /** Whether new redirects / bindings / activity writes are enabled. */
    public function writesEnabled(): bool
    {
        return (bool) config('ark-communications.canonical_authority', true);
    }

    /** @deprecated Use writesEnabled(); kept for call-site compatibility. */
    public function enabled(): bool
    {
        return $this->writesEnabled();
    }

    public function resolve(Conversation $conversation): Conversation
    {
        // Callers often hold a pre-redirect Eloquent instance after forCustomer/adoption
        // mutated the row. Always honor the stored redirect so timeline/list ownership
        // follows the DB authority, not a stale in-memory null.
        if ($conversation->exists && $conversation->canonical_conversation_id === null) {
            $storedCanonicalId = self::queryCanonicalId((int) $conversation->id);
            if ($storedCanonicalId !== null) {
                $conversation->setAttribute('canonical_conversation_id', $storedCanonicalId);
            }
        }

        if ($conversation->canonical_conversation_id === null) {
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

    private static function queryCanonicalId(int $conversationId): ?int
    {
        $value = Conversation::query()->whereKey($conversationId)->value('canonical_conversation_id');

        return $value !== null ? (int) $value : null;
    }

    public function resolveId(int $conversationId): ?Conversation
    {
        $conversation = Conversation::query()->find($conversationId);

        return $conversation instanceof Conversation ? $this->resolve($conversation) : null;
    }

    /**
     * Point $from at $to as canonical authority. Both rows stay; messages are not moved.
     * Refuses cross-customer stamped ownership and self/cycles.
     */
    public function redirect(Conversation $from, Conversation $to, string $source = 'adoption'): Conversation
    {
        if (! $this->writesEnabled()) {
            return $from;
        }

        $target = $this->resolve($to);

        if ((int) $from->id === (int) $target->id) {
            return $from;
        }

        return DB::transaction(function () use ($from, $target): Conversation {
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
     * Archive a redirected endpoint's surface address so the normalized address can be
     * reused for a new unmatched authority without clearing historical ownership/redirect.
     * Format: {normalized}#hist:{endpointId} — keeps conv_surface_addr_unique intact.
     */
    public function archiveSurfaceAddressForReuse(Conversation $endpoint, string $normalizedAddress): Conversation
    {
        if ($endpoint->canonical_conversation_id === null) {
            return $endpoint;
        }

        if ((string) $endpoint->contact_address !== $normalizedAddress) {
            return $endpoint;
        }

        $archived = $normalizedAddress.'#hist:'.$endpoint->id;
        if (strlen($archived) > 191) {
            $archived = substr($normalizedAddress, 0, max(1, 191 - 20)).'#hist:'.$endpoint->id;
        }

        $endpoint->forceFill(['contact_address' => $archived])->save();

        return $endpoint->fresh() ?? $endpoint;
    }
}
