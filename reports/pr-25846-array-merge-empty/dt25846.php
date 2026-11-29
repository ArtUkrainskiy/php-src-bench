<?php
// dt25846.php <seed> <cases>: differential test of array_merge() and array_merge_recursive().
// Arguments: empty arrays (literal, emptied, with stale next index), packed, packed with holes or a
// trailing hole, string keys, mixed int keys, references, nested arrays; passed as variables and as
// temporaries (in-place path). After the call: append $r[] (next free index), serialize result and
// arguments (must stay unchanged). One md5 line per case, then the total.
// Debug only: FULL=1 prints each case's output before its hash; DUMPC=<case> dumps that case's arguments
// (it keeps a reference to the temporaries, so in-place reuse no longer happens in that run).
mt_srand((int) $argv[1]);
$cases = (int) $argv[2];

function arg(int $kind) {
    $n = mt_rand(1, 6);
    switch ($kind) {
        case 0: return [];
        case 1: $a = [1, 2]; unset($a[0], $a[1]); return $a;              // empty, next index 2
        case 2: return range(1, $n);                                        // packed
        case 3: $a = range(1, $n + 1); unset($a[mt_rand(0, $n)]); return $a; // packed with a hole
        case 4: $a = range(1, $n + 1); unset($a[$n]); return $a;          // trailing hole, stale next index
        case 5: $a = []; for ($i = 0; $i < $n; $i++) { $a['k' . mt_rand(0, 5)] = $i; } return $a;
        case 6: $a = []; for ($i = 0; $i < $n; $i++) { $a[mt_rand(0, 1) ? mt_rand(-5, 50) : 'k' . mt_rand(0, 5)] = [$i, 'x' . $i]; } return $a;
        case 7: $a = [10 => 'a', 5 => 'b', 7 => 'c']; return $a;            // hash with int keys
        case 8: $a = ['k' . mt_rand(0, 2) => ['n' => [$n], 0 => $n]]; return $a; // nested, for recursive
        case 9: $a = array_fill(0, 40, 'v'); return $a;                    // larger packed
    }
}

function tmp(int $kind) { $a = arg($kind); if (getenv('DUMPC') !== false) { $GLOBALS['tmps'][] = $a; } return $a; }

$total = '';
for ($c = 0; $c < $cases; $c++) {
    $argc = mt_rand(1, 5);
    $kinds = [];
    for ($i = 0; $i < $argc; $i++) {
        $kinds[] = mt_rand(0, 2) == 0 ? mt_rand(0, 1) : mt_rand(0, 9);
    }
    $vars = array_map('arg', $kinds);
    if (mt_rand(0, 3) == 0) { // a reference inside an argument
        $j = mt_rand(0, $argc - 1);
        if ($vars[$j]) { $k = array_key_first($vars[$j]); $x = $vars[$j][$k]; $vars[$j][$k] = &$x; unset($x); }
    }
    $GLOBALS['tmps'] = [];
    $before = serialize($vars);
    $rec = mt_rand(0, 2) == 0;
    $mode = mt_rand(0, 2);
    ob_start();
    if ($mode == 0) {           // variables
        $r = $rec ? array_merge_recursive(...$vars) : array_merge(...$vars);
    } elseif ($mode == 1) {     // first argument temporary (may be reused in place)
        $first = $kinds[0];
        $rest = array_slice($vars, 1);
        $r = $rec ? array_merge_recursive(tmp($first), ...$rest) : array_merge(tmp($first), ...$rest);
    } else {                    // all temporaries, fixed arity
        $t = array_map('tmp', $kinds);
        $r = $rec ? array_merge_recursive(...$t) : array_merge(...$t);
        unset($t);
    }
    if (getenv('DUMPC') === (string) $c) { ob_end_flush(); var_export(['vars' => $vars, 'tmps' => $GLOBALS['tmps'] ?? [], 'mode' => $mode, 'rec' => $rec]); echo "\n"; ob_start(); }
    echo serialize($r), "\n";
    $r[] = 'X';
    echo json_encode(array_keys($r)), "\n";
    echo serialize($vars) === $before ? "args ok\n" : "ARGS CHANGED " . serialize($vars) . "\n";
    $out = ob_get_clean();
    if (getenv('FULL')) { echo $out; }
    $h = md5($out);
    $total = md5($total . $h);
    echo "$c ", implode(',', $kinds), " m$mode", $rec ? 'r' : '', " $h\n";
}
echo "TOTAL $total\nEND\n";
