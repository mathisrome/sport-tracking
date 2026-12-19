#!/bin/sh
# Tests of session-start.sh, on a temporary repository and its origin: main moves up to origin/main
# at the start of a session, never losing a local commit or file; another branch doesn't move; a
# missing or slow network doesn't block the session. docker is replaced by a fake that fails.
#
#   sh .claude/hooks/tests/session-start.test.sh
set -u
# The hook does nothing in a GitHub Actions job (where these tests also run): test it as a session.
unset GITHUB_ACTIONS

here=$(cd "$(dirname "$0")" && pwd)
hook="$here/../session-start.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tmp=$(cd "$tmp" && pwd -P)

export GIT_AUTHOR_NAME=test GIT_AUTHOR_EMAIL=test@example.com
export GIT_COMMITTER_NAME=test GIT_COMMITTER_EMAIL=test@example.com
# Run from a cloud session, these tests still check the hook of a local session.
unset CLAUDE_CODE_REMOTE

mkdir -p "$tmp/bin"
printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/docker"
chmod +x "$tmp/bin/docker"

author="$tmp/author"
git init -q -b main "$author"
commit() { # commit <file> <content>
    printf '%s\n' "$2" > "$author/$1"
    git -C "$author" add "$1" && git -C "$author" commit -q -m "$1"
}
commit CLAUDE.md v1
commit a.txt v1

fails=0
fresh() { # an up-to-date clone, then one more commit on the origin (file $1, a.txt by default)
    rm -rf "$tmp/repo"
    git clone -q "$author" "$tmp/repo"
    n=$((${n:-1} + 1))
    commit "${1:-a.txt}" "v$n"
}
run() {
    out=$(printf '{"cwd":"%s"}' "$tmp/repo" | PATH="$tmp/bin:$PATH" sh "$hook")
    status=$?
    [ $status -eq 0 ] || { echo "FAIL: exit code $status"; fails=$((fails + 1)); }
}
check() { # check <name> <command…>
    name=$1; shift
    if "$@"; then echo "ok: $name"; else echo "FAIL: $name (output: $out)"; fails=$((fails + 1)); fi
}
says() { printf '%s' "$out" | grep -q "$1"; }
silent() { ! printf '%s' "$out" | grep -q "$1"; }
head_is() { [ "$(git -C "$tmp/repo" rev-parse HEAD)" = "$1" ]; }
origin_head() { git -C "$author" rev-parse HEAD; }

fresh; run
check "git hooks turned on" [ "$(git -C "$tmp/repo" config core.hooksPath)" = .githooks ]
check "git hooks turned on: says so" says "git hooks turned on"
check "main behind: moves" head_is "$(origin_head)"
check "main behind: says so" says "main updated: 1 commit"
check "CLAUDE.md unchanged: no instruction" silent "CLAUDE.md changed"
run
check "main up to date: nothing to say" silent "main"
check "hooks path already set: nothing to say" silent "git hooks turned on"

fresh; git -C "$tmp/repo" config core.hooksPath /elsewhere; run
check "another hooks path: kept" [ "$(git -C "$tmp/repo" config core.hooksPath)" = /elsewhere ]

fresh CLAUDE.md; run
check "CLAUDE.md changed: asks to read it again" says "CLAUDE.md changed"

fresh; before=$(git -C "$tmp/repo" rev-parse HEAD)
echo local > "$tmp/repo/a.txt"; run
check "modified file the update touches: main doesn't move" head_is "$before"
check "modified file the update touches: content kept" grep -qx local "$tmp/repo/a.txt"
check "modified file the update touches: says so" says "couldn't move"

fresh; echo local > "$tmp/repo/CLAUDE.md"; run
check "other modified file: main moves" head_is "$(origin_head)"
check "other modified file: content kept" grep -qx local "$tmp/repo/CLAUDE.md"

fresh; git -C "$tmp/repo" commit -q --allow-empty -m local
before=$(git -C "$tmp/repo" rev-parse HEAD); run
check "local commit: main doesn't move" head_is "$before"
check "local commit: says so" says "couldn't move"

fresh; git -C "$tmp/repo" switch -q -c feat/x
before=$(git -C "$tmp/repo" rev-parse HEAD); run
check "other branch: doesn't move" head_is "$before"
check "other branch: says how far behind" says "This checkout is 1 commit"

fresh; before=$(git -C "$tmp/repo" rev-parse HEAD)
git -C "$tmp/repo" remote set-url origin "$tmp/absent"; run
check "unreachable origin: main doesn't move" head_is "$before"
check "unreachable origin: says so" says "couldn't be updated"

# Two local files git doesn't know, which the update also brings.
for kind in ignored untracked; do
    fresh; before=$(git -C "$tmp/repo" rev-parse HEAD)
    name="local-$n.txt"
    commit "$name" upstream
    echo local > "$tmp/repo/$name"
    [ "$kind" = ignored ] && echo "$name" >> "$tmp/repo/.git/info/exclude"
    run
    check "$kind file brought by the update: content kept" grep -qx local "$tmp/repo/$name"
    check "$kind file brought by the update: main doesn't move" head_is "$before"
done

# The lag already known is said even without network.
fresh; git -C "$tmp/repo" switch -q -c feat/x; git -C "$tmp/repo" fetch -q origin main
git -C "$tmp/repo" remote set-url origin "$tmp/absent"; run
check "unreachable origin: known lag said" says "This checkout is 1 commit"

# A git hook arriving with the update doesn't run.
mkdir -p "$author/.githooks"
printf '#!/bin/sh\ntouch "%s/ran"\n' "$tmp" > "$author/.githooks/post-merge"
chmod +x "$author/.githooks/post-merge"
fresh; git -C "$tmp/repo" config core.hooksPath .githooks
git -C "$author" add .githooks; git -C "$author" commit -q -m hooks; run
check "fetched git hook: main moves" head_is "$(origin_head)"
check "fetched git hook: not run" [ ! -e "$tmp/ran" ]

# An origin and a Docker that never answer: the hook gives up before its 15 s, and not right away
# (else the wait wouldn't have been exercised).
fresh; git -C "$tmp/repo" remote set-url origin "ext::sleep 20"
git -C "$tmp/repo" config protocol.ext.allow always
printf '#!/bin/sh\nexec sleep 20\n' > "$tmp/bin/docker"
start=$(date +%s); run; elapsed=$(($(date +%s) - start))
check "silent origin and Docker: gives up before 15 s ($elapsed s)" [ "$elapsed" -lt 15 ]
check "silent origin and Docker: wait exercised" [ "$elapsed" -ge 7 ]
check "silent origin: says so" says "couldn't be updated"
check "silent Docker: says so" says "Docker doesn't answer"
check "silent Docker: a UI commit will be refused" says "touching the UI will be refused"
check "silent Docker: says what to run" says "docker compose up -d"

# Docker answers, but not docker compose: the stack's state is unknown, not "stopped".
git -C "$tmp/repo" remote remove origin
printf '#!/bin/sh\n[ "$1" = info ] || exec sleep 20\n' > "$tmp/bin/docker"; run
check "silent docker compose: state unknown" says "state unknown"
printf '#!/bin/sh\n[ "$1" = info ] || echo abc123\n' > "$tmp/bin/docker"; run
check "container there: stack running" says "running at http://repo.localhost"
printf '#!/bin/sh\nexit 0\n' > "$tmp/bin/docker"; run
check "no container: stack stopped" says "stopped"

# In a GitHub Actions job (Claude's review in the CI): no git hooks turned on, no fetch, nothing said.
git -C "$tmp/repo" config --unset core.hooksPath 2>/dev/null
out=$(printf '{"cwd":"%s"}' "$tmp/repo" | GITHUB_ACTIONS=true PATH="$tmp/bin:$PATH" sh "$hook")
check "GitHub Actions: exits quietly" [ -z "$out" ]
check "GitHub Actions: git hooks left off" [ -z "$(git -C "$tmp/repo" config core.hooksPath)" ]

[ $fails -eq 0 ] && echo "session-start: all tests pass" || echo "session-start: $fails failure(s)"
exit $fails
