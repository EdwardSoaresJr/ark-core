<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Directory\Enums\EndpointChannel;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DirectoryEndpoint extends Model
{
    protected $table = 'directory_endpoints';

    protected $fillable = [
        'owner_type',
        'owner_id',
        'channel',
        'label',
        'value',
        'normalized_value',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'channel' => EndpointChannel::class,
            'is_primary' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $endpoint): void {
            $endpoint->normalized_value = self::normalize(
                $endpoint->channel instanceof EndpointChannel
                    ? $endpoint->channel
                    : EndpointChannel::from((string) $endpoint->channel),
                (string) $endpoint->value,
            );
        });
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public static function normalize(EndpointChannel $channel, string $value): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return match ($channel) {
            EndpointChannel::Phone => PhoneNumber::normalize($trimmed) ?: preg_replace('/\D+/', '', $trimmed),
            EndpointChannel::Email => strtolower($trimmed),
            EndpointChannel::Website => strtolower(rtrim($trimmed, '/')),
            EndpointChannel::Address => preg_replace('/\s+/', ' ', strtolower($trimmed)),
        };
    }
}
