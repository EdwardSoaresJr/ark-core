<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo json_encode([
    'workstations' => Illuminate\Support\Facades\DB::table('workstations')->get(),
    'communication_devices' => Illuminate\Support\Facades\Schema::hasTable('communication_devices')
        ? Illuminate\Support\Facades\DB::table('communication_devices')->get()
        : 'missing',
], JSON_PRETTY_PRINT);
