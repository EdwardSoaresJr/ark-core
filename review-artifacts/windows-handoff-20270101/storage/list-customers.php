<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, first_name, last_name, phone, email from customers order by id') as $row) {
    echo $row['id'].' '.$row['first_name'].' '.$row['last_name'].' phone='.($row['phone'] ?: 'none').' email='.($row['email'] ?: 'none').PHP_EOL;
}
echo "vehicles:\n";
foreach ($pdo->query('select id, customer_id, year, make, model, vin, plate, color from vehicles order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "repair orders:\n";
foreach ($pdo->query('select id, repair_order_id, customer_id, vehicle_id, status, mileage_in from repair_orders order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
