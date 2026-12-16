<?php

namespace App\Console\Commands;

use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition;
use Illuminate\Console\Command;

class EstimatePresentationImpactInventoryCommand extends Command
{
    protected $signature = 'ark:estimate-presentation-impact-inventory {--json : Emit machine-readable rows}';

    protected $description = 'Read-only inventory of open repair orders whose unapproved Recommended scope cannot prove a presented commercial revision.';

    public function handle(CustomerEstimatePresentation $presentation): int
    {
        $rows = [];

        RepairOrder::query()
            ->with('concerns')
            ->whereNull('closed_at')
            ->orderBy('id')
            ->chunkById(100, function ($repairOrders) use ($presentation, &$rows): void {
                foreach ($repairOrders as $repairOrder) {
                    $recommended = $repairOrder->concerns
                        ->filter(fn ($concern): bool => $concern->disposition === RepairOrderConcernDisposition::Recommended)
                        ->count();

                    if ($recommended < 1 && ! $presentation->reviewRequired($repairOrder)) {
                        continue;
                    }

                    $revision = $presentation->currentRevision($repairOrder);
                    $rows[] = [
                        'repair_order_id' => $repairOrder->repair_order_id,
                        'id' => $repairOrder->id,
                        'recommended_concerns' => $recommended,
                        'presentation_review_required' => $presentation->reviewRequired($repairOrder),
                        'presentation_review_reason' => $repairOrder->presentation_review_reason,
                        'current_presentation_revision_id' => $revision?->id,
                        'has_presented_revision' => $revision !== null,
                    ];
                }
            });

        if ($this->option('json')) {
            $this->line(json_encode([
                'read_only' => true,
                'count' => count($rows),
                'repair_orders' => $rows,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->info('Read-only presentation impact inventory. No records were changed.');
        $this->table(
            ['RO', 'Recommended', 'Review required', 'Reason', 'Presented revision'],
            array_map(fn (array $row): array => [
                $row['repair_order_id'],
                $row['recommended_concerns'],
                $row['presentation_review_required'] ? 'yes' : 'no',
                $row['presentation_review_reason'] ?? '',
                $row['current_presentation_revision_id'] ?? 'none',
            ], $rows),
        );

        return self::SUCCESS;
    }
}
