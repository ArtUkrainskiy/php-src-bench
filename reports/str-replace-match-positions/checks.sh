#!/bin/bash
# checks.sh: difftest.php on all builds, ASan run, and run-tests.php ext/standard/tests/strings.
# Needs: base and br for gcc15 and clang21, br zts for both, base and br asan for gcc15 (build.sh).
set -u
cd "$(dirname "$0")"
B=${R:-builds}
echo "== difftest.php seeds 1-3, 100,000 cases each (total line)"
for s in 1 2 3; do
  ref=$($B/base-gcc15/sapi/cli/php -n difftest.php $s 100000 | tail -2 | head -1)
  echo "seed $s base-gcc15 $ref"
  for b in base-clang21 br-gcc15 br-clang21 br-gcc15-zts br-clang21-zts; do
    r=$($B/$b/sapi/cli/php -n difftest.php $s 100000 | tail -2 | head -1)
    [ "$r" = "$ref" ] && r="same as base-gcc15" || r="DIFFERS: $r"
    echo "seed $s $b $r"
  done
done
echo "== ASan/UBSan, seed 4, 20,000 cases"
for b in base-gcc15-asan br-gcc15-asan; do
  out=$(USE_ZEND_ALLOC=0 $B/$b/sapi/cli/php -n difftest.php 4 20000 2>$B/$b.difftest.err | tail -2 | head -1)
  echo "$b $out, stderr lines: $(wc -l < $B/$b.difftest.err)"
done
echo "== run-tests.php ext/standard/tests/strings"
# -j8: eight test workers. ASan builds run with --asan, as php-src CI does.
for b in br-gcc15 br-clang21 br-gcc15-zts br-clang21-zts br-gcc15-asan base-gcc15-asan; do
  opt=; case $b in *asan) opt=--asan ;; esac
  (cd $B/$b && TEST_PHP_EXECUTABLE=sapi/cli/php sapi/cli/php -n run-tests.php -q -j8 $opt ext/standard/tests/strings > ../$b.run-tests.log 2>&1)
  echo "$b: $(command grep -E '^Tests (passed|failed)' $B/$b.run-tests.log | tr -s ' ' | tr '\n' ' ')"
  command grep -E '^.* \[ext/standard/tests/strings/.*\.phpt\]$' $B/$b.run-tests.log | sort -u
done
