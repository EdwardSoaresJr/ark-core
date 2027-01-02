<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$cols = $pdo->query('pragma table_info(repair_order_concerns)')->fetchAll(PDO::FETCH_ASSOC);
echo 'concern_cols='.implode(',', array_column($cols, 'name')).PHP_EOL;
foreach ($pdo->query('select * from repair_order_concerns where repair_order_id = 1 order by id') as $row) {
    $keep = [];
    foreach ($row as $k => $v) {
        if (!is_int($k)) {
            $keep[$k] = $v;
        }
    }
    echo json_encode($keep).PHP_EOL;
}
$tables = $pdo->query("select name from sqlite_master where type='table' and name like '%assign%' or name like '%technician%'")->fetchAll(PDO::FETCH_COLUMN);
echo 'tables='.implode(',', $tables).PHP_EOL;
