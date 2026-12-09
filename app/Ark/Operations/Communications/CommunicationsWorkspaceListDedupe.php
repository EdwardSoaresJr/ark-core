<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\PhoneNumber;

/**
 * Collapse Communications workspace list rows that represent the same customer discussion.
 *
 * Conversation wins over lead over call. When multiple endpoint conversations share a
 * customer, keep one primary row and attach sibling channel labels — do not silently drop
 * SMS/email presence.
 */
final class CommunicationsWorkspaceListDedupe
{
    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function dedupe(array $items): array
    {
        // Alternative A Stage 2: canonical Conversation authorities are unique before
        // pagination. Presentation dedupe is no longer an architectural mechanism.
        if (app(ConversationCanonical::class)->writesEnabled()) {
            return array_values($items);
        }

        $customerByPhone = $this->buildCustomerByPhone($items);
        $winners = [];
        $members = [];

        foreach ($items as $item) {
            $key = $this->identityKey($item, $customerByPhone);

            if (! isset($winners[$key])) {
                $winners[$key] = $item;
                $members[$key] = [$item];

                continue;
            }

            $members[$key][] = $item;
            $winners[$key] = $this->prefer($winners[$key], $item);
        }

        foreach ($winners as $key => $winner) {
            $winners[$key] = $this->attachGroupedEndpoints($winner, $members[$key] ?? [$winner]);
        }

        return array_values($winners);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, int>  $customerByPhone
     */
    public function identityKey(array $item, array $customerByPhone = []): string
    {
        if (isset($item['customer_id']) && (int) $item['customer_id'] > 0) {
            return 'customer:'.(int) $item['customer_id'];
        }

        $normalized = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? ''));

        if ($normalized !== null && isset($customerByPhone[$normalized])) {
            return 'customer:'.$customerByPhone[$normalized];
        }

        if ($normalized !== null) {
            return 'phone:'.$normalized;
        }

        return (string) ($item['key'] ?? spl_object_hash((object) $item));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, int>
     */
    private function buildCustomerByPhone(array $items): array
    {
        $customerByPhone = [];

        foreach ($items as $item) {
            $normalized = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? ''));

            if ($normalized !== null && isset($item['customer_id']) && (int) $item['customer_id'] > 0) {
                $customerByPhone[$normalized] = (int) $item['customer_id'];
            }
        }

        return $customerByPhone;
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $candidate
     * @return array<string, mixed>
     */
    private function prefer(array $current, array $candidate): array
    {
        $currentRank = $this->kindRank((string) ($current['kind'] ?? ''));
        $candidateRank = $this->kindRank((string) ($candidate['kind'] ?? ''));

        if ($candidateRank !== $currentRank) {
            return $candidateRank > $currentRank ? $candidate : $current;
        }

        // Prefer a phone endpoint conversation over email when both are conversations.
        $surfaceBias = $this->surfaceBias($candidate) <=> $this->surfaceBias($current);
        if ($surfaceBias !== 0) {
            return $surfaceBias > 0 ? $candidate : $current;
        }

        return strcmp(
            (string) ($candidate['sort_at'] ?? ''),
            (string) ($current['sort_at'] ?? ''),
        ) >= 0 ? $candidate : $current;
    }

    /**
     * @param  array<string, mixed>  $winner
     * @param  list<array<string, mixed>>  $group
     * @return array<string, mixed>
     */
    private function attachGroupedEndpoints(array $winner, array $group): array
    {
        $endpointKeys = [];
        $channels = [];
        $channelLabels = [];
        $unreadKnown = false;
        $unread = false;
        $latestSort = (string) ($winner['sort_at'] ?? '');
        $latestSnippet = (string) ($winner['snippet'] ?? '');

        foreach ($group as $member) {
            $memberKey = (string) ($member['key'] ?? '');
            if ($memberKey !== '') {
                $endpointKeys[] = $memberKey;
            }

            $channel = (string) ($member['channel'] ?? '');
            $label = (string) ($member['channel_text'] ?? $member['channel_label'] ?? '');
            if ($channel !== '') {
                $channels[$channel] = true;
            }
            if ($label !== '') {
                $channelLabels[$label] = true;
            }

            // Only aggregate unread when members already carry it — otherwise leave the key
            // unset so CommunicationsInboxPresentation can compute per-viewer unread state.
            if (array_key_exists('unread', $member)) {
                $unreadKnown = true;
                $unread = $unread || ! empty($member['unread']);
            }

            if (strcmp((string) ($member['sort_at'] ?? ''), $latestSort) > 0) {
                $latestSort = (string) $member['sort_at'];
                $latestSnippet = (string) ($member['snippet'] ?? $latestSnippet);
                $winner['age_label'] = (string) ($member['age_label'] ?? $winner['age_label'] ?? '');
                $winner['channel'] = $member['channel'] ?? $winner['channel'] ?? null;
                $winner['channel_label'] = $member['channel_label'] ?? $winner['channel_label'] ?? null;
            }
        }

        $endpointKeys = array_values(array_unique($endpointKeys));
        $labels = array_values(array_keys($channelLabels));
        $grouped = count($endpointKeys) > 1 || count($labels) > 1;

        $winner['endpoint_keys'] = $endpointKeys;
        $winner['grouped'] = $grouped;
        $winner['channels'] = array_keys($channels);
        // Multi-channel discussions expose badges; single-endpoint rows keep data-comms-row-channel.
        $winner['channel_badges'] = $grouped ? $labels : [];
        if ($unreadKnown) {
            $winner['unread'] = $unread;
        } else {
            unset($winner['unread']);
        }
        $winner['sort_at'] = $latestSort !== '' ? $latestSort : ($winner['sort_at'] ?? '');
        $winner['snippet'] = $latestSnippet !== '' ? $latestSnippet : ($winner['snippet'] ?? '');

        if ($grouped && count($labels) > 1) {
            $winner['channel_text'] = implode(' · ', $labels);
            // Keep icon from the latest activity channel; badges carry the full set.
        }

        return $winner;
    }

    private function surfaceBias(array $item): int
    {
        if (($item['kind'] ?? '') !== 'conversation') {
            return 0;
        }

        $channel = (string) ($item['channel'] ?? '');
        $normalized = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? ''));

        if ($normalized !== null || $channel === CommunicationsSurfaceChannel::Sms->value || $channel === CommunicationsSurfaceChannel::Phone->value) {
            return 2;
        }

        if ($channel === CommunicationsSurfaceChannel::Email->value) {
            return 1;
        }

        return 0;
    }

    private function kindRank(string $kind): int
    {
        return match ($kind) {
            'conversation' => 3,
            'lead' => 2,
            'call' => 1,
            default => 0,
        };
    }
}
