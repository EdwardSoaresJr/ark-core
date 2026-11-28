<?php

namespace App\Ark\Operations\Communications;

/**
 * Authoritative All Inbox destination.
 *
 * Primary Communications navigation opens here with every discoverable
 * conversation. Workflow status is metadata on each row, not a separate inbox.
 */
final class CommunicationsInbox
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

        return ['filter' => 'all'] + $params;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public static function url(array $params = []): string
    {
        return route(self::routeName(), self::params($params));
    }
}
