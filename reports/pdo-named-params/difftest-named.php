<?php
// Differential test for named-parameter lookup (C3 core rewrite, C4 pdo_sqlite).
// Prints one line per case; run on master and on the branch, compare output byte for byte.
// Usage: php difftest-named.php sqlite|mysql|odbc|pgsql
$drv = $argv[1];

function connect(string $drv): PDO {
    switch ($drv) {
        case 'sqlite': return new PDO('sqlite::memory:');
        case 'mysql': return new PDO(getenv('PDO_MYSQL_DSN'), getenv('PDO_MYSQL_USER'), getenv('PDO_MYSQL_PASS'),
            [PDO::ATTR_EMULATE_PREPARES => false]);
        case 'odbc': return new PDO('odbc:Driver=SQLite3;Database=' . sys_get_temp_dir() . '/pdo_difftest.db');
        case 'pgsql': return new PDO(getenv('PDO_PGSQL_DSN'), getenv('PDO_PGSQL_USER'), getenv('PDO_PGSQL_PASS'));
    }
    throw new Error($drv);
}

function show($v): string {
    return json_encode($v, JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
}

function run(PDO $db, string $label, string $sql, callable $bind): void {
    foreach ([PDO::ERRMODE_SILENT, PDO::ERRMODE_EXCEPTION] as $mode) {
        $db->setAttribute(PDO::ATTR_ERRMODE, $mode);
        $out = [];
        try {
            $st = $db->prepare($sql);
            if (!$st) { $out[] = 'prepare=false ' . show($db->errorInfo()); }
            else {
                $r = $bind($st);
                $out[] = 'exec=' . show($r);
                $out[] = 'err=' . show($st->errorCode());
                if ($r) { $out[] = 'rows=' . show($st->fetchAll(PDO::FETCH_NUM)); }
            }
        } catch (Throwable $e) {
            $msg = preg_replace('/\(SQL: .*\)$/', '', $e->getMessage());
            $out[] = $e::class . ': ' . $msg;
        }
        printf("%s [%s] %s\n", $label, $mode === PDO::ERRMODE_SILENT ? 'silent' : 'exc', implode(' | ', $out));
    }
}

$db = connect($drv);

// P around the thresholds, values in order, reversed, shuffled with fixed seed
foreach ([1, 2, 3, 7, 8, 9, 15, 16, 17, 23, 24, 25, 40, 1000] as $p) {
    $ph = []; $vals = [];
    for ($i = 0; $i < $p; $i++) { $ph[] = ":p$i"; $vals[":p$i"] = $i * 7; }
    $sql = 'SELECT ' . implode(' + ', array_map(fn($n) => "$n", $ph));
    run($db, "P=$p order", $sql, fn($st) => $st->execute($vals));
    run($db, "P=$p reversed", $sql, fn($st) => $st->execute(array_reverse($vals, true)));
    mt_srand($p);
    $keys = array_keys($vals); shuffle($keys);
    $sh = []; foreach ($keys as $k) $sh[$k] = $vals[$k];
    run($db, "P=$p shuffled", $sql, fn($st) => $st->execute($sh));
    // names without the leading colon
    $nc = []; foreach ($vals as $k => $v) $nc[substr($k, 1)] = $v;
    run($db, "P=$p no-colon", $sql, fn($st) => $st->execute($nc));
    // one unknown name
    $bad = $vals; unset($bad[array_key_last($bad)]); $bad[':nope'] = 1;
    run($db, "P=$p unknown", $sql, fn($st) => $st->execute($bad));
    // missing one
    $miss = $vals; array_pop($miss);
    run($db, "P=$p missing", $sql, fn($st) => $st->execute($miss));
    // bindValue one by one, execute twice with a changed value
    run($db, "P=$p bindValue x2", $sql, function ($st) use ($vals) {
        foreach ($vals as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        $st->execute();
        $st->fetchAll();
        $st->bindValue(array_key_first($vals), 1000, PDO::PARAM_INT);
        return $st->execute();
    });
    // bindParam by reference
    run($db, "P=$p bindParam", $sql, function ($st) use ($vals) {
        $refs = $vals;
        foreach ($refs as $k => &$v) $st->bindParam($k, $v, PDO::PARAM_INT);
        unset($v);
        return $st->execute();
    });
}

// repeated names, padded so that P crosses the threshold too
foreach ([0, 6, 20, 25] as $pad) {
    $extra = []; $ev = [];
    for ($i = 0; $i < $pad; $i++) { $extra[] = ":x$i"; $ev[":x$i"] = 1; }
    $tail = $extra ? ' + ' . implode(' + ', $extra) : '';
    run($db, "repeat pad=$pad", "SELECT :a + :b + :a$tail", fn($st) => $st->execute([':a' => 1, ':b' => 2] + $ev));
    run($db, "repeat-only-b pad=$pad", "SELECT :a + :b + :a$tail", fn($st) => $st->execute([':b' => 2] + $ev));
    run($db, "case pad=$pad", "SELECT :Abc + :abc$tail", fn($st) => $st->execute([':Abc' => 1, ':abc' => 2] + $ev));
    run($db, "case-wrong pad=$pad", "SELECT :Abc + :abc$tail", fn($st) => $st->execute([':ABC' => 1, ':abc' => 2] + $ev));
    run($db, "nul pad=$pad", "SELECT :ab + :abc$tail", fn($st) => $st->execute([":ab\0zz" => 1, ':abc' => 2] + $ev));
    run($db, "prefix pad=$pad", "SELECT :ab + :abc$tail", fn($st) => $st->execute([':abc' => 2, ':ab' => 1] + $ev));
    run($db, "mixed positional pad=$pad", "SELECT :a + ?$tail", fn($st) => $st->execute([':a' => 1, 1 => 2] + $ev));
    run($db, "bind by number pad=$pad", "SELECT :a + :b$tail", function ($st) use ($ev) {
        $st->bindValue(1, 5, PDO::PARAM_INT);
        $st->bindValue(2, 6, PDO::PARAM_INT);
        foreach ($ev as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        return $st->execute();
    });
    run($db, "number then name pad=$pad", "SELECT :a + :b$tail", function ($st) use ($ev) {
        $st->bindValue(1, 5, PDO::PARAM_INT);
        $st->bindValue(':a', 7, PDO::PARAM_INT);
        $st->bindValue(':b', 6, PDO::PARAM_INT);
        foreach ($ev as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        return $st->execute();
    });
    run($db, "repeat + number pad=$pad", "SELECT :a + :b + :a$tail", function ($st) use ($ev) {
        $st->bindValue(':a', 1, PDO::PARAM_INT);
        $st->bindValue(':b', 20, PDO::PARAM_INT);
        $st->bindValue(3, 300, PDO::PARAM_INT);
        foreach ($ev as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        return $st->execute();
    });
    run($db, "repeat number first pad=$pad", "SELECT :a + :b + :a$tail", function ($st) use ($ev) {
        $st->bindValue(3, 300, PDO::PARAM_INT);
        $st->bindValue(':a', 1, PDO::PARAM_INT);
        $st->bindValue(':b', 20, PDO::PARAM_INT);
        foreach ($ev as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        return $st->execute();
    });
    run($db, "repeat bindParam twice pad=$pad", "SELECT :a + :b + :a$tail", function ($st) use ($ev) {
        $x = 1; $y = 20;
        $st->bindParam(':a', $x, PDO::PARAM_INT);
        $st->bindParam(':b', $y, PDO::PARAM_INT);
        $st->bindParam(':a', $y, PDO::PARAM_INT);
        foreach ($ev as $k => $v) $st->bindValue($k, $v, PDO::PARAM_INT);
        return $st->execute();
    });
    if ($drv === 'sqlite') {
        run($db, "sqlite @ \$ pad=$pad", "SELECT @a + \$b + :c$tail", fn($st) => $st->execute([':a' => 1, ':b' => 2, ':c' => 3] + $ev));
        run($db, "sqlite ?NNN pad=$pad", "SELECT ?2 + :c + ?1$tail", fn($st) => $st->execute([1 => 1, 2 => 2, ':c' => 3] + $ev));
        run($db, "sqlite :a ?1 pad=$pad", "SELECT :a + ?1$tail", fn($st) => $st->execute([':a' => 4] + $ev));
        run($db, "sqlite bind ?1 by name pad=$pad", "SELECT :a + ?1$tail", fn($st) => $st->execute(['?1' => 4] + $ev));
    }
}
echo "done\n";
