<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Actions;

use App\Ark\Operations\Vendors\Vendor;

final class DeactivateVendor
{
    public function handle(Vendor $vendor): Vendor
    {
        if ($vendor->deactivated_at === null) {
            $vendor->forceFill(['deactivated_at' => now()])->save();
        }

        return $vendor->refresh();
    }
}
