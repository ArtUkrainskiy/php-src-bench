#!/usr/bin/env bash
# sudo lvl-full.sh <condition> [norand]
# With "norand": only L3d, every process under setarch -R (no ASLR), label L3d-norand-<condition>.
# Measured in a kernel booted with isolcpus=15,31 nohz_full=15,31 rcu_nocbs=15,31; in a normal boot pass
# a condition such as idle-nogrub.
# Runs as root, measures as the calling user, both levels with bench tune on and the process on CPU 15:
#   L3c  boot isolation + cpuset partition {15,31} + IRQs off 15,31 + NMI watchdog off
#   L3d  boot isolation + cpuset partition = whole CCD of CPU 15 (L3 domain 8-15,24-31),
#        CPU 31 (SMT sibling of 15) offline, IRQs only on the other CCD, NMI watchdog off
# Before each level: every thread found on the taken CPUs goes to out/<level>-<cond>.threads.
# Everything is restored on exit, also on error or Ctrl-C.
set -euo pipefail
cond=${1:?condition label, e.g. idle or youtube}
norand=${2:-}
user=${SUDO_USER:?run with sudo from your own user}
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
bench=$(cd "$here/../.." && pwd)
cg=/sys/fs/cgroup/lvliso
[[ $EUID -eq 0 ]] || { echo "run with sudo" >&2; exit 1; }
command grep -q "isolcpus=" /proc/cmdline || echo "note: kernel booted without isolcpus/nohz_full: the tick still runs on 15"

as_user() { runuser -u "$user" -- env ${norand:+NORAND=1} "$@"; }
level() { # label
	as_user "$here/lvl-run.sh" "$1-$cond" 15 40
	as_user "$here/lvl-run.sh" "$1-$cond-zero" 15 10 0
}

irq_saved=$(mktemp)
nmi_saved=$(cat /proc/sys/kernel/nmi_watchdog)
for f in /proc/irq/*/smp_affinity_list; do echo "$f $(cat "$f")" >>"$irq_saved"; done
tuned=0
cleanup() {
	set +e
	echo $$ >/sys/fs/cgroup/cgroup.procs 2>/dev/null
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

irqs_to() { for f in /proc/irq/*/smp_affinity_list; do echo "$1" >"$f" 2>/dev/null || true; done; }

partition() { # cpus
	[[ -d $cg ]] && { echo $$ >/sys/fs/cgroup/cgroup.procs; echo member >"$cg/cpuset.cpus.partition"; rmdir "$cg"; }
	mkdir "$cg"
	echo "$1" >"$cg/cpuset.cpus"
	echo "$1" >"$cg/cpuset.cpus.exclusive" 2>/dev/null || true
	echo isolated >"$cg/cpuset.cpus.partition"
	local part
	part=$(cat "$cg/cpuset.cpus.partition")
	[[ $part == isolated ]] || { echo "partition $1 not isolated: $part" >&2; exit 1; }
	echo $$ >"$cg/cgroup.procs"
}

# Threads that last ran on the given CPUs (list like 8-15,24-31), with their affinity and parent:
# ppid 2 = kernel thread.
threads_on() { # cpus outfile
	mkdir -p "$(dirname "$2")"
	local set
	set=$(python3 -c '
import sys
out = set()
for part in sys.argv[1].split(","):
    a, _, b = part.partition("-")
    out.update(range(int(a), int(b or a) + 1))
print(" ".join(map(str, sorted(out))))' "$1")
	ps -eLo psr,pid,tid,ppid,comm --no-headers | awk -v s=" $set " 'index(s, " " $1 " ") {print}' |
		while read -r psr pid tid ppid comm; do
			echo "$psr $pid $tid ppid=$ppid $comm aff=$(taskset -pc "$tid" 2>/dev/null | sed 's/.*: //')"
		done >"$2"
	echo "$(awk '$4 != "ppid=2"' "$2" | wc -l) user threads, $(awk '$4 == "ppid=2"' "$2" | wc -l) kernel threads on $1 (list in $2)"
}

(cd "$bench" && ./bench tune on >/dev/null)
tuned=1
echo 0 >/proc/sys/kernel/nmi_watchdog

if [[ -z $norand ]]; then
# L3c
irqs_to 0-14,16-30
partition 15,31
threads_on 15,31 "$here/out/L3c-$cond.threads"
level L3c
fi

# L3d
irqs_to 0-7,16-23
echo 0 >/sys/devices/system/cpu/cpu31/online
partition 8-15,24-30
tag=L3d${norand:+-norand}
threads_on 8-15,24-31 "$here/out/$tag-$cond.threads"
level "$tag"
echo "ALL-DONE $cond"
