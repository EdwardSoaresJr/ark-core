<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$task = App\Ark\Operations\Work\AdvisorTask::query()->find(1);
if ($task !== null && $task->notes === 'Follow up on approval') {
    $task->forceFill(['completed_at' => now()])->save();
    echo "completed\n";
    exit(0);
}

echo "skipped\n";
