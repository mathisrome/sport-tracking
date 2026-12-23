#!/bin/sh
# Tests of french-typography.sh as a write hook (JSON on standard input): a sign ruled out by
# .claude/rules/writing-fr.md is flagged (exit code 2) in French text, the French translations and the French
# Markdown files; code, English files and out-of-scope files are not. Then --diff on a branch.
#
#   sh .claude/hooks/tests/french-typography.test.sh
set -u

here=$(cd "$(dirname "$0")" && pwd)
hook="$here/../french-typography.sh"
dash=$(printf '\342\200\224')
ndash=$(printf '\342\200\223')
arrow=$(printf '\342\206\222')
emoji=$(printf '\342\234\205')

failures=0
# check <expected code> <file> <written text>
check() {
    jq -n --arg f "$2" --arg c "$3" '{tool_input: {file_path: $f, content: $c}}' | "$hook" >/dev/null 2>&1
    got=$?
    if [ "$got" -eq "$1" ]; then
        echo "ok ($got): $2: $3"
    else
        echo "FAIL (code $got, expected $1): $2: $3"
        failures=$((failures + 1))
    fi
}

check 2 /repo/translations/messages.fr.yaml "archived: 'Le programme est archivé $dash il n'est plus suivi.'"
check 0 /repo/translations/messages.fr.yaml "archived: 'Le programme est archivé : il n'est plus suivi.'"
check 2 /repo/translations/messages.fr.yaml "loading: 'Chargement...'"
check 0 /repo/translations/messages.fr.yaml "loading: 'Chargement…'"
check 2 /repo/translations/validators.fr.yaml "next: 'Séance A $arrow séance B'"
check 0 /repo/translations/messages.fr.yaml "range: '%sets% × %min%$ndash%max%'"
check 2 /repo/docs/cahier-des-charges.md "Le coach choisit l'athlète $dash puis le programme."
check 2 /repo/docs/mcd.md "Un programme $emoji validé."
check 0 /repo/docs/mcd.md "| Coach | $dash |"
check 2 /repo/.claude/skills/besoin/SKILL.md "Demande-lui ce qu'il veut $dash sans jargon."
check 2 /repo/.claude/skills/besoin/references/ce-que-fait-sport-tracking.md "Le coach crée $dash puis publie."
check 0 /repo/.claude/rules/writing-fr.md "Non : \`Le programme est archivé $dash il n'est plus suivi.\`"
check 0 /repo/.claude/rules/writing-fr.md "$(printf '```\nLe programme %s archivé.\n```' "$dash")"
# English files may use them.
check 0 /repo/translations/messages.en.yaml "archived: 'The program is archived $dash it is no longer followed.'"
check 0 /repo/docs/dev-environment.md "The stack starts $dash then answers."
check 0 /repo/CLAUDE.md "Run it $arrow see the result."
check 0 /repo/.claude/agents/ux-reviewer.md "Review the page $dash then the screenshot."
check 0 /repo/templates/home/index.html.twig "Texte $dash hors périmètre."
check 0 /repo/vendor/x/messages.fr.yaml "x: 'Texte $dash tiers.'"

# --diff: only the lines the branch added, in French files only.
repo=$(mktemp -d)
trap 'rm -rf "$repo"' EXIT
git -C "$repo" init -q -b main
mkdir -p "$repo/translations" "$repo/docs"
printf "old: 'Avant %s après'\n" "$dash" > "$repo/translations/messages.fr.yaml"
git -C "$repo" add -A && git -C "$repo" -c user.email=t@example.com -c user.name=t commit -q -m init
git -C "$repo" update-ref refs/remotes/origin/main HEAD
printf 'The stack %s English.\n' "$dash" > "$repo/docs/dev-environment.md"
out=$(cd "$repo" && "$hook" --diff 2>&1)
if [ $? -eq 0 ]; then echo "ok: --diff, English file and old line: nothing to say"; else echo "FAIL: --diff flagged: $out"; failures=$((failures + 1)); fi
printf "new: 'Séance %s terminée'\n" "$dash" >> "$repo/translations/messages.fr.yaml"
out=$(cd "$repo" && "$hook" --diff 2>&1)
if [ $? -eq 1 ] && printf '%s' "$out" | grep -q "new: 'Séance" && ! printf '%s' "$out" | grep -q "old:"; then
    echo "ok: --diff flags the added French line only"
else
    echo "FAIL: --diff: $out"; failures=$((failures + 1))
fi

[ "$failures" -eq 0 ] && echo "All cases pass." || { echo "$failures failing case(s)."; exit 1; }
