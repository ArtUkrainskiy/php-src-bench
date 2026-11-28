<?php
// dt25845.php <seed> <cases>: differential test of array_unique() (all sort flags, default SORT_STRING).
// Prints one line per case: case number, flag, md5 of serialize(result) + warnings; and a final total md5.
// Compare the output of master and the PR build byte for byte.
mt_srand((int) $argv[1]);
$cases = (int) $argv[2];

class S { function __construct(public string $s) {} function __toString(): string { return $this->s; } }

function pool(): array {
    static $p = null;
    if ($p) return $p;
    $p = [
        0, 1, -1, 2, 5, 9, 10, 42, 100, 255, 256, 1000, -5, -100, PHP_INT_MAX, PHP_INT_MIN, PHP_INT_MAX - 1, PHP_INT_MIN + 1,
        '0', '1', '-1', '2', '5', '9', '10', '42', '100', '255', '256', '1000', '-5', '-100',
        (string) PHP_INT_MAX, (string) PHP_INT_MIN, '9223372036854775808', '-9223372036854775809',
        '01', '00', '-0', '+1', ' 1', '1 ', '1.0', '1e3', '0x1A', '1.5', '', ' ', 'a', 'b', 'abc', 'A', "1\0", '٣',
        0.0, -0.0, 1.0, 1.5, -1.0, 2.0, 42.0, 1e20, 1e15, 0.1, NAN, INF, -INF, 9.2233720368547758E18,
        true, false, null,
    ];
    return $p;
}

function gen(int $kind): array {
    $p = pool();
    $n = [0, 1, 2, 3, 5, 8, 17, 40, 100, 700][mt_rand(0, 9)];
    $a = [];
    for ($i = 0; $i < $n; $i++) {
        switch ($kind) {
            case 0: $v = $p[mt_rand(0, count($p) - 1)]; break;                // anything
            case 1: $v = mt_rand(-20, 20); break;                              // ints only
            case 2: $v = mt_rand(0, 1) ? mt_rand(-20, 20) : (string) mt_rand(-20, 20); break; // int / numeric str
            case 3: $v = mt_rand(0, 3) ? 'k' . mt_rand(0, 30) : (string) mt_rand(0, 30); break; // strings then maybe ints
            case 4: $v = mt_rand(0, 4) ? (string) mt_rand(0, 50) : mt_rand(0, 50); break;
            case 5: $v = [mt_rand(0, 9), (string) mt_rand(0, 9), mt_rand(0, 9) + 0.0, mt_rand(0, 1) == 1, new S((string) mt_rand(0, 9))][mt_rand(0, 4)]; break;
            default: $v = mt_rand(0, 1) ? $p[mt_rand(0, count($p) - 1)] : mt_rand(-3, 3);
        }
        $a[] = $v;
    }
    // strings first, int last: alias pass over a large table
    if ($kind == 3 && mt_rand(0, 2) == 0) { $a[] = mt_rand(0, 30); }
    // references
    if ($n && mt_rand(0, 3) == 0) {
        $k = mt_rand(0, $n - 1);
        $ref = $a[$k];
        $a[$k] = &$ref;
        unset($ref);
    }
    // key shapes: packed, holes, string keys, shuffled int keys
    switch (mt_rand(0, 3)) {
        case 1: if ($n > 2) { unset($a[mt_rand(0, $n - 1)]); } break;
        case 2: $b = []; foreach ($a as $k => &$v) { $b['s' . $k] = &$v; } unset($v); $a = $b; break;
        case 3: $b = []; $ks = array_keys($a); shuffle($ks); foreach ($ks as $k) { $b[$k * 3] = &$a[$k]; } $a = $b; break;
    }
    return $a;
}

$flags = [null, SORT_STRING, SORT_REGULAR, SORT_NUMERIC, SORT_LOCALE_STRING, SORT_STRING | SORT_FLAG_CASE];
$total = '';
set_error_handler(function ($no, $str) { echo "W $str\n"; return true; });
for ($c = 0; $c < $cases; $c++) {
    $a = gen($c % 7);
    $f = $flags[$c % 3 == 0 ? mt_rand(0, 5) : 0];
    ob_start();
    try {
        $r = $f === null ? array_unique($a) : array_unique($a, $f);
        echo serialize($r), "\n", serialize($a), "\n";
    } catch (Throwable $e) {
        echo $e::class, ': ', $e->getMessage(), "\n";
    }
    $out = ob_get_clean();
    $h = md5($out);
    $total = md5($total . $h);
    echo "$c ", $f ?? 'd', " $h\n";
}
echo "TOTAL $total\nEND\n";
