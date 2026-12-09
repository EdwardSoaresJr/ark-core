<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsRequestMemo;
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
    public function __construct(
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    /**
     * Whether Stage 1 writes and Stage 2 canonical presentation are active for this request.
     *
     * Master off → always false. Master on + empty tenant allowlist → on (standalone / dedicated).
     * Master on + allowlist → only when the current Stancl tenant key is listed.
     * Queue workers and HTTP both evaluate against the initialized tenant; no tenant → allowlist denied.
     */
    public function writesEnabled(): bool
    {
        if (! (bool) config('ark-communications.canonical_authority', false)) {
            return false;
        }

        $allowlist = config('ark-communications.canonical_authority_tenants', []);
        if (! is_array($allowlist)) {
            $allowlist = [];
        }
        $allowlist = array_values(array_filter(array_map(
            static fn ($value): string => trim((string) $value),
            $allowlist,
        ), static fn (string $value): bool => $value !== ''));

        if ($allowlist === []) {
            return true;
        }

        $tenantKey = $this->currentTenantKey();
        if ($tenantKey === null) {
            return false;
        }

        return in_array($tenantKey, $allowlist, true);
    }

    /** @deprecated Use writesEnabled(); kept for call-site compatibility. */
    public function enabled(): bool
    {
        return $this->writesEnabled();
    }

    private function currentTenantKey(): ?string
    {
        // Test / worker seam: bind a string key without booting Stancl in Core Pest.
        if (app()->bound('ark.communications.tenant_key')) {
            $bound = app('ark.communications.tenant_key');

            return filled($bound) ? (string) $bound : null;
        }

        if (! function_exists('tenant')) {
            return null;
        }

        try {
            $tenant = tenant();
        } catch (\Throwable) {
            return null;
        }

        if ($tenant === null) {
            return null;
        }

        $key = $tenant->getTenantKey() ?? $tenant->getKey() ?? null;

        return filled($key) ? (string) $key : null;
    }

    public function resolve(Conversation $conversation): Conversation
    {
        if (! $conversation->exists) {
            return $this->resolveUncached($conversation);
        }

        $id = (int) $conversation->id;

        // Memoize the authority id only — never an Eloquent instance. Cached models retain
        // wasRecentlyCreated and other request-local flags that break later callers.
        /** @var int $canonicalId */
        $canonicalId = $this->memo->remember('canonical.resolve.'.$id, function () use ($conversation): int {
            return (int) $this->resolveUncached($conversation)->id;
        });

        if ($canonicalId === $id) {
            return $conversation;
        }

        return Conversation::query()->find($canonicalId) ?? $conversation;
    }

    private function resolveUncached(Conversation $conversation): Conversation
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

            // Redirect mutated authority; drop request memos that keyed the old chain.
            $this->memo->forget('canonical.resolve.'.(int) $locked->id);
            $this->memo->forget('canonical.storage.'.(int) $locked->id);
            $this->memo->forget('canonical.storage.'.(int) $canonical->id);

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
