<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$repairOrder = App\Ark\Operations\Diagnostics\QueryCompositionFixtures::representativeRepairOrder();
auth()->login(actingAsLearnCurrentAdvisor());

$report = app(App\Ark\Operations\Diagnostics\QueryCompositionCollector::class)->measure(function () use ($repairOrder): void {
    $response = app()->handle(Illuminate\Http\Request::create(route('operations.repair-orders.show', $repairOrder), 'GET'));
    echo 'status='.$response->getStatusCode().PHP_EOL;
});

echo 'total='.$report->totalQueries.PHP_EOL;
echo 'updates='.$report->updateQueries.PHP_EOL;
echo 'counts='.json_encode($report->counts).PHP_EOL;
echo 'subcounts='.json_encode($report->subcounts).PHP_EOL;
