<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Directory\Enums\RepairOrderParticipantRole;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RepairOrderParticipant extends Model
{
    protected $table = 'repair_order_participants';

    protected $fillable = [
        'repair_order_id',
        'role',
        'organization_id',
        'person_id',
        'claim_reference',
        'authorization_reference',
        'notes',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'role' => RepairOrderParticipantRole::class,
            'is_primary' => 'boolean',
        ];
    }

    public function repairOrder(): BelongsTo
    {
        return $this->belongsTo(RepairOrder::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(DirectoryOrganization::class, 'organization_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(DirectoryPerson::class, 'person_id');
    }

    public function displayLabel(): string
    {
        if ($this->organization) {
            return $this->organization->displayName();
        }

        if ($this->person) {
            return $this->person->name();
        }

        return $this->role?->label() ?? 'Participant';
    }
}
