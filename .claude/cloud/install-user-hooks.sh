#!/bin/sh
# Installs the repository's Claude Code hooks (.claude/settings.json) and its denials
# (permissions.deny) in the user's settings (~/.claude/settings.json), and turns on the git hooks
# (core.hooksPath .githooks).
#
# Why: a cloud session started from a claude.ai project starts in the folder holding the cloned
# repositories, not in the repository; Claude Code doesn't read .claude/settings.json there, and it
# ignores the hooks of a folder it doesn't trust. Only the user's settings are read for sure. The cloud
# environment's setup script runs this script (docs/dev-environment.md, "Cloud session"); it can run
# again: it replaces what it installed.
#
# Each hook goes through user-hook.sh, which gives it the repository (CLAUDE_PROJECT_DIR, cwd). A
# denial on a path of the repository (Read(.env.local)) becomes absolute there (Read(//…/.env.local)):
# in the user's settings, a relative path wouldn't point at the repository. Run again, the script
# first removes the denials on a repository path that it had copied.
#
#   sh .claude/cloud/install-user-hooks.sh
# CLAUDE_USER_SETTINGS replaces the target file (tests).
set -eu

repo=$(cd "$(dirname "$0")/../.." && pwd -P)
wrapper="$repo/.claude/cloud/user-hook.sh"
settings=${CLAUDE_USER_SETTINGS:-$HOME/.claude/settings.json}

mkdir -p "$(dirname "$settings")"
[ -s "$settings" ] || echo '{}' > "$settings"

tmp=$(mktemp "$settings.XXXXXX")
trap 'rm -f "$tmp"' EXIT
# For each event: remove the hooks this script installed before (a command starting with the path of
# user-hook.sh), then add the repository's ones, each command passed to user-hook.sh.
jq --arg w "$wrapper" --arg r "$repo" --slurpfile p "$repo/.claude/settings.json" '
    ($p[0].hooks // {}) as $repo_hooks
    | .hooks = ((.hooks // {}) | with_entries(
        .value |= (map(.hooks |= map(select((.command // "") | startswith($w | @sh) | not)))
            | map(select(.hooks | length > 0)))))
    | reduce ($repo_hooks | keys[]) as $e (.;
        .hooks[$e] = ((.hooks[$e] // []) + ($repo_hooks[$e] | map(.hooks |= map(
            .command = "\($w | @sh) \($r | @sh) \(.command | @sh)"))))
    )
    | .hooks |= with_entries(select(.value | length > 0))
    | (($p[0].permissions.deny // []) | map(
        if test("^(Read|Edit|Write)\\([^/~]") then sub("^(?<t>[A-Za-z]+)\\("; "\(.t)(/\($r)/") else . end
      )) as $deny
    | .permissions.deny = ((((.permissions.deny // []) | map(select(contains("(/\($r)/") | not)))
        + $deny) | unique)
' "$settings" > "$tmp"
mv "$tmp" "$settings"

if [ -z "$(git -C "$repo" config core.hooksPath)" ]; then
    git -C "$repo" config core.hooksPath .githooks
fi

echo "Repository hooks installed in $settings; git hooks on in $repo."
