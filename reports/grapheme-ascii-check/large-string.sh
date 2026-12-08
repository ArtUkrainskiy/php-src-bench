#!/usr/bin/env bash
# large-string.sh <php>... — runs every call of large-string.php on 2^31 + 8 and 2^32 + 3 bytes of ASCII
# with each binary, one process per call, and prints each result with the exit code (139 = segfault).
# Takes about a minute per binary and up to about 13 GB of memory.
set -u
here=$(cd "$(dirname "$0")" && pwd)
for php in "$@"; do
	count=$("$php" -n "$here/large-string.php" 0 count)
	for length in 2147483656 4294967299; do
		echo "== $php, $length bytes"
		for ((i = 0; i < count; i++)); do
			out=$("$php" -n -d memory_limit=-1 "$here/large-string.php" "$length" "$i" 2>&1)
			echo "${out//$'\n'/ } exit $?"
		done
	done
done
