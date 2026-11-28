<?php
// mem.php <case>: memory_get_peak_usage() growth of one call, and memory_get_usage() of the result.
mt_srand(42);
switch ($argv[1]) {
    case 'u_int_200k':    $a = array_map(fn($i) => mt_rand(0, 140000), range(1, 200000)); $f = fn() => array_unique($a); break;
    case 'u_int_big_200k':$a = array_map(fn($i) => mt_rand(1 << 40, 1 << 41), range(1, 200000)); $f = fn() => array_unique($a); break;
    case 'u_str_200k':    $a = array_map(fn($i) => 'key' . mt_rand(0, 140000), range(1, 200000)); $f = fn() => array_unique($a); break;
    case 'm_e_2x100k':    $e = []; $a = range(1, 100000); $b = range(1, 100000); $f = fn() => array_merge($e, $a, $b); break;
    default: fwrite(STDERR, "unknown case {$argv[1]}\n"); exit(2);
}
memory_reset_peak_usage();
$m0 = memory_get_usage();
$r = $f();
$m1 = memory_get_usage();
printf("%s peak+%d result+%d\n", $argv[1], memory_get_peak_usage() - $m0, $m1 - $m0);
