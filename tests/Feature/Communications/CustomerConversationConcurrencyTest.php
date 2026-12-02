<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/**
 * Concurrent hub creation / claim / inbound recording against a shared MySQL database.
 * phpunit.xml forces SQLite :memory: for the suite; this case opens a second MySQL connection
 * set so two OS processes can race the same schema.
 */
it('creates one customer hub under concurrent forCustomer processes on MySQL', function (): void {
    if (! extension_loaded('pdo_mysql')) {
        $this->markTestSkipped('pdo_mysql required for concurrent identity evidence');
    }

    try {
        $pdo = new PDO('mysql:host=127.0.0.1;port=3306', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } catch (Throwable $e) {
        $this->markTestSkipped('MySQL unavailable: '.$e->getMessage());
    }

    $db = 'ark_core_conv_concurrency_'.getmypid();
    $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
    $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

    $root = dirname(__DIR__, 3);
    $inherited = array_merge($_ENV, $_SERVER);
    foreach (getenv() ?: [] as $key => $value) {
        if (is_string($key) && is_string($value)) {
            $inherited[$key] = $value;
        }
    }
    $env = array_merge($inherited, [
        'APP_ENV' => 'testing',
        'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '3306',
        'DB_DATABASE' => $db,
        'DB_USERNAME' => 'root',
        'DB_PASSWORD' => '',
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array',
    ]);
    // phpunit.xml forces sqlite :memory:; child processes must not inherit that override.
    unset($env['DB_URL']);
    $env['DB_URL'] = '';
    $env['DB_CONNECTION'] = 'mysql';
    $env['DB_DATABASE'] = $db;

    $migrate = Process::path($root)->env($env)->timeout(180)->run([
        PHP_BINARY,
        'artisan',
        'migrate',
        '--force',
        '--no-interaction',
    ]);
    if (! $migrate->successful()) {
        file_put_contents(
            sys_get_temp_dir().'/ark-mysql-concurrency-migrate.log',
            'migrate exit '.$migrate->exitCode()."\n".$migrate->output()."\n".$migrate->errorOutput()."\n"
        );
    }
    expect($migrate->successful())->toBeTrue();

    $seedCustomer = Process::path($root)->env($env)->run([
        PHP_BINARY,
        '-r',
        <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$customer = App\Ark\Operations\Customers\Customer::query()->create([
    'first_name' => 'Race',
    'last_name' => 'MySQL',
    'phone' => '7195550919',
    'email' => 'race-mysql@example.test',
]);
echo (int) $customer->id;
PHP
    ]);
    expect($seedCustomer->successful())->toBeTrue($seedCustomer->errorOutput());
    $customerId = (int) trim($seedCustomer->output());
    expect($customerId)->toBeGreaterThan(0);

    $worker = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$id = (int) $argv[1];
$customer = App\Ark\Operations\Customers\Customer::query()->findOrFail($id);
$hub = app(App\Ark\Operations\Conversations\ConversationResolver::class)->forCustomer($customer);
echo $hub->id;
PHP;

    $a = Process::path($root)->env($env)->start([PHP_BINARY, '-r', $worker, (string) $customerId]);
    $b = Process::path($root)->env($env)->start([PHP_BINARY, '-r', $worker, (string) $customerId]);
    $resultA = $a->wait();
    $resultB = $b->wait();

    if (! $resultA->successful() || ! $resultB->successful()) {
        file_put_contents(
            sys_get_temp_dir().'/ark-mysql-concurrency-workers.log',
            "A exit={$resultA->exitCode()}\nOUT:\n{$resultA->output()}\nERR:\n{$resultA->errorOutput()}\n\n"
            ."B exit={$resultB->exitCode()}\nOUT:\n{$resultB->output()}\nERR:\n{$resultB->errorOutput()}\n"
        );
    }
    expect($resultA->successful())->toBeTrue()
        ->and($resultB->successful())->toBeTrue();

    $hubA = (int) trim($resultA->output());
    $hubB = (int) trim($resultB->output());
    expect($hubA)->toBe($hubB)->toBeGreaterThan(0);

    $count = Process::path($root)->env($env)->run([
        PHP_BINARY,
        '-r',
        <<<PHP
require 'vendor/autoload.php';
\$app = require 'bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo App\Ark\Operations\Conversations\Conversation::query()
    ->where('contact_surface', 'customer')
    ->where('contact_address', 'customer:{$customerId}')
    ->count();
PHP
    ]);
    expect(trim($count->output()))->toBe('1');

    $pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');
})->group('mysql-concurrency');

it('does not let concurrent claim stamp shared phone history onto either customer', function (): void {
    $shared = PhoneNumber::normalize('7195550920');
    $alpha = Customer::query()->create(['first_name' => 'Alpha', 'last_name' => 'Race', 'phone' => $shared]);
    $beta = Customer::query()->create(['first_name' => 'Beta', 'last_name' => 'Race', 'phone' => $shared]);

    $orphaned = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $shared,
        'status' => 'open',
    ]);
    app(ConversationRecorder::class)->record(
        $orphaned,
        app(ConversationParticipantResolver::class)->customer($orphaned, null, 'Unknown'),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Shared line before either claim',
    );

    DB::transaction(function () use ($alpha, $beta): void {
        app(ConversationResolver::class)->forCustomer($alpha);
        app(ConversationResolver::class)->forCustomer($beta);
    });

    expect($orphaned->fresh()->customer_id)->toBeNull()
        ->and(Conversation::query()->where('customer_id', $alpha->id)->where('contact_surface', ConversationContactSurface::Customer)->count())->toBe(1)
        ->and(Conversation::query()->where('customer_id', $beta->id)->where('contact_surface', ConversationContactSurface::Customer)->count())->toBe(1);
});

it('keeps prior owner history off a reassigned number after the new customer opens a hub', function (): void {
    $phone = PhoneNumber::normalize('7195550921');
    $old = Customer::query()->create([
        'first_name' => 'Old',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'old-race@example.test',
    ]);
    $oldHub = app(ConversationResolver::class)->forCustomer($old);
    app(ConversationRecorder::class)->record(
        $oldHub,
        app(ConversationParticipantResolver::class)->customer($oldHub, $old, $old->name),
        OperationalCommunicationChannel::Sms,
        OperationalCommunicationDirection::Inbound,
        'Belonged to the previous owner',
    );

    $old->forceFill(['phone' => PhoneNumber::normalize('7195550922')])->save();
    $new = Customer::query()->create([
        'first_name' => 'New',
        'last_name' => 'Owner',
        'phone' => $phone,
        'email' => 'new-race@example.test',
    ]);
    $newHub = app(ConversationResolver::class)->forCustomer($new);

    $phoneHistory = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Phone)
        ->where('contact_address', $phone)
        ->first();

    expect($newHub->id)->not->toBe($oldHub->id)
        ->and($oldHub->fresh()->messages()->value('body'))->toBe('Belonged to the previous owner')
        ->and($newHub->messages()->count())->toBe(0);

    if ($phoneHistory !== null) {
        expect($phoneHistory->customer_id)->not->toBe((int) $new->id);
    }
});
