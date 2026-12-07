<?php
// Instructions per call by case and group from a `bench compare` series: median over passes of B/A - 1.
// A row is [group, a|b, case, cycles(N), instructions(N), cycles(0), instructions(0)]; the k-th a and b form pass k.
$j = json_decode(file_get_contents($argv[1]), true);
$per = [];
foreach ($j['rows'] as [$g, $side, $case, , $iN, , $i0]) {
    $per[$case][$g][$side][] = ($iN - $i0) / $j['cases'][$case]['n'];
}
$groups = array_keys(reset($per));
echo str_pad('case', 46), implode('', array_map(fn ($g) => str_pad($g, 9, ' ', STR_PAD_LEFT), $groups)), "\n";
foreach ($per as $case => $gs) {
    echo str_pad($case, 46);
    foreach ($groups as $g) {
        $r = [];
        foreach ($gs[$g]['a'] ?? [] as $k => $a) { if (isset($gs[$g]['b'][$k])) $r[] = $gs[$g]['b'][$k] / $a - 1; }
        sort($r);
        echo $r ? sprintf('%+8.1f%%', 100 * $r[intdiv(count($r), 2)]) : str_pad('-', 9, ' ', STR_PAD_LEFT);
    }
    echo "\n";
}
