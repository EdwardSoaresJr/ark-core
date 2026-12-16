<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Server-issued create-only review confirmation.
 *
 * The client may post the issued token. Authority lives in the current session
 * and is bound to the reviewed definition, source version, and actor.
 *
 * Session pull alone is not atomic across concurrent requests. Core and SaaS
 * session drivers (file, database, redis, array) do not serialize overlapping
 * POSTs. Consumption is an atomic shop-database update of an unused token row.
 */
final class CannedJobCreateReview
{
    public const SESSION_KEY = 'canned_jobs.create_review';

    public const DRAFT_KEY = 'canned_jobs.create_draft';

    public const DUPLICATE_DRAFT_KEY = 'canned_jobs.duplicate_draft';

    public const TOKEN_FIELD = 'review_token';

    public const TTL_SECONDS = 900;

    public const TABLE = 'ark_canned_job_review_tokens';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function issue(Request $request, array $payload, string $action, ?WorkTemplate $source = null): string
    {
        abort_unless(Schema::hasTable(self::TABLE), 403);

        $token = bin2hex(random_bytes(32));
        $state = [
            'token_hash' => hash('sha256', $token),
            'user_id' => $request->user()?->id,
            'action' => $action,
            'source_id' => $source?->id,
            'lock_version' => $source !== null ? (int) $source->lock_version : null,
            'updated_at' => $source?->updated_at?->toJSON(),
            'payload_hash' => $this->fingerprint($payload),
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ];

        DB::table(self::TABLE)->insert([
            'token_hash' => $state['token_hash'],
            'user_id' => $state['user_id'],
            'session_id' => (string) $request->session()->getId(),
            'action' => $action,
            'source_id' => $state['source_id'],
            'lock_version' => $state['lock_version'],
            'source_updated_at' => $state['updated_at'],
            'payload_hash' => $state['payload_hash'],
            'expires_at' => now()->addSeconds(self::TTL_SECONDS),
            'consumed_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $request->session()->put(self::SESSION_KEY, $state);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function consume(Request $request, array $payload, string $action, ?WorkTemplate $source = null): array
    {
        abort_unless(Schema::hasTable(self::TABLE), 403);

        $state = $request->session()->get(self::SESSION_KEY);
        $submitted = (string) $request->input(self::TOKEN_FIELD, '');
        $tokenHash = hash('sha256', $submitted);

        abort_unless(is_array($state), 403);
        abort_unless($submitted !== '' && hash_equals((string) ($state['token_hash'] ?? ''), $tokenHash), 403);
        abort_unless(($state['user_id'] ?? null) === $request->user()?->id, 403);
        abort_unless(($state['action'] ?? null) === $action, 403);
        abort_unless((int) ($state['expires_at'] ?? 0) >= now()->getTimestamp(), 403);
        abort_unless(hash_equals((string) ($state['payload_hash'] ?? ''), $this->fingerprint($payload)), 403);

        $consumed = DB::table(self::TABLE)
            ->where('token_hash', $tokenHash)
            ->where('user_id', $request->user()?->id)
            ->where('action', $action)
            ->whereNull('consumed_at')
            ->where('expires_at', '>=', now())
            ->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);

        abort_unless($consumed === 1, 403);

        $request->session()->forget(self::SESSION_KEY);

        $row = DB::table(self::TABLE)->where('token_hash', $tokenHash)->first();
        abort_unless($row !== null, 403);
        abort_unless(hash_equals((string) $row->payload_hash, $this->fingerprint($payload)), 403);

        if ($source !== null) {
            abort_unless((int) ($state['source_id'] ?? 0) === (int) $source->id, 403);
            abort_unless((int) ($row->source_id ?? 0) === (int) $source->id, 403);
            abort_unless((int) ($state['lock_version'] ?? 0) === (int) $source->lock_version, 403);
            abort_unless((int) ($row->lock_version ?? 0) === (int) $source->lock_version, 403);
            abort_unless(($state['updated_at'] ?? null) === $source->updated_at?->toJSON(), 403);
            abort_unless(($row->source_updated_at ?? null) === $source->updated_at?->toJSON(), 403);
        }

        return [
            'token_hash' => $tokenHash,
            'user_id' => (int) $row->user_id,
            'action' => (string) $row->action,
            'source_id' => $row->source_id !== null ? (int) $row->source_id : null,
            'lock_version' => $row->lock_version !== null ? (int) $row->lock_version : null,
            'updated_at' => $row->source_updated_at,
            'payload_hash' => (string) $row->payload_hash,
        ];
    }

    public function hasToken(Request $request): bool
    {
        return filled($request->input(self::TOKEN_FIELD));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function fingerprint(array $payload): string
    {
        $canonical = [
            'title' => (string) ($payload['title'] ?? ''),
            'description' => $this->blankToNull($payload['description'] ?? null),
            'internal_note' => $this->blankToNull($payload['internal_note'] ?? null),
            'recommendation_intent' => $this->blankToNull($payload['recommendation_intent'] ?? null),
            'recommendation_priority' => $this->blankToNull($payload['recommendation_priority'] ?? null),
            'information_only' => (bool) ($payload['information_only'] ?? false),
            'category_id' => $this->fingerprintCategory($payload),
            'lines' => [],
        ];

        foreach (array_values($payload['lines'] ?? []) as $line) {
            $row = is_array($line) ? $line : [];
            $canonical['lines'][] = [
                'type' => (string) ($row['type'] ?? ''),
                'description' => (string) ($row['description'] ?? ''),
                'quantity' => $this->blankToNull($row['quantity'] ?? null),
                'unit_price' => CatalogMoney::isBlank($row['unit_price'] ?? null) ? null : trim((string) $row['unit_price']),
                'part_cost' => CatalogMoney::isBlank($row['part_cost'] ?? null) ? null : trim((string) $row['part_cost']),
            ];
        }

        return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function rememberDraft(Request $request, array $payload, string $action, ?WorkTemplate $source = null): void
    {
        $request->session()->put(self::DRAFT_KEY, [
            'action' => $action,
            'source_id' => $source?->id,
            'payload' => $payload,
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function draft(Request $request, bool $canPrice): ?array
    {
        $draft = $request->session()->get(self::DRAFT_KEY);
        if (! is_array($draft) || ($draft['action'] ?? null) !== 'create' || ! is_array($draft['payload'] ?? null)) {
            return null;
        }

        return $this->authorizedDraft($draft['payload'], $canPrice);
    }

    public function abandonReview(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }

    public function clearDraft(Request $request): void
    {
        $request->session()->forget(self::DRAFT_KEY);
        $request->session()->forget(self::DUPLICATE_DRAFT_KEY);
        $this->abandonReview($request);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function authorizedDraft(array $payload, bool $canPrice): array
    {
        $lines = [];
        foreach (array_values($payload['lines'] ?? []) as $line) {
            $row = is_array($line) ? $line : [];
            if (! $canPrice) {
                $row['unit_price'] = '';
                $row['part_cost'] = '';
            }
            $lines[] = $row;
        }
        $payload['lines'] = $lines;

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function fingerprintCategory(array $payload): int|string|null
    {
        if (! array_key_exists('category_id', $payload) || $payload['category_id'] === null || $payload['category_id'] === '') {
            return null;
        }

        if (is_int($payload['category_id']) && $payload['category_id'] > 0) {
            return $payload['category_id'];
        }

        return 'invalid:'.json_encode($payload['category_id']);
    }

    private function blankToNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
