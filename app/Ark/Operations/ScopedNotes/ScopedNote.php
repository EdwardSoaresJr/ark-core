<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes;

use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteScope;
use App\Ark\Operations\ScopedNotes\Enums\ScopedNoteVisibility;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScopedNote extends Model
{
    protected $table = 'scoped_notes';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'body',
        'visibility',
        'pinned',
        'resolved_at',
        'archived_at',
        'created_by_user_id',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'scope_type' => ScopedNoteScope::class,
            'visibility' => ScopedNoteVisibility::class,
            'pinned' => 'boolean',
            'resolved_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ScopedNoteLink::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopePinned(Builder $query): Builder
    {
        return $query->where('pinned', true)->whereNull('archived_at')->whereNull('resolved_at');
    }

    public function isInternalOnly(): bool
    {
        return ($this->visibility ?? ScopedNoteVisibility::Internal) === ScopedNoteVisibility::Internal;
    }

    public function isCustomerFacing(): bool
    {
        return $this->visibility === ScopedNoteVisibility::CustomerAuthorized;
    }
}
