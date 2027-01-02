<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('select id, type, description, quantity, unit_price_cents, pricing_mode, is_overridden, matrix_applied, matrix_suggested_price_cents, labor_rate_cents, policy_resolved_labor_rate_cents, labor_rate_override_reason from repair_order_lines where repair_order_id = 1 order by id') as $row) {
    echo json_encode($row).PHP_EOL;
}
