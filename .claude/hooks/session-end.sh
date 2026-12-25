#!/bin/sh
# Claude Code SessionEnd hook: at the end of a session that worked in a worktree
# (.claude/worktrees/…), stops that worktree's Docker stack, so that an archived or closed session
# doesn't leave its containers running. The data stays (down without -v): a `docker compose up -d`
# in the worktree starts it again as it was.
#
# Does nothing:
#   - in the main checkout (its stack serves outside sessions);
#   - on /clear or /resume (the session, or the next one, goes on in the same folder);
#   - when another Claude Code session still works in the same worktree.
#
# The stop runs in the background, detached: the session ends without waiting for it.
set -u

input=$(cat)
reason=$(printf '%s' "$input" | jq -r '.reason // empty')
case "$reason" in
    clear | resume) exit 0 ;;
esac

cwd=$(printf '%s' "$input" | jq -r '.cwd // empty')
[ -n "$cwd" ] || cwd=${CLAUDE_PROJECT_DIR:-.}
top=$(git -C "$cwd" rev-parse --show-toplevel 2>/dev/null) || exit 0

# Only a linked worktree, kept under .claude/worktrees/: its git dir differs from the common one.
[ "$(git -C "$top" rev-parse --absolute-git-dir)" != "$(git -C "$top" rev-parse --path-format=absolute --git-common-dir)" ] || exit 0
case "$top" in
    */.claude/worktrees/*) ;;
    *) exit 0 ;;
esac

# The processes we descend from (the session that ends) don't count as another session.
ancestors=" "
pid=$$
while [ -n "$pid" ] && [ "$pid" -gt 1 ] 2>/dev/null; do
    ancestors="$ancestors$pid "
    pid=$(ps -o ppid= -p "$pid" 2>/dev/null | tr -d ' ')
done

# Another Claude Code session whose current folder is in this worktree: the stack stays. The app's
# binary is called claude, the CLI installed by npm runs under node: a host node process in the
# worktree also keeps the stack, which costs nothing. Without lsof, there is no way to know: the
# stack stays.
command -v lsof >/dev/null 2>&1 || exit 0
others=$(lsof -a -c claude -c node -d cwd -Fpn 2>/dev/null | awk -v top="$top" -v anc="$ancestors" '
    /^p/ { pid = substr($0, 2) }
    /^n/ {
        path = substr($0, 2)
        if ((path == top || index(path, top "/") == 1) && index(anc, " " pid " ") == 0) print pid
    }')
[ -z "$others" ] || exit 0

command -v docker >/dev/null 2>&1 || exit 0
# In its own process session, to outlive Claude Code and its hooks (setsid on Linux, Perl on macOS,
# which has no setsid).
if command -v setsid >/dev/null 2>&1; then
    detach() { setsid "$@"; }
else
    detach() { perl -MPOSIX -e 'POSIX::setsid(); exec @ARGV or exit 127' "$@"; }
fi
detach docker compose --project-directory "$top" --profile '*' down --remove-orphans </dev/null >/dev/null 2>&1 &
exit 0
