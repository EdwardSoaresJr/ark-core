<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, first_name, last_name, name from customers where id = 3') as $row) {
    echo json_encode($row).PHP_EOL;
}
