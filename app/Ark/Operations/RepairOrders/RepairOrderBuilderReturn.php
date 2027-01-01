<?php

namespace App\Ark\Operations\RepairOrders;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class RepairOrderBuilderReturn
{
    public static function wants(Request $request): bool
    {
        return $request->input('return_to') === 'builder';
    }

    public static function redirect(RepairOrder $repairOrder, string $status = 'Saved'): RedirectResponse
    {
        return redirect()
            ->route('operations.repair-orders.show', [
                'repairOrder' => $repairOrder,
                'view' => 'builder',
            ])
            ->with('status', $status);
    }
}
