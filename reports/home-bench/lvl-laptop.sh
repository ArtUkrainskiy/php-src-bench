#!/usr/bin/env bash
# sudo lvl-laptop.sh <condition>
# The level experiment on the i7-13700H laptop (P-cores 0-11 = 6 cores x 2 threads, E-cores 12-19,
# one L3 for all). Runs as root, measures as the calling user on CPU 2 (core 1, SMT sibling 3), en-1k,
# builds hsc24145-{base,change}-gcc13. Each level: 40 base/change pairs + 10 pairs with N=0.
#   L0  no pinning, default frequency settings
#   L1  taskset -c 2
#   L2  + bench tune on (performance governor, no turbo)
#   L3a + CPUs 2,3 in an isolated cpuset partition, IRQs off them, NMI watchdog off
#   L3e + all P-cores but core 0 (CPUs 2,4-11) in the partition, CPU 3 offline, IRQs on 0,1,12-19:
#         everything else runs on core 0 and the E-cores; the L3 stays shared with them
# Before L3a/L3e the threads on the taken CPUs go to out/<level>-<cond>.threads.
# Rows go to out/lvl-laptop.csv. Everything is restored on exit, also on error or Ctrl-C.
set -euo pipefail
cond=${1:?condition label, e.g. work}
user=${SUDO_USER:?run with sudo from your own user}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
bench=$(cd "$here/../.." && pwd)
cg=/sys/fs/cgroup/lvliso
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }

# Measuring processes go into the partition (when there is one); this script stays outside.
level() { # label pin
	local enter=""
	[[ -d $cg ]] && enter="echo \$\$ >$cg/cgroup.procs && "
	bash -c "${enter}exec runuser -u $user -- env BUILD_CC=${BUILD_CC:-gcc13} LVL_CSV=lvl-laptop.csv $here/lvl-run.sh $1-$cond $2 40"
	bash -c "${enter}exec runuser -u $user -- env BUILD_CC=${BUILD_CC:-gcc13} LVL_CSV=lvl-laptop.csv $here/lvl-run.sh $1-$cond-zero $2 10 0"
}

irq_saved=$(mktemp)
nmi_saved=$(cat /proc/sys/kernel/nmi_watchdog)
for f in /proc/irq/*/smp_affinity_list; do echo "$f $(cat "$f")" >>"$irq_saved"; done
tuned=0
cleanup() {
	set +e
	[[ -d $cg ]] && { echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	echo 1 >/sys/devices/system/cpu/cpu3/online 2>/dev/null
	while read -r f v; do echo "$v" >"$f" 2>/dev/null; done <"$irq_saved"
	rm -f "$irq_saved"
	echo "$nmi_saved" >/proc/sys/kernel/nmi_watchdog
	((tuned)) && (cd "$bench" && ./bench tune off >/dev/null)
	echo "restored: governor $(cat /sys/devices/system/cpu/cpu2/cpufreq/scaling_governor), no_turbo $(cat /sys/devices/system/cpu/intel_pstate/no_turbo), cpu3 online $(cat /sys/devices/system/cpu/cpu3/online), nmi_watchdog $(cat /proc/sys/kernel/nmi_watchdog), cgroup $([[ -d $cg ]] && echo left || echo removed)"
}
[[ -d $cg ]] && { echo "leftover $cg from an earlier run: echo member >$cg/cpuset.cpus.partition; rmdir $cg" >&2; exit 1; }
trap cleanup EXIT

irqs_to() { for f in /proc/irq/*/smp_affinity_list; do echo "$1" >"$f" 2>/dev/null || true; done; }
partition() { # cpus
	[[ -d $cg ]] && { echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	mkdir "$cg"
	echo "$1" >"$cg/cpuset.cpus"
	echo "$1" >"$cg/cpuset.cpus.exclusive" 2>/dev/null || true
	echo isolated >"$cg/cpuset.cpus.partition"
	local part
	part=$(cat "$cg/cpuset.cpus.partition")
	[[ $part == isolated ]] || { echo "partition $1 not isolated: $part" >&2; exit 1; }
}
threads_on() { # cpus-regex outfile
	mkdir -p "$(dirname "$2")"
	ps -eLo psr,pid,tid,ppid,comm --no-headers | awk -v re="^($1)\$" '$1 ~ re' |
		while read -r psr pid tid ppid comm; do
			echo "$psr $pid $tid ppid=$ppid $comm aff=$(taskset -pc "$tid" 2>/dev/null | sed 's/.*: //')"
		done >"$2"
	echo "$(wc -l <"$2") threads last ran on the taken CPUs (list in $2)"
}

echo "on AC: $(cat /sys/class/power_supply/A*/online 2>/dev/null | head -1), load: $(cut -d' ' -f1-3 /proc/loadavg)"
level L0 none
level L1 2
(cd "$bench" && ./bench tune on >/dev/null)
tuned=1
level L2 2

echo 0 >/proc/sys/kernel/nmi_watchdog
irqs_to 0-1,4-19
partition 2,3
threads_on "2|3" "$here/out/L3a-$cond-laptop.threads"
level L3a 2

irqs_to 0-1,12-19
echo 0 >/sys/devices/system/cpu/cpu3/online
partition 2,4-11
threads_on "2|3|4|5|6|7|8|9|10|11" "$here/out/L3e-$cond-laptop.threads"
level L3e 2
echo "ALL-DONE $cond"
