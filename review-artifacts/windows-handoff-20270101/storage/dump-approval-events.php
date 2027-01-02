<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$tables = $pdo->query("select name from sqlite_master where type='table' and (name like '%approv%' or name like '%portal%')")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    echo $table.PHP_EOL;
    foreach ($pdo->query('select * from '.$table.' limit 20') as $row) {
        $keep = [];
        foreach ($row as $k => $v) {
            if (! is_int($k)) {
                $keep[$k] = $v;
            }
        }
        echo json_encode($keep).PHP_EOL;
    }
}
