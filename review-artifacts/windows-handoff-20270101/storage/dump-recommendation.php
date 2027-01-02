<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$row = $pdo->query('select id, title, customer_description, advisor_note, urgency, originating_inspection_item_id from recommendations where id = 1')->fetch(PDO::FETCH_ASSOC);
echo json_encode($row, JSON_PRETTY_PRINT), PHP_EOL;
$ro = $pdo->query('select id, repair_order_id, mileage_in, service_advisor_user_id from repair_orders where id = 1')->fetch(PDO::FETCH_ASSOC);
echo json_encode($ro, JSON_PRETTY_PRINT), PHP_EOL;
