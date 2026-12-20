#!/bin/sh
# Files Claude doesn't edit by hand, and why. One list for both hooks:
#
#   protected-files.sh          Claude Code PreToolUse hook (Write, Edit, MultiEdit), JSON on standard
#                               input: exit code 2 and the reason when the written file is protected;
#   protected-files.sh --list   the list, one "path<tab>reason" line per file (read by guard-bash.sh,
#                               which refuses writes through Bash: redirection, tee, sed -i...).
#
# A name is compared whole, from the root of a checkout or a worktree: `.env` protects `.env`, not
# `.env.test` nor `.env.dev` (test or development values, no secret). A name ending in `/` is a folder:
# it protects every file under it (`config/secrets/`). A `*` in a name matches any characters but `/`
# (`.env.*.local`: every environment's local secrets).
set -u

lock="a lock file changes through Composer (docker compose exec php composer require <package>, or composer update) and its Flex recipe, never by hand."
importmap="importmap.php changes through docker compose exec php bin/console importmap:require <package> (or importmap:remove), never by hand."
env="the .env files hold the defaults (.env) and the secrets (.env.local, .env.prod, .env.dev.local, .env.test.local, .env.prod.local, .env.local.php): a human edits them; an application secret goes through bin/console secrets:set."
secrets="the secrets vault changes through docker compose exec php bin/console secrets:set <NAME>, never by hand."
security="the security configuration (firewall, access control) is changed by a human: ask the user to make the change."
bundles="a bundle is registered by composer require and its Flex recipe (if it is missing: composer recipes:install <package> --force), never by hand."

list() {
    printf '%s\t%s\n' \
        composer.lock "$lock" \
        symfony.lock "$lock" \
        importmap.php "$importmap" \
        .env "$env" \
        .env.local "$env" \
        .env.prod "$env" \
        .env.local.php "$env" \
        '.env.*.local' "$env" \
        config/secrets/ "$secrets" \
        config/packages/security.yaml "$security" \
        config/bundles.php "$bundles"
}

if [ "${1:-}" = --list ]; then
    list
    exit 0
fi

command -v jq >/dev/null || { echo "Write refused: jq is missing, protected files cannot be checked (install jq)." >&2; exit 2; }
file=$(jq -r '.tool_input.file_path // .tool_input.filePath // empty')
[ -n "$file" ] || exit 0
list | while IFS="$(printf '\t')" read -r name why; do
    case "$name" in
        */) case "$file" in "$name"?*|*/"$name"?*) ;; *) continue ;; esac ;;
        *\**)
            # shellcheck disable=SC2254 # the name is a pattern on purpose
            # Patterns name a file at the root (no `/`): compared with the file's own name.
            case "${file##*/}" in $name) ;; *) continue ;; esac ;;
        *) case "$file" in "$name"|*/"$name") ;; *) continue ;; esac ;;
    esac
    echo "Write refused: $name is protected. Reason: $why" >&2
    exit 2
done
exit $?
