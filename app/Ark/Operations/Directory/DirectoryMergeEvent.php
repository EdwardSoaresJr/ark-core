<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectoryMergeEvent extends Model
{
    protected $table = 'directory_merge_events';

    protected $fillable = [
        'subject_type',
        'source_id',
        'target_id',
        'actor_user_id',
        'payload',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
