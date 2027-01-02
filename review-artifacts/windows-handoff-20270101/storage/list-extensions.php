<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo json_encode([
    'telephony_extensions' => Illuminate\Support\Facades\Schema::hasTable('telephony_extensions')
        ? Illuminate\Support\Facades\DB::table('telephony_extensions')->get()
        : 'missing',
    'schema_ready' => App\Ark\Operations\Communications\ShopCommunicationsSchema::isReady(),
    'missing' => App\Ark\Operations\Communications\ShopCommunicationsSchema::missingRequirements(),
], JSON_PRETTY_PRINT);
