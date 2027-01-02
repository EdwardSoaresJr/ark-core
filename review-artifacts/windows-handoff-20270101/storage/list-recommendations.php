<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, originating_repair_order_id, title, originating_inspection_item_id, lifecycle from recommendations order by id') as $row) {
    echo $row['id'].' ro'.$row['originating_repair_order_id'].' item'.($row['originating_inspection_item_id'] ?? 'none').' '.$row['lifecycle'].' '.$row['title'].PHP_EOL;
}
