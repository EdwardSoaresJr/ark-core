<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Customers\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DirectoryPerson extends Model
{
    protected $table = 'directory_people';

    protected $fillable = [
        'first_name',
        'last_name',
        'display_name',
        'tags',
        'internal_notes',
        'linked_customer_id',
        'archived_at',
        'merged_into_id',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'archived_at' => 'datetime',
        ];
    }

    public function linkedCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'linked_customer_id');
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function endpoints(): MorphMany
    {
        return $this->morphMany(DirectoryEndpoint::class, 'owner');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(DirectoryOrganizationMembership::class, 'person_id');
    }

    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(
            DirectoryOrganization::class,
            'directory_organization_memberships',
            'person_id',
            'organization_id',
        )->withPivot(['title', 'is_primary_representative'])->withTimestamps();
    }

    public function customerAssignments(): HasMany
    {
        return $this->hasMany(CustomerContactAssignment::class, 'person_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(RepairOrderParticipant::class, 'person_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereNull('merged_into_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function name(): string
    {
        if (filled($this->display_name)) {
            return (string) $this->display_name;
        }

        return trim(trim((string) $this->first_name).' '.trim((string) $this->last_name));
    }
}
