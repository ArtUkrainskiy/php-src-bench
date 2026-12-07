<?php
// PDO named parameters: execute() of a prepared SELECT with P parameters, SQLite in memory and
// MySQL with native prepares. MySQL: $NP_MYSQL_DSN, default 127.0.0.1:53307 (README, Reproduce).
// An input is [driver, kind, P]. np_execute() prepares the statement on its first call and reuses it;
// np_prepare_execute() prepares a new statement on every call.

function np_build(string $driver, string $kind, int $p): array
{
    $db = $driver === 'sqlite'
        ? new PDO('sqlite::memory:')
        : new PDO(getenv('NP_MYSQL_DSN') ?: 'mysql:host=127.0.0.1;port=53307;dbname=test', 'root', 'bench',
            [PDO::ATTR_EMULATE_PREPARES => false]);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $placeholders = [];
    $values = [];
    for ($i = 0; $i < $p; $i++) {
        if ($kind === 'named') {
            $placeholders[] = ":p$i";
            $values[":p$i"] = $i;
        } else {
            $placeholders[] = '?';
            $values[] = $i;
        }
    }
    $sql = 'SELECT 1 WHERE 1 IN (' . implode(', ', $placeholders) . ')';
    return [$db->prepare($sql), $values, $db, $sql];
}

function np_statement(array $s): array
{
    static $cache = [];
    return $cache[implode(' ', $s)] ??= np_build(...$s);
}

function np_execute(array $s): array
{
    [$stmt, $values] = np_statement($s);
    $stmt->execute($values);
    return $stmt->fetchAll(PDO::FETCH_NUM);
}

function np_prepare_execute(array $s): array
{
    [, $values, $db, $sql] = np_statement($s);
    $stmt = $db->prepare($sql);
    $stmt->execute($values);
    return $stmt->fetchAll(PDO::FETCH_NUM);
}

$inputs = [];
foreach (['sqlite', 'mysql'] as $driver) {
    foreach ([1, 3, 7, 8, 12, 16, 24, 32, 100, 1000] as $p) {
        $inputs["$driver named P=$p"] = [$driver, 'named', $p];
    }
    $inputs["$driver positional P=100"] = [$driver, 'positional', 100];
}
$repeated = preg_grep('/P=12$/', array_keys($inputs), PREG_GREP_INVERT);
$once = preg_grep('/named P=(8|12|16|24|32|100)$/', array_keys($inputs));

return [
    'inputs' => $inputs,
    'cases' => [
        'execute()' => ['code' => 'np_execute($s)', 'inputs' => array_values($repeated)],
        'prepare() + execute()' => ['code' => 'np_prepare_execute($s)', 'inputs' => array_values($once)],
    ],
];
