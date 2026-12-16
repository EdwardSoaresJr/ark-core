<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'repair_order_id',
    'revision_number',
    'fingerprint',
    'snapshot_json',
    'presented_concern_ids',
    'presented_line_ids',
    'presented_at',
    'presented_by_user_id',
    'superseded_at',
    'superseded_by_id',
    'pdf_path',
])]
class EstimatePresentationRevision extends Model
{
    protected function casts(): array
    {
        return [
            'snapshot_json' => 'array',
            'presented_concern_ids' => 'array',
            'presented_line_ids' => 'array',
            'presented_at' => 'datetime',
            'superseded_at' => 'datetime',
            'revision_number' => 'integer',
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function presentedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'presented_by_user_id');
    }

    public function isCurrent(): bool
    {
        return $this->superseded_at === null;
    }

    /**
     * @return list<int>
     */
    public function concernIds(): array
    {
        return array_values(array_map('intval', $this->presented_concern_ids ?? []));
    }

    /**
     * @return list<int>
     */
    public function lineIds(): array
    {
        return array_values(array_map('intval', $this->presented_line_ids ?? []));
    }
}
