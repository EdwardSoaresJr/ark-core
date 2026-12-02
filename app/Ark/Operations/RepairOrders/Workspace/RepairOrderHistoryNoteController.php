<?php

declare(strict_types=1);

namespace App\Ark\Operations\RepairOrders\Workspace;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\ScopedNotes\ScopedNote;
use App\Ark\Operations\ScopedNotes\ScopedNoteLink;
use Illuminate\Http\JsonResponse;

/**
 * Takes a scoped note off this repair order. The note itself stays on the vehicle.
 * Creating and linking notes use the shared scoped-note routes (CreateScopedNote / LinkScopedNoteToRepairOrder).
 */
final class RepairOrderHistoryNoteController
{
    public function unlink(RepairOrder $repairOrder, ScopedNote $note): JsonResponse
    {
        $repairOrder->ensureOpenForEditing();

        $removed = ScopedNoteLink::query()
            ->where('scoped_note_id', $note->id)
            ->where('repair_order_id', $repairOrder->id)
            ->delete();

        return response()->json([
            'ok' => true,
            'message' => $removed > 0 ? 'Note removed from this repair order.' : 'Note was not on this repair order.',
        ]);
    }
}
