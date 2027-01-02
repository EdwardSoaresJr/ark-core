<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, description, quantity, unit_price_cents, pricing_mode, labor_category_key from repair_order_lines where repair_order_id = 1 order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
