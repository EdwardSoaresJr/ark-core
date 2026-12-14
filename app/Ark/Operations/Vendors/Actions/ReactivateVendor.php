<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Actions;

use App\Ark\Operations\Vendors\Vendor;

final class ReactivateVendor
{
    public function handle(Vendor $vendor): Vendor
    {
        if ($vendor->deactivated_at !== null) {
            $vendor->forceFill(['deactivated_at' => null])->save();
        }

        return $vendor->refresh();
    }
}
