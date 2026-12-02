<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\EndpointChannel;

/**
 * Replaces an owner's labeled endpoints with the submitted set.
 *
 * Rows are matched by channel + normalized value, so re-saving a form never churns ids and
 * two rows that normalize to the same value collapse into one. Nothing is matched across owners.
 */
final class SyncDirectoryEndpoints
{
    /**
     * @param  list<array{channel?: mixed, label?: mixed, value?: mixed, is_primary?: mixed}>  $rows
     */
    public function handle(DirectoryOrganization|DirectoryPerson $owner, array $rows): void
    {
        $desired = [];

        foreach ($rows as $row) {
            $channel = EndpointChannel::tryFrom((string) ($row['channel'] ?? ''));
            $value = trim((string) ($row['value'] ?? ''));
            if ($channel === null || $value === '') {
                continue;
            }

            $normalized = DirectoryEndpoint::normalize($channel, $value);
            if ($normalized === null) {
                continue;
            }

            $key = $channel->value.'|'.$normalized;
            $label = trim((string) ($row['label'] ?? ''));
            $desired[$key] ??= [
                'channel' => $channel,
                'label' => $label !== '' ? mb_substr($label, 0, 40) : null,
                'value' => mb_substr($value, 0, 255),
                'is_primary' => false,
            ];
            $desired[$key]['is_primary'] = $desired[$key]['is_primary'] || filter_var($row['is_primary'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }

        $desired = $this->settlePrimaries($desired);

        /** @var array<string, DirectoryEndpoint> $existing */
        $existing = [];
        foreach ($owner->endpoints()->get() as $endpoint) {
            $existing[$endpoint->channel->value.'|'.$endpoint->normalized_value] = $endpoint;
        }

        foreach ($existing as $key => $endpoint) {
            if (! isset($desired[$key])) {
                $endpoint->delete();
            }
        }

        foreach ($desired as $key => $attributes) {
            if (isset($existing[$key])) {
                $existing[$key]->fill($attributes)->save();

                continue;
            }

            $owner->endpoints()->create($attributes);
        }

        $owner->unsetRelation('endpoints');
    }

    /**
     * One primary per channel: the first flagged row wins, otherwise the first row of that channel.
     *
     * @param  array<string, array<string, mixed>>  $desired
     * @return array<string, array<string, mixed>>
     */
    private function settlePrimaries(array $desired): array
    {
        $primaryByChannel = [];

        foreach ($desired as $key => $attributes) {
            $channel = $attributes['channel']->value;
            if ($attributes['is_primary'] && ! isset($primaryByChannel[$channel])) {
                $primaryByChannel[$channel] = $key;
            }
        }

        foreach ($desired as $key => $attributes) {
            $channel = $attributes['channel']->value;
            $primaryByChannel[$channel] ??= $key;
            $desired[$key]['is_primary'] = $primaryByChannel[$channel] === $key;
        }

        return $desired;
    }
}
