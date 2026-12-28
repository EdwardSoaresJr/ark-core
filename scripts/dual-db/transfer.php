<?php

declare(strict_types=1);

/**
 * Synthetic, local-only MySQL -> PostgreSQL transfer and PostgreSQL backup rehearsal.
 * See docs/engineering/POSTGRESQL_DATA_TRANSFER.md.
 */

function fail(string $message): never
{
    throw new RuntimeException($message);
}

function q(string $name, string $driver): string
{
    if (! preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
        fail('Unsupported identifier: '.$name);
    }

    return $driver === 'mysql' ? '`'.$name.'`' : '"'.$name.'"';
}

function settings(string $role, string $driver): array
{
    $p = 'ARK_TRANSFER_'.strtoupper($role).'_';
    $get = static fn (string $k, ?string $default = null): string => (string) (getenv($p.$k) !== false ? getenv($p.$k) : $default);
    $c = [
        'driver' => $driver,
        'host' => $get('HOST', '127.0.0.1'),
        'port' => $get('PORT', $driver === 'mysql' ? '3306' : '5432'),
        'database' => $get('DATABASE'),
        'username' => $get('USERNAME'),
        'password' => $get('PASSWORD'),
    ];
    $local = in_array($c['host'], ['127.0.0.1', 'localhost', '::1'], true)
        || preg_match('~\A/tmp/ark-(?:pg|dual)\.[A-Za-z0-9]+\z~', $c['host']);
    if (! $local) {
        fail("{$role}: only isolated local database servers are allowed.");
    }
    if (! preg_match('/\Aark_[a-z0-9_]{1,58}\z/', $c['database'])) {
        fail("{$role}: database name must be a disposable ark_ database.");
    }
    if (! ctype_digit($c['port']) || (int) $c['port'] < 1 || (int) $c['port'] > 65535) {
        fail("{$role}: invalid port.");
    }
    if ($c['username'] === '') {
        fail("{$role}: username is required.");
    }

    return $c;
}

function connect(array $c): PDO
{
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    if ($c['driver'] === 'mysql') {
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4";
        $opts[PDO::ATTR_EMULATE_PREPARES] = false;
        $opts[PDO::ATTR_STRINGIFY_FETCHES] = false;
    } else {
        $dsn = "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']}";
    }
    $db = new PDO($dsn, $c['username'], $c['password'], $opts);
    if ($c['driver'] === 'mysql') {
        $db->exec("SET time_zone = '+00:00'");
        $actual = $db->query('SELECT DATABASE()')->fetchColumn();
    } else {
        $db->exec("SET TIME ZONE 'UTC'");
        $db->exec('SET search_path TO public');
        $actual = $db->query('SELECT current_database()')->fetchColumn();
    }
    if ($actual !== $c['database']) {
        fail('Connected database does not match the requested database.');
    }

    return $db;
}

function schema(PDO $db): array
{
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $rows = $db->query("SELECT c.TABLE_NAME AS t, c.COLUMN_NAME AS c, c.DATA_TYPE AS d, c.COLUMN_KEY AS k, c.EXTRA AS e, c.NUMERIC_SCALE AS s
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=c.TABLE_SCHEMA AND t.TABLE_NAME=c.TABLE_NAME
            WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE'
            ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION")->fetchAll();
    } else {
        $rows = $db->query("SELECT c.table_name AS t, c.column_name AS c, c.data_type AS d,
            CASE WHEN EXISTS (SELECT 1 FROM pg_index i JOIN pg_attribute a ON a.attrelid=i.indrelid AND a.attnum=ANY(i.indkey)
                WHERE i.indrelid=to_regclass(format('%I.%I',c.table_schema,c.table_name)) AND i.indisprimary AND a.attname=c.column_name)
                THEN 'PRI' ELSE '' END AS k,
            CASE WHEN c.is_generated='ALWAYS' THEN 'generated' WHEN c.is_identity='YES' THEN 'identity' ELSE '' END AS e,
            c.numeric_scale AS s
            FROM information_schema.columns c
            JOIN information_schema.tables t ON t.table_schema=c.table_schema AND t.table_name=c.table_name
            WHERE c.table_schema='public' AND t.table_type='BASE TABLE'
            ORDER BY c.table_name,c.ordinal_position")->fetchAll();
    }
    $out = [];
    foreach ($rows as $r) {
        $r = array_change_key_case($r, CASE_LOWER);
        $extra = strtolower((string) $r['e']);
        $out[$r['t']][$r['c']] = [
            'type' => strtolower((string) $r['d']),
            'pk' => $r['k'] === 'PRI',
            'generated' => str_contains($extra, 'generated') && ! str_contains($extra, 'default_generated'),
            'identity' => $extra === 'identity',
            'scale' => $r['s'] === null ? null : (int) $r['s'],
        ];
    }
    ksort($out);

    return $out;
}

function isBinary(string $type): bool
{
    return in_array($type, ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bytea', 'bit'], true);
}

function encodeValue(mixed $v): mixed
{
    if ($v === null) {
        return null;
    }
    if (is_resource($v)) {
        $v = stream_get_contents($v);
    }
    if (is_bool($v)) {
        return $v ? '1' : '0';
    }
    $v = (string) $v;
    if (preg_match('//u', $v) !== 1 || str_contains($v, "\0")) {
        return ['base64' => base64_encode($v)];
    }

    return $v;
}

function decodeValue(mixed $v): ?string
{
    if ($v === null) {
        return null;
    }
    if (is_array($v)) {
        if (array_keys($v) !== ['base64'] || ! is_string($v['base64'])) {
            fail('Invalid encoded value.');
        }
        $d = base64_decode($v['base64'], true);
        if ($d === false) {
            fail('Invalid base64 value.');
        }

        return $d;
    }
    if (! is_string($v)) {
        fail('Invalid scalar value.');
    }

    return $v;
}

function canonicalJson(mixed $v): mixed
{
    if (is_object($v)) {
        $a = get_object_vars($v);
        ksort($a, SORT_STRING);
        foreach ($a as $k => $x) {
            $a[$k] = canonicalJson($x);
        }

        return (object) $a;
    }
    if (is_array($v)) {
        return array_map('canonicalJson', $v);
    }

    return $v;
}

function decimal(string $v): string
{
    if (! preg_match('/\A([+-]?)(\d+)(?:\.(\d+))?\z/', $v, $m)) {
        return $v;
    }
    $int = ltrim($m[2], '0');
    $frac = rtrim($m[3] ?? '', '0');
    $int = $int === '' ? '0' : $int;
    $sign = $m[1] === '-' && ($int !== '0' || $frac !== '') ? '-' : '';

    return $sign.$int.($frac === '' ? '' : '.'.$frac);
}

function normalize(?string $v, array $col, string $driver): ?string
{
    if ($v === null) {
        return null;
    }
    $t = $col['type'];
    if ($t === 'boolean') {
        if (in_array(strtolower($v), ['1', 't', 'true'], true)) {
            return '1';
        }
        if (in_array(strtolower($v), ['0', 'f', 'false'], true)) {
            return '0';
        }
        fail('Cannot convert non-boolean value to PostgreSQL boolean.');
    }
    if (in_array($t, ['json', 'jsonb'], true)) {
        $decoded = json_decode($v, false, 512, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR);

        return json_encode(canonicalJson($decoded), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }
    if (in_array($t, ['decimal', 'numeric', 'integer', 'int', 'bigint', 'smallint', 'tinyint', 'mediumint'], true)) {
        return decimal($v);
    }
    if (in_array($t, ['datetime', 'timestamp', 'timestamp without time zone', 'timestamp with time zone'], true)) {
        if (str_starts_with($v, '0000-00-00')) {
            fail('Zero date cannot be transferred.');
        }
        if ($t === 'timestamp with time zone') {
            return (new DateTimeImmutable($v, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
        }
        if (preg_match('/\A(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2}:\d{2})(?:\.(\d+))?\z/', $v, $m)) {
            $f = rtrim($m[3] ?? '', '0');

            return $m[1].' '.$m[2].($f === '' ? '' : '.'.$f);
        }

        return $v;
    }
    if ($t === 'date' && str_starts_with($v, '0000-00-00')) {
        fail('Zero date cannot be transferred.');
    }
    if (isBinary($t)) {
        if ($driver === 'pgsql' && $t === 'bytea') {
            if (! str_starts_with($v, '\\x')) {
                fail('Unexpected PostgreSQL bytea representation.');
            }

            return strtolower(substr($v, 2));
        }

        return bin2hex($v);
    }
    if (in_array($t, ['char', 'character'], true)) {
        return rtrim($v, ' ');
    }

    return $v;
}

function rows(PDO $db, string $table, array $columns): Generator
{
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $select = [];
    foreach ($columns as $name => $col) {
        $quoted = q($name, $driver);
        if ($driver === 'pgsql' && $col['type'] === 'bytea') {
            $quoted = "'\\x' || encode(".$quoted.", 'hex') AS ".$quoted;
        }
        $select[] = $quoted;
    }
    $pk = array_keys(array_filter($columns, static fn ($c) => $c['pk']));
    $sql = 'SELECT '.implode(',', $select).' FROM '.q($table, $driver);
    if ($pk !== []) {
        $sql .= ' ORDER BY '.implode(',', array_map(static fn ($c) => q($c, $driver), $pk));
    }

    if ($driver === 'pgsql') {
        $db->exec('DECLARE ark_transfer_cursor NO SCROLL CURSOR FOR '.$sql);
        try {
            while (($batch = $db->query('FETCH 500 FROM ark_transfer_cursor')->fetchAll()) !== []) {
                foreach ($batch as $r) {
                    yield $r;
                }
            }
        } finally {
            // A failed transaction cannot close cursors; preserve the original error.
            try {
                $db->exec('CLOSE ark_transfer_cursor');
            } catch (Throwable) {
            }
        }

        return;
    }

    $db->setAttribute(Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, false);
    try {
        $st = $db->query($sql);
        while (($r = $st->fetch()) !== false) {
            yield $r;
        }
        $st->closeCursor();
        unset($st);
    } finally {
        $db->setAttribute(Pdo\Mysql::ATTR_USE_BUFFERED_QUERY, true);
    }
}

function jsonLine(mixed $v): string
{
    return json_encode($v, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
}

function writeAll($h, string $s): void
{
    $len = strlen($s);
    $off = 0;
    while ($off < $len) {
        $n = fwrite($h, substr($s, $off));
        if ($n === false || $n === 0) {
            fail('Unable to write transfer file.');
        }
        $off += $n;
    }
}

function financial(string $column): bool
{
    return (bool) preg_match('/(amount|price|cost|total|subtotal|tax|discount|deposit|balance|paid|payment|refund|fee|credit|debit|cents|minor)/i', $column);
}

function newAccumulator(): array
{
    return ['count' => 0, 'hashes' => [], 'financial' => []];
}

function accumulate(array &$acc, string $table, array $row, array $targetColumns, string $driver): void
{
    $norm = [];
    foreach ($targetColumns as $name => $col) {
        if (! array_key_exists($name, $row)) {
            fail("Missing column {$table}.{$name}.");
        }
        $v = $row[$name];
        if (is_resource($v)) {
            $v = stream_get_contents($v);
        } elseif (is_bool($v)) {
            $v = $v ? '1' : '0';
        } elseif ($v !== null) {
            $v = (string) $v;
        }
        $n = normalize($v, $col, $driver);
        $norm[$name] = $n;
        if ($n !== null && financial($name)
            && in_array($col['type'], ['decimal', 'numeric', 'integer', 'int', 'bigint', 'smallint', 'tinyint', 'mediumint'], true)) {
            if (! extension_loaded('bcmath')) {
                fail('bcmath is required for exact financial reconciliation.');
            }
            $acc['financial'][$name] = bcadd($acc['financial'][$name] ?? '0', $n, 10);
        }
    }
    $acc['count']++;
    // Order-independent multiset digest; tables without primary keys are supported.
    $acc['hashes'][] = hash('sha256', json_encode($norm, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
}

function finishAccumulator(array $acc): array
{
    sort($acc['hashes'], SORT_STRING);
    ksort($acc['financial']);
    foreach ($acc['financial'] as $k => $v) {
        $acc['financial'][$k] = decimal($v);
    }

    return [
        'count' => $acc['count'],
        'sha256' => hash('sha256', implode('', $acc['hashes'])),
        'financial' => $acc['financial'],
    ];
}

function readManifest(string $dir): array
{
    $path = rtrim($dir, '/\\').'/manifest.json';
    if (! is_file($path)) {
        fail('Transfer manifest not found.');
    }
    $m = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (($m['format'] ?? null) !== 'ark-synthetic-mysql-export-v1' || ! isset($m['tables']) || ! is_array($m['tables'])) {
        fail('Unsupported transfer manifest.');
    }
    foreach ($m['tables'] as $table => $meta) {
        q((string) $table, 'pgsql');
        if (($meta['file'] ?? '') !== $table.'.jsonl') {
            fail('Invalid table file in manifest.');
        }
        $file = rtrim($dir, '/\\').'/'.$meta['file'];
        if (! is_file($file) || ! hash_equals((string) $meta['sha256'], hash_file('sha256', $file))) {
            fail("Checksum mismatch for {$table}.");
        }
    }

    return $m;
}

function exportRows(string $dir, string $table): Generator
{
    $h = fopen(rtrim($dir, '/\\').'/'.$table.'.jsonl', 'rb');
    if ($h === false) {
        fail("Cannot read {$table}.");
    }
    try {
        while (($line = fgets($h)) !== false) {
            $r = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($r)) {
                fail("Invalid row in {$table}.");
            }
            foreach ($r as $k => $v) {
                $r[$k] = decodeValue($v);
            }
            yield $r;
        }
    } finally {
        fclose($h);
    }
}

function exportMysql(string $dir): array
{
    if (file_exists($dir)) {
        fail('Export destination already exists.');
    }
    $c = settings('source', 'mysql');
    $db = connect($c);
    if (! mkdir($dir, 0700, true) && ! is_dir($dir)) {
        fail('Cannot create export directory.');
    }
    $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $db->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try {
        $s = schema($db);
        $m = ['format' => 'ark-synthetic-mysql-export-v1', 'source_database' => $c['database'], 'created_at' => gmdate('c'), 'tables' => []];
        foreach ($s as $table => $columns) {
            $file = rtrim($dir, '/\\').'/'.$table.'.jsonl';
            $h = fopen($file, 'xb');
            if ($h === false) {
                fail("Cannot create {$file}.");
            }
            chmod($file, 0600);
            $count = 0;
            try {
                foreach (rows($db, $table, $columns) as $r) {
                    $encoded = [];
                    foreach ($r as $k => $v) {
                        $encoded[$k] = encodeValue($v);
                    }
                    writeAll($h, jsonLine($encoded));
                    $count++;
                }
            } finally {
                fclose($h);
            }
            $st = $db->prepare('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $st->execute([$table]);
            $auto = $st->fetchColumn();
            $m['tables'][$table] = [
                'file' => $table.'.jsonl',
                'count' => $count,
                'sha256' => hash_file('sha256', $file),
                'columns' => $columns,
                'auto_increment' => $auto === false || $auto === null ? null : (string) $auto,
            ];
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    file_put_contents(rtrim($dir, '/\\').'/manifest.json', json_encode($m, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod(rtrim($dir, '/\\').'/manifest.json', 0600);

    return ['exported_tables' => count($m['tables']), 'exported_rows' => array_sum(array_column($m['tables'], 'count'))];
}

function foreignKeys(PDO $db): array
{
    return $db->query("SELECT c.conname AS name, t.relname AS table_name, pg_get_constraintdef(c.oid) AS definition
        FROM pg_constraint c
        JOIN pg_class t ON t.oid=c.conrelid
        JOIN pg_namespace n ON n.oid=t.relnamespace
        WHERE c.contype='f' AND n.nspname='public'
        ORDER BY t.relname,c.conname")->fetchAll();
}

function verifyForeignKeys(PDO $db): int
{
    $fks = $db->query("SELECT c.conname, n.nspname, t.relname AS child, pn.nspname AS parent_schema, p.relname AS parent,
        c.confmatchtype,
        ARRAY(SELECT a.attname FROM unnest(c.conkey) WITH ORDINALITY k(num,ord) JOIN pg_attribute a ON a.attrelid=c.conrelid AND a.attnum=k.num ORDER BY k.ord) AS child_cols,
        ARRAY(SELECT a.attname FROM unnest(c.confkey) WITH ORDINALITY k(num,ord) JOIN pg_attribute a ON a.attrelid=c.confrelid AND a.attnum=k.num ORDER BY k.ord) AS parent_cols
        FROM pg_constraint c
        JOIN pg_class t ON t.oid=c.conrelid
        JOIN pg_namespace n ON n.oid=t.relnamespace
        JOIN pg_class p ON p.oid=c.confrelid
        JOIN pg_namespace pn ON pn.oid=p.relnamespace
        WHERE c.contype='f' AND n.nspname='public'")->fetchAll();

    $parse = static function (string $a): array {
        $a = trim($a, '{}');
        if ($a === '') {
            return [];
        }

        return array_map(static fn ($x) => trim($x, '"'), explode(',', $a));
    };
    foreach ($fks as $fk) {
        $child = $parse($fk['child_cols']);
        $parent = $parse($fk['parent_cols']);
        $join = [];
        $present = [];
        foreach ($child as $i => $col) {
            $join[] = 'c.'.q($col, 'pgsql').' = p.'.q($parent[$i], 'pgsql');
            $present[] = 'c.'.q($col, 'pgsql').' IS NOT NULL';
        }
        $condition = $fk['confmatchtype'] === 'f' ? '('.implode(' OR ', $present).')' : '('.implode(' AND ', $present).')';
        $sql = 'SELECT count(*) FROM '.q($fk['nspname'], 'pgsql').'.'.q($fk['child'], 'pgsql').' c WHERE '.$condition
            .' AND NOT EXISTS (SELECT 1 FROM '.q($fk['parent_schema'], 'pgsql').'.'.q($fk['parent'], 'pgsql').' p WHERE '.implode(' AND ', $join).')';
        $n = (int) $db->query($sql)->fetchColumn();
        if ($n !== 0) {
            fail("Foreign key {$fk['conname']} has {$n} orphan rows.");
        }
    }

    return count($fks);
}

function sequences(PDO $db, array $s): array
{
    $out = [];
    $st = $db->prepare('SELECT pg_get_serial_sequence(?, ?)');
    foreach ($s as $table => $columns) {
        foreach ($columns as $name => $col) {
            if (! in_array($col['type'], ['smallint', 'integer', 'bigint'], true)) {
                continue;
            }
            $st->execute(['public.'.q($table, 'pgsql'), $name]);
            $seq = $st->fetchColumn();
            if ($seq !== false && $seq !== null) {
                $out[] = ['table' => $table, 'column' => $name, 'sequence' => (string) $seq];
            }
        }
    }

    return $out;
}

function quoteSequence(string $seq): string
{
    $parts = explode('.', $seq);
    foreach ($parts as &$p) {
        $p = trim($p, '"');
        $p = q($p, 'pgsql');
    }

    return implode('.', $parts);
}

function reconcile(PDO $db, string $dir, array $m): array
{
    $target = schema($db);
    $sourceNames = array_map('strval', array_keys($m['tables']));
    $targetNames = array_map('strval', array_keys($target));
    sort($sourceNames);
    sort($targetNames);
    if ($sourceNames !== $targetNames) {
        $missing = array_diff($sourceNames, $targetNames);
        $extra = array_diff($targetNames, $sourceNames);
        fail('Table mismatch. Missing in PostgreSQL: '.implode(',', $missing).'; extra in PostgreSQL: '.implode(',', $extra));
    }

    $report = ['tables' => [], 'rows' => 0];
    foreach ($target as $table => $cols) {
        $srcCols = array_keys($m['tables'][$table]['columns']);
        $dstCols = array_keys($cols);
        sort($srcCols);
        sort($dstCols);
        if ($srcCols !== $dstCols) {
            fail("Column mismatch in {$table}. Missing: ".implode(',', array_diff($srcCols, $dstCols)).'; extra: '.implode(',', array_diff($dstCols, $srcCols)));
        }
        $a = newAccumulator();
        foreach (exportRows($dir, $table) as $r) {
            accumulate($a, $table, $r, $cols, 'mysql');
        }
        $b = newAccumulator();
        foreach (rows($db, $table, $cols) as $r) {
            accumulate($b, $table, $r, $cols, 'pgsql');
        }
        $expected = finishAccumulator($a);
        $actual = finishAccumulator($b);
        if ($expected['count'] !== (int) $m['tables'][$table]['count'] || $expected !== $actual) {
            fail("Reconciliation failed for {$table}: expected {$expected['count']} rows, found {$actual['count']} rows; content or financial digest differs.");
        }
        $report['tables'][$table] = $actual;
        $report['rows'] += $actual['count'];
    }
    $report['foreign_keys_verified'] = verifyForeignKeys($db);
    $report['encrypted_fields_verified'] = verifyEncryptedFields($db, $target);
    $seqCount = 0;
    foreach (sequences($db, $target) as $seq) {
        $max = $db->query('SELECT MAX('.q($seq['column'], 'pgsql').') FROM '.q($seq['table'], 'pgsql'))->fetchColumn();
        $state = $db->query('SELECT last_value, is_called FROM '.quoteSequence($seq['sequence']))->fetch();
        $called = in_array($state['is_called'], [true, 1, '1', 't', 'true'], true);
        if ($max !== false && $max !== null) {
            if ((! $called && bccomp((string) $state['last_value'], (string) $max, 0) <= 0)
                || ($called && bccomp((string) $state['last_value'], (string) $max, 0) < 0)) {
                fail("Sequence {$seq['sequence']} is behind imported values.");
            }
        }
        $seqCount++;
    }
    $report['sequences_verified'] = $seqCount;

    return $report;
}

function verifyEncryptedFields(PDO $db, array $schema): array
{
    $key = getenv('ARK_TRANSFER_APP_KEY');
    $found = 0;
    $verified = 0;
    if (is_string($key) && $key !== '' && str_starts_with($key, 'base64:')) {
        $key = base64_decode(substr($key, 7), true);
        if ($key === false) {
            fail('Invalid encryption key.');
        }
    }
    foreach ($schema as $table => $cols) {
        $text = array_filter($cols, static fn ($c) => in_array($c['type'], ['text', 'character varying', 'character', 'json', 'jsonb'], true));
        if ($text === []) {
            continue;
        }
        foreach (rows($db, $table, $text) as $r) {
            foreach ($r as $name => $v) {
                if (! is_string($v) || strlen($v) < 40 || ! str_starts_with($v, 'eyJ')) {
                    continue;
                }
                $payload = json_decode((string) base64_decode($v, true), true);
                if (! is_array($payload) || ! isset($payload['iv'], $payload['value'], $payload['mac'])) {
                    continue;
                }
                $found++;
                if (! is_string($key) || $key === '') {
                    continue;
                }
                $iv = base64_decode((string) $payload['iv'], true);
                $tag = base64_decode((string) ($payload['tag'] ?? ''), true);
                $plain = false;
                if ($iv !== false && $tag !== false) {
                    if ($tag !== '') {
                        $cipher = strlen($key) === 16 ? 'aes-128-gcm' : 'aes-256-gcm';
                        $plain = openssl_decrypt((string) $payload['value'], $cipher, $key, 0, $iv, $tag);
                    } elseif (hash_equals(hash_hmac('sha256', $payload['iv'].$payload['value'], $key), (string) $payload['mac'])) {
                        $cipher = strlen($key) === 16 ? 'aes-128-cbc' : 'aes-256-cbc';
                        $plain = openssl_decrypt((string) $payload['value'], $cipher, $key, 0, $iv);
                    }
                }
                if ($plain === false) {
                    fail("Encrypted field {$table}.{$name} could not be decrypted.");
                }
                $verified++;
            }
        }
    }

    return ['detected' => $found, 'decrypted' => $verified];
}

function importPostgres(string $dir, array $options): array
{
    $m = readManifest($dir);
    $db = connect(settings('target', 'pgsql'));
    $db->beginTransaction();
    try {
        $db->exec("SELECT pg_advisory_xact_lock(hashtext('ark-synthetic-transfer'))");
        $target = schema($db);
        if ($target === []) {
            fail('Target has no schema. Run the application migrations first.');
        }
        $tables = array_keys($target);
        $db->exec('LOCK TABLE '.implode(',', array_map(static fn ($t) => q($t, 'pgsql'), $tables)).' IN ACCESS EXCLUSIVE MODE');

        $sourceNames = array_map('strval', array_keys($m['tables']));
        sort($sourceNames);
        $targetNames = array_map('strval', $tables);
        sort($targetNames);
        if ($sourceNames !== $targetNames) {
            fail('Table mismatch. Missing in PostgreSQL: '.implode(',', array_diff($sourceNames, $targetNames)).'; extra in PostgreSQL: '.implode(',', array_diff($targetNames, $sourceNames)));
        }
        foreach ($target as $table => $cols) {
            $a = array_keys($m['tables'][$table]['columns']);
            $b = array_keys($cols);
            sort($a);
            sort($b);
            if ($a !== $b) {
                fail("Column mismatch in {$table}.");
            }
        }

        // A fresh migration run can seed catalog rows. Replacing those rows requires
        // an explicit fingerprint captured immediately after the target was migrated.
        $populated = [];
        foreach ($tables as $table) {
            if ($db->query('SELECT EXISTS(SELECT 1 FROM '.q($table, 'pgsql').')')->fetchColumn()) {
                $populated[] = $table;
            }
        }
        $nonMigration = array_values(array_diff($populated, ['migrations']));
        if ($nonMigration !== []) {
            $baseline = $options['fresh-baseline'] ?? null;
            if (! is_string($baseline) || ! is_file($baseline)) {
                fail('Target contains data. Capture --fresh-baseline immediately after migrating a new target, or use an empty migrated target.');
            }
            $expected = trim((string) file_get_contents($baseline));
            if (! hash_equals($expected, fingerprint($db))) {
                fail('Target changed since its fresh-migration baseline was captured.');
            }
        }

        // User triggers could rewrite or reject imported history. Refuse to bypass them silently.
        $triggers = $db->query("SELECT t.relname AS table_name, g.tgname
            FROM pg_trigger g JOIN pg_class t ON t.oid=g.tgrelid
            JOIN pg_namespace n ON n.oid=t.relnamespace
            WHERE n.nspname='public' AND NOT g.tgisinternal AND g.tgenabled <> 'D'")->fetchAll();
        if ($triggers !== []) {
            fail('Target has enabled user triggers; review them before transferring: '.implode(', ', array_map(static fn ($t) => $t['table_name'].'.'.$t['tgname'], $triggers)));
        }

        $fks = foreignKeys($db);
        foreach ($fks as $fk) {
            $db->exec('ALTER TABLE '.q($fk['table_name'], 'pgsql').' DROP CONSTRAINT '.q($fk['name'], 'pgsql'));
        }
        foreach ($populated as $table) {
            $db->exec('DELETE FROM '.q($table, 'pgsql'));
        }

        foreach ($target as $table => $cols) {
            $insertCols = array_filter($cols, static fn ($c) => ! $c['generated']);
            if ($insertCols === []) {
                continue;
            }
            $names = array_keys($insertCols);
            $override = array_filter($insertCols, static fn ($c) => $c['identity']) !== [] ? ' OVERRIDING SYSTEM VALUE' : '';
            $perBatch = max(1, min(200, intdiv(30000, count($names))));
            $batch = [];
            $flush = static function () use (&$batch, $db, $table, $names, $insertCols, $override): void {
                if ($batch === []) {
                    return;
                }
                $values = [];
                $params = [];
                foreach ($batch as $r) {
                    $ph = [];
                    foreach ($names as $name) {
                        $ph[] = '?';
                        $params[] = [$r[$name], $insertCols[$name]];
                    }
                    $values[] = '('.implode(',', $ph).')';
                }
                $sql = 'INSERT INTO '.q($table, 'pgsql').' ('.implode(',', array_map(static fn ($n) => q($n, 'pgsql'), $names)).')'
                    .$override.' VALUES '.implode(',', $values);
                $st = $db->prepare($sql);
                foreach ($params as $i => [$v, $col]) {
                    if ($v === null) {
                        $st->bindValue($i + 1, null, PDO::PARAM_NULL);
                    } elseif ($col['type'] === 'bytea') {
                        $st->bindValue($i + 1, '\\x'.bin2hex($v), PDO::PARAM_STR);
                    } elseif ($col['type'] === 'boolean') {
                        $st->bindValue($i + 1, normalize($v, $col, 'mysql') === '1' ? 'true' : 'false', PDO::PARAM_STR);
                    } else {
                        if (str_contains($v, "\0")) {
                            fail("NUL byte in {$table} cannot be stored as PostgreSQL text.");
                        }
                        $st->bindValue($i + 1, $v, PDO::PARAM_STR);
                    }
                }
                $st->execute();
                $batch = [];
            };
            foreach (exportRows($dir, $table) as $r) {
                $batch[] = $r;
                if (count($batch) >= $perBatch) {
                    $flush();
                }
            }
            $flush();
        }

        foreach ($fks as $fk) {
            $db->exec('ALTER TABLE '.q($fk['table_name'], 'pgsql').' ADD CONSTRAINT '.q($fk['name'], 'pgsql').' '.$fk['definition']);
        }

        foreach (sequences($db, $target) as $seq) {
            $max = $db->query('SELECT MAX('.q($seq['column'], 'pgsql').') FROM '.q($seq['table'], 'pgsql'))->fetchColumn();
            $next = $max === false || $max === null ? '1' : bcadd((string) $max, '1', 0);
            $sourceNext = $m['tables'][$seq['table']]['auto_increment'] ?? null;
            if ($sourceNext !== null && bccomp((string) $sourceNext, $next, 0) > 0) {
                $next = (string) $sourceNext;
            }
            if (bccomp($next, '1', 0) < 0) {
                $next = '1';
            }
            // ALTER SEQUENCE ... RESTART is transactional, unlike setval().
            $db->exec('ALTER SEQUENCE '.quoteSequence($seq['sequence']).' RESTART WITH '.$next);
        }

        $report = reconcile($db, $dir, $m);
        $db->commit();

        return $report;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

function inventoryReport(PDO $db): array
{
    $schema = schema($db);
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $rows = [];
    $total = 0;
    foreach ($schema as $table => $columns) {
        $count = (int) $db->query('SELECT COUNT(*) FROM '.q($table, $driver))->fetchColumn();
        $rows[$table] = ['columns' => count($columns), 'rows' => $count];
        $total += $count;
    }
    $migrations = [];
    if (isset($schema['migrations'])) {
        $migrations = $db->query('SELECT migration FROM '.q('migrations', $driver).' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    return [
        'driver' => $driver,
        'database' => $driver === 'mysql' ? $db->query('SELECT DATABASE()')->fetchColumn() : $db->query('SELECT current_database()')->fetchColumn(),
        'tables' => count($schema),
        'rows' => $total,
        'inventory' => $rows,
        'migrations' => $migrations,
        'media_tables' => array_values(array_intersect(array_keys($schema), ['media', 'media_attachments', 'shop_media', 'files'])),
        'encrypted_probe' => encryptedProbe($db, $schema),
    ];
}

function encryptedProbe(PDO $db, array $schema): array
{
    $found = 0;
    foreach ($schema as $table => $cols) {
        $text = array_filter($cols, static fn ($c) => in_array($c['type'], ['text', 'character varying', 'character', 'json', 'jsonb'], true));
        if ($text === []) {
            continue;
        }
        foreach (rows($db, $table, $text) as $r) {
            foreach ($r as $v) {
                if (is_string($v) && strlen($v) >= 40 && str_starts_with($v, 'eyJ')) {
                    $found++;
                }
            }
        }
    }

    return ['detected' => $found];
}

function transferInventory(): array
{
    $source = connect(settings('source', 'mysql'));

    return ['source' => inventoryReport($source)];
}

function transferPreflight(): array
{
    $source = connect(settings('source', 'mysql'));
    $target = connect(settings('target', 'pgsql'));
    $sourceSchema = schema($source);
    $targetSchema = schema($target);
    $sourceNames = array_map('strval', array_keys($sourceSchema));
    $targetNames = array_map('strval', array_keys($targetSchema));
    sort($sourceNames);
    sort($targetNames);
    $columnMismatches = [];
    foreach (array_intersect($sourceNames, $targetNames) as $table) {
        $a = array_keys($sourceSchema[$table]);
        $b = array_keys($targetSchema[$table]);
        sort($a);
        sort($b);
        if ($a !== $b) {
            $columnMismatches[$table] = [
                'missing_in_postgresql' => array_values(array_diff($a, $b)),
                'extra_in_postgresql' => array_values(array_diff($b, $a)),
            ];
        }
    }
    $unaccent = (bool) $target->query("SELECT 1 FROM pg_extension WHERE extname = 'unaccent'")->fetchColumn();
    $key = getenv('ARK_TRANSFER_APP_KEY');
    $targetObjects = (int) $target->query("SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace WHERE n.nspname='public' AND c.relkind IN ('r','v','m')")->fetchColumn();

    return [
        'source_tables' => count($sourceSchema),
        'target_tables' => count($targetSchema),
        'missing_in_postgresql' => array_values(array_diff($sourceNames, $targetNames)),
        'extra_in_postgresql' => array_values(array_diff($targetNames, $sourceNames)),
        'column_mismatches' => $columnMismatches,
        'unaccent_installed' => $unaccent,
        'app_key_present' => is_string($key) && $key !== '',
        'target_public_relations' => $targetObjects,
        'compatible' => $sourceNames === $targetNames && $columnMismatches === [],
        'rollback' => 'The MySQL source is never modified. Discard only the disposable PostgreSQL target if the rehearsal is abandoned.',
    ];
}

function transferDryRun(): array
{
    $preflight = transferPreflight();
    $source = connect(settings('source', 'mysql'));
    $inventory = inventoryReport($source);
    $financial = [];
    $sourceSchema = schema($source);
    foreach (['repair_order_lines' => 'subtotal_cents', 'repair_orders' => 'total_cents'] as $table => $column) {
        if (! isset($sourceSchema[$table][$column])) {
            continue;
        }
        $financial[$table.'.'.$column] = $source->query('SELECT COALESCE(SUM('.q($column, 'mysql').'),0) FROM '.q($table, 'mysql'))->fetchColumn();
    }

    return [
        'dry_run' => true,
        'writes' => false,
        'preflight' => $preflight,
        'inventory' => $inventory,
        'financial_sums' => $financial,
        'next_steps' => ['baseline', 'export', 'import', 'verify', 'backup', 'restore'],
        'interruption' => 'Import runs in one PostgreSQL transaction. A failed import rolls back. Resume by repeating import against the unchanged export after confirming the target still matches the fresh baseline.',
    ];
}

function fingerprint(PDO $db): string
{
    $ctx = hash_init('sha256');
    foreach (schema($db) as $table => $cols) {
        $acc = newAccumulator();
        foreach (rows($db, $table, $cols) as $r) {
            accumulate($acc, $table, $r, $cols, $db->getAttribute(PDO::ATTR_DRIVER_NAME));
        }
        hash_update($ctx, jsonLine([$table, $cols, finishAccumulator($acc)]));
    }

    return hash_final($ctx);
}

function runProcess(array $cmd, array $env): string
{
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), $env));
    if (! is_resource($p)) {
        fail('Unable to start '.$cmd[0]);
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = '';
    $err = '';
    while (true) {
        $out .= stream_get_contents($pipes[1]);
        $err .= stream_get_contents($pipes[2]);
        $status = proc_get_status($p);
        if (! $status['running']) {
            break;
        }
        usleep(20000);
    }
    $out .= stream_get_contents($pipes[1]);
    $err .= stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $close = proc_close($p);
    $code = $status['exitcode'] >= 0 ? $status['exitcode'] : $close;
    if ($code !== 0) {
        fail(basename($cmd[0]).' failed: '.trim($err));
    }

    return $out;
}

function backup(string $file): array
{
    if (file_exists($file) || file_exists($file.'.json')) {
        fail('Backup destination already exists.');
    }
    $c = settings('target', 'pgsql');
    $db = connect($c);
    $db->exec('BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
    try {
        $snapshot = (string) $db->query('SELECT pg_export_snapshot()')->fetchColumn();
        $fp = fingerprint($db);
        runProcess([
            'pg_dump', '--format=custom', '--no-owner', '--no-privileges',
            '--host='.$c['host'], '--port='.$c['port'], '--username='.$c['username'],
            '--dbname='.$c['database'], '--snapshot='.$snapshot, '--file='.$file,
        ], ['PGPASSWORD' => $c['password']]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
    chmod($file, 0600);
    $meta = [
        'format' => 'ark-synthetic-postgresql-backup-v1',
        'database' => $c['database'],
        'created_at' => gmdate('c'),
        'sha256' => hash_file('sha256', $file),
        'fingerprint' => $fp,
    ];
    file_put_contents($file.'.json', json_encode($meta, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), LOCK_EX);

    return $meta;
}

function restore(string $file): array
{
    if (! is_file($file) || ! is_file($file.'.json')) {
        fail('Backup or backup manifest is missing.');
    }
    $meta = json_decode((string) file_get_contents($file.'.json'), true, 512, JSON_THROW_ON_ERROR);
    if (($meta['format'] ?? '') !== 'ark-synthetic-postgresql-backup-v1'
        || ! hash_equals((string) $meta['sha256'], hash_file('sha256', $file))) {
        fail('Backup checksum or format is invalid.');
    }
    $c = settings('restore', 'pgsql');
    $db = connect($c);
    $objects = (int) $db->query("SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
        WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname NOT LIKE 'pg_toast%'")->fetchColumn();
    if ($objects !== 0) {
        fail('Restore target is not empty.');
    }
    runProcess([
        'pg_restore', '--exit-on-error', '--single-transaction', '--no-owner', '--no-privileges',
        '--host='.$c['host'], '--port='.$c['port'], '--username='.$c['username'],
        '--dbname='.$c['database'], $file,
    ], ['PGPASSWORD' => $c['password']]);
    $db->beginTransaction();
    $actual = fingerprint($db);
    $fks = verifyForeignKeys($db);
    $db->commit();
    if (! hash_equals((string) $meta['fingerprint'], $actual)) {
        fail('Restored database does not match the backup fingerprint. The restored database was left isolated for inspection.');
    }

    return ['restored_database' => $c['database'], 'tables' => count(schema($db)), 'foreign_keys_verified' => $fks, 'fingerprint' => $actual];
}

try {
    $args = $argv ?? [];
    array_shift($args);
    $command = array_shift($args);
    $options = [];
    foreach ($args as $arg) {
        if (! preg_match('/\A--([a-z-]+)(?:=(.*))?\z/', $arg, $m)) {
            fail('Invalid argument: '.$arg);
        }
        $options[$m[1]] = $m[2] ?? true;
    }
    if (($options['synthetic'] ?? false) !== true) {
        fail('Pass --synthetic to confirm that all databases contain only synthetic data.');
    }
    $path = $options['path'] ?? null;
    $needsPath = ! in_array($command, ['preflight', 'inventory', 'dry-run'], true);
    if ($needsPath && (! is_string($path) || $path === '')) {
        fail('Pass --path=<export directory, backup file, or baseline file>.');
    }
    $start = hrtime(true);
    $result = match ($command) {
        'preflight' => transferPreflight(),
        'inventory' => transferInventory(),
        'dry-run' => transferDryRun(),
        'export' => exportMysql($path),
        'baseline' => (static function () use ($path): array {
            if (file_exists($path)) {
                fail('Baseline file already exists.');
            }
            $db = connect(settings('target', 'pgsql'));
            $db->beginTransaction();
            $fp = fingerprint($db);
            $db->commit();
            file_put_contents($path, $fp."\n", LOCK_EX);

            return ['baseline' => $fp];
        })(),
        'import' => importPostgres($path, $options),
        'verify' => (static function () use ($path): array {
            $m = readManifest($path);
            $db = connect(settings('target', 'pgsql'));
            $db->exec('BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            try {
                $r = reconcile($db, $path, $m);
                $db->commit();

                return $r;
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $e;
            }
        })(),
        'backup' => backup($path),
        'restore' => restore($path),
        default => fail('Commands: preflight, inventory, dry-run, export, baseline, import, verify, backup, restore.'),
    };
    $result['elapsed_seconds'] = round((hrtime(true) - $start) / 1e9, 3);
    if (isset($options['report']) && is_string($options['report'])) {
        file_put_contents($options['report'], json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
    if (isset($result['tables']) && is_array($result['tables'])) {
        $result['tables'] = count($result['tables']);
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}
