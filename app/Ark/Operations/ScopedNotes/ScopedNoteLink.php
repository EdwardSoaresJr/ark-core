<?php

declare(strict_types=1);

namespace App\Ark\Operations\ScopedNotes;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScopedNoteLink extends Model
{
    protected $table = 'scoped_note_links';

    protected $fillable = [
        'scoped_note_id',
        'repair_order_id',
        'snapshot_body',
        'linked_by_user_id',
    ];

    public function note(): BelongsTo
    {
        return $this->belongsTo(ScopedNote::class, 'scoped_note_id');
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by_user_id');
    }

    public function displayBody(): string
    {
        return (string) ($this->snapshot_body ?? $this->note?->body ?? '');
    }
}
