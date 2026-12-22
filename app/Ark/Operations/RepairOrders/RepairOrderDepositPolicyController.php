<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\ShopDepositPolicyMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderDepositPolicyController
{
    public function __invoke(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $data = $request->validate([
            'deposit_policy_override' => ['nullable', 'string', Rule::in(['', 'shop', ...array_column(ShopDepositPolicyMode::cases(), 'value')])],
            'requested_deposit' => ['nullable', 'numeric', 'min:0'],
            'deposit_required_before_scheduling' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_ordering_parts' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_starting_repairs' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
        ]);

        $override = (string) ($data['deposit_policy_override'] ?? '');
        $requested = $data['requested_deposit'] ?? null;

        $repairOrder->forceFill([
            'deposit_policy_override' => in_array($override, ['', 'shop'], true) ? null : $override,
            'requested_deposit_cents' => $requested === null || $requested === ''
                ? $repairOrder->requested_deposit_cents
                : (int) round(((float) $requested) * 100),
            'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
            'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
            'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
        ])->save();

        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->with('status', 'Deposit policy for this repair order saved.');
    }

    private function nullableFlag(mixed $value): ?bool
    {
        return match ((string) $value) {
            '0' => false,
            '1' => true,
            default => null,
        };
    }
}
