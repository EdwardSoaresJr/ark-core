<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'kind',
    'conversation_id',
    'subject_type',
    'subject_id',
    'title',
    'body',
    'read_at',
    'dedupe_key',
])]
class StaffNotification extends Model
{
    public const KINDS = [
        'mention',
        'follow_up_assigned',
        'follow_up_reassigned',
        'internal_reply',
        'follow_up_due',
        'follow_up_cancelled',
        'staff_included',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
