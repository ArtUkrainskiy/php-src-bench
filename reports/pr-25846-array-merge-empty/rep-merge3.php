<?php
// A temporary first argument with an unset tail, then emptied packed arrays: master appends at key 3, #25846 at 4.
function holey() { $a = range(1, 4); unset($a[3]); return $a; }
$e = [1]; unset($e[0]); // empty, still packed
echo json_encode(array_merge(holey(), $e, [7 => 'x'])), "\n";
$r = array_merge(holey(), $e, $e); $r[] = 'y'; echo json_encode($r), "\n";
