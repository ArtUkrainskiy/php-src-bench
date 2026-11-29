#!/usr/bin/env python3
"""table.py <raw.txt> [--full] [--times] [--cases a,b,c] [--labels labels.txt] [--label case=text ...] [--extra name=raw.txt ...]

Markdown table from ab.sh raw lines (<cc> <case> <pass> <base|pr> <cycles n> <instr n> <cycles 0> <instr 0> <n>).
Per call = (n calls - 0 calls) / n. Change = median over passes of (pr / base of the same pass) - 1.
Default columns: master cycles per call (GCC 15), change in cycles per compiler.
--full adds the min..max of the per-pass ratios and the change in instructions.
--times adds "master / PR" cycle ratios per compiler (median over passes).
--labels reads "case<TAB>text" lines; --label sets one.
--extra adds columns "<name>, GCC 15" and "<name>, Clang 21" from another series (its own master runs).
"""
import sys, statistics as st
from collections import defaultdict

args = sys.argv[1:]
raw = args.pop(0)
full = '--full' in args
times = '--times' in args
cases, labels, extra = None, {}, []
i = 0
while i < len(args):
    if args[i] == '--cases':
        cases = args[i + 1].split(','); i += 2
    elif args[i] == '--extra':
        k, v = args[i + 1].split('=', 1); extra.append((k, v)); i += 2
    elif args[i] == '--labels':
        for line in open(args[i + 1]):
            if '\t' in line:
                k, v = line.rstrip('\n').split('\t', 1); labels[k] = v
        i += 2
    elif args[i] == '--label':
        k, v = args[i + 1].split('=', 1); labels[k] = v; i += 2
    else:
        i += 1

def load(path):
    dd, oo = defaultdict(dict), []
    for line in open(path):
        f = line.split()
        if len(f) < 9:
            continue
        cc, case, p, b = f[0], f[1], int(f[2]), f[3]
        cn, inn, c0, i0, n = map(float, f[4:9])
        dd[(cc, case)].setdefault(p, {})[b] = ((cn - c0) / n, (inn - i0) / n)
        if case not in oo:
            oo.append(case)
    return dd, oo
d, order = load(raw)
extra = [(k, load(v)[0]) for k, v in extra]
ccs = [c for c in ('gcc15', 'clang21') if any(k[0] == c for k in d)]
name = {'gcc15': 'GCC 15', 'clang21': 'Clang 21'}

def pct(x):
    v = 100 * x
    if abs(v) < 0.5:
        return '0%'
    s = f'{v:+.0f}%' if abs(v) >= 10 else f'{v:+.1f}%'
    return s.replace('-', '−')

def stats(cc, case, d=d):
    pairs = [v for v in d.get((cc, case), {}).values() if 'base' in v and 'pr' in v]
    base = st.median(v['base'][0] for v in pairs)
    r = [v['pr'][0] / v['base'][0] for v in pairs]
    ri = [v['pr'][1] / v['base'][1] for v in pairs]
    return base, st.median(r) - 1, min(r) - 1, max(r) - 1, st.median(ri) - 1, st.median(1 / x for x in r)

head = f'| call | master, cycles ({name[ccs[0]]}) |'
sep = '|---|--:|'
for cc in ccs:
    head += f' {name[cc]} |'; sep += '--:|'
    if full:
        head += f' {name[cc]} passes | {name[cc]} instructions |'; sep += '--:|--:|'
    if times:
        head += f' {name[cc]}, master / PR |'; sep += '--:|'
for k, _ in extra:
    for cc in ccs:
        head += f' {k}, {name[cc]} |'; sep += '--:|'
print(head)
print(sep)
for case in (cases or order):
    base = stats(ccs[0], case)[0]
    row = f'| {labels.get(case, case)} | {base:,.0f} |'
    for cc in ccs:
        b, m, lo, hi, mi, n = stats(cc, case)
        row += f' {pct(m)} |'
        if full:
            row += f' {pct(lo)} … {pct(hi)} | {pct(mi)} |'
        if times:
            row += f' {n:.1f}× |'
    for _, dx in extra:
        for cc in ccs:
            row += f' {pct(stats(cc, case, dx)[1])} |'
    print(row)
