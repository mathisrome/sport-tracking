#!/bin/sh
# Tests of require-worktree.sh, on a temporary repository: a write is refused in the main checkout on
# main, and passes elsewhere.
#
#   sh .claude/hooks/tests/require-worktree.test.sh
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
says() { printf '%s' "$out" | grep -q -- "$1"; }
write() { # write <file>: sets $out and $status
    out=$(printf '{"tool_input":{"file_path":"%s"}}' "$1" | sh "$hooks/require-worktree.sh" 2>&1)
    status=$?
}

repo="$tmp/repo"
git init -q -b main "$repo"
echo ignored.txt > "$repo/.gitignore"
git -C "$repo" -c user.name=test -c user.email=test@example.invalid commit -q --allow-empty -m init
git -C "$repo" worktree add -q -b feat/wt "$repo/.claude/worktrees/wt"

write "$repo/a.txt"
check "main checkout, on main: write refused" [ "$status" -eq 2 ]
check "main checkout, on main: asks for a worktree" says "EnterWorktree"
write "$repo/new/folder/a.txt"
check "main checkout, on main: file in a folder to create refused" [ "$status" -eq 2 ]
write "$repo/ignored.txt"
check "main checkout, on main: git-ignored file allowed" [ "$status" -eq 0 ]
write "$repo/.claude/worktrees/wt/a.txt"
check "worktree: write allowed" [ "$status" -eq 0 ]
write "$tmp/a.txt"
check "outside any repository: write allowed" [ "$status" -eq 0 ]
git -C "$repo" switch -q -c feat/x
write "$repo/a.txt"
check "main checkout, on a branch: write allowed" [ "$status" -eq 0 ]

[ $fails -eq 0 ] && echo "require-worktree: all tests pass" || echo "require-worktree: $fails failure(s)"
exit $fails
