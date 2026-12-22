<?php

namespace App\Ark\Operations\Financial;

use App\Ark\Operations\RepairOrders\RepairOrder;
use RuntimeException;

/**
 * Deposit requirements stay independent of authorization. A shop or repair
 * order may require an outstanding required deposit before scheduling,
 * ordering parts, or starting repairs. Voluntary advances never satisfy or
 * create these gates.
 */
final class RepairOrderDepositRequirementGuard
{
    public function __construct(
        private readonly RepairOrderDepositPolicy $policy,
    ) {}

    public function schedulingBlockedReason(RepairOrder $repairOrder): ?string
    {
        if (! $this->policy->schedulingBlockedByDeposit($repairOrder)) {
            return null;
        }

        return 'Collect the required deposit before scheduling this repair order.';
    }

    public function partsOrderingBlockedReason(RepairOrder $repairOrder): ?string
    {
        if (! $this->policy->requiredBeforeOrderingParts($repairOrder)) {
            return null;
        }

        if ($this->policy->outstandingRequiredDepositCents($repairOrder) <= 0) {
            return null;
        }

        return 'Collect the required deposit before ordering parts for this repair order.';
    }

    public function repairStartBlockedReason(RepairOrder $repairOrder): ?string
    {
        if (! $this->policy->requiredBeforeStartingRepairs($repairOrder)) {
            return null;
        }

        if ($this->policy->outstandingRequiredDepositCents($repairOrder) <= 0) {
            return null;
        }

        return 'Collect the required deposit before beginning repairs on this repair order.';
    }

    public function assertCanSchedule(RepairOrder $repairOrder): void
    {
        $reason = $this->schedulingBlockedReason($repairOrder);
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }
    }

    public function assertCanOrderParts(RepairOrder $repairOrder): void
    {
        $reason = $this->partsOrderingBlockedReason($repairOrder);
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }
    }
}
