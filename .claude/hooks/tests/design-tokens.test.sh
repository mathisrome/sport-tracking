#!/bin/sh
# Tests of design-tokens.sh as a write hook (JSON on standard input) where no Docker answers (the CI's
# hooks job): it stays silent (exit code 0) for a file out of its scope and for a UI file it can't
# check, so that a stopped container never reads as a design breach. With a running stack, the breach
# itself is DesignTokensTest's own test (testTheRuleCatchesWhatItShould).
#
#   sh .claude/hooks/tests/design-tokens.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
hook="$here/../design-tokens.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# A checkout with a template, a stylesheet and no vendor/: nothing to run the tests with.
git -C "$tmp" init -q
mkdir -p "$tmp/templates/email" "$tmp/assets/styles" "$tmp/src"
echo '<p class="text-red-600">x</p>' > "$tmp/templates/page.html.twig"
echo '<p style="color: #333">x</p>' > "$tmp/templates/email/mail.html.twig"
echo 'p { color: #333; }' > "$tmp/assets/styles/app.css"
echo '<?php' > "$tmp/src/Foo.php"

failures=0
# check <expected code> <file>
check() {
    jq -n --arg f "$2" '{tool_input: {file_path: $f}}' | "$hook" >/dev/null 2>&1
    got=$?
    if [ "$got" -eq "$1" ]; then
        echo "ok ($got): $2"
    else
        echo "FAIL (code $got, expected $1): $2"
        failures=$((failures + 1))
    fi
}

check 0 "$tmp/src/Foo.php"
check 0 "$tmp/templates/email/mail.html.twig"
check 0 "$tmp/templates/page.html.twig"
check 0 "$tmp/assets/styles/app.css"
check 0 "$tmp/templates/missing.html.twig"
echo '{}' | "$hook" >/dev/null 2>&1 && echo "ok (0): no file_path" || { echo "FAIL: no file_path"; failures=$((failures + 1)); }

[ "$failures" -eq 0 ] && echo "design-tokens: all tests pass" || { echo "design-tokens: $failures failure(s)"; exit 1; }
