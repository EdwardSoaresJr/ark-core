<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query("select id, first_name, last_name from customers order by id limit 8") as $row) {
    echo 'customer '.$row['id'].' '.$row['first_name'].' '.$row['last_name'].PHP_EOL;
}
foreach ($pdo->query('select id, year, make, model from vehicles order by id limit 8') as $row) {
    echo 'vehicle '.$row['id'].' '.$row['year'].' '.$row['make'].' '.$row['model'].PHP_EOL;
}
