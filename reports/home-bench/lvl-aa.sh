#!/usr/bin/env bash
# sudo lvl-aa.sh <condition>
# A/A control: the base build against itself (AA=1), 40 pairs + 10 pairs with N=0, en-1k, at
#   L0  no pinning, default frequency settings
#   L3a CPU 15 pinned, bench tune on, CPUs 15,31 in an isolated cpuset partition, IRQs off them,
#       NMI watchdog off
# Rows go to out/lvl-aa.csv, labels AA-L0-<condition>, AA-L3a-<condition>.
# Everything is restored on exit, also on error or Ctrl-C.
set -euo pipefail
cond=${1:?condition label, e.g. youtube or idle}
user=${SUDO_USER:?run with sudo from your own user}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
bench=$(cd "$here/../.." && pwd)
cg=/sys/fs/cgroup/lvliso
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }
command grep -q 'isolcpus=' /proc/cmdline && { echo "kernel booted with isolcpus: reboot without it first" >&2; exit 1; }

level() { # label pin
	local enter=""
	[[ -d $cg ]] && enter="echo \$\$ >$cg/cgroup.procs && "
	bash -c "${enter}exec runuser -u $user -- env AA=1 LVL_CSV=lvl-aa.csv $here/lvl-run.sh $1-$cond $2 40"
	bash -c "${enter}exec runuser -u $user -- env AA=1 LVL_CSV=lvl-aa.csv $here/lvl-run.sh $1-$cond-zero $2 10 0"
}

irq_saved=$(mktemp)
nmi_saved=$(cat /proc/sys/kernel/nmi_watchdog)
for f in /proc/irq/*/smp_affinity_list; do echo "$f $(cat "$f")" >>"$irq_saved"; done
tuned=0
cleanup() {
	set +e
	[[ -d $cg ]] && { echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	while read -r f v; do echo "$v" >"$f" 2>/dev/null; done <"$irq_saved"
	rm -f "$irq_saved"
	echo "$nmi_saved" >/proc/sys/kernel/nmi_watchdog
	((tuned)) && (cd "$bench" && ./bench tune off >/dev/null)
	echo "restored: governor $(cat /sys/devices/system/cpu/cpu15/cpufreq/scaling_governor), boost $(cat /sys/devices/system/cpu/cpufreq/boost), nmi_watchdog $(cat /proc/sys/kernel/nmi_watchdog), cgroup $([[ -d $cg ]] && echo left || echo removed)"
}
[[ -d $cg ]] && { echo "leftover $cg from an earlier run: echo member >$cg/cpuset.cpus.partition; rmdir $cg" >&2; exit 1; }
trap cleanup EXIT

level AA-L0 none

(cd "$bench" && ./bench tune on >/dev/null)
tuned=1
echo 0 >/proc/sys/kernel/nmi_watchdog
for f in /proc/irq/*/smp_affinity_list; do echo 0-14,16-30 >"$f" 2>/dev/null || true; done
mkdir "$cg"
echo 15,31 >"$cg/cpuset.cpus"
echo 15,31 >"$cg/cpuset.cpus.exclusive" 2>/dev/null || true
echo isolated >"$cg/cpuset.cpus.partition"
part=$(cat "$cg/cpuset.cpus.partition")
[[ $part == isolated ]] || { echo "partition not isolated: $part" >&2; exit 1; }
echo "L3a: partition $part, cpus $(cat "$cg/cpuset.cpus.effective")"
level AA-L3a 15
echo "ALL-DONE $cond"
