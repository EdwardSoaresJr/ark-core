<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "For this repair order, send <purpose> messages to this person or company."
 *
 * Routing only. It does not change customer or vehicle contact defaults, does not give portal access,
 * does not approve work, and does not make anyone financially liable.
 */
class RepairOrderContactOverride extends Model
{
    protected $table = 'repair_order_contact_overrides';

    protected $fillable = [
        'repair_order_id',
        'purpose',
        'person_id',
        'organization_id',
        'endpoint_id',
        'set_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'purpose' => RoutingPurpose::class,
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(DirectoryPerson::class, 'person_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(DirectoryOrganization::class, 'organization_id');
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(DirectoryEndpoint::class, 'endpoint_id');
    }

    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by_user_id');
    }

    public function displayLabel(): string
    {
        return $this->person?->name() ?? $this->organization?->displayName() ?? 'Removed contact';
    }
}
