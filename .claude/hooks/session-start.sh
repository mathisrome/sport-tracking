#!/bin/sh
# Claude Code SessionStart hook. In a cloud session (CLAUDE_CODE_REMOTE=true), the VM is new and this
# checkout's stack is its only one: start it in the background, detached from the hook (a few minutes
# the first time, under 20 seconds once the setup script prepared it), and tell Claude how to wait for
# it. Elsewhere it does nothing. What it writes on stdout enters the session's context.
set -u

[ "${CLAUDE_CODE_REMOTE:-}" = true ] || exit 0

cwd=$(jq -r '.cwd // empty' 2>/dev/null)
[ -n "$cwd" ] || cwd=${CLAUDE_PROJECT_DIR:-.}
top=$(git -C "$cwd" rev-parse --show-toplevel 2>/dev/null) || exit 0
[ -x "$top/.claude/cloud/stack.sh" ] || exit 0

log=/tmp/sport-tracking-cloud.log
# Appended: the hook also runs on a resume or /clear, possibly while a start is in progress (stack.sh
# waits for it, then only redoes what is missing).
(cd "$top" && date && exec setsid nohup .claude/cloud/stack.sh up) >> "$log" 2>&1 < /dev/null &

cat <<TEXT
Cloud session: this checkout's Docker stack is starting in the background (log: $log).
Before using it, wait until it answers: run .claude/cloud/stack.sh up (in the background, or with a 10-minute timeout); it waits for the start in progress, then prints the URL.
TEXT
exit 0
