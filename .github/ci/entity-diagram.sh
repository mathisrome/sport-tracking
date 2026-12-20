#!/bin/sh
# Checks that a pull request touching the entities shows their schema in its description, for
# entity-diagram.yaml.
#
#   entity-diagram.sh <changed files> <pull request description>
#
# <changed files>: one line per file, "<status>\t<path>", status from GitHub's API (added, modified,
# removed, renamed...). If a file of src/Entity/ or migrations/ changes, the description must contain
# a ```mermaid block whose diagram is an erDiagram, and each added or modified entity (its class name)
# must appear in it. A removed entity is not required.
# Exit code 1 and the reason on standard error otherwise.
set -u

[ $# -eq 2 ] || { echo "usage: entity-diagram.sh <changed files> <description>" >&2; exit 2; }
changed=$1 body=$2

touched=$(awk -F '\t' '$2 ~ /^(src\/Entity|migrations)\// { print $2 }' "$changed")
[ -n "$touched" ] || { echo "No entity nor migration changed: no diagram required."; exit 0; }

# The content of the ```mermaid blocks whose first non-empty line is "erDiagram", outside HTML
# comments (the PR template's example is not one). A description edited on github.com has CRLF line
# endings.
diagrams=$(tr -d '\r' < "$body" | perl -0pe 's/<!--.*?-->//gs' | awk '
    /^[[:space:]]*```+[[:space:]]*mermaid[[:space:]]*$/ { inblock = 1; first = 1; keep = 0; next }
    inblock && /^[[:space:]]*```/ { inblock = 0; next }
    inblock {
        if (first && $0 ~ /^[[:space:]]*$/) next
        if (first) { first = 0; keep = ($1 == "erDiagram") }
        if (keep) print
    }')

fail() {
    {
        echo "$1"
        echo "Files concerned:"
        printf '%s\n' "$touched" | sed 's/^/  /'
        echo "Add to the pull request's description, in its \"Data model\" section, a \`\`\`mermaid"
        echo "erDiagram limited to the touched entities: their added or changed fields and their"
        echo "relations with their cardinality. Editing the description re-runs this check."
    } >&2
    exit 1
}

[ -n "$diagrams" ] || fail "The pull request touches the entities, but its description has no \`\`\`mermaid erDiagram block."

missing=$(awk -F '\t' '$1 != "removed" && $2 ~ /^src\/Entity\/.*\.php$/ { print $2 }' "$changed" \
    | sed -e 's#.*/##' -e 's#\.php$##' | sort -u \
    | while IFS= read -r entity; do
        printf '%s\n' "$diagrams" | grep -q -w -- "$entity" || printf '%s\n' "$entity"
    done)
[ -z "$missing" ] || fail "The description's erDiagram does not show: $(printf '%s' "$missing" | tr '\n' ' ')"

echo "Entity diagram present in the description."
