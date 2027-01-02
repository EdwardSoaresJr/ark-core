<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$cols = $pdo->query('pragma table_info(appointments)')->fetchAll(PDO::FETCH_ASSOC);
echo 'appt cols: '.implode(', ', array_column($cols, 'name')).PHP_EOL;
foreach ($pdo->query('select id, repair_order_id, workstation_id, status, starts_at, concern from appointments order by id') as $row) {
    echo 'appt '.$row['id'].' ro='.$row['repair_order_id'].' ws='.$row['workstation_id'].' '.$row['status'].' '.$row['starts_at'].' '.$row['concern'].PHP_EOL;
}
foreach ($pdo->query('select id, name, accepts_scheduled_work from workstations order by id') as $row) {
    echo 'ws '.$row['id'].' '.$row['name'].' scheduled='.$row['accepts_scheduled_work'].PHP_EOL;
}
try {
    foreach ($pdo->query('select id, repair_order_id, due_at, status from operational_commitments order by id') as $row) {
        echo 'commit '.$row['id'].' ro='.$row['repair_order_id'].' '.$row['due_at'].' '.$row['status'].PHP_EOL;
    }
} catch (Throwable $e) {
    echo 'commitments: '.$e->getMessage().PHP_EOL;
}
