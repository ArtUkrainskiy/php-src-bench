#!/usr/bin/env python3
"""Tables of the article from a lvl-run.sh CSV.

Per call = (counter of the process - median of the N=0 processes of the same label and build) / N.

  lvl-summary.py FILE [--key K]           per label and build: median, CV, processes beyond 2% of the median,
                                          slowest process, change/base per pair, migrations, context switches
  lvl-summary.py FILE --aa                A/A labels: pair medians and bootstrap 95% intervals (40 and 10 pairs)
  lvl-summary.py FILE --shift LOAD IDLE.. median of LOAD against the mean of the IDLE medians, per build
  lvl-summary.py FILE --atom              share of E-core cycles per process (hybrid Intel)

K: cycles (default), cycles_u, kernel (cycles - cycles_u), task_ms, wall_ns.
"""
import argparse
import csv
import random
import statistics as st
from collections import defaultdict

N = 200000

ap = argparse.ArgumentParser()
ap.add_argument('csv')
ap.add_argument('--key', default='cycles', choices=['cycles', 'cycles_u', 'kernel', 'task_ms', 'wall_ns'])
ap.add_argument('--aa', action='store_true')
ap.add_argument('--shift', nargs='+', metavar='LABEL')
ap.add_argument('--atom', action='store_true')
args = ap.parse_args()

rows = list(csv.DictReader(open(args.csv)))
by = defaultdict(list)
for r in rows:
    by[(r['label'], r['build'])].append(r)


def value(r, key):
    if key == 'kernel':
        return float(r['cycles']) - float(r['cycles_u'])
    return float(r[key])


def per_call(label, build, key):
    zero = st.median(value(r, key) for r in by[(label + '-zero', build)])
    return {r['pair']: (value(r, key) - zero) / int(r.get('n') or N) for r in by[(label, build)]}


def pair_ratios(label, key):
    base, change = per_call(label, 'base', key), per_call(label, 'change', key)
    return [change[p] / base[p] for p in base if p in change]


def pct(x):
    return 100 * (x - 1)


labels = [l for l in dict.fromkeys(r['label'] for r in rows) if not l.endswith('-zero')]

if args.aa:
    print('| label | change/base, median | pairs min…max | pairs beyond 2% | 95% interval, 40 pairs | 10 pairs |')
    print('|---|--:|--:|--:|--:|--:|')
    for l in labels:
        rs = pair_ratios(l, args.key)
        far = sum(abs(pct(x)) > 2 for x in rs)
        iv = []
        for k in (40, 10):
            rnd = random.Random(1)
            meds = sorted(st.median(rnd.choices(rs, k=k)) for _ in range(5000))
            iv.append(f'{pct(meds[125]):+.2f}…{pct(meds[4874]):+.2f}%')
        print(f'| {l} | {pct(st.median(rs)):+.2f}% | {pct(min(rs)):+.1f}…{pct(max(rs)):+.1f}% | {far} | {iv[0]} | {iv[1]} |')
elif args.shift:
    load, idle = args.shift[0], args.shift[1:]
    for b in ('base', 'change'):
        ref = st.mean(st.median(per_call(l, b, args.key).values()) for l in idle)
        m = st.median(per_call(load, b, args.key).values())
        print(f'{load} {b}: {m:.6g} against {ref:.6g} idle, {pct(m / ref):+.1f}%')
elif args.atom:
    for l in labels:
        for b in ('base', 'change'):
            share = [100 * float(r['atom_cycles']) / float(r['cycles']) for r in by[(l, b)]]
            touched = sum(x > 0 for x in share)
            print(f'{l} {b}: E-core share of cycles max {max(share):.2f}%, processes touching E-cores {touched}/{len(share)}')
else:
    print(f'per call: {args.key}')
    print('| label | build | median | CV | beyond 2% | slowest | min…max | change/base (median, min…max) | migrations | ctx switches |')
    print('|---|---|--:|--:|--:|--:|--:|--:|--:|--:|')
    for l in labels:
        for b in ('base', 'change'):
            xs = list(per_call(l, b, args.key).values())
            m = st.median(xs)
            cv = 100 * st.pstdev(xs) / st.mean(xs)
            far = sum(abs(x / m - 1) > 0.02 for x in xs)
            eff = ''
            if b == 'change':
                rs = pair_ratios(l, args.key)
                eff = f'{pct(st.median(rs)):+.1f}% ({pct(min(rs)):+.1f}…{pct(max(rs)):+.1f})'
            mig = st.median(int(r['migr']) for r in by[(l, b)])
            cs = st.median(int(r['cs']) for r in by[(l, b)])
            print(f'| {l} | {b} | {m:.6g} | {cv:.2f}% | {far} | {pct(max(xs) / m):+.1f}% | '
                  f'{pct(min(xs) / m):+.1f}…{pct(max(xs) / m):+.1f}% | {eff} | {mig:g} | {cs:g} |')
