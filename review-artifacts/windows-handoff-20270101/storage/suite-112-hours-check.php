<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$settings = App\Ark\Operations\Settings\ShopSettings::current();
echo json_encode([
    'db' => config('database.connections.pgsql.database'),
    'hours' => $settings->schedulingHours(),
    'business' => $settings->business_hours,
], JSON_PRETTY_PRINT), PHP_EOL;
