<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Financial\ShopDepositAmountKind;
use App\Ark\Operations\Financial\ShopDepositPolicyMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RepairOrderDepositPolicyController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        RepairOrderDepositPolicy $policy,
        OperationalEventRecorder $events,
    ): RedirectResponse {
        $data = $request->validate([
            'deposit_intent' => ['nullable', 'string', Rule::in(['save', 'request'])],
            'deposit_action' => ['nullable', 'string', Rule::in(['shop', 'custom_fixed', 'custom_percent', 'waive', 'restore'])],
            'deposit_policy_override' => ['nullable', 'string', Rule::in(['', 'shop', ...array_column(ShopDepositPolicyMode::cases(), 'value')])],
            'requested_deposit' => ['nullable', 'numeric', 'min:0'],
            'deposit_parts_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_labor_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'deposit_required_before_scheduling' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_ordering_parts' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
            'deposit_required_before_starting_repairs' => ['nullable', 'string', Rule::in(['', 'shop', '0', '1'])],
        ]);

        $intent = (string) ($data['deposit_intent'] ?? '');
        $action = (string) ($data['deposit_action'] ?? '');
        $override = (string) ($data['deposit_policy_override'] ?? '');
        $requested = $data['requested_deposit'] ?? null;
        $workflow = [
            'deposit_required_before_scheduling' => $this->nullableFlag($data['deposit_required_before_scheduling'] ?? null),
            'deposit_required_before_ordering_parts' => $this->nullableFlag($data['deposit_required_before_ordering_parts'] ?? null),
            'deposit_required_before_starting_repairs' => $this->nullableFlag($data['deposit_required_before_starting_repairs'] ?? null),
        ];

        if ($intent === 'request') {
            $amountCents = $requested === null || $requested === ''
                ? 0
                : (int) round(((float) $requested) * 100);

            if ($repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value) {
                return redirect()
                    ->route('operations.repair-orders.show', $repairOrder)
                    ->with('error', 'This repair order has a waived deposit. Restore the deposit before recording a requirement.');
            }

            if ($amountCents <= 0) {
                return redirect()
                    ->route('operations.repair-orders.show', $repairOrder)
                    ->with('error', 'Enter a deposit amount greater than zero. The customer was not notified, and no payment was collected.');
            }

            $alreadyRequested = (int) ($repairOrder->requested_deposit_cents ?? 0) > 0;
            $policy->recordRequestedDeposit($repairOrder, $amountCents);
            $repairOrder->refresh();
            $repairOrder->forceFill($workflow)->save();

            $amountLabel = '$'.number_format($amountCents / 100, 2);
            $status = $alreadyRequested
                ? 'Deposit requirement updated to '.$amountLabel.'. The customer was not notified, and no payment was collected.'
                : 'Deposit requirement of '.$amountLabel.' recorded. The customer was not notified, and no payment was collected.';

            return redirect()
                ->route('operations.repair-orders.show', $repairOrder)
                ->with('status', $status)
                ->with('status_tone', 'success');
        }

        if ($intent === 'save' && $action === 'custom_fixed') {
            $fixedCents = $requested === null || $requested === ''
                ? 0
                : (int) round(((float) $requested) * 100);
            $repairOrder->forceFill([
                ...$workflow,
                'deposit_policy_override' => $repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value
                    ? null
                    : $repairOrder->deposit_policy_override,
                'requested_deposit_cents' => $this->requestedAfterLeavingWaive($repairOrder),
                'deposit_amount_kind' => ShopDepositAmountKind::Fixed->value,
                'deposit_fixed_cents' => $fixedCents,
                'deposit_parts_percent' => null,
                'deposit_labor_percent' => null,
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        if ($action === 'restore' || $action === 'shop' || ($action === '' && in_array($override, ['', 'shop'], true) && $requested === null)) {
            $repairOrder->forceFill([
                ...$workflow,
                'deposit_policy_override' => null,
                'requested_deposit_cents' => $action === 'restore'
                    ? null
                    : $this->requestedAfterLeavingWaive($repairOrder),
                'deposit_parts_percent' => null,
                'deposit_labor_percent' => null,
                'deposit_amount_kind' => null,
                'deposit_fixed_cents' => null,
                'required_deposit_snapshot_cents' => null,
                'required_deposit_snapshot_approved_cents' => null,
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        if ($action === 'waive' || $override === ShopDepositPolicyMode::None->value) {
            $alreadyWaived = $repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value;
            $previousRequestedCents = $repairOrder->requested_deposit_cents;
            $repairOrder->forceFill([
                ...$workflow,
                'deposit_policy_override' => ShopDepositPolicyMode::None->value,
                'requested_deposit_cents' => 0,
                'deposit_parts_percent' => null,
                'deposit_labor_percent' => null,
                'deposit_amount_kind' => null,
                'deposit_fixed_cents' => null,
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            if (! $alreadyWaived) {
                $events->record(
                    OperationalEventName::RepairOrderDepositWaived,
                    $repairOrder,
                    actor: $request->user(),
                    payload: [
                        'repair_order_id' => $repairOrder->id,
                        'previous_requested_cents' => $previousRequestedCents,
                    ],
                );
            }

            return redirect()
                ->route('operations.repair-orders.show', $repairOrder)
                ->with('status', 'Deposit waived for this repair order. The customer was not notified, and no payment was collected.')
                ->with('status_tone', 'success');
        }

        if ($action === 'custom_percent') {
            $repairOrder->forceFill([
                ...$workflow,
                'deposit_policy_override' => ShopDepositPolicyMode::Automatic->value,
                'requested_deposit_cents' => $this->requestedAfterLeavingWaive($repairOrder),
                'deposit_parts_percent' => (int) round((float) ($data['deposit_parts_percent'] ?? 0)),
                'deposit_labor_percent' => (int) round((float) ($data['deposit_labor_percent'] ?? 0)),
                'deposit_amount_kind' => ShopDepositAmountKind::Percent->value,
                'deposit_fixed_cents' => null,
            ])->save();
            $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

            return $this->saved($repairOrder);
        }

        $repairOrder->forceFill([
            ...$workflow,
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
        ])->save();
        $policy->freezeRequiredDepositSnapshot($repairOrder->fresh() ?? $repairOrder);

        return $this->saved($repairOrder);
    }

    private function requestedAfterLeavingWaive(RepairOrder $repairOrder): ?int
    {
        if ($repairOrder->deposit_policy_override === ShopDepositPolicyMode::None->value) {
            return null;
        }

        return $repairOrder->requested_deposit_cents;
    }

    private function saved(RepairOrder $repairOrder): RedirectResponse
    {
        return redirect()
            ->route('operations.repair-orders.show', $repairOrder)
            ->with('status', 'Deposit policy for this repair order saved.')
            ->with('status_tone', 'success');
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
