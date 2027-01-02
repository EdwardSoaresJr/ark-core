<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$cols = $pdo->query('pragma table_info(inspection_items)')->fetchAll(PDO::FETCH_ASSOC);
echo 'cols: '.implode(',', array_column($cols, 'name')).PHP_EOL;
echo 'inspections:'.PHP_EOL;
foreach ($pdo->query('select id, repair_order_id from inspections order by id') as $row) {
    echo $row['id'].' ro'.$row['repair_order_id'].PHP_EOL;
}
echo 'items:'.PHP_EOL;
foreach ($pdo->query('select * from inspection_items order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
