<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'conversation_message_id',
    'conversation_id',
    'requested_by_user_id',
    'reason',
    'state',
    'reviewed_by_user_id',
    'reviewed_at',
    'review_reason',
    'executed_by_user_id',
    'executed_at',
    'rejection_code',
])]
class ConversationMessagePurgeRequest extends Model
{
    public const STATE_PENDING = 'pending';

    public const STATE_APPROVED = 'approved';

    public const STATE_REJECTED = 'rejected';

    public const STATE_EXECUTED = 'executed';

    public const STATE_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'executed_at' => 'datetime',
        ];
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(ConversationMessage::class, 'conversation_message_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function requestor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->state === self::STATE_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->state === self::STATE_APPROVED;
    }
}
