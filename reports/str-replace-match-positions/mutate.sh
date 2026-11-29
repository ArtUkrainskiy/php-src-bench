#!/bin/bash
# mutate.sh: builds three mutants of the branch (gcc15) and checks that the new test and difftest.php catch them.
# m1: store 15 positions but copy 16. m2: treat all matches as adjacent. m3: copy loop without the MIN() bound.
# Needs: base-gcc15 and br-gcc15 (build.sh). Prints one line per mutant; build logs in $R/build-mN.log.
set -u
cd "$(dirname "$0")"
B=${R:-builds}
T=$B/br-gcc15/ext/standard/tests/strings/str_replace_many_matches.phpt
awk '/^--FILE--/{f=1;next} /^--EXPECT--/{f=0} f' $T > $B/many_matches.php
awk '/^--EXPECT--/{f=1;next} f' $T > $B/many_matches.exp
for b in base-gcc15 br-gcc15; do
  $B/$b/sapi/cli/php -n $B/many_matches.php | cmp -s - $B/many_matches.exp && echo "$b: new test passes" || echo "$b: new test FAILS"
done
ref=$($B/base-gcc15/sapi/cli/php -n difftest.php 1 20000 | tail -2 | head -1)
for m in m1 m2 m3; do ./build.sh br-$m gcc15 > $B/build-$m.log 2>&1 & done; wait
for m in m1 m2 m3; do
  d=$B/br-$m-gcc15
  [ -x $d/sapi/cli/php ] || { echo "$m: build failed, see $B/build-$m.log"; continue; }
  t=$(timeout 20 $d/sapi/cli/php -n $B/many_matches.php 2>&1 | cmp -s - $B/many_matches.exp && echo passes || echo fails)
  r=$(timeout 60 $d/sapi/cli/php -n difftest.php 1 20000 2>&1 | tail -2 | head -1)
  [ "$r" = "$ref" ] && r="same as master" || r="differs from master"
  echo "$m: new test $t, difftest seed 1 x 20,000 $r"
done
