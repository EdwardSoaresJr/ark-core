<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select observed_state as v, count(*) c from inspection_items group by observed_state') as $row) {
    echo ($row['v'] === null || $row['v'] === '' ? '(empty)' : $row['v']).' '.$row['c'].PHP_EOL;
}
