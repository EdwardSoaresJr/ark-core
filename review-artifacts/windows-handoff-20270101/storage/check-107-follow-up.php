<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, title, lifecycle, follow_up_at from recommendations order by id') as $row) {
    echo $row['id'].' '.$row['lifecycle'].' follow_up='.($row['follow_up_at'] ?? 'none').' '.$row['title'].PHP_EOL;
}
foreach ($pdo->query('select id, summary, disposition, production_status from repair_order_concerns where repair_order_id = 1 order by id') as $row) {
    echo 'concern '.$row['id'].' '.$row['disposition'].' '.$row['production_status'].' '.$row['summary'].PHP_EOL;
}
