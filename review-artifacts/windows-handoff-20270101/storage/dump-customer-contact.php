<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
$row = $pdo->query("select c.id, c.first_name, c.last_name, case when c.phone is null or c.phone = '' then 'no-phone' else 'has-phone' end as phone_state, case when c.email is null or c.email = '' then 'no-email' else 'has-email' end as email_state from customers c join repair_orders r on r.customer_id = c.id where r.id = 1")->fetch(PDO::FETCH_ASSOC);
echo json_encode($row), PHP_EOL;
$lines = $pdo->query('select count(*) from repair_order_lines where repair_order_id = 1')->fetchColumn();
echo 'lines: '.$lines.PHP_EOL;
