#!/bin/sh
# Claude Code PostToolUse hook: formats the PHP file Claude just wrote or edited with
# php-cs-fixer, inside the php container. Never blocks: when the container is down or the
# file is not one php-cs-fixer handles, it does nothing (the git pre-commit hook still runs).
set -u

file=$(jq -r '.tool_input.file_path // empty')
case "$file" in *.php) ;; *) exit 0 ;; esac
[ -f "$file" ] || exit 0

dir=$(dirname "$file")
top=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
rel="${file#"$top"/}"

# The checkout's own stack (a worktree runs one, with its own vendor/) ...
if docker compose --project-directory "$top" exec -T php \
    vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --quiet --path-mode=intersection -- "$rel" \
    >/dev/null 2>&1; then
    exit 0
fi

# ... else the main checkout's stack, as .githooks/pre-commit does: it mounts the main checkout on
# /app, a worktree in .claude/worktrees/ is a sub-folder of it, and may have no vendor/ of its own.
main=$(cd "$(git -C "$dir" rev-parse --git-common-dir)/.." && pwd)
case "$top" in "$main"|"$main"/*) ;; *) exit 0 ;; esac
docker compose --project-directory "$main" exec -T -w "/app${top#"$main"}" php \
    /app/vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --quiet --path-mode=intersection -- "$rel" \
    >/dev/null 2>&1
exit 0
