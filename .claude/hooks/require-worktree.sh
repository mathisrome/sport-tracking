#!/bin/sh
# Claude Code PreToolUse hook (Edit, Write, MultiEdit, NotebookEdit): refuses to change a file of the
# main checkout while it is on main. Work happens in a worktree (EnterWorktree), on a branch named as
# CLAUDE.md says ("Git"). Files outside the repository (memory, scratchpad, plans) and worktrees are
# not concerned.
set -u

file=$(jq -r '.tool_input.file_path // .tool_input.notebook_path // empty')
[ -n "$file" ] || exit 0

# The file may not exist yet: go up to the first folder that does.
dir=$(dirname "$file")
while [ ! -d "$dir" ]; do dir=$(dirname "$dir"); done

top=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
# A linked worktree has a git dir other than the common one: nothing to refuse.
[ "$(git -C "$top" rev-parse --absolute-git-dir)" = "$(git -C "$top" rev-parse --path-format=absolute --git-common-dir)" ] || exit 0
[ "$(git -C "$top" branch --show-current)" = main ] || exit 0
# A git-ignored file (settings.local.json, CLAUDE.local.md) only exists in this checkout.
git -C "$top" check-ignore -q -- "$file" && exit 0

echo "Refused: $file is in the main checkout, on main." >&2
if [ "${CLAUDE_CODE_REMOTE:-}" = true ]; then
    # Cloud session: the VM only has this clone, a worktree would isolate from nothing.
    echo "Cloud session: first create the branch here, git switch -c <type>/<issue>-<slug> (docs/dev-environment.md, \"Cloud session\")." >&2
else
    echo "First enter a worktree (EnterWorktree tool), then rename its branch: git branch -m <type>/<issue>-<slug>." >&2
fi
exit 2
