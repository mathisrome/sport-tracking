#!/bin/sh
# Tests of what the hooks do in a cloud session (CLAUDE_CODE_REMOTE=true), and only there:
# session-start.sh starts the stack in the background, require-worktree.sh asks for a branch rather
# than a worktree. And of guard-github-tools.sh, which refuses GitHub tools everywhere. And of
# .claude/cloud/install-user-hooks.sh, which installs those hooks in the user's settings for a
# claude.ai project session. stack.sh and setsid are replaced by fakes.
#
#   sh .claude/hooks/tests/cloud-session.test.sh
set -u
# The hook does nothing in a GitHub Actions job (where these tests also run): test it as a session.
unset GITHUB_ACTIONS

hooks=$(cd "$(dirname "$0")/.." && pwd)
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
tmp=$(cd "$tmp" && pwd -P)

repo="$tmp/repo"
mkdir -p "$repo/.claude/cloud" "$tmp/bin"
git -C "$repo" init -q -b main
git -C "$repo" -c user.name=test -c user.email=test@example.invalid commit -q --allow-empty -m init
printf '#!/bin/sh\necho "$PWD $1" > "%s/launched"\n' "$tmp" > "$repo/.claude/cloud/stack.sh"
printf '#!/bin/sh\nexec "$@"\n' > "$tmp/bin/setsid"
printf '#!/bin/sh\nexit 1\n' > "$tmp/bin/docker"
chmod +x "$repo/.claude/cloud/stack.sh" "$tmp/bin/setsid" "$tmp/bin/docker"
PATH="$tmp/bin:$PATH"

fails=0
check() { # check <name> <command…>
    name=$1; shift
    if "$@"; then echo "ok: $name"; else echo "FAIL: $name (output: $out)"; fails=$((fails + 1)); fi
}
says() { printf '%s' "$out" | grep -q -- "$1"; }
start() { out=$(printf '{"cwd":"%s"}' "$repo" | CLAUDE_CODE_REMOTE=$1 sh "$hooks/session-start.sh"); }
write() { # write <remote>: writing a file of the checkout on main
    out=$(printf '{"tool_input":{"file_path":"%s/a.txt"}}' "$repo" | CLAUDE_CODE_REMOTE=$1 sh "$hooks/require-worktree.sh" 2>&1)
    status=$?
}

start ''
sleep 1
check "local session: nothing started" [ ! -e "$tmp/launched" ]
check "local session: Docker's state said" says "Docker doesn't answer"

start true
for _ in 1 2 3 4 5 6 7 8 9 10; do [ -s "$tmp/launched" ] && break; sleep 0.5; done
check "cloud session: stack started in the checkout" grep -qx "$repo up" "$tmp/launched"
check "cloud session: says how to wait for the stack" says ".claude/cloud/stack.sh up"
check "cloud session: says where the log is" says "/tmp/sport-tracking-cloud.log"
check "cloud session: work on a branch in the format in this checkout" says "without a worktree, on a <type>/<issue>-<slug> branch created from origin/main"
check "cloud session: points to the docs" says 'docs/dev-environment.md, "Cloud session"'
check "cloud session: git hooks turned on" [ "$(git -C "$repo" config core.hooksPath)" = .githooks ]

write true
check "cloud session, on main: write refused" [ "$status" -eq 2 ]
check "cloud session, on main: asks for a branch" says "git switch -c"
write ''
check "local session, on main: write refused" [ "$status" -eq 2 ]
check "local session, on main: asks for a worktree" says "EnterWorktree"
git -C "$repo" switch -q -c feat/x
write true
check "cloud session, on a branch: write allowed" [ "$status" -eq 0 ]
git -C "$repo" switch -q main

matcher=$(jq -r '.hooks.PreToolUse[].matcher | select(startswith("mcp__"))' "$hooks/../settings.json")
github() { # github <tool> <JSON input>: 0 if allowed, 2 if refused, by the matcher then the hook
    printf 'mcp__github__%s\n' "$1" | grep -qE "^($matcher)$" || return 0
    out=$(printf '{"tool_name":"mcp__github__%s","tool_input":%s}' "$1" "$2" | sh "$hooks/guard-github-tools.sh" 2>&1)
}
refused() { github "$@"; [ $? -eq 2 ]; }
for tool in merge_pull_request enable_pr_auto_merge push_files create_or_update_file delete_file \
    create_release actions_run_trigger run_workflow rerun_workflow_run rerun_failed_jobs label_write; do
    check "$tool: refused" refused "$tool" '{}'
done
check "label changed on a PR: refused" refused issue_write '{"method":"update","labels":["bug"]}'
check "labels removed by update_issue: refused" refused update_issue '{"labels":[]}'
check "issue created with a risk label: refused" refused issue_write '{"method":"create","labels":["risk:low"]}'
check "issue created with risk:sensitive: refused" refused issue_write '{"method":"create","labels":["risk:sensitive"]}'
check "issue created with another label: allowed" github issue_write '{"method":"create","labels":["user-story"]}'
check "issue closed without touching the labels: allowed" github issue_write '{"method":"update","state":"closed"}'
check "issue_write whose input is a string, unreadable for jq: refused" refused issue_write '"text"'
check "issue_write without input: allowed" github issue_write 'null'
unread() { # unread <raw input> [PATH]: 2 if the hook refuses a request it can't read
    printf '%s' "$1" | PATH="${2:-$PATH}" /bin/sh "$hooks/guard-github-tools.sh" 2>/dev/null
    [ $? -eq 2 ]
}
check "input that isn't JSON: refused" unread 'not json'
mkdir -p "$tmp/nojq"
check "jq missing: refused" unread '{"tool_name":"mcp__github__merge_pull_request","tool_input":{}}' "$tmp/nojq"
check "PR created: allowed" github create_pull_request '{}'
check "file read: allowed" github get_file_contents '{}'

# install-user-hooks.sh: the repository's hooks copied into the user's settings, for a session
# starting outside the repository (claude.ai project). A fake hook writes its CLAUDE_PROJECT_DIR and
# its cwd, and refuses (exit code 2).
u="$tmp/u"
mkdir -p "$u/.claude/cloud" "$u/.claude/hooks" "$tmp/home"
git -C "$u" init -q -b main
cp "$hooks/../cloud/install-user-hooks.sh" "$hooks/../cloud/user-hook.sh" "$u/.claude/cloud/"
printf '#!/bin/sh\necho "$CLAUDE_PROJECT_DIR $(jq -r .cwd)" > "%s/ran"\nexit 2\n' "$tmp" > "$u/.claude/hooks/deny.sh"
chmod +x "$u/.claude/hooks/deny.sh"
cat > "$u/.claude/settings.json" <<'JSON'
{"hooks":{"PreToolUse":[{"matcher":"Bash","hooks":[{"type":"command","command":"\"$CLAUDE_PROJECT_DIR\"/.claude/hooks/deny.sh"}]}],
"SessionStart":[{"hooks":[{"type":"command","command":"echo start"}]}]}}
JSON
user_settings="$tmp/home/settings.json"
printf '{"model":"x","hooks":{"Stop":[{"hooks":[{"type":"command","command":"other"}]}]}}' > "$user_settings"
jq_true() { jq -e "$@" > /dev/null; }
install() { CLAUDE_USER_SETTINGS=$user_settings sh "$u/.claude/cloud/install-user-hooks.sh" >/dev/null; }
install && install
check "install-user-hooks: run twice, each hook installed once" \
    [ "$(jq '[.hooks.PreToolUse[].hooks[]] | length' "$user_settings")" -eq 1 ]
check "install-user-hooks: SessionStart installed" [ "$(jq '.hooks.SessionStart | length' "$user_settings")" -eq 1 ]
check "install-user-hooks: settings and hooks already there kept" \
    [ "$(jq -c '[.model, .hooks.Stop[0].hooks[0].command]' "$user_settings")" = '["x","other"]' ]
check "install-user-hooks: git hooks turned on" [ "$(git -C "$u" config core.hooksPath)" = .githooks ]
u_real=$(cd "$u" && pwd -P)
hook=$(jq -r '.hooks.PreToolUse[0].hooks[0].command' "$user_settings")
run_hook() { # run_hook <cwd> [CLAUDE_PROJECT_DIR]: runs the installed hook, code in $status
    rm -f "$tmp/ran"
    printf '{"cwd":"%s","tool_input":{"command":"ls"}}' "$1" | CLAUDE_PROJECT_DIR=${2:-} sh -c "$hook" 2>/dev/null
    status=$?
}
run_hook "$tmp/home"
check "user-hook: outside any repository, the hook refuses (code 2 passed on)" [ "$status" -eq 2 ]
check "user-hook: CLAUDE_PROJECT_DIR and cwd set to the repository" grep -qx "$u_real $u_real" "$tmp/ran"
run_hook "$repo"
check "user-hook: in another repository, its cwd is kept" grep -qx "$u_real $repo" "$tmp/ran"
rm -f "$tmp/ran"
printf 'not json' | sh -c "$hook" 2>/dev/null
check "user-hook: unreadable input passed to the hook, which decides" [ $? -eq 2 ]
cat > "$u/.claude/settings.json" <<'JSON'
{"permissions":{"deny":["Read(.env.local)","Read(//etc/x)","Bash(rm -rf *)"]}}
JSON
install
check "install-user-hooks: denials copied, repository paths made absolute" \
    jq_true --arg r "$u_real" '.permissions.deny | sort == (["Bash(rm -rf *)", "Read(/\($r)/.env.local)", "Read(//etc/x)"] | sort)' "$user_settings"
printf '{"permissions":{"deny":["Read(.env.local)"]}}' > "$u/.claude/settings.json"
printf '{"permissions":{"deny":["Read(/%s/config/secrets/**)","Read(//etc/x)"]}}' "$u_real" > "$user_settings"
install
check "install-user-hooks: denial removed from the repository, removed from the settings" \
    jq_true --arg r "$u_real" '.permissions.deny | sort == (["Read(/\($r)/.env.local)", "Read(//etc/x)"] | sort)' "$user_settings"
check "install-user-hooks: hooks removed from the repository, removed from the settings" [ "$(jq '.hooks.PreToolUse | length' "$user_settings")" -eq 0 ]

# The real settings: every hook command they name exists, and install-user-hooks.sh accepts them.
cp "$hooks/../settings.json" "$u/.claude/settings.json"
printf '{}' > "$user_settings"
install
check "install-user-hooks: the repository's settings install" \
    [ "$(jq '[.hooks[][].hooks[]] | length' "$user_settings")" -eq "$(jq '[.hooks[][].hooks[]] | length' "$hooks/../settings.json")" ]

[ $fails -eq 0 ] && echo "cloud-session: all tests pass" || echo "cloud-session: $fails failure(s)"
exit $fails
