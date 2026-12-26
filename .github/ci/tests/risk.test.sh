#!/bin/sh
# Tests of risk.sh, with the repository's path lists: the "Risk grid" of REVIEW.md, path by path, then
# the level kept from the review's opinion.
#
#   sh .github/ci/tests/risk.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$here/../../.." && pwd)
script="$here/../risk.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
failures=0

fail() { echo "FAIL: $1" >&2; failures=$((failures + 1)); }

# classify <path> <expected: sensitive | watched | free>
classify() {
    printf '%s\n' "$1" > "$tmp/changed.txt"
    rm -rf "$tmp/out"
    sh "$script" paths "$tmp/changed.txt" "$root/.github/sensitive-paths.txt" "$root/.github/watched-paths.txt" "$tmp/out" \
        || { fail "$1: risk.sh paths failed"; return; }
    if [ -s "$tmp/out/sensitive.txt" ]; then got=sensitive
    elif [ -s "$tmp/out/watched.txt" ]; then got=watched
    else got=free; fi
    [ "$got" = "$2" ] || fail "$1: $got instead of $2"
}

# Always sensitive.
classify src/Security/Voter/ProgramVoter.php sensitive
classify src/Security/UserChecker.php sensitive
classify config/packages/security.yaml sensitive
classify config/packages/csrf.yaml sensitive
classify config/packages/framework.yaml sensitive
classify config/services.yaml sensitive
classify config/bundles.php sensitive
classify src/Entity/User.php sensitive
classify .env sensitive
classify .env.test sensitive
classify config/secrets/prod/prod.encrypt.public.php sensitive
classify src/Controller/SecurityController.php sensitive
classify src/Controller/InvitationController.php sensitive
classify src/Service/CoachingInvitations.php sensitive
classify src/Service/AvatarStorage.php sensitive
classify src/Service/UserAdministration.php sensitive
classify src/Service/AccountEraser.php sensitive
classify src/Service/PersonalDataExporter.php sensitive
classify .github/workflows/ci.yaml sensitive
classify .github/watched-paths.txt sensitive
classify .github/ci/risk.sh sensitive
classify .claude/hooks/merge-gate.sh sensitive
classify .claude/hooks/guard-bash.sh sensitive
classify .claude/settings.json sensitive
classify .claude/skills/ux-review/SKILL.md sensitive
classify .claude/agents/shadcn-symfony-ux-frontend.md sensitive
classify .githooks/pre-commit sensitive
classify src/CLAUDE.md sensitive
classify src/CLAUDE.local.md sensitive
classify CLAUDE.local.md sensitive
classify .claude/skills/follow-pr/SKILL.md sensitive
classify .claude/rules/writing-fr.md sensitive
classify docs/ci.md watched
classify CLAUDE.md watched
classify docs/DESIGN.md watched
classify src/.claude/settings.json sensitive
classify REVIEW.md sensitive
classify Dockerfile sensitive
classify frankenphp/docker-entrypoint.sh sensitive
classify frankenphp/Caddyfile sensitive
classify frankenphp/conf.d/10-app.ini sensitive
classify frankenphp/conf.d/20-app.prod.ini sensitive
classify frankenphp/conf.d/30-env.ini sensitive
classify frankenphp/dev.ini sensitive
classify frankenphp/ini sensitive
classify frankenphp/conf.d/20-app-dev.ini sensitive
classify frankenphp/conf.d/extra/app.conf sensitive
classify compose.prod.yaml sensitive
# Watched.
classify src/Controller/Admin/UserController.php watched
classify frankenphp/conf.d/20-app.dev.ini watched
classify src/Entity/Program.php watched
classify migrations/Version20261219000000.php watched
classify config/packages/doctrine.yaml watched
classify config/routes.yaml watched
classify composer.json watched
classify composer.lock watched
classify symfony.lock watched
classify importmap.php watched
classify phpstan.dist.neon watched
classify phpunit.dist.xml watched
classify rector.php watched
classify .php-cs-fixer.dist.php watched
classify infection.json5 watched
classify tests/Architecture/ArchitectureRules.php watched
classify tests/Support/CreatesFrenchClient.php watched
classify compose.yaml watched
classify compose.override.yaml watched
classify compose.proxy.yaml watched
# The rest.
classify src/Service/ProgramEditor.php free
classify src/Controller/ProgramController.php free
classify templates/program/index.html.twig free
classify translations/messages.fr.yaml free
classify tests/Service/ProgramEditorTest.php free
classify README.md free

# A file in both lists counts once, as sensitive; a missing watched list (older base) gives none.
printf '%s\n' .claude/hooks/merge-gate.sh src/Entity/Program.php > "$tmp/changed.txt"
rm -rf "$tmp/out"
sh "$script" paths "$tmp/changed.txt" "$root/.github/sensitive-paths.txt" "$root/.github/watched-paths.txt" "$tmp/out"
[ "$(cat "$tmp/out/sensitive.txt")" = .claude/hooks/merge-gate.sh ] || fail "both lists: sensitive expected for merge-gate.sh"
[ "$(cat "$tmp/out/watched.txt")" = src/Entity/Program.php ] || fail "both lists: src/Entity/Program.php alone watched"
printf '%s\n' src/Entity/User.php > "$tmp/changed.txt"
rm -rf "$tmp/out"
sh "$script" paths "$tmp/changed.txt" "$root/.github/sensitive-paths.txt" "$root/.github/watched-paths.txt" "$tmp/out"
[ ! -s "$tmp/out/watched.txt" ] || fail "src/Entity/User.php: sensitive only, not also watched"
printf '%s\n' .claude/hooks/merge-gate.sh src/Entity/Program.php > "$tmp/changed.txt"
rm -rf "$tmp/out"
sh "$script" paths "$tmp/changed.txt" "$root/.github/sensitive-paths.txt" "$tmp/absent.txt" "$tmp/out"
[ -f "$tmp/out/watched.txt" ] && [ ! -s "$tmp/out/watched.txt" ] || fail "missing watched list: empty watched.txt expected"
# An empty or missing sensitive list is an error.
: > "$tmp/empty.txt"
sh "$script" paths "$tmp/changed.txt" "$tmp/empty.txt" "$tmp/absent.txt" "$tmp/out" 2>/dev/null && fail "empty sensitive list accepted"
sh "$script" paths "$tmp/changed.txt" "$tmp/absent.txt" "$tmp/absent.txt" "$tmp/out" 2>/dev/null && fail "missing sensitive list accepted"
printf '# nothing\n' > "$tmp/comments.txt"
sh "$script" paths "$tmp/changed.txt" "$root/.github/sensitive-paths.txt" "$tmp/comments.txt" "$tmp/out" 2>/dev/null && fail "empty watched list accepted"

# level <opinion> <sensitive> <watched> <answered> <expected>
level() {
    rm -rf "$tmp/lvl" && mkdir "$tmp/lvl"
    printf '%s' "$2" > "$tmp/lvl/sensitive.txt"
    printf '%s' "$3" > "$tmp/lvl/watched.txt"
    got=$(sh "$script" level "$1" "$tmp/lvl" "$4")
    [ "$got" = "$5" ] || fail "level $1 / sensitive \"$2\" / watched \"$3\" / answered $4: $got instead of $5"
}
level low '' '' 0 low
level medium '' '' 0 medium
level sensitive '' '' 0 sensitive
level low '' 'src/Entity/X.php' 0 medium
level medium '' 'src/Entity/X.php' 0 medium
level sensitive '' 'src/Entity/X.php' 0 sensitive
level low 'src/Security/X.php' '' 0 sensitive
level medium 'src/Security/X.php' 'src/Entity/X.php' 0 sensitive
level medium '' '' 1 sensitive
level medium '' '' 'x' sensitive
level weird '' '' 0 sensitive
level '' '' '' 0 sensitive
# Without sensitive.txt (paths step failed): sensitive.
rm -rf "$tmp/lvl" && mkdir "$tmp/lvl"
[ "$(sh "$script" level low "$tmp/lvl" 0)" = sensitive ] || fail "without sensitive.txt: sensitive expected"

if [ "$failures" -gt 0 ]; then
    echo "$failures failure(s)." >&2
    exit 1
fi
echo "risk.sh: all tests pass."
