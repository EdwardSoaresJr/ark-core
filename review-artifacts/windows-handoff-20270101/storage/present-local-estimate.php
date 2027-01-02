<?php

putenv('PDF_CHROME_PATH=C:\\Users\\edwar\\.cache\\puppeteer\\chrome\\win64-149.0.7827.22\\chrome-win64\\chrome.exe');
putenv('PDF_NODE_BINARY=C:\\Program Files\\nodejs\\node.exe');
putenv('PDF_NO_SANDBOX=true');
$_ENV['PDF_CHROME_PATH'] = 'C:\\Users\\edwar\\.cache\\puppeteer\\chrome\\win64-149.0.7827.22\\chrome-win64\\chrome.exe';
$_ENV['PDF_NODE_BINARY'] = 'C:\\Program Files\\nodejs\\node.exe';
$_ENV['PDF_NO_SANDBOX'] = 'true';

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$repairOrder = App\Ark\Operations\RepairOrders\RepairOrder::query()->findOrFail(1);
$actor = App\Models\User::query()->findOrFail(1);
$revision = app(App\Ark\Operations\Presentation\PresentEstimateAction::class)->execute($repairOrder, $actor);
echo 'presented revision '.$revision->id.' sent=false'.PHP_EOL;
