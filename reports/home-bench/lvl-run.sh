#!/usr/bin/env bash
# lvl-run.sh <label> <pin: none|CPU> <pairs> [N]
# Alternates base/change (AB, BA, ...) <pairs> times; one perf stat per process.
# Appends CSV rows to out/lvl.csv (LVL_OUT: other directory): label,pair,build,wall_ns,cycles,cycles_u,
# instr_u,task_ms,cs,migr
# Builds: $BENCH_BUILDS/hsc24145-{base,change}-$BUILD_CC (BUILD_CC default gcc15).
# Env: AA=1 (A/A: base in both slots); INPUT (en-1k | en-64m, default en-1k); LVL_CSV (other file name: rows then end with ,n,input,atom_cycles)
set -euo pipefail
label=$1 pin=$2 pairs=$3 n=${4:-200000}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
dir=${LVL_OUT:-$here/out}
builds=${BENCH_BUILDS:-$here/../../../php-builds}
cc=${BUILD_CC:-gcc15}
declare -A php=([base]=$builds/hsc24145-base-$cc/sapi/cli/php [change]=$builds/hsc24145-change-$cc/sapi/cli/php)
# AA=1: A/A control, the "change" slot runs the base binary too
[[ -n ${AA:-} ]] && php[change]=${php[base]}
mkdir -p "$dir"
# cycles includes kernel cycles only when perf may count them for an unprivileged user
(( $(cat /proc/sys/kernel/perf_event_paranoid) <= 1 )) ||
	{ echo "need kernel.perf_event_paranoid <= 1 (sysctl -w kernel.perf_event_paranoid=1)" >&2; exit 1; }
input=${INPUT:-en-1k}
csv=$dir/${LVL_CSV:-lvl.csv}
extra=""
[[ -n ${LVL_CSV:-} ]] && extra=",$n,$input"
if [[ ! -f $csv ]]; then
	h="label,pair,build,wall_ns,cycles,cycles_u,instr_u,task_ms,cs,migr"
	[[ -n ${LVL_CSV:-} ]] && h+=",n,input,atom_cycles"
	echo "$h" >"$csv"
fi
command grep -q "^$label," "$csv" && { echo "label $label is already in $csv" >&2; exit 1; }
prefix=()
[[ $pin != none ]] && prefix=(taskset -c "$pin")
[[ -n ${NORAND:-} ]] && prefix+=(setarch -R)
tmp=$(mktemp)
one() {
	local pair=$1 b=$2 t0 t1
	t0=$(date +%s%N)
	# pinning outside perf, and --no-scale: on hybrid Intel perf otherwise scales up E-core
	# counters that ran for a fraction of a millisecond
	"${prefix[@]}" perf stat --no-scale -x, -o "$tmp" -e cycles,cycles:u,instructions:u,task-clock,context-switches,cpu-migrations -- \
		"${php[$b]}" -n "$here/lvl-case.php" "$n" "$input"
	t1=$(date +%s%N)
	awk -F, -v l="$label" -v p="$pair" -v b="$b" -v w=$((t1 - t0)) -v x="$extra" '
		# hybrid Intel reports cpu_core/cycles/u and cpu_atom/cycles/u: add both up
		$1 ~ /^[0-9.]+$/ && $3 ~ /^cpu_atom\/cycles\/$/ { a += $1 }
		$1 ~ /^[0-9.]+$/ { n = $3; gsub(/cpu_(core|atom)\//, "", n); sub(/\/u$/, ":u", n); sub(/\/$/, "", n); v[n] += $1 }
		END{print l","p","b","w","v["cycles"]","v["cycles:u"]","v["instructions:u"]","v["task-clock"]","v["context-switches"]+0","v["cpu-migrations"]+0 x (x == "" ? "" : "," a+0)}' "$tmp" >>"$csv"
}
echo "level $label: pin=$pin norand=${NORAND:-0} pairs=$pairs n=$n input=$input governor=$(cat /sys/devices/system/cpu/cpu"${pin/none/0}"/cpufreq/scaling_governor) turbo=$(cat /sys/devices/system/cpu/cpufreq/boost 2>/dev/null || echo "no_turbo=$(cat /sys/devices/system/cpu/intel_pstate/no_turbo)") load=$(cut -d' ' -f1 /proc/loadavg)"
for ((i = 1; i <= pairs; i++)); do
	if ((i % 2)); then one "$i" base; one "$i" change; else one "$i" change; one "$i" base; fi
done
rm -f "$tmp"
echo "LEVEL-DONE $label"
