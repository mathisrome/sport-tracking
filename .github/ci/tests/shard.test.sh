#!/bin/sh
# Tests of shard.sh: every test in one shard and one only, whatever their number.
set -u
cd "$(dirname "$0")/.." || exit 1
fails=0
check() { # check <name> <expected> <got>
    if [ "$2" = "$3" ]; then echo "ok: $1"; else echo "FAIL: $1 (expected: $2; got: $3)"; fails=$((fails + 1)); fi
}
list() { echo 'PHPUnit 13'; echo; i=1; while [ $i -le "$1" ]; do echo "App\\Tests\\ATest::test#$i, with spaces"; i=$((i + 1)); done; }

for shards in 1 3 8; do
    all=$(s=1; while [ $s -le $shards ]; do list 20 | sh shard.sh $s $shards 2>/dev/null; s=$((s + 1)); done | sort)
    check "20 tests in $shards shards, each once" "$(list 20 | grep :: | sort)" "$all"
done
check 'the title of PHPUnit is left out' 'App\Tests\ATest::test#1, with spaces' "$(list 1 | sh shard.sh 1 1 2>/dev/null)"
list 2 | sh shard.sh 3 3 >/dev/null 2>&1; check 'an empty share fails' 1 $?
: | sh shard.sh 1 3 >/dev/null 2>&1; check 'no test at all fails' 1 $?
list 9 | sh shard.sh 4 3 >/dev/null 2>&1; check 'a shard past the last fails' 1 $?
list 9 | sh shard.sh 0 3 >/dev/null 2>&1; check 'a shard 0 fails' 1 $?

[ $fails -eq 0 ] && echo 'shard: all tests pass'
exit $fails
