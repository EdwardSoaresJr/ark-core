<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$deleted = $pdo->exec('delete from repair_order_worksheet_sessions');
echo 'pruned '.$deleted.PHP_EOL;
