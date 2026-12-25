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

# The tests run without Symfony's debug mode, three times faster: the cache is built again, since nothing then checks
# that it is up to date. Outside debug, the keys of the push notifications are no longer made up (VapidKeys).
export APP_DEBUG=0
bin/console --env=test cache:clear --quiet
keys=$(bin/console --env=test app:push:create-keys)
export $keys

bin/phpunit --list-test-ids > "$work/all.txt"
process=1
while [ "$process" -le "$processes" ]; do
    sh .github/ci/shard.sh "$process" "$processes" < "$work/all.txt" > "$work/tests-$process.txt"
    (
        # The suffix of the database (doctrine.yaml), as Infection gives its threads: they find theirs made here, so
        # no fewer processes than `threads` in infection.json5.
        export TEST_TOKEN="$process"
        bin/console --env=test doctrine:database:create --if-not-exists --quiet
        bin/console --env=test doctrine:migrations:migrate --no-interaction --quiet
    )
    set -- --colors=always --test-id-filter-file "$work/tests-$process.txt"
    [ -z "$reports" ] || set -- "$@" --coverage-php "$work/$process/coverage.php" --log-junit "$work/$process/junit.xml"
    (
        export TEST_TOKEN="$process"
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
if [ "$failed" = 1 ]; then
    # Outside debug, a test that gets an error page doesn't say which exception made it.
    echo "--- Exceptions logged by the app, expected ones included"
    grep -hE '\.(CRITICAL|ERROR):' var/log/test.log | tail -n 60 | cut -c 1-1000 || true
    exit 1
fi
[ -z "$reports" ] || php bin/merge-coverage "$reports" "$work"/[0-9]*/
