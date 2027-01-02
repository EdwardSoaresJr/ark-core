<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$row = $pdo->query('select id, customer_id, vehicle_id, starts_at, ends_at, concern, workstation_id, technician_user_id, service_location_type from appointments where id = 1')->fetch(PDO::FETCH_ASSOC);
print_r($row);
if ($row && $row['vehicle_id']) {
    $vehicle = $pdo->query('select id, year, make, model from vehicles where id = '.(int) $row['vehicle_id'])->fetch(PDO::FETCH_ASSOC);
    print_r($vehicle);
}
