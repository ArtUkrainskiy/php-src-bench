#!/bin/bash
# ab.sh <out dir> <passes> <build> <case...>: cycles and instructions per call of mb.php cases,
# master build "base-<cc>" vs "<build>-<cc>" from build.sh, CLI, -n (no opcache), pinned to CPU ${CPU:-15} (the core used for the published series). PHP runs with -d memory_limit=2G.
# Per call = (run with n calls - run with 0 calls) / n, n from ${NCAL:-ncal.txt} next to this script.
# Alternating base pr, pr base per pass. Compilers: ${CCS:-gcc15 clang21} (build names, see build.sh).
# Raw lines: <cc> <case> <pass> <base|pr> <cycles n> <instr n> <cycles 0> <instr 0> <n>
# Needs perf with cycles,instructions counters for the user (kernel.perf_event_paranoid <= 2).
set -eu
S=$(cd "$(dirname "$0")" && pwd)
O=$1 P=$2 B=$3; shift 3
R=${R:-$PWD/builds}
NCAL=${NCAL:-$S/ncal.txt}
CPU=${CPU:-15}
[ -e "$O/raw.txt" ] && { echo "$O/raw.txt exists" >&2; exit 1; }
taskset -c "$CPU" true || { echo "CPU $CPU not available, set CPU=<n>" >&2; exit 1; }
for cc in ${CCS:-gcc15 clang21}; do
  for b in base $B; do [ -x "$R/$b-$cc/sapi/cli/php" ] || { echo "no build $R/$b-$cc" >&2; exit 1; }; done
done
mkdir -p "$O"
run() { # php case n -> "cycles instr"
  perf stat -x, -o "$O/tmp.$$" -e cycles,instructions taskset -c "$CPU" "$1" -n -d memory_limit=2G "$S/mb.php" "$2" "$3" > /dev/null
  local v
  v=$(awk -F, '$3=="cycles" || $3=="instructions" || $3 ~ /^(cycles|instructions):u$/ {printf "%s ", $1}' "$O/tmp.$$")
  [[ "$v" =~ ^[0-9]+\ [0-9]+\ $ ]] || { echo "bad perf output for $1 $2: $(cat "$O/tmp.$$")" >&2; exit 1; }
  echo "$v"
}
for cc in ${CCS:-gcc15 clang21}; do
  for c in "$@"; do
    n=$(awk -v c="$c" '$1==c{print $2}' "$NCAL")
    [ -n "$n" ] || { echo "no n for $c in $NCAL" >&2; exit 1; }
    for p in $(seq 1 "$P"); do
      if [ $((p % 2)) -eq 1 ]; then order="base $B"; else order="$B base"; fi
      for b in $order; do
        a=$(run "$R/$b-$cc/sapi/cli/php" "$c" "$n"); z=$(run "$R/$b-$cc/sapi/cli/php" "$c" 0)
        echo "$cc $c $p $([ "$b" = base ] && echo base || echo pr) $a $z $n" >> "$O/raw.txt"
      done
    done
    echo "$cc $c done $(date +%T)"
  done
done
rm -f "$O/tmp.$$"
