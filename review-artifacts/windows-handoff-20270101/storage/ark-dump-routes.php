<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
Illuminate\Support\Facades\Artisan::call('route:list', ['--json' => true]);
file_put_contents(__DIR__.'/ark-routes.json', Illuminate\Support\Facades\Artisan::output());
echo "routes written\n";
