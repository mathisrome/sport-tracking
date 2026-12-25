#!/bin/sh
# Runs PHPUnit's default suite in several processes at once, each on its share of the tests (shard.sh) and its
# own test database. In the php container (ci.yaml):
#
#   parallel-tests.sh <processes> [folder of the coverage reports]
#
# With a folder, PCOV measures the coverage and bin/merge-coverage puts it together there. Fails when any
# process does, once all have ended.
set -eu
cd "$(dirname "$0")/../.."

processes=$1
reports=${2:-}
work=$(mktemp -d)

bin/phpunit --list-test-ids > "$work/all.txt"
process=1
while [ "$process" -le "$processes" ]; do
    sh .github/ci/shard.sh "$process" "$processes" < "$work/all.txt" > "$work/tests-$process.txt"
    (
        # The suffix of the database (doctrine.yaml). None for the first: Infection then uses that one.
        [ "$process" = 1 ] || export TEST_TOKEN="$process"
        # Not at the same time for the first, which compiles the container the others read.
        bin/console --env=test doctrine:database:create --if-not-exists --quiet
        bin/console --env=test doctrine:migrations:migrate --no-interaction --quiet
    )
    set -- --colors=always --test-id-filter-file "$work/tests-$process.txt"
    [ -z "$reports" ] || set -- "$@" --coverage-php "$work/$process/coverage.php" --log-junit "$work/$process/junit.xml"
    (
        [ "$process" = 1 ] || export TEST_TOKEN="$process"
        status=0
        php -d pcov.enabled="$([ -z "$reports" ] && echo 0 || echo 1)" bin/phpunit "$@" > "$work/$process.log" 2>&1 || status=$?
        echo "$status" > "$work/$process.status"
    ) &
    process=$((process + 1))
done
wait

failed=0
process=1
while [ "$process" -le "$processes" ]; do
    echo "--- Process $process of $processes"
    cat "$work/$process.log"
    [ "$(cat "$work/$process.status")" = 0 ] || failed=1
    process=$((process + 1))
done
[ "$failed" = 0 ] || exit 1
[ -z "$reports" ] || php bin/merge-coverage "$reports" "$work"/[0-9]*/
