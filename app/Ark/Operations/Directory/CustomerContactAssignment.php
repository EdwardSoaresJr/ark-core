<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Enums\CustomerContactRole;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerContactAssignment extends Model
{
    protected $table = 'customer_contact_assignments';

    protected $fillable = [
        'customer_id',
        'person_id',
        'role',
        'vehicle_id',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'role' => CustomerContactRole::class,
            'is_default' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(DirectoryPerson::class, 'person_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
