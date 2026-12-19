#!/bin/sh
# Claude Code PreToolUse hook (GitHub tools of an MCP server, a cloud session's included): the
# counterpart of guard-bash.sh for what doesn't go through Bash. Refuses a merge, a file written
# through the API (without the git hooks), a release, a workflow started or re-run, and a label set
# on an existing issue or PR, or a risk:* label (risk:low, risk:medium, risk:sensitive: the CI's
# review sets them). Creating an issue with other labels passes. The list of tools this hook sees is
# the matcher in .claude/settings.json.
# A request it can't read (jq missing, unreadable input) is refused: a guard in doubt refuses.
set -u

doubt() {
    echo "Refused: the request couldn't be read (jq missing or unreadable input), and this hook refuses when in doubt." >&2
    exit 2
}

input=$(cat)
tool=$(printf '%s' "$input" | jq -r '.tool_name // empty' 2>/dev/null) && [ -n "$tool" ] || doubt
case "${tool##*__}" in
    merge_pull_request|enable_pr_auto_merge)
        why="a merge goes through gh pr merge and its gate, or through a human." ;;
    push_files|create_or_update_file|delete_file)
        why="commit and push with git, where the repository's hooks check the change." ;;
    create_release|actions_run_trigger|run_workflow|rerun_workflow_run|rerun_failed_jobs)
        why="a release or a workflow started by hand is a human's call." ;;
    label_write)
        why="labels are managed by a human, and the risk label by the CI's review." ;;
    issue_write|update_issue)
        # jq -e: 0 if the rule applies, 1 if it doesn't, more if the input is unreadable.
        printf '%s' "$input" | jq -e --arg tool "${tool##*__}" '.tool_input
            | has("labels") and ($tool == "update_issue" or .method == "update" or (.labels | tostring | test("risk:"; "i")))' >/dev/null 2>&1
        case $? in 0) ;; 1) exit 0 ;; *) doubt ;; esac
        why="changing the labels of an issue or a PR is the CI review's or a human's call." ;;
    *) exit 0 ;;
esac
echo "Refused: $why" >&2
exit 2
