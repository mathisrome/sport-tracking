#!/bin/sh
# Claude Code PostToolUse hook (Edit, Write, MultiEdit): when the text written in a template or a PHP
# file names a Lucide icon missing from assets/icons/lucide/, asks for it to be imported. The CI
# refuses a template icon that isn't there; `ux:icons:lock` only scans templates, hence
# `ux:icons:import`, which also covers an icon named in PHP. (In dev, `auto_lock` writes an icon on
# its first render, but only once a page shows it.)
set -u

input=$(cat)
file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // empty')
case "$file" in *.twig|*.php) ;; *) exit 0 ;; esac

# The file may sit in a folder that doesn't exist yet: go up to the first one that does.
dir=$(dirname "$file")
while [ ! -d "$dir" ]; do dir=$(dirname "$dir"); done
top=$(git -C "$dir" rev-parse --show-toplevel 2>/dev/null) || exit 0

missing=""
for name in $(printf '%s' "$input" \
    | jq -r '.tool_input | (.new_string // .content // ([.edits[]?.new_string] | join("\n")) // "")' \
    | grep -oE 'lucide:[a-z0-9-]+' | sort -u | sed 's/^lucide://'); do
    [ -f "$top/assets/icons/lucide/$name.svg" ] || missing="$missing lucide:$name"
done

[ -n "$missing" ] || exit 0
echo "Icons missing from assets/icons/:$missing. Run docker compose exec php bin/console ux:icons:import$missing and commit assets/icons/." >&2
exit 2
