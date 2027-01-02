<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, repair_order_id, summary, customer_states from repair_order_concerns order by id') as $row) {
    echo $row['id'].' ro'.$row['repair_order_id'].' '.$row['summary'].' | '.$row['customer_states'].PHP_EOL;
}
