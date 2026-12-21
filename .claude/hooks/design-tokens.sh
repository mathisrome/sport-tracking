#!/bin/sh
# Claude Code PostToolUse hook (Edit, Write, MultiEdit): after Claude writes a template, a Stimulus
# controller or a stylesheet, runs the design rules of docs/ux-guidelines.md on the whole UI, in the php
# container (tests/Architecture/DesignTokensTest.php: semantic colours, the type scale, the system font;
# SpacingScaleTest.php: the 8 px grid), and hands a breach back to Claude (exit code 2) while the file is
# still open in its mind. Silent when the container is down: the git pre-commit hook and the CI run the
# same tests.
set -u

file=$(jq -r '.tool_input.file_path // empty')
case "$file" in
    */templates/*.twig|*/assets/controllers/*.js|*/assets/styles/*.css) ;;
    *) exit 0 ;;
esac
case "$file" in */templates/email/*|*/templates/bundles/*) exit 0 ;; esac
[ -f "$file" ] || exit 0

top=$(git -C "$(dirname "$file")" rev-parse --show-toplevel 2>/dev/null) || exit 0
cd "$top" || exit 0
[ -f vendor/autoload.php ] || exit 0

docker info >/dev/null 2>&1 || exit 0
. "$(dirname "$0")/../../.githooks/lib/docker-php.sh"
[ "$docker_php_mode" = none ] && exit 0

out=$(docker_php bin/phpunit --no-progress tests/Architecture/DesignTokensTest.php tests/Architecture/SpacingScaleTest.php 2>&1)
# Only a failed assertion is the file's breach; a container or PHP error isn't.
case "$out" in *'FAILURES!'*) ;; *) exit 0 ;; esac

{
    echo "This change leaves the design rules of docs/ux-guidelines.md (\"Apple's Human Interface Guidelines\" and \"Spacing\"):"
    printf '%s\n' "$out" | grep -E "^\+    [0-9]+ => " | sed "s/^+    [0-9]* => '/- /; s/',$//" | head -n 15
    echo "Use a semantic colour token (bg-background, text-muted-foreground, bg-destructive/10…), a step of the type scale, the system font and gaps on the 8 px grid; a justified exception goes in the test's EXCEPTIONS with its reason."
} >&2
exit 2
