<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$cols = $pdo->query('pragma table_info(repair_order_lines)')->fetchAll(PDO::FETCH_ASSOC);
echo 'line cols: '.implode(', ', array_column($cols, 'name')).PHP_EOL;
foreach ($pdo->query('select * from repair_order_lines where repair_order_id = 1') as $row) {
    echo json_encode($row).PHP_EOL;
}
$cols = $pdo->query('pragma table_info(repair_orders)')->fetchAll(PDO::FETCH_ASSOC);
echo 'ro cols: '.implode(', ', array_column($cols, 'name')).PHP_EOL;
$ro = $pdo->query('select * from repair_orders where id = 1')->fetch(PDO::FETCH_ASSOC);
echo json_encode($ro).PHP_EOL;
