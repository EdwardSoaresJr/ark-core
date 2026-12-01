<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

#[Fillable([
    'conversation_id',
    'conversation_participant_id',
    'channel',
    'direction',
    'body',
    'occurred_at',
    'metadata',
])]
class ConversationMessage extends Model
{
    /** Columns that may change after create (soft delete / restore). */
    public const MUTABLE_DELETION_COLUMNS = [
        'deleted_at',
        'deleted_by_user_id',
        'deletion_reason',
        'restored_at',
        'restored_by_user_id',
        'purged_at',
        'purged_by_user_id',
        'updated_at',
    ];

    /** Extra columns allowed only while scrubbing content during an approved purge. */
    public const MUTABLE_PURGE_SCRUB_COLUMNS = [
        'body',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'channel' => OperationalCommunicationChannel::class,
            'direction' => OperationalCommunicationDirection::class,
            'occurred_at' => 'datetime',
            'metadata' => 'array',
            'deleted_at' => 'datetime',
            'restored_at' => 'datetime',
            'purged_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Soft-delete filtering must not require deleted_at before the 3B migration lands.
        // Hosted deploys can briefly serve new Core before tenants:migrate; SchemaPresence
        // caches only positive answers so mid-cutover negatives keep re-checking without a
        // permanent information-schema tax once the column exists (and SaaS flushes on tenant switch).
        static::addGlobalScope('not_deleted', function (Builder $builder): void {
            $table = $builder->getModel()->getTable();

            if (! SchemaPresence::hasColumn($table, 'deleted_at')) {
                return;
            }

            $builder->whereNull($table.'.deleted_at');
        });

        static::updating(function (ConversationMessage $message): bool {
            $dirty = array_keys($message->getDirty());
            $allowed = self::MUTABLE_DELETION_COLUMNS;

            // Body/metadata may change only when setting purged_at (content scrub).
            if (array_key_exists('purged_at', $message->getDirty())) {
                $allowed = array_merge($allowed, self::MUTABLE_PURGE_SCRUB_COLUMNS);
            }

            $forbidden = array_diff($dirty, $allowed);

            if ($forbidden !== []) {
                throw new LogicException('Conversation messages are append-only.');
            }

            return true;
        });

        static::deleting(fn (): bool => throw new LogicException('Conversation messages are append-only.'));
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(ConversationParticipant::class, 'conversation_participant_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ConversationMessageAttachment::class);
    }

    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }

    public function restoredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by_user_id');
    }

    public function purgeRequests(): HasMany
    {
        return $this->hasMany(ConversationMessagePurgeRequest::class);
    }

    public function deletionEvents(): HasMany
    {
        return $this->hasMany(ConversationMessageDeletionEvent::class);
    }

    public function providerMessageSid(): ?string
    {
        $sid = $this->metadata['twilio_message_sid'] ?? null;

        return is_string($sid) && $sid !== '' ? $sid : null;
    }

    public function isSoftDeleted(): bool
    {
        return $this->deleted_at !== null && $this->purged_at === null;
    }

    public function isPurged(): bool
    {
        return $this->purged_at !== null;
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeWithDeleted(Builder $query): Builder
    {
        return $query->withoutGlobalScope('not_deleted');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOnlyDeleted(Builder $query): Builder
    {
        return $query->withoutGlobalScope('not_deleted')
            ->whereNotNull($query->getModel()->getTable().'.deleted_at')
            ->whereNull($query->getModel()->getTable().'.purged_at');
    }
}
