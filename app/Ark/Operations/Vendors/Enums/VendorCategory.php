<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Enums;

enum VendorCategory: string
{
    case PartsSupplier = 'parts_supplier';
    case PartsDistributor = 'parts_distributor';
    case Dealership = 'dealership';
    case RecycledParts = 'recycled_parts';
    case MachineShop = 'machine_shop';
    case SubletService = 'sublet_service';
    case EquipmentSupplies = 'equipment_supplies';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::PartsSupplier => 'Parts supplier',
            self::PartsDistributor => 'Parts distributor',
            self::Dealership => 'Dealership',
            self::RecycledParts => 'Recycled parts supplier',
            self::MachineShop => 'Machine shop',
            self::SubletService => 'Sublet service provider',
            self::EquipmentSupplies => 'Equipment and supplies',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
