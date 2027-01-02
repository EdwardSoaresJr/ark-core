<?php
$pdo = new PDO('sqlite:C:/Users/edwar/AppData/Local/Temp/ark-core-refine.sqlite');
echo 'templates '.$pdo->query('select count(*) from work_templates')->fetchColumn().PHP_EOL;
