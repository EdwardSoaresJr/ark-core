<?php

namespace App\Console\Commands;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Directory\Actions\EnsureCustomerDirectoryPerson;
use App\Ark\Operations\Directory\DirectoryEndpoint;
use App\Ark\Operations\Directory\DirectoryPerson;
use App\Ark\Operations\Directory\Enums\EndpointChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Gives every customer a linked directory person with phone, email, and address endpoints.
 *
 * Dry-run is the default; pass --dry-run=false to write. Customers that already have a linked person are
 * left alone, so re-running creates nothing new. Customers that share a phone or email with another
 * customer or an existing directory record are reported and never merged.
 */
final class BackfillCustomerDirectoryPeopleCommand extends Command
{
    protected $signature = 'ark:directory:backfill-customer-people
        {--dry-run=true : Count and report without writing. Pass --dry-run=false to create people.}
        {--show=20 : How many ambiguous endpoints to list}';

    protected $description = 'Create a linked directory person (with endpoints) for each customer that has none. Dry-run by default; reports shared phones/emails without merging.';

    public function handle(EnsureCustomerDirectoryPerson $ensure): int
    {
        $dryRun = filter_var($this->option('dry-run'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        $linked = DirectoryPerson::query()
            ->whereNotNull('linked_customer_id')
            ->whereNull('merged_into_id')
            ->pluck('linked_customer_id')
            ->mapWithKeys(fn ($id): array => [(int) $id => true])
            ->all();

        [$shared, $existingDirectory] = $this->endpointIndexes();

        $created = 0;
        $alreadyLinked = 0;
        $skippedEmpty = 0;
        $ambiguousCustomers = [];

        Customer::query()->orderBy('id')->chunkById(200, function ($customers) use (&$linked, &$created, &$alreadyLinked, &$skippedEmpty, &$ambiguousCustomers, $shared, $existingDirectory, $dryRun, $ensure): void {
            foreach ($customers as $customer) {
                if (isset($linked[(int) $customer->id])) {
                    $alreadyLinked++;

                    continue;
                }

                if (trim((string) $customer->first_name.(string) $customer->last_name.(string) $customer->phone.(string) $customer->email) === '') {
                    $skippedEmpty++;

                    continue;
                }

                foreach ($this->keysFor($customer) as $key) {
                    if (($shared[$key] ?? 0) > 1 || ($existingDirectory[$key] ?? 0) > 0) {
                        $ambiguousCustomers[$key][] = (int) $customer->id;
                    }
                }

                if (! $dryRun) {
                    $ensure->handle($customer);
                    $linked[(int) $customer->id] = true;
                }

                $created++;
            }
        });

        $this->line($dryRun ? 'DRY RUN - nothing was written. Pass --dry-run=false to apply.' : 'Applied.');
        $this->table(['Result', 'Customers'], [
            [$dryRun ? 'Would create people for' : 'Created people for', $created],
            ['Already linked to a directory person', $alreadyLinked],
            ['Skipped (no name, phone, or email)', $skippedEmpty],
            ['Shared phone/email endpoints needing staff review', count($ambiguousCustomers)],
        ]);

        if ($ambiguousCustomers !== []) {
            $this->warn('Shared endpoints were not merged. Each customer keeps its own person; directory lookup treats these as ambiguous until staff resolve them.');
            $rows = [];
            foreach (array_slice($ambiguousCustomers, 0, max(0, (int) $this->option('show')), true) as $key => $ids) {
                $rows[] = [$key, implode(', ', array_slice(array_unique($ids), 0, 10))];
            }
            $this->table(['Endpoint', 'Customer ids'], $rows);
        }

        return self::SUCCESS;
    }

    /**
     * @return array{0: array<string, int>, 1: array<string, int>} customers per endpoint key, directory records per endpoint key
     */
    private function endpointIndexes(): array
    {
        $shared = [];
        Customer::query()->select(['id', 'phone', 'email'])->orderBy('id')->chunkById(500, function ($customers) use (&$shared): void {
            foreach ($customers as $customer) {
                foreach ($this->keysFor($customer) as $key) {
                    $shared[$key] = ($shared[$key] ?? 0) + 1;
                }
            }
        });

        $existing = DirectoryEndpoint::query()
            ->whereIn('channel', [EndpointChannel::Phone->value, EndpointChannel::Email->value])
            ->whereNotNull('normalized_value')
            ->select('channel', 'normalized_value', DB::raw('count(*) as total'))
            ->groupBy('channel', 'normalized_value')
            ->get()
            ->mapWithKeys(fn ($row): array => [(($row->channel instanceof EndpointChannel ? $row->channel->value : $row->channel).':'.$row->normalized_value) => (int) $row->total])
            ->all();

        return [$shared, $existing];
    }

    /** @return list<string> */
    private function keysFor(Customer $customer): array
    {
        $keys = [];
        $phone = DirectoryEndpoint::normalize(EndpointChannel::Phone, (string) $customer->phone);
        if ($phone !== null && $phone !== '') {
            $keys[] = 'phone:'.$phone;
        }
        $email = DirectoryEndpoint::normalize(EndpointChannel::Email, (string) $customer->email);
        if ($email !== null && $email !== '') {
            $keys[] = 'email:'.$email;
        }

        return $keys;
    }
}
