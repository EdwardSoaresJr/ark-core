<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$tables = $pdo->query("select name from sqlite_master where type = 'table' and (name like '%approval%' or name like '%authorization%' or name like '%communication%') order by name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.' '.$pdo->query('select count(*) from '.$table)->fetchColumn().PHP_EOL;
}
foreach ($pdo->query('select id, summary, disposition, customer_states from repair_order_concerns where repair_order_id = 1 order by id') as $row) {
    echo 'concern '.$row['id'].' '.$row['disposition'].' '.$row['summary'].' '.$row['customer_states'].PHP_EOL;
}
