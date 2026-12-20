#!/bin/sh
# The backticks are literal Markdown fences, not command substitutions.
# shellcheck disable=SC2016
# Tests of entity-diagram.sh: a pull request touching the entities must show an erDiagram of the
# added or modified entities in its description.
#
#   sh .github/ci/tests/entity-diagram.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
script="$here/../entity-diagram.sh"
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
failures=0

fail() { echo "FAIL: $1" >&2; failures=$((failures + 1)); }

# check <name> <expected: ok | refused>; changed files in $tmp/changed.txt, description in $tmp/body.md
check() {
    if sh "$script" "$tmp/changed.txt" "$tmp/body.md" > "$tmp/out" 2>&1; then got=ok; else got=refused; fi
    [ "$got" = "$2" ] || { fail "$1: $got instead of $2"; cat "$tmp/out" >&2; }
}

changed() { printf '%s\n' "$@" > "$tmp/changed.txt"; }
tab=$(printf '\t')

changed "modified${tab}src/Controller/ProgramController.php" "added${tab}templates/x.html.twig"
printf 'Nothing about the schema.\n' > "$tmp/body.md"
check "no entity nor migration" ok

changed "modified${tab}src/Entity/ProgramDay.php"
printf '## Data model\n\nRemove this section.\n' > "$tmp/body.md"
check "entity without diagram" refused

cat > "$tmp/body.md" <<'EOF'
```mermaid
flowchart TD
    P["ProgramWeek"] --> D["ProgramDay"]
```
EOF
check "flowchart instead of erDiagram" refused

cat > "$tmp/body.md" <<'EOF'
## Data model

```mermaid
erDiagram
    ProgramWeek ||--o{ ProgramDay : contains
    ProgramDay {
        string notes "added"
    }
```
EOF
check "erDiagram showing the entity" ok

# Description edited on github.com: CRLF line endings, and an empty line before erDiagram.
printf '```mermaid\r\n\r\nerDiagram\r\n    ProgramDay ||--o{ ProgramExercise : contains\r\n```\r\n' > "$tmp/body.md"
check "CRLF and empty line" ok

changed "modified${tab}src/Entity/ProgramDay.php" "added${tab}src/Entity/SetLog.php"
printf '```mermaid\nerDiagram\n    ProgramDay ||--o{ ProgramExercise : contains\n```\n' > "$tmp/body.md"
check "a modified entity missing from the diagram" refused

# The name must appear as a whole word: ProgramDay does not count for Program.
changed "modified${tab}src/Entity/Program.php"
printf '```mermaid\nerDiagram\n    ProgramWeek ||--o{ ProgramDay : contains\n```\n' > "$tmp/body.md"
check "name only inside another name" refused

# Outside a mermaid block, the name does not count.
printf 'ProgramDay changes.\n\n```mermaid\nerDiagram\n    ProgramWeek ||--o{ Program : contains\n```\n' > "$tmp/body.md"
changed "modified${tab}src/Entity/ProgramDay.php"
check "name cited outside the diagram" refused

changed "removed${tab}src/Entity/Prescription.php" "added${tab}migrations/Version20261219000000.php"
printf '```mermaid\nerDiagram\n    ProgramExercise ||--o{ SetLog : logs\n```\n' > "$tmp/body.md"
check "removed entity and migration, with an erDiagram" ok

changed "added${tab}migrations/Version20261219000000.php"
printf 'No diagram.\n' > "$tmp/body.md"
check "migration alone without diagram" refused

# The example left in the template's comment does not count.
changed "modified${tab}src/Entity/ProgramDay.php"
printf '<!-- Example:\n\n```mermaid\nerDiagram\n    ProgramWeek ||--o{ ProgramDay : contains\n```\n\n-->\n' > "$tmp/body.md"
check "template example inside a comment" refused

if [ "$failures" -gt 0 ]; then
    echo "$failures failure(s)." >&2
    exit 1
fi
echo "entity-diagram.sh: all tests pass."
