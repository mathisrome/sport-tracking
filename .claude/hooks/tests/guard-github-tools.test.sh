#!/bin/sh
# Tests of guard-github-tools.sh, through its matcher in .claude/settings.json: the GitHub tools it
# refuses, those it lets through, and a request it can't read.
#
#   sh .claude/hooks/tests/guard-github-tools.test.sh
set -u

hooks=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tmp=$(cd "$tmp" && pwd -P)

fails=0
out=''
check() { # check <name> <command…>
    name=$1; shift
    if "$@"; then echo "ok: $name"; else echo "FAIL: $name (output: $out)"; fails=$((fails + 1)); fi
}

matcher=$(jq -r '.hooks.PreToolUse[].matcher | select(startswith("mcp__"))' "$hooks/../settings.json")
github() { # github <tool> <JSON input>: 0 if allowed, 2 if refused, by the matcher then the hook
    printf 'mcp__github__%s\n' "$1" | grep -qE "^($matcher)$" || return 0
    out=$(printf '{"tool_name":"mcp__github__%s","tool_input":%s}' "$1" "$2" | sh "$hooks/guard-github-tools.sh" 2>&1)
}
refused() { github "$@"; [ $? -eq 2 ]; }
for tool in merge_pull_request enable_pr_auto_merge push_files create_or_update_file delete_file \
    create_release actions_run_trigger run_workflow rerun_workflow_run rerun_failed_jobs label_write; do
    check "$tool: refused" refused "$tool" '{}'
done
check "label changed on a PR: refused" refused issue_write '{"method":"update","labels":["bug"]}'
check "labels removed by update_issue: refused" refused update_issue '{"labels":[]}'
check "issue created with a risk label: refused" refused issue_write '{"method":"create","labels":["risk:low"]}'
check "issue created with risk:sensitive: refused" refused issue_write '{"method":"create","labels":["risk:sensitive"]}'
check "issue created with another label: allowed" github issue_write '{"method":"create","labels":["user-story"]}'
check "issue closed without touching the labels: allowed" github issue_write '{"method":"update","state":"closed"}'
check "issue_write whose input is a string, unreadable for jq: refused" refused issue_write '"text"'
check "issue_write without input: allowed" github issue_write 'null'
unread() { # unread <raw input> [PATH]: 2 if the hook refuses a request it can't read
    printf '%s' "$1" | PATH="${2:-$PATH}" /bin/sh "$hooks/guard-github-tools.sh" 2>/dev/null
    [ $? -eq 2 ]
}
check "input that isn't JSON: refused" unread 'not json'
mkdir -p "$tmp/nojq"
check "jq missing: refused" unread '{"tool_name":"mcp__github__merge_pull_request","tool_input":{}}' "$tmp/nojq"
check "PR created: allowed" github create_pull_request '{}'
check "file read: allowed" github get_file_contents '{}'

[ $fails -eq 0 ] && echo "guard-github-tools: all tests pass" || echo "guard-github-tools: $fails failure(s)"
exit $fails
