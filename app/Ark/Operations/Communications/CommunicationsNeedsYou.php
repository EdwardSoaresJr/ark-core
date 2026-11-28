<?php

namespace App\Ark\Operations\Communications;

/**
 * Explicit Needs attention deep link into the unified inbox.
 *
 * Primary Communications navigation opens {@see CommunicationsInbox} (All).
 * Use this only when the caller intentionally wants the Needs attention filter
 * (pressure bar, interrupt, attention queue redirects).
 */
final class CommunicationsNeedsYou
{
    public static function routeName(): string
    {
        return 'operations.communications.inbox';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public static function params(array $params = []): array
    {
        unset($params['filter'], $params['turn']);

        return ['filter' => 'needs'] + $params;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function url(array $params = []): string
    {
        return route(self::routeName(), self::params($params));
    }
}
