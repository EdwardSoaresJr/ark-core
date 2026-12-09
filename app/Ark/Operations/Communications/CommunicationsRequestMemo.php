<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Runtime\DatabaseReadScope;

/**
 * Remembers read-only communications lookups for the rest of this unit of work.
 *
 * Scoped by {@see DatabaseReadScope} so tenant switches cannot reuse another shop's
 * answers. Flushed at HTTP terminate and every queue job boundary — never a
 * cross-request cache, and never retained across mutations that call forget().
 */
final class CommunicationsRequestMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    public function remember(string $key, callable $resolve): mixed
    {
        $key = DatabaseReadScope::key()."\0".$key;

        if (array_key_exists($key, $this->values)) {
            return $this->values[$key];
        }

        return $this->values[$key] = $resolve();
    }

    public function forget(string $key): void
    {
        unset($this->values[DatabaseReadScope::key()."\0".$key]);
    }

    public function flush(): void
    {
        $this->values = [];
    }

    /**
     * Drop remembered communications rows at a request or queue-job boundary.
     * Long-running workers keep this object; the next unit of work must not see the last one.
     */
    public static function beginUnitOfWork(): void
    {
        if (app()->resolved(self::class)) {
            app(self::class)->flush();
        }
    }
}
