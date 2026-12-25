#!/bin/sh
# Prints the tests of one shard, for `phpunit --test-id-filter-file` (ci.yaml): the suite's tests dealt one by
# one, as the long ones of a class follow each other.
#
#   shard.sh <shard, from 1> <number of shards> < <output of phpunit --list-test-ids>
#
# Fails on an empty share: PHPUnit would run nothing and pass.
set -eu

shard=$1
shards=$2
[ "$shard" -ge 1 ] && [ "$shard" -le "$shards" ]
grep '::' | awk -v shard="$shard" -v shards="$shards" '
    NR % shards == shard % shards { print; mine++ }
    END {
        printf "Shard %d of %d: %d of %d tests.\n", shard, shards, mine, NR > "/dev/stderr"
        exit mine == 0
    }'
