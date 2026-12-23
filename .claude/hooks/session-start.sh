#!/bin/sh
# Claude Code SessionStart hook. Turns on the repository's git hooks (.githooks) when no
# core.hooksPath is set (a chosen setting, even another one, is kept); they carry the branch rules and
# the UX review gate, even without Docker. Updates origin/main and, in a checkout on main, moves main
# up to it (fast-forward only: a local commit or file is never overwritten); elsewhere, only says how
# far behind the branch is. Then tells Claude where the checkout's stack answers, and whether it runs.
# What it writes on standard output enters the session's context.
set -u

# In a GitHub Actions job (Claude's review in the CI), touch nothing: no git hooks turned on, no fetch.
# The checkout there holds a pull request's code, which must not run next to the job's secrets.
[ "${GITHUB_ACTIONS:-}" = true ] && exit 0

cwd=$(jq -r '.cwd // empty' 2>/dev/null)
[ -n "$cwd" ] || cwd=${CLAUDE_PROJECT_DIR:-.}
top=$(git -C "$cwd" rev-parse --show-toplevel 2>/dev/null) || exit 0

if [ -z "$(git -C "$top" config core.hooksPath)" ]; then
    git -C "$top" config core.hooksPath .githooks
    echo "Repository git hooks turned on (git config core.hooksPath .githooks)."
fi

# Runs a command and gives up on it after N × 0.2 s (macOS has no timeout command). The sum of this
# file's limits (12 s) stays under the hook's 15 s, set in .claude/settings.json.
limited() { # limited <N> <command…>
    ticks=$1
    shift
    "$@" </dev/null 2>/dev/null &
    pid=$!
    while kill -0 "$pid" 2>/dev/null; do
        [ "$ticks" -gt 0 ] || { kill "$pid" 2>/dev/null; wait "$pid" 2>/dev/null; return 1; }
        sleep 0.2
        ticks=$((ticks - 1))
    done
    wait "$pid"
}

# Never asking for credentials: neither in the terminal, nor through a prompt program, nor through ssh.
fetch_main() { # fetch_main <N>
    ssh=${GIT_SSH_COMMAND:-$(git -C "$top" config core.sshCommand || echo ssh)}
    GIT_TERMINAL_PROMPT=0 GIT_ASKPASS=false GIT_SSH_COMMAND="$ssh -o BatchMode=yes" \
        limited "$1" git -C "$top" fetch -q origin main >/dev/null
}

update_main() {
    git -C "$top" remote get-url origin >/dev/null 2>&1 || return 0
    # Second try: two sessions starting together fight over the origin/main ref.
    fetch_main 20 || fetch_main 10 \
        || echo "origin/main couldn't be updated: the lag behind GitHub may be larger than what is said here."
    behind=$(git -C "$top" rev-list --count HEAD..origin/main 2>/dev/null) || return 0
    [ "$behind" -gt 0 ] || return 0
    if [ "$(git -C "$top" branch --show-current)" != main ]; then
        # A shallow clone doesn't have the common history: the count would be wrong there.
        [ "$(git -C "$top" rev-parse --is-shallow-repository)" = true ] \
            || echo "This checkout is $behind commit(s) behind origin/main."
        return 0
    fi
    before=$(git -C "$top" rev-parse HEAD)
    # --no-overwrite-ignore: without it, git overwrites an ignored file the update brings. The git
    # hooks are off: nothing that just arrived runs here.
    if ! git -C "$top" -c core.hooksPath=/dev/null merge -q --ff-only --no-autostash \
        --no-overwrite-ignore origin/main </dev/null >/dev/null 2>&1; then
        echo "main is $behind commit(s) behind origin/main and couldn't move (local commits, or local files the update would touch): nothing was changed."
        return 0
    fi
    echo "main updated: $behind commit(s) fetched from origin/main."
    git -C "$top" diff --quiet "$before" HEAD -- CLAUDE.md \
        || echo "CLAUDE.md changed in this update: read it again, the session may have loaded the old version."
}
update_main

# Each checkout is its own compose project, named after its folder, behind the shared Traefik.
url="http://$(basename "$top" | tr '[:upper:]' '[:lower:]').localhost"
if ! limited 15 docker info >/dev/null; then
    # What .githooks/pre-commit does without Docker: the UX review gate refuses, only the PHP checks
    # (style, Rector, PHPStan) are left to the CI.
    echo "Docker doesn't answer: no stack here. A commit touching the UI will be refused (the UX review needs the stack and a browser); only the commit's PHP checks (style, Rector, PHPStan) are left to the CI."
    echo "For the UI, start Docker, then the stack: docker compose up -d --wait. Without Docker, leave that change to the user."
elif ! php=$(limited 15 docker compose --project-directory "$top" ps -q --status running php); then
    echo "This checkout's stack: state unknown, docker compose didn't answer. Check with docker compose ps ($url if it runs)."
elif [ -n "$php" ]; then
    echo "This checkout's stack: running at $url."
else
    echo "This checkout's stack: stopped. For the app or the tests: docker compose up -d --wait (then $url; the shared Traefik first if up fails on its network: docs/dev-environment.md)."
fi
exit 0
