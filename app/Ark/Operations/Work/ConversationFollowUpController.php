<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationAudit;
use App\Ark\Operations\Conversations\ConversationCollaborationEvent;
use App\Ark\Operations\Conversations\StaffNotifier;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Edit, reassign, and cancel a follow-up. Resolving a conversation never touches these; only these actions do.
 * Changing RO status is never a side effect.
 */
final class ConversationFollowUpController
{
    use RedirectsAdvisorWorkActions;

    public function update(
        Request $request,
        AdvisorFollowUp $followUp,
        ConversationCollaborationAccess $access,
        ConversationCollaborationAudit $audit,
        StaffNotifier $notifier,
    ): RedirectResponse {
        abort_unless($access->canActOnFollowUp($request->user(), $followUp), 403);
        abort_unless($followUp->isPending(), 422, 'Only pending follow-ups can be edited.');

        $data = $request->validate([
            'notes' => ['sometimes', 'required', 'string', 'max:1000'],
            'due_at' => ['sometimes', 'required', 'date'],
            'assigned_to_user_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
        ]);

        $conversation = $followUp->conversation;
        $previousAssigneeId = $followUp->assigned_to_user_id !== null ? (int) $followUp->assigned_to_user_id : null;
        $newAssignee = null;
        $reassigned = false;

        if (array_key_exists('assigned_to_user_id', $data)) {
            $newAssigneeId = $data['assigned_to_user_id'] !== null ? (int) $data['assigned_to_user_id'] : null;
            $reassigned = $newAssigneeId !== $previousAssigneeId;

            if ($reassigned) {
                abort_unless(
                    $conversation === null
                        ? $access->hasFullInbox($request->user())
                        : $access->canAssignFollowUps($request->user(), $conversation),
                    403,
                );

                if ($newAssigneeId !== null) {
                    $newAssignee = User::query()->findOrFail($newAssigneeId);
                    abort_unless($access->canCollaborate($newAssignee), 422, 'That staff member cannot take follow-ups.');
                }
            }
        }

        $followUp->forceFill(array_filter([
            'notes' => $data['notes'] ?? null,
            'due_at' => isset($data['due_at']) ? ShopDisplayTimezone::parseLocal($data['due_at']) : null,
        ], fn (mixed $value): bool => $value !== null));

        if ($reassigned) {
            $followUp->assigned_to_user_id = $newAssignee?->id;
        }

        $followUp->save();

        if ($reassigned) {
            if ($conversation !== null) {
                $audit->record($conversation, 'follow_up_reassigned', $request->user(), $followUp, [
                    'from_user_id' => $previousAssigneeId,
                    'to_user_id' => $newAssignee?->id,
                ]);
            }

            if ($newAssignee !== null && (int) $newAssignee->id !== (int) $request->user()->id) {
                $notifier->notifyOnce(
                    $newAssignee,
                    'follow_up_reassigned',
                    $request->user()->name.' reassigned a follow-up to you',
                    $followUp->notes,
                    $conversation,
                    $followUp,
                    'follow_up_reassigned:'.$followUp->id.':'.$newAssignee->id.':'.$this->reassignmentCount($followUp),
                );
            }
        }

        return $this->redirectAfterFollowUpAction($request, $followUp, 'Follow-up updated.', $access);
    }

    public function cancel(
        Request $request,
        AdvisorFollowUp $followUp,
        ConversationCollaborationAccess $access,
        ConversationCollaborationAudit $audit,
        StaffNotifier $notifier,
    ): RedirectResponse {
        abort_unless($access->canActOnFollowUp($request->user(), $followUp), 403);

        if ($followUp->isPending()) {
            $followUp->markCancelled($request->user());

            if ($followUp->conversation !== null) {
                $audit->record($followUp->conversation, 'follow_up_cancelled', $request->user(), $followUp);
            }

            $previous = $followUp->assignee;
            if ($previous !== null && (int) $previous->id !== (int) $request->user()->id && $access->canCollaborate($previous)) {
                $notifier->notifyOnce(
                    $previous,
                    'follow_up_cancelled',
                    $request->user()->name.' cancelled a follow-up assigned to you',
                    $followUp->notes,
                    $followUp->conversation,
                    $followUp,
                    'follow_up_cancelled:'.$followUp->id.':'.$previous->id,
                );
            }
        }

        return $this->redirectAfterFollowUpAction($request, $followUp, 'Follow-up cancelled.', $access);
    }

    private function reassignmentCount(AdvisorFollowUp $followUp): int
    {
        if ($followUp->conversation_id === null) {
            return now()->timestamp;
        }

        return ConversationCollaborationEvent::query()
            ->where('event_type', 'follow_up_reassigned')
            ->where('subject_type', $followUp->getMorphClass())
            ->where('subject_id', $followUp->getKey())
            ->count();
    }
}
