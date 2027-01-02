<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo 'ro1 status='.$pdo->query('select status from repair_orders where id=1')->fetchColumn().PHP_EOL;
$cols = $pdo->query('pragma table_info(inspection_items)')->fetchAll(PDO::FETCH_ASSOC);
echo 'inspection_items cols: '.implode(',', array_column($cols, 'name')).PHP_EOL;
$names = array_column($cols, 'name');
$field = in_array('condition', $names, true) ? 'condition' : (in_array('result', $names, true) ? 'result' : (in_array('item_status', $names, true) ? 'item_status' : null));
if ($field) {
    echo 'inspection '.$field.':'.PHP_EOL;
    foreach ($pdo->query('select '.$field.' as v, count(*) c from inspection_items group by '.$field) as $row) {
        echo ($row['v'] === null || $row['v'] === '' ? '(empty)' : $row['v']).' '.$row['c'].PHP_EOL;
    }
} else {
    echo 'inspection_items count='.$pdo->query('select count(*) from inspection_items')->fetchColumn().PHP_EOL;
}
