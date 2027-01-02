<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, repair_order_id, status from repair_orders order by id') as $row) {
    echo $row['id'].' #'.$row['repair_order_id'].' '.$row['status'].PHP_EOL;
}
foreach ($pdo->query('select id, repair_order_id, summary, disposition from repair_order_concerns order by id') as $row) {
    echo 'concern '.$row['id'].' ro'.$row['repair_order_id'].' '.$row['disposition'].' '.$row['summary'].PHP_EOL;
}
