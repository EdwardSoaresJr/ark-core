<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Models\User;
use InvalidArgumentException;

/** Pin (or unpin) a note so it shows as an unobtrusive alert wherever its scope is worked. */
final class SetScopedNotePinned
{
    public function handle(ScopedNote $note, ?User $actor, bool $pinned = true): ScopedNote
    {
        if ($pinned && $note->archived_at !== null) {
            throw new InvalidArgumentException('Archived notes cannot be pinned.');
        }

        if ((bool) $note->pinned !== $pinned) {
            $note->forceFill(['pinned' => $pinned, 'updated_by_user_id' => $actor?->id])->save();
        }

        return $note;
    }
}
