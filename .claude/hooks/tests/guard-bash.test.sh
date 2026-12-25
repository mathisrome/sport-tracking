#!/bin/sh
# Tests of guard-bash.sh: each command is passed to the hook as Claude Code would (JSON on standard
# input); exit code 2 = refused, 0 = accepted. The merge gate is called with a fake gh that fails: any
# merge that reaches it is refused.
#
#   sh .claude/hooks/tests/guard-bash.test.sh
# The commands under test are literal strings: $ in single quotes is meant not to expand.
# shellcheck disable=SC2016
set -u

here=$(cd "$(dirname "$0")" && pwd)
guard="$here/../guard-bash.sh"
bin=$(mktemp -d)
trap 'rm -rf "$bin"' EXIT
printf '#!/bin/sh\nexit 1\n' > "$bin/gh"
chmod +x "$bin/gh"
PATH="$bin:$PATH"
export PATH

failures=0
# check <expected code> <command> [agent]
check() {
    json=$(jq -n --arg c "$2" --arg a "${3:-}" --arg d "$here" \
        '{tool_input: {command: $c}, cwd: $d} + (if $a == "" then {} else {agent_type: $a} end)')
    printf '%s' "$json" | "$guard" >/dev/null 2>&1
    got=$?
    if [ "$got" -eq "$1" ]; then
        echo "ok ($got): $2"
    else
        echo "FAIL (code $got, expected $1): $2"
        failures=$((failures + 1))
    fi
}

# reason <pattern> <command>: refused, and standard error contains the pattern (who refused, and why).
reason() {
    json=$(jq -n --arg c "$2" --arg d "$here" '{tool_input: {command: $c}, cwd: $d}')
    err=$(printf '%s' "$json" | "$guard" 2>&1 >/dev/null)
    got=$?
    if [ "$got" -eq 2 ] && printf '%s' "$err" | grep -q -- "$1"; then
        echo "ok (2, \"$1\"): $2"
    else
        echo "FAIL (code $got, expected 2 with \"$1\"): $2"
        printf '%s\n' "$err" | sed 's/^/    /'
        failures=$((failures + 1))
    fi
}

R=repos/mathisrome/sport-tracking

# Merge: through the gate only.
check 2 'gh pr merge 42 --squash --match-head-commit 1111111111111111111111111111111111111111'
check 2 'cd /tmp && gh pr merge 42 --squash --match-head-commit 1111111111111111111111111111111111111111'
check 2 "bash -c 'gh pr merge 42 --squash'"
check 2 'sh -c "gh pr merge 42"'
check 2 "gh api -X PUT $R/pulls/42/merge"
check 2 "bash -c 'gh api -X PUT $R/pulls/42/merge'"
check 2 "curl -X PUT https://api.github.com/$R/pulls/42/merge"
check 2 'G=gh; $G pr merge 42 --squash'
check 2 "gh api graphql -f query='mutation { enablePullRequestAutoMerge(input: {}) { clientMutationId } }'"
# A merge through the API is refused, even with the head commit's sha.
M="gh api -X PUT $R/pulls/42/merge"
S=1111111111111111111111111111111111111111
reason 'through the API' "$M -f merge_method=squash -f sha=$S"
reason 'through the API' "gh api -X PUT repos/o/r/pulls/\"42\"/merge -f merge_method=squash"
reason 'through the API' "gh api -X PUT \"repos/o/r/pulls/\"42/merge"
reason 'through the API' 'gh api -X PUT repos/o/r/pulls/$n/merge -f merge_method=squash'
reason 'through the API' 'gh api -X PUT "repos/o/r/pulls/${n}/merge"'
reason 'through the API' 'P=repos/o/r/pulls/42; gh api -X PUT $P/merge'
reason 'through the API' 'gh api -X POST repos/o/r/merges -f base=main -f head=feat/x'
reason 'through the API' "bash -c 'gh api repos/o/r/merges -f base=main -f head=feat/x'"
reason 'through the API' "printf 'gh api -X PUT repos/o/r/pulls/42/merge\\n' | sh"
reason 'through the API' "bash -c \$'gh api -X PUT repos/o/r/pulls/42/merge\\n'"
reason 'through the API' "printf 'gh api repos/o/r/pulls/42/merge\\t-X PUT\\n' | sh"
reason 'through the API' "printf 'gh api -X POST repos/o/r/merges\\n' | sh"
check 0 "gh api $R/compare/main...feat/merge --jq .status"
check 0 'git log --oneline --merges'
reason 'cannot read the repository' "gh pr merge 42 --squash --match-head-commit $S"
# A merge accepted by the gate doesn't cover a second one hidden elsewhere: a copy of the hook next to
# a gate that accepts everything (and a UX review gate that accepts, then refuses).
mkdir "$bin/hooks"
cp "$guard" "$bin/hooks/guard-bash.sh"
cp "$here/../protected-files.sh" "$bin/hooks/protected-files.sh"
printf '#!/bin/sh\nexit 0\n' > "$bin/hooks/merge-gate.sh"
printf '#!/bin/sh\n[ "$1" = --check-merge ] || exit 1\nexit 0\n' > "$bin/hooks/ux-review-gate.sh"
chmod +x "$bin/hooks/merge-gate.sh" "$bin/hooks/ux-review-gate.sh"
real_guard=$guard
guard="$bin/hooks/guard-bash.sh"
reason 'through the API' "$M -f merge_method=squash -f sha=$S"
check 0 "gh pr merge 42 --squash --match-head-commit $S"
reason 'through the API' "gh pr merge 42 --squash --match-head-commit $S; curl -X PUT https://api.github.com/$R/pulls/43/merge"
reason 'head of a command' "gh pr merge 42 --squash --match-head-commit $S && bash -c 'gh pr merge 43 --squash'"
# The merge asks the UX review gate too; opening the PR doesn't (the review runs once its CI is green).
printf '#!/bin/sh\n[ "$1" = --check-merge ] || exit 1\necho "UX review missing" >&2\nexit 2\n' > "$bin/hooks/ux-review-gate.sh"
reason 'UX review missing' "gh pr merge 42 --squash --match-head-commit $S"
check 0 'gh pr create --fill'
check 0 'gh pr view 42'
guard=$real_guard
reason 'auto-merge' "gh api -X PUT $R/pulls/42/ccr/auto_merge -f merge_method=squash"
reason 'auto-merge' "bash -c 'gh api -X PUT $R/pulls/42/ccr/auto_merge'"
check 0 "gh api $R/pulls/42 --jq .head.sha"
check 0 'gh api "'"$R"'/commits/$S/check-runs" --jq ".check_runs[].name"'
check 0 'gh pr view 42 --json state'
check 0 'gh pr checks 42'
check 0 'git log --oneline -3'

# Risk labels.
check 2 'gh pr edit 42 --add-label risk:low'
# Wrappers and paths don't hide the command.
check 2 'env git commit --no-verify -m x'
check 2 'command git push --no-verify'
check 2 '/usr/bin/git commit -n -m x'
check 2 'nohup git push --no-verify'
check 2 'env gh pr edit 5 --add-label risk:low'
check 2 'command gh release create v1'
check 2 'env gh workflow run ci.yaml'
check 0 'env FOO=1 git status'
# Other ways to write a protected file.
check 2 'sed --in-place s/a/b/ composer.lock'
check 2 'dd if=/dev/null of=composer.lock'
check 2 'echo x > .env.staging.local'
check 0 'echo x > .env.test'
check 2 'gh pr edit 42 --remove-label "risk:sensitive"'
check 2 'gh label delete risk:sensitive --yes'
check 2 "gh api -X POST $R/issues/42/labels -f \"labels[]=risk:medium\""
check 2 'gh api -XPOST repos/o/r/issues/42/labels -flabels[]=risk:medium'
check 0 'gh pr list --label risk:medium'
check 0 'gh pr view 42 --json labels'
check 0 'gh pr edit 42 --add-label needs-human'
reason 'CI review' 'gh pr edit 42 --add-label risk:low'

# Tags, releases, workflows: a human's call, never through the API.
check 2 "gh api -X POST $R/git/refs -f ref=refs/tags/v1.6.0 -f sha=abc"
check 2 "gh api --method POST $R/git/tags --input tag.json"
check 2 'gh api -XPOST repos/o/r/git/refs -Fref=refs/tags/v9.9.9 -Fsha=abc'
check 2 'gh api repos/o/r/git/refs -fref=refs/tags/v9.9.9 -fsha=abc'
check 2 'gh api repos/o/r/releases -f tag_name=v9.9.9'
check 2 "gh api graphql -f query='mutation{createRef(input:{name:\"refs/tags/v9\"}){ref{id}}}'"
check 2 'bash -c "gh api -XPOST repos/o/r/git/refs -Fref=refs/tags/v9"'
check 2 'curl -X POST -H "Authorization: token $(gh auth token)" https://api.github.com/repos/o/r/git/refs'
check 2 'gh auth token'
check 2 'gh release create v1.6.0'
check 2 'gh workflow run ci.yaml'
check 2 'gh workflow disable claude-review.yaml'
reason "human's call" 'gh release create v1.6.0'
reason "human's call" "gh api -X POST $R/git/refs -f ref=refs/tags/v1.6.0 -f sha=abc"
check 0 "gh api $R/git/refs/tags"
check 0 "gh api $R/releases"
check 0 'gh auth status'
check 0 'gh run list --workflow ci.yaml'
check 0 'git tag -l'
check 0 'git describe --tags'

# The git hooks: nothing skips them.
check 2 'CLAUDECODE=0 git push origin main'
check 2 'env -u CLAUDECODE git push origin main'
check 2 'unset CLAUDECODE; git push origin main'
check 2 'export CLAUDECODE=0'
check 2 'git config core.hooksPath /dev/null && git push origin main'
check 2 'git config --local alias.p "push --no-verify"'
check 2 'git -c alias.p="push --no-verify" p origin main'
check 2 'git -c core.hooksPath=/dev/null commit -m x'
check 2 'GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=core.hooksPath GIT_CONFIG_VALUE_0=/x git push origin main'
check 2 'git commit --no-verify -m x'
check 2 'git commit -n -m x'
check 2 'git push --no-verify'
check 0 'echo "$CLAUDECODE"'
check 0 'git commit -m "docs: explain CLAUDECODE"'
check 0 'git commit -m "fix: --no-verify is refused"'
check 0 'git config --get user.name'
check 0 'git push -u origin ci/merge-gates'

# Protected files.
check 2 'echo x > composer.lock'
check 2 'cat foo >> .env'
check 2 "sed -i '' 's/a/b/' config/bundles.php"
check 2 'perl -pi -e "s/a/b/" config/packages/security.yaml'
check 2 'cp /tmp/x symfony.lock'
check 2 'printf x | tee .env.local'
check 2 'echo x > importmap.php'
check 2 'echo x > config/secrets/prod/prod.encrypt.public.php'
check 2 'cp /tmp/key /repo/config/secrets/dev/dev.decrypt.private.php'
check 0 'cat .env'
check 0 'cat .env > /tmp/copy'
check 0 'grep -n doctrine composer.lock'
check 0 "sed -n '1,5p' composer.lock"
check 0 'cp composer.lock /tmp/composer.lock.bak'
check 0 'docker compose exec php composer require symfony/uid'
check 0 'docker compose exec php bin/console importmap:require lodash'
check 0 'docker compose exec php bin/console secrets:set APP_SECRET'
check 2 'echo x > .env.prod'
check 2 'echo x > /repo/.claude/worktrees/w/.env'
# A name is compared whole: .env covers neither .env.test nor .env.dev, nor a name ending with it.
check 0 'echo APP_SECRET=x >> .env.test'
check 0 'echo x > .env.dev'
check 0 'echo x > my-composer.lock'
check 0 'echo x > config/packages/security.yaml.dist'
check 0 'echo x > config/secrets.md'
check 0 'echo x > config/secrets'
# The reason depends on the file.
reason 'Composer' 'echo x > composer.lock'
reason 'importmap:require' 'echo x > importmap.php'
reason 'secrets' 'cat foo >> .env'
reason 'secrets:set' 'echo x > config/secrets/prod/x.php'
reason 'security configuration' "sed -i 's/a/b/' config/packages/security.yaml"
reason 'Flex recipe' 'cp /tmp/x config/bundles.php'

# Claude Code's write hook (Write, Edit): the same list, the same comparison.
protect="$here/../protected-files.sh"
# write <expected code> <path> [pattern expected in the reason]
write() {
    err=$(jq -n --arg f "$2" '{tool_input: {file_path: $f, content: "x"}}' | "$protect" 2>&1 >/dev/null)
    got=$?
    if [ "$got" -eq "$1" ] && { [ -z "${3:-}" ] || printf '%s' "$err" | grep -q -- "$3"; }; then
        echo "ok ($got): write $2"
    else
        echo "FAIL (code $got, expected $1${3:+ with \"$3\"}): write $2"
        printf '%s\n' "$err" | sed 's/^/    /'
        failures=$((failures + 1))
    fi
}
write 2 /repo/composer.lock 'Composer'
write 2 /repo/symfony.lock 'Composer'
write 2 /repo/importmap.php 'importmap:require'
write 2 /repo/.env 'secrets'
write 2 /repo/.env.local 'secrets'
write 2 /repo/.claude/worktrees/w/.env.prod 'secrets'
write 2 /repo/config/secrets/prod/prod.encrypt.public.php 'secrets:set'
write 2 config/secrets/dev/dev.list.php 'secrets:set'
write 2 /repo/config/packages/security.yaml 'security configuration'
write 2 /repo/config/bundles.php 'Flex recipe'
write 2 .env 'secrets'
write 0 /repo/.env.test
write 0 /repo/.env.dev
# Machine-specific secret files stay protected.
write 2 /repo/.env.prod.local
write 2 /repo/.env.test.local
write 2 /repo/.env.local.php
check 2 'echo APP_SECRET=x > .env.dev.local'
write 0 /repo/.env.example
write 0 /repo/config/packages/security.yaml.dist
write 0 /repo/config/secrets
write 0 /repo/config/secrets.md
write 0 /repo/docs/composer.lock.md
write 0 /repo/assets/importmap.php.md
write 0 /repo/src/Controller/HomeController.php
# Both hooks read the same list (a folder entry: a file under it).
for f in $("$protect" --list | cut -f1); do
    case "$f" in */) f="${f}x.php" ;; esac
    check 2 "echo x > $f"
    write 2 "/repo/$f"
done

# UX review: only the ux-reviewer subagent.
check 2 '.claude/hooks/ux-review-gate.sh --mark'
check 2 "bash -c '.claude/hooks/ux-review-gate.sh --mark'"
check 2 'git rev-parse --git-dir | xargs -I{} sh -c "echo x > {}/ux-review-ok"'
check 2 'touch .git/ux-review-ok'
check 0 '.claude/hooks/ux-review-gate.sh --mark' ux-reviewer
check 0 '.claude/hooks/ux-review-gate.sh --files'

# PHP on the host, the schema.
check 2 'php bin/console cache:clear'
check 2 'bin/console cache:clear'
check 2 './bin/console debug:router'
check 2 'bin/phpunit'
check 2 'bin/phpunit tests/Service'
check 2 'bin/changed-lines-coverage'
check 2 'bin/merge-coverage'
check 2 'vendor/bin/phpstan analyse'
check 2 'composer install'
check 2 'APP_ENV=test bin/phpunit'
reason 'docker compose exec php' 'bin/phpunit'
check 2 'docker compose exec php bin/console doctrine:schema:update --force'
reason 'migration' 'docker compose exec php bin/console doctrine:schema:update --force'

# Heavy checks: the whole suite and browser tests wait for their turn, the whole browser suite stays on GitHub.
Q=.claude/bin/heavy-queue
reason 'heavy-queue run' 'docker compose exec php bin/phpunit'
reason 'heavy-queue run' 'docker compose exec -T php bin/phpunit --no-progress 2>&1 | tail -5'
reason 'on GitHub' 'docker compose exec -T php bin/phpunit tests/'
reason 'heavy-queue run' "docker compose exec -T php sh -c 'bin/console cache:clear && bin/phpunit'"
reason 'heavy-queue run' "docker compose exec -T php sh -c 'bin/phpunit tests/Service && bin/phpunit'"
reason 'heavy-queue run' 'docker compose exec -T php sh .github/ci/parallel-tests.sh 4'
reason 'heavy-queue run' "docker compose exec -T php sh -c 'bin/console tailwind:build && sh .github/ci/parallel-tests.sh 4'"
check 0 "$Q run docker compose exec -T php sh .github/ci/parallel-tests.sh 4"
check 0 'docker compose exec -T php cat .github/ci/parallel-tests.sh'
check 0 "$Q run docker compose exec -T php bin/phpunit"
check 0 "./$Q run docker compose exec -T php bin/phpunit --no-progress 2>&1 | tail -5"
check 0 'docker compose exec -T php bin/phpunit tests/Service'
check 0 'docker compose exec -T php bin/phpunit --filter ProgramEditor'
check 0 'docker compose exec -T php bin/phpunit --version'
check 0 'git commit -m "test: run docker compose exec php bin/phpunit"'
P='docker compose exec -T php bin/phpunit'
reason 'on GitHub' "$P tests/Browser"
reason 'on GitHub' "$Q run $P tests/Browser/"
reason 'on GitHub' "$Q run $P --testsuite browser"
reason 'on GitHub' "$Q run $P --testsuite=browser"
reason 'on GitHub' "$Q run $P tests"
reason 'on GitHub' "$Q run $P tests/Browser/*"
reason 'on GitHub' "$Q run $P tests/Browser/*Test.php"
reason 'on GitHub' "$Q run $P tests/Browser/."
reason 'on GitHub' "$Q run $P --testsuite 'Project Test Suite,browser'"
reason 'heavy-queue run' "$P --testsuite 'Project Test Suite,browser' --filter Menus"
reason 'on GitHub' "$Q run $P tests/Browser/PagesTest.php"
reason 'on GitHub' "$Q run timeout 900 $P tests/Browser"
reason 'on GitHub' "$Q run docker compose exec -T php sh -c 'bin/phpunit tests/Browser/MenusTest.php && bin/phpunit tests/Browser'"
reason 'heavy-queue run' "$P tests/Browser/MenusTest.php"
reason 'heavy-queue run' "$P tests/Browser/MenusTest.php --filter Sort"
reason 'heavy-queue run' "$P --testsuite browser --filter Menus"
check 0 "$Q run $P tests/Browser/MenusTest.php"
check 0 "$Q run $P tests/Browser/PagesTest.php --filter 'coach, fr'"
check 0 'docker compose exec -T php bin/browser .browser/check.php'
reason 'heavy-queue run' 'docker compose exec -T php bin/phpunit --testsuite "Project Test Suite"'
check 0 'docker compose exec -T php cat bin/phpunit'
check 0 "nohup $Q run docker compose exec -T php bin/phpunit"
# The queue hides nothing from the other rules.
check 2 "$Q run git push --no-verify"
check 2 "$Q run php bin/console cache:clear"
check 2 "$Q run env X=1 git commit --no-verify -m x"
check 2 "$Q run nohup gh release create v1"
reason 'cannot read the repository' "$Q run gh pr merge 42 --squash --match-head-commit $S"
check 0 'docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G'
check 0 'docker compose exec php bin/changed-lines-coverage'
check 0 'docker compose exec php bin/merge-coverage'
check 0 'docker compose exec php bin/console doctrine:migrations:migrate -n'
check 0 'ls bin/'

if [ "$failures" -eq 0 ]; then echo "All cases pass."; else echo "$failures case(s) failed."; exit 1; fi
