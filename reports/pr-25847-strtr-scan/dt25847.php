<?php
// dt25847.php <seed> <cases>: differential test of strtr($str, array).
// Keys: 1..6 distinct first bytes (memchr, SIMD and bitset paths), bytes >= 0x80, lengths 1..300
// (>= 256 needs the heap bitset), keys longer than the input, numeric keys, an empty key, shared
// prefixes; inputs 0..3000 bytes with candidates near the 16-byte boundaries and at the end.
// One md5 line per case (result + warnings), then the total.
mt_srand((int) $argv[1]);
$cases = (int) $argv[2];

function rstr(string $alpha, int $len): string {
    $s = '';
    for ($i = 0; $i < $len; $i++) { $s .= $alpha[mt_rand(0, strlen($alpha) - 1)]; }
    return $s;
}

$total = '';
set_error_handler(function ($no, $str) { echo "W $str\n"; return true; });
for ($c = 0; $c < $cases; $c++) {
    $alphas = ['ab', 'abc', "a\x80\xff", 'abcdefgh', "<>&\"'", "{}\$x0123456789", "\x00\x01ab", 'xyz' . "\xc3\xa9"];
    $alpha = $alphas[mt_rand(0, count($alphas) - 1)];
    $nfirst = mt_rand(1, 6);
    $firsts = rstr($alpha . 'Q', $nfirst);
    $pats = [];
    $nk = mt_rand(1, 8);
    for ($i = 0; $i < $nk; $i++) {
        $f = $firsts[mt_rand(0, strlen($firsts) - 1)];
        $lenClass = mt_rand(0, 9);
        $len = $lenClass < 6 ? mt_rand(1, 4) : ($lenClass < 8 ? mt_rand(5, 40) : mt_rand(250, 300));
        $k = $f . rstr($alpha, $len - 1);
        $pats[$k] = mt_rand(0, 3) ? rstr('RS', mt_rand(0, 5)) : mt_rand(0, 99);
    }
    if (mt_rand(0, 7) == 0) { $pats[mt_rand(0, 99)] = 'NUM'; }   // numeric key, str_hash path
    if (mt_rand(0, 15) == 0) { $pats[''] = 'EMPTY'; }
    if (mt_rand(0, 15) == 0) { $pats[(string) mt_rand(0, 9)] = 7; }
    $len = [0, 1, 2, 3, 15, 16, 17, 31, 32, 33, 100, 1000, 3000][mt_rand(0, 12)];
    $s = rstr($alpha . 'zzzzzzzzzzzzzzzzzz', $len);
    // plant keys at random places, including the very end
    $keys = array_keys($pats);
    for ($i = mt_rand(0, 4); $i > 0 && $keys; $i--) {
        $k = (string) $keys[mt_rand(0, count($keys) - 1)];
        $p = mt_rand(0, 1) ? mt_rand(0, strlen($s)) : strlen($s);
        $s = substr($s, 0, $p) . $k . substr($s, $p);
    }
    ob_start();
    try {
        echo strtr($s, $pats), "\n";
    } catch (Throwable $e) {
        echo $e::class, ': ', $e->getMessage(), "\n";
    }
    $out = ob_get_clean();
    $h = md5($out);
    $total = md5($total . $h);
    echo "$c $h\n";
}
echo "TOTAL $total\nEND\n";
