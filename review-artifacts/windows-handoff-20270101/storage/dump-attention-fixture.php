<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, year, make, model, vin from vehicles order by id') as $row) {
    echo 'vehicle '.$row['id'].' '.$row['year'].' '.$row['make'].' '.$row['model'].' vin='.($row['vin'] ?? '').PHP_EOL;
}
foreach ($pdo->query('select id, repair_order_id, status, mileage_in, vehicle_id from repair_orders order by id') as $row) {
    echo 'ro '.$row['id'].' #'.$row['repair_order_id'].' '.$row['status'].' mileage='.($row['mileage_in'] ?? '').' vehicle='.$row['vehicle_id'].PHP_EOL;
}
foreach ($pdo->query('select id, notes, repair_order_id, assigned_user_id from advisor_tasks order by id') as $row) {
    echo 'task '.$row['id'].' '.$row['notes'].' ro='.$row['repair_order_id'].' assigned='.$row['assigned_user_id'].PHP_EOL;
}
foreach ($pdo->query('select id, repair_order_id, concern_id, description, status from repair_order_lines order by id limit 20') as $row) {
    echo 'line '.$row['id'].' ro='.$row['repair_order_id'].' concern='.$row['concern_id'].' '.$row['description'].' '.$row['status'].PHP_EOL;
}
