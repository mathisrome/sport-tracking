#!/bin/sh
# Tests of merge-gate.sh, with a fake gh that replays GitHub answers: a PR that meets every condition
# passes, and each missing condition, one at a time, gets it refused.
#
#   sh .claude/hooks/tests/merge-gate.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
gate="$here/../merge-gate.sh"
bin=$(mktemp -d)
trap 'rm -rf "$bin"' EXIT

SHA=1111111111111111111111111111111111111111

# The fake gh: returns the FAKE_* variable matching the call, filtered by --jq as gh would.
cat > "$bin/gh" <<'GH'
#!/bin/sh
filter=''
prev=''
slurp=0
for arg in "$@"; do
    [ "$prev" = --jq ] && filter=$arg
    [ "$arg" = --slurp ] && slurp=1
    prev=$arg
done
case "$*" in
    *"repos/{owner}/{repo}"*) out='{"full_name":"mathisrome/sport-tracking"}' ;;
    *"/check-runs"*) [ -z "${FAKE_RUNS_FAIL:-}" ] || exit 1; out=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq -c '{check_runs: .}') ;;
    *"/commits/"*"/status"*) out=$(printf '%s' "$FAKE_STATUSES" | jq -c '{statuses: .}') ;;
    *"/issues/"*"/comments"*) out=$FAKE_COMMENTS ;;
    *"/pulls/"*"/files"*) out=$FAKE_FILES ;;
    *"/pulls/"*) out=$FAKE_VIEW ;;
    *"/contents/.github/sensitive-paths.txt"*) out=$(jq -n --arg c "$(printf '%s' "$FAKE_PATTERNS" | base64)" '{content: $c}') ;;
    *"/compare/main..."*) out=$FAKE_COMPARE ;;
    *"/compare/"*) out=$FAKE_UX_COMPARE ;;
    "run list"*) out=$FAKE_RUNS ;;
    *) echo "fake gh: unexpected call: $*" >&2; exit 1 ;;
esac
# --slurp returns an array of pages; FAKE_PAGES splits the comments into pages of that size. The check
# runs (one object per page) fit on one page.
if [ "$slurp" = 1 ]; then
    case "$*" in
        *"/check-runs"*) [ -z "${FAKE_RUNS_FAIL:-}" ] || exit 1; out="[$out]" ;;
        *) out=$(printf '%s' "$out" | jq -c --argjson n "${FAKE_PAGES:-100}" '[range(0; length; $n) as $i | .[$i:$i + $n]]') ;;
    esac
fi
if [ -n "$filter" ]; then printf '%s' "$out" | jq -r "$filter"; else printf '%s\n' "$out"; fi
GH
chmod +x "$bin/gh"
PATH="$bin:$PATH"
export PATH

# The answers are literal JSON, read by jq in the fake gh: their quotes aren't shell.
# shellcheck disable=SC2089,SC2090
reset() {
    FAKE_VIEW=$(jq -n --arg sha "$SHA" '{
        state: "open", base: {ref: "main"}, head: {sha: $sha},
        labels: [{name: "risk:medium"}]}')
    FAKE_RUNS_CHECKS='[
        {"name": "checks", "status": "completed", "conclusion": "success"},
        {"name": "review", "status": "completed", "conclusion": "success"},
        {"name": "tests", "status": "completed", "conclusion": "success"},
        {"name": "reuse", "status": "completed", "conclusion": "skipped"}]'
    # Reset too: in macOS's sh, `FAKE_RUNS_FAIL=1 merge …` outlives the call.
    FAKE_RUNS_FAIL=''
    FAKE_STATUSES='[]'
    FAKE_COMMENTS=$(jq -n --arg sha "$SHA" '[
        {body: "<!-- local-review:code -->\nCode review: no finding."},
        {body: "<!-- local-review:security -->\nSecurity review: no vulnerability."},
        {user: {login: "github-actions[bot]"}, body: "## Claude review\n\nold\n\n<sub>Commit 0000000000000000000000000000000000000000</sub>"},
        {user: {login: "github-actions[bot]"}, body: ("## Claude review\n\n**Risk: medium**\n\n<sub>Commit " + $sha + "</sub>")}
    ]')
    FAKE_FILES='[{"filename": "src/Service/ProgramEditor.php"}]'
    FAKE_PATTERNS='# comment
^src/Security/
^\.github/'
    FAKE_COMPARE='{"behind_by": 0}'
    FAKE_RUNS='[{"status": "completed", "conclusion": "success"}]'
    # From the UX review's commit to the head commit: a file that isn't display.
    FAKE_UX_COMPARE='{"status": "ahead", "files": [{"filename": "src/Service/X.php"}]}'
    FAKE_PAGES=100
    export FAKE_VIEW FAKE_RUNS_CHECKS FAKE_STATUSES FAKE_COMMENTS FAKE_FILES FAKE_PATTERNS FAKE_COMPARE FAKE_RUNS FAKE_UX_COMPARE FAKE_PAGES
}

failures=0
# expect <expected code> <pattern expected in standard error, empty if none> <description> -- <arguments>
expect() {
    code=$1 pattern=$2 name=$3
    shift 4
    err=$("$gate" . "$@" 2>&1 >/dev/null)
    got=$?
    if [ "$got" -ne "$code" ] || { [ -n "$pattern" ] && ! printf '%s' "$err" | grep -q -- "$pattern"; }; then
        echo "FAIL: $name (code $got, expected $code)"
        printf '%s\n' "$err" | sed 's/^/    /'
        failures=$((failures + 1))
    else
        echo "ok: $name"
    fi
}
merge() { expect "$@" -- 42 --squash --match-head-commit "$SHA"; }
# human <yes|no> <description>: does the last refusal hand the PR over to a human? Only the refusals
# that are a human's say so; the others say what to fix or wait for.
human() {
    if printf '%s' "$err" | grep -q "a human's to merge"; then said=yes; else said=no; fi
    if [ "$said" = "$1" ]; then
        echo "ok: $2"
    else
        echo "FAIL: $2 (handed over to a human: $said, expected $1)"
        printf '%s\n' "$err" | sed 's/^/    /'
        failures=$((failures + 1))
    fi
}

reset; merge 0 '' "a PR that meets everything passes" --
reset; expect 2 'match-head-commit' "without --match-head-commit" -- 42 --squash
reset; expect 2 'squash' "without --squash" -- 42 --match-head-commit "$SHA"
reset; expect 2 'admin' "with --admin" -- 42 --squash --admin --match-head-commit "$SHA"
human no "--admin: fix the command, not a human"
reset; expect 2 'auto' "with --auto" -- 42 --squash --auto --match-head-commit "$SHA"
reset; expect 2 'repo' "with --repo to another repository" -- 42 --squash --repo x/y --match-head-commit "$SHA"
reset; expect 0 '' "with --repo to this repository" -- 42 --repo mathisrome/sport-tracking --squash --match-head-commit "$SHA"
reset; expect 2 'PR number' "without a PR number" -- --squash --match-head-commit "$SHA"
reset; expect 2 'push arrived' "another head commit" -- 42 --squash --match-head-commit 2222222222222222222222222222222222222222

reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.state = "closed"'); merge 2 'not open' "a closed PR" --
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.base.ref = "release"'); merge 2 "doesn't target main" "a PR that doesn't target main" --
human yes "a PR that doesn't target main is a human's"
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq '.[0].status = "in_progress" | .[0].conclusion = null'); merge 2 'not green' "a check in progress" --
human no "a check in progress: wait, not a human"
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq '.[0].status = "in_progress" | .[0].conclusion = null'); merge 2 'gh pr checks 42 --watch' "a check in progress: says how to wait" --
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq '.[1].conclusion = "failure"'); merge 2 'not green' "the review failed" --
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq '.[1].conclusion = "cancelled"'); merge 2 'not green' "the review cancelled" --
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq 'del(.[1])'); merge 2 'review' "the review missing" --
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq 'del(.[2])'); merge 2 'tests' "the tests missing" --
reset; FAKE_RUNS_CHECKS=$(printf '%s' "$FAKE_RUNS_CHECKS" | jq 'del(.[0])'); merge 2 'checks' "the checks missing" --
reset; FAKE_STATUSES='[{"context": "ext", "state": "pending"}]'; merge 2 'not green' "an external status pending" --
reset; FAKE_RUNS_FAIL=1 merge 2 'cannot read the checks' "unreadable checks" --
reset; FAKE_STATUSES='[{"context": "ext", "state": "success"}]'; merge 0 '' "a successful external status passes" --
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.labels = [{name: "risk:sensitive"}]'); merge 2 'sensitive' "a risk:sensitive PR" --
human yes "a risk:sensitive PR is a human's"
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.labels = []'); merge 2 "no risk label" "a PR without a label" --
human yes "a PR without a label is a human's"
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.labels = [{name: "risk:low"}, {name: "risk:sensitive"}]'); merge 2 'risk' "two risk labels" --
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.labels = [{name: "risk:low"}]'); merge 0 '' "a risk:low PR passes" --
reset; FAKE_VIEW=$(printf '%s' "$FAKE_VIEW" | jq '.labels = [{name: "risk:low"}, {name: "needs-human"}]'); merge 0 '' "another label next to risk:low passes" --
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq 'del(.[3])'); merge 2 'summary' "the summary of an old commit" --
human no "the Claude review not finished: wait, not a human"
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '.[3].user.login = "mathisrome"'); merge 2 'summary' "a summary posted by someone other than the CI" --
reset; FAKE_FILES='[{"filename": "src/Security/Voter/ProgramVoter.php"}]'; merge 2 'sensitive paths' "a sensitive path" --
human yes "a sensitive path is a human's"
reset; FAKE_FILES='[{"filename": "src/Service/X.php", "previous_filename": ".github/workflows/ci.yaml"}]'; merge 2 'sensitive paths' "a rename from a sensitive path" --
reset; FAKE_PATTERNS=''; merge 2 'sensitive-paths' "the sensitive path list unreadable" --
reset; FAKE_COMPARE='{"behind_by": 3}'; merge 2 'behind main' "a branch behind main" --
human no "a branch behind: merge main, not a human"
reset; FAKE_RUNS='[{"status": "completed", "conclusion": "failure"}]'; merge 2 'main' "main's CI failed" --
reset; FAKE_RUNS='[{"status": "in_progress", "conclusion": ""}]'; merge 2 'still running' "main's CI in progress" --
human no "main's CI in progress: wait, not a human"
reset; FAKE_RUNS='[{"status": "completed", "conclusion": "cancelled"}, {"status": "completed", "conclusion": "success"}]'; merge 0 '' "a cancelled run on main, the previous one green" --
reset; FAKE_RUNS='[{"status": "completed", "conclusion": "cancelled"}, {"status": "completed", "conclusion": "failure"}]'; merge 2 'failed' "a cancelled run on main, the previous one red" --
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq 'del(.[0])'); merge 2 'code-review' "without a code review report" --
human no "a local report not published: publish it, not a human"
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '.[0].body = "Reply: the report will follow, with <!-- local-review:code --> on top."')
merge 2 'code-review' "a comment quoting the marker without starting with it is not a report" --
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '.[1].body = "See below.\n<!-- local-review:security -->\nSecurity review"')
merge 2 'security-review' "a security marker on the 2nd line is not a report" --
reset; FAKE_PAGES=1; merge 0 '' "reports and summary on different pages" --
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '. += [{user: {login: "github-actions[bot]"}, body: "## Claude review\n\nnew, in progress"}]')
FAKE_PAGES=2; merge 2 'summary' "only the latest summary counts, even on another page" --
reset; FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq 'del(.[1])'); merge 2 'security-review' "without a security review report" --
reset; FAKE_FILES='[{"filename": "templates/base.html.twig"}]'; merge 2 'ux-review' "the display changes without a UX report" --
reset; FAKE_FILES='[{"filename": "translations/messages.fr.yaml"}]'; merge 2 'ux-review' "a translation changes without a UX report" --
reset; FAKE_FILES='[{"filename": "src/Twig/Components/ProgramList.php"}]'; merge 2 'ux-review' "a Twig component changes without a UX report" --

# UX report: it names the reviewed commit, and the PR's display hasn't changed since.
UX_SHA=3333333333333333333333333333333333333333
ux_report() {
    FAKE_FILES='[{"filename": "templates/base.html.twig"}, {"filename": "src/Service/X.php"}]'
    FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq --arg c "$1" '. += [{body: ("<!-- local-review:ux -->\nUX review: no finding.\n\n" + $c)}]')
}
reset; ux_report "Commit $SHA"; merge 0 '' "the display changes with a UX report of the head commit" --
reset; ux_report "Commit $UX_SHA"; merge 0 '' "UX report of an ancestor, no display changed since" --
reset; ux_report ''; merge 2 "doesn't name the reviewed commit" "UX report without a commit" --
human no "a UX report without a commit: publish it again, not a human"
reset; ux_report "Commit $UX_SHA"
FAKE_UX_COMPARE='{"status": "ahead", "files": [{"filename": "src/Service/X.php"}, {"filename": "templates/base.html.twig"}]}'
merge 2 'templates/base.html.twig' "the display changed since the UX report" --
reset; ux_report "Commit $UX_SHA"; FAKE_UX_COMPARE='{"status": "diverged", "files": []}'; merge 2 "not an ancestor" "UX report of a commit outside the branch" --
reset; ux_report "Commit $UX_SHA"
FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '. += [{body: "<!-- local-review:ux -->\nNew review, without a commit."}]')
merge 2 "doesn't name the reviewed commit" "only the latest UX report counts" --
reset; ux_report "Commit $SHA"
FAKE_COMMENTS=$(printf '%s' "$FAKE_COMMENTS" | jq '. += [{body: "<!-- local-review:ux -->\nNew review, without a commit."}]')
FAKE_PAGES=5; merge 2 "doesn't name the reviewed commit" "the latest UX report on another page than the old one" --
reset; ux_report "Commit $UX_SHA"
FAKE_UX_COMPARE=$(jq -n '{status: "ahead", files: [range(300) | {filename: "src/F\(.).php"}]}')
merge 2 '300 files' "comparison truncated at 300 files" --

if [ "$failures" -eq 0 ]; then echo "All cases pass."; else echo "$failures case(s) failed."; exit 1; fi
