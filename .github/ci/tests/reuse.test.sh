#!/bin/sh
# The fake gh's answers are literal JSON, read by jq: their quotes are not shell.
# shellcheck disable=SC2089,SC2090
#
# Tests of reuse.sh, with a fake gh that replays GitHub's answers: content already checked is reused,
# and each missing condition, one by one, runs everything again.
#
#   sh .github/ci/tests/reuse.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
bin=$(mktemp -d)
trap 'rm -rf "$bin"' EXIT

REPO=acme/sport-tracking
SHA=1111111111111111111111111111111111111111
HEAD=2222222222222222222222222222222222222222
PARENT=3333333333333333333333333333333333333333

# The fake gh: prints the FAKE_* variable matching the call, filtered by --jq as gh would. An empty
# variable is a read error.
cat > "$bin/gh" <<GH
#!/bin/sh
case "\$2" in
    repos/$REPO/actions/workflows/ci.yaml/runs?event=pull_request\&head_sha=$HEAD\&*) out=\$FAKE_PR_RUNS ;;
    repos/$REPO/actions/workflows/ci.yaml/runs?branch=main\&head_sha=$SHA\&*) out=\$FAKE_MAIN_RUNS ;;
    repos/$REPO/commits/$SHA/pulls) out=\$FAKE_PULLS ;;
    repos/$REPO/git/commits/$SHA) out=\$FAKE_COMMIT ;;
    repos/$REPO/git/commits/$HEAD) out=\$FAKE_HEAD ;;
    repos/$REPO/compare/$PARENT...$HEAD) out=\$FAKE_COMPARE ;;
    repos/$REPO/issues/60/events*) out=\$FAKE_EVENTS ;;
    *) echo "unexpected call: \$*" >> "$bin/unexpected"; exit 1 ;;
esac
# FAKE_FAILURES: number of calls that fail first. FAKE_LATE: number of reads where the pull request
# is not attached to the commit yet.
count() { n=\$(cat "$bin/\$1" 2>/dev/null || echo 0); echo \$((n + 1)) > "$bin/\$1"; echo "\$n"; }
[ "\$(count calls)" -ge "\$FAKE_FAILURES" ] || exit 1
case "\$2" in */pulls) [ "\$(count pulls)" -ge "\$FAKE_LATE" ] || out='[]' ;; esac
[ -n "\$out" ] || exit 1
printf '%s' "\$out" | jq -r "\$4"
GH
chmod +x "$bin/gh"
PATH="$bin:$PATH"
REUSE_DELAY=0
export PATH REUSE_DELAY

runs() { printf '{"workflow_runs": [%s]}' "$1"; }
OK='{"status": "completed", "conclusion": "success"}'
KO='{"status": "completed", "conclusion": "failure"}'
CANCELLED='{"status": "completed", "conclusion": "cancelled"}'
RUNNING='{"status": "in_progress", "conclusion": null}'
# A run of ci.yaml on main: event, status, conclusion.
main_run() { printf '{"event": "%s", "status": "%s", "conclusion": %s}' "$1" "$2" "$3"; }
MAIN_OK=$(main_run push completed '"success"')
# A pull request: merge date, base, merge commit.
pr() { printf '[{"number": 60, "merged_at": %s, "base": {"ref": "%s"}, "merge_commit_sha": "%s", "head": {"sha": "%s"}}]' "$1" "$2" "$3" "$HEAD"; }

reset() {
    rm -f "$bin/calls" "$bin/pulls"
    FAKE_FAILURES=0
    FAKE_LATE=0
    FAKE_PR_RUNS=$(runs "$OK")
    FAKE_MAIN_RUNS=$(runs "$MAIN_OK")
    FAKE_PULLS=$(pr '"2026-12-01T10:00:00Z"' main "$SHA")
    FAKE_COMMIT='{"tree": {"sha": "aaa"}, "parents": [{"sha": "'"$PARENT"'"}]}'
    FAKE_HEAD='{"tree": {"sha": "aaa"}}'
    FAKE_COMPARE='{"behind_by": 0}'
    FAKE_EVENTS='[{"event": "labeled"}, {"event": "merged"}]'
    export FAKE_FAILURES FAKE_LATE FAKE_PR_RUNS FAKE_MAIN_RUNS FAKE_PULLS FAKE_COMMIT FAKE_HEAD FAKE_COMPARE FAKE_EVENTS
}

fails=0
# expect <answer> <excerpt of the reason> <label> [ref] [sha] [repo]
expect() {
    out=$(sh "$here/../reuse.sh" "${6-$REPO}" "${4-refs/heads/main}" "${5-$SHA}" 2> "$bin/err")
    code=$?
    if [ "$code" -ne 0 ] || [ "$out" != "$1" ] || ! grep -q -- "$2" "$bin/err"; then
        echo "FAIL: $3 (code $code, answer \"$out\", expected \"$1\"): $(cat "$bin/err")"
        fails=$((fails + 1))
    else
        echo "ok: $3"
    fi
}

reset; expect tests 'Same content as pull request #60' "main, same content as the pull request"
reset; FAKE_PULLS='[]'; expect none 'does not come' "a commit pushed outside a pull request"
reset; FAKE_PULLS=$(pr null main "$SHA"); expect none 'does not come' "a pull request never merged"
reset; FAKE_PULLS=$(pr '"2026-12-01T10:00:00Z"' develop "$SHA"); expect none 'does not come' "a pull request to another branch"
reset; FAKE_PULLS=$(pr '"2026-12-01T10:00:00Z"' main "$PARENT"); expect none 'does not come' "a pull request whose merge commit this is not"
reset; FAKE_HEAD='{"tree": {"sha": "bbb"}}'; expect none 'differs' "a different content"
reset; FAKE_COMPARE='{"behind_by": 2}'; expect none '2 commit' "a branch behind main"
reset; FAKE_EVENTS='[{"event": "base_ref_changed"}]'; expect none 'changed its base' "a pull request that changed its base"
reset; FAKE_EVENTS='[{"event": "automatic_base_change_succeeded"}]'; expect none 'changed its base' "a stacked pull request GitHub retargeted"
reset; FAKE_FAILURES=2; expect tests 'Same content' "two failed calls, then an answer"
reset; FAKE_FAILURES=3; expect none 'Cannot' "three failed calls"
reset; FAKE_LATE=2; expect tests 'Same content' "a pull request attached to the commit late"
reset; FAKE_LATE=3; expect none 'does not come' "a pull request never attached to the commit"
reset; FAKE_EVENTS=$(jq -nc '[range(100) | {event: "labeled"}]'); expect none 'too long' "a truncated history"
reset; FAKE_PR_RUNS=$(runs "$KO"); expect none 'fully pass' "the pull request's CI failed"
reset; FAKE_PR_RUNS=$(runs "$RUNNING"); expect none 'fully pass' "the pull request's CI still running"
reset; FAKE_PR_RUNS=$(runs "$OK, $CANCELLED"); expect none 'fully pass' "one cancelled run among others"
reset; FAKE_PR_RUNS=$(runs ''); expect none 'no run' "no CI on the pull request"
for var in FAKE_PULLS FAKE_COMMIT FAKE_HEAD FAKE_COMPARE FAKE_EVENTS FAKE_PR_RUNS; do
    reset; eval "$var=''"; expect none 'Cannot' "main, read error: $var"
done

# A version tag: only main's own runs on the commit count.
TAG=refs/tags/v1.0.0
reset; expect all "main's CI already passed" "a tag, main's CI passed" "$TAG"
reset; FAKE_MAIN_RUNS=$(runs "$MAIN_OK, $(main_run workflow_dispatch completed '"success"')"); expect all 'already passed' "a tag, main's CI passed twice" "$TAG"
reset; FAKE_FAILURES=2; expect all 'already passed' "a tag, two failed calls, then an answer" "$TAG"
reset; FAKE_FAILURES=3; expect none 'Cannot' "a tag, three failed calls" "$TAG"
reset; FAKE_MAIN_RUNS=''; expect none 'Cannot' "a tag, read error" "$TAG"
reset; FAKE_MAIN_RUNS='<html>'; expect none 'Cannot' "a tag, unreadable answer" "$TAG"
reset; FAKE_MAIN_RUNS='{"message": "Not Found"}'; expect none 'Cannot' "a tag, an answer without runs" "$TAG"
reset; FAKE_MAIN_RUNS=$(runs ''); expect none 'no run' "a tag, no run on main" "$TAG"
reset; FAKE_MAIN_RUNS=$(runs "$(main_run pull_request completed '"success"')"); expect none 'no run' "a tag, only a pull request's run" "$TAG"
for conclusion in failure cancelled skipped timed_out; do
    reset; FAKE_MAIN_RUNS=$(runs "$(main_run push completed "\"$conclusion\"")"); expect none 'fully pass' "a tag, main's CI: $conclusion" "$TAG"
done
reset; FAKE_MAIN_RUNS=$(runs "$(main_run push in_progress null)"); expect none 'fully pass' "a tag, main's CI still running" "$TAG"
reset; FAKE_MAIN_RUNS=$(runs "$MAIN_OK, $(main_run workflow_dispatch completed '"failure"')"); expect none 'fully pass' "a tag, a failed run by hand among others" "$TAG"

reset; expect none 'neither main' "a tag that is not a version" refs/tags/nightly
reset; expect none 'neither main' "another branch" refs/heads/other
reset; expect none 'neither main' "a branch named like a version" refs/heads/v1.0.0
reset; expect none 'Unreadable commit' "an unreadable commit" refs/heads/main abc
reset; expect none 'Unreadable repository' "an unreadable repository" refs/heads/main "$SHA" ''

if [ -f "$bin/unexpected" ]; then cat "$bin/unexpected"; fails=$((fails + 1)); fi
if [ "$fails" -gt 0 ]; then
    echo "$fails case(s) failed."
    exit 1
fi
echo "All cases pass."
