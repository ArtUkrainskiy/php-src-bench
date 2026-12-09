# Benchmarking on a home machine: levels of CPU isolation

Scripts and raw data behind an article on measuring C code on a desktop and a laptop that are
also used for other work. The question is how much each step of machine preparation changes the
spread of cycle counts and the measured effect of a code change, with and without background load.

The workload is `htmlspecialchars()` before and after
[php/php-src#24145](https://github.com/php/php-src/pull/24145), a change with a large, known effect.

## What one measurement is

One process of the PHP CLI calls `htmlspecialchars()` N times on one input (`lvl-case.php`):

- `en-1k`: 1 KiB of English text, the suite's input, N = 200000. It stays in cache.
- `en-64m`: 64 MiB of English text, N = 2. It is twice the size of one L3 on the desktop.

`perf stat --no-scale` counts cycles, user cycles, user instructions, task-clock, context switches
and migrations around the process. Wall time is taken by the script around `perf`. Each level
runs base and change in alternating order (AB, BA, ...), 40 pairs for 1 KiB and 20 for 64 MiB, then
10 pairs with N = 0. A value per call is (process − median of the N = 0 processes of the same
build) / N.

## Levels

Desktop: AMD Ryzen 9 5950X (two CCDs, L3 per CCD: CPUs 0-7,16-23 and 8-15,24-31), Ubuntu 26.04,
GCC 15.2. The process runs on CPU 15, its SMT sibling is CPU 31.

| level | what is added |
|---|---|
| L0 | nothing: no pinning, `powersave` governor, boost on |
| L1 | `taskset -c 15` |
| L2 | L1 + `performance` governor, boost off (`bench tune on`) |
| L3a | L2 + CPUs 15,31 in an isolated cgroup v2 cpuset partition, IRQs moved off them, NMI watchdog off |
| L3b | L2 in a kernel booted with `isolcpus=15,31 nohz_full=15,31 rcu_nocbs=15,31` |
| L3c | L3b + everything from L3a |
| L3d | partition on the whole CCD (8-15,24-30), CPU 31 offline, IRQs on the other CCD, NMI watchdog off |

L3b, L3c and L3d in `data/lvl.csv` were measured in the `isolcpus` boot, except labels with
`nogrub`. In a normal boot `L3c-idle-nogrub` is the same setup as L3a (partition 15,31, IRQs moved,
NMI watchdog off). Everything in `data/lvl-load.csv`, `data/lvl-aa.csv` and `data/lvl-recipe.csv` was measured
in a normal boot.

Laptop: Intel i7-13700H (P-cores 0-11, E-cores 12-19, one L3), GCC 13.3. The process runs on
CPU 2, its sibling is CPU 3. Levels L0–L3a as above, plus L3e: all P-cores except core 0
(CPUs 2,4-11) in the partition, CPU 3 offline.

## Data

| file | what | labels |
|---|---|---|
| `data/lvl.csv` | desktop, levels L0–L3d, idle and with a video playing in a browser | `<level>-idle`, `<level>-youtube`, `L3d-norand-*` (`setarch -R`), `*-nogrub` (normal boot) |
| `data/lvl-load.csv` | desktop, L3a and L3d, idle before, under load, idle after | `<level>-<input>-<load>-idle-a`, `…-<load>`, `…-idle-b`; load `compile` (`make -j16` of PHP) or `game` |
| `data/lvl-recipe.csv` | desktop, the article's recipe run verbatim for L3a and for L3d, then `lvl-run.sh`, one idle series each | `recipe-3a`, `recipe-3d` |
| `data/lvl-aa.csv` | desktop, A/A control: the base build in both slots, L0 and L3a, idle and with video | `AA-L0-<condition>`, `AA-L3a-<condition>` |
| `data/hybrid-perf/` | laptop, raw `perf stat -x,` output without its `# started on` date line: `trap-*` with `taskset` after `perf` and scaled counts, `fix-*` with `taskset` before `perf` and `--no-scale`; `hybrid-perf.sh` | — |
| `data/page-faults/` | desktop, 64 MiB input, raw `perf stat -x,` output of page faults, cycles and user cycles: each build 3 times with N = 2 and N = 0 on CPU 15, no other preparation; `page-faults.sh` | — |
| `data/lvl-laptop.csv` | laptop, L0–L3e, idle and under work load | `<level>-idle`, `<level>-work` |

Columns: `label,pair,build,wall_ns,cycles,cycles_u,instr_u,task_ms,cs,migr`, plus `n,input,atom_cycles`
in the files other than `lvl.csv` (`n` = calls per process; `atom_cycles` = cycles on E-cores, empty in
`lvl-load.csv` rows taken before the column was added).
Labels ending in `-zero` are the N = 0 processes.

`data/lvl.csv` and the L3d rows of `data/lvl-load.csv` except the labels `L3d-en-1k-compile` and
`L3d-en-1k-compile-idle-b-zero` were taken with `taskset` placed after `perf` (`perf stat … -- taskset -c 15 php …`). Pinned processes there
show one migration, sometimes 0 or 2; L0 is not pinned. The other rows were taken with `taskset` before
`perf`, as `lvl-run.sh` does now, and show none.

`data/lvl.csv` leaves out a first L3c-idle run that was
interrupted.

The tables of the article:

```
./lvl-summary.py data/lvl.csv                     # per level: median, CV, processes beyond 2%, slowest, paired effect
./lvl-summary.py data/lvl-load.csv --key cycles_u # the same on user cycles; --key kernel: cycles - cycles_u
./lvl-summary.py data/lvl-load.csv --shift L3a-en-1k-compile L3a-en-1k-compile-idle-a L3a-en-1k-compile-idle-b
./lvl-summary.py data/lvl-aa.csv --aa             # A/A: bootstrap 95% intervals, 5000 resamples, seed 1
./lvl-summary.py data/lvl-laptop.csv --atom       # E-core share of cycles
./lvl-summary.py data/lvl-laptop.csv --key task_ms
```

## Reproduce

Needs Linux with cgroup v2 and kernel 6.7 or newer (`cpuset.cpus.exclusive`), `perf`, and a php-src
clone next to this repository:

```
git clone https://github.com/php/php-src.git ../php-src
sudo sysctl kernel.perf_event_paranoid=1    # perf then counts kernel cycles for the user; restore afterwards
```

Builds, from the repository root (both refs are on php-src master). The name carries the compiler:
`bench build` uses `cc`, so on another compiler name the builds after it and pass `BUILD_CC` below.
On the laptop the same refs were built with GCC 13.3 as `…-gcc13`.

```
./bench build --slim hsc24145-base-gcc15 248c5c45409667b5e69bba38a92c5cc9edd7582a
./bench build --slim hsc24145-change-gcc15 97335aa86f76fb2bffee1346840da4c14e9b37db
```

`lvl-load.sh compile` needs a configured php-src tree in `$BENCH_BUILDS/lvl-load`
(default `../php-builds/lvl-load` next to this repository), also from the repository root:

```
git -C ../php-src worktree add --detach ../php-builds/lvl-load 248c5c45409667b5e69bba38a92c5cc9edd7582a
(cd ../php-builds/lvl-load && ./buildconf --force && ./configure --enable-mbstring --with-openssl --enable-sockets)
cd reports/home-bench
```

The level scripts change system settings and restore them on exit, also on error or Ctrl-C. They
run as root through `sudo` and measure as the calling user. `sudo` drops the environment: pass
variables with `sudo env BUILD_CC=… BENCH_BUILDS=… ./lvl-all.sh idle`. CPU numbers are those of the
machines above, written in each script: edit them for another CPU. On a CPU with a single L3 only
L3a applies. Rows go to `out/` (`LVL_OUT` to change), not to `data/`; a label that is already in the
file stops the run. If irqbalance is running, stop it for the run: it moves IRQs back.

Normal boot:

```
sudo ./lvl-all.sh idle            # L0, L1, L2, L3a
sudo ./lvl-all.sh youtube         # the same, start the video first; the condition is only a label
sudo ./lvl-full.sh idle-nogrub    # L3c and L3d without isolcpus
sudo ./lvl-aa.sh idle             # A/A: base against itself at L0 and L3a
sudo ./lvl-aa.sh youtube
sudo ./lvl-load.sh 3d compile     # idle, make -j16 in $BENCH_BUILDS/lvl-load, idle
sudo ./lvl-load.sh 3a compile
sudo ./lvl-load.sh 3d manual game # Enter before and after the game, started by hand
sudo ./lvl-load.sh 3a manual game
./page-faults.sh
```

The recipe series: after the L3a (or L3d) commands of the article, from the shell in the partition,
`LVL_CSV=lvl-recipe.csv ./lvl-run.sh recipe-3a 15 40` and `LVL_CSV=lvl-recipe.csv ./lvl-run.sh recipe-3a-zero 15 10 0` (`recipe-3d` for L3d).

Boot with `isolcpus=15,31 nohz_full=15,31 rcu_nocbs=15,31` (kernel command line in GRUB), then:

```
sudo ./lvl-all.sh idle boot       # L3b
sudo ./lvl-all.sh youtube boot
sudo ./lvl-full.sh idle           # L3c, L3d
sudo ./lvl-full.sh youtube
sudo ./lvl-full.sh idle norand    # L3d with setarch -R
```

Laptop:

```
sudo ./lvl-laptop.sh idle
sudo ./lvl-laptop.sh work
./hybrid-perf.sh
```

A level takes 20–40 s. Each prints `LEVEL-DONE <label>`, the script ends with `ALL-DONE` and a
`restored:` line. `./lvl-summary.py out/lvl.csv` then gives the tables above. The scripts also write
the threads found on the taken CPUs to `out/*.threads`.
