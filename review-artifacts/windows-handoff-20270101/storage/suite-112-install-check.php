<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo json_encode([
    'db' => config('database.default'),
    'name' => config('database.connections.'.config('database.default').'.database'),
    'url' => config('app.url'),
    'installed' => App\Ark\Install\InstallationState::isInstalled(),
], JSON_PRETTY_PRINT), PHP_EOL;
