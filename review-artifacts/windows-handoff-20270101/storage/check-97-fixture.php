<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo 'observed_state:'.PHP_EOL;
foreach ($pdo->query('select observed_state, count(*) c from inspection_items group by observed_state') as $row) {
    echo $row['observed_state'].' '.$row['c'].PHP_EOL;
}
$tables = $pdo->query("select name from sqlite_master where type = 'table' and name like '%recommend%' order by name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.' '.$pdo->query('select count(*) from '.$table)->fetchColumn().PHP_EOL;
}
