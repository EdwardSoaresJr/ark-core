<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Durable communication work on Conversation: whose turn, owner, follow-up, resolved,
 * archive, and spam.
 *
 * Approved workflow: inbound customer activity sets Waiting on Shop (Needs attention).
 * A staff send assigns the owner and does not by itself move the thread to Waiting.
 * Waiting means staff explicitly marked the thread as waiting on the customer.
 * Archive and Spam are folder state, distinct from Resolved.
 */
final class ConversationPosture
{
    public function __construct(private readonly ConversationCollaborationAudit $audit) {}

    /**
     * Qualifying inbound customer activity. Auto-unarchives when archived (not Spam).
     * Spam stays in Spam; message persistence is the caller's responsibility.
     */
    public function recordInbound(Conversation $conversation): Conversation
    {
        if ($conversation->status === ConversationStatus::Spam) {
            // Persist attention inside Spam without surfacing in the active Inbox.
            $conversation->update([
                'waiting_on' => ConversationWaitingOn::Shop,
                'posture_changed_at' => now(),
            ]);

            return $conversation->refresh();
        }

        $wasResolved = $conversation->status === ConversationStatus::Resolved;
        $wasArchived = $conversation->status === ConversationStatus::Archived;

        $attributes = [
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
            'follow_up_due_at' => null,
            'posture_changed_at' => now(),
            'resolved_at' => null,
            'archived_at' => null,
            'spam_at' => null,
        ];

        if ($wasResolved || $wasArchived) {
            $attributes['reopen_count'] = $conversation->reopen_count + 1;
        }

        $conversation->update($attributes);

        if ($wasArchived) {
            $this->audit->record($conversation, 'auto_reopened', null, payload: [
                'from' => 'archived',
                'reason' => 'inbound',
            ]);
        }

        return $conversation->refresh();
    }

    public function recordOutbound(Conversation $conversation, User $actor): Conversation
    {
        $conversation->update([
            'owned_by_user_id' => $actor->id,
            'posture_changed_at' => now(),
        ]);

        return $conversation->refresh();
    }

    public function waitOnCustomer(Conversation $conversation, ?User $actor = null, ?Carbon $dueAt = null): Conversation
    {
        if ($conversation->status === ConversationStatus::Spam
            || $conversation->status === ConversationStatus::Archived) {
            return $conversation;
        }

        $conversation->update([
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Customer,
            'owned_by_user_id' => $conversation->owned_by_user_id ?? $actor?->id,
            'follow_up_due_at' => $dueAt?->copy()->utc(),
            'resolved_at' => null,
            'posture_changed_at' => now(),
        ]);

        $conversation->refresh();
        $this->ensureFollowUpTask($conversation, $actor);

        return $conversation;
    }

    public function resolve(Conversation $conversation, User $actor): Conversation
    {
        if ($conversation->status === ConversationStatus::Spam
            || $conversation->status === ConversationStatus::Archived) {
            return $conversation;
        }

        $conversation->update([
            'status' => ConversationStatus::Resolved,
            'waiting_on' => ConversationWaitingOn::Customer,
            'owned_by_user_id' => $conversation->owned_by_user_id ?? $actor->id,
            'resolved_at' => now(),
            'posture_changed_at' => now(),
        ]);

        $this->audit->record($conversation, 'resolved', $actor);

        return $conversation->refresh();
    }

    public function reopen(Conversation $conversation, User $actor): Conversation
    {
        $conversation->update([
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
            'owned_by_user_id' => $conversation->owned_by_user_id ?? $actor->id,
            'resolved_at' => null,
            'archived_at' => null,
            'spam_at' => null,
            'posture_changed_at' => now(),
            'reopen_count' => $conversation->reopen_count + 1,
        ]);

        $this->audit->record($conversation, 'reopened', $actor);

        return $conversation->refresh();
    }

    public function archive(Conversation $conversation, User $actor): Conversation
    {
        if ($conversation->status === ConversationStatus::Archived) {
            return $conversation;
        }

        $from = $conversation->status->value;

        $conversation->update([
            'status' => ConversationStatus::Archived,
            'archived_at' => now(),
            'spam_at' => null,
            'posture_changed_at' => now(),
        ]);

        $this->audit->record($conversation, 'archived', $actor, payload: ['from' => $from]);

        return $conversation->refresh();
    }

    public function restoreFromArchive(Conversation $conversation, User $actor): Conversation
    {
        if ($conversation->status !== ConversationStatus::Archived) {
            return $conversation;
        }

        $conversation->update([
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
            'archived_at' => null,
            'resolved_at' => null,
            'posture_changed_at' => now(),
            'reopen_count' => $conversation->reopen_count + 1,
        ]);

        $this->audit->record($conversation, 'restored_from_archive', $actor);

        return $conversation->refresh();
    }

    public function markSpam(Conversation $conversation, User $actor): Conversation
    {
        if ($conversation->status === ConversationStatus::Spam) {
            return $conversation;
        }

        $from = $conversation->status->value;

        $conversation->update([
            'status' => ConversationStatus::Spam,
            'spam_at' => now(),
            'archived_at' => null,
            'posture_changed_at' => now(),
        ]);

        $this->audit->record($conversation, 'marked_spam', $actor, payload: ['from' => $from]);

        return $conversation->refresh();
    }

    public function restoreFromSpam(Conversation $conversation, User $actor): Conversation
    {
        if ($conversation->status !== ConversationStatus::Spam) {
            return $conversation;
        }

        $conversation->update([
            'status' => ConversationStatus::Open,
            'waiting_on' => ConversationWaitingOn::Shop,
            'spam_at' => null,
            'archived_at' => null,
            'resolved_at' => null,
            'posture_changed_at' => now(),
            'reopen_count' => $conversation->reopen_count + 1,
        ]);

        $this->audit->record($conversation, 'restored_from_spam', $actor);

        return $conversation->refresh();
    }

    public function assign(Conversation $conversation, ?User $owner, ?User $actor = null): Conversation
    {
        $previousOwnerId = $conversation->owned_by_user_id;

        $conversation->update([
            'owned_by_user_id' => $owner?->id,
            'posture_changed_at' => now(),
        ]);

        if ($previousOwnerId !== $owner?->id) {
            $this->audit->record(
                $conversation,
                $owner === null ? 'unassigned' : 'assigned',
                $actor,
                payload: ['from_user_id' => $previousOwnerId, 'to_user_id' => $owner?->id],
            );
        }

        return $conversation->refresh();
    }

    private function ensureFollowUpTask(Conversation $conversation, ?User $actor): void
    {
        if ($conversation->follow_up_due_at === null || $actor === null) {
            return;
        }

        $exists = AdvisorFollowUp::query()
            ->where('conversation_id', $conversation->id)
            ->where('status', 'pending')
            ->exists();

        if ($exists) {
            return;
        }

        $followUp = AdvisorFollowUp::query()->create([
            'created_by_user_id' => $actor->id,
            'assigned_to_user_id' => $conversation->owned_by_user_id ?? $actor->id,
            'conversation_id' => $conversation->id,
            'notes' => 'Follow-up scheduled from conversation',
            'due_at' => $conversation->follow_up_due_at,
        ]);

        $this->audit->record($conversation, 'follow_up_created', $actor, $followUp);
    }
}
