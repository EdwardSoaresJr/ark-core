<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes\Actions;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
use App\Ark\Operations\ScopedNotes\ScopedNoteTargets;
use App\Models\User;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

/**
 * Show an existing note on a repair order. One link per note and repair order; linking again returns the
 * existing link untouched. A snapshot freezes today's wording for this repair order's record.
 */
final class LinkScopedNoteToRepairOrder
{
    public function __construct(private readonly ScopedNoteTargets $targets) {}

    public function handle(ScopedNote $note, RepairOrder $repairOrder, ?User $actor, bool $snapshot = false): ScopedNoteLink
    {
        if ($note->archived_at !== null) {
            throw new InvalidArgumentException('Archived notes cannot be linked.');
        }

        if (! $this->targets->belongsToRepairOrder($note, $repairOrder)) {
            throw new InvalidArgumentException('That note is not about this repair order, its vehicle, customer, or participants.');
        }

        $existing = $this->existing($note, $repairOrder);
        if ($existing !== null) {
            return $existing;
        }

        try {
            return DatabaseDialect::withSavepoint(function () use ($note, $repairOrder, $snapshot, $actor) {
                return ScopedNoteLink::query()->create([
                    'scoped_note_id' => $note->id,
                    'repair_order_id' => $repairOrder->id,
                    'snapshot_body' => $snapshot ? $note->body : null,
                    'linked_by_user_id' => $actor?->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return $this->existing($note, $repairOrder) ?? throw new InvalidArgumentException('Could not link the note.');
        }
    }

    private function existing(ScopedNote $note, RepairOrder $repairOrder): ?ScopedNoteLink
    {
        return ScopedNoteLink::query()
            ->where('scoped_note_id', $note->id)
            ->where('repair_order_id', $repairOrder->id)
            ->first();
    }
}
