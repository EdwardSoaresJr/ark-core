<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "tables:\n";
foreach ($pdo->query("select name from sqlite_master where type='table' order by name") as $row) {
    if (str_contains($row['name'], 'concern') || str_contains($row['name'], 'line') || str_contains($row['name'], 'recommend') || str_contains($row['name'], 'repair')) {
        echo $row['name'].PHP_EOL;
    }
}
echo "concerns ro2:\n";
foreach ($pdo->query('select * from repair_order_concerns where repair_order_id = 2') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "lines ro2:\n";
foreach ($pdo->query("select name from sqlite_master where type='table' and name like '%line%'") as $t) {
    echo 'table '.$t['name'].PHP_EOL;
}
