<?php

namespace App\Ark\Operations\Communications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Short layout cache for conversation, waiting, and call-session lookups.
 *
 * Keys include the location database, tenant, and user. Communications and
 * telephony pages bypass the cache so those screens stay live. Authorization
 * still runs before a caller reads or writes an entry.
 */
final class LayoutAttentionCache
{
    public const TTL_SECONDS = 8;

    public static function remember(string $kind, ?int $userId, ?int $lastSeen, callable $build): mixed
    {
        if ($userId === null || self::bypass()) {
            return $build();
        }

        return Cache::remember(self::key($kind, $userId, $lastSeen), self::TTL_SECONDS, $build);
    }

    public static function key(string $kind, int $userId, ?int $lastSeen): string
    {
        $database = (string) DB::connection()->getDatabaseName();
        $tenant = function_exists('tenant') && is_object(tenant())
            ? (string) tenant()->getTenantKey()
            : 'central';

        return 'ark-layout:'.$tenant.':'.$database.':'.$userId.':'.($lastSeen ?? 'null').':'.$kind;
    }

    public static function bypass(): bool
    {
        $request = app()->bound('request') ? request() : null;
        if (! $request instanceof Request) {
            return true;
        }

        return $request->routeIs(
            'operations.communications.*',
            'operations.telephony.*',
            'operations.conversations.*',
        );
    }
}
