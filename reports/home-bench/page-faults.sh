#!/usr/bin/env bash
# page-faults.sh — page faults and kernel cycles of the 64 MiB input, no sudo needed.
# Runs each build 3 times with N=2 and 3 times with N=0 on CPU 15, no other preparation.
# Raw perf -x, outputs go to out/page-faults/<build>-n<N>-<i>.txt (without perf's "# started on" line).
set -euo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
builds=${BENCH_BUILDS:-$here/../../../php-builds}
out=$here/out/page-faults
mkdir -p "$out"
for b in base change; do
	for n in 0 2; do
		for i in 1 2 3; do
			taskset -c 15 perf stat --no-scale -x, -o "$out/$b-n$n-$i.txt" -e page-faults,minor-faults,major-faults,cycles,cycles:u -- \
				"$builds/hsc24145-$b-${BUILD_CC:-gcc15}/sapi/cli/php" -n "$here/lvl-case.php" "$n" en-64m >/dev/null
			sed -i '/^# started on/d' "$out/$b-n$n-$i.txt"
		done
	done
done
echo PAGE-FAULTS-DONE
