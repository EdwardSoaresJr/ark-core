<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$path = $app['view']->getFinder()->find('operations.today.index');
echo "found={$path}\n";
echo 'file_has_bay='.(str_contains(file_get_contents($path), 'Bay schedule') ? 'yes' : 'no')."\n";
$app['blade.compiler']->compile($path);
$compiled = $app['blade.compiler']->getCompiledPath($path);
echo "compiled={$compiled}\n";
$out = file_get_contents($compiled);
echo 'compiled_has_bay='.(str_contains($out, 'Bay schedule') ? 'yes' : 'no')."\n";
echo 'compiled_has_service_h2='.(str_contains($out, 'Service Schedule</h2>') ? 'yes' : 'no')."\n";
$home = $app['view']->getFinder()->find('operations.home');
echo "home={$home}\n";
echo 'home_has_summary='.(str_contains(file_get_contents($home), 'Shop summary') ? 'yes' : 'no')."\n";
