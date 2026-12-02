<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;

/**
 * Scoped notes are staff-only by default. Portal views, customer PDFs, and customer-facing document
 * snapshots must never carry an internal note. Only a note staff explicitly marked customer_authorized
 * may ever be offered to a customer surface, and nothing is offered automatically.
 */
final class ScopedNoteCustomerBoundary
{
    /** Keys a snapshot or view model may carry scoped-note content under. Stripped at any depth. */
    public const SNAPSHOT_KEYS = [
        'scoped_notes',
        'scoped_note_links',
        'pinned_alerts',
        'pinned_notes',
    ];

    /**
     * @param  iterable<ScopedNote>  $notes
     * @return list<ScopedNote>
     */
    public function customerVisible(iterable $notes): array
    {
        $visible = [];

        foreach ($notes as $note) {
            if ($note->archived_at === null && $note->visibility === ScopedNoteVisibility::CustomerAuthorized) {
                $visible[] = $note;
            }
        }

        return $visible;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function strip(array $payload): array
    {
        foreach (self::SNAPSHOT_KEYS as $key) {
            unset($payload[$key]);
        }

        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = $this->strip($value);
            }
        }

        return $payload;
    }
}
