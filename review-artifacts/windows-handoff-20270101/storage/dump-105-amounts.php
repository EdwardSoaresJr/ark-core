<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "lines:\n";
foreach ($pdo->query('select id, repair_order_concern_id, type, description, quantity, unit_price_cents, subtotal_cents from repair_order_lines where repair_order_id = 1 order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "ro:\n";
foreach ($pdo->query('select * from repair_orders where id = 1') as $row) {
    $keep = [];
    foreach ($row as $k => $v) {
        if (! is_int($k) && (str_contains($k, 'fee') || str_contains($k, 'tax') || str_contains($k, 'shop') || str_contains($k, 'labor') || str_contains($k, 'status') || $k === 'id')) {
            $keep[$k] = $v;
        }
    }
    echo json_encode($keep).PHP_EOL;
}
echo "settings:\n";
$tables = $pdo->query("select name from sqlite_master where type='table' and (name like '%setting%' or name like '%fee%' or name like '%shop%')")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.PHP_EOL;
}
