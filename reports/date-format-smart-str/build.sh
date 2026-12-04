#!/usr/bin/env bash
# Builds for the date-format-smart-str report.
# BENCH_BUILD_OPTS passes extra options to every bench build, e.g. --no-werror.
# Args: <master> <poc> <lazy> <change> (git refs in ../php-src).
set -euo pipefail
cd "$(dirname "$0")/../.."
O=${BENCH_BUILD_OPTS:-}
[ $# -eq 4 ] || { echo "usage: $0 <master> <poc> <lazy> <change>" >&2; exit 2; }
./bench build $O --cc gcc,clang dfs-base "$1"
./bench build $O --slim --cc gcc,clang dfs-poc "$2"
./bench build $O --slim --cc gcc,clang dfs-lazy "$3"
./bench build $O --cc gcc,clang dfs-chg "$4"
CC=gcc ./bench build $O --profile asan dfs-base-asan "$1"
CC=gcc ./bench build $O --profile asan dfs-chg-asan "$4"
CC=gcc BENCH_CONFIGURE_EXTRA=--enable-zts ./bench build $O dfs-chg-zts "$4"
echo "builds done"
