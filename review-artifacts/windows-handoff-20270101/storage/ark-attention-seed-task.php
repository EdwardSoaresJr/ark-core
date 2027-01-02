<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = App\Models\User::query()->where('email', 'advisor@ark.test')->first();
if ($user === null) {
    fwrite(STDERR, "advisor missing\n");
    exit(1);
}

$existing = App\Ark\Operations\Work\AdvisorTask::query()
    ->where('notes', 'Follow up on approval')
    ->whereNull('completed_at')
    ->first();
if ($existing !== null) {
    echo $existing->id, PHP_EOL;
    exit(0);
}

$repairOrder = App\Ark\Operations\RepairOrders\RepairOrder::query()->find(1);
$task = App\Ark\Operations\Work\AdvisorTask::query()->create([
    'created_by_user_id' => $user->id,
    'customer_id' => $repairOrder?->customer_id,
    'repair_order_id' => $repairOrder?->id,
    'vehicle_id' => $repairOrder?->vehicle_id,
    'notes' => 'Follow up on approval',
    'due_at' => now()->addHours(2),
]);

echo $task->id, PHP_EOL;
