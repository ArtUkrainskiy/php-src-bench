<?php
// dt25846o.php <seed> <cases>: oracle test of array_merge()/array_merge_recursive() on one build.
// Each argument is built by mk(kind, seed): as a variable, or as a temporary (fresh array, may be reused in place).
// Oracle: the same call on clean copies (unserialize(serialize())), passed as variables, so no stale
// next free index and no in-place reuse. Prints MISMATCH lines, then "checked N mismatches M".
// Also checks that variable arguments are unchanged and that $r[] appends where the clean copy does.
// mk() reseeds mt_rand with the argument's own seed, so a temporary and its clean copy are equal.
// SHOWN=<n> prints the first n mismatches (20 by default).
mt_srand((int) $argv[1]);
$cases = (int) $argv[2];

function mk(int $kind, int $seed) {
    mt_srand($seed);
    $n = mt_rand(1, 6);
    switch ($kind) {
        case 0: return [];
        case 1: $a = [1, 2]; unset($a[0], $a[1]); return $a;
        case 2: return range(1, $n);
        case 3: $a = range(1, $n + 1); unset($a[mt_rand(0, $n)]); return $a;
        case 4: $a = range(1, $n + 1); unset($a[$n]); return $a;
        case 5: $a = []; for ($i = 0; $i < $n; $i++) { $a['k' . mt_rand(0, 5)] = $i; } return $a;
        case 6: $a = []; for ($i = 0; $i < $n; $i++) { $a[mt_rand(0, 1) ? mt_rand(-5, 50) : 'k' . mt_rand(0, 5)] = [$i, 'x' . $i]; } return $a;
        case 7: return [10 => 'a', 5 => 'b', 7 => 'c'];
        case 8: return ['k' . mt_rand(0, 2) => ['n' => [$n], 0 => $n]];
        case 9: return array_fill(0, 40, 'v');
    }
}
function clean($a) { return unserialize(serialize($a)); }
function merge(bool $rec, array $args) { return $rec ? array_merge_recursive(...$args) : array_merge(...$args); }

$bad = 0;
for ($c = 0; $c < $cases; $c++) {
    $argc = mt_rand(1, 5);
    $spec = [];
    for ($i = 0; $i < $argc; $i++) { $spec[] = [mt_rand(0, 2) == 0 ? mt_rand(0, 1) : mt_rand(0, 9), mt_rand()]; }
    $rec = mt_rand(0, 2) == 0;
    $mode = mt_rand(0, 2);
    $vars = array_map(fn($s) => mk($s[0], $s[1]), $spec);
    $before = serialize($vars);
    // the call under test; temporaries are created inside the argument list
    $k = $spec;
    switch ($mode . $argc) {
        case '01': case '02': case '03': case '04': case '05': $r = merge($rec, $vars); break;
        case '11': $r = $rec ? array_merge_recursive(mk(...$k[0])) : array_merge(mk(...$k[0])); break;
        case '12': $r = $rec ? array_merge_recursive(mk(...$k[0]), $vars[1]) : array_merge(mk(...$k[0]), $vars[1]); break;
        case '13': $r = $rec ? array_merge_recursive(mk(...$k[0]), $vars[1], $vars[2]) : array_merge(mk(...$k[0]), $vars[1], $vars[2]); break;
        case '14': $r = $rec ? array_merge_recursive(mk(...$k[0]), $vars[1], $vars[2], $vars[3]) : array_merge(mk(...$k[0]), $vars[1], $vars[2], $vars[3]); break;
        case '15': $r = $rec ? array_merge_recursive(mk(...$k[0]), $vars[1], $vars[2], $vars[3], $vars[4]) : array_merge(mk(...$k[0]), $vars[1], $vars[2], $vars[3], $vars[4]); break;
        case '21': $r = $rec ? array_merge_recursive(mk(...$k[0])) : array_merge(mk(...$k[0])); break;
        case '22': $r = $rec ? array_merge_recursive(mk(...$k[0]), mk(...$k[1])) : array_merge(mk(...$k[0]), mk(...$k[1])); break;
        case '23': $r = $rec ? array_merge_recursive(mk(...$k[0]), mk(...$k[1]), mk(...$k[2])) : array_merge(mk(...$k[0]), mk(...$k[1]), mk(...$k[2])); break;
        case '24': $r = $rec ? array_merge_recursive(mk(...$k[0]), mk(...$k[1]), mk(...$k[2]), mk(...$k[3])) : array_merge(mk(...$k[0]), mk(...$k[1]), mk(...$k[2]), mk(...$k[3])); break;
        case '25': $r = $rec ? array_merge_recursive(mk(...$k[0]), mk(...$k[1]), mk(...$k[2]), mk(...$k[3]), mk(...$k[4])) : array_merge(mk(...$k[0]), mk(...$k[1]), mk(...$k[2]), mk(...$k[3]), mk(...$k[4])); break;
    }
    $o = merge($rec, array_map('clean', $vars));
    $sr = serialize($r); $so = serialize($o);
    $r[] = 'X'; $o[] = 'X';
    $kr = json_encode(array_keys($r)); $ko = json_encode(array_keys($o));
    $why = [];
    if ($sr !== $so) $why[] = 'result';
    if ($kr !== $ko) $why[] = 'append';
    if (serialize($vars) !== $before) $why[] = 'args';
    if ($why) {
        $bad++;
        if ($bad <= (int) (getenv("SHOWN") ?: 20)) echo "MISMATCH $c ", implode('+', $why), " kinds=", implode(',', array_column($spec, 0)), " m$mode", $rec ? 'r' : '', "\n  got $kr\n  exp $ko\n";
    }
}
echo "checked $cases mismatches $bad\nEND\n";
