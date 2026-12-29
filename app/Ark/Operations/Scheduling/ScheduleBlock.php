<?php

namespace App\Ark\Operations\Scheduling;

use App\Ark\Operations\Settings\ShopSettings;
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
}
