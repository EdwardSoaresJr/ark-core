<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, notes, repair_order_id, assigned_user_id, completed_at, snoozed_until from advisor_tasks order by id') as $row) {
    echo 'task '.$row['id'].' '.$row['notes'].' ro='.($row['repair_order_id'] ?? '').' assigned='.($row['assigned_user_id'] ?? '').' completed='.($row['completed_at'] ?? '').' snoozed='.($row['snoozed_until'] ?? '').PHP_EOL;
}
