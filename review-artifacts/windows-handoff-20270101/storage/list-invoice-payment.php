<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$tables = $pdo->query("select name from sqlite_master where type = 'table' and (name like '%invoice%' or name like '%payment%') order by name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $count = $pdo->query('select count(*) from '.$table)->fetchColumn();
    echo $table.' '.$count.PHP_EOL;
}
if ($tables === []) {
    echo "no invoice or payment tables\n";
}
