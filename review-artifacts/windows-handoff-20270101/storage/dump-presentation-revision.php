<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
foreach ($pdo->query('pragma table_info(estimate_presentation_revisions)') as $row) {
    echo $row['name'].PHP_EOL;
}
echo "---\n";
foreach ($pdo->query('select * from estimate_presentation_revisions') as $row) {
    $keep = [];
    foreach ($row as $key => $value) {
        if (! is_int($key)) {
            $keep[$key] = $value;
        }
    }
    echo json_encode($keep).PHP_EOL;
}
