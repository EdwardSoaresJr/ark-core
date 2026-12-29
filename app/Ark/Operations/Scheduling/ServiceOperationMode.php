<?php

namespace App\Ark\Operations\Scheduling;

/**
 * How one shop schedules work. Existing shops stay on bays until an owner changes this.
 */
enum ServiceOperationMode: string
{
    case Shop = 'shop';
    case SoloMobile = 'solo_mobile';
    case Fleet = 'fleet';
    case Hybrid = 'hybrid';

    public function label(): string
    {
        return match ($this) {
            self::Shop => 'Traditional bay shop',
            self::SoloMobile => 'Solo mobile mechanic',
            self::Fleet => 'Mobile fleet',
            self::Hybrid => 'Bays and mobile service',
        };
    }

    public function usesBays(): bool
    {
        return $this === self::Shop || $this === self::Hybrid;
    }

    public function usesTrucks(): bool
    {
        return $this !== self::Shop;
    }

    /**
     * @return list<string>
     */
    public function views(): array
    {
        return match ($this) {
            self::Shop => ['bays'],
            self::SoloMobile => ['route'],
            self::Fleet => ['trucks', 'appointments'],
            self::Hybrid => ['bays', 'trucks', 'appointments'],
        };
    }

    public function defaultView(): string
    {
        return $this->views()[0];
    }
}
