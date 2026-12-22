<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\ShopDepositAmountKind;
use App\Ark\Operations\Financial\ShopDepositPolicyMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderDepositPolicyController
{
    public function __invoke(Request $request, RepairOrder $repairOrder, RepairOrderDepositPolicy $policy): RedirectResponse
    {
        $data = $request->validate([
            'deposit_action' => ['nullable', 'string', Rule::in(['shop', 'custom_fixed', 'custom_percent', 'waive', 'restore'])],
            'deposit_policy_override' => ['nullable', 'string', Rule::in(['', 'shop', ...array_column(ShopDepositPolicyMode::cases(), 'value')])],
            'requested_deposit' => ['nullable', 'numeric', 'min:0'],
            'deposit_parts_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_labor_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_required_before_scheduling' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_ordering_parts' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_starting_repairs' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
        ]);

        $action = (string) ($data['deposit_action'] ?? '');
        $override = (string) ($data['deposit_policy_override'] ?? '');
        $requested = $data['requested_deposit'] ?? null;

        if ($action === 'restore' || $action === 'shop' || ($action === '' && in_array($override, ['', 'shop'], true) && $requested === null)) {
            $repairOrder->forceFill([
                'deposit_policy_override' => null,
                'requested_deposit_cents' => $action === 'restore' ? null : $repairOrder->requested_deposit_cents,
                'deposit_parts_percent' => null,
                'deposit_labor_percent' => null,
                'deposit_amount_kind' => null,
                'deposit_fixed_cents' => null,
                'required_deposit_snapshot_cents' => null,
                'required_deposit_snapshot_approved_cents' => null,
                'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
                'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
                'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        if ($action === 'waive' || $override === ShopDepositPolicyMode::None->value) {
            $repairOrder->forceFill([
                'deposit_policy_override' => ShopDepositPolicyMode::None->value,
                'requested_deposit_cents' => 0,
                'deposit_parts_percent' => null,
                'deposit_labor_percent' => null,
                'deposit_amount_kind' => null,
                'deposit_fixed_cents' => null,
                'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
                'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
                'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        if ($action === 'custom_percent') {
            $repairOrder->forceFill([
                'deposit_policy_override' => ShopDepositPolicyMode::Automatic->value,
                'requested_deposit_cents' => null,
                'deposit_parts_percent' => (int) round((float) ($data['deposit_parts_percent'] ?? 0)),
                'deposit_labor_percent' => (int) round((float) ($data['deposit_labor_percent'] ?? 0)),
                'deposit_amount_kind' => ShopDepositAmountKind::Percent->value,
                'deposit_fixed_cents' => null,
                'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
                'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
                'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        $repairOrder->forceFill([
            'deposit_policy_override' => $action === 'custom_fixed' || ($requested !== null && $requested !== '')
                ? ShopDepositPolicyMode::Manual->value
                : (in_array($override, ['', 'shop'], true) ? null : $override),
            'requested_deposit_cents' => $requested === null || $requested === ''
                ? $repairOrder->requested_deposit_cents
                : (int) round(((float) $requested) * 100),
            'deposit_parts_percent' => null,
            'deposit_labor_percent' => null,
            'deposit_amount_kind' => $action === 'custom_fixed' ? ShopDepositAmountKind::Fixed->value : $repairOrder->deposit_amount_kind,
            'deposit_fixed_cents' => $action === 'custom_fixed' && $requested !== null && $requested !== ''
                ? (int) round(((float) $requested) * 100)
                : $repairOrder->deposit_fixed_cents,
            'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
            'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
            'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
        ])->save();
        $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

        return $this->saved($repairOrder);
    }

    private function saved(RepairOrder $repairOrder): RedirectResponse
    {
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
