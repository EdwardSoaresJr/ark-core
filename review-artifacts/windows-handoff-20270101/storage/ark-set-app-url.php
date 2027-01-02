<?php

$path = dirname(__DIR__).DIRECTORY_SEPARATOR.'.env';
$contents = file_get_contents($path);
$target = $argv[1] ?? '';
if ($target === '') {
    fwrite(STDERR, "APP_URL target required\n");
    exit(1);
}
$contents = preg_replace('/^APP_URL=.*/m', 'APP_URL='.$target, $contents);
file_put_contents($path, $contents);
echo "APP_URL updated\n";
