<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Actions;

trait NormalizesDirectoryTags
{
    /**
     * @return list<string>|null
     */
    protected function normalizeTags(mixed $tags): ?array
    {
        if (is_string($tags)) {
            $tags = explode(',', $tags);
        }

        if (! is_array($tags)) {
            return null;
        }

        $clean = collect($tags)
            ->map(fn ($tag): string => mb_substr(trim((string) $tag), 0, 40))
            ->filter()
            ->unique(fn (string $tag): string => mb_strtolower($tag))
            ->values()
            ->all();

        return $clean === [] ? null : $clean;
    }
}
