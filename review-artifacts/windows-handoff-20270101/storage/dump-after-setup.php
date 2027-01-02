<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo "concerns:\n";
foreach ($pdo->query('select id, repair_order_id, summary, disposition from repair_order_concerns') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "links:\n";
foreach ($pdo->query('select * from recommendation_estimate_links') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "lines:\n";
foreach ($pdo->query('select id, repair_order_id, repair_order_concern_id, description, total_cents from repair_order_lines') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "ro1:\n";
foreach ($pdo->query('select id, status, current_presentation_revision_id from repair_orders where id = 1') as $row) {
    echo json_encode($row).PHP_EOL;
}
echo "revisions:\n";
foreach ($pdo->query('select id, repair_order_id from estimate_presentation_revisions') as $row) {
    echo json_encode($row).PHP_EOL;
}
