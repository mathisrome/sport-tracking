#!/bin/sh
# Claude Code PostToolUse hook: formats the PHP file Claude just wrote or edited with php-cs-fixer,
# inside the php container. Never blocks: when the container is down or the file is not one
# php-cs-fixer handles, it does nothing (the git pre-commit hook still runs).
set -u

file=$(jq -r '.tool_input.file_path // empty')
case "$file" in *.php) ;; *) exit 0 ;; esac
[ -f "$file" ] || exit 0

dir=$(dirname "$file")
top=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0
rel="${file#"$top"/}"

# The checkout's own stack, else the main checkout's for a worktree under it, else a throwaway
# container (see .githooks/lib/docker-php.sh).
. "$(dirname "$0")/../../.githooks/lib/docker-php.sh"

# A worktree under the main checkout may have no vendor/ of its own: the main checkout's then
# formats it (the same php-cs-fixer, mounted on /app/vendor).
fixer=vendor/bin/php-cs-fixer
if [ ! -f "$top/vendor/autoload.php" ]; then
    [ "$docker_php_mode" = sub ] || exit 0
    fixer=/app/vendor/bin/php-cs-fixer
fi

docker_php "$fixer" fix --config=.php-cs-fixer.dist.php --quiet --path-mode=intersection -- "$rel" \
    >/dev/null 2>&1
exit 0
