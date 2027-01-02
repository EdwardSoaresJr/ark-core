<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, kind, service_location_type, service_address, service_truck_id, workstation_id, repair_order_id, status from appointments') as $row) {
    echo json_encode($row).PHP_EOL;
}
$customer = $pdo->query('select id, first_name, last_name from customers where id = 3')->fetch(PDO::FETCH_ASSOC);
$vehicle = $pdo->query('select id, year, make, model, customer_id from vehicles where id = 3')->fetch(PDO::FETCH_ASSOC);
echo 'customer '.json_encode($customer).PHP_EOL;
echo 'vehicle '.json_encode($vehicle).PHP_EOL;
