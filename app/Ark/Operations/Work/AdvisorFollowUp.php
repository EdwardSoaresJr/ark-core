<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'created_by_user_id',
    'customer_id',
    'repair_order_id',
    'vehicle_id',
    'notes',
    'due_at',
    'snoozed_until',
    'completed_at',
    'assigned_to_user_id',
    'conversation_id',
    'status',
    'completed_by_user_id',
    'cancelled_at',
    'cancelled_by_user_id',
])]
class AdvisorFollowUp extends Model
{
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'snoozed_until' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by_user_id');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    public function isPending(): bool
    {
        return $this->status === 'pending' && $this->completed_at === null;
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function markCompleted(User $actor): void
    {
        if (! $this->isPending()) {
            return;
        }

        $this->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
            'completed_by_user_id' => $actor->id,
        ])->save();
    }

    public function markCancelled(User $actor): void
    {
        if (! $this->isPending()) {
            return;
        }

        $this->forceFill([
            'status' => 'cancelled',
            'cancelled_at' => now(),
            'cancelled_by_user_id' => $actor->id,
        ])->save();
    }
}
