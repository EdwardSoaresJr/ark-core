<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "recommendation:\n";
foreach ($pdo->query('select id, title, lifecycle from recommendations') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "events:\n";
$tables = $pdo->query("select name from sqlite_master where type='table' and name like '%recommend%'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.PHP_EOL;
    foreach ($pdo->query('select * from '.$table) as $row) {
        echo json_encode($row).PHP_EOL;
    }
}
echo "concern 2:\n";
foreach ($pdo->query('select id, summary, disposition from repair_order_concerns where id = 2') as $row) {
    echo json_encode($row).PHP_EOL;
}
