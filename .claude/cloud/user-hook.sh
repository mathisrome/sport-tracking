#!/bin/sh
# Runs one of the repository's hooks from the user's settings (installed by install-user-hooks.sh).
#
#   user-hook.sh <repository> <hook command, as written in .claude/settings.json>
#
# Gives the hook CLAUDE_PROJECT_DIR, and replaces the input's cwd with the repository when the session
# works outside any git repository (the folder holding the clones). An unreadable input is passed as
# is: the hook decides.
#
# The hook runs even if the session also loaded the repository's settings: nothing says for sure that
# it did (Claude Code ignores the hooks of a folder it doesn't trust). It then runs twice: the guards
# only read, php-cs-fixer.sh formats the same file twice, and session-start.sh starts stack.sh twice,
# whose lock makes the second wait for the first. A duplicate guard beats none.
# The exit code and outputs are the hook's (2 refuses the call).
set -u

repo=$1
cmd=$2

input=$(cat)
cwd=$(printf '%s' "$input" | jq -r '.cwd // empty' 2>/dev/null)
if ! git -C "${cwd:-.}" rev-parse --show-toplevel > /dev/null 2>&1; then
    if moved=$(printf '%s' "$input" | jq -c --arg r "$repo" '.cwd = $r' 2>/dev/null); then
        input=$moved
    fi
fi

printf '%s' "$input" | CLAUDE_PROJECT_DIR=$repo sh -c "$cmd"
