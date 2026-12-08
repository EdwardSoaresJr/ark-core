<?php

namespace App\Console\Commands;

use App\Ark\Operations\Conversations\ReconcileCustomerConversationHubs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-aware (run inside the shop DB / via tenants:run). Default is dry-run.
 * Do not run --apply on production without explicit owner authorization.
 */
class ReconcileCustomerConversationHubsCommand extends Command
{
    protected $signature = 'communications:reconcile-customer-hubs
                            {--dry-run : Report eligible customers without creating hubs (default)}
                            {--apply : Create missing hubs (requires owner authorization in production)}';

    protected $description = 'Ensure customer hubs exist for established customers with email and a linked phone conversation.';

    public function handle(ReconcileCustomerConversationHubs $reconcile): int
    {
        if (! Schema::hasTable('conversations') || ! Schema::hasTable('customers')) {
            $this->components->warn('conversations/customers tables are not migrated yet.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $dryRun = ! $apply || (bool) $this->option('dry-run');

        if ($apply && (bool) $this->option('dry-run')) {
            $this->components->error('Pass either --dry-run or --apply, not both.');

            return self::FAILURE;
        }

        if (! $apply) {
            $dryRun = true;
        }

        $this->components->info($dryRun
            ? 'Dry run — no hubs or endpoint claims will be written.'
            : 'Applying — ConversationResolver::forCustomer creates hubs and may claim unambiguous historical endpoints.');

        $report = $reconcile->run(dryRun: $dryRun);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Eligible customers inspected', $report['inspected']],
                ['Already had hub', $report['already_had_hub']],
                ['Skipped (no linked phone)', $report['skipped_no_phone_link']],
                ['Skipped (ambiguous identity)', $report['skipped_ambiguous']],
                ['Missing required hub', $report['missing']],
                [$dryRun ? 'Hubs that would be created' : 'Hubs created', $dryRun ? $report['would_create'] : $report['created']],
                [$dryRun ? 'Historical endpoints that would be claimed' : 'Historical endpoints claimed', $dryRun ? $report['would_claim_endpoints'] : $report['claimed_endpoints']],
                ['Errors', count($report['errors'])],
            ],
        );

        if ($report['would_create_ids'] !== []) {
            $this->components->info('Would create hubs for customer ids: '.implode(', ', $report['would_create_ids']));
        }
        if ($report['created_ids'] !== []) {
            $this->components->info('Created hubs for customer ids: '.implode(', ', $report['created_ids']));
        }
        if ($report['would_claim'] !== []) {
            $this->components->info('Would claim unambiguous historical endpoints (stamp/link only; no ownership overwrite):');
            $this->table(
                ['Customer', 'Conversation', 'Surface', 'Address'],
                collect($report['would_claim'])->map(fn (array $row): array => [
                    $row['customer_id'],
                    $row['conversation_id'],
                    $row['contact_surface'],
                    $row['contact_address'],
                ])->all(),
            );
        }
        if ($report['skipped_ambiguous_ids'] !== []) {
            $this->components->warn('Ambiguous customer ids skipped: '.implode(', ', $report['skipped_ambiguous_ids']));
        }
        foreach ($report['errors'] as $error) {
            $this->components->error('Customer '.$error['customer_id'].': '.$error['message']);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
