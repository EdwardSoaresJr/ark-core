<?php

namespace App\Ark\Operations\Conversations;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personal or shop-wide pin preference. Never grants conversation access.
 *
 * @property int $id
 * @property int $conversation_id
 * @property string $scope
 * @property int|null $user_id
 * @property int|null $pinned_by_user_id
 * @property \Illuminate\Support\Carbon $pinned_at
 */
final class ConversationPin extends Model
{
    public const SCOPE_PERSONAL = 'personal';

    public const SCOPE_SHOP = 'shop';

    protected $fillable = [
        'conversation_id',
        'scope',
        'user_id',
        'pinned_by_user_id',
        'pinned_at',
    ];

    protected function casts(): array
    {
        return [
            'pinned_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
