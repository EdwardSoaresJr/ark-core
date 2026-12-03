<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Enums\OrganizationKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class DirectoryOrganization extends Model
{
    protected $table = 'directory_organizations';

    protected $fillable = [
        'name',
        'kind',
        'website',
        'account_reference',
        'tags',
        'internal_notes',
        'linked_customer_id',
        'archived_at',
        'merged_into_id',
    ];

    protected function casts(): array
    {
        return [
            'kind' => OrganizationKind::class,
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
        return $this->hasMany(DirectoryOrganizationMembership::class, 'organization_id');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(
            DirectoryPerson::class,
            'directory_organization_memberships',
            'organization_id',
            'person_id',
        )->withPivot(['title', 'is_primary_representative'])->withTimestamps();
    }

    public function participants(): HasMany
    {
        return $this->hasMany(RepairOrderParticipant::class, 'organization_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at')->whereNull('merged_into_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function displayName(): string
    {
        return (string) $this->name;
    }
}
