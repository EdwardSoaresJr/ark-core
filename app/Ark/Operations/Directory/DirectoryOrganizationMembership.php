<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectoryOrganizationMembership extends Model
{
    protected $table = 'directory_organization_memberships';

    protected $fillable = [
        'organization_id',
        'person_id',
        'title',
        'is_primary_representative',
    ];

    protected function casts(): array
    {
        return [
            'is_primary_representative' => 'boolean',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(DirectoryOrganization::class, 'organization_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(DirectoryPerson::class, 'person_id');
    }
}
