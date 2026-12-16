<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Http\Request;

/**
 * Server-issued create-only review confirmation.
 *
 * The client may post the issued token. Authority lives in the current session
 * and is bound to the reviewed definition, source version, and actor.
 */
final class CannedJobCreateReview
{
    public const SESSION_KEY = 'canned_jobs.create_review';

    public const TOKEN_FIELD = 'review_token';

    public const TTL_SECONDS = 900;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function issue(Request $request, array $payload, string $action, ?WorkTemplate $source = null): string
    {
        $token = bin2hex(random_bytes(32));

        $request->session()->put(self::SESSION_KEY, [
            'token_hash' => hash('sha256', $token),
            'user_id' => $request->user()?->id,
            'action' => $action,
            'source_id' => $source?->id,
            'lock_version' => $source !== null ? (int) $source->lock_version : null,
            'updated_at' => $source?->updated_at?->toJSON(),
            'payload_hash' => $this->fingerprint($payload),
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ]);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function consume(Request $request, array $payload, string $action, ?WorkTemplate $source = null): void
    {
        $state = $request->session()->pull(self::SESSION_KEY);
        $submitted = (string) $request->input(self::TOKEN_FIELD, '');

        abort_unless(is_array($state), 403);
        abort_unless($submitted !== '' && hash_equals((string) ($state['token_hash'] ?? ''), hash('sha256', $submitted)), 403);
        abort_unless(($state['user_id'] ?? null) === $request->user()?->id, 403);
        abort_unless(($state['action'] ?? null) === $action, 403);
        abort_unless((int) ($state['expires_at'] ?? 0) >= now()->getTimestamp(), 403);
        abort_unless(hash_equals((string) ($state['payload_hash'] ?? ''), $this->fingerprint($payload)), 403);

        if ($source !== null) {
            abort_unless((int) ($state['source_id'] ?? 0) === (int) $source->id, 403);
            abort_unless((int) ($state['lock_version'] ?? 0) === (int) $source->lock_version, 403);
            abort_unless(($state['updated_at'] ?? null) === $source->updated_at?->toJSON(), 403);
        }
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

    private function blankToNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
