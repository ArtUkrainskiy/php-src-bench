<?php
// difftest.php <seed> <cases>: differential test of str_replace() with a needle longer than one byte and a
// replacement of a different length (the two-pass path in php_str_to_str_ex()). Each case prints a hash of
// the result and the replacement count. Haystacks: random text over a small alphabet (so needles and their
// prefixes occur by chance), with needles planted at the start, at the end, in adjacent runs and in runs with
// gaps; overlapping patterns ("aa" in "aaaaa", "aba" in "ababababa"). Also array subjects and array searches,
// which go through the same function. One md5 line per 10,000 cases, then the total.
mt_srand((int) $argv[1]);
$n = (int) $argv[2];

function rstr(string $alpha, int $len): string {
    $s = '';
    for ($i = 0; $i < $len; $i++) { $s .= $alpha[mt_rand(0, strlen($alpha) - 1)]; }
    return $s;
}

$total = '';
$block = '';
for ($c = 0; $c < $n; $c++) {
    $alpha = ['ab', 'abc', 'aab{}', "ab\0", 'abcdefgh'][mt_rand(0, 4)];
    $nlen = mt_rand(2, 6);
    $needle = rstr($alpha, $nlen);
    do { $rep = rstr('xyZ', mt_rand(0, 9)); } while (strlen($rep) == $nlen);
    $mode = mt_rand(0, 6);
    switch ($mode) {
        case 0: $h = rstr($alpha, mt_rand(0, 200)); break;                                    // random, chance matches
        case 1: $h = str_repeat($needle, mt_rand(1, 50)); break;                              // all adjacent
        case 2: $h = str_repeat($needle . rstr('xyz', mt_rand(1, 3)), mt_rand(1, 30)); break; // with gaps
        case 3: $h = $needle . rstr($alpha, mt_rand(0, 40)) . $needle; break;                 // start and end
        case 4: $h = str_repeat($needle, mt_rand(1, 20)) . rstr('xyz', mt_rand(1, 4)) . str_repeat($needle, mt_rand(1, 20)); break; // two adjacent runs
        case 5: $h = rstr($alpha, mt_rand(0, 30)) . $needle . rstr($alpha, mt_rand(0, 30)); break; // one match maybe more
        case 6: $h = $needle; break;                                                          // haystack == needle
    }
    if (mt_rand(0, 9) == 0) { $h = substr($h, 0, max(0, strlen($h) - mt_rand(1, 3))); }      // cut a match at the end
    $cnt = -1;
    $r = str_replace($needle, $rep, $h, $cnt);
    $out = md5($r) . " $cnt";
    if (mt_rand(0, 4) == 0) {                                                                 // array forms
        $cnt2 = -1;
        $ra = str_replace([$needle, strrev($needle)], [$rep, $rep . 'q'], [$h, strrev($h), $h . $needle], $cnt2);
        $out .= ' ' . md5(serialize($ra)) . " $cnt2";
    }
    $block .= $out . "\n";
    if (($c + 1) % 10000 == 0) { $hh = md5($block); echo "cases ", $c + 1, " $hh\n"; $total .= $hh; $block = ''; }
}
if ($block !== '') { $hh = md5($block); echo "cases $n $hh\n"; $total .= $hh; }
// fixed overlapping and boundary cases
$fixed = '';
foreach ([['aa', 'b', 'aaaaa'], ['aba', 'X', 'ababababa'], ['ab', '', 'abababab'], ['ab', 'xyz', 'ab'], ['ab', 'xyz', 'a'],
          ['abc', 'Z', 'abcabcab'], ['{{name}}', 'Alice', str_repeat('a', 2044) . '{{name}}' . str_repeat('a', 2044)],
          ['abcdefghij', 'x', str_repeat('abcdefghij', 6553)], ['abcdefghij', 'x', str_repeat(str_repeat('abcdefghij', 20) . '|', 320)],
          ["a\0", 'nul', "a\0a\0b\0a\0"], ['ab', 'abab', 'ababab'], ['abab', 'ab', 'abababab']] as [$nd, $rp, $hs]) {
    $cnt = -1; $r = str_replace($nd, $rp, $hs, $cnt); $fixed .= md5($r) . " $cnt\n";
}
$hh = md5($fixed); echo "fixed $hh\n"; $total .= $hh;
echo "total ", md5($total), "\nDONE\n";
