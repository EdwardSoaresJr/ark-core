<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Queries;

use App\Ark\Operations\ScopedNotes\ScopedNote;

/** A note plus where it came from, relative to the repair order being worked. */
final class ScopedNoteEntry
{
    public function __construct(
        public readonly ScopedNote $note,
        /** repair_order | linked | vehicle | customer | organization | person */
        public readonly string $origin,
        public readonly ?string $snapshotBody = null,
    ) {}

    public function body(): string
    {
        return $this->snapshotBody ?? $this->note->body;
    }

    public function originLabel(): string
    {
        return match ($this->origin) {
            'repair_order' => 'This repair order',
            'linked' => 'Linked to this repair order',
            'vehicle' => 'Vehicle',
            'customer' => 'Customer',
            'organization' => 'Organization',
            'person' => 'Contact',
            default => ucfirst($this->origin),
        };
    }
}
