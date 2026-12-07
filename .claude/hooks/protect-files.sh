#!/bin/sh
# Claude Code PreToolUse hook: refuses a Write or an Edit on a file that a tool or a person owns,
# not Claude. Lock files change through `composer require`/`update` and `importmap:require`, local
# secrets belong to whoever runs the checkout, and the firewall's config gets a human's own edit
# (REVIEW.md, "Sensitive paths").
# Exit code 2 blocks the call and shows the message to Claude.
command -v jq >/dev/null || { echo "BLOCKED: jq is missing, protected files cannot be checked (brew install jq)." >&2; exit 2; }
file=$(jq -r '.tool_input.file_path // .tool_input.filePath // empty')
[ -n "$file" ] || exit 0

case "$file" in
    */composer.lock|*/symfony.lock|*/importmap.php)
        reason="change it through composer or importmap:require, never by hand" ;;
    */.env.local|*/.env.*.local)
        reason="local secrets belong to the person running the checkout; ask them to set the value" ;;
    */config/secrets/*)
        reason="use bin/console secrets:set" ;;
    */config/packages/security.yaml)
        reason="the firewall and access rules are edited by a human (ask the user to make the change)" ;;
    *) exit 0 ;;
esac

echo "BLOCKED: $file is a protected file: $reason." >&2
exit 2
