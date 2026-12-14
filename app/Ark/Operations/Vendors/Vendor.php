<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors;

use App\Ark\Operations\RepairOrders\RepairOrderLine;
use App\Ark\Operations\Vendors\Enums\VendorCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    protected $table = 'vendors';

    protected $fillable = [
        'name',
        'name_normalized',
        'category',
        'account_number',
        'contact_name',
        'phone',
        'email',
        'website',
        'ordering_portal_url',
        'address',
        'notes',
        'deactivated_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => VendorCategory::class,
            'deactivated_at' => 'datetime',
        ];
    }

    protected static function booting(): void
    {
        static::saving(function (self $vendor): void {
            $vendor->name = trim((string) $vendor->name);
            $vendor->name_normalized = VendorNameNormalizer::normalize($vendor->name);
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RepairOrderLine::class, 'vendor_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('deactivated_at');
    }

    public function scopeInactive(Builder $query): Builder
    {
        return $query->whereNotNull('deactivated_at');
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    public function displayName(): string
    {
        return (string) $this->name;
    }

    /** @return array{id:int,name:string,category:?string,category_label:?string,active:bool} */
    public function pickerRow(): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->displayName(),
            'category' => $this->category?->value,
            'category_label' => $this->category?->label(),
            'active' => $this->isActive(),
        ];
    }
}
