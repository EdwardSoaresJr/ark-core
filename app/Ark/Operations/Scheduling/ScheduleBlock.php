<?php

namespace App\Ark\Operations\Scheduling;

use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\Workstation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduleBlock extends Model
{
    protected $fillable = [
        'shop_settings_id',
        'resource_type',
        'resource_id',
        'starts_at',
        'ends_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function shopSettings(): BelongsTo
    {
        return $this->belongsTo(ShopSettings::class);
    }

    public function resourceLabel(): string
    {
        return match ($this->resource_type) {
            'bay' => Workstation::query()->find($this->resource_id)?->displayLocation() ?? 'Bay',
            'truck' => ServiceTruck::query()->find($this->resource_id)?->name ?? 'Truck',
            'technician' => User::query()->find($this->resource_id)?->name ?? 'Technician',
            default => 'Resource',
        };
    }
}
