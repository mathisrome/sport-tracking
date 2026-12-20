#!/bin/sh
# Tests of the git hooks (.githooks/): commit-msg (Conventional Commits), pre-push and the branch
# rules of a Claude Code session (lib/claude-rules.sh), pre-commit's Claude-session checks, and how
# lib/docker-php.sh reaches the php container from the main checkout or a worktree. docker is
# replaced by a fake that knows which stacks run and what they mount.
#
#   sh .claude/hooks/tests/git-hooks.test.sh
set -u

githooks=$(cd "$(dirname "$0")/../../../.githooks" && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tmp=$(cd "$tmp" && pwd -P)
unset CLAUDE_CODE_REMOTE CLAUDECODE

fails=0
check() { # check <name> <command…>
    name=$1; shift
    if "$@"; then echo "ok: $name"; else echo "FAIL: $name${out:+ (output: $out)}"; fails=$((fails + 1)); fi
}
code() { # code <expected> <command…>: the command's exit code is the expected one
    want=$1; shift
    out=$("$@" 2>&1)
    [ $? -eq "$want" ]
}

# commit-msg
msg() { printf '%s\n' "$1" > "$tmp/msg"; sh "$githooks/commit-msg" "$tmp/msg"; }
check "commit-msg: type and scope" code 0 msg "feat(exercises): let the admin manage the global library"
check "commit-msg: no scope" code 0 msg "docs: explain the cloud session"
check "commit-msg: breaking change" code 0 msg "refactor(api)!: rename the payload"
check "commit-msg: merge commit" code 0 msg "Merge branch 'main' into feat/x"
check "commit-msg: fixup" code 0 msg "fixup! feat(x): y"
check "commit-msg: free text refused" code 1 msg "Add the program builder"
check "commit-msg: unknown type refused" code 1 msg "feature(x): y"
check "commit-msg: comments skipped" code 0 msg "$(printf '# comment\nfix(login): redirect after login')"

# pre-push, in a Claude Code session or not
push() { # push <claude?> <remote?> <local ref> <remote ref> [<local sha>]
    printf '%s %s %s %s\n' "$3" "${5:-1111111111111111111111111111111111111111}" "$4" 0000000000000000000000000000000000000000 \
        | CLAUDECODE=$1 CLAUDE_CODE_REMOTE=$2 sh "$githooks/pre-push" origin https://github.com/o/r.git
}
check "pre-push: branch pushed" code 0 push 1 '' refs/heads/feat/5-program-builder refs/heads/feat/5-program-builder
check "pre-push: branch without an issue" code 0 push 1 '' refs/heads/fix/login-redirect refs/heads/fix/login-redirect
check "pre-push: push to main refused" code 1 push 1 '' refs/heads/feat/x refs/heads/main
check "pre-push: tag refused" code 1 push 1 '' refs/tags/v1.0 refs/tags/v1.0
check "pre-push: tag deletion refused" code 1 push 1 '' '(delete)' refs/tags/v1.0 0000000000000000000000000000000000000000
check "pre-push: branch off the format refused" code 1 push 1 '' refs/heads/my-branch refs/heads/my-branch
check "pre-push: claude/ branch refused locally" code 1 push 1 '' refs/heads/claude/x refs/heads/claude/x
check "pre-push: claude/ branch refused in a cloud session too" code 1 push 1 true refs/heads/claude/project-thread-ciw4bo refs/heads/claude/project-thread-ciw4bo
check "pre-push: branch in the format allowed in a cloud session" code 0 push 1 true refs/heads/feat/17-program-view refs/heads/feat/17-program-view
check "pre-push: main still refused in a cloud session" code 1 push 1 true refs/heads/feat/x refs/heads/main
check "pre-push: by hand, nothing checked" code 0 push '' '' refs/tags/v1.0 refs/tags/v1.0

# pre-commit in a Claude Code session: branch rules, then the UX review gate (docker fails: no review
# possible, a UI file is refused).
repo="$tmp/repo"
mkdir -p "$repo/.claude/hooks" "$repo/templates" "$tmp/nodocker"
git -C "$repo" init -q -b main
git -C "$repo" -c user.email=t@example.com -c user.name=t commit -q --allow-empty -m init
git -C "$repo" update-ref refs/remotes/origin/main HEAD
cp "$(dirname "$0")/../ux-review-gate.sh" "$repo/.claude/hooks/"
printf '#!/bin/sh\nexit 1\n' > "$tmp/nodocker/docker"
chmod +x "$tmp/nodocker/docker"
commit() { (cd "$repo" && PATH="$tmp/nodocker:$PATH" CLAUDECODE=$1 CLAUDE_CODE_REMOTE=${2:-} sh "$githooks/pre-commit"); }
echo x > "$repo/README.md"; git -C "$repo" add README.md
check "pre-commit: on main refused" code 1 commit 1
check "pre-commit: by hand on main, nothing checked" code 0 commit ''
git -C "$repo" switch -q -c wip
check "pre-commit: branch off the format refused" code 1 commit 1
git -C "$repo" branch -q -m claude/project-thread-x
check "pre-commit: claude/ branch refused in a cloud session" code 1 commit 1 true
git -C "$repo" branch -q -m feat/1-x
check "pre-commit: good branch, no UI file, no PHP: passes" code 0 commit 1
echo '<p>x</p>' > "$repo/templates/a.html.twig"; git -C "$repo" add templates
check "pre-commit: UI file without Docker refused" code 1 commit 1
git -C "$repo" reset -q
echo '<?php' > "$repo/a.php"; git -C "$repo" add a.php
check "pre-commit: PHP without Docker left to the CI" code 0 commit 1

# lib/docker-php.sh: which container runs the command. The fake docker reads $tmp/running/<folder
# name>, the folder a project's running php container mounts on /app, and logs the other calls.
main="$tmp/main"
wt="$main/.claude/worktrees/wt"
far="$tmp/far"
mkdir -p "$main" "$tmp/bin" "$tmp/running"
git -C "$main" init -q -b main
git -C "$main" -c user.email=t@example.com -c user.name=t commit -q --allow-empty -m init
git -C "$main" worktree add -q -b feat/wt "$wt"
git -C "$main" worktree add -q -b feat/far "$far"
cat > "$tmp/bin/docker" <<SH
#!/bin/sh
case "\$1 \$4" in
    "compose ps") f="$tmp/running/\$(basename "\$3")"; [ -f "\$f" ] && echo "id-\$(basename "\$3")"; exit 0 ;;
esac
if [ "\$1" = inspect ]; then eval "last=\\\${\$#}"; cat "$tmp/running/\${last#id-}"; exit 0; fi
echo "\$*" >> "$tmp/docker.log"
SH
chmod +x "$tmp/bin/docker"
mode() { # mode <top>: prints "<mode> <how>" and the docker call for `true`
    rm -f "$tmp/docker.log"
    out=$(top=$1 PATH="$tmp/bin:$PATH" sh -c '. "$0"; echo "$docker_php_mode|$docker_php_how|$docker_php_other"; docker_php true' "$githooks/lib/docker-php.sh")
    call=$(cat "$tmp/docker.log" 2>/dev/null)
}
is() { [ "$out" = "$1" ] && [ "$call" = "$2" ]; }
mode "$main"
check "docker-php: main checkout, stack stopped: none" is "none|exec|" ""
echo "$main" > "$tmp/running/main"
mode "$main"
check "docker-php: main checkout, its stack runs: exec" is "exec|exec|" "compose --project-directory $main exec -T php true"
mode "$wt"
check "docker-php: worktree under the main checkout, own stack stopped: main's container in its folder" \
    is "sub|exec -w /app/.claude/worktrees/wt|" "compose --project-directory $main exec -T -w /app/.claude/worktrees/wt php true"
echo "$wt" > "$tmp/running/wt"
mode "$wt"
check "docker-php: worktree running its own stack: exec" is "exec|exec|" "compose --project-directory $wt exec -T php true"
mode "$far"
check "docker-php: worktree elsewhere, no stack: throwaway container" \
    is "run|run --rm --no-deps|" "compose --project-directory $far run --rm --no-deps -T --entrypoint docker-php-entrypoint php true"
rm "$tmp/running/wt"
echo "$tmp/other" > "$tmp/running/main"
mode "$main"
check "docker-php: main's project mounts another folder: none, says which" is "none|exec|$tmp/other" ""
mode "$wt"
check "docker-php: worktree, main's container mounts another folder: throwaway container" is "run|run --rm --no-deps|" \
    "compose --project-directory $wt run --rm --no-deps -T --entrypoint docker-php-entrypoint php true"

[ $fails -eq 0 ] && echo "git-hooks: all tests pass" || echo "git-hooks: $fails failure(s)"
exit $fails
