<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Models\User;
use InvalidArgumentException;

final class UpdateScopedNote
{
    public function handle(
        ScopedNote $note,
        ?User $actor,
        ?string $body = null,
        ?ScopedNoteVisibility $visibility = null,
        bool $allowCustomerAuthorized = false,
    ): ScopedNote {
        if ($note->archived_at !== null) {
            throw new InvalidArgumentException('Archived notes cannot be edited. Restore it by writing a new note.');
        }

        $attributes = [];

        if ($body !== null) {
            $body = trim($body);
            if ($body === '') {
                throw new InvalidArgumentException('A note needs text.');
            }
            $attributes['body'] = $body;
        }

        if ($visibility !== null && $visibility !== $note->visibility) {
            if ($visibility === ScopedNoteVisibility::CustomerAuthorized && ! $allowCustomerAuthorized) {
                throw new InvalidArgumentException('Customer-authorized notes need explicit confirmation.');
            }
            $attributes['visibility'] = $visibility;
        }

        if ($attributes !== []) {
            $note->fill($attributes + ['updated_by_user_id' => $actor?->id])->save();
        }

        return $note;
    }
}
