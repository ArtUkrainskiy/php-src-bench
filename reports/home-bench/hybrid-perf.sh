#!/usr/bin/env bash
# hybrid-perf.sh — the hybrid Intel perf trap, raw outputs saved.
# Runs the base build (en-1k, 200000 calls) 10 times each way, no sudo needed:
#   trap: perf stat (scaled counts) -- taskset -c 2 php ...   perf itself may start on an E-core
#   fix:  taskset -c 2 perf stat --no-scale -- php ...
# Raw perf -x, outputs go to out/hybrid-perf/<way>-<i>.txt; perf's "# started on" date line is removed; a summary is printed at the end.
set -euo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
php=${BENCH_BUILDS:-$here/../../../php-builds}/hsc24145-base-${BUILD_CC:-gcc13}/sapi/cli/php
out=$here/out/hybrid-perf
mkdir -p "$out"
ev=cycles,instructions:u
for i in $(seq 1 10); do
	perf stat -x, -o "$out/trap-$i.txt" -e $ev -- taskset -c 2 "$php" -n "$here/lvl-case.php" 200000 en-1k
	taskset -c 2 perf stat --no-scale -x, -o "$out/fix-$i.txt" -e $ev -- "$php" -n "$here/lvl-case.php" 200000 en-1k
	sed -i "/^# started on/d" "$out/trap-$i.txt" "$out/fix-$i.txt"   # perf writes the date there
done
uname -r >"$out/kernel.txt"; perf --version >"$out/perf-version.txt"
echo "columns: value,unit,event,run-time(ns),percent-running"
for f in "$out"/trap-*.txt "$out"/fix-*.txt; do
	echo "== $(basename "$f")"; command grep -v '^#' "$f" | command grep -v '^$'
done
echo HYBRID-DONE
