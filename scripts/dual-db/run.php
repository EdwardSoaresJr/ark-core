<?php

declare(strict_types=1);

/**
 * Repeatable paired Core regression on dedicated local MySQL and PostgreSQL servers.
 * Creates uniquely named databases and removes only those databases afterwards.
 */

$root = dirname(__DIR__, 2);
$options = getopt('', ['keep', 'output:', 'help']);
if (isset($options['help'])) {
    echo "Usage: php scripts/dual-db/run.php [--keep] [--output=directory]\n";
    echo "Set ARK_DUAL_MYSQL_PORT, ARK_DUAL_MYSQL_USER, ARK_DUAL_MYSQL_PASSWORD and the corresponding ARK_DUAL_PGSQL_* variables.\n";
    exit(0);
}

$servers = [];
foreach (['mysql' => '3306', 'pgsql' => '5432'] as $driver => $port) {
    $p = 'ARK_DUAL_'.strtoupper($driver).'_';
    $host = getenv($p.'HOST') ?: '127.0.0.1';
    if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
        fwrite(STDERR, "Only dedicated local database servers are allowed.\n");
        exit(2);
    }
    $user = getenv($p.'USER');
    if ($user === false || $user === '') {
        fwrite(STDERR, "Missing {$p}USER.\n");
        exit(2);
    }
    $servers[$driver] = [
        'host' => $host,
        'port' => getenv($p.'PORT') ?: $port,
        'user' => $user,
        'password' => getenv($p.'PASSWORD') ?: '',
    ];
}

$id = bin2hex(random_bytes(4));
$output = isset($options['output']) ? (string) $options['output'] : sys_get_temp_dir().'/ark-dual-'.$id;
if (file_exists($output) && (! is_dir($output) || count(array_diff(scandir($output), ['.', '..'])) > 0)) {
    fwrite(STDERR, "Output directory must be new or empty.\n");
    exit(2);
}
if (! is_dir($output) && ! mkdir($output, 0700, true)) {
    fwrite(STDERR, "Cannot create output directory.\n");
    exit(2);
}
$output = realpath($output);
$key = 'base64:'.base64_encode(random_bytes(32));
$created = [];
$admins = [];
$summary = ['runs' => [], 'errors' => []];

function dualAdmin(string $driver, array $s): PDO
{
    $dsn = $driver === 'mysql'
        ? "mysql:host={$s['host']};port={$s['port']};charset=utf8mb4"
        : "pgsql:host={$s['host']};port={$s['port']};dbname=postgres";

    return new PDO($dsn, $s['user'], $s['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

function dualQuote(string $driver, string $name): string
{
    if (! preg_match('/\Aark_dual_[a-f0-9]{8}_[a-z]+\z/', $name)) {
        throw new RuntimeException('Unexpected test database name.');
    }

    return $driver === 'mysql' ? '`'.$name.'`' : '"'.$name.'"';
}

function dualCreate(string $driver, string $suffix) : string
{
    global $servers, $admins, $created, $id;
    $admins[$driver] ??= dualAdmin($driver, $servers[$driver]);
    $name = 'ark_dual_'.$id.'_'.$suffix;
    $sql = 'CREATE DATABASE '.dualQuote($driver, $name);
    if ($driver === 'mysql') {
        $sql .= ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
    } else {
        $sql .= " ENCODING 'UTF8' TEMPLATE template0";
    }
    $admins[$driver]->exec($sql);
    $created[] = [$driver, $name];

    return $name;
}

function dualRun(array $args, array $env, string $label): string
{
    global $root, $output;
    $start = hrtime(true);
    $log = $output.'/'.$label.'.log';
    $p = proc_open(array_merge([PHP_BINARY, '-d', 'memory_limit=1G'], $args), [
        0 => ['pipe', 'r'],
        1 => ['file', $log, 'w'],
        2 => ['file', $log.'.err', 'w'],
    ], $pipes, $root, $env);
    if (! is_resource($p)) {
        throw new RuntimeException("Cannot start {$label}.");
    }
    fclose($pipes[0]);
    $code = proc_close($p);
    $text = (string) file_get_contents($log).(string) file_get_contents($log.'.err');
    file_put_contents($log, $text);
    unlink($log.'.err');
    $seconds = round((hrtime(true) - $start) / 1e9, 3);
    echo ($code === 0 ? 'PASS ' : 'FAIL ').$label." ({$seconds}s)\n";
    if ($code !== 0) {
        throw new RuntimeException("{$label} failed with exit code {$code}. See {$log}\n".substr($text, -3000));
    }

    return $text;
}

function dualEnv(string $driver, string $database): array
{
    global $servers, $key, $output;
    $env = getenv();
    foreach (array_keys($env) as $k) {
        if (preg_match('/^(DB_|ARK_TRANSFER_|TENANT_|APP_|CACHE_|QUEUE_|SESSION_|MAIL_|REDIS_|CENTRAL_)/', $k)) {
            unset($env[$k]);
        }
    }
    $s = $servers[$driver];

    return array_merge($env, [
        'APP_ENV' => 'testing',
        'APP_KEY' => $key,
        'APP_URL' => 'http://localhost',
        'DB_CONNECTION' => $driver,
        'DB_HOST' => $s['host'],
        'DB_PORT' => $s['port'],
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $s['user'],
        'DB_PASSWORD' => $s['password'],
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array',
        'MAIL_MAILER' => 'array',
        'BROADCAST_CONNECTION' => 'log',
        'FILESYSTEM_DISK' => 'local',
        'LOG_CHANNEL' => 'stderr',
        'LOG_LEVEL' => 'critical',
    ]);
}

function dualTransferEnv(array $env, array $roles): array
{
    global $servers, $key;
    foreach ($roles as $role => [$driver, $database]) {
        $s = $servers[$driver];
        $p = 'ARK_TRANSFER_'.strtoupper($role).'_';
        $env[$p.'HOST'] = $s['host'];
        $env[$p.'PORT'] = $s['port'];
        $env[$p.'DATABASE'] = $database;
        $env[$p.'USERNAME'] = $s['user'];
        $env[$p.'PASSWORD'] = $s['password'];
    }
    $env['ARK_TRANSFER_APP_KEY'] = $key;

    return $env;
}

try {
    if (file_exists($root.'/.env') || file_exists($root.'/.env.testing') || file_exists($root.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Use a Core checkout without environment files or cached configuration.');
    }
    $dbs = [];
    $reports = [];
    foreach (['mysql', 'pgsql'] as $driver) {
        $dbs[$driver] = dualCreate($driver, $driver);
        $env = dualEnv($driver, $dbs[$driver]);
        $start = hrtime(true);
        dualRun(['artisan', 'migrate', '--force', '--no-interaction'], $env, $driver.'-migrate');
        $summary['runs'][$driver]['migration_seconds'] = round((hrtime(true) - $start) / 1e9, 3);
        $repeat = dualRun(['artisan', 'migrate', '--force', '--no-interaction'], $env, $driver.'-migrate-repeat');
        if (! str_contains($repeat, 'Nothing to migrate')) {
            throw new RuntimeException("{$driver}: repeated migration did not report an unchanged schema.");
        }
        $path = $output.'/'.$driver.'-business.json';
        try {
            dualRun([$root.'/scripts/dual-db/business.php', $path], $env, $driver.'-business');
        } catch (Throwable $e) {
            $summary['errors'][] = $e->getMessage();
        }
        if (is_file($path)) {
            $reports[$driver] = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            $summary['runs'][$driver]['version'] = $reports[$driver]['version'];
            $summary['runs'][$driver]['performance'] = $reports[$driver]['performance'];
            $summary['runs'][$driver]['checks'] = array_keys($reports[$driver]['results']);
        }
    }

    if (isset($reports['mysql'], $reports['pgsql'])) {
        $a = $reports['mysql']['results'];
        $b = $reports['pgsql']['results'];
        $differences = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $section) {
            if (($a[$section] ?? null) === ($b[$section] ?? null)) {
                continue;
            }
            if ($section === 'search_filter_sort' && isset($a[$section], $b[$section])) {
                $left = $a[$section];
                $right = $b[$section];
                $summary['sorting'] = [
                    'mysql' => $left['sorted_default'] ?? null,
                    'pgsql' => $right['sorted_default'] ?? null,
                ];
                unset($left['sorted_default'], $right['sorted_default']);
                if ($left === $right) {
                    continue;
                }
            }
            $differences[] = $section;
        }
        $summary['differences'] = $differences;
        if ($differences !== []) {
            $summary['errors'][] = 'Business results differ: '.implode(', ', $differences);
        } else {
            echo "PASS paired business results\n";
        }
    } else {
        $summary['errors'][] = 'Missing business report for one or both engines.';
    }

    if ($summary['errors'] === []) {
        $target = dualCreate('pgsql', 'transfer');
        $restore = dualCreate('pgsql', 'restore');
        $targetEnv = dualEnv('pgsql', $target);
        dualRun(['artisan', 'migrate', '--force', '--no-interaction'], $targetEnv, 'transfer-target-migrate');
        $env = dualTransferEnv($targetEnv, [
            'source' => ['mysql', $dbs['mysql']],
            'target' => ['pgsql', $target],
            'restore' => ['pgsql', $restore],
        ]);
        $tool = $root.'/scripts/dual-db/transfer.php';
        $export = $output.'/export';
        $baseline = $output.'/baseline.txt';
        $backup = $output.'/backup.dump';
        dualRun([$tool, 'export', '--synthetic', '--path='.$export], $env, 'transfer-export');
        dualRun([$tool, 'baseline', '--synthetic', '--path='.$baseline], $env, 'transfer-baseline');
        $summary['transfer'] = json_decode(dualRun([
            $tool, 'import', '--synthetic', '--path='.$export, '--fresh-baseline='.$baseline,
            '--report='.$output.'/transfer-report.json',
        ], $env, 'transfer-import'), true);
        $summary['backup'] = json_decode(dualRun([$tool, 'backup', '--synthetic', '--path='.$backup], $env, 'backup'), true);
        $summary['restore'] = json_decode(dualRun([$tool, 'restore', '--synthetic', '--path='.$backup], $env, 'restore'), true);
    }
} catch (Throwable $e) {
    $summary['errors'][] = $e->getMessage();
} finally {
    if (! isset($options['keep'])) {
        foreach (array_reverse($created) as [$driver, $name]) {
            try {
                $admins[$driver]->exec('DROP DATABASE '.dualQuote($driver, $name));
            } catch (Throwable $e) {
                $summary['errors'][] = "Could not remove test database {$name}: ".$e->getMessage();
            }
        }
    } else {
        $summary['retained_databases'] = $created;
    }
    file_put_contents($output.'/summary.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
}

foreach ($summary['errors'] as $error) {
    fwrite(STDERR, $error."\n");
}
echo "Results: {$output}\n";
exit($summary['errors'] === [] ? 0 : 1);
