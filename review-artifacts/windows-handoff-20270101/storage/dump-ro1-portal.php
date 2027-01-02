<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "line columns:\n";
foreach ($pdo->query('pragma table_info(repair_order_lines)') as $row) {
    echo $row['name'].PHP_EOL;
}
echo "lines ro1:\n";
foreach ($pdo->query('select * from repair_order_lines where repair_order_id = 1') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "rec columns:\n";
foreach ($pdo->query('pragma table_info(recommendations)') as $row) {
    echo $row['name'].PHP_EOL;
}
echo "recs:\n";
foreach ($pdo->query('select * from recommendations') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "links:\n";
foreach ($pdo->query('select * from recommendation_estimate_links') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "portal accesses:\n";
foreach ($pdo->query('select * from repair_order_portal_accesses') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "concerns ro1:\n";
foreach ($pdo->query('select id, summary, disposition, customer_states from repair_order_concerns where repair_order_id = 1') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "documents:\n";
foreach ($pdo->query("select name from sqlite_master where type='table' and name like '%document%' or name like '%presentation%' or name like '%estimate%'") as $row) {
    echo $row['name'].PHP_EOL;
}
