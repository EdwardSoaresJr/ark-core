<?php

namespace App\Ark\Operations\Conversations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Historical and current communication address ownership on a canonical Conversation.
 * Inbox reads must use bindings (not mutable customer.phone / customer.email) for ownership.
 */
class ConversationChannelBinding extends Model
{
    protected $fillable = [
        'conversation_id',
        'channel_surface',
        'normalized_address',
        'valid_from',
        'valid_to',
        'active_slot',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'channel_surface' => ConversationContactSurface::class,
            'valid_from' => 'datetime',
            'valid_to' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function isActive(): bool
    {
        return $this->valid_to === null;
    }
}
