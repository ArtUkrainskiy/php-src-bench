#!/usr/bin/env bash
# sudo lvl-all.sh <condition> [boot]
# Runs as root, measures as the calling user. Levels (each: 40 base/change pairs, then 10 pairs with N=0):
#   L0  no pinning, default frequency settings
#   L1  taskset -c 15
#   L2  taskset -c 15 + bench tune on (performance governor, boost off)
#   L3a L2 + CPUs 15,31 in an isolated cpuset partition, IRQs moved off them, NMI watchdog off
# With "boot" (kernel booted with isolcpus/nohz_full/rcu_nocbs on 15,31): only L3b = L2 there.
# Everything changed here is restored on exit, also on error or Ctrl-C.
set -euo pipefail
cond=${1:?condition label, e.g. idle or youtube}
mode=${2:-}
user=${SUDO_USER:?run with sudo from your own user}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
bench=$(cd "$here/../.." && pwd)
cg=/sys/fs/cgroup/lvliso
iso=15,31
rest=0-14,16-30
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }

as_user() { runuser -u "$user" -- "$@"; }
level() { # label pin
	as_user "$here/lvl-run.sh" "$1-$cond" "$2" 40
	as_user "$here/lvl-run.sh" "$1-$cond-zero" "$2" 10 0
}

irq_saved=$(mktemp)
nmi_saved=$(cat /proc/sys/kernel/nmi_watchdog)
tuned=0
cleanup() {
	set +e
	echo $$ >/sys/fs/cgroup/cgroup.procs 2>/dev/null
	[[ -d $cg ]] && { echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	while read -r f v; do echo "$v" >"$f" 2>/dev/null; done <"$irq_saved"
	rm -f "$irq_saved"
	echo "$nmi_saved" >/proc/sys/kernel/nmi_watchdog
	((tuned)) && (cd "$bench" && ./bench tune off >/dev/null)
	echo "restored: governor $(cat /sys/devices/system/cpu/cpu15/cpufreq/scaling_governor), boost $(cat /sys/devices/system/cpu/cpufreq/boost), nmi_watchdog $(cat /proc/sys/kernel/nmi_watchdog), cgroup $([[ -d $cg ]] && echo left || echo removed)"
}
[[ -d $cg ]] && { echo "leftover $cg from an earlier run: echo member >$cg/cpuset.cpus.partition; rmdir $cg" >&2; exit 1; }
trap cleanup EXIT

tune_on() { (cd "$bench" && ./bench tune on >/dev/null); tuned=1; }

if [[ $mode == boot ]]; then
	command grep -q "isolcpus=" /proc/cmdline || { echo "kernel was not booted with isolcpus" >&2; exit 1; }
	tune_on
	level L3b 15
	exit 0
fi

level L0 none
level L1 15
tune_on
level L2 15

# L3a: isolate 15,31 without a reboot
for f in /proc/irq/*/smp_affinity_list; do
	echo "$f $(cat "$f")" >>"$irq_saved"
	echo "$rest" >"$f" 2>/dev/null || true
done
echo 0 >/proc/sys/kernel/nmi_watchdog
mkdir "$cg"
echo "$iso" >"$cg/cpuset.cpus"
echo "$iso" >"$cg/cpuset.cpus.exclusive" 2>/dev/null || true
echo isolated >"$cg/cpuset.cpus.partition"
part=$(cat "$cg/cpuset.cpus.partition")
[[ $part == isolated ]] || { echo "partition not isolated: $part" >&2; exit 1; }
echo $$ >"$cg/cgroup.procs"
echo "L3a: partition $part, effective cpus $(cat "$cg/cpuset.cpus.effective"), user.slice cpus $(cat /sys/fs/cgroup/user.slice/cpuset.cpus.effective 2>/dev/null)"
level L3a 15
echo "ALL-DONE $cond"
