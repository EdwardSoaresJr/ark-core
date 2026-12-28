<?php

declare(strict_types=1);

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSearchQuery;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Financial\GenerateInvoiceSnapshotAction;
use App\Ark\Operations\Financial\PaymentMethod;
use App\Ark\Operations\Financial\RecordLedgerEntryAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcern;
use App\Ark\Operations\Reports\OperationalReportDateScope;
use App\Ark\Operations\Reports\OperationalReportTotals;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Vehicles\VehicleSearchQuery;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

$root = getcwd();
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$connection = DB::connection();
$driver = $connection->getDriverName();
$name = (string) $connection->getDatabaseName();
$host = (string) $connection->getConfig('host');
if (! $app->environment('testing') || ! in_array($driver, ['mysql', 'pgsql'], true)
    || ! preg_match('/\Aark_[a-z0-9_]+\z/', $name)
    || ! (in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || preg_match('~\A/tmp/ark-(?:pg|dual)\.[A-Za-z0-9]+\z~', $host))
    || ! empty($connection->getConfig('url'))) {
    fwrite(STDERR, "Use an isolated local MySQL or PostgreSQL test database.\n");
    exit(2);
}
$output = $argv[1] ?? null;
if (! is_string($output) || $output === '') {
    fwrite(STDERR, "Usage: php business.php <output.json>\n");
    exit(2);
}
if (Customer::query()->exists() || RepairOrder::query()->exists()) {
    fwrite(STDERR, "Business fixtures require a fresh migrated database.\n");
    exit(2);
}

Http::preventStrayRequests();
Carbon::setTestNow(Carbon::parse('2026-11-01 08:30:00', 'UTC'));

$results = [];
$errors = [];
$timings = [];
$check = static function (string $label, Closure $fn) use (&$results, &$errors, &$timings): void {
    $start = hrtime(true);
    try {
        $results[$label] = $fn();
        fwrite(STDOUT, "PASS {$label}\n");
    } catch (Throwable $e) {
        $errors[$label] = get_class($e).': '.$e->getMessage();
        fwrite(STDERR, "FAIL {$label}: ".$errors[$label]."\n".$e->getFile().':'.$e->getLine()."\n");
    }
    $timings[$label] = round((hrtime(true) - $start) / 1e6, 2);
};
$assert = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$make = static function (string $class, array $attributes): object {
    $model = new $class;
    $model->forceFill($attributes)->save();

    return $model;
};

$admin = null;
$orders = [];
$check('authentication_and_permissions', static function () use (&$admin, $make, $assert): array {
    (new Database\Seeders\ArkAuthorizationSeeder)->run();
    (new Database\Seeders\RepairOrderStatusCatalogSeeder)->run();
    $users = [];
    foreach (['admin', 'technician'] as $role) {
        $u = $make(User::class, [
            'name' => 'Synthetic '.$role,
            'email' => $role.'@dual-db.example.test',
            'password' => Hash::make('Synthetic-Password-2026'),
            'is_active' => true,
            'email_verified_at' => now(),
            'password_set_at' => now(),
        ]);
        $u->assignRole($role);
        $users[$role] = $u;
    }
    $admin = $users['admin'];
    $assert(! Auth::attempt(['email' => $admin->email, 'password' => 'wrong']), 'Wrong password accepted.');
    $assert(Auth::attempt(['email' => $admin->email, 'password' => 'Synthetic-Password-2026']), 'Valid login failed.');
    $out = [];
    foreach ($users as $role => $u) {
        $permissions = $u->getAllPermissions()->pluck('name')->sort()->values()->all();
        $out[$role] = ['roles' => $u->getRoleNames()->sort()->values()->all(), 'permission_count' => count($permissions), 'permissions' => $permissions];
    }
    $assert($out['admin']['permission_count'] > $out['technician']['permission_count'], 'Role permissions are not distinct.');

    return $out;
});

$check('financial_workflow', static function () use (&$admin, &$orders, $make, $assert): array {
    $settings = ShopSettings::current();
    $settings->forceFill([
        'shop_timezone' => 'America/Denver',
        'tax_enabled' => true,
        'default_tax_rate' => '8.250',
        'taxable_labor' => false,
        'taxable_parts' => true,
        'taxable_shop_fees' => false,
        'shop_fee_enabled' => true,
        'shop_fee_rate' => '5.000',
        'shop_fee_cap_cents' => 3500,
        'customer_types' => array_map(static function (array $type): array {
            if ($type['key'] === 'fleet') {
                $type['discount_type'] = 'both';
                $type['discount_amount'] = '10.00';
            }

            return $type;
        }, ShopSettings::DEFAULT_CUSTOMER_TYPES),
    ])->save();
    ShopSettings::forgetCurrent();

    $customers = [
        ['Alice', 'Adams', 'alice@dual-db.example.test'],
        ['Bob', 'brown', 'bob@dual-db.example.test'],
        ['Carol', 'Carter', 'carol@dual-db.example.test'],
    ];
    $calc = app(EstimateTotalsCalculator::class);
    $out = [];
    foreach ($customers as $i => [$first, $last, $email]) {
        $customer = $make(Customer::class, [
            'first_name' => $first, 'last_name' => $last, 'email' => $email,
            'phone' => '719555010'.$i, 'customer_type' => $i === 2 ? 'Fleet' : 'Retail',
        ]);
        $vehicle = $make(Vehicle::class, [
            'customer_id' => $customer->id,
            'vin' => 'SYNTHETIC0000000'.$i,
            'normalized_vin' => 'SYNTHETIC0000000'.$i,
            'plate' => 'DUAL10'.$i,
            'year' => 2020, 'make' => 'Honda', 'model' => 'Civic',
        ]);
        $ro = $make(RepairOrder::class, [
            'customer_id' => $customer->id, 'vehicle_id' => $vehicle->id,
            'status' => 'approved', 'concern_summary' => 'Synthetic repair '.($i + 1),
            'payment_status' => 'unpaid',
        ]);
        if ($ro->repair_order_id === null) {
            $ro->forceFill(['repair_order_id' => RepairOrder::nextShopRepairOrderId()])->saveQuietly();
        }
        $concern = $make(RepairOrderConcern::class, [
            'repair_order_id' => $ro->id, 'summary' => 'Approved synthetic work',
            'disposition' => 'approved', 'position' => 1,
        ]);
        $deferred = $make(RepairOrderConcern::class, [
            'repair_order_id' => $ro->id, 'summary' => 'Deferred synthetic work',
            'disposition' => 'deferred', 'position' => 2,
        ]);
        $lines = [
            [$concern->id, 'labor', '1.25', 12001],
            [$concern->id, 'part', '0.50', 1999 + $i * 1000],
            [$concern->id, 'part', '3.00', 333],
            [$deferred->id, 'labor', '1.00', 50000],
        ];
        foreach ($lines as [$concernId, $type, $qty, $price]) {
            $ro->lines()->create([
                'repair_order_concern_id' => $concernId,
                'type' => $type, 'description' => 'Synthetic '.$type,
                'quantity' => $qty, 'unit_price_cents' => $price,
                'subtotal_cents' => $calc->lineTotalCents($qty, $price),
            ]);
        }
        $calc->recalculateRepairOrder($ro->fresh());
        $ro = $ro->fresh();
        $totals = $calc->totalsForApprovedWork($ro);
        $orders[] = $ro->fresh();
        $out[] = [
            'id' => (int) $ro->id,
            'shop_number' => (int) $ro->repair_order_id,
            'labor' => $totals->laborCents(),
            'parts' => $totals->partsCents(),
            'fees' => $totals->feesCents(),
            'discount' => $totals->standingDiscountCents(),
            'tax' => $totals->taxCents(),
            'total' => $totals->totalCents(),
            'deferred' => $calc->deferredTotalsForRead($ro->fresh())->totalCents(),
        ];
    }
    $assert($calc->lineTotalCents('0.50', 1999) === 1000, 'Half-up rounding changed.');
    $assert($calc->lineTotalCents('0.50', 1) === 1, 'Fractional cent rounding changed.');
    $assert($out[2]['discount'] > 0, 'Fleet discount was not applied.');

    return $out;
});

$check('estimates_deposits_invoices_payments', static function () use (&$admin, &$orders, $assert): array {
    $assert(count($orders) === 3, 'Repair order fixtures are missing.');
    $out = [];
    foreach ($orders as $i => $ro) {
        $estimate = app(EstimateDocumentService::class)->createOrRefresh($ro->fresh(), $admin);
        $ledger = app(RecordLedgerEntryAction::class);
        $ledger->recordDeposit($ro->fresh(), 2500, PaymentMethod::Cash, $admin, 'synthetic-deposit-'.$i);
        $ro->refresh()->forceFill(['status' => 'completed'])->save();
        $invoice = app(GenerateInvoiceSnapshotAction::class)->execute($ro->fresh(), $admin);
        $before = app(BalanceDueCalculator::class)->forRepairOrder($ro->fresh());
        $ledger->recordPayment($ro->fresh(), $i === 0 ? $before->balanceDueCents : 1000, PaymentMethod::Check, $admin, 'synthetic-payment-'.$i);
        $after = app(BalanceDueCalculator::class)->forRepairOrder($ro->fresh());
        $assert($after->invoiceTotalCents === $before->invoiceTotalCents, 'Payment changed invoice total.');
        $assert($after->balanceDueCents === $before->balanceDueCents - ($i === 0 ? $before->balanceDueCents : 1000), 'Payment balance mismatch.');
        DB::table('repair_orders')->where('id', $ro->id)->update([
            'posted_at' => ['2026-11-01 05:59:59', '2026-11-01 06:00:00', '2026-11-02 06:59:59'][$i],
        ]);
        $out[] = [
            'estimate_type' => (string) $estimate->getRawOriginal('document_type'),
            'invoice_type' => (string) $invoice->getRawOriginal('document_type'),
            'invoice_total' => $before->invoiceTotalCents,
            'deposits' => $after->depositsAppliedCents,
            'payments' => $after->paymentsAppliedCents,
            'balance' => $after->balanceDueCents,
            'invoice_status' => $after->invoiceStatus->value,
        ];
    }

    return $out;
});

$check('reports_and_timezone', static function () use ($assert): array {
    $out = [];
    foreach (['2026-10-31', '2026-11-01', '2026-11-02'] as $day) {
        [$from, $to] = OperationalReportDateScope::resolveRange($day, $day);
        $out[$day] = [
            'from' => $from->format('Y-m-d H:i:s'),
            'to' => $to->format('Y-m-d H:i:s'),
            'figures' => OperationalReportTotals::postedInvoiceFigures($from, $to),
        ];
    }
    $assert($out['2026-11-01']['figures']['total_cents'] > 0, 'Expected posted sales on the DST transition day.');

    return $out;
});

$check('search_filter_sort', static function () use ($assert, $make): array {
    $jose = $make(Customer::class, [
        'first_name' => 'José', 'last_name' => 'Núñez', 'email' => 'jose@dual-db.example.test',
        'phone' => '7195550199', 'customer_type' => 'Retail',
    ]);
    $make(Vehicle::class, [
        'customer_id' => $jose->id, 'vin' => 'SYNTHETICACCENT01', 'normalized_vin' => 'SYNTHETICACCENT01',
        'plate' => 'ACCENT1', 'year' => 2021, 'make' => 'Citroën', 'model' => 'Mégane',
    ]);
    $out = [];
    foreach (['alice', 'ALICE', 'Alice Adams', 'dual101', 'synthetic00000002', '7195550100', 'jose', 'JOSE', 'nunez', 'no-such-customer'] as $term) {
        $out[$term] = CustomerSearchQuery::matching($term)->pluck('email')->values()->all();
    }
    $out['citroen'] = VehicleSearchQuery::matching('citroen')->pluck('plate')->values()->all();
    $out['megane'] = VehicleSearchQuery::matching('megane')->pluck('plate')->values()->all();
    $assert($out['alice'] === ['alice@dual-db.example.test'], 'Lowercase customer search failed.');
    $assert($out['ALICE'] === $out['alice'], 'Uppercase customer search differs.');
    $assert($out['dual101'] === ['bob@dual-db.example.test'], 'Vehicle search failed.');
    $assert($out['jose'] === ['jose@dual-db.example.test'], 'Accent-folded customer search failed.');
    $assert($out['JOSE'] === $out['jose'], 'Accent-folded uppercase customer search differs.');
    $assert($out['nunez'] === ['jose@dual-db.example.test'], 'Accent-folded last-name search failed.');
    $assert($out['citroen'] === ['ACCENT1'], 'Accent-folded vehicle make search failed.');
    $assert($out['megane'] === ['ACCENT1'], 'Accent-folded vehicle model search failed.');
    $assert($out['no-such-customer'] === [], 'Empty search result expected.');
    $out['filtered'] = RepairOrder::query()->where('status', 'completed')->orderBy('id')->pluck('repair_order_id')->map(fn ($v) => (int) $v)->all();
    $out['sorted_exact_names'] = Customer::query()->orderByRaw('LOWER(last_name)')->pluck('last_name')->all();
    $out['sorted_default'] = Customer::query()->orderBy('last_name')->pluck('last_name')->all();

    return $out;
});

$check('json_encryption_constraints', static function () use (&$orders, $assert): array {
    $assert(isset($orders[0]), 'Repair order fixture is missing.');
    $ro = $orders[0]->fresh();
    $payload = ['synthetic' => true, 'values' => [1, 2, 3], 'empty' => null];
    DB::table('repair_orders')->where('id', $ro->id)->update(['tax_profile' => json_encode($payload, JSON_THROW_ON_ERROR)]);
    $matches = RepairOrder::query()->whereJsonContains('tax_profile->values', 2)->pluck('id')->map(fn ($v) => (int) $v)->all();
    $assert($matches === [(int) $ro->id], 'JSON containment query failed.');

    $secret = 'synthetic encrypted value';
    $encrypted = Crypt::encryptString($secret);
    $user = User::query()->where('email', 'admin@dual-db.example.test')->firstOrFail();
    DB::table('users')->where('id', $user->id)->update(['partstech_password' => $encrypted]);
    $assert(Crypt::decryptString(DB::table('users')->where('id', $user->id)->value('partstech_password')) === $secret, 'Encryption round trip failed.');

    $duplicate = false;
    try {
        DB::transaction(static function (): void {
            DB::table('users')->insert(['name' => 'Duplicate', 'email' => 'admin@dual-db.example.test', 'password' => 'x']);
        });
    } catch (Illuminate\Database\QueryException) {
        $duplicate = true;
    }
    $assert($duplicate, 'Duplicate user email was accepted.');

    $orphan = false;
    try {
        DB::transaction(static function (): void {
            DB::table('vehicles')->insert(['customer_id' => 99999999, 'vin' => 'ORPHAN']);
        });
    } catch (Illuminate\Database\QueryException) {
        $orphan = true;
    }
    $assert($orphan, 'Orphan vehicle was accepted.');

    return ['json_matches' => $matches, 'encrypted' => true, 'duplicate_rejected' => $duplicate, 'orphan_rejected' => $orphan];
});

$check('database_queue_and_locks', static function () use ($assert): array {
    $assert(Schema::hasTable('jobs') && Schema::hasTable('failed_jobs'), 'Queue tables are missing.');
    config(['queue.connections.dual_db' => [
        'driver' => 'database', 'table' => 'jobs', 'queue' => 'default',
        'retry_after' => 90, 'after_commit' => false,
    ]]);
    $queue = app('queue')->connection('dual_db');
    $id = $queue->push(Illuminate\Queue\CallQueuedClosure::create(
        static function (): void {
            Cache::put('dual-db-job-result', 'completed', 60);
        }
    ));
    $job = $queue->pop();
    $assert($job !== null, 'Queued job was not retrieved.');
    $job->fire();
    if (! $job->isDeleted()) {
        $job->delete();
    }
    $assert(Cache::get('dual-db-job-result') === 'completed', 'Queued job did not complete.');
    $assert(DB::table('jobs')->count() === 0, 'Completed job remains queued.');

    $first = Cache::store('database')->lock('dual-db-lock', 10);
    $second = Cache::store('database')->lock('dual-db-lock', 10);
    $assert($first->get(), 'First lock failed.');
    $assert(! $second->get(), 'Concurrent lock was acquired.');
    $first->release();
    $assert($second->get(), 'Released lock was not reacquired.');
    $second->release();

    return ['job_completed' => true, 'exclusive_lock' => true];
});

$check('performance', static function (): array {
    // Timings are stored separately by the caller; return only deterministic counts.
    return ['customers' => Customer::query()->count()];
});

$performance = [];
$start = hrtime(true);
DB::transaction(static function (): void {
    for ($batch = 0; $batch < 10; $batch++) {
        $rows = [];
        for ($i = 0; $i < 100; $i++) {
            $n = $batch * 100 + $i;
            $rows[] = ['first_name' => 'Performance', 'last_name' => sprintf('Customer%04d', $n), 'email' => "perf{$n}@dual-db.example.test", 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('customers')->insert($rows);
    }
});
$performance['insert_1000_customers_ms'] = round((hrtime(true) - $start) / 1e6, 2);
$start = hrtime(true);
for ($i = 0; $i < 50; $i++) {
    DB::table('customers')->where('email', sprintf('perf%d@dual-db.example.test', $i * 7))->first();
}
$performance['50_indexed_lookups_ms'] = round((hrtime(true) - $start) / 1e6, 2);
$start = hrtime(true);
for ($i = 0; $i < 20; $i++) {
    CustomerSearchQuery::matching('Customer09', 20);
}
$performance['20_customer_searches_ms'] = round((hrtime(true) - $start) / 1e6, 2);

$report = [
    'driver' => $driver,
    'version' => DB::connection()->getPdo()->getAttribute(PDO::ATTR_SERVER_VERSION),
    'results' => $results,
    'errors' => $errors,
    'timings_ms' => $timings,
    'performance' => $performance,
];
file_put_contents($output, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
exit($errors === [] ? 0 : 1);
