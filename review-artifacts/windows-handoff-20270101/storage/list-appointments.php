<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, starts_at, concern, workstation_id, service_truck_id, status from appointments order by id') as $row) {
    echo $row['id'].' '.$row['starts_at'].' '.$row['concern'].' ws='.$row['workstation_id'].' truck='.$row['service_truck_id'].' '.$row['status'].PHP_EOL;
}
