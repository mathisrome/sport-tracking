#!/bin/sh
# Flags, in French text, the signs that .claude/rules/writing-fr.md rules out: an em or en dash between two
# words, an arrow, three dots stuck to a word instead of "…", an emoji. Code is skipped (``` or ~~~
# blocks and inline `code`).
#
# French text only: the French translations (translations/*.fr.yaml), where every French UI string
# lives, and the Markdown files written in French, listed in french_markdown() below. English files
# (the rest of docs/, CLAUDE.md, REVIEW.md, .claude/) follow no such rule.
#
# - Claude Code PostToolUse hook (Edit, Write, MultiEdit), JSON on standard input: only looks at the
#   added text. The file is already written: the hook hands the list back to Claude (exit code 2).
# - Review of a branch: `.claude/hooks/french-typography.sh --diff [base]` (base: origin/main) looks
#   at the lines added since the base, including those a human or a command wrote.
set -u

# The Markdown files written in French. A new French document goes here (or is named *.fr.md).
french_markdown() {
    case "$1" in
        .claude/rules/writing-fr.md|*/.claude/rules/writing-fr.md) ;;
        docs/cahier-des-charges.md|*/docs/cahier-des-charges.md) ;;
        docs/mcd.md|*/docs/mcd.md) ;;
        .claude/skills/besoin/*.md|*/.claude/skills/besoin/*.md) ;;
        *.fr.md) ;;
        *) return 1 ;;
    esac
}

# check <file>: reads the text on standard input, writes the offending lines.
check() {
    case "$1" in
        # Out of scope: dependencies, generated files.
        */vendor/*|vendor/*|*/node_modules/*) cat >/dev/null; return ;;
        *.fr.yaml|*.fr.yml) ;;
        *.md) french_markdown "$1" || { cat >/dev/null; return; } ;;
        *) cat >/dev/null; return ;;
    esac
    perl -CSD -Mutf8 -e '
        local $/;
        my @lines = split /\n/, (<STDIN> // "");
        # An odd number of fences (an excerpt starting inside a block): everything is read.
        my $fences = grep { /^\s*(?:```|~~~)/ } @lines;
        my $code = 0;
        for my $l (@lines) {
            if ($fences % 2 == 0 && $l =~ /^\s*(?:```|~~~)/) { $code = !$code; next }
            next if $code;
            $l =~ s/`[^`]*`//g;
            my @why;
            # Between two words only: a lone "—" in an empty table cell stays allowed.
            push @why, "dash" if $l =~ /\p{L}[,;]?\s*[\x{2014}\x{2013}]\s*\p{L}/;
            push @why, "arrow" if $l =~ /[\x{2192}\x{21D2}]/;
            # Stuck to a word only: neither a spread ...$x, nor (...).
            push @why, "three dots" if $l =~ /\p{L}\.\.\.(?![.\w\$])/;
            push @why, "emoji" if $l =~ /\p{Emoji_Presentation}/;
            next unless @why;
            $l =~ s/^\s+//;
            printf "- %s: %s\n", join(", ", @why), substr($l, 0, 160);
        }
    ' | head -n 10
}

advice() {
    echo "Dash between two ideas: a comma, a colon or a new sentence; arrow: \"puis\", \"vers\", \"donne\"; \"…\" as one character; no emoji."
    echo "A quotation (a rule, a tool's message) stays as it is."
}

if [ "${1:-}" = --diff ]; then
    # From the branch's starting point: what the base changed since isn't the branch's.
    base=$(git merge-base "${2:-origin/main}" HEAD) || exit 1
    status=0
    for f in $(git diff --name-only --diff-filter=ACMR "$base" -- '*.fr.yaml' '*.fr.yml' '*.md'); do
        found=$(git diff -U0 "$base" -- "$f" | sed -n -e '/^+++ /d' -e 's/^+//p' | check "$f")
        [ -n "$found" ] || continue
        echo "$f:"
        echo "$found"
        status=1
    done
    [ "$status" = 0 ] || advice
    exit "$status"
fi

input=$(cat)
file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // empty')
found=$(printf '%s' "$input" \
    | jq -r '.tool_input | (.new_string // .content // ([.edits[]?.new_string] | join("\n")) // "")' \
    | check "$file")

[ -n "$found" ] || exit 0
{
    echo "French typography to fix in $file (.claude/rules/writing-fr.md):"
    echo "$found"
    advice
} >&2
exit 2
