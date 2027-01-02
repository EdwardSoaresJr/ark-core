<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "ro1 presentation:\n";
foreach ($pdo->query('select id, repair_order_id, status, current_presentation_revision_id from repair_orders where id = 1') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "revisions:\n";
foreach ($pdo->query('select id, repair_order_id, revision_number from estimate_presentation_revisions') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "tokens:\n";
foreach ($pdo->query('select id, repair_order_id, revoked_at, last_viewed_at from estimate_access_tokens') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "approval events:\n";
foreach ($pdo->query('select id, repair_order_id, approval_type from approval_events') as $row) {
    echo json_encode($row).PHP_EOL;
}
