<?php

namespace App\Console\Commands;

use App\Ark\Operations\PartsPricing\PartsPricingScenarioComparator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Owner-facing multi-scenario parts pricing comparison. Read-only; never activates policy.
 */
class PartsPricingScenarioCompareCommand extends Command
{
    protected $signature = 'ark:parts-pricing:scenario-compare
        {--from= : Start date (Y-m-d), default first day of prior year}
        {--to= : End date (Y-m-d), default today}
        {--include-low-confidence : Apply low-confidence description matches}
        {--reprice-overrides=1 : Reprice historical manual overrides when 1}
        {--target-margin=45.00 : Target gross margin for the Target Gross Margin scenario}
        {--blended-target=40.00 : Blended margin target for the adjusted category strategy}
        {--population=completed_sold : completed_sold, posted_sales, or payment_based}
        {--json : Print JSON only}';

    protected $description = 'Compare historical parts pricing scenarios without activating any policy';

    public function handle(PartsPricingScenarioComparator $comparator): int
    {
        $from = Carbon::parse((string) ($this->option('from') ?: now()->subYear()->startOfYear()->toDateString()))->startOfDay();
        $to = Carbon::parse((string) ($this->option('to') ?: now()->toDateString()))->endOfDay();

        $report = $comparator->compare($from, $to, [
            'include_low_confidence' => (bool) $this->option('include-low-confidence'),
            'reprice_overrides' => filter_var($this->option('reprice-overrides'), FILTER_VALIDATE_BOOLEAN),
            'target_gross_margin' => (string) $this->option('target-margin'),
            'blended_target_margin' => (string) $this->option('blended-target'),
            'population' => (string) $this->option('population'),
        ]);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return ($report['ok'] ?? false) ? self::SUCCESS : self::FAILURE;
        }

        if (($report['ok'] ?? false) !== true) {
            $this->error((string) ($report['message'] ?? 'Comparison failed.'));

            return self::FAILURE;
        }

        $this->info('Parts pricing scenario comparison (simulation only — nothing activated)');
        $this->line('Period: '.$report['period']['from'].' → '.$report['period']['to'].' ('.$report['line_count'].' part lines)');
        $this->line((string) ($report['population_label'] ?? ''));
        $this->line((string) ($report['population_note'] ?? ''));
        $this->newLine();
        $this->warn((string) $report['classification']['uncertainty']);
        $this->newLine();

        $rows = [];
        foreach ($report['scenarios'] as $key => $scenario) {
            if (($scenario['ok'] ?? false) !== true) {
                $rows[] = [$key, $scenario['label'] ?? $key, 'n/a', 'n/a', 'n/a', 'n/a', (string) ($scenario['message'] ?? 'unavailable')];

                continue;
            }
            $rows[] = [
                $key,
                $scenario['label'],
                $this->money($scenario['total_revenue_cents'] ?? ($scenario['parts_revenue_cents'] ?? 0)),
                $this->money($scenario['eligible_revenue_cents'] ?? 0),
                $this->money($scenario['excluded_revenue_cents'] ?? 0),
                $this->money($scenario['acquisition_cost_cents'] ?? 0),
                $this->money($scenario['gross_profit_cents'] ?? 0),
                ($scenario['weighted_gross_margin'] ?? 'n/a').'%',
            ];
        }

        $this->table(
            ['Scenario', 'Label', 'Total revenue', 'Eligible revenue', 'Excluded revenue', 'Known cost', 'Verified profit', 'Weighted GM'],
            $rows,
        );

        $categoryRows = [];
        foreach ($report['scenarios']['category_strategy']['by_category'] ?? [] as $category) {
            $categoryRows[] = [
                $category['label'] ?? $category['key'],
                (string) ($category['lines'] ?? 0),
                $this->money((int) ($category['simulated_revenue_cents'] ?? 0)),
                $this->money((int) ($category['gross_profit_cents'] ?? 0)),
                $this->money((int) ($category['delta_cents'] ?? 0)),
            ];
        }
        if ($categoryRows !== []) {
            $this->newLine();
            $this->table(['Category', 'Lines', 'Simulated revenue', 'Verified profit', 'Vs historical'], $categoryRows);
        }

        $this->newLine();
        $this->line((string) $report['disclaimer']);

        return self::SUCCESS;
    }

    private function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }
}
