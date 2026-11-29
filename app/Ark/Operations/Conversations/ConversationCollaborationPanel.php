<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Models\User;

/**
 * View data for the follow-up and included-staff cards in the Inbox and Involved context rails.
 * Every flag comes from ConversationCollaborationAccess; the views only render what is true here.
 */
final class ConversationCollaborationPanel
{
    public function __construct(private readonly ConversationCollaborationAccess $access) {}

    /**
     * @return array<string, mixed>
     */
    public function forViewer(User $viewer, Conversation $conversation, string $redirectUrl): array
    {
        $canManageFollowUps = $this->access->canManageFollowUps($viewer, $conversation);
        $canAssign = $this->access->canAssignFollowUps($viewer, $conversation);
        $canManageCollaborators = $this->access->canManageCollaborators($viewer, $conversation);

        $pending = AdvisorFollowUp::query()
            ->with('assignee:id,name')
            ->where('conversation_id', $conversation->id)
            ->where('status', 'pending')
            ->whereNull('completed_at')
            ->orderBy('due_at')
            ->get();

        $history = AdvisorFollowUp::query()
            ->with(['completedBy:id,name', 'cancelledBy:id,name'])
            ->where('conversation_id', $conversation->id)
            ->whereIn('status', ['completed', 'cancelled'])
            ->orderByRaw('coalesce(completed_at, cancelled_at) desc')
            ->limit(5)
            ->get();

        $collaborators = ConversationCollaborator::query()
            ->with('user:id,name')
            ->where('conversation_id', $conversation->id)
            ->whereNull('revoked_at')
            ->get()
            ->filter(fn (ConversationCollaborator $row): bool => $row->user !== null);

        $staff = collect([['id' => (int) $viewer->id, 'name' => $viewer->name.' (me)']])
            ->merge($this->access->mentionableStaff($viewer, $conversation)->map(fn (array $row): array => [
                'id' => $row['id'],
                'name' => $row['name'],
            ]))
            ->values();
        $includedIds = $collaborators->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all();

        return [
            'conversation_id' => $conversation->id,
            'redirect' => $redirectUrl,
            'can_create' => $canManageFollowUps,
            'can_assign' => $canAssign,
            'can_manage_collaborators' => $canManageCollaborators,
            'create_url' => route('operations.communications.follow-ups.store'),
            'default_due_at' => ShopDisplayTimezone::now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
            'staff' => $staff->all(),
            'pending' => $pending->map(function (AdvisorFollowUp $followUp) use ($viewer): array {
                return [
                    'id' => $followUp->id,
                    'notes' => (string) $followUp->notes,
                    'assignee_id' => $followUp->assigned_to_user_id,
                    'assignee' => $followUp->assignee?->name,
                    'due_label' => $followUp->due_at !== null ? ShopDisplayTimezone::format($followUp->due_at, 'M j · g:i A') : null,
                    'due_input' => $followUp->due_at !== null ? ShopDisplayTimezone::present($followUp->due_at)->format('Y-m-d\TH:i') : '',
                    'overdue' => $followUp->due_at !== null && $followUp->due_at->isPast(),
                    'can_act' => $this->access->canActOnFollowUp($viewer, $followUp),
                    'update_url' => route('operations.communications.follow-ups.update', $followUp),
                    'complete_url' => route('operations.communications.follow-ups.complete', $followUp),
                    'cancel_url' => route('operations.communications.follow-ups.cancel', $followUp),
                ];
            })->all(),
            'history' => $history->map(fn (AdvisorFollowUp $followUp): array => [
                'notes' => (string) $followUp->notes,
                'status' => $followUp->status,
                'actor' => $followUp->status === 'cancelled' ? $followUp->cancelledBy?->name : $followUp->completedBy?->name,
                'when' => ShopDisplayTimezone::format($followUp->status === 'cancelled' ? $followUp->cancelled_at : $followUp->completed_at, 'M j · g:i A'),
            ])->all(),
            'collaborators' => $collaborators->map(fn (ConversationCollaborator $row): array => [
                'user_id' => (int) $row->user_id,
                'name' => (string) $row->user->name,
                'remove_url' => route('operations.communications.conversations.collaborators.destroy', [$conversation, $row->user_id]),
            ])->values()->all(),
            'addable_staff' => $staff
                ->reject(fn (array $row): bool => $row['id'] === (int) $viewer->id || in_array($row['id'], $includedIds, true))
                ->values()
                ->all(),
            'add_collaborator_url' => route('operations.communications.conversations.collaborators.store', $conversation),
        ];
    }
}
