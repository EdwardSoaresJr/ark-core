<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class ConversationMessageDeletion
{
    public function __construct(
        private readonly ConversationMessagePurgeProtection $protection,
    ) {}

    public function softDelete(ConversationMessage $message, User $actor, ?string $reason = null): ConversationMessage
    {
        abort_unless($actor->can(ArkCapability::CommunicationsSoftDelete->value), 403);

        $message = ConversationMessage::query()->withDeleted()->findOrFail($message->id);

        if ($message->isPurged()) {
            throw ValidationException::withMessages([
                'message' => 'Purged messages cannot be soft-deleted again.',
            ]);
        }

        if ($message->isSoftDeleted()) {
            return $message;
        }

        return DB::transaction(function () use ($message, $actor, $reason): ConversationMessage {
            $message->forceFill([
                'deleted_at' => now(),
                'deleted_by_user_id' => $actor->id,
                'deletion_reason' => filled($reason) ? trim((string) $reason) : null,
                'restored_at' => null,
                'restored_by_user_id' => null,
            ])->save();

            $this->record($message, $actor, 'soft_deleted', $reason);

            return $message->refresh();
        });
    }

    public function restore(ConversationMessage $message, User $actor): ConversationMessage
    {
        abort_unless($actor->can(ArkCapability::CommunicationsRestoreDeleted->value), 403);

        $message = ConversationMessage::query()->withDeleted()->findOrFail($message->id);

        if ($message->isPurged()) {
            throw ValidationException::withMessages([
                'message' => 'Purged messages cannot be restored.',
            ]);
        }

        if (! $message->isSoftDeleted()) {
            return $message;
        }

        return DB::transaction(function () use ($message, $actor): ConversationMessage {
            $message->forceFill([
                'deleted_at' => null,
                'deleted_by_user_id' => null,
                'deletion_reason' => null,
                'restored_at' => now(),
                'restored_by_user_id' => $actor->id,
            ])->save();

            ConversationMessagePurgeRequest::query()
                ->where('conversation_message_id', $message->id)
                ->where('state', ConversationMessagePurgeRequest::STATE_PENDING)
                ->update([
                    'state' => ConversationMessagePurgeRequest::STATE_CANCELLED,
                    'review_reason' => 'Cancelled because the message was restored.',
                    'reviewed_at' => now(),
                    'reviewed_by_user_id' => $actor->id,
                ]);

            $this->record($message, $actor, 'restored');

            return $message->refresh();
        });
    }

    public function requestPurge(ConversationMessage $message, User $actor, string $reason): ConversationMessagePurgeRequest
    {
        abort_unless($actor->can(ArkCapability::CommunicationsRequestPurge->value), 403);

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A reason is required to request permanent deletion.']);
        }

        $message = ConversationMessage::query()->withDeleted()->findOrFail($message->id);

        if (! $message->isSoftDeleted()) {
            throw ValidationException::withMessages([
                'message' => 'Soft-delete the message before requesting permanent deletion.',
            ]);
        }

        $eligibility = $this->protection->evaluate($message);
        if (! $eligibility['eligible']) {
            throw ValidationException::withMessages([
                'message' => 'This message cannot be permanently deleted: '.implode(' ', $eligibility['reasons']),
            ]);
        }

        $existing = ConversationMessagePurgeRequest::query()
            ->where('conversation_message_id', $message->id)
            ->whereIn('state', [
                ConversationMessagePurgeRequest::STATE_PENDING,
                ConversationMessagePurgeRequest::STATE_APPROVED,
            ])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($message, $actor, $reason): ConversationMessagePurgeRequest {
            $request = ConversationMessagePurgeRequest::query()->create([
                'conversation_message_id' => $message->id,
                'conversation_id' => $message->conversation_id,
                'requested_by_user_id' => $actor->id,
                'reason' => $reason,
                'state' => ConversationMessagePurgeRequest::STATE_PENDING,
            ]);

            $this->record($message, $actor, 'purge_requested', $reason, [
                'purge_request_id' => $request->id,
            ]);

            return $request;
        });
    }

    public function approvePurge(ConversationMessagePurgeRequest $request, User $actor, ?string $reviewReason = null): ConversationMessagePurgeRequest
    {
        abort_unless($actor->can(ArkCapability::CommunicationsReviewPurge->value), 403);

        if ((int) $request->requested_by_user_id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'request' => 'You cannot approve your own permanent-deletion request.',
            ]);
        }

        if (! $request->isPending()) {
            throw ValidationException::withMessages([
                'request' => 'Only pending requests can be approved.',
            ]);
        }

        $message = ConversationMessage::query()->withDeleted()->findOrFail($request->conversation_message_id);
        $eligibility = $this->protection->evaluate($message);
        if (! $eligibility['eligible']) {
            $request->forceFill([
                'state' => ConversationMessagePurgeRequest::STATE_REJECTED,
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
                'review_reason' => implode(' ', $eligibility['reasons']),
                'rejection_code' => 'protected',
            ])->save();

            $this->record($message, $actor, 'purge_blocked', implode(' ', $eligibility['reasons']), [
                'purge_request_id' => $request->id,
            ]);

            throw ValidationException::withMessages([
                'request' => 'Purge blocked: '.implode(' ', $eligibility['reasons']),
            ]);
        }

        return DB::transaction(function () use ($request, $actor, $reviewReason, $message): ConversationMessagePurgeRequest {
            $request->forceFill([
                'state' => ConversationMessagePurgeRequest::STATE_APPROVED,
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
                'review_reason' => filled($reviewReason) ? trim((string) $reviewReason) : null,
            ])->save();

            $this->record($message, $actor, 'purge_approved', $reviewReason, [
                'purge_request_id' => $request->id,
            ]);

            return $request->refresh();
        });
    }

    public function rejectPurge(ConversationMessagePurgeRequest $request, User $actor, string $reviewReason): ConversationMessagePurgeRequest
    {
        abort_unless($actor->can(ArkCapability::CommunicationsReviewPurge->value), 403);

        if ((int) $request->requested_by_user_id === (int) $actor->id) {
            throw ValidationException::withMessages([
                'request' => 'You cannot reject your own permanent-deletion request as reviewer.',
            ]);
        }

        if (! $request->isPending()) {
            throw ValidationException::withMessages([
                'request' => 'Only pending requests can be rejected.',
            ]);
        }

        $reviewReason = trim($reviewReason);
        if ($reviewReason === '') {
            throw ValidationException::withMessages(['review_reason' => 'A rejection reason is required.']);
        }

        $message = ConversationMessage::query()->withDeleted()->findOrFail($request->conversation_message_id);

        return DB::transaction(function () use ($request, $actor, $reviewReason, $message): ConversationMessagePurgeRequest {
            $request->forceFill([
                'state' => ConversationMessagePurgeRequest::STATE_REJECTED,
                'reviewed_by_user_id' => $actor->id,
                'reviewed_at' => now(),
                'review_reason' => $reviewReason,
                'rejection_code' => 'rejected',
            ])->save();

            $this->record($message, $actor, 'purge_rejected', $reviewReason, [
                'purge_request_id' => $request->id,
            ]);

            return $request->refresh();
        });
    }

    public function executePurge(ConversationMessagePurgeRequest $request, User $actor): ConversationMessage
    {
        abort_unless($actor->can(ArkCapability::CommunicationsExecutePurge->value), 403);

        // Idempotent: an already-executed purge is a successful no-op.
        if ($request->state === ConversationMessagePurgeRequest::STATE_EXECUTED) {
            return ConversationMessage::query()->withDeleted()->findOrFail($request->conversation_message_id);
        }

        if (! $request->isApproved()) {
            throw ValidationException::withMessages([
                'request' => 'Only an approved request can be executed.',
            ]);
        }

        if ((int) $request->requested_by_user_id === (int) $actor->id
            && ! $actor->can(ArkCapability::CommunicationsReviewPurge->value)) {
            throw ValidationException::withMessages([
                'request' => 'The original requestor cannot execute this purge without review authority.',
            ]);
        }

        return DB::transaction(function () use ($request, $actor): ConversationMessage {
            $locked = ConversationMessagePurgeRequest::query()
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->state === ConversationMessagePurgeRequest::STATE_EXECUTED) {
                return ConversationMessage::query()->withDeleted()->findOrFail($locked->conversation_message_id);
            }

            if ($locked->state !== ConversationMessagePurgeRequest::STATE_APPROVED) {
                throw new RuntimeException('Purge request is no longer approved.');
            }

            $message = ConversationMessage::query()->withDeleted()->lockForUpdate()->findOrFail($locked->conversation_message_id);

            if ($message->isPurged()) {
                $locked->forceFill([
                    'state' => ConversationMessagePurgeRequest::STATE_EXECUTED,
                    'executed_by_user_id' => $actor->id,
                    'executed_at' => now(),
                ])->save();

                return $message;
            }

            $eligibility = $this->protection->evaluate($message);
            if (! $eligibility['eligible']) {
                $locked->forceFill([
                    'state' => ConversationMessagePurgeRequest::STATE_REJECTED,
                    'reviewed_by_user_id' => $actor->id,
                    'reviewed_at' => now(),
                    'review_reason' => implode(' ', $eligibility['reasons']),
                    'rejection_code' => 'protected',
                ])->save();

                $this->record($message, $actor, 'purge_blocked', implode(' ', $eligibility['reasons']), [
                    'purge_request_id' => $locked->id,
                ]);

                throw ValidationException::withMessages([
                    'request' => 'Purge blocked: '.implode(' ', $eligibility['reasons']),
                ]);
            }

            $this->scrubAttachments($message);

            $metadata = is_array($message->metadata) ? $message->metadata : [];
            $metadata['purged'] = true;
            $metadata['purged_at'] = now()->toIso8601String();
            unset($metadata['body_preview'], $metadata['snippet'], $metadata['text']);

            $message->forceFill([
                'body' => '',
                'metadata' => $metadata,
                'deleted_at' => $message->deleted_at ?? now(),
                'purged_at' => now(),
                'purged_by_user_id' => $actor->id,
            ])->save();

            $locked->forceFill([
                'state' => ConversationMessagePurgeRequest::STATE_EXECUTED,
                'executed_by_user_id' => $actor->id,
                'executed_at' => now(),
            ])->save();

            $this->record($message, $actor, 'purge_executed', 'Content and attachments purged from ARK. External provider copies may remain.', [
                'purge_request_id' => $locked->id,
            ]);

            return $message->refresh();
        });
    }

    private function scrubAttachments(ConversationMessage $message): void
    {
        $message->loadMissing('attachments');

        foreach ($message->attachments as $attachment) {
            $path = trim((string) ($attachment->storage_path ?? ''));

            if ($path !== '') {
                foreach (['local', 'public', 's3'] as $disk) {
                    try {
                        if (Storage::disk($disk)->exists($path)) {
                            Storage::disk($disk)->delete($path);
                            break;
                        }
                    } catch (\Throwable) {
                        // Disk may be unconfigured in some environments.
                    }
                }
            }

            // Attachments are not append-only; clear storage pointers after purge.
            $attachment->forceFill([
                'storage_path' => null,
                'provider_url' => null,
                'provider_media_sid' => null,
                'byte_size' => 0,
            ])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(
        ConversationMessage $message,
        User $actor,
        string $action,
        ?string $detail = null,
        array $context = [],
    ): void {
        ConversationMessageDeletionEvent::query()->create([
            'conversation_message_id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'actor_user_id' => $actor->id,
            'action' => $action,
            'detail' => filled($detail) ? trim((string) $detail) : null,
            'context' => $context !== [] ? $context : null,
            'occurred_at' => now(),
        ]);
    }
}
