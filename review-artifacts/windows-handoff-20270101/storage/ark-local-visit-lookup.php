<?php

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$settings = App\Ark\Operations\Settings\ShopSettings::current();
echo 'mode='.$settings->serviceOperationMode()->value.PHP_EOL;
echo 'appointments='.(int) $settings->appointments_enabled.PHP_EOL;
$appointment = App\Ark\Operations\Appointments\Appointment::query()->orderByDesc('id')->first();
echo 'appointment_id='.($appointment?->id ?? 'none').PHP_EOL;
echo 'appointment_day='.($appointment?->starts_at?->timezone('America/Denver')->toDateString() ?? 'none').PHP_EOL;
echo 'appointment_unassigned='.(($appointment && ! $appointment->workstation_id && ! $appointment->service_truck_id) ? '1' : '0').PHP_EOL;
$ro = App\Ark\Operations\RepairOrders\RepairOrder::query()->orderBy('id')->first();
echo 'ro_id='.($ro?->id ?? 'none').PHP_EOL;
echo 'ro_number='.($ro?->repair_order_id ?? 'none').PHP_EOL;
