#!/bin/sh
# Tests of review-verdict.sh: the risk, the count of open important findings and the summary drawn from the
# answers of the code review and the security review.
#
#   sh .github/ci/tests/review-verdict.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
script="$here/../review-verdict.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
failures=0
SHA=1111111111111111111111111111111111111111

fail() { echo "FAIL: $1" >&2; failures=$((failures + 1)); }

# reset: two reviews with nothing open, no sensitive nor watched path.
reset() {
    rm -rf "$tmp/r" && mkdir "$tmp/r"
    printf '%s' '{"risk":"low","important_findings":0,"answered_important":0,"summary":"No code issue."}' > "$tmp/r/code.json"
    printf '%s' '{"important_findings":0,"answered_important":0,"summary":"No security issue."}' > "$tmp/r/security.json"
    : > "$tmp/r/sensitive.txt"
    : > "$tmp/r/watched.txt"
}
# set_field <code|security> <jq assignment>
set_field() { jq -c "$2" "$tmp/r/$1.json" > "$tmp/new.json" && mv "$tmp/new.json" "$tmp/r/$1.json"; }
# verdict <expected output> <description>
verdict() {
    got=$(sh "$script" "$tmp/r" "$SHA" "$tmp/summary.md" 2> /dev/null) || got="refused"
    [ "$got" = "$1" ] || fail "$2: \"$got\" instead of \"$1\""
}
# says <line> <description>: a whole line of the summary.
says() { grep -q -x -F -- "$1" "$tmp/summary.md" || fail "$2: no line \"$1\" in the summary"; }

reset; verdict 'low 0' "two clean reviews"
[ "$(head -n 1 "$tmp/summary.md")" = '## Claude review' ] || fail "the merge gate finds the summary by its first line"
says '**Risk: low**' "the risk"
says 'No code issue.' "the code review's summary"
says 'No security issue.' "the security review's summary"
says "<sub>Commit $SHA</sub>" "the commit the merge gate looks for"

reset; set_field code '.important_findings = 2'; verdict 'low 2' "open findings of the code review"
reset; set_field security '.important_findings = 1'; verdict 'low 1' "an open finding of the security review alone"
reset; set_field code '.important_findings = 2'; set_field security '.important_findings = 1'; verdict 'low 3' "findings of both"
reset; set_field security '.answered_important = 1'; verdict 'sensitive 0' "a security finding closed by a reply: a human decides"
says '1 important finding(s) closed by a reply, without a fix: a human decides.' "the closed finding"
reset; set_field code '.answered_important = 1'; verdict 'sensitive 0' "a code finding closed by a reply"

reset; echo src/Entity/Program.php > "$tmp/r/watched.txt"; verdict 'medium 0' "a watched path is never low"
says '- `src/Entity/Program.php`' "the watched path"
reset; echo src/Security/X.php > "$tmp/r/sensitive.txt"; verdict 'sensitive 0' "a sensitive path"
says '- `src/Security/X.php`' "the sensitive path"
reset; rm "$tmp/r/sensitive.txt"; verdict 'sensitive 0' "without the list of sensitive paths"
reset; set_field code 'del(.risk)'; verdict 'sensitive 0' "without a level"

# A review that didn't answer lets nothing through.
for review in code security; do
    reset; rm "$tmp/r/$review.json"; verdict refused "$review: answer missing"
    reset; : > "$tmp/r/$review.json"; verdict refused "$review: answer empty"
    reset; echo 'oops' > "$tmp/r/$review.json"; verdict refused "$review: answer unreadable"
    reset; set_field "$review" 'del(.important_findings)'; verdict refused "$review: no count"
done

if [ "$failures" -gt 0 ]; then
    echo "$failures failure(s)." >&2
    exit 1
fi
echo "review-verdict.sh: all tests pass."
