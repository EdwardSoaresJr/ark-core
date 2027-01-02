<?php

namespace App\Ark\Runtime\Preferences;

use App\Ark\Runtime\Database\SchemaPresence;
use App\Models\User;

final class RepairOrderJobSectionPreference
{
    public const COLUMN = 'ro_job_section_defaults';

    /** @var list<string> */
    public const SECTIONS = ['details', 'lines', 'activity'];

    /**
     * @return list<string>
     */
    public static function defaults(?User $user): array
    {
        $stored = self::stored($user);

        return $stored ?? ['lines'];
    }

    /**
     * @return list<string>|null
     */
    public static function stored(?User $user): ?array
    {
        if ($user === null || ! SchemaPresence::hasColumn('users', self::COLUMN)) {
            return null;
        }

        $raw = $user->{self::COLUMN};
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return null;
        }

        return self::normalize($decoded);
    }

    /**
     * @param  list<mixed>  $sections
     * @return list<string>
     */
    public static function persist(User $user, array $sections): array
    {
        $normalized = self::normalize($sections);

        if (! SchemaPresence::hasColumn('users', self::COLUMN)) {
            return $normalized;
        }

        $user->forceFill([
            self::COLUMN => json_encode($normalized, JSON_THROW_ON_ERROR),
        ])->save();

        return $normalized;
    }

    /**
     * @param  list<mixed>  $sections
     * @return list<string>
     */
    public static function normalize(array $sections): array
    {
        $normalized = [];

        foreach (self::SECTIONS as $section) {
            if (in_array($section, $sections, true)) {
                $normalized[] = $section;
            }
        }

        return $normalized;
    }
}
