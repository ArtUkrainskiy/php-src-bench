#!/usr/bin/env bash
# sudo lvl-load.sh [3a|3d] [compile | manual <label>]
# compile (default): the script runs the load itself. manual <label>: before the loaded stage the
# script waits for Enter (start the game, video, ...), after it waits for Enter again (stop it).
# 3d (default): the whole CCD of CPU 15 taken from the OS, CPU 31 offline, IRQs on the other CCD.
# 3a: only CPU 15 and its sibling 31 taken from the OS, IRQs on all other CPUs.
# Both: bench tune on, NMI watchdog off. On that level, for en-1k and then en-64m:
#   idle-a  →  compile (make -j16 of PHP in a loop on the CPUs left to the OS)  →  idle-b
# Rows go to out/lvl-load.csv. Everything is restored on exit, also on error or Ctrl-C.
set -euo pipefail
user=${SUDO_USER:?run with sudo from your own user}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
bench=$(cd "$here/../.." && pwd)
cg=/sys/fs/cgroup/lvliso
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }
lvl=3d
[[ ${1:-} == 3a || ${1:-} == 3d ]] && { lvl=$1; shift; }
mode=${1:-compile}
loadname=compile
[[ $mode == manual ]] && loadname=${2:?label for the manual load, e.g. game}
case $lvl in
	3d) part_cpus=8-15,24-30 irq_cpus=0-7,16-23 ;;
	3a) part_cpus=15,31 irq_cpus=0-14,16-30 ;;
	*) echo "level must be 3a or 3d" >&2; exit 1 ;;
esac
command grep -q 'isolcpus=' /proc/cmdline && { echo "kernel booted with isolcpus: reboot without it first" >&2; exit 1; }

# Only the measuring processes go into the partition: this script and the load stay outside.
level() { # label input pairs n
	bash -c "echo \$\$ >$cg/cgroup.procs && exec runuser -u $user -- env LVL_CSV=lvl-load.csv INPUT=$2 $here/lvl-run.sh $1 15 $3 $4"
	bash -c "echo \$\$ >$cg/cgroup.procs && exec runuser -u $user -- env LVL_CSV=lvl-load.csv INPUT=$2 $here/lvl-run.sh $1-zero 15 10 0"
}

running() { cut -d' ' -f4 /proc/loadavg | cut -d/ -f1; }
load_pid=""
load_start() {
	setsid runuser -u "$user" -- env BENCH_BUILDS="${BENCH_BUILDS:-$bench/../php-builds}" "$here/lvl-loadgen.sh" &
	load_pid=$!
	# until the build is running: at least 12 runnable tasks
	timeout 120 bash -c "until (( \$(cut -d' ' -f4 /proc/loadavg | cut -d/ -f1) >= 12 )); do read -t 1 <> <(:) || true; done" ||
		{ echo "load did not start" >&2; exit 1; }
	echo "load running: $(running) runnable tasks"
}
load_stop() {
	[[ -n $load_pid ]] || return 0
	kill -- "-$load_pid" 2>/dev/null || true
	timeout 60 bash -c "until ! ps -eo pgid= | command grep -qw $load_pid; do read -t 1 <> <(:) || true; done" || true
	load_pid=""
	echo "load stopped: $(running) runnable tasks"
}

irq_saved=$(mktemp)
nmi_saved=$(cat /proc/sys/kernel/nmi_watchdog)
for f in /proc/irq/*/smp_affinity_list; do echo "$f $(cat "$f")" >>"$irq_saved"; done
tuned=0
cleanup() {
	set +e
	load_stop
	[[ -d $cg ]] && { echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	echo 1 >/sys/devices/system/cpu/cpu31/online 2>/dev/null
	while read -r f v; do echo "$v" >"$f" 2>/dev/null; done <"$irq_saved"
	rm -f "$irq_saved"
	echo "$nmi_saved" >/proc/sys/kernel/nmi_watchdog
	((tuned)) && (cd "$bench" && ./bench tune off >/dev/null)
	echo "restored: governor $(cat /sys/devices/system/cpu/cpu15/cpufreq/scaling_governor), boost $(cat /sys/devices/system/cpu/cpufreq/boost), cpu31 online $(cat /sys/devices/system/cpu/cpu31/online), nmi_watchdog $(cat /proc/sys/kernel/nmi_watchdog), cgroup $([[ -d $cg ]] && echo left || echo removed)"
}
[[ -d $cg ]] && { echo "leftover $cg from an earlier run: echo member >$cg/cpuset.cpus.partition; rmdir $cg" >&2; exit 1; }
trap cleanup EXIT

(cd "$bench" && ./bench tune on >/dev/null)
tuned=1
echo 0 >/proc/sys/kernel/nmi_watchdog
for f in /proc/irq/*/smp_affinity_list; do echo $irq_cpus >"$f" 2>/dev/null || true; done
[[ $lvl == 3d ]] && echo 0 >/sys/devices/system/cpu/cpu31/online
mkdir "$cg"
echo $part_cpus >"$cg/cpuset.cpus"
echo $part_cpus >"$cg/cpuset.cpus.exclusive" 2>/dev/null || true
echo isolated >"$cg/cpuset.cpus.partition"
part=$(cat "$cg/cpuset.cpus.partition")
[[ $part == isolated ]] || { echo "partition not isolated: $part" >&2; exit 1; }
echo "L$lvl: partition $part, cpus $(cat "$cg/cpuset.cpus.effective")"

for spec in "en-1k 40 200000" "en-64m 20 2"; do
	# labels: L<lvl>-<input>-idle-a, L<lvl>-<input>-<load>, L<lvl>-<input>-idle-b (idle-a/-b of a manual run get the load name too)
	read -r input pairs n <<<"$spec"
	level "L$lvl-$input-$loadname-idle-a" "$input" "$pairs" "$n"
	if [[ $mode == manual ]]; then
		read -r -p "start the $loadname now, press Enter when it is running " _
	else
		load_start
	fi
	level "L$lvl-$input-$loadname" "$input" "$pairs" "$n"
	if [[ $mode == manual ]]; then
		read -r -p "stop the $loadname now, press Enter when it is stopped " _
	else
		load_stop
	fi
	level "L$lvl-$input-$loadname-idle-b" "$input" "$pairs" "$n"
done
echo "ALL-DONE"
