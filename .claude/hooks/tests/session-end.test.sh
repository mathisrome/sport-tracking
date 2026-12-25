#!/bin/sh
# Tests of session-end.sh, on a small temporary repository and its worktree: a worktree's stack stops
# at the end of the session, not the main checkout's, nor on /clear, nor while another Claude Code
# session still works in the worktree. docker and lsof are replaced by fakes that write what they are
# asked.
#
#   sh .claude/hooks/tests/session-end.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
hook="$here/../session-end.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tmp=$(cd "$tmp" && pwd -P)

repo="$tmp/repo"
wt="$repo/.claude/worktrees/feature"
mkdir -p "$repo" "$tmp/bin"
git -C "$repo" init -q -b main
git -C "$repo" -c user.email=test@example.com -c user.name=test commit -q --allow-empty -m init
git -C "$repo" worktree add -q -b feat/x "$wt"
mkdir -p "$wt/src"

log="$tmp/docker.log"
cat > "$tmp/bin/docker" <<SH
#!/bin/sh
echo "\$*" >> "$log"
SH
# Fake lsof: prints the content of \$FAKE_LSOF (output in the -Fpn format).
cat > "$tmp/bin/lsof" <<'SH'
#!/bin/sh
[ -n "${FAKE_LSOF:-}" ] && printf '%s\n' "$FAKE_LSOF"
exit 0
SH
chmod +x "$tmp/bin/docker" "$tmp/bin/lsof"

fails=0
run() { # run <cwd> <reason>
    rm -f "$log"
    printf '{"cwd":"%s","reason":"%s","hook_event_name":"SessionEnd"}' "$1" "$2" \
        | PATH="$tmp/bin:$PATH" sh "$hook"
    status=$?
    # The stop goes to the background: give it time to write.
    i=0
    while [ ! -s "$log" ] && [ $i -lt 20 ]; do sleep 0.1; i=$((i + 1)); done
    [ $status -eq 0 ] || { echo "FAIL: exit code $status (cwd=$1)"; fails=$((fails + 1)); }
}
expect_down() { # expect_down <name> <project folder>
    if grep -qx "compose --project-directory $2 --profile \* down --remove-orphans" "$log" 2>/dev/null; then
        echo "ok: $1"
    else
        echo "FAIL: $1 (expected: down of $2; got: $(cat "$log" 2>/dev/null))"; fails=$((fails + 1))
    fi
}
expect_nothing() { # expect_nothing <name>
    if [ -s "$log" ]; then
        echo "FAIL: $1 (docker called: $(cat "$log"))"; fails=$((fails + 1))
    else
        echo "ok: $1"
    fi
}

run "$wt" other;                 expect_down "worktree: stack stopped" "$wt"
run "$wt/src" prompt_input_exit; expect_down "worktree sub-folder: the worktree's stack" "$wt"
run "$wt" logout;                expect_down "logout: stack stopped" "$wt"
run "$wt" clear;                 expect_nothing "/clear: the session goes on"
run "$wt" resume;                expect_nothing "/resume: the next session resumes in the folder"
run "$repo" other;               expect_nothing "main checkout: stack kept"
run "$tmp" other;                expect_nothing "outside a git repository"

FAKE_LSOF=$(printf 'p99999\nfcwd\nn%s\n' "$wt/src") run "$wt" other
expect_nothing "another session in the worktree: stack kept"

FAKE_LSOF=$(printf 'p99999\nfcwd\nn%s-bis\n' "$wt") run "$wt" other
expect_down "session in a neighbouring folder with a close name: stack stopped" "$wt"

FAKE_LSOF=$(printf 'p%s\nfcwd\nn%s\n' "$$" "$wt") run "$wt" other
expect_down "the ending session doesn't count" "$wt"

# The repository reached through a symbolic link: lsof gives the real path, as git does for the worktree.
ln -s "$repo" "$tmp/link"
FAKE_LSOF=$(printf 'p99999\nfcwd\nn%s\n' "$wt") run "$tmp/link/.claude/worktrees/feature" other
expect_nothing "repository through a symbolic link: the other session is seen"

[ $fails -eq 0 ] && echo "session-end: all tests pass" || echo "session-end: $fails failure(s)"
exit $fails
