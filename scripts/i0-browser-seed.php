<?php

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\WorkTemplates\WorkTemplate;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

require __DIR__."/../vendor/autoload.php";
$app = require __DIR__."/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$user = User::query()->where("email", "i0-advisor@example.test")->first();
if (! $user) {
    $user = User::factory()->create([
        "email" => "i0-advisor@example.test",
        "name" => "I0 Advisor",
        "password" => Hash::make("password"),
    ]);
}
if (! $user->hasRole(ArkRole::Advisor->value)) {
    $user->assignRole(ArkRole::Advisor->value);
}
ShopSettings::current();

$t = WorkTemplate::query()->where("title", "I0 Brake Job Browser")->first();
if (! $t) {
    $t = WorkTemplate::query()->create(["title" => "I0 Brake Job Browser", "position" => 1]);
    $t->lines()->create(["type" => RepairOrderLineType::Labor, "description" => "Replace front brake pads and rotors", "quantity" => "1.00", "position" => 1]);
    $t->lines()->create(["type" => RepairOrderLineType::Labor, "description" => "Machine rotors", "quantity" => "0.50", "position" => 2]);
    $t->lines()->create(["type" => RepairOrderLineType::Part, "description" => "Front brake pads", "quantity" => "1.00", "part_cost_cents" => null, "unit_price_cents" => null, "position" => 3]);
}

$customer = Customer::query()->firstOrCreate(
    ["email" => "i0-browser-customer@example.test"],
    ["first_name" => "I0", "last_name" => "Browser", "phone" => "5551002000"]
);
$vehicle = Vehicle::query()->firstOrCreate(
    ["customer_id" => $customer->id, "year" => 2017, "make" => "Toyota", "model" => "Tacoma"],
    ["engine" => "3.5L", "engine_display" => "3.5L", "displacement_liters" => 3.5, "drivetrain" => "4wd", "drive" => "4WD/4-Wheel Drive/4x4"]
);
$ro = RepairOrder::query()
    ->where("concern_summary", "I0 browser acceptance")
    ->where("status", RepairOrderStatus::Estimate->value)
    ->first();
if (! $ro) {
    $ro = RepairOrder::query()->create([
        "customer_id" => $customer->id,
        "vehicle_id" => $vehicle->id,
        "status" => RepairOrderStatus::Estimate,
        "concern_summary" => "I0 browser acceptance",
    ]);
}

echo "user={$user->id} template={$t->id} ro={$ro->id}\n";
