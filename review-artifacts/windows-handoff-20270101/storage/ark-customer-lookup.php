<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$customer = App\Ark\Operations\Customers\Customer::query()
    ->withCount('vehicles')
    ->orderByDesc('vehicles_count')
    ->orderBy('id')
    ->first();

if ($customer === null) {
    fwrite(STDERR, "no customer\n");
    exit(1);
}

echo json_encode([
    'id' => $customer->id,
    'name' => $customer->name,
    'vehicles' => $customer->vehicles_count,
], JSON_UNESCAPED_SLASHES), PHP_EOL;
