<?php

$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (['communication_devices', 'communication_device_models', 'workstations', 'telephony_extensions', 'telephony_endpoints'] as $table) {
    $count = $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    echo json_encode(['table' => $table, 'count' => (int) $count], JSON_PRETTY_PRINT), PHP_EOL;
}

$devices = $pdo->query('SELECT id, name, workstation_id FROM communication_devices')->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(['devices' => $devices], JSON_PRETTY_PRINT), PHP_EOL;

$stations = $pdo->query('SELECT id, name, accepts_scheduled_work FROM workstations')->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(['workstations' => $stations], JSON_PRETTY_PRINT), PHP_EOL;
