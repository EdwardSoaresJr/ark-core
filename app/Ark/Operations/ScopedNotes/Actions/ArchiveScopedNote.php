<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Models\User;

final class ArchiveScopedNote
{
    public function handle(ScopedNote $note, ?User $actor): ScopedNote
    {
        if ($note->archived_at === null) {
            $note->forceFill([
                'archived_at' => now(),
                'pinned' => false,
                'updated_by_user_id' => $actor?->id,
            ])->save();
        }

        return $note;
    }
}
