<?php

namespace App\Ark\Operations\Scheduling;

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceTruck extends Model
{
    protected $fillable = [
        'shop_settings_id',
        'name',
        'is_active',
        'accepts_scheduled_work',
        'travel_buffer_minutes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'accepts_scheduled_work' => 'boolean',
            'travel_buffer_minutes' => 'integer',
        ];
    }

    public function shopSettings(): BelongsTo
    {
        return $this->belongsTo(ShopSettings::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function travelBufferMinutes(): int
    {
        if ($this->travel_buffer_minutes !== null) {
            return max(0, (int) $this->travel_buffer_minutes);
        }

        return ShopSettings::current()->travelBufferMinutes();
    }
}
