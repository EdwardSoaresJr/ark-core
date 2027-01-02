<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$guard = app(App\Ark\Operations\Appointments\AppointmentScheduleGuard::class);
$first = $guard->assertSchedulable([
    'starts_at' => '2026-12-30T14:00',
    'ends_at' => '2026-12-30T14:30',
    'service_truck_id' => 4,
    'customer_id' => 1,
    'concern' => 'Guard check',
]);
echo 'first '.$first['starts_at']->toIso8601String().PHP_EOL;
try {
    $second = $guard->assertSchedulable($first);
    echo 'second '.$second['starts_at']->toIso8601String().PHP_EOL;
} catch (Throwable $e) {
    echo get_class($e).': '.$e->getMessage().PHP_EOL;
    if ($e instanceof Illuminate\Validation\ValidationException) {
        echo json_encode($e->errors()).PHP_EOL;
    }
}
