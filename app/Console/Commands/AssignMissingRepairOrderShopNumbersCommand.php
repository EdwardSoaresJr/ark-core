<?php

namespace App\Console\Commands;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Console\Command;

class AssignMissingRepairOrderShopNumbersCommand extends Command
{
    protected $signature = 'ark:assign-missing-repair-order-shop-numbers
        {--dry-run : Show how many repair orders would change without saving}';

    protected $description = 'Assign shop-facing numbers and public ids to repair orders that were stored without them.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $missing = RepairOrder::query()
            ->where(function ($query): void {
                $query->whereNull('repair_order_id')
                    ->orWhereNull('public_id')
                    ->orWhere('public_id', '');
            })
            ->orderBy('id')
            ->get();

        if ($dryRun) {
            $this->info(sprintf('Would update %d repair order(s).', $missing->count()));
            $this->line('Next new repair order shop number: '.RepairOrder::nextShopRepairOrderId());

            return self::SUCCESS;
        }

        $updated = 0;

        foreach ($missing as $repairOrder) {
            if ($repairOrder->assignMissingShopIdentity()) {
                $updated++;
            }
        }

        $this->info(sprintf('Updated %d repair order(s).', $updated));
        $this->line('Next new repair order shop number: '.RepairOrder::nextShopRepairOrderId());

        return self::SUCCESS;
    }
}
