#!/usr/bin/env bash
# Background load for the level experiment: rebuilds PHP (make clean; make -j16) in
# $BENCH_BUILDS/lvl-load (a configured php-src tree) again and again until killed.
cd "${BENCH_BUILDS:?}/lvl-load" || exit 1
for ((;;)); do
	make clean >/dev/null 2>&1
	make -j16 >/dev/null 2>&1
done
