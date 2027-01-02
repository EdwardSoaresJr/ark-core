<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$ro = $pdo->query('select * from repair_orders where repair_order_id = 1')->fetch(PDO::FETCH_ASSOC);
echo "RO columns:\n";
foreach ($ro as $key => $value) {
    if ($value !== null && $value !== '') {
        echo $key.'='.$value.PHP_EOL;
    }
}
echo "\nAppointments:\n";
foreach ($pdo->query('select id, customer_id, vehicle_id, repair_order_id, service_location_type, service_truck_id, workstation_id, status from appointments') as $row) {
    print_r($row);
}
echo "\nAppointment columns:\n";
$cols = $pdo->query('pragma table_info(appointments)')->fetchAll(PDO::FETCH_ASSOC);
foreach ($cols as $col) {
    echo $col['name'].PHP_EOL;
}
