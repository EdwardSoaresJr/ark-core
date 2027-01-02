<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, summary, disposition, production_status from repair_order_concerns where repair_order_id = 1 order by id') as $row) {
    echo $row['id'].' '.$row['summary'].' '.$row['disposition'].' prod='.$row['production_status'].PHP_EOL;
}
$tables = $pdo->query("select name from sqlite_master where type = 'table' and (name like '%invoice%' or name like '%payment%' or name like '%receipt%') order by name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.' '.$pdo->query('select count(*) from '.$table)->fetchColumn().PHP_EOL;
}
