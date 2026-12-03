<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Models\User;

/** Resolving a note takes it out of pinned alerts without deleting it. */
final class ResolveScopedNote
{
    public function handle(ScopedNote $note, ?User $actor, bool $resolved = true): ScopedNote
    {
        if ($resolved && $note->resolved_at === null) {
            $note->forceFill(['resolved_at' => now(), 'updated_by_user_id' => $actor?->id])->save();
        }

        if (! $resolved && $note->resolved_at !== null) {
            $note->forceFill(['resolved_at' => null, 'updated_by_user_id' => $actor?->id])->save();
        }

        return $note;
    }
}
